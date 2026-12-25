<?php

use App\Models\Bahan;
use App\Models\BahanBaku;
use App\Models\Cashbon;
use App\Models\CashOut;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Operational;
use App\Models\Recipe;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function reconcileSale($test, string $orderId, int $quantity, string $method, int $total, int $cash = 0, int $change = 0, ?int $subTotal = null)
{
    return $test->postJson('/api/transactions/process', [
        'transaction_id' => $orderId,
        'type' => 'DINE_IN',
        'payment_method' => $method,
        'cash' => $cash,
        'change' => $change,
        'total' => $total,
        'sub_total' => $subTotal ?? $total,
        'discount' => 0,
        'items' => [['menu_id' => $test->menu->id, 'quantity' => $quantity]],
    ]);
}

it('reconciles sales, stock purchases, non-stock cash out, waste, cashbon, drawer cash, and profit', function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $admin = User::create([
        'name' => 'Admin Rekonsiliasi',
        'nip' => 993,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $category = Category::create(['name' => 'Drink', 'position' => 0]);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi Rekon',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 100,
        'is_active' => true,
        'is_online' => false,
    ]);

    $coffee = BahanBaku::create([
        'kode' => 'KOPI-REKON',
        'name' => 'Kopi Rekon',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
    $cup = BahanBaku::create([
        'kode' => 'CUP-REKON',
        'name' => 'Cup Rekon',
        'harga' => 500,
        'per_unit' => 1,
        'stock' => 20,
        'satuan' => 'Pcs',
    ]);

    $recipe = Recipe::create([
        'menu_id' => $this->menu->id,
        'instructions' => 'Base',
        'variant_options_id' => null,
    ]);
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $coffee->id, 'jumlah' => 10, 'satuan' => 'Gram']);
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $cup->id, 'jumlah' => 1, 'satuan' => 'Pcs']);

    Operational::create(['name' => 'Listrik', 'description' => '', 'harga' => 3100000]);

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 500000])->assertOk();

    $this->travelTo(Carbon::parse('2026-12-25 10:10:00', 'Asia/Jakarta'));
    reconcileSale($this, 'REKON-CASH', 2, 'CASH', 40000, 50000, 10000)->assertOk();

    $this->travelTo(Carbon::parse('2026-12-25 10:15:00', 'Asia/Jakarta'));
    reconcileSale($this, 'REKON-QRIS', 1, 'QRIS', 20000)->assertOk();

    // Pembelian bahan: kirim total palsu 1, server harus hitung 20.000 dari rincian.
    $this->travelTo(Carbon::parse('2026-12-25 10:20:00', 'Asia/Jakarta'));
    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'kategori' => 'Bar',
        'description' => 'Beli kopi',
        'total' => 1,
        'rows' => [[
            'bahan_baku_id' => $coffee->id,
            'quantity' => 20,
            'harga' => 20000,
            'per_unit' => 20,
        ]],
    ])->assertCreated()->assertJsonPath('data.amount', 20000);

    $this->travelTo(Carbon::parse('2026-12-25 10:25:00', 'Asia/Jakarta'));
    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'kategori' => 'Lainnya',
        'description' => 'Bayar ojek',
        'total' => 15000,
        'rows' => [],
    ])->assertCreated();

    $this->travelTo(Carbon::parse('2026-12-25 10:30:00', 'Asia/Jakarta'));
    Cashbon::create([
        'user_id' => $admin->id,
        'tanggal' => '2026-12-25',
        'jumlah' => 30000,
        'status' => 'Disetujui',
    ]);

    $this->travelTo(Carbon::parse('2026-12-25 10:35:00', 'Asia/Jakarta'));
    $this->postJson('/api/wastes', [
        'bahan_baku_id' => $coffee->id,
        'quantity' => 5,
        'note' => 'Tumpah',
    ])->assertCreated();

    expect((float) $coffee->fresh()->stock)->toBe(85.0)
        ->and((float) $cup->fresh()->stock)->toBe(17.0)
        ->and((int) $this->menu->fresh()->stock)->toBe(97);

    // expected = 500000 + 40000 cash sale - (20000 beli kopi + 15000 ojek + 30000 kasbon cash out) = 475000
    $this->travelTo(Carbon::parse('2026-12-25 10:40:00', 'Asia/Jakarta'));
    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 475000])
        ->assertOk()
        ->assertJsonPath('breakdown.opening_balance', 500000)
        ->assertJsonPath('breakdown.total_sales', 60000)
        ->assertJsonPath('breakdown.cash_sales', 40000)
        ->assertJsonPath('breakdown.qris_sales', 20000)
        ->assertJsonPath('breakdown.transfer_sales', 0)
        ->assertJsonPath('breakdown.cash_out_cash', 65000)
        ->assertJsonPath('breakdown.expected_balance', 475000)
        ->assertJsonPath('breakdown.closing_balance', 475000)
        ->assertJsonPath('breakdown.difference', 0);

    expect(CashOut::where('source', 'Cash')->sum('amount'))->toBe(65000)
        ->and(CashOut::where('description', 'Kasbon pegawai')->count())->toBe(1);

    $this->withoutVite();
    $this->actingAs($admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('total_subtotal', fn ($v) => abs((float) $v - 60000.0) < 0.01)
            ->where('total_cash_out_cash', fn ($v) => abs((float) $v - 65000.0) < 0.01)
            ->where('total_cashbon', fn ($v) => abs((float) $v - 30000.0) < 0.01)
            ->where('total_waste', fn ($v) => abs((float) $v - 5000.0) < 0.01)
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null
                    && abs((float) $row['omset'] - 60000.0) < 0.01
                    && abs((float) $row['cash'] - 40000.0) < 0.01
                    && abs((float) $row['qris'] - 20000.0) < 0.01
                    && abs((float) $row['cost_bahan'] - 31500.0) < 0.01
                    && abs((float) $row['cost_waste'] - 5000.0) < 0.01
                    && abs((float) $row['cost_operational'] - 100000.0) < 0.01
                    && abs((float) $row['cost_gaji']) < 0.01
                    && abs((float) $row['opening_balance'] - 500000.0) < 0.01
                    && abs((float) $row['closing_balance'] - 475000.0) < 0.01
                    && abs((float) $row['expected_balance'] - 475000.0) < 0.01
                    && abs((float) $row['difference']) < 0.01;
            })
        );
});

