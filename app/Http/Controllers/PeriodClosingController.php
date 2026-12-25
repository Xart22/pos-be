<?php

namespace App\Http\Controllers;

use App\Models\PeriodClosing;
use App\Services\ActivityLogger;
use App\Services\PeriodClosingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PeriodClosingController extends Controller
{
    public function __construct(private PeriodClosingService $periods) {}

    public function index()
    {
        $this->ensureAdmin();

        $closings = PeriodClosing::orderByDesc('end_date')->orderByDesc('id')->get();
        $users = \App\Models\User::whereIn('id', $closings->pluck('closed_by')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('period-closings/page', [
            'closings' => $closings->map(fn (PeriodClosing $closing) => [
                'id' => $closing->id,
                'start_date' => $closing->start_date,
                'end_date' => $closing->end_date,
                'note' => $closing->note,
                'closed_by' => $closing->closed_by ? ($users[$closing->closed_by] ?? ('User #' . $closing->closed_by)) : '-',
                'created_at' => $closing->created_at?->format('Y-m-d H:i'),
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date',
            'note' => 'nullable|string|max:500',
        ]);

        $closing = DB::transaction(function () use ($validated) {
            $closing = $this->periods->close(
                $validated['start_date'],
                $validated['end_date'],
                $validated['note'] ?? null,
                Auth::id()
            );

            // Snapshot laporan final saat tutup buku (master berubah setelah ini tidak memengaruhi laporan periode ini).
            $snapshot = app(ReportController::class)->buildReportData(
                $validated['start_date'],
                $validated['end_date']
            );
            DB::table('period_closings')->where('id', $closing->id)->update([
                'report_snapshot' => json_encode($snapshot, JSON_PRESERVE_ZERO_FRACTION),
            ]);

            return $closing->fresh();
        });

        ActivityLogger::log('close_period', $closing, 'Tutup periode ' . $closing->start_date . ' s/d ' . $closing->end_date . ($closing->note ? ': ' . $closing->note : ''));

        return back()->with('success', 'Periode berhasil ditutup. Laporan periode ini di-snapshot dan dikunci.');
    }

    public function destroy(Request $request, PeriodClosing $periodClosing)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        ActivityLogger::log(
            'reopen_period',
            $periodClosing,
            'Buka kunci periode ' . $periodClosing->start_date . ' s/d ' . $periodClosing->end_date . ': ' . $validated['reason']
        );
        $this->periods->reopen($periodClosing);

        return back()->with('success', 'Kunci periode dibuka.');
    }

    private function ensureAdmin(): void
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');
    }
}
