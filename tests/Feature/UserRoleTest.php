<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('updates a user without changing waiters/helper/barista role', function () {
    $admin = User::create([
        'name' => 'Admin',
        'nip' => 980,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $this->actingAs($admin)->post('/users', [
        'name' => 'Waiter 1',
        'nip' => '981',
        'role' => 'waiters',
        'base_gaji' => 1000000,
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $waiter = User::where('nip', 981)->firstOrFail();

    $this->actingAs($admin)->put("/users/{$waiter->id}", [
        'name' => 'Waiter 1 Updated',
        'nip' => '981',
        'role' => 'waiters',
        'base_gaji' => 1200000,
        'password' => '',
        'password_confirmation' => '',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($waiter->fresh()->role)->toBe('waiters')
        ->and($waiter->fresh()->name)->toBe('Waiter 1 Updated');

    $this->actingAs($admin)->put("/users/{$waiter->id}", [
        'name' => 'Owner 1',
        'nip' => '981',
        'role' => 'owner',
        'base_gaji' => 1200000,
        'password' => '',
        'password_confirmation' => '',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($waiter->fresh()->role)->toBe('owner');
});
