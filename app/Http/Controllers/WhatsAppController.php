<?php

namespace App\Http\Controllers;

use App\Services\WahaClient;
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
        ]);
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
