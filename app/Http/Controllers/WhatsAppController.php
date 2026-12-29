<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\WahaClient;
use App\Support\NotificationSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class WhatsAppController extends Controller
{
    public function __construct(private WahaClient $waha) {}

    public function index()
    {
        $this->ensureAdmin();

        return Inertia::render('settings/whatsapp/page', [
            'session' => $this->waha->sessionName(),
            'initialStatus' => $this->waha->status(),
            'notificationNumbers' => [
                'stock_numbers' => implode(',', NotificationSettings::chatIds(NotificationSettings::STOCK)),
                'shift_numbers' => implode(',', NotificationSettings::chatIds(NotificationSettings::SHIFT)),
                'cashbon_numbers' => implode(',', NotificationSettings::chatIds(NotificationSettings::CASHBON)),
            ],
        ]);
    }

    public function updateNotifications(Request $request)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'stock_numbers' => 'nullable|string|max:2000',
            'shift_numbers' => 'nullable|string|max:2000',
            'cashbon_numbers' => 'nullable|string|max:2000',
        ]);

        $map = [
            'stock_numbers' => NotificationSettings::STOCK,
            'shift_numbers' => NotificationSettings::SHIFT,
            'cashbon_numbers' => NotificationSettings::CASHBON,
        ];
        foreach ($map as $field => $settingName) {
            Setting::updateOrCreate(
                ['name' => $settingName],
                ['value' => NotificationSettings::normalize((string) ($validated[$field] ?? ''))]
            );
        }

        return back()->with('success', 'Nomor notifikasi WhatsApp disimpan.');
    }

    public function status()
    {
        $this->ensureAdmin();

        return response()->json($this->waha->status());
    }

    public function start()
    {
        $this->ensureAdmin();

        $result = $this->waha->start();
        if ($result['status'] === 'UNREACHABLE') {
            return back()->with('error', 'Gagal start sesi WAHA: ' . ($result['error'] ?? 'tidak dapat terhubung.'));
        }

        return back()->with('success', 'Sesi WhatsApp dimulai. Scan QR dengan WhatsApp di HP.');
    }

    public function logout()
    {
        $this->ensureAdmin();

        $result = $this->waha->logout();
        if (!$result['ok']) {
            return back()->with('error', 'Gagal memutuskan WhatsApp: ' . $result['error']);
        }

        return back()->with('success', 'Sesi WhatsApp diputuskan.');
    }

    public function qr()
    {
        $this->ensureAdmin();

        $result = $this->waha->qr();
        if (!$result['ok']) {
            return response()->json(['message' => $result['error']], 404);
        }

        return response($result['body'], 200, [
            'Content-Type' => $result['content_type'],
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    private function ensureAdmin(): void
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');
    }
}
