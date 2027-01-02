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

it('uses current month non-cash sales and ignores settlement credits from previous months', function () {
    $admin = User::create([
        'name' => 'Admin Bank Reset 2',
        'nip' => 982,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $bank = BankAccount::create([
        'name' => 'BCA Reset 2',
        'type' => 'bank',
        'opening_balance' => 500000,
        'current_balance' => 500000,
        'is_active' => true,
    ]);

    \App\Models\Transaction::create([
        'order_id' => 'S-RESET-1',
        'user_id' => $admin->id,
        'type' => 'TAKE_AWAY',
        'status' => 'PROCESS',
        'payment_status' => 'PAID',
        'customer_name' => 'Test',
        'payment_method' => 'QRIS',
        'cash' => 0,
        'change' => 0,
        'discount' => 0,
        'sub_total' => 100000,
        'total_price' => 100000,
        'paid_at' => '2027-01-01 10:00:00',
    ]);

    BankMutation::create([
        'bank_account_id' => $bank->id,
        'tanggal' => '2027-01-02',
        'type' => 'credit',
        'amount' => 150000,
        'reference_type' => \App\Models\PaymentSettlement::class,
        'reference_id' => 1,
        'description' => 'Settlement lintas bulan',
    ]);
    BankMutation::create([
        'bank_account_id' => $bank->id,
        'tanggal' => '2027-01-02',
        'type' => 'debit',
        'amount' => 40000,
        'description' => 'Cash out debit',
    ]);

    $this->actingAs($admin)
        ->post("/cash-flow/bank-accounts/{$bank->id}/reset-balance", ['start_date' => '2027-01-01'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $bank->refresh();
    expect((int) $bank->current_balance)->toBe(60000)
        ->and((int) $bank->opening_balance)->toBe(0);
});
