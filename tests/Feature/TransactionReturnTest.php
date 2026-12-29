<?php

use App\Models\Bahan;
use App\Models\BahanBaku;
use App\Models\BankAccount;
use App\Models\BankMutation;
use App\Models\CashOut;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Recipe;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\TransactionReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $this->admin = User::create([
        'name' => 'Admin Retur',
        'nip' => 950,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->employee = User::create([
        'name' => 'Kasir Retur',
        'nip' => 951,
        'role' => 'kasir',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $category = Category::create(['name' => 'Drink', 'position' => 0, 'type' => 'bar']);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi Retur',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 100,
        'is_active' => true,
        'is_online' => false,
    ]);
    $this->coffee = BahanBaku::create([
        'kode' => 'KOPI-RETUR',
        'name' => 'Kopi Retur',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
    $this->cup = BahanBaku::create([
        'kode' => 'CUP-RETUR',
        'name' => 'Cup Retur',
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
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $this->coffee->id, 'jumlah' => 10, 'satuan' => 'Gram']);
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $this->cup->id, 'jumlah' => 1, 'satuan' => 'Pcs']);

    $this->bank = BankAccount::create([
        'name' => 'BCA Retur',
        'type' => 'bank',
        'opening_balance' => 100000,
        'current_balance' => 100000,
        'is_active' => true,
    ]);

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();
    $this->postJson('/api/transactions/process', [
        'transaction_id' => 'RETUR-1',
        'type' => 'DINE_IN',
        'payment_method' => 'CASH',
        'cash' => 50000,
        'change' => 10000,
        'total' => 40000,
        'sub_total' => 40000,
        'discount' => 0,
        'items' => [['menu_id' => $this->menu->id, 'quantity' => 2]],
    ])->assertOk();

    $this->transaction = Transaction::where('order_id', 'RETUR-1')->firstOrFail();
    $this->detail = TransactionDetail::where('transaction_id', $this->transaction->id)->firstOrFail();
});

it('handles partial return with restock, cash refund, report adjustment, and rejects over-return/void', function () {
    $this->actingAs($this->employee)->post("/transactions/{$this->transaction->id}/return", [
        'refund_method' => 'Cash',
        'reason' => 'Kurang manis',
        'items' => [[
            'transaction_detail_id' => $this->detail->id,
            'quantity' => 1,
            'restock' => true,
        ]],
    ])->assertForbidden();

    $this->actingAs($this->admin)->post("/transactions/{$this->transaction->id}/return", [
        'refund_method' => 'Cash',
        'reason' => 'Kurang manis',
        'items' => [[
            'transaction_detail_id' => $this->detail->id,
            'quantity' => 1,
            'restock' => true,
        ]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $return = TransactionReturn::firstOrFail();
    expect((float) $return->total_refund)->toBe(20000.0)
        ->and((float) $return->hpp_reversed)->toBe(10500.0)
        ->and($return->refund_method)->toBe('Cash')
        ->and($return->items()->count())->toBe(1);

    // Stok dikembalikan sebagian (1 dari 2 qty).
    expect((float) $this->coffee->fresh()->stock)->toBe(90.0)
        ->and((float) $this->cup->fresh()->stock)->toBe(19.0)
        ->and((int) $this->menu->fresh()->stock)->toBe(99);

    $movement = StockMovement::where('type', 'return')->where('reference_id', $return->id)->firstOrFail();
    expect($movement->reference_type)->toBe(TransactionReturn::class)
        ->and((float) $movement->quantity)->toBe(10.0);

    $cashOut = CashOut::where('description', 'Refund retur RETUR-1')->firstOrFail();
    expect($cashOut->source)->toBe('Cash')
        ->and((int) $cashOut->amount)->toBe(20000);

    // Return melebihi sisa ditolak.
    $this->actingAs($this->admin)->post("/transactions/{$this->transaction->id}/return", [
        'refund_method' => 'Cash',
        'reason' => 'Terlalu banyak',
        'items' => [[
            'transaction_detail_id' => $this->detail->id,
            'quantity' => 2,
            'restock' => true,
        ]],
    ])->assertSessionHasErrors('items');

    // Void ditolak kalau sudah ada retur sebagian.
    $this->actingAs($this->admin)->post("/transactions/{$this->transaction->id}/void", ['reason' => 'Coba'])
        ->assertSessionHas('error');
    expect($this->transaction->fresh()->status)->toBe('PROCESS');

    // Return page menampilkan sisa 1.
    $this->withoutVite();
    $this->actingAs($this->admin)->get("/transactions/{$this->transaction->id}/return")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('transactions/return/page')
            ->where('details.0.remaining_qty', 1)
            ->has('history', 1)
        );

    // Tutup drawer: opening 100000 + cash sale 40000 - refund cash 20000 = 120000.
    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 120000])
        ->assertOk()
        ->assertJsonPath('breakdown.expected_balance', 120000)
        ->assertJsonPath('breakdown.difference', 0);

    $this->actingAs($this->admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('total_returns', fn ($v) => abs((float) $v - 20000.0) < 0.01)
            ->where('total_return_hpp', fn ($v) => abs((float) $v - 10500.0) < 0.01)
            ->where('returns', fn ($rows) => count($rows) === 1 && $rows[0]['order_id'] === 'RETUR-1')
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null
                    && abs((float) $row['omset'] - 20000.0) < 0.01
                    && abs((float) $row['return_amount'] - 20000.0) < 0.01
                    && abs((float) $row['bar'] - 20000.0) < 0.01
                    && abs((float) $row['cost_bahan'] - 10500.0) < 0.01
                    && abs((float) $row['cost_bahan_bar'] - 10500.0) < 0.01;
            })
        );
});

it('returns remaining item without restock via Transfer and reduces bank balance without changing stock', function () {
    // Reopen drawer flow not needed for Transfer; first return non-restock for one remaining item after opening cash? Use same session (drawer still active).
    $this->actingAs($this->admin)->post("/transactions/{$this->transaction->id}/return", [
        'refund_method' => 'Transfer',
        'bank_account_id' => $this->bank->id,
        'reason' => 'Produk salah',
        'items' => [[
            'transaction_detail_id' => $this->detail->id,
            'quantity' => 1,
            'restock' => false,
        ]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $return = TransactionReturn::firstOrFail();
    expect($return->refund_method)->toBe('Transfer')
        ->and((float) $return->total_refund)->toBe(20000.0)
        ->and((float) $return->hpp_reversed)->toBe(0.0)
        ->and((float) $this->coffee->fresh()->stock)->toBe(80.0)
        ->and((float) $this->cup->fresh()->stock)->toBe(18.0)
        ->and((int) $this->menu->fresh()->stock)->toBe(98)
        ->and((float) $this->bank->fresh()->current_balance)->toBe(80000.0)
        ->and(StockMovement::where('type', 'return')->count())->toBe(0)
        ->and(BankMutation::where('type', 'debit')->count())->toBe(1);

    $this->actingAs($this->admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('total_returns', fn ($v) => abs((float) $v - 20000.0) < 0.01)
            ->where('total_return_hpp', fn ($v) => abs((float) $v) < 0.01)
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                // HPP tidak dibalikkan karena barang tidak kembali ke stok.
                return $row !== null
                    && abs((float) $row['omset'] - 20000.0) < 0.01
                    && abs((float) $row['bar'] - 20000.0) < 0.01
                    && abs((float) $row['cost_bahan'] - 21000.0) < 0.01
                    && abs((float) $row['cost_bahan_bar'] - 21000.0) < 0.01;
            })
        );
});
