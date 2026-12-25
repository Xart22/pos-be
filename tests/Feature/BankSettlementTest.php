<?php

use App\Models\BankAccount;
use App\Models\BankMutation;
use App\Models\Category;
use App\Models\Menu;
use App\Models\PaymentSettlement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('settles QRIS/Transfer into bank ledger with fee, reduces bank on Debit cash out, and reports fee', function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $admin = User::create([
        'name' => 'Admin Bank',
        'nip' => 930,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $category = Category::create(['name' => 'Drink', 'position' => 0]);
    $menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi Bank',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 100,
        'is_active' => true,
        'is_online' => false,
    ]);

    $bank = BankAccount::create([
        'name' => 'BCA Toko',
        'type' => 'bank',
        'opening_balance' => 100000,
        'current_balance' => 100000,
        'is_active' => true,
    ]);

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 0])->assertOk();

    foreach ([['BANK-Q1', 'QRIS'], ['BANK-T1', 'TRANSFER']] as [$orderId, $method]) {
        $this->postJson('/api/transactions/process', [
            'transaction_id' => $orderId,
            'type' => 'DINE_IN',
            'payment_method' => $method,
            'cash' => 0,
            'total' => 20000,
            'sub_total' => 20000,
            'discount' => 0,
            'items' => [['menu_id' => $menu->id, 'quantity' => 1]],
        ])->assertOk();
    }

    $ids = \App\Models\Transaction::pluck('id')->all();

    $this->withoutVite();
    $this->actingAs($admin)->get('/cash-flow/settlements')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cash-flow/settlements/page')
            ->has('unsettled', 2)
        );

    $this->actingAs($admin)->post('/cash-flow/settlements', [
        'transaction_ids' => $ids,
        'bank_account_id' => $bank->id,
        'tanggal' => '2026-12-25',
        'fee_amount' => 4000,
        'note' => 'Settlement hari ini',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $settlement = PaymentSettlement::firstOrFail();
    expect((float) $settlement->gross_amount)->toBe(40000.0)
        ->and((float) $settlement->fee_amount)->toBe(4000.0)
        ->and((float) $settlement->net_amount)->toBe(36000.0)
        ->and($settlement->items()->count())->toBe(2)
        ->and((float) $bank->fresh()->current_balance)->toBe(136000.0);

    $credit = BankMutation::where('bank_account_id', $bank->id)->where('type', 'credit')->firstOrFail();
    expect((float) $credit->amount)->toBe(36000.0)
        ->and($credit->reference_type)->toBe(PaymentSettlement::class);

    // Tidak bisa settlement ulang transaksi yang sama.
    $this->actingAs($admin)->post('/cash-flow/settlements', [
        'transaction_ids' => $ids,
        'bank_account_id' => $bank->id,
        'tanggal' => '2026-12-25',
        'fee_amount' => 0,
    ])->assertSessionHasErrors('transaction_ids');

    // Cash Out Debit mengurangi saldo rekening.
    $this->postJson('/api/cash-outs', [
        'source' => 'Debit',
        'kategori' => 'Lainnya',
        'description' => 'Bayar vendor transfer',
        'total' => 10000,
        'bank_account_id' => $bank->id,
        'rows' => [],
    ])->assertCreated();

    expect((float) $bank->fresh()->current_balance)->toBe(126000.0)
        ->and(BankMutation::where('type', 'debit')->count())->toBe(1);

    // Debit tanpa rekening ditolak.
    $this->postJson('/api/cash-outs', [
        'source' => 'Debit',
        'kategori' => 'Lainnya',
        'description' => 'Tanpa rekening',
        'total' => 5000,
        'rows' => [],
    ])->assertStatus(422)->assertJsonValidationErrors('bank_account_id');

    $this->actingAs($admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('total_fees', fn ($v) => abs((float) $v - 4000.0) < 0.01)
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null
                    && abs((float) $row['omset'] - 40000.0) < 0.01
                    && abs((float) $row['qris'] - 20000.0) < 0.01
                    && abs((float) $row['transfer'] - 20000.0) < 0.01
                    && abs((float) $row['cost_fee'] - 4000.0) < 0.01;
            })
        );
});
