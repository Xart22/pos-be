<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;

class SalaryRecapService
{
    public function forPeriod(string $startDate, string $endDate): array
    {
        return $this->query($startDate, $endDate)
            ->where('role', '!=', 'admin')
            ->get()
            ->map(fn (User $user) => $this->format($user, $startDate, $endDate))
            ->values()
            ->all();
    }

    public function forUser(User $user, string $startDate, string $endDate): array
    {
        $fresh = $this->query($startDate, $endDate)->whereKey($user->id)->firstOrFail();

        return $this->format($fresh, $startDate, $endDate);
    }

    public function whatsappMessage(array $recap, string $startDate, string $endDate): string
    {
        $storeName = Setting::where('name', 'Store Name')->value('value');
        $storeName = trim((string) ($storeName ?: config('app.name')));
        $periodStart = Carbon::parse($startDate)->format('d/m/Y');
        $periodEnd = Carbon::parse($endDate)->format('d/m/Y');

        $lines = [
            '*REKAP GAJI*',
            $storeName !== '' ? $storeName : null,
            "Periode: {$periodStart} s/d {$periodEnd}",
            '',
            'Nama: ' . $recap['name'],
            'Gaji Pokok: ' . $this->rupiah($recap['base_gaji']),
            'Kehadiran: ' . $recap['hadir'] . ' hari (Full Shift: ' . $recap['full_time'] . ' kali)',
            'Total Beban Gaji: ' . $this->rupiah($recap['total_gaji']),
            'Kasbon Disetujui: ' . $this->rupiah($recap['total_cashbon']),
            '*Gaji Take Home (Setelah Kasbon): ' . $this->rupiah($recap['gaji_bersih']) . '*',
            '',
            'Silakan cek dan terima transfer gaji sesuai nominal di atas. Terima kasih.',
        ];

        return implode("\n", array_values(array_filter($lines, fn ($line) => $line !== null)));
    }

    private function query(string $startDate, string $endDate)
    {
        return User::query()
            ->withCount(['absensi as hadir_count' => function ($q) use ($startDate, $endDate) {
                $q->whereBetween('tanggal', [$startDate, $endDate]);
            }])
            ->withCount(['absensi as shift' => function ($q) use ($startDate, $endDate) {
                $q->whereBetween('tanggal', [$startDate, $endDate])->where('shift', 'Full Time');
            }])
            ->with(['cashbon' => function ($q) use ($startDate, $endDate) {
                $q->whereBetween('tanggal', [$startDate, $endDate])->where('status', 'Disetujui');
            }]);
    }

    private function format(User $user, string $startDate, string $endDate): array
    {
        $baseGaji = (float) $user->base_gaji;
        $hadir = (int) $user->hadir_count;
        $fullTime = (int) $user->shift;
        $daily = $baseGaji / 26;
        $totalGaji = ($hadir * $daily) + ($fullTime * $daily);
        $totalCashbon = (float) $user->cashbon->sum('jumlah');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'base_gaji' => $baseGaji,
            'total_gaji' => $totalGaji,
            'cashbon' => $user->cashbon->values(),
            'total_cashbon' => $totalCashbon,
            'gaji_bersih' => $totalGaji - $totalCashbon,
            'hadir' => $hadir,
            'full_time' => $fullTime,
            'data_absensi' => $user->absensi()->whereBetween('tanggal', [
                $startDate,
                $endDate,
            ])->get()->values(),
        ];
    }

    private function rupiah(float $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}
