<?php

use App\Models\Bahan;
use App\Models\BahanBaku;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuOption;
use App\Models\Recipe;
use App\Models\User;
use App\Models\Variant;
use App\Models\VariantOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::create([
        'name' => 'Admin Link',
        'nip' => 950,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->category = Category::create(['name' => 'Coffee', 'position' => 0]);
    $this->variant = Variant::create(['name' => 'Size', 'rules_min' => 1, 'rules_max' => 1]);
    $this->option = VariantOption::create([
        'variant_id' => $this->variant->id,
        'name' => 'Large',
        'price' => 5000,
        'position' => 0,
    ]);
    VariantOption::create([
        'variant_id' => $this->variant->id,
        'name' => 'Regular',
        'price' => 0,
        'position' => 1,
    ]);
    $this->bahan = BahanBaku::create([
        'kode' => 'LINK-TEST',
        'name' => 'Bahan Link',
        'harga' => 10000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
});

it('links menu to variant, validates recipe variant against menu, and syncs menu options', function () {
    $menuPayload = [
        'category_id' => $this->category->id,
        'name' => 'Es Kopi Link',
        'price' => 20000,
        'description' => 'Test',
        'stock' => 10,
        'is_active' => '1',
        'is_online' => '0',
        'image' => '',
        'variants' => json_encode([['variant_id' => $this->variant->id, 'position' => 0]]),
    ];

    $this->actingAs($this->admin)->post('/master-data/menu', $menuPayload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('menu.index'));

    $menu = Menu::where('name', 'Es Kopi Link')->firstOrFail();
    $this->assertDatabaseHas('menu_options', [
        'menu_id' => $menu->id,
        'variant_id' => $this->variant->id,
        'position' => 0,
    ]);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/master-data/menu')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('master-data/menu/index')
            ->has('variants', 1)
        );

    $this->actingAs($this->admin)->post('/master-data/recipes', [
        'menu_id' => $menu->id,
        'variant_id' => $this->option->id,
        'instruction' => 'Aduk',
        'rows' => [[
            'ingredien_id' => $this->bahan->id,
            'quantity' => 5,
            'unit' => 'Gram',
        ]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('recipes.index'));

    $recipe = Recipe::where('menu_id', $menu->id)->firstOrFail();
    expect($recipe->variant_options_id)->toBe($this->option->id);

    $otherMenu = Menu::create([
        'category_id' => $this->category->id,
        'name' => 'Menu Tanpa Variant',
        'price' => 10000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 5,
        'is_active' => true,
        'is_online' => false,
    ]);

    $this->actingAs($this->admin)->post('/master-data/recipes', [
        'menu_id' => $otherMenu->id,
        'variant_id' => $this->option->id,
        'instruction' => 'Aduk',
        'rows' => [[
            'ingredien_id' => $this->bahan->id,
            'quantity' => 5,
            'unit' => 'Gram',
        ]],
    ])->assertSessionHasErrors('variant_id');
    expect(Recipe::count())->toBe(1);

    $this->actingAs($this->admin)->put("/master-data/menu/{$menu->id}", [
        ...$menuPayload,
        'variants' => json_encode([]),
    ])->assertSessionHasNoErrors()->assertRedirect(route('menu.index'));
    expect(MenuOption::where('menu_id', $menu->id)->count())->toBe(0);
});
