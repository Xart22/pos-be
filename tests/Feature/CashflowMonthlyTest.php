<?php

use App\Models\BankAccount;
use App\Models\BankMutation;
use App\Models\PaymentSettlement;
use App\Models\PaymentSettlementItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows monthly cashflow with actual balances and cross-month settlement breakdown', function () {
    $this->travelTo(Carbon::parse('2027-01-02 15:00:00', 'Asia/Jakarta'));
    $admin = User::create([
        'name' => 'Admin Cashflow',
        'nip' => 990,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $bank = BankAccount::create([
        'name' => 'BCA Cashflow',
        'type' => 'bank',
        'opening_balance' => 1000,
        'current_balance' => 110500,
        'is_active' => true,
    ]);

    $makeTransaction = function (string $orderId, string $paidAt, int $total) use ($admin) {
        return Transaction::create([
            'order_id' => $orderId,
            'user_id' => $admin->id,
            'type' => 'TAKE_AWAY',
            'status' => 'PROCESS',
            'payment_status' => 'PAID',
            'customer_name' => 'Test',
            'payment_method' => 'QRIS',
            'cash' => 0,
            'change' => 0,
            'discount' => 0,
            'sub_total' => $total,
            'total_price' => $total,
            'paid_at' => $paidAt,
        ]);
    };
    $decTransaction = $makeTransaction('CF-DEC', '2026-12-31 10:00:00', 50000);
    $janTransaction = $makeTransaction('CF-JAN', '2027-01-01 10:00:00', 100000);

    $settlement = PaymentSettlement::create([
        'bank_account_id' => $bank->id,
        'tanggal' => '2027-01-02',
        'gross_amount' => 150000,
        'fee_amount' => 0,
        'net_amount' => 150000,
        'created_by' => $admin->id,
    ]);
    foreach ([[$decTransaction, 50000], [$janTransaction, 100000]] as [$trx, $amount]) {
        PaymentSettlementItem::create([
            'payment_settlement_id' => $settlement->id,
            'transaction_id' => $trx->id,
            'amount' => $amount,
        ]);
    }

    BankMutation::create([
        'bank_account_id' => $bank->id,
        'tanggal' => '2026-12-31',
        'type' => 'debit',
        'amount' => 500,
        'description' => 'Debit Desember',
    ]);
    BankMutation::create([
        'bank_account_id' => $bank->id,
        'tanggal' => '2027-01-02',
        'type' => 'credit',
        'amount' => 150000,
        'reference_type' => PaymentSettlement::class,
        'reference_id' => $settlement->id,
        'description' => 'Settlement Januari',
    ]);
    BankMutation::create([
        'bank_account_id' => $bank->id,
        'tanggal' => '2027-01-02',
        'type' => 'debit',
        'amount' => 40000,
        'description' => 'Cash out debit',
    ]);

    $this->withoutVite();
    $this->actingAs($admin)->get('/cash-flow/bank-accounts?month=2027-01')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cash-flow/bank-accounts/page')
            ->where('month', '2027-01')
            ->where('cashflow.totals.opening_balance', 500)
            ->where('cashflow.totals.credit', 150000)
            ->where('cashflow.totals.debit', 40000)
            ->where('cashflow.totals.ending_balance', 110500)
            ->where('cashflow.non_cash_sales', 100000)
            ->where('cashflow.settlements.0.previous_sales_amount', 50000)
            ->where('cashflow.settlements.0.current_sales_amount', 100000)
            ->has('mutations', 2)
        );
});
