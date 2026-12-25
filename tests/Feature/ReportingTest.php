<?php

use App\Models\Absensi;
use App\Models\Bahan;
use App\Models\BahanBaku;
use App\Models\Cashbon;
use App\Models\CashDrawer;
use App\Models\CashOut;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Operational;
use App\Models\Recipe;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::create([
        'name' => 'Admin Report',
        'nip' => 910,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->employee = User::create([
        'name' => 'Pegawai Report',
        'nip' => 911,
        'role' => 'kasir',
        'base_gaji' => 2600000,
        'password' => 'secret',
    ]);
    $this->withToken($this->admin->createToken('test')->plainTextToken);

    CashDrawer::create([
        'opening_balance' => 100000,
        'business_date' => BusinessDay::dateFor(now()),
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);

    $category = Category::create(['name' => 'Drink', 'position' => 0]);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi Report',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 50,
        'is_active' => true,
        'is_online' => false,
    ]);

    $this->coffee = BahanBaku::create([
        'kode' => 'KOPI-R',
        'name' => 'Kopi Report',
        'harga' => 10000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
    $this->cup = BahanBaku::create([
        'kode' => 'CUP-R',
        'name' => 'Cup Report',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 10,
        'satuan' => 'Pcs',
        'is_redeem_excluded' => true,
    ]);

    $recipe = Recipe::create([
        'menu_id' => $this->menu->id,
        'instructions' => 'Base',
        'variant_options_id' => null,
    ]);
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $this->coffee->id, 'jumlah' => 10, 'satuan' => 'Gram']);
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $this->cup->id, 'jumlah' => 1, 'satuan' => 'Pcs']);

    $absensi = new Absensi();
    $absensi->user_id = $this->employee->id;
    $absensi->tanggal = now()->toDateString();
    $absensi->shift = 'Pagi';
    $absensi->status = 'Hadir';
    $absensi->save();

    Cashbon::create([
        'user_id' => $this->employee->id,
        'tanggal' => now('Asia/Jakarta')->toDateString(),
        'jumlah' => 30000,
        'status' => 'Disetujui',
    ]);

    Operational::create([
        'name' => 'Listrik',
        'description' => '',
        'harga' => 3100000,
    ]);
});

function processNormalForReport($test, string $orderId, int $quantity, int $total = 40000)
{
    return $test->postJson('/api/transactions/process', [
        'transaction_id' => $orderId,
        'type' => 'DINE_IN',
        'payment_method' => 'CASH',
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

it('uses HPP snapshots in report and includes only non-excluded redeem ingredients', function () {
    processNormalForReport($this, 'RPT-N1', 2)->assertOk();

    $this->postJson('/api/redeem/process', [
        'transaction_id' => 'RPT-R1',
        'type' => 'DINE_IN',
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
        ]],
    ])->assertCreated();

    // Changing master price must not change historical HPP.
    $this->coffee->update(['harga' => 99999]);

    $this->withoutVite();
    $response = $this->actingAs($this->admin)->get('/report');
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('report/page')
        ->where('data_omset_daily', function ($rows) {
            $rows = collect($rows);
            $expectedOperational = (3100000 / now()->daysInMonth) * now()->day;

            return abs($rows->sum('cost_bahan') - 302000.0) < 0.01
                && abs($rows->sum('cost_operational') - $expectedOperational) < 0.01;
        })
        ->where('sum_ingredients', function ($items) {
            $items = collect($items)->keyBy('bahan_baku_id');
            return count($items) === 2
                && (float) $items[$this->coffee->id]['quantity'] === 20.0
                && (float) $items[$this->coffee->id]['cost'] === 200000.0
                && (float) $items[$this->cup->id]['quantity'] === 2.0
                && (float) $items[$this->cup->id]['cost'] === 2000.0;
        })
        ->where('redem_ingredients', function ($items) {
            $items = collect($items)->keyBy('bahan_baku_id');
            return count($items) === 1
                && (float) $items[$this->coffee->id]['quantity'] === 10.0
                && (float) $items[$this->coffee->id]['cost'] === 100000.0;
        })
    );
});

