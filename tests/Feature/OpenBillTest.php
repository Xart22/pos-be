<?php

use App\Models\CashDrawer;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::create([
        'name' => 'Kasir Test',
        'nip' => 1,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    CashDrawer::create([
        'opening_balance' => 0,
        'business_date' => BusinessDay::dateFor(now()),
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    $category = Category::create(['name' => 'Coffee', 'position' => 0, 'type' => 'kitchen']);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 10,
        'is_active' => true,
        'is_online' => false,
    ]);
});

it('opens, adds items, lists, settles an open bill and hides it from today transactions', function () {
    $this->postJson('/api/transactions/open-bill', [
        'transaction_id' => 'S-OPEN-1',
        'type' => 'DINE_IN',
        'table_number' => 3,
        'customer_name' => 'Budi',
        'sub_total' => 20000,
        'discount' => 0,
        'total' => 20000,
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
            'note' => 'Less ice',
        ]],
    ])->assertCreated();

    $bill = Transaction::where('order_id', 'S-OPEN-1')->firstOrFail();
    expect($bill->payment_status)->toBe('UNPAID')
        ->and((int) $this->menu->fresh()->stock)->toBe(9)
        ->and($bill->details()->first()->note)->toBe('Less ice');

    $this->getJson('/api/transactions/get-transaction/'.$bill->id)
        ->assertOk()
        ->assertJsonPath('data.data.0.category_type', 'kitchen')
        ->assertJsonPath('data.data.0.note', 'Less ice');

    $this->postJson('/api/transactions/open-bill/S-OPEN-1/items', [
        'sub_total' => 40000,
        'discount' => 0,
        'total' => 40000,
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
        ]],
    ])->assertOk();

    expect((int) $this->menu->fresh()->stock)->toBe(8)
        ->and($bill->refresh()->details()->count())->toBe(2);

    $this->getJson('/api/transactions/open-bills')
        ->assertOk()
        ->assertJsonPath('data.0.order_id', 'S-OPEN-1')
        ->assertJsonPath('data.0.items.0.quantity', 1)
        ->assertJsonPath('data.0.items.0.note', 'Less ice');

    $this->getJson('/api/transactions/get-trasactions-today')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->postJson('/api/transactions/open-bill/S-OPEN-1/settle', [
        'payment_method' => 'cash',
        'cash' => 50000,
        'change' => 10000,
        'sub_total' => 40000,
        'discount' => 0,
        'total' => 40000,
    ])->assertOk();

    $bill->refresh();
    expect($bill->payment_status)->toBe('PAID')
        ->and($bill->payment_method)->toBe('CASH')
        ->and((float) $bill->total_price)->toBe(40000.0);

    $this->getJson('/api/transactions/open-bills')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->getJson('/api/transactions/get-trasactions-today')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});
