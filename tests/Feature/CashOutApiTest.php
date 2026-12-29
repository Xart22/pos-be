<?php

use App\Models\BahanBaku;
use App\Models\BankAccount;
use App\Models\CashOut;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates a cash out purchase via public API and updates stock, average cost, movement, and drawer', function () {
    $bahan = BahanBaku::create([
        'kode' => 'SUSU-API',
        'name' => 'Susu API',
        'harga' => 10000,
        'per_unit' => 10,
        'stock' => 100,
        'satuan' => 'Mililiter',
    ]);

    $this->getJson('/api/cash-outs/ingredients')
        ->assertOk()
        ->assertJsonFragment(['kode' => 'SUSU-API', 'name' => 'Susu API']);

    $bank = BankAccount::create([
        'name' => 'BCA Test',
        'type' => 'bank',
        'opening_balance' => 100000,
        'current_balance' => 100000,
        'is_active' => true,
    ]);
    $this->getJson('/api/cash-outs/bank-accounts')
        ->assertOk()
        ->assertJsonFragment(['name' => 'BCA Test']);

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();

    // 10 pack @ 55.000, isi 10 ml per pack. Unit cost lama 1.000/ml, baru 5.500/ml.
    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'kategori' => 'Kitchen',
        'description' => 'Restock susu',
        'total' => 55000,
        'rows' => [[
            'bahan_baku_id' => $bahan->id,
            'quantity' => 10,
            'harga' => 55000,
            'per_unit' => 10,
        ]],
    ])->assertCreated()
        ->assertJsonPath('data.amount', 55000)
        ->assertJsonPath('data.source', 'Cash')
        ->assertJsonPath('data.tanggal', now()->toDateString());

    $bahan->refresh();
    expect((float) $bahan->stock)->toBe(110.0)
        ->and((int) $bahan->harga)->toBe(14091)
        ->and((float) $bahan->per_unit)->toBe(10.0);

    $movement = StockMovement::where('type', 'purchase')->firstOrFail();
    expect((float) $movement->quantity)->toBe(10.0)
        ->and((float) $movement->stock_before)->toBe(100.0)
        ->and((float) $movement->stock_after)->toBe(110.0)
        ->and($movement->reference_type)->toBe(CashOut::class);

    // Cash out Debit menambah stok tapi tidak mengurangi expected drawer.
    $this->postJson('/api/cash-outs', [
        'source' => 'Debit',
        'kategori' => 'Bar',
        'description' => 'Restock transfer',
        'total' => 10000,
        'bank_account_id' => $bank->id,
        'rows' => [[
            'bahan_baku_id' => $bahan->id,
            'quantity' => 10,
            'harga' => 10000,
            'per_unit' => 10,
        ]],
    ])->assertCreated();

    expect((float) $bahan->fresh()->stock)->toBe(120.0)
        ->and((float) $bank->fresh()->current_balance)->toBe(90000.0);

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 45000])
        ->assertOk()
        ->assertJsonPath('breakdown.expected_balance', 45000)
        ->assertJsonPath('breakdown.cash_out_cash', 55000)
        ->assertJsonPath('breakdown.difference', 0);

    $this->getJson('/api/cash-outs')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('records non-stock cash out without changing stock and reduces cash drawer expected', function () {
    $bahan = BahanBaku::create([
        'kode' => 'STOK-TETAP',
        'name' => 'Stok Tetap',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Pcs',
    ]);

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();

    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'kategori' => 'Operasional',
        'description' => 'Bayar ojek',
        'total' => 15000,
        'rows' => [],
    ])->assertCreated()
        ->assertJsonPath('data.amount', 15000)
        ->assertJsonPath('data.description', 'Bayar ojek');

    $cashOut = CashOut::firstOrFail();
    expect($cashOut->bahan_baku_id)->toBeNull()
        ->and((float) $bahan->fresh()->stock)->toBe(100.0)
        ->and(StockMovement::count())->toBe(0);

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 85000])
        ->assertOk()
        ->assertJsonPath('breakdown.expected_balance', 85000)
        ->assertJsonPath('breakdown.cash_out_cash', 15000)
        ->assertJsonPath('breakdown.difference', 0);
});

it('filters cash outs to the active drawer session only when requested', function () {
    $old = CashOut::create([
        'tanggal' => now()->subDay()->toDateString(),
        'description' => 'Cash out sesi lama',
        'kategori' => 'Lainnya',
        'source' => 'Cash',
        'amount' => 5000,
    ]);
    \Illuminate\Support\Facades\DB::table('cash_outs')->where('id', $old->id)->update([
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);

    // Tanpa drawer aktif, session=active mengembalikan kosong.
    $this->getJson('/api/cash-outs?session=active')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();
    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'kategori' => 'Lainnya',
        'description' => 'Cash out sesi aktif',
        'total' => 10000,
        'rows' => [],
    ])->assertCreated();

    $this->getJson('/api/cash-outs?session=active')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.description', 'Cash out sesi aktif');

    // Tanpa parameter session, history lama tetap tersedia untuk web.
    $this->getJson('/api/cash-outs')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 90000])->assertOk();

    $this->getJson('/api/cash-outs?session=active')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('rejects POS cash out with Cash source when no drawer is active', function () {
    $bahan = BahanBaku::create([
        'kode' => 'TANPA-DRAWER',
        'name' => 'Tanpa Drawer',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 10,
        'satuan' => 'Pcs',
    ]);

    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'kategori' => 'Operasional',
        'description' => 'Bayar ojek',
        'total' => 15000,
        'rows' => [],
    ])->assertStatus(422)->assertJsonValidationErrors('cash_drawer');

    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'kategori' => 'Bar',
        'description' => 'Beli bahan',
        'total' => 1000,
        'rows' => [[
            'bahan_baku_id' => $bahan->id,
            'quantity' => 1,
            'harga' => 1000,
            'per_unit' => 1,
        ]],
    ])->assertStatus(422)->assertJsonValidationErrors('cash_drawer');

    expect((float) $bahan->fresh()->stock)->toBe(10.0)
        ->and(CashOut::count())->toBe(0);
});

it('validates cash out API payload', function () {
    $this->postJson('/api/cash-outs', [
        'source' => 'Transfer',
    ])->assertStatus(422)->assertJsonValidationErrors(['source', 'total']);

    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'total' => 1000,
        'description' => '',
        'rows' => [],
    ])->assertStatus(422)->assertJsonValidationErrors(['description']);

    $this->postJson('/api/cash-outs', [
        'source' => 'Cash',
        'total' => 0,
        'description' => 'Bayar parkir',
        'rows' => [],
    ])->assertStatus(422)->assertJsonValidationErrors(['total']);
});
