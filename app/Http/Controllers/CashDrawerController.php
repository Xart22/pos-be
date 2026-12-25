<?php

namespace App\Http\Controllers;

use App\Models\CashDrawer;
use App\Services\ActivityLogger;
use App\Services\PeriodClosingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CashDrawerController extends Controller
{
    public function __construct(private PeriodClosingService $periods) {}

    public function correct(Request $request, CashDrawer $cashDrawer)
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $this->periods->assertOpen((string) ($cashDrawer->business_date ?? \App\Support\BusinessDay::dateFor($cashDrawer->created_at)), 'closing_balance');

        $validated = $request->validate([
            'closing_balance' => 'required|numeric|min:0',
            'correction_note' => 'required|string|max:500',
        ]);

        if (!$cashDrawer->closed_at) {
            throw ValidationException::withMessages([
                'closing_balance' => 'Cash drawer masih terbuka, tutup dulu sebelum koreksi.',
            ]);
        }
        if ($cashDrawer->expected_balance === null) {
            throw ValidationException::withMessages([
                'closing_balance' => 'Drawer lama belum memiliki expected balance, tidak bisa dikoreksi otomatis.',
            ]);
        }

        $oldClosing = $cashDrawer->closing_balance !== null ? (float) $cashDrawer->closing_balance : null;
        $oldDifference = $cashDrawer->difference !== null ? (float) $cashDrawer->difference : null;
        $expected = (float) $cashDrawer->expected_balance;
        $newClosing = (float) $validated['closing_balance'];
        $newDifference = $newClosing - $expected;

        $cashDrawer->update([
            'closing_balance' => (int) round($newClosing),
            'difference' => (int) round($newDifference),
            'corrected_at' => now(),
            'corrected_by' => Auth::id(),
            'correction_note' => $validated['correction_note'],
        ]);

        ActivityLogger::log(
            'correct_drawer',
            $cashDrawer,
            'Koreksi closing cash drawer #' . $cashDrawer->id . ': ' . $validated['correction_note'],
            [
                'old' => ['closing_balance' => $oldClosing, 'difference' => $oldDifference],
                'new' => ['closing_balance' => $newClosing, 'difference' => $newDifference],
            ],
            Auth::id(),
            Auth::user()?->name
        );

        return back()->with('success', 'Closing cash drawer berhasil dikoreksi.');
    }
}
