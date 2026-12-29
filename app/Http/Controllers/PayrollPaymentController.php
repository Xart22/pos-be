<?php

namespace App\Http\Controllers;

use App\Models\PayrollPayment;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SalaryRecapService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PayrollPaymentController extends Controller
{
    public function __construct(private SalaryRecapService $salaryRecaps) {}

    public function store(Request $request)
    {
        $this->ensureManager();

        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'note' => 'nullable|string|max:500',
        ]);

        $user = User::findOrFail($validated['user_id']);
        if ($user->role === 'admin') {
            throw ValidationException::withMessages(['user_id' => 'Admin tidak termasuk rekap gaji karyawan.']);
        }

        $start = Carbon::createFromFormat('Y-m', $validated['period'])->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $validated['period'])->endOfMonth()->toDateString();
        $recap = $this->salaryRecaps->forUser($user, $start, $end);

        PayrollPayment::updateOrCreate(
            ['user_id' => $user->id, 'period' => $validated['period']],
            [
                'total_gaji' => round((float) $recap['total_gaji'], 2),
                'total_cashbon' => round((float) $recap['total_cashbon'], 2),
                'take_home' => round((float) $recap['gaji_bersih'], 2),
                'paid_at' => now(),
                'paid_by' => Auth::id(),
                'note' => $validated['note'] ?? null,
            ],
        );

        return back()->with('success', "Gaji {$user->name} periode {$validated['period']} ditandai sudah dibayar.");
    }

    public function destroy(Request $request, PayrollPayment $payment)
    {
        $this->ensureManager();

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $user = $payment->user;
        $old = $payment->only(['user_id', 'period', 'total_gaji', 'total_cashbon', 'take_home', 'paid_at', 'note']);
        ActivityLogger::log(
            'payroll_unmark',
            $payment,
            'Batalkan pembayaran gaji ' . ($user?->name ?? 'User #' . $payment->user_id) . ' periode ' . $payment->period . ': ' . $validated['reason'],
            ['old' => $old]
        );
        $payment->delete();

        return back()->with('success', 'Status pembayaran gaji dibatalkan.');
    }

    private function ensureManager(): void
    {
        abort_if(!in_array(Auth::user()?->role, ['admin', 'owner'], true), 403, 'Anda tidak memiliki akses.');
    }
}
