<?php

use App\Models\Bahan;
use App\Models\BahanBaku;
use App\Models\Cashbon;
use App\Models\CashIn;
use App\Models\CashOut;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Recipe;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::create([
        'name' => 'Admin Drawer',
        'nip' => 990,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $category = Category::create(['name' => 'Coffee', 'position' => 0]);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi Drawer',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 100,
        'is_active' => true,
        'is_online' => false,
    ]);

    $this->bahan = BahanBaku::create([
        'kode' => 'KOPI-DWR',
        'name' => 'Kopi Drawer',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 500,
        'satuan' => 'Gram',
    ]);

    $recipe = Recipe::create([
        'menu_id' => $this->menu->id,
        'instructions' => 'Base',
        'variant_options_id' => null,
    ]);
    Bahan::create([
        'recipe_id' => $recipe->id,
        'bahan_baku_id' => $this->bahan->id,
        'jumlah' => 1,
        'satuan' => 'Gram',
    ]);
});

function payCashDrawerTest($test, string $orderId, int $total = 20000, string $paymentMethod = 'CASH', int $quantity = 1)
{
    return $test->postJson('/api/transactions/process', [
        'transaction_id' => $orderId,
        'type' => 'DINE_IN',
        'payment_method' => $paymentMethod,
        'cash' => $total,
        'total' => $total,
        'sub_total' => $total,
        'discount' => 0,
        'items' => [[
            'menu_id' => $test->menu->id,
            'quantity' => $quantity,
        ]],
    ]);
}

it('blocks POS transactions without an active drawer and after close', function () {
    payCashDrawerTest($this, 'NO-DRAWER')->assertStatus(422)->assertJsonValidationErrors('cash_drawer');

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 50000])
        ->assertOk()
        ->assertJsonPath('status', 'open')
        ->assertJsonPath('business_date', now()->toDateString());

    // Tidak boleh buka drawer kedua saat masih aktif.
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 10000])->assertStatus(422);

    payCashDrawerTest($this, 'OPEN-1')->assertOk();

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 70000])
        ->assertOk()
        ->assertJsonPath('breakdown.expected_balance', 70000)
        ->assertJsonPath('breakdown.difference', 0);

    payCashDrawerTest($this, 'CLOSED-1')->assertStatus(422)->assertJsonValidationErrors('cash_drawer');

    $this->postJson('/api/redeem/process', [
        'transaction_id' => 'CLOSED-R1',
        'type' => 'DINE_IN',
        'items' => [['menu_id' => $this->menu->id, 'quantity' => 1]],
    ])->assertStatus(422)->assertJsonValidationErrors('cash_drawer');

    $this->getJson('/api/start-open-cash-drawer')
        ->assertOk()
        ->assertJsonPath('status', 'closed');

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 70000])->assertStatus(400);

    // Sesi baru setelah tutup diperbolehkan dan membuka kembali akses POS.
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 10000])
        ->assertOk()
        ->assertJsonPath('status', 'open');
    payCashDrawerTest($this, 'OPEN-2')->assertOk();
});

it('closes a shift after midnight using the active session and business-day cutoff', function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])
        ->assertOk()
        ->assertJsonPath('business_date', '2026-12-25');

    $this->travelTo(Carbon::parse('2026-12-25 23:50:00', 'Asia/Jakarta'));
    payCashDrawerTest($this, 'MID-1', 20000)->assertOk();

    $this->travelTo(Carbon::parse('2026-12-25 23:55:00', 'Asia/Jakarta'));
    CashIn::create(['description' => 'Tidak dipakai drawer', 'amount' => 99999]);
    CashOut::create([
        'tanggal' => '2026-12-25',
        'description' => 'Beli es batu',
        'kategori' => 'Kitchen',
        'source' => 'Cash',
        'amount' => 5000,
    ]);
    CashOut::create([
        'tanggal' => '2026-12-25',
        'description' => 'Beli via transfer',
        'kategori' => 'Kitchen',
        'source' => 'Debit',
        'amount' => 7000,
    ]);
    Cashbon::create([
        'user_id' => $this->admin->id,
        'tanggal' => '2026-12-25',
        'jumlah' => 3000,
        'status' => 'Disetujui',
    ]);

    $this->travelTo(Carbon::parse('2026-12-26 00:30:00', 'Asia/Jakarta'));
    payCashDrawerTest($this, 'MID-2', 20000)->assertOk();
    payCashDrawerTest($this, 'MID-3', 40000, 'QRIS', 2)->assertOk();

    // expected = 100000 + 20000 + 20000 - (5000 cash out + 3000 kasbon sebagai cash out) = 132000
    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 132000])
        ->assertOk()
        ->assertJsonPath('breakdown.opening_balance', 100000)
        ->assertJsonPath('breakdown.total_sales', 80000)
        ->assertJsonPath('breakdown.cash_sales', 40000)
        ->assertJsonPath('breakdown.qris_sales', 40000)
        ->assertJsonPath('breakdown.transfer_sales', 0)
        ->assertJsonPath('breakdown.cash_out_cash', 8000)
        ->assertJsonPath('breakdown.expected_balance', 132000)
        ->assertJsonPath('breakdown.closing_balance', 132000)
        ->assertJsonPath('breakdown.difference', 0);

    expect(Transaction::where('order_id', 'MID-2')->exists())->toBeTrue();

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null
                    && abs((float) $row['omset'] - 80000.0) < 0.01
                    && abs((float) $row['cash'] - 40000.0) < 0.01
                    && abs((float) $row['qris'] - 40000.0) < 0.01
                    && abs((float) $row['opening_balance'] - 100000.0) < 0.01
                    && abs((float) $row['closing_balance'] - 132000.0) < 0.01
                    && abs((float) $row['expected_balance'] - 132000.0) < 0.01
                    && abs((float) $row['difference']) < 0.01;
            })
        );

    $this->actingAs($this->admin)->get('/report/2026-12-26/2026-12-26')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-26');

                return $row !== null && abs((float) $row['omset']) < 0.01;
            })
        );

    // Setelah cutoff 05:00, hari operasional baru tidak lagi membaca drawer 25 Des yang sudah tutup.
    $this->travelTo(Carbon::parse('2026-12-26 05:01:00', 'Asia/Jakarta'));
    $this->getJson('/api/start-open-cash-drawer')
        ->assertOk()
        ->assertJsonPath('status', 'none')
        ->assertJsonPath('business_date', '2026-12-26');
});

it('reports total omset, cash, qris, and transfer in drawer breakdown', function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 0])->assertOk();

    payCashDrawerTest($this, 'PAY-CASH', 20000, 'CASH')->assertOk();
    payCashDrawerTest($this, 'PAY-QRIS', 20000, 'QRIS')->assertOk();
    payCashDrawerTest($this, 'PAY-TRANSFER', 20000, 'TRANSFER')->assertOk();

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 20000])
        ->assertOk()
        ->assertJsonPath('breakdown.total_sales', 60000)
        ->assertJsonPath('breakdown.cash_sales', 20000)
        ->assertJsonPath('breakdown.qris_sales', 20000)
        ->assertJsonPath('breakdown.transfer_sales', 20000)
        ->assertJsonPath('breakdown.expected_balance', 20000)
        ->assertJsonPath('breakdown.difference', 0);
});
