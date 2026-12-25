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
        'name' => 'Admin Recipe',
        'nip' => 920,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $category = Category::create(['name' => 'Recipe Test', 'position' => 0]);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Menu Recipe Test',
        'price' => 15000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 20,
        'is_active' => true,
        'is_online' => false,
    ]);
    $this->bahan = BahanBaku::create([
        'kode' => 'RESEP-TEST',
        'name' => 'Bahan Resep',
        'harga' => 5000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
});

it('creates, rejects duplicate, updates, and deletes a recipe', function () {
    $payload = [
        'menu_id' => $this->menu->id,
        'variant_id' => null,
        'instruction' => 'Aduk',
        'rows' => [[
            'ingredien_id' => $this->bahan->id,
            'quantity' => 2,
            'unit' => 'Gram',
        ]],
    ];

    $this->actingAs($this->admin)->post('/master-data/recipes', $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('recipes.index'));

    $recipe = Recipe::firstOrFail();
    expect($recipe->menu_id)->toBe($this->menu->id)
        ->and($recipe->variant_options_id)->toBeNull()
        ->and($recipe->instructions)->toBe('Aduk');
    $this->assertDatabaseHas('bahans', [
        'recipe_id' => $recipe->id,
        'bahan_baku_id' => $this->bahan->id,
        'jumlah' => 2,
        'satuan' => 'Gram',
    ]);

    $this->actingAs($this->admin)->post('/master-data/recipes', $payload)
        ->assertSessionHasErrors('variant_id');
    expect(Recipe::count())->toBe(1);

    $this->actingAs($this->admin)->put("/master-data/recipes/{$recipe->id}", [
        'variant_id' => null,
        'instruction' => 'Updated',
        'rows' => [[
            'ingredien_id' => $this->bahan->id,
            'quantity' => 5,
            'unit' => 'Gram',
        ]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('recipes.index'));

    $recipe->refresh();
    expect($recipe->instructions)->toBe('Updated');
    $this->assertDatabaseCount('bahans', 1);
    $this->assertDatabaseHas('bahans', [
        'recipe_id' => $recipe->id,
        'bahan_baku_id' => $this->bahan->id,
        'jumlah' => 5,
    ]);

    $this->actingAs($this->admin)->delete("/master-data/recipes/{$recipe->id}")
        ->assertRedirect(route('recipes.index'));
    $this->assertDatabaseMissing('recipes', ['id' => $recipe->id]);
});
