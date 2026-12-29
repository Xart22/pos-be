<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\Cashbon;
use App\Models\CashOut;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Operational;
use App\Models\PayrollPayment;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class DashboardController extends Controller
{
    /**
     * Display the dashboard view.
     *
     * @return \Inertia\Response
     */
    public function index(Request $request)
    {
        $now = now();
        $businessDate = BusinessDay::dateFor($now);
        $businessDateCarbon = Carbon::parse($businessDate);

        // Periode bulan berjalan berdasarkan hari operasional (cutoff 05:00).
        $startOfPeriod = $businessDateCarbon->copy()->startOfMonth()->startOfDay();
        $endOfPeriod   = $businessDateCarbon->copy()->endOfMonth()->endOfDay();
        [$monthStartAt, $monthEndAt] = BusinessDay::rangeFor(
            $startOfPeriod->toDateString(),
            $endOfPeriod->toDateString()
        );

        // Batas "hari ini" operasional.
        [$todayStart, $todayEnd] = BusinessDay::windowFor($businessDate);

        if (Auth::user()->role === 'admin') {
            $currentMonth = $businessDateCarbon->month;
            $currentYear = $businessDateCarbon->year;
            $currentDate = $businessDateCarbon->day;

            $numberOfDays = $businessDateCarbon->daysInMonth;


            $user = User::where('role', "!=", 'admin')->with(['absensiThisMonth', 'cashbons'])->get();
            $load = [];
            $totalGajiAll = 0;
            $totalOperational = (Operational::all()->sum('harga') / $numberOfDays) * (int) $currentDate;
            $cashbon = Cashbon::whereBetween('tanggal', [$startOfPeriod->toDateString(), $endOfPeriod->toDateString()])->where('status', 'Disetujui')->sum('jumlah');

            $cashOut = CashOut::whereBetween('tanggal', [$startOfPeriod->toDateString(), $endOfPeriod->toDateString()])->where('kategori', 'Operasional')->sum('amount');

            foreach ($user as $usr) {
                $baseGaji = $usr->base_gaji / 26;
                $totalGaji = 0;
                foreach ($usr->absensiThisMonth as $absensi) {
                    if ($absensi->shift === 'Full Time') {
                        $totalGaji += $baseGaji * 2;
                    } else {
                        $totalGaji += $baseGaji;
                    }
                }


                $userCashbon = $usr->cashbons->sum('jumlah');
                $netto = $totalGaji - $userCashbon;
                $load[$usr->name]['base_gaji'] = $baseGaji;
                $load[$usr->name]['cashbon'] = $userCashbon;
                $load[$usr->name]['netto'] = $netto;
                $totalGajiAll += $netto;
            }



            $omsetToday = Transaction::excludeCanceled()->paidBetween($todayStart, $todayEnd)
                ->sum('total_price');
            $omsetToday -= (float) TransactionReturn::whereDate('tanggal', $businessDate)->sum('total_refund');
            $jumlahTransaksiToday = Transaction::excludeCanceled()->paidBetween($todayStart, $todayEnd)->where("total_price", "!=", 0)
                ->count();

            $totalTransaksiQris = Transaction::excludeCanceled()->where('payment_method', 'QRIS')
                ->paidBetween($todayStart, $todayEnd)
                ->sum('total_price');

            $totalTransaksiCash = Transaction::excludeCanceled()->where('payment_method', 'CASH')
                ->paidBetween($todayStart, $todayEnd)
                ->sum('total_price');

            $omsetThisMonth = Transaction::excludeCanceled()->paidBetween($monthStartAt, $monthEndAt)
                ->sum('total_price');
            $omsetThisMonth -= (float) TransactionReturn::whereBetween('tanggal', [
                $startOfPeriod->toDateString(),
                $endOfPeriod->toDateString(),
            ])->sum('total_refund');

            $jumlahTransaksiThisMonth = Transaction::excludeCanceled()->paidBetween($monthStartAt, $monthEndAt)
                ->count();

            $totalTransaksiQrisThisMonth = Transaction::excludeCanceled()->where('payment_method', 'QRIS')
                ->paidBetween($monthStartAt, $monthEndAt)
                ->sum('total_price');

            $totalTransaksiCashThisMonth = Transaction::excludeCanceled()->where('payment_method', 'CASH')
                ->paidBetween($monthStartAt, $monthEndAt)
                ->sum('total_price');

            $categories = Category::get()->sortBy('position')->values()->all();
            $menu = Menu::all();

            $dataOmset = Transaction::excludeCanceled()->paidBetween($monthStartAt, $monthEndAt)
                ->get(['paid_at', 'created_at', 'total_price'])
                ->groupBy(fn ($trx) => BusinessDay::dateFor($trx->paidDate()))
                ->map(fn ($rows, $date) => (object) [
                    'date' => $date,
                    'Omset' => (float) $rows->sum('total_price'),
                ])
                ->sortKeys()
                ->values();

            $lastMonthStart = $startOfPeriod->copy()->subMonthNoOverflow();
            $lastMonthEnd = $lastMonthStart->copy()->endOfMonth();
            [$lastMonthStartAt, $lastMonthEndAt] = BusinessDay::rangeFor(
                $lastMonthStart->toDateString(),
                $lastMonthEnd->toDateString()
            );

            $dataOmsetLastMonth = Transaction::excludeCanceled()->paidBetween($lastMonthStartAt, $lastMonthEndAt)
                ->get(['paid_at', 'created_at', 'total_price'])
                ->groupBy(fn ($trx) => BusinessDay::dateFor($trx->paidDate()))
                ->map(fn ($rows, $date) => (object) [
                    'date' => $date,
                    'Omset' => (float) $rows->sum('total_price'),
                ])
                ->sortKeys()
                ->values();

            $transactions = Transaction::excludeCanceled()->paidBetween($todayStart, $todayEnd)->where("total_price", "!=", 0)->get();

            // $transactions = Transaction::excludeCanceled()->whereBetween('created_at', [
            //     $startOfPeriod->copy()->subMonth(),
            //     $endOfPeriod->copy()->subMonth(),
            // ])->get();

            $transactions->load([
                'details.menu.category',
                'details.variants.variantOption.variant'
            ]);

            $transFood = [];
            $transDrink = [];
            $transUnknown = [];

            foreach ($transactions as $tx) {
                foreach ($tx->details as $detail) {
                    $menu       = $detail->menu;
                    $categoryId = $menu->category->id ?? null;
                    $categoryType = $menu->category->type ?? null;

                    // Hitung sekali saja
                    $quantity      = (int) $detail->quantity;
                    $basePrice     = (float) ($detail->price ?? $menu->price ?? 0);
                    $variantPrice  = (float) $detail->variants->sum(function ($variant) {
                        return (float) ($variant->price ?? $variant->variantOption?->price ?? 0);
                    });

                    // Susun info variant (nama, harga, dsb)
                    $variantItems = $detail->variants->map(function ($variant) {
                        return [
                            'variant_name' => $variant->variantOption->variant->name ?? null,
                            'name'         => $variant->variantOption->name ?? null,
                            'price'        => (float) ($variant->price ?? $variant->variantOption?->price ?? 0),
                        ];
                    });

                    // Untuk pembeda menu minuman, gunakan nama varian yang diurutkan agar konsisten
                    $variantNames = $detail->variants
                        ->pluck('variantOption.name')
                        ->filter()
                        ->sort()
                        ->values()
                        ->all();

                    // BUAT KEY:
                    // - Food: gabung berdasarkan nama menu saja
                    // - Drink: jika ada varian maka gabung per "menu + varian", jika tidak ada varian ya nama menu saja
                    $baseKey = $menu->name ?? 'Unknown';
                    $drinkKey = $variantNames
                        ? $baseKey . ' - ' . implode(', ', $variantNames)
                        : $baseKey;
                    if (str_contains(strtolower($drinkKey), 'large')) {
                        $drinkKey = $baseKey . " - L";
                    } else if (str_contains(strtolower($drinkKey), 'reguler')) {
                        $drinkKey = $baseKey . " - R";
                    }
                    // Normalized row (sekali bikin, nanti tinggal ditambah kuantitas & total)
                    $row = [
                        'menu'          => $baseKey,
                        'category'      => $categoryId,
                        'quantity'      => $quantity,
                        'base_price'    => $basePrice,
                        'variant_price' => $variantPrice,
                        'total_price'   => ($basePrice + $variantPrice) * $quantity,
                        'variants'      => $variantItems,
                    ];

                    // Tentukan bucket & key
                    if ($categoryType === 'kitchen') {
                        $key = $baseKey; // food: gabung per nama menu
                        if (!isset($transFood[$key])) {
                            $transFood[$key] = $row;
                        } else {
                            $transFood[$key]['quantity']    += $row['quantity'];
                            $transFood[$key]['total_price'] += $row['total_price'];
                        }
                    } elseif ($categoryType === 'bar') {
                        $key = $drinkKey; // drink: bedakan varian
                        // Perbarui label 'menu' agar tampak nama + varian saat disimpan
                        $row['menu'] = $key;
                        if (!isset($transDrink[$key])) {
                            $transDrink[$key] = $row;
                        } else {
                            $transDrink[$key]['quantity']    += $row['quantity'];
                            $transDrink[$key]['total_price'] += $row['total_price'];
                        }
                    } else {
                        // Unknown: simpan apa adanya (kalau mau digabung, bisa pakai key $baseKey juga)
                        $transUnknown[] = $row;
                    }
                }
            }

            // Jika butuh array numerik (bukan assoc), reindex:
            $transFood    = array_values($transFood);
            $transDrink   = array_values($transDrink);
            // $transUnknown sudah numerik


            $totalCashOut = CashOut::whereBetween('tanggal', [$startOfPeriod->toDateString(), $endOfPeriod->toDateString()])
                ->sum('amount');




            return Inertia::render('dashboard/dashboard', [
                'omsetToday' => $omsetToday,
                'jumlahTransaksiToday' => $jumlahTransaksiToday,
                'totalTransaksiQris' => $totalTransaksiQris,
                'totalTransaksiCash' => $totalTransaksiCash,
                'omsetThisMonth' => $omsetThisMonth,
                'jumlahTransaksiThisMonth' => $jumlahTransaksiThisMonth,
                'totalTransaksiQrisThisMonth' => $totalTransaksiQrisThisMonth,
                'totalTransaksiCashThisMonth' => $totalTransaksiCashThisMonth,
                'period' => [
                    'start' => $startOfPeriod->format('Y-m-d'),
                    'end' => $endOfPeriod->format('Y-m-d'),
                ],
                'categories' => $categories,
                'dataOmset' => $dataOmset,
                'dataOmsetLastMonth' => $dataOmsetLastMonth,
                'txDrink' => $transDrink,
                'txFood' => $transFood,
                'txUnknown' => $transUnknown,

                'totalCashOut' => $totalCashOut,
                'totalGajiAll' => $totalGajiAll,
                'totalOperational' => $totalOperational,
                'load' => $load,
                'cashbon' => $cashbon,
                'cashOut' => $cashOut,

            ]);
        }


        $absensis = Absensi::where('user_id', Auth::id())
            ->orderBy('tanggal', 'desc')
            ->get()
            ->map(function ($absensi) {
                $baseGaji = Auth::user()->base_gaji / 26; // Assuming 26 working days in a month
                $absensi->take_home_pay = $absensi->shift === 'Full Time' ? number_format($baseGaji * 2, 0, ',', '.') : number_format($baseGaji, 0, ',', '.');
                return $absensi;
            });

        $type = null;
        $todayHasAbsensi = $absensis->firstWhere('tanggal', $businessDate);
        if ($todayHasAbsensi) {
            $type = $todayHasAbsensi->jam_masuk ? "Absen Pulang" : "Absen Masuk";
        } else {
            $type = "Absen Masuk";
        }

        $payrollPeriod = $startOfPeriod->format('Y-m');
        $payrollPayments = PayrollPayment::where('user_id', Auth::id())
            ->orderByDesc('period')
            ->get();
        $currentPayrollPayment = $payrollPayments->firstWhere('period', $payrollPeriod);
        $formatPayrollPayment = fn (?PayrollPayment $payment) => $payment ? [
            'id' => $payment->id,
            'period' => $payment->period,
            'total_gaji' => (float) $payment->total_gaji,
            'total_cashbon' => (float) $payment->total_cashbon,
            'take_home' => (float) $payment->take_home,
            'paid_at' => $payment->paid_at?->format('Y-m-d H:i'),
            'note' => $payment->note,
        ] : null;

        return Inertia::render('dashboard/pegawai/dashboard', [
            'payrollPeriod' => $payrollPeriod,
            'payrollPayment' => $formatPayrollPayment($currentPayrollPayment),
            'payrollHistory' => $payrollPayments->map(fn ($payment) => $formatPayrollPayment($payment))->values(),
            'absensis' => $absensis,
            'fullTimeCount' => $absensis->where('shift', 'Full Time')->count(),
            'totalEarnings' => $absensis->sum(function ($absensi) {
                $cleanValue = str_replace(['Rp', '.', ','], '', $absensi->take_home_pay);
                return (int)$cleanValue;
            }),
            'paid' => Cashbon::where('user_id', Auth::id())->where('status', 'Disetujui')->whereBetween('tanggal', [$startOfPeriod->toDateString(), $endOfPeriod->toDateString()])->sum('jumlah'),
            'cashbonHistory' => Cashbon::where('user_id', Auth::id())
                ->orderByDesc('tanggal')
                ->orderByDesc('id')
                ->get(['id', 'kode', 'tanggal', 'jumlah', 'source', 'status', 'keterangan', 'created_at']),

            'type' => $type,
        ]);
    }


    /**
     * Handle the form submission for absensi.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function handleSubmit(Request $request)
    {

        $lat = -6.946912929555798;
        $long = 107.7250390895087;
        $distance = 100; // in meters

        if (!$request->has('latitude') || !$request->has('longitude')) {
            return redirect()->back()->withErrors(['location' => 'Lokasi tidak tersedia.']);
        }

        $userLat = $request->input('latitude');
        $userLong = $request->input('longitude');
        $calculatedDistance = $this->calculateDistance($lat, $long, $userLat, $userLong);
        if ($calculatedDistance > $distance) {
            return redirect()->back()->withErrors(['location' => 'Anda tidak berada di lokasi yang ditentukan.']);
        }

        $absensi = new Absensi();
        $absensi->user_id = Auth::id();
        $absensi->tanggal = now()->format('Y-m-d');
        $absensi->shift = $request->shift;
        $absensi->jam_masuk = $request->type === 'Absen Masuk' ? now()->format('H:i:s') : null;
        $absensi->save();

        return redirect()->back()->with('success', 'Absensi berhasil disimpan.');
    }
    public function show()
    {
        return Inertia::render('dashboard/show');
    }


    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371000; // Earth radius in meters

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c; // Distance in meters
    }
}

