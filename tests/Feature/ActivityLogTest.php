<?php

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::create([
        'name' => 'Admin Log',
        'nip' => 970,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
});

it('logs create, update, delete, and login activities', function () {
    $this->actingAs($this->admin)->post('/master-data/categories', [
        'name' => 'Coffee',
        'icon' => 'coffee',
        'position' => 1,
    ])->assertSessionHasNoErrors();

    $category = Category::firstOrFail();
    $createLog = ActivityLog::where('subject_type', Category::class)
        ->where('subject_id', $category->id)
        ->where('action', 'create')
        ->firstOrFail();
    expect($createLog->user_id)->toBe($this->admin->id)
        ->and($createLog->changes['new']['name'])->toBe('Coffee');

    $this->actingAs($this->admin)->put("/master-data/categories/{$category->id}", [
        'name' => 'Coffee Updated',
        'icon' => 'coffee',
        'position' => 2,
    ])->assertSessionHasNoErrors();

    $updateLog = ActivityLog::where('subject_type', Category::class)
        ->where('subject_id', $category->id)
        ->where('action', 'update')
        ->latest('id')
        ->firstOrFail();
    expect($updateLog->changes['old']['name'])->toBe('Coffee')
        ->and($updateLog->changes['new']['name'])->toBe('Coffee Updated');

    $this->actingAs($this->admin)->delete("/master-data/categories/{$category->id}");
    expect(ActivityLog::where('subject_type', Category::class)
        ->where('action', 'delete')
        ->where('subject_id', $category->id)
        ->exists())->toBeTrue();

    $this->postJson('/api/login', [
        'nip' => '970',
        'password' => 'secret',
    ])->assertOk();
    expect(ActivityLog::where('action', 'login')->where('user_id', $this->admin->id)->exists())->toBeTrue();

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/activity-logs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('activity-logs/page')
            ->where('logs', fn ($logs) => collect($logs)->contains(fn ($log) => $log['action'] === 'update' && $log['subject'] === 'Category #' . $category->id))
        );
});
