<?php

use App\Models\CashDrawer;
use App\Models\Category;
use App\Models\Menu;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('sends redeem notification to all configured WAHA numbers', function () {
    $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'Asia/Jakarta'));
    config([
        'services.waha.base_url' => 'https://waha.test',
        'services.waha.api_key' => 'test-key',
        'services.waha.session' => 'default',
        'services.waha.chat_id' => '628111@c.us, 628222@c.us',
    ]);
    Http::fake([
        'https://waha.test/*' => Http::response(['ok' => true], 201),
    ]);

    User::create([
        'name' => 'Kasir Redeem',
        'nip' => 942,
        'role' => 'kasir',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    CashDrawer::create([
        'opening_balance' => 100000,
        'business_date' => BusinessDay::dateFor(now()),
    ]);
    $category = Category::create(['name' => 'Signature', 'position' => 0, 'type' => 'bar']);
    $menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Outside Coffe',
        'price' => 21000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 10,
        'is_active' => true,
        'is_online' => false,
    ]);

    $this->postJson('/api/redeem/process', [
        'transaction_id' => 'S-REDEEM-NOTIF-1',
        'type' => 'TAKE_AWAY',
        'customer_name' => 'Budi',
        'items' => [[
            'menu_id' => $menu->id,
            'quantity' => 1,
            'note' => 'Less ice',
        ]],
    ])->assertCreated();

    foreach (['628111@c.us', '628222@c.us'] as $chatId) {
        Http::assertSent(function ($request) use ($chatId) {
            if (!str_ends_with($request->url(), '/api/sendText') || ($request['chatId'] ?? null) !== $chatId) {
                return false;
            }
            $text = (string) ($request['text'] ?? '');
            return str_contains($text, '*REDEEM*')
                && str_contains($text, 'S-REDEEM-NOTIF-1')
                && str_contains($text, 'Outside Coffe')
                && str_contains($text, 'Less ice');
        });
    }
});
