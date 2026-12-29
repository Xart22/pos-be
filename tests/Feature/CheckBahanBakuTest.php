<?php

use App\Models\BahanBaku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

it('sends sorted low stock alert to all configured chat ids', function () {
    config([
        'services.waha.base_url' => 'https://waha.test',
        'services.waha.api_key' => 'test-key',
        'services.waha.chat_id' => '628111@c.us, 628222@c.us',
    ]);

    Sleep::fake();
    Http::fake([
        'https://waha.test/*' => Http::response(['ok' => true], 201),
    ]);

    BahanBaku::create([
        'kode' => 'KOPI',
        'name' => 'Kopi',
        'harga' => 1000,
        'per_unit' => 100,
        'stock' => 50,
        'satuan' => 'Gram',
    ]);
    BahanBaku::create([
        'kode' => 'SUSU',
        'name' => 'Susu',
        'harga' => 1000,
        'per_unit' => 100,
        'stock' => 5,
        'satuan' => 'Mililiter',
    ]);

    $this->artisan('app:check-bahan-baku')->assertExitCode(0);

    foreach (['628111@c.us', '628222@c.us'] as $chatId) {
        Http::assertSent(function ($request) use ($chatId) {
            if (!str_ends_with($request->url(), '/api/sendText') || ($request['chatId'] ?? null) !== $chatId) {
                return false;
            }
            $text = (string) ($request['text'] ?? '');
            return strpos($text, '1. Susu') < strpos($text, '2. Kopi');
        });
    }
});
