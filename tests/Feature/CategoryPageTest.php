<?php

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::create([
        'name' => 'Admin Category',
        'nip' => 940,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
});

it('creates, updates, and deletes categories from the master data page', function () {
    $this->actingAs($this->admin)->post('/master-data/categories', [
        'name' => 'Coffee',
        'icon' => 'coffee',
        'type' => 'bar',
        'position' => 1,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $category = Category::firstOrFail();
    expect($category->name)->toBe('Coffee')
        ->and($category->icon)->toBe('coffee')
        ->and($category->type)->toBe('bar')
        ->and($category->position)->toBe(1);

    $this->actingAs($this->admin)->post('/master-data/categories', [
        'name' => 'Coffee',
    ])->assertSessionHasErrors('name');

    $this->actingAs($this->admin)->put("/master-data/categories/{$category->id}", [
        'name' => 'Coffee Updated',
        'icon' => null,
        'type' => 'kitchen',
        'position' => 2,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $category->refresh();
    expect($category->name)->toBe('Coffee Updated')
        ->and($category->type)->toBe('kitchen')
        ->and($category->position)->toBe(2);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/master-data/categories')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('master-data/categories/page')
            ->has('categories', 1)
            ->where('categories.0.name', 'Coffee Updated')
        );

    $this->actingAs($this->admin)->delete("/master-data/categories/{$category->id}")->assertRedirect();
    $this->assertDatabaseMissing('categories', ['id' => $category->id]);
});
