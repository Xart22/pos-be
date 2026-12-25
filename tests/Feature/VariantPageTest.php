<?php

use App\Models\User;
use App\Models\Variant;
use App\Models\VariantOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::create([
        'name' => 'Admin Variant',
        'nip' => 941,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
});

it('creates, updates, and deletes variants with options', function () {
    $this->actingAs($this->admin)->post('/master-data/variants', [
        'name' => 'Size',
        'rules_min' => 1,
        'rules_max' => 1,
        'options' => [
            ['name' => 'Regular', 'price' => 0, 'position' => 0],
            ['name' => 'Large', 'price' => 5000, 'position' => 1],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $variant = Variant::with('options')->firstOrFail();
    expect($variant->name)->toBe('Size')
        ->and($variant->rules_min)->toBe(1)
        ->and($variant->options)->toHaveCount(2);
    $regularId = $variant->options->firstWhere('name', 'Regular')->id;

    $this->actingAs($this->admin)->post('/master-data/variants', [
        'name' => 'Size',
        'options' => [
            ['name' => 'A', 'price' => 0],
            ['name' => 'B', 'price' => 0],
        ],
    ])->assertSessionHasErrors('name');

    $this->actingAs($this->admin)->put("/master-data/variants/{$variant->id}", [
        'name' => 'Size Updated',
        'rules_min' => 1,
        'rules_max' => 2,
        'options' => [
            ['id' => $regularId, 'name' => 'Regular Updated', 'price' => 1000, 'position' => 0],
            ['name' => 'Extra', 'price' => 7000, 'position' => 1],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $variant->refresh()->load('options');
    expect($variant->name)->toBe('Size Updated')
        ->and($variant->options)->toHaveCount(2)
        ->and($variant->options->firstWhere('id', $regularId)->name)->toBe('Regular Updated')
        ->and(VariantOption::where('variant_id', $variant->id)->count())->toBe(2);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/master-data/variants')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('master-data/variants/page')
            ->has('variants', 1)
            ->where('variants.0.name', 'Size Updated')
        );

    $this->actingAs($this->admin)->delete("/master-data/variants/{$variant->id}")->assertRedirect();
    $this->assertDatabaseMissing('variants', ['id' => $variant->id]);
});
