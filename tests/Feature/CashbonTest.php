<?php

use App\Models\BankAccount;
use App\Models\Cashbon;
use App\Models\CashDrawer;
use App\Models\CashOut;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('generates a unique kode when an employee requests cashbon', function () {
    $employee = User::create([
        'name' => 'Pegawai',
        'nip' => 100,
        'role' => 'kasir',
        'base_gaji' => 2600000,
        'password' => 'secret',
    ]);

    $this->actingAs($employee)
        ->post('/cashbon/request', ['amount' => 50000, 'source' => 'Cash'])
        ->assertRedirect();

    $cashbon = Cashbon::firstOrFail();
    expect($cashbon->status)->toBe('Diajukan')
        ->and($cashbon->source)->toBe('Cash')
        ->and((float) $cashbon->jumlah)->toBe(50000.0)
        ->and($cashbon->kode)->toMatch('/^CB-\d{8}-[A-Z0-9]{6}$/');
});

it('allows admin to approve or reject a submitted cashbon', function () {
    $admin = User::create([
        'name' => 'Admin',
        'nip' => 101,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $employee = User::create([
        'name' => 'Pegawai',
        'nip' => 102,
        'role' => 'kasir',
        'base_gaji' => 2600000,
        'password' => 'secret',
    ]);

    $cashbon = Cashbon::create([
        'user_id' => $employee->id,
        'tanggal' => now()->toDateString(),
        'jumlah' => 50000,
        'status' => 'Diajukan',
    ]);

    $this->withoutVite();
    $this->actingAs($admin)->get('/cashbon')->assertOk();
    $this->actingAs($employee)->get('/cashbon')->assertForbidden();

    $this->actingAs($employee)
        ->patch("/cashbon/{$cashbon->id}/status", ['status' => 'Disetujui'])
        ->assertForbidden();

    CashDrawer::create([
        'opening_balance' => 100000,
        'business_date' => BusinessDay::dateFor(now()),
    ]);

    $this->actingAs($admin)
        ->patch("/cashbon/{$cashbon->id}/status", ['status' => 'Disetujui', 'keterangan' => 'OK'])
        ->assertRedirect();

    expect($cashbon->fresh()->status)->toBe('Disetujui')
        ->and($cashbon->fresh()->keterangan)->toBe('OK');

    $cashOut = CashOut::where('cashbon_id', $cashbon->id)->firstOrFail();
    expect($cashOut->description)->toBe('Kasbon pegawai')
        ->and($cashOut->source)->toBe('Cash')
        ->and($cashOut->kategori)->toBe('Lainnya')
        ->and((int) $cashOut->amount)->toBe(50000);

    $this->actingAs($admin)
        ->patch("/cashbon/{$cashbon->id}/status", ['status' => 'Ditolak'])
        ->assertRedirect();

    expect($cashbon->fresh()->status)->toBe('Disetujui');
});

it('uses employee source choice: Cash reduces drawer, Transfer becomes Debit cash out', function () {
    $admin = User::create([
        'name' => 'Admin Source',
        'nip' => 103,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $employee = User::create([
        'name' => 'Pegawai Source',
        'nip' => 104,
        'role' => 'kasir',
        'base_gaji' => 2600000,
        'password' => 'secret',
    ]);

    $bank = BankAccount::create([
        'name' => 'BCA Kasbon',
        'type' => 'bank',
        'opening_balance' => 100000,
        'current_balance' => 100000,
        'is_active' => true,
    ]);
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();

    $this->actingAs($employee)
        ->post('/cashbon/request', [
            'amount' => 25000,
            'source' => 'Transfer',
            'bank_account_id' => $bank->id,
        ])
        ->assertRedirect();

    $cashbon = Cashbon::firstOrFail();
    expect($cashbon->source)->toBe('Transfer')
        ->and($cashbon->bank_account_id)->toBeNull();

    // Admin wajib memilih rekening sumber aktif saat approval Transfer.
    $this->actingAs($admin)
        ->patch("/cashbon/{$cashbon->id}/status", ['status' => 'Disetujui'])
        ->assertSessionHas('error');
    expect($cashbon->fresh()->status)->toBe('Diajukan')
        ->and(CashOut::where('cashbon_id', $cashbon->id)->exists())->toBeFalse();

    $this->actingAs($admin)
        ->patch("/cashbon/{$cashbon->id}/status", [
            'status' => 'Disetujui',
            'bank_account_id' => $bank->id,
        ])
        ->assertRedirect();

    expect((int) $cashbon->fresh()->bank_account_id)->toBe($bank->id);

    $cashOut = CashOut::where('cashbon_id', $cashbon->id)->firstOrFail();
    expect($cashOut->source)->toBe('Debit')
        ->and($cashOut->description)->toBe('Kasbon pegawai')
        ->and((int) $cashOut->amount)->toBe(25000)
        ->and((int) $cashOut->bank_account_id)->toBe($bank->id)
        ->and((float) $bank->fresh()->current_balance)->toBe(75000.0);

    // Transfer tidak mengurangi expected cash drawer.
    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 100000])
        ->assertOk()
        ->assertJsonPath('breakdown.cash_out_cash', 0)
        ->assertJsonPath('breakdown.expected_balance', 100000)
        ->assertJsonPath('breakdown.difference', 0);

    // Request tanpa source ditolak.
    $this->actingAs($employee)
        ->post('/cashbon/request', ['amount' => 10000])
        ->assertSessionHasErrors('source');
});
