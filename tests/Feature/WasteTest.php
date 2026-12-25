<?php

use App\Models\BahanBaku;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Waste;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::create([
        'name' => 'Admin Waste',
        'nip' => 960,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->bahan = BahanBaku::create([
        'kode' => 'WASTE-TEST',
        'name' => 'Bahan Waste',
        'harga' => 10000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
});

it('records waste, reduces stock, logs movement, and rejects insufficient stock', function () {
    $today = now()->toDateString();

    $this->actingAs($this->admin)->post('/waste', [
        'tanggal' => $today,
        'bahan_baku_id' => $this->bahan->id,
        'quantity' => 10,
        'note' => 'Tumpah',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect((float) $this->bahan->fresh()->stock)->toBe(90.0);
    $waste = Waste::firstOrFail();
    expect((float) $waste->total_cost)->toBe(100000.0)
        ->and($waste->note)->toBe('Tumpah');

    $movement = StockMovement::where('type', 'waste')->firstOrFail();
    expect((float) $movement->quantity)->toBe(-10.0)
        ->and((float) $movement->stock_before)->toBe(100.0)
        ->and((float) $movement->stock_after)->toBe(90.0);

    $this->actingAs($this->admin)->post('/waste', [
        'tanggal' => $today,
        'bahan_baku_id' => $this->bahan->id,
        'quantity' => 95,
        'note' => 'Terlalu banyak',
    ])->assertSessionHasErrors('quantity');

    expect((float) $this->bahan->fresh()->stock)->toBe(90.0)
        ->and(Waste::count())->toBe(1);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/waste')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waste/page')
            ->has('wastes', 1)
            ->where('wastes.0.note', 'Tumpah')
        );
});

it('records waste via public POS API and includes it in report', function () {
    $today = now()->toDateString();

    $this->postJson('/api/wastes', [
        'bahan_baku_id' => $this->bahan->id,
        'quantity' => 5,
        'note' => 'Kadaluarsa',
    ])->assertCreated();

    expect((float) $this->bahan->fresh()->stock)->toBe(95.0);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/report')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('total_waste', fn ($v) => abs((float) $v - 50000.0) < 0.01)
            ->where('data_omset_daily', function ($rows) use ($today) {
                $row = collect($rows)->firstWhere('date', $today);
                return $row !== null && abs((float) $row['cost_waste'] - 50000.0) < 0.01;
            })
        );
});
