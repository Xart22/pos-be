<?php

use App\Models\Category;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('classifies report groups from category type instead of category id', function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $admin = User::create([
        'name' => 'Admin Kategori',
        'nip' => 995,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    // Sengaja ID tidak mengikuti daftar lama: ID 1 = kitchen, ID 2 = bar.
    $kitchen = Category::create(['name' => 'Makanan', 'position' => 0, 'type' => 'kitchen']);
    $bar = Category::create(['name' => 'Minuman', 'position' => 1, 'type' => 'bar']);
    $unknown = Category::create(['name' => 'Belum Disetel', 'position' => 2, 'type' => null]);

    $menus = [];
    foreach ([$kitchen, $bar, $unknown] as $index => $category) {
        $menus[$index] = Menu::create([
            'category_id' => $category->id,
            'name' => 'Menu ' . $category->name,
            'price' => 10000,
            'description' => 'Test',
            'image' => '',
            'image_local' => '',
            'stock' => 10,
            'is_active' => true,
            'is_online' => false,
        ]);
    }

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 0])->assertOk();

    foreach ($menus as $index => $menu) {
        $this->postJson('/api/transactions/process', [
            'transaction_id' => 'CAT-' . $index,
            'type' => 'DINE_IN',
            'payment_method' => 'CASH',
            'cash' => 10000,
            'total' => 10000,
            'sub_total' => 10000,
            'discount' => 0,
            'items' => [['menu_id' => $menu->id, 'quantity' => 1]],
        ])->assertOk();
    }

    $this->withoutVite();
    $this->actingAs($admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('transactions_food', fn ($rows) => count($rows) === 1 && $rows[0]['name'] === 'Menu Makanan')
            ->where('transactions_drink', fn ($rows) => count($rows) === 1 && $rows[0]['name'] === 'Menu Minuman')
            ->where('transactions_unknown', fn ($rows) => count($rows) === 1 && $rows[0]['name'] === 'Menu Belum Disetel')
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null
                    && abs((float) $row['kitchen'] - 10000.0) < 0.01
                    && abs((float) $row['bar'] - 10000.0) < 0.01
                    && abs((float) $row['unknown'] - 10000.0) < 0.01;
            })
        );
});
