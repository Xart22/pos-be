<?php

use App\Models\Operational;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('stores cash in and operational entries', function () {
    $admin = User::create([
        'name' => 'Admin',
        'nip' => 902,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $this->actingAs($admin)->post('/cash-flow/cash-in', [
        'description' => 'Modal tambahan',
        'amount' => 50000,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->actingAs($admin)->post('/cash-flow/operational', [
        'name' => 'Listrik',
        'harga' => 100000,
        'deskripsi' => 'Biaya bulanan',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseHas('cash_ins', ['description' => 'Modal tambahan', 'amount' => 50000]);
    $cashIn = \App\Models\CashIn::firstOrFail();
    $this->actingAs($admin)->put("/cash-flow/cash-in/{$cashIn->id}", [
        'description' => 'Modal update',
        'amount' => 75000,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('cash_ins', ['id' => $cashIn->id, 'description' => 'Modal update', 'amount' => 75000]);

    $operational = Operational::firstOrFail();
    expect($operational->name)->toBe('Listrik')
        ->and((float) $operational->harga)->toBe(100000.0)
        ->and($operational->description)->toBe('Biaya bulanan');

    $this->actingAs($admin)->put("/cash-flow/operational/{$operational->id}", [
        'name' => 'Listrik Update',
        'harga' => 120000,
        'deskripsi' => 'Update',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($operational->fresh()->name)->toBe('Listrik Update')
        ->and((float) $operational->fresh()->harga)->toBe(120000.0)
        ->and($operational->fresh()->description)->toBe('Update');

    $this->actingAs($admin)->delete("/cash-flow/operational/{$operational->id}")->assertRedirect();
    $this->assertDatabaseMissing('operationals', ['id' => $operational->id]);

    $this->actingAs($admin)->delete("/cash-flow/cash-in/{$cashIn->id}")->assertRedirect();
    $this->assertDatabaseMissing('cash_ins', ['id' => $cashIn->id]);

    $this->withoutVite();
    $this->actingAs($admin)->get('/cash-flow/cash-in')->assertOk();
    $this->actingAs($admin)->get('/cash-flow/operational')->assertOk();
});
