<?php

use App\Models\Bahan;
use App\Models\BahanBaku;
use App\Models\CashDrawer;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuOption;
use App\Models\Recipe;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use App\Models\Variant;
use App\Models\VariantOption;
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
    $this->withToken($this->user->createToken('test')->plainTextToken);

    CashDrawer::create([
        'opening_balance' => 0,
        'business_date' => BusinessDay::dateFor(now()),
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);

    $category = Category::create(['name' => 'Coffee', 'position' => 0]);
    $variant = Variant::create(['name' => 'Size', 'rules_min' => 1, 'rules_max' => 1]);
    $large = VariantOption::create([
        'variant_id' => $variant->id,
        'name' => 'Large',
        'price' => 5000,
        'position' => 0,
    ]);

    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Es Kopi Test',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 50,
        'is_active' => true,
        'is_online' => false,
    ]);

    MenuOption::create([
        'menu_id' => $this->menu->id,
        'variant_id' => $variant->id,
        'position' => 0,
    ]);

    $this->coffee = BahanBaku::create([
        'kode' => 'KOPI',
        'name' => 'Kopi',
        'harga' => 10000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);

    $this->cup = BahanBaku::create([
        'kode' => 'CUP',
        'name' => 'Cup',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 10,
        'satuan' => 'Pcs',
        'is_redeem_excluded' => true,
    ]);

    $baseRecipe = Recipe::create([
        'menu_id' => $this->menu->id,
        'instructions' => 'Base',
        'variant_options_id' => null,
    ]);
    Bahan::create(['recipe_id' => $baseRecipe->id, 'bahan_baku_id' => $this->coffee->id, 'jumlah' => 10, 'satuan' => 'Gram']);
    Bahan::create(['recipe_id' => $baseRecipe->id, 'bahan_baku_id' => $this->cup->id, 'jumlah' => 1, 'satuan' => 'Pcs']);

    $largeRecipe = Recipe::create([
        'menu_id' => $this->menu->id,
        'instructions' => 'Large',
        'variant_options_id' => $large->id,
    ]);
    Bahan::create(['recipe_id' => $largeRecipe->id, 'bahan_baku_id' => $this->coffee->id, 'jumlah' => 20, 'satuan' => 'Gram']);
    Bahan::create(['recipe_id' => $largeRecipe->id, 'bahan_baku_id' => $this->cup->id, 'jumlah' => 1, 'satuan' => 'Pcs']);

    $this->large = $large;
    $this->variant = $variant;
});

it('deducts all ingredients on normal transaction and uses the exact variant recipe', function () {
    $response = $this->postJson('/api/transactions/process', [
        'transaction_id' => 'N1',
        'type' => 'DINE_IN',
        'payment_method' => 'CASH',
        'cash' => 50000,
        'total' => 50000,
        'sub_total' => 50000,
        'discount' => 0,
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 2,
            'options' => [[
                'variant_id' => $this->variant->id,
                'variant_option_id' => $this->large->id,
            ]],
        ]],
    ]);

    $response->assertOk();

    expect((float) $this->coffee->fresh()->stock)->toBe(60.0)
        ->and((float) $this->cup->fresh()->stock)->toBe(8.0)
        ->and((int) $this->menu->fresh()->stock)->toBe(48);

    $detail = TransactionDetail::where('transaction_id', Transaction::where('order_id', 'N1')->value('id'))
        ->with(['ingredients', 'variants'])
        ->firstOrFail();

    expect((float) $detail->price)->toBe(20000.0)
        ->and((float) $detail->variants->first()->price)->toBe(5000.0)
        ->and($detail->ingredients)->toHaveCount(2)
        ->and((float) $detail->ingredients->firstWhere('bahan_baku_id', $this->coffee->id)->quantity)->toBe(40.0)
        ->and((float) $detail->ingredients->firstWhere('bahan_baku_id', $this->cup->id)->quantity)->toBe(2.0)
        ->and(StockMovement::where('reference_id', $detail->transaction_id)->count())->toBe(2);
});