it('rejects tampered transaction totals before touching stock', function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $user = User::create([
        'name' => 'Admin Rekon 2',
        'nip' => 994,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $category = Category::create(['name' => 'Coffee', 'position' => 0]);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi Rekon 2',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 10,
        'is_active' => true,
        'is_online' => false,
    ]);
    $coffee = BahanBaku::create([
        'kode' => 'KOPI-REKON2',
        'name' => 'Kopi Rekon 2',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
    $recipe = Recipe::create([
        'menu_id' => $this->menu->id,
        'instructions' => 'Base',
        'variant_options_id' => null,
    ]);
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $coffee->id, 'jumlah' => 10, 'satuan' => 'Gram']);

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 0])->assertOk();

    reconcileSale($this, 'TAMPER-1', 1, 'CASH', 1000, 1000, 0)
        ->assertStatus(422)
        ->assertJsonValidationErrors('sub_total');

    reconcileSale($this, 'TAMPER-2', 1, 'CASH', 15000, 15000, 0, 20000)
        ->assertStatus(422)
        ->assertJsonValidationErrors('total');

    reconcileSale($this, 'TAMPER-3', 1, 'CASH', 20000, 10000, 0)
        ->assertStatus(422)
        ->assertJsonValidationErrors('cash');

    reconcileSale($this, 'TAMPER-4', 1, 'CASH', 20000, 50000, 10000)
        ->assertStatus(422)
        ->assertJsonValidationErrors('change');

    expect(Transaction::count())->toBe(0)
        ->and((float) $coffee->fresh()->stock)->toBe(100.0)
        ->and((int) $this->menu->fresh()->stock)->toBe(10);
});
