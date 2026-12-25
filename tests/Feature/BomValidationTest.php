<?php

use App\Models\BahanBaku;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::create([
        'name' => 'Admin',
        'nip' => 900,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->category = Category::create(['name' => 'Test', 'position' => 0]);
    $this->menu = Menu::create([
        'category_id' => $this->category->id,
        'name' => 'Menu Test',
        'price' => 10000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 10,
        'is_active' => true,
        'is_online' => false,
    ]);
    $this->bahan = BahanBaku::create([
        'kode' => 'TEST',
        'name' => 'Bahan Test',
        'harga' => 10000,
        'per_unit' => 1,
        'stock' => 10,
        'satuan' => 'Gram',
    ]);
});

it('rejects recipe ingredient unit mismatch', function () {
    $response = $this->actingAs($this->admin)->post('/master-data/recipes', [
        'menu_id' => $this->menu->id,
        'variant_id' => null,
        'instruction' => '',
        'rows' => [[
            'ingredien_id' => $this->bahan->id,
            'quantity' => 1,
            'unit' => 'Pcs',
        ]],
    ]);

    $response->assertSessionHasErrors('rows.0.unit');
    expect(Recipe::count())->toBe(0);
});

it('validates per_unit and stock on web bahan baku store', function () {
    $response = $this->actingAs($this->admin)->post('/master-data/bahan-baku', [
        'kode' => 'NEW',
        'name' => 'Bahan Baru',
        'harga' => 10000,
        'per_unit' => 0,
        'stock' => -1,
        'satuan' => 'Gram',
        'deskripsi' => '',
    ]);

    $response->assertSessionHasErrors(['per_unit', 'stock']);
    expect(BahanBaku::where('kode', 'NEW')->exists())->toBeFalse();
});