it('redeem skips excluded ingredients, uses variant recipe, and stores redeem transaction', function () {
    $response = $this->postJson('/api/redeem/process', [
        'transaction_id' => 'R1',
        'type' => 'DINE_IN',
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
            'options' => [[
                'variant_id' => $this->variant->id,
                'variant_option_id' => $this->large->id,
            ]],
        ]],
    ]);

    $response->assertCreated();

    $transaction = Transaction::where('order_id', 'R1')->firstOrFail();
    expect((bool) $transaction->is_redeem)->toBeTrue()
        ->and($transaction->payment_method)->toBe('REDEEM')
        ->and((float) $transaction->total_price)->toBe(0.0)
        ->and((float) $transaction->sub_total)->toBe(25000.0)
        ->and((float) $transaction->discount)->toBe(25000.0)
        ->and((float) $this->coffee->fresh()->stock)->toBe(80.0)
        ->and((float) $this->cup->fresh()->stock)->toBe(10.0)
        ->and((int) $this->menu->fresh()->stock)->toBe(49);

    $detail = TransactionDetail::where('transaction_id', $transaction->id)->with('ingredients')->firstOrFail();
    $cupSnapshot = $detail->ingredients->firstWhere('bahan_baku_id', $this->cup->id);

    expect($detail->ingredients)->toHaveCount(2)
        ->and((float) $detail->ingredients->firstWhere('bahan_baku_id', $this->coffee->id)->total_cost)->toBe(200000.0)
        ->and((float) $cupSnapshot->quantity)->toBe(0.0)
        ->and((float) $cupSnapshot->total_cost)->toBe(0.0)
        ->and(StockMovement::where('reference_id', $transaction->id)->where('type', 'redeem')->count())->toBe(1);
});

it('processes POS transaction and redeem without bearer token', function () {
    $headers = ['Authorization' => ''];

    $this->withHeaders($headers)->postJson('/api/transactions/process', [
        'transaction_id' => 'POS-NOAUTH-1',
        'type' => 'DINE_IN',
        'payment_method' => 'cash',
        'customer_name' => 'POS No Auth',
        'table_number' => '3',
        'cash' => '20000',
        'total' => '20000',
        'sub_total' => '20000',
        'discount' => '0',
        'change' => '0',
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
        ]],
    ])->assertOk();

    $this->withHeaders($headers)->postJson('/api/redeem/process', [
        'transaction_id' => 'POS-NOAUTH-R1',
        'type' => 'DINE_IN',
        'customer_name' => 'POS No Auth Redeem',
        'table_number' => '3',
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
        ]],
    ])->assertCreated();

    expect(Transaction::where('order_id', 'POS-NOAUTH-1')->exists())->toBeTrue()
        ->and(Transaction::where('order_id', 'POS-NOAUTH-R1')->where('is_redeem', true)->exists())->toBeTrue();
});

it('accepts lowercase payment_method from POS client', function () {
    $response = $this->postJson('/api/transactions/process', [
        'transaction_id' => 'LC-1',
        'type' => 'DINE_IN',
        'payment_method' => 'cash',
        'customer_name' => 'POS Test',
        'table_number' => '5',
        'cash' => '20000',
        'total' => '20000',
        'sub_total' => '20000',
        'discount' => '0',
        'change' => '0',
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
        ]],
    ]);

    $response->assertOk();
    $this->assertDatabaseHas('transactions', [
        'order_id' => 'LC-1',
        'payment_method' => 'CASH',
    ]);
});

it('rejects variant option that does not belong to the selected menu', function () {
    $category = Category::create(['name' => 'Other']);
    $menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Menu Lain',
        'price' => 10000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 10,
        'is_active' => true,
        'is_online' => false,
    ]);

    $response = $this->postJson('/api/transactions/process', [
        'transaction_id' => 'N3',
        'type' => 'DINE_IN',
        'payment_method' => 'CASH',
        'cash' => 10000,
        'total' => 10000,
        'sub_total' => 10000,
        'discount' => 0,
        'items' => [[
            'menu_id' => $menu->id,
            'quantity' => 1,
            'options' => [[
                'variant_id' => $this->variant->id,
                'variant_option_id' => $this->large->id,
            ]],
        ]],
    ]);

    $response->assertStatus(422);
    expect(Transaction::where('order_id', 'N3')->exists())->toBeFalse();
});

it('rejects transaction and rolls back when ingredient stock is insufficient', function () {
    $response = $this->postJson('/api/transactions/process', [
        'transaction_id' => 'N2',
        'type' => 'DINE_IN',
        'payment_method' => 'CASH',
        'cash' => 250000,
        'total' => 250000,
        'sub_total' => 250000,
        'discount' => 0,
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 10,
            'options' => [[
                'variant_id' => $this->variant->id,
                'variant_option_id' => $this->large->id,
            ]],
        ]],
    ]);

    $response->assertStatus(422);
    expect(Transaction::where('order_id', 'N2')->exists())->toBeFalse()
        ->and((float) $this->coffee->fresh()->stock)->toBe(100.0)
        ->and((float) $this->cup->fresh()->stock)->toBe(10.0);
});
