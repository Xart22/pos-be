<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('protects api routes and supports login, me, logout, and change password', function () {
    $user = User::create([
        'name' => 'API User',
        'nip' => 930,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $this->getJson('/api/me')->assertUnauthorized();
    $this->getJson('/api/transactions/order-number')->assertOk();

    $login = $this->postJson('/api/login', [
        'nip' => '930',
        'password' => 'secret',
    ]);

    $login->assertOk()->assertJsonStructure(['message', 'user', 'token']);
    $token = $login->json('token');
    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('user.id', $user->id);

    $this->withToken($token)->postJson('/api/change-password', [
        'current_password' => 'secret',
        'new_password' => 'newsecret',
    ])->assertOk();

    expect(Hash::check('newsecret', $user->fresh()->password))->toBeTrue();

    $this->withToken($token)->postJson('/api/change-password', [
        'current_password' => 'wrong',
        'new_password' => 'another',
    ])->assertStatus(400);

    $this->withToken($token)->postJson('/api/logout')->assertOk();
    $this->assertDatabaseCount('personal_access_tokens', 0);
    $this->app['auth']->forgetGuards();
    $this->app['session']->flush();
    $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
});
