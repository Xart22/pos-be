<?php

namespace App\Services;

use App\Models\CashDrawer;
use App\Models\CashOut;
use App\Models\Transaction;
use App\Support\BusinessDay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashDrawerService
{
    public function __construct(private PeriodClosingService $periods) {}

    public function active(): ?CashDrawer
    {
        return CashDrawer::whereNull('closed_at')->latest('id')->first();
    }

    public function todayLatest(): ?CashDrawer
    {
        return CashDrawer::where('business_date', BusinessDay::dateFor(now()))
            ->latest('id')
            ->first();
    }

    public function assertOpen(): CashDrawer
    {
        $drawer = $this->active();
        if (!$drawer) {
            throw ValidationException::withMessages([
                'cash_drawer' => 'Cash drawer belum dibuka atau sudah ditutup. Buka cash drawer dulu.',
            ]);
        }

        return $drawer;
    }

    public function open(float $openingBalance): CashDrawer
    {
        $businessDate = BusinessDay::dateFor(now());
        $this->periods->assertOpen($businessDate, 'cash_drawer');

        // ponytail: lock baris aktif mencegah dua drawer aktif berurutan; cukup untuk 1-2 perangkat POS.
        return DB::transaction(function () use ($openingBalance, $businessDate) {
            $active = CashDrawer::whereNull('closed_at')->lockForUpdate()->latest('id')->first();
            if ($active) {
                throw ValidationException::withMessages([
                    'cash_drawer' => 'Cash drawer masih terbuka. Tutup dulu sebelum membuka sesi baru.',
                ]);
            }

            return CashDrawer::create([
                'business_date' => $businessDate,
                'opening_balance' => (int) round($openingBalance),
            ]);
        });
    }

    /**
     * Breakdown kas untuk satu sesi drawer, dihitung dari waktu drawer dibuka sampai $until (default sekarang).
     * CashIn sengaja tidak dihitung (tidak dipakai untuk kas drawer).
     */
    public function breakdown(CashDrawer $drawer, ?Carbon $until = null): array
    {
        $openedAt = $drawer->created_at;
        $closedAt = $until ?? now();

        $sales = Transaction::excludeCanceled()
            ->paidBetween($openedAt, $closedAt)
            ->whereIn('payment_method', ['CASH', 'QRIS', 'TRANSFER'])
            ->get(['payment_method', 'total_price']);

        $cashSales = (float) $sales->where('payment_method', 'CASH')->sum('total_price');
        $qrisSales = (float) $sales->where('payment_method', 'QRIS')->sum('total_price');
        $transferSales = (float) $sales->where('payment_method', 'TRANSFER')->sum('total_price');
        $totalSales = $cashSales + $qrisSales + $transferSales;

        $cashOutCash = (float) CashOut::where('source', 'Cash')
            ->whereBetween('created_at', [$openedAt, $closedAt])
            ->sum('amount');

        $opening = (float) $drawer->opening_balance;
        // Kasbon tunai sudah masuk sebagai Cash Out (source Cash); tidak dihitung lagi terpisah.
        $expected = $opening + $cashSales - $cashOutCash;

        return [
            'opening_balance' => $opening,
            'total_sales' => $totalSales,
            'cash_sales' => $cashSales,
            'qris_sales' => $qrisSales,
            'transfer_sales' => $transferSales,
            'cash_out_cash' => $cashOutCash,
            'expected_balance' => $expected,
            'closing_balance' => $drawer->closing_balance !== null ? (float) $drawer->closing_balance : null,
            'difference' => $drawer->difference !== null ? (float) $drawer->difference : null,
        ];
    }

    /**
     * Tutup drawer aktif. Mengembalikan [drawer, breakdown].
     */
    public function close(float $closingBalance): array
    {
        return DB::transaction(function () use ($closingBalance) {
            $drawer = CashDrawer::whereNull('closed_at')->latest('id')->lockForUpdate()->first();
            if (!$drawer) {
                throw ValidationException::withMessages([
                    'cash_drawer' => 'Cash drawer belum dibuka.',
                ]);
            }

            $closedAt = now();
            $breakdown = $this->breakdown($drawer, $closedAt);
            $expected = (float) $breakdown['expected_balance'];
            $closing = (float) $closingBalance;

            $drawer->closing_balance = (int) round($closing);
            $drawer->expected_balance = (int) round($expected);
            $drawer->difference = (int) round($closing - $expected);
            $drawer->closed_at = $closedAt;
            $drawer->save();

            $breakdown['closing_balance'] = $closing;
            $breakdown['difference'] = $closing - $expected;

            return [$drawer->refresh(), $breakdown];
        });
    }
}
