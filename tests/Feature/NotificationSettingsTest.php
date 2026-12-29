<?php

use App\Models\CashDrawer;
use App\Models\Setting;
use App\Models\User;
use App\Support\BusinessDay;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.waha.base_url' => 'https://waha.test',
        'services.waha.api_key' => 'test-key',
        'services.waha.session' => 'default',
        'services.waha.chat_id' => '',
    ]);
    Http::fake([
        'https://waha.test/*' => Http::response(['ok' => true], 201),
    ]);
});

it('saves and normalizes notification numbers from settings page', function () {
    $admin = User::create([
        'name' => 'Admin Notif',
        'nip' => 970,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $this->actingAs($admin)
        ->post('/settings/whatsapp/notifications', [
            'stock_numbers' => '0822-1890-2325, 0812 3452 2262',
            'shift_numbers' => '082218902325',
            'cashbon_numbers' => '081234522262',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(Setting::where('name', NotificationSettings::STOCK)->value('value'))
        ->toBe('6282218902325@c.us,6281234522262@c.us')
        ->and(Setting::where('name', NotificationSettings::SHIFT)->value('value'))
        ->toBe('6282218902325@c.us')
        ->and(Setting::where('name', NotificationSettings::CASHBON)->value('value'))
        ->toBe('6281234522262@c.us');
});

it('sends cash drawer closing recap to configured shift numbers', function () {
    Setting::create(['name' => NotificationSettings::SHIFT, 'value' => '628111@c.us,628222@c.us']);

    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();
    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 100000])->assertOk();

    foreach (['628111@c.us', '628222@c.us'] as $chatId) {
        Http::assertSent(function ($request) use ($chatId) {
            if (!str_ends_with($request->url(), '/api/sendText') || ($request['chatId'] ?? null) !== $chatId) {
                return false;
            }
            $text = (string) ($request['text'] ?? '');
            return str_contains($text, '*REKAP TUTUP SHIFT*')
                && str_contains($text, 'Selisih: Rp 0 (Sesuai)');
        });
    }
});

it('sends cashbon request to admin numbers and approval status to employee phone', function () {
    Setting::create(['name' => NotificationSettings::CASHBON, 'value' => '628111@c.us']);

    $admin = User::create([
        'name' => 'Admin Kasbon Notif',
        'nip' => 971,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $employee = User::create([
        'name' => 'Pegawai Kasbon Notif',
        'nip' => 972,
        'role' => 'kasir',
        'base_gaji' => 2000000,
        'phone' => '081234522262',
        'password' => 'secret',
    ]);
    CashDrawer::create([
        'opening_balance' => 100000,
        'business_date' => BusinessDay::dateFor(now()),
    ]);

    $this->actingAs($employee)
        ->post('/cashbon/request', ['amount' => 50000, 'source' => 'Cash'])
        ->assertRedirect()
        ->assertSessionHas('success');

    Http::assertSent(function ($request) {
        if (!str_ends_with($request->url(), '/api/sendText') || ($request['chatId'] ?? null) !== '628111@c.us') {
            return false;
        }
        $text = (string) ($request['text'] ?? '');
        return str_contains($text, '*PENGAJUAN KASBON BARU*')
            && str_contains($text, 'Pegawai Kasbon Notif')
            && str_contains($text, 'Rp 50.000');
    });

    $cashbon = \App\Models\Cashbon::firstOrFail();
    $this->actingAs($admin)
        ->patch("/cashbon/{$cashbon->id}/status", ['status' => 'Disetujui'])
        ->assertRedirect()
        ->assertSessionHas('success');

    Http::assertSent(function ($request) {
        if (!str_ends_with($request->url(), '/api/sendText') || ($request['chatId'] ?? null) !== '6281234522262@c.us') {
            return false;
        }
        $text = (string) ($request['text'] ?? '');
        return str_contains($text, '*STATUS KASBON*')
            && str_contains($text, 'Status: Disetujui')
            && str_contains($text, 'Rp 50.000');
    });
});
