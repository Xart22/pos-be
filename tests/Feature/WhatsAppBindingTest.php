<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.waha.base_url' => 'https://waha.test',
        'services.waha.api_key' => 'test-key',
        'services.waha.session' => 'default',
    ]);

    $this->admin = User::create([
        'name' => 'Admin WA',
        'nip' => 940,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->employee = User::create([
        'name' => 'Kasir WA',
        'nip' => 941,
        'role' => 'kasir',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
});

it('shows WhatsApp binding page, starts session, proxies QR, and logout via WAHA API', function () {
    Http::fake([
        'https://waha.test/api/sessions/start' => Http::response(['name' => 'default', 'status' => 'STARTING'], 200),
        'https://waha.test/api/sessions/default' => Http::response([
            'name' => 'default',
            'status' => 'SCAN_QR_CODE',
        ], 200),
        'https://waha.test/api/default/auth/qr*' => Http::response('fake-qr-png', 200, ['Content-Type' => 'image/png']),
        'https://waha.test/api/sessions/default/logout' => Http::response(['ok' => true], 200),
    ]);

    $this->actingAs($this->employee)->get('/settings/whatsapp')->assertForbidden();

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/settings/whatsapp')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/whatsapp/page')
            ->where('session', 'default')
            ->where('initialStatus.status', 'SCAN_QR_CODE')
            ->where('initialStatus.connected', false)
        );

    $this->actingAs($this->admin)->getJson('/settings/whatsapp/status')
        ->assertOk()
        ->assertJsonPath('status', 'SCAN_QR_CODE')
        ->assertJsonPath('connected', false);

    $this->actingAs($this->admin)->post('/settings/whatsapp/start')
        ->assertRedirect()
        ->assertSessionHas('success');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://waha.test/api/sessions/start'
        && $request->hasHeader('X-Api-Key', 'test-key')
        && ($request['name'] ?? null) === 'default');

    $qr = $this->actingAs($this->admin)->get('/settings/whatsapp/qr');
    $qr->assertOk();
    expect($qr->getContent())->toBe('fake-qr-png')
        ->and($qr->headers->get('Content-Type'))->toContain('image/png');

    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://waha.test/api/default/auth/qr')
        && $request->hasHeader('X-Api-Key', 'test-key'));

    $this->actingAs($this->admin)->post('/settings/whatsapp/logout')
        ->assertRedirect()
        ->assertSessionHas('success');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://waha.test/api/sessions/default/logout');
});

it('restarts a FAILED WAHA session when start returns 422 already started', function () {
    Http::fake([
        'https://waha.test/api/sessions/start' => Http::response(['message' => "Session 'default' is already started."], 422),
        'https://waha.test/api/sessions/default/restart' => Http::response(['name' => 'default', 'status' => 'STARTING'], 201),
        'https://waha.test/api/sessions/default' => Http::sequence()
            ->push(['name' => 'default', 'status' => 'FAILED'], 200)
            ->push(['name' => 'default', 'status' => 'SCAN_QR_CODE'], 200),
    ]);

    $this->actingAs($this->admin)->post('/settings/whatsapp/start')
        ->assertRedirect()
        ->assertSessionHas('success');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://waha.test/api/sessions/default/restart');
});

it('reports unreachable WAHA without crashing the page', function () {
    config(['services.waha.base_url' => 'https://waha.test']);
    Http::fake([
        'https://waha.test/*' => Http::response('down', 500),
    ]);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/settings/whatsapp')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/whatsapp/page')
            ->where('initialStatus.status', 'UNREACHABLE')
        );
});
