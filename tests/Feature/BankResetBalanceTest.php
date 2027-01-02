<?php

use App\Models\BankAccount;
use App\Models\BankMutation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('resets bank balance to only mutations since the selected start date', function () {
    $admin = User::create([
        'name' => 'Admin Bank Reset',
        'nip' => 980,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $employee = User::create([
        'name' => 'Kasir Bank Reset',
        'nip' => 981,
        'role' => 'kasir',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $bank = BankAccount::create([
        'name' => 'BCA Reset',
        'type' => 'bank',
        'opening_balance' => 10000,
        'current_balance' => 15000,
        'is_active' => true,
    ]);

    foreach ([
        ['2026-12-31', 'credit', 10000],
        ['2026-12-31', 'debit', 5000],
        ['2027-01-01', 'credit', 20000],
        ['2027-01-02', 'debit', 3000],
    ] as [$tanggal, $type, $amount]) {
        BankMutation::create([
            'bank_account_id' => $bank->id,
            'tanggal' => $tanggal,
            'type' => $type,
            'amount' => $amount,
            'description' => 'Test ' . $type,
        ]);
    }

    $this->actingAs($employee)
        ->post("/cash-flow/bank-accounts/{$bank->id}/reset-balance", ['start_date' => '2027-01-01'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->post("/cash-flow/bank-accounts/{$bank->id}/reset-balance", ['start_date' => '2027-01-01'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $bank->refresh();
    expect((int) $bank->opening_balance)->toBe(0)
        ->and((int) $bank->current_balance)->toBe(17000)
        ->and($bank->balance_start_date->toDateString())->toBe('2027-01-01');

    // Mutasi sebelum tanggal reset ditolak.
    $this->actingAs($admin)
        ->post("/cash-flow/bank-accounts/{$bank->id}/mutations", [
            'tanggal' => '2026-12-31',
            'type' => 'credit',
            'amount' => 1000,
            'description' => 'Mutasi lama',
        ])
        ->assertSessionHasErrors('tanggal');
});
