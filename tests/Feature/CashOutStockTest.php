<?php

use App\Models\BahanBaku;
use App\Models\CashDrawer;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('updates weighted average cost, applies new per_unit, and records purchase movement', function () {
    $admin = User::create([
        'name' => 'Admin',
        'nip' => 901,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $bahan = BahanBaku::create([
        'kode' => 'SUSU',
        'name' => 'Susu',
        'harga' => 50000,
        'per_unit' => 1000,
        'stock' => 100,
        'satuan' => 'Mililiter',
    ]);

    CashDrawer::create([
        'opening_balance' => 100000,
        'business_date' => BusinessDay::dateFor(now()),
    ]);

    $response = $this->actingAs($admin)->post('/cash-flow/cash-out', [
        'tanggal' => now()->toDateString(),
        'total' => 10000,
        'description' => 'Pembelian susu',
        'kategori' => 'Bar',
        'source' => 'Cash',
        'rows' => [[
            'bahan_baku_id' => $bahan->id,
            'quantity' => 100,
            'satuan' => 'Mililiter',
            'per_unit' => 900,
            'harga' => 90000,
            'total' => 10000,
        ]],
    ])->assertRedirect();

    $response->assertSessionHasNoErrors();
    $bahan->refresh();
    // old cost/unit = 50000/1000 = 50; new cost/unit = 90000/900 = 100
    // avg = (100*50 + 100*100) / 200 = 75; harga = 75 * 900 = 67500
    expect((float) $bahan->stock)->toBe(200.0)
        ->and((float) $bahan->per_unit)->toBe(900.0)
        ->and((float) $bahan->harga)->toBe(67500.0);

    $movement = StockMovement::where('bahan_baku_id', $bahan->id)->firstOrFail();
    expect($movement->type)->toBe('purchase')
        ->and((float) $movement->quantity)->toBe(100.0)
        ->and((float) $movement->stock_before)->toBe(100.0)
        ->and((float) $movement->stock_after)->toBe(200.0);

    $this->withoutVite();
    $this->actingAs($admin)->get('/stock-movements?type=purchase')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('stock-movements/page')
            ->has('movements', 1)
            ->where('movements.0.type', 'purchase')
        );

    $this->actingAs($admin)->get('/stock-movements?type=sale')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('movements', 0));
});
