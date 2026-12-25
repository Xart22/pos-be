<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class BusinessDay
{
    public static function cutoff(): string
    {
        $value = (string) config('pos.business_day_cutoff', '05:00');
        return preg_match('/^\d{2}:\d{2}$/', $value) ? $value : '05:00';
    }

    /**
     * Tanggal operasional untuk timestamp tertentu.
     * Contoh cutoff 05:00: 2026-12-26 00:30 -> 2026-12-25.
     */
    public static function dateFor($at = null): string
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $time = $at ? Carbon::parse($at, $tz) : Carbon::now($tz);
        $time = $time->copy()->setTimezone($tz);

        [$hour, $minute] = array_map('intval', explode(':', self::cutoff()));
        $cutoffToday = $time->copy()->setTime($hour, $minute, 0);

        return $time->lt($cutoffToday)
            ? $time->copy()->subDay()->toDateString()
            : $time->toDateString();
    }

    /**
     * Rentang timestamp absolut untuk satu tanggal operasional.
     * [tanggal cutoff, tanggal+1 cutoff - 1 detik]
     */
    public static function windowFor(string $businessDate): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        [$hour, $minute] = array_map('intval', explode(':', self::cutoff()));

        $start = Carbon::parse($businessDate, $tz)->setTime($hour, $minute, 0);
        $end = $start->copy()->addDay()->subSecond();

        return [$start, $end];
    }

    /**
     * Rentang timestamp untuk beberapa tanggal operasional (inklusif).
     */
    public static function rangeFor(string $startDate, string $endDate): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        [$hour, $minute] = array_map('intval', explode(':', self::cutoff()));

        $start = Carbon::parse($startDate, $tz)->setTime($hour, $minute, 0);
        $end = Carbon::parse($endDate, $tz)->addDay()->setTime($hour, $minute, 0)->subSecond();

        return [$start, $end];
    }
}