it('excludes canceled transactions and calculates dashboard salary and operational cost correctly', function () {
    processNormalForReport($this, 'DASH-N1', 2)->assertOk();

    Transaction::create([
        'order_id' => 'DASH-CANCEL',
        'user_id' => $this->admin->id,
        'type' => 'DINE_IN',
        'status' => 'CANCEL',
        'customer_name' => 'Cancel',
        'payment_method' => 'CASH',
        'cash' => 0,
        'change' => 0,
        'discount' => 0,
        'sub_total' => 99999,
        'total_price' => 99999,
    ]);

    $expectedOperational = (3100000 / now()->daysInMonth) * now()->day;

    $this->withoutVite();
    $response = $this->actingAs($this->admin)->get('/dashboard');
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/dashboard')
        ->where('totalGajiAll', fn ($v) => abs((float) $v - 70000.0) < 0.01)
        ->where('totalOperational', fn ($v) => abs((float) $v - $expectedOperational) < 0.01)
        ->where('omsetToday', fn ($v) => abs((float) $v - 40000.0) < 0.01)
        ->where('jumlahTransaksiToday', 1)
        ->where('totalTransaksiCash', fn ($v) => abs((float) $v - 40000.0) < 0.01)
        ->where('totalTransaksiQris', fn ($v) => abs((float) $v) < 0.01)
    );
});

it('reports cashbon, cash out breakdown, and closing cash drawer accurately', function () {
    processNormalForReport($this, 'FLOW-N1', 1, 20000)->assertOk();

    CashOut::create([
        'tanggal' => now('Asia/Jakarta')->toDateString(),
        'description' => 'Beli bahan',
        'kategori' => 'Bar',
        'source' => 'Cash',
        'amount' => 10000,
    ]);

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 75000])
        ->assertOk()
        ->assertJsonPath('breakdown.expected_balance', 80000)
        ->assertJsonPath('breakdown.difference', -5000);

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 70000])->assertStatus(400);

    $this->withoutVite();
    $response = $this->actingAs($this->admin)->get('/report');
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('report/page')
        ->where('total_cashbon', fn ($v) => abs((float) $v - 30000.0) < 0.01)
        ->where('total_cash_out_cash', fn ($v) => abs((float) $v - 40000.0) < 0.01)
        ->where('total_cash_out_debit', fn ($v) => abs((float) $v) < 0.01)
        ->where('total_subtotal', fn ($v) => abs((float) $v - 20000.0) < 0.01)
        ->where('total_discount', fn ($v) => abs((float) $v) < 0.01)
        ->where('total_redeem_count', 0)
        ->where('data_omset_daily', function ($rows) {
            $row = collect($rows)->firstWhere('date', now()->toDateString());

            return $row !== null
                && abs((float) $row['cash'] - 20000.0) < 0.01
                && abs((float) $row['closing_balance'] - 75000.0) < 0.01
                && abs((float) $row['expected_balance'] - 80000.0) < 0.01
                && abs((float) $row['difference'] + 5000.0) < 0.01;
        })
    );
});

it('uses snapshot ingredients in stock opname and excludes canceled transactions', function () {
    processNormalForReport($this, 'SO-N1', 2)->assertOk();

    $this->postJson('/api/redeem/process', [
        'transaction_id' => 'SO-R1',
        'type' => 'DINE_IN',
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
        ]],
    ])->assertCreated();

    processNormalForReport($this, 'SO-CANCEL', 1, 20000)->assertOk();
    Transaction::where('order_id', 'SO-CANCEL')->update(['status' => 'CANCEL']);

    $this->coffee->update(['harga' => 99999]);

    $this->withoutVite();
    $response = $this->actingAs($this->admin)->get('/stock-opname');
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('stock-opname/page')
        ->where('sum_ingredients', function ($items) {
            $items = collect($items)->keyBy('bahan_baku_id');
            return count($items) === 2
                && (float) $items[$this->coffee->id]['quantity'] === 30.0
                && (float) $items[$this->coffee->id]['cost'] === 300000.0
                && (float) $items[$this->cup->id]['quantity'] === 2.0
                && (float) $items[$this->cup->id]['cost'] === 2000.0;
        })
    );
});
