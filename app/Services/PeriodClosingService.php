<?php

namespace App\Services;

use App\Models\CashDrawer;
use App\Models\PeriodClosing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PeriodClosingService
{
    public function isLocked(string $date): bool
    {
        return PeriodClosing::query()
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->exists();
    }

    public function assertOpen(string $date, string $field = 'tanggal'): void
    {
        if ($this->isLocked($date)) {
            throw ValidationException::withMessages([
                $field => "Periode {$date} sudah ditutup. Buka kunci periode dulu.",
            ]);
        }
    }

    public function close(string $startDate, string $endDate, ?string $note, ?int $userId): PeriodClosing
    {
        if ($startDate > $endDate) {
            throw ValidationException::withMessages([
                'start_date' => 'Tanggal mulai harus lebih kecil atau sama dengan tanggal selesai.',
            ]);
        }

        return DB::transaction(function () use ($startDate, $endDate, $note, $userId) {
            $overlap = PeriodClosing::query()
                ->whereDate('start_date', '<=', $endDate)
                ->whereDate('end_date', '>=', $startDate)
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages([
                    'start_date' => 'Rentang periode overlap dengan periode yang sudah ditutup.',
                ]);
            }

            $activeDrawer = CashDrawer::query()
                ->whereNull('closed_at')
                ->whereDate('business_date', '>=', $startDate)
                ->whereDate('business_date', '<=', $endDate)
                ->exists();
            if ($activeDrawer) {
                throw ValidationException::withMessages([
                    'start_date' => 'Tutup cash drawer dulu sebelum menutup periode ini.',
                ]);
            }

            return PeriodClosing::create([
                'start_date' => $startDate,
                'end_date' => $endDate,
                'closed_by' => $userId,
                'note' => $note,
            ]);
        });
    }

    public function reopen(PeriodClosing $closing): void
    {
        $closing->delete();
    }
}
