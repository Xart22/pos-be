<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\CashDrawer;
use App\Services\ActivityLogger;
use App\Services\CashDrawerService;
use App\Services\WhatsAppNotifier;
use App\Support\BusinessDay;
use App\Support\NotificationSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'nip' => 'required',
            'password' => 'required',
        ]);

        if (!Auth::attempt($credentials)) {
            return response()->json([
                'message' => 'Unauthorized'
            ], 401);
        }

        $user = Auth::user();
        $token = $user->createToken('auth_token')->plainTextToken;
        ActivityLogger::log('login', $user, 'Login API: ' . $user->name);

        return response()->json([
            'message' => 'Success',
            'user' => $user,
            'token' => $token
        ]);
    }

    public function me(Request $request)
    {
        return response()->json([
            'message' => 'Success',
            'user' => $request->user()
        ]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        ActivityLogger::log('logout', $user, 'Logout API: ' . $user->name);
        $token = $user->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        } else {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => 'Logged out'
        ]);
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6',
        ]);

        $user = $request->user();

        if (!Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Current password is incorrect'
            ], 400);
        }

        $user->password = Hash::make($validated['new_password']);
        $user->save();

        return response()->json([
            'message' => 'Password changed successfully'
        ]);
    }

    public function startOpenCashDrawer(CashDrawerService $drawers)
    {
        $active = $drawers->active();
        $latestToday = $active ? null : $drawers->todayLatest();

        if ($active) {
            return response()->json([
                'message' => 'Cash drawer open',
                'status' => 'open',
                'cash_drawer' => (float) $active->opening_balance,
                'business_date' => $active->business_date ?? BusinessDay::dateFor($active->created_at),
                'drawer' => $this->drawerPayload($active),
                'breakdown' => $drawers->breakdown($active),
            ]);
        }

        if ($latestToday) {
            return response()->json([
                'message' => 'Cash drawer closed',
                'status' => 'closed',
                'cash_drawer' => 0,
                'business_date' => $latestToday->business_date,
                'drawer' => $this->drawerPayload($latestToday),
                'breakdown' => $drawers->breakdown($latestToday, $latestToday->closed_at),
            ]);
        }

        return response()->json([
            'message' => 'Cash drawer not opened',
            'status' => 'none',
            'cash_drawer' => 0,
            'business_date' => BusinessDay::dateFor(now()),
            'drawer' => null,
            'breakdown' => null,
        ]);
    }

    public function updateOpenCashDrawer(Request $request, CashDrawerService $drawers)
    {
        $validated = $request->validate([
            'opening_balance' => 'required|numeric|min:0',
        ]);

        $cashDrawer = $drawers->open((float) $validated['opening_balance']);

        return response()->json([
            'message' => 'Cash drawer opened successfully',
            'status' => 'open',
            'cash_drawer' => (float) $cashDrawer->opening_balance,
            'business_date' => $cashDrawer->business_date,
            'drawer' => $this->drawerPayload($cashDrawer),
            'breakdown' => $drawers->breakdown($cashDrawer),
        ]);
    }

    public function closeOpenCashDrawer(Request $request, CashDrawerService $drawers, WhatsAppNotifier $notifier)
    {
        $validated = $request->validate([
            'closing_balance' => 'required|numeric|min:0',
        ]);

        if (!$drawers->active()) {
            if ($drawers->todayLatest()) {
                return response()->json(['message' => 'Cash drawer sudah ditutup hari ini'], 400);
            }
            return response()->json(['message' => 'Cash drawer belum dibuka hari ini'], 404);
        }

        [$cashDrawer, $breakdown] = $drawers->close((float) $validated['closing_balance']);
        $this->sendDrawerRecap($cashDrawer, $breakdown, $notifier);

        return response()->json([
            'message' => 'Cash drawer closed successfully',
            'status' => 'closed',
            'cash_drawer' => $this->drawerPayload($cashDrawer),
            'breakdown' => $breakdown,
        ]);
    }

    private function sendDrawerRecap(CashDrawer $drawer, array $breakdown, WhatsAppNotifier $notifier): void
    {
        try {
            $diff = (float) ($breakdown['difference'] ?? 0);
            $diffLabel = abs($diff) < 0.01 ? 'Sesuai' : ($diff > 0 ? 'LEBIH' : 'KURANG');
            $diffText = abs($diff) < 0.01
                ? 'Rp 0'
                : ($diff < 0 ? '-' : '+') . 'Rp ' . number_format(abs($diff), 0, ',', '.');
            $lines = [
                '*REKAP TUTUP SHIFT*',
                'Tanggal operasional: ' . $drawer->business_date,
                'Dibuka: ' . $drawer->created_at?->format('d/m/Y H:i'),
                'Ditutup: ' . $drawer->closed_at?->format('d/m/Y H:i'),
                'Omset: ' . $this->formatRupiah($breakdown['total_sales'] ?? 0),
                'Cash: ' . $this->formatRupiah($breakdown['cash_sales'] ?? 0),
                'QRIS: ' . $this->formatRupiah($breakdown['qris_sales'] ?? 0),
                'Transfer: ' . $this->formatRupiah($breakdown['transfer_sales'] ?? 0),
                'Cash Out Cash: ' . $this->formatRupiah($breakdown['cash_out_cash'] ?? 0),
                'Expected: ' . $this->formatRupiah($breakdown['expected_balance'] ?? 0),
                'Closing: ' . $this->formatRupiah($breakdown['closing_balance'] ?? 0),
                'Selisih: ' . $diffText . ' (' . $diffLabel . ')',
            ];
            $notifier->sendToSetting(NotificationSettings::SHIFT, implode("\n", $lines));
        } catch (\Throwable $th) {
            \Illuminate\Support\Facades\Log::warning('Gagal kirim rekap tutup shift: ' . $th->getMessage());
        }
    }

    private function formatRupiah($value): string
    {
        return 'Rp ' . number_format((float) $value, 0, ',', '.');
    }

    private function drawerPayload(CashDrawer $drawer): array
    {
        return [
            'id' => $drawer->id,
            'business_date' => $drawer->business_date,
            'opening_balance' => (float) $drawer->opening_balance,
            'closing_balance' => $drawer->closing_balance !== null ? (float) $drawer->closing_balance : null,
            'expected_balance' => $drawer->expected_balance !== null ? (float) $drawer->expected_balance : null,
            'difference' => $drawer->difference !== null ? (float) $drawer->difference : null,
            'opened_at' => $drawer->created_at?->format('Y-m-d H:i:s'),
            'closed_at' => $drawer->closed_at?->format('Y-m-d H:i:s'),
        ];
    }
}
