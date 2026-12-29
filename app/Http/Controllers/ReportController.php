<?php

namespace App\Http\Controllers;

use App\Models\Cashbon;
use App\Models\CashOut;
use App\Models\Operational;
use App\Models\PaymentSettlement;
use App\Models\PayrollPayment;
use App\Models\PeriodClosing;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\TransactionReturnItem;
use App\Models\User;
use App\Models\Waste;
use App\Services\RecipeResolver;
use App\Services\SalaryRecapService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Illuminate\Support\Carbon;

class ReportController extends Controller
{
    // HPP estimasi untuk menu/varian yang belum punya resep.
    private const FALLBACK_HPP_RATE = 0.35;

    public function __construct(
        private RecipeResolver $recipes,
        private SalaryRecapService $salaryRecaps,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index($start = null, $end = null)
    {
        $endDefault = BusinessDay::dateFor(now());
        $startDateString = $start
            ? Carbon::parse($start)->toDateString()
            : Carbon::parse($endDefault)->startOfMonth()->toDateString();
        $endDateString = $end ? Carbon::parse($end)->toDateString() : $endDefault;

        $snapshot = PeriodClosing::query()
            ->whereDate('start_date', $startDateString)
            ->whereDate('end_date', $endDateString)
            ->whereNotNull('report_snapshot')
            ->first();

        if ($snapshot) {
            $data = json_decode((string) $snapshot->report_snapshot, true);
            if (is_array($data)) {
                $data['startDate'] = $startDateString;
                $data['endDate'] = $endDateString;
                $data['is_snapshot'] = true;
                $data['snapshot_closed_at'] = $snapshot->created_at?->format('Y-m-d H:i:s');
                $data['snapshot_note'] = $snapshot->note;
                $data['canSendSalaryRecap'] = in_array(Auth::user()?->role, ['admin', 'owner'], true);
                $data['canManagePayroll'] = in_array(Auth::user()?->role, ['admin', 'owner'], true);
                $data = $this->attachPayrollPayments($data, $this->payrollPeriodFor($startDateString, $endDateString));

                return Inertia::render('report/page', $data);
            }
        }

        $data = $this->buildReportData($startDateString, $endDateString);
        $data['is_snapshot'] = false;
        $data['snapshot_closed_at'] = null;
        $data['snapshot_note'] = null;
        $data['canSendSalaryRecap'] = in_array(Auth::user()?->role, ['admin', 'owner'], true);
        $data['canManagePayroll'] = in_array(Auth::user()?->role, ['admin', 'owner'], true);

        return Inertia::render('report/page', $data);
    }

    public function buildReportData(string $startDateString, string $endDateString): array
    {
        $endDefault = BusinessDay::dateFor(now());
        $startDate = Carbon::parse($startDateString)->startOfDay();
        $endDate = Carbon::parse($endDateString)->startOfDay();
        [$rangeStart, $rangeEnd] = BusinessDay::rangeFor($startDateString, $endDateString);

        $startOfPeriod = $startDate;
        $endOfPeriod = $endDate->copy()->endOfDay();


        $operational = Operational::get();
        $monthlyOperational = (float) $operational->sum('harga');

        $cashOutRows = CashOut::whereBetween('tanggal', [$startDateString, $endDateString])->get();
        $totalCashOutCash = (float) $cashOutRows->where('source', 'Cash')->sum('amount');
        $totalCashOutDebit = (float) $cashOutRows->where('source', 'Debit')->sum('amount');
        $totalCashOutBar = (float) $cashOutRows->where('kategori', 'Bar')->sum('amount');
        $totalCashOutKitchen = (float) $cashOutRows->where('kategori', 'Kitchen')->sum('amount');
        $totalCashOutOperational = (float) $cashOutRows->where('kategori', 'Operasional')->sum('amount');
        $totalCashOutRnd = (float) $cashOutRows->where('kategori', 'RND')->sum('amount');

        $wasteByDate = Waste::whereBetween('tanggal', [$startDateString, $endDateString])
            ->selectRaw('tanggal as date, SUM(total_cost) as cost_waste')
            ->groupBy('tanggal')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->date => (float) $row->cost_waste]);
        $totalWaste = (float) $wasteByDate->sum();

        $settlementRows = PaymentSettlement::whereBetween('tanggal', [$startDateString, $endDateString])
            ->get(['tanggal', 'fee_amount']);
        $feeByDate = $settlementRows
            ->groupBy('tanggal')
            ->map(fn ($rows) => (float) $rows->sum('fee_amount'));
        $totalFees = (float) $settlementRows->sum('fee_amount');

        // Retur/refund sebagian: mengurangi omset & HPP di periode retur (adjustment period).
        $returnRows = TransactionReturn::with([
            'transaction:id,order_id',
            'user:id,name',
            'bankAccount:id,name',
            'items.detail.menu.category',
            'items.detail.ingredients',
        ])
            ->whereBetween('tanggal', [$startDateString, $endDateString])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();
        $returnByDate = $returnRows->groupBy('tanggal')->map(fn ($rows) => (float) $rows->sum('total_refund'));
        $returnHppByDate = $returnRows->groupBy('tanggal')->map(fn ($rows) => (float) $rows->sum('hpp_reversed'));
        $totalReturns = (float) $returnRows->sum('total_refund');
        $totalReturnHpp = (float) $returnRows->sum('hpp_reversed');
        $returnList = $returnRows->map(fn (TransactionReturn $ret) => [
            'tanggal' => $ret->tanggal,
            'order_id' => $ret->transaction?->order_id ?? '-',
            'refund_method' => $ret->refund_method,
            'bank_account' => $ret->bankAccount?->name,
            'total_refund' => (float) $ret->total_refund,
            'hpp_reversed' => (float) $ret->hpp_reversed,
            'reason' => $ret->reason,
            'user' => $ret->user?->name ?? '-',
        ])->values();

        //merge cashout if same tanggal anda kategori
        // Void/refund yang terjadi di periode ini (per adjustment period).
        $voids = Transaction::query()
            ->where('status', 'CANCEL')
            ->whereBetween('voided_at', [$rangeStart, $rangeEnd])
            ->orderByDesc('voided_at')
            ->get(['id', 'order_id', 'paid_at', 'created_at', 'payment_method', 'total_price', 'voided_at', 'voided_by', 'void_reason']);

        $voidUserNames = User::whereIn('id', $voids->pluck('voided_by')->filter()->unique())->pluck('name', 'id');
        $voidRows = $voids->map(fn ($trx) => [
            'order_id' => $trx->order_id,
            'paid_at' => ($trx->paid_at ?? $trx->created_at)?->format('Y-m-d H:i'),
            'payment_method' => $trx->payment_method,
            'total_price' => (float) $trx->total_price,
            'voided_at' => $trx->voided_at?->format('Y-m-d H:i'),
            'voided_by' => $trx->voided_by ? ($voidUserNames[$trx->voided_by] ?? ('User #' . $trx->voided_by)) : '-',
            'void_reason' => $trx->void_reason,
        ])->values();

        $cashOut = $cashOutRows
            ->groupBy(fn($x) => $x->kategori . '|' . $x->tanggal)
            ->map(function ($items, $groupKey) {
                [$kategori, $tanggal] = explode('|', $groupKey, 2);

                return [
                    'tanggal'     => $tanggal,
                    'kategori'    => $kategori,
                    'description' => $items->pluck('description')->filter()->join("\n"), // lebih aman utk React
                    'amount'      => (float) $items->sum('amount'),
                    'source'      => $items->pluck('source')->filter()->join("\n"),
                ];
            })
            ->values()
            // optional: sorting biar rapi
            ->sortBy(['tanggal', 'kategori'])
            ->values();

        $sumOperational = $this->proratedOperationalCost($startOfPeriod, $endOfPeriod, $monthlyOperational);

        $data_karyawan = array_map(function ($recap) use ($startDateString, $endDateString) {
            $recap['wa_recap_message'] = $this->salaryRecaps->whatsappMessage($recap, $startDateString, $endDateString);
            return $recap;
        }, $this->salaryRecaps->forPeriod($startDateString, $endDateString));


        // Kasbon yang dibayarkan tunai mengikuti waktu approval (sama dengan expected cash drawer).
        $totalCashbon = (float) Cashbon::where('status', 'Disetujui')
            ->whereBetween('approved_at', [$rangeStart, $rangeEnd])
            ->sum('jumlah');
        $transactionSummary = Transaction::excludeCanceled()
            ->paidBetween($rangeStart, $rangeEnd)
            ->selectRaw('COALESCE(SUM(sub_total), 0) as total_subtotal')
            ->selectRaw('COALESCE(SUM(discount), 0) as total_discount')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_redeem = 1 THEN 1 ELSE 0 END), 0) as total_redeem_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_redeem = 1 THEN sub_total ELSE 0 END), 0) as total_redeem_value')
            ->first();

        $usedIngredients = $this->generateReport($rangeStart, $rangeEnd);
        $redemIngredients = $this->generateReport($rangeStart, $rangeEnd, true);
        $costByDate = $usedIngredients['cost_by_date'];
        $costBarByDate = $usedIngredients['cost_by_date_bar'];
        $costKitchenByDate = $usedIngredients['cost_by_date_kitchen'];
        $costUnknownByDate = $usedIngredients['cost_by_date_unknown'];

        $mergeCosts = function ($source) use (&$costByDate) {
            foreach ($source as $date => $cost) {
                $costByDate->put($date, (float) $costByDate->get($date, 0) + (float) $cost);
            }
        };
        $mergeCosts($redemIngredients['cost_by_date']);
        foreach ($redemIngredients['cost_by_date_bar'] as $date => $cost) {
            $costBarByDate->put($date, (float) $costBarByDate->get($date, 0) + (float) $cost);
        }
        foreach ($redemIngredients['cost_by_date_kitchen'] as $date => $cost) {
            $costKitchenByDate->put($date, (float) $costKitchenByDate->get($date, 0) + (float) $cost);
        }
        foreach ($redemIngredients['cost_by_date_unknown'] as $date => $cost) {
            $costUnknownByDate->put($date, (float) $costUnknownByDate->get($date, 0) + (float) $cost);
        }

        // Retur restock mengurangi HPP di kategori asal item.
        $returnHppByCategory = ['bar' => [], 'kitchen' => [], 'unknown' => []];
        foreach ($returnRows as $ret) {
            foreach ($ret->items as $returnItem) {
                if (!$returnItem->restock || !$returnItem->detail) {
                    continue;
                }
                $detail = $returnItem->detail;
                $ratioQty = (int) $returnItem->quantity / max(1, (int) $detail->quantity);
                $itemHpp = 0.0;
                foreach ($detail->ingredients as $ing) {
                    if ((float) $ing->quantity > 0) {
                        $itemHpp += (float) $ing->total_cost * $ratioQty;
                    }
                }
                $type = $detail->menu?->category?->type;
                $bucket = in_array($type, ['bar', 'kitchen'], true) ? $type : 'unknown';
                $returnHppByCategory[$bucket][$ret->tanggal] =
                    ($returnHppByCategory[$bucket][$ret->tanggal] ?? 0.0) + $itemHpp;
            }
        }
        foreach ($returnHppByCategory['bar'] as $date => $amount) {
            $costBarByDate->put($date, (float) $costBarByDate->get($date, 0) - (float) $amount);
        }
        foreach ($returnHppByCategory['kitchen'] as $date => $amount) {
            $costKitchenByDate->put($date, (float) $costKitchenByDate->get($date, 0) - (float) $amount);
        }
        foreach ($returnHppByCategory['unknown'] as $date => $amount) {
            $costUnknownByDate->put($date, (float) $costUnknownByDate->get($date, 0) - (float) $amount);
        }
        foreach ($returnHppByDate as $date => $amount) {
            $costByDate->put($date, (float) $costByDate->get($date, 0) - (float) $amount);
        }
        // Pastikan jumlah split selalu sama dengan total HPP (selisih pembulatan masuk Unknown).
        foreach ($costByDate as $date => $total) {
            $splitTotal = (float) $costBarByDate->get($date, 0)
                + (float) $costKitchenByDate->get($date, 0)
                + (float) $costUnknownByDate->get($date, 0);
            $diff = (float) $total - $splitTotal;
            if (abs($diff) > 0.001) {
                $costUnknownByDate->put($date, (float) $costUnknownByDate->get($date, 0) + $diff);
            }
        }

        // Omset dikumpulkan per hari operasional (cutoff 05:00), lalu dikurangi retur sebagian.
        $omsetByDate = Transaction::excludeCanceled()
            ->paidBetween($rangeStart, $rangeEnd)
            ->get(['paid_at', 'created_at', 'total_price', 'payment_method'])
            ->groupBy(fn ($trx) => BusinessDay::dateFor($trx->paidDate()))
            ->map(fn ($rows, $date) => (object) [
                'date' => $date,
                'omset' => (float) $rows->sum('total_price'),
                'qris' => (float) $rows->where('payment_method', 'QRIS')->sum('total_price'),
                'transfer' => (float) $rows->where('payment_method', 'TRANSFER')->sum('total_price'),
                'cash' => (float) $rows->where('payment_method', 'CASH')->sum('total_price'),
            ]);
        foreach ($returnByDate as $date => $amount) {
            $existing = $omsetByDate->get($date);
            $omsetByDate->put($date, (object) [
                'date' => $date,
                'omset' => (float) ($existing->omset ?? 0) - (float) $amount,
                'qris' => (float) ($existing->qris ?? 0),
                'transfer' => (float) ($existing->transfer ?? 0),
                'cash' => (float) ($existing->cash ?? 0),
            ]);
        }

        $drawer = DB::table('cash_drawers')
            ->selectRaw('business_date as date')
            ->selectRaw('SUM(opening_balance) as opening_balance')
            ->selectRaw('SUM(closing_balance) as closing_balance')
            ->selectRaw('SUM(expected_balance) as expected_balance')
            ->selectRaw('SUM(difference) as difference')
            ->whereBetween('business_date', [$startDateString, $endDateString])
            ->groupBy('business_date');

        $splitOmset = $this->splitOmset($rangeStart, $rangeEnd, $startDateString, $endDateString);

        $drawerByDate = $drawer->get()->keyBy('date');
        $dailyRows = collect();
        for ($date = $startOfPeriod->copy()->startOfDay(); $date->lte($endDate); $date->addDay()) {
            $key = $date->format('Y-m-d');
            $o = $omsetByDate->get($key);
            $d = $drawerByDate->get($key);
            $dailyRows->push((object) [
                'date' => $key,
                'omset' => (float) ($o->omset ?? 0),
                'qris' => (float) ($o->qris ?? 0),
                'transfer' => (float) ($o->transfer ?? 0),
                'cash' => (float) ($o->cash ?? 0),
                'return_amount' => (float) ($returnByDate->get($key) ?? 0),
                'opening_balance' => $d->opening_balance ?? 0,
                'closing_balance' => $d->closing_balance ?? null,
                'expected_balance' => $d->expected_balance ?? null,
                'difference' => $d->difference ?? null,
            ]);
        }

        $dataOmsetDaily = $dailyRows
            ->map(function ($r) use ($splitOmset, $monthlyOperational, $data_karyawan, $costByDate, $costBarByDate, $costKitchenByDate, $costUnknownByDate, $wasteByDate, $feeByDate) {
                $split = $splitOmset->get($r->date); // ini array atau null
                $totalGaji = 0;
                foreach ($data_karyawan as $karyawan) {
                    $hadir = $karyawan['data_absensi']->first(function ($absensi) use ($r) {
                        return Carbon::parse($absensi->tanggal)->toDateString() === $r->date;
                    });

                    if (!$hadir) {
                        continue;
                    }

                    $baseGajiHarian = (float) $karyawan['base_gaji'] / 26;
                    $totalGaji += $baseGajiHarian;

                    if (($hadir->shift ?? null) === 'Full Time') {
                        $totalGaji += $baseGajiHarian;
                    }
                }

                return [
                    'date'             => $r->date,
                    'omset'            => (float) $r->omset,
                    'qris'             => (float) $r->qris,
                    'transfer'         => (float) ($r->transfer ?? 0),
                    'return_amount'    => (float) ($r->return_amount ?? 0),
                    'opening_balance'  => (float) ($r->opening_balance ?? 0),
                    'closing_balance'  => $r->closing_balance !== null ? (float) $r->closing_balance : null,
                    'expected_balance' => $r->expected_balance !== null ? (float) $r->expected_balance : null,
                    'difference'       => $r->difference !== null ? (float) $r->difference : null,
                    'cash'             => (float) $r->cash,
                    'total_cash'       => (float) $r->cash + (float) ($r->opening_balance ?? 0),
                    'bar'              => (float) ($split['bar'] ?? 0),
                    'kitchen'          => (float) ($split['kitchen'] ?? 0),
                    'unknown'          => (float) ($split['unknown'] ?? 0),
                    'cost_operational' => $monthlyOperational / Carbon::parse($r->date)->daysInMonth,
                    'cost_gaji'        => (float) $totalGaji,
                    'cost_bahan'       => (float) ($costByDate->get($r->date) ?? 0),
                    'cost_bahan_bar'   => (float) ($costBarByDate->get($r->date) ?? 0),
                    'cost_bahan_kitchen' => (float) ($costKitchenByDate->get($r->date) ?? 0),
                    'cost_bahan_unknown' => (float) ($costUnknownByDate->get($r->date) ?? 0),
                    'cost_waste'       => (float) ($wasteByDate->get($r->date) ?? 0),
                    'cost_fee'         => (float) ($feeByDate->get($r->date) ?? 0),
                ];
            });

        // BEP: biaya tetap bulanan / rasio kontribusi (1 - HPP - fee MDR - waste).
        $totalPeriodOmset = (float) $dataOmsetDaily->sum('omset');
        $totalPeriodHpp = (float) $dataOmsetDaily->sum('cost_bahan');
        $hppRate = $totalPeriodOmset > 0
            ? max(0.0, min(0.95, $totalPeriodHpp / $totalPeriodOmset))
            : self::FALLBACK_HPP_RATE;
        $feeRate = $totalPeriodOmset > 0 ? max(0.0, (float) $totalFees / $totalPeriodOmset) : 0.0;
        $wasteRate = $totalPeriodOmset > 0 ? max(0.0, (float) $totalWaste / $totalPeriodOmset) : 0.0;
        $contributionRate = 1.0 - $hppRate - $feeRate - $wasteRate;
        $monthlyPayroll = (float) collect($data_karyawan)->sum('base_gaji');
        $fixedMonthly = $monthlyOperational + $monthlyPayroll;
        $bepMonthly = $contributionRate > 0.01 ? $fixedMonthly / $contributionRate : null;
        $daysInMonth = max(1, $endDate->daysInMonth);
        $reportDays = max(1, $startDate->diffInDays($endDate) + 1);
        $averageDailyOmset = $totalPeriodOmset / $reportDays;
        $bepDaily = $bepMonthly !== null ? $bepMonthly / $daysInMonth : null;
        $bep = [
            'operational_monthly' => (float) $monthlyOperational,
            'payroll_monthly' => $monthlyPayroll,
            'fixed_cost_monthly' => $fixedMonthly,
            'hpp_rate' => $hppRate,
            'fee_rate' => $feeRate,
            'waste_rate' => $wasteRate,
            'contribution_rate' => $contributionRate,
            'bep_monthly' => $bepMonthly,
            'bep_daily' => $bepDaily,
            'days_in_month' => $daysInMonth,
            'report_days' => $reportDays,
            'period_omset' => $totalPeriodOmset,
            'average_daily_omset' => $averageDailyOmset,
            'daily_gap' => $bepDaily !== null ? $averageDailyOmset - $bepDaily : null,
        ];

        $result = [
            'bep'               => $bep,
            'operational'       => $operational,
            'sum_operational'   => $sumOperational,
            'cash_out'          => $cashOut,
            'voids'             => $voidRows,
            'returns'           => $returnList,
            'total_returns'     => $totalReturns,
            'total_return_hpp'  => $totalReturnHpp,
            'total_cashbon'     => $totalCashbon,
            'total_cash_out_cash' => $totalCashOutCash,
            'total_cash_out_debit' => $totalCashOutDebit,
            'total_cash_out_bar' => $totalCashOutBar,
            'total_cash_out_kitchen' => $totalCashOutKitchen,
            'total_cash_out_operational' => $totalCashOutOperational,
            'total_cash_out_rnd' => $totalCashOutRnd,
            'total_subtotal'    => (float) ($transactionSummary->total_subtotal ?? 0),
            'total_discount'    => (float) ($transactionSummary->total_discount ?? 0),
            'total_redeem_count' => (int) ($transactionSummary->total_redeem_count ?? 0),
            'total_redeem_value' => (float) ($transactionSummary->total_redeem_value ?? 0),
            'total_waste'       => $totalWaste,
            'total_fees'        => $totalFees,
            'data_karyawan'     => $data_karyawan,
            'sum_ingredients'  => $usedIngredients['sum_ingredients'],
            'transactions_food' => $usedIngredients['transactions_food'],
            'transactions_drink' => $usedIngredients['transactions_drink'],
            'transactions_unknown' => $usedIngredients['transactions_unknown'],
            'period' => $startOfPeriod->format('Y-m'),
            'data_omset_daily'  => $dataOmsetDaily,
            'redem_ingredients' => $redemIngredients['sum_ingredients'],
            'startDate' => $startDateString,
            'endDate' => $endDateString,
            'business_day_cutoff' => BusinessDay::cutoff(),
        ];

        return $this->attachPayrollPayments($result, $this->payrollPeriodFor($startDateString, $endDateString));
    }

    private function payrollPeriodFor(string $startDate, string $endDate): ?string
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        return $start->format('Y-m') === $end->format('Y-m') ? $start->format('Y-m') : null;
    }

    private function attachPayrollPayments(array $data, ?string $period): array
    {
        $payments = $period
            ? PayrollPayment::where('period', $period)->get()->keyBy('user_id')
            : collect();
        $paidByNames = User::whereIn('id', $payments->pluck('paid_by')->filter()->unique())
            ->pluck('name', 'id');

        $dataKaryawan = $data['data_karyawan'] ?? [];
        foreach ($dataKaryawan as &$recap) {
            $payment = $payments->get($recap['id'] ?? null);
            $recap['payroll_payment'] = $payment ? [
                'id' => $payment->id,
                'period' => $payment->period,
                'total_gaji' => (float) $payment->total_gaji,
                'total_cashbon' => (float) $payment->total_cashbon,
                'take_home' => (float) $payment->take_home,
                'paid_at' => $payment->paid_at?->format('Y-m-d H:i'),
                'paid_by' => $payment->paid_by ? ($paidByNames[$payment->paid_by] ?? 'User #' . $payment->paid_by) : null,
                'note' => $payment->note,
            ] : null;
        }
        unset($recap);

        $data['data_karyawan'] = $dataKaryawan;
        $data['payrollPeriod'] = $period;

        return $data;
    }

    private function proratedOperationalCost(Carbon $start, Carbon $end, float $monthlyTotal): float
    {
        $periodStart = $start->copy()->startOfDay();
        $periodEnd = $end->copy()->endOfDay();
        $total = 0.0;
        $cursor = $periodStart->copy()->startOfMonth();

        while ($cursor->lte($periodEnd)) {
            $monthStart = $cursor->copy()->startOfMonth();
            $monthEnd = $cursor->copy()->endOfMonth();
            $overlapStart = $periodStart->gt($monthStart) ? $periodStart : $monthStart;
            $overlapEnd = $periodEnd->lt($monthEnd) ? $periodEnd : $monthEnd;

            if ($overlapStart->lte($overlapEnd)) {
                $days = (int) $overlapStart->copy()->startOfDay()->diffInDays($overlapEnd->copy()->startOfDay()) + 1;
                $total += $monthlyTotal * ($days / $monthStart->daysInMonth);
            }

            $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $total;
    }

    private function splitOmset($startOfPeriod, $endOfPeriod, ?string $returnStartDate = null, ?string $returnEndDate = null)
    {
        $splitOmset = []; // ['2025-12-01' => ['bar'=>..., 'kitchen'=>..., 'unknown'=>... ]]

        Transaction::query()
            ->excludeCanceled()
            ->with([
                'details.menu.category',
                'details.variants.variantOption', // buat ambil price varian
            ])
            ->paidBetween($startOfPeriod, $endOfPeriod)
            ->where('total_price', '!=', 0)
            ->orderBy('id')
            ->chunkById(300, function ($transactions) use (&$splitOmset) {
                foreach ($transactions as $trx) {
                    $date = BusinessDay::dateFor($trx->paidDate());

                    if (!isset($splitOmset[$date])) {
                        $splitOmset[$date] = ['bar' => 0.0, 'kitchen' => 0.0, 'unknown' => 0.0];
                    }

                    $subTotal = (float) ($trx->sub_total ?? 0);
                    $netTotal = (float) ($trx->total_price ?? 0);
                    $ratio = $subTotal > 0 ? max(0, $netTotal) / $subTotal : 0.0;

                    foreach ($trx->details as $detail) {
                        $menu = $detail->menu;
                        if (!$menu) continue;

                        $categoryType = $menu->category->type ?? null;
                        $qty = (int) ($detail->quantity ?? 0);
                        if ($qty <= 0) continue;

                        $base = (float) ($detail->price ?? $menu->price ?? 0);

                        // variant price per item (snapshot transaksi, fallback harga master)
                        $variantPerItem = (float) $detail->variants->sum(function ($v) {
                            return (float) ($v->price ?? $v->variantOption?->price ?? 0);
                        });

                        // Alokasikan diskon transaksi proporsional ke detail (net setelah diskon).
                        $detailTotal = ($base + $variantPerItem) * $qty * $ratio;

                        if ($categoryType === 'bar') {
                            $splitOmset[$date]['bar'] += $detailTotal;
                        } elseif ($categoryType === 'kitchen') {
                            $splitOmset[$date]['kitchen'] += $detailTotal;
                        } else {
                            $splitOmset[$date]['unknown'] += $detailTotal;
                        }
                    }
                }
            });

        // Retur sebagian mengurangi omset kategori pada tanggal retur.
        $returnFrom = $returnStartDate ?? Carbon::parse($startOfPeriod)->toDateString();
        $returnTo = $returnEndDate ?? Carbon::parse($endOfPeriod)->toDateString();
        TransactionReturnItem::query()
            ->whereHas('transactionReturn', fn ($q) => $q->whereBetween('tanggal', [$returnFrom, $returnTo]))
            ->with(['transactionReturn:id,tanggal', 'detail.menu.category'])
            ->get()
            ->each(function (TransactionReturnItem $item) use (&$splitOmset) {
                $returnDate = $item->transactionReturn?->tanggal;
                $type = $item->detail?->menu?->category?->type;
                if (!$returnDate) {
                    return;
                }
                if (!isset($splitOmset[$returnDate])) {
                    $splitOmset[$returnDate] = ['bar' => 0.0, 'kitchen' => 0.0, 'unknown' => 0.0];
                }
                $bucket = in_array($type, ['bar', 'kitchen'], true) ? $type : 'unknown';
                $splitOmset[$returnDate][$bucket] -= (float) $item->amount;
            });

        // kalau mau format seperti map sebelumnya:
        $splitOmset = collect($splitOmset)->map(function ($v) {
            return [
                'bar' => (float) $v['bar'],
                'kitchen' => (float) $v['kitchen'],
                'unknown' => (float) $v['unknown'],
            ];
        });
        return $splitOmset;
    }



    private function generateReport($startOfPeriod, $endOfPeriod, $isRedem = false): array
    {
        $transFood      = [];
        $transDrink     = [];
        $transUnknown   = [];
        $sumIngredients = [];
        $costByDate     = [];
        $costBarByDate = [];
        $costKitchenByDate = [];
        $costUnknownByDate = [];

        Transaction::query()
            ->excludeCanceled()
            ->with([
                'details.menu.category',
                'details.ingredients',
                'details.menu.recipes.bahanBakus.bahanBaku',
                'details.variants.variantOption.variant',
            ])
            ->paidBetween($startOfPeriod, $endOfPeriod)
            ->where('is_redeem', $isRedem)
            ->orderBy('id')
            ->chunkById(300, function ($transactions) use (
                &$transFood,
                &$transDrink,
                &$transUnknown,
                &$costByDate,
                &$costBarByDate,
                &$costKitchenByDate,
                &$costUnknownByDate
            ) {
                foreach ($transactions as $transaction) {
                    $date = BusinessDay::dateFor($transaction->paidDate());
                    $grossSubtotal = (float) ($transaction->sub_total ?? 0);
                    $netTotal = (float) ($transaction->total_price ?? 0);
                    $discountRatio = $grossSubtotal > 0 ? max(0, $netTotal) / $grossSubtotal : 0.0;
                    if (!isset($costByDate[$date])) {
                        $costByDate[$date] = 0.0;
                        $costBarByDate[$date] = 0.0;
                        $costKitchenByDate[$date] = 0.0;
                        $costUnknownByDate[$date] = 0.0;
                    }

                    foreach ($transaction->details as $detail) {
                        $menu = $detail->menu;
                        if (!$menu) continue;

                        $categoryId = $menu->category->id ?? null;
                        $categoryType = $menu->category->type ?? null;

                        $quantity  = (int) $detail->quantity;
                        if ($quantity <= 0) continue;

                        $basePrice = (float) ($detail->price ?? $menu->price ?? 0);

                        $variantPricePerItem = (float) $detail->variants->sum(function ($variant) {
                            return (float) ($variant->price ?? $variant->variantOption?->price ?? 0);
                        });

                        $variantItems = $detail->variants->map(function ($variant) {
                            return [
                                'variant_name' => $variant->variantOption->variant->name ?? null,
                                'name'         => $variant->variantOption->name ?? null,
                                'price'        => (float) ($variant->price ?? $variant->variantOption?->price ?? 0),
                            ];
                        });

                        $variantNames = $detail->variants
                            ->pluck('variantOption.name')
                            ->filter()
                            ->sort()
                            ->values()
                            ->all();

                        $baseKey  = $menu->name ?? 'Unknown';
                        $drinkKey = $variantNames
                            ? $baseKey . ' - ' . implode(', ', $variantNames)
                            : $baseKey;

                        $lowerDrinkKey = strtolower($drinkKey);

                        if (str_contains($lowerDrinkKey, 'large')) {
                            $drinkKey = $baseKey . ' - L';
                        } elseif (str_contains($lowerDrinkKey, 'reguler') || str_contains($lowerDrinkKey, 'regular')) {
                            $drinkKey = $baseKey . ' - R';
                        }

                        // ==========================
                        // HITUNG PEMAKAIAN BAHAN + COST
                        // Snapshot transaksi dipakai dulu; transaksi lama fallback resep master.
                        // ==========================
                        $usedIngredients = [];
                        $hasRecipe = false;

                        if ($detail->ingredients->isNotEmpty()) {
                            $hasRecipe = true;
                            foreach ($detail->ingredients as $ing) {
                                if ((float) $ing->quantity <= 0) continue;

                                $usedIngredients[] = [
                                    'bahan_baku_id' => $ing->bahan_baku_id,
                                    'name'          => $ing->name,
                                    'unit'          => $ing->unit,
                                    'quantity'      => (float) $ing->quantity,
                                    'cost'          => (float) $ing->total_cost,
                                ];
                            }
                        } else {
                            $recipe = $this->recipes->resolve(
                                $menu,
                                $detail->variants->pluck('variant_options_id')->all()
                            );

                            if ($recipe && $recipe->bahanBakus->count() > 0) {
                                $hasRecipe = true;
                                foreach ($recipe->bahanBakus as $bahanResep) {
                                    $bb = $bahanResep->bahanBaku;

                                    $bahanId = (int) ($bahanResep->bahan_baku_id ?? 0);
                                    if ($bahanId <= 0 || !$bb) continue;
                                    if ($isRedem && $bb->is_redeem_excluded) continue;

                                    $qtyUsed = (float) $bahanResep->jumlah * $quantity;

                                    $harga   = (float) ($bb->harga ?? 0);
                                    $perUnit = (float) ($bb->per_unit ?? 0);
                                    if ($perUnit <= 0) $perUnit = 1; // anti div 0

                                    $cost = ($harga / $perUnit) * $qtyUsed;

                                    $usedIngredients[] = [
                                        'bahan_baku_id' => $bahanId,
                                        'name'          => $bb->name ?? null,
                                        'unit'          => $bahanResep->satuan,
                                        'quantity'      => $qtyUsed,
                                        'cost'          => (float) $cost,
                                    ];
                                }
                            }
                        }

                        if (!$hasRecipe) {
                            $itemRevenue = ($basePrice + $variantPricePerItem) * $quantity;
                            if ($itemRevenue > 0) {
                                $usedIngredients[] = [
                                    'bahan_baku_id' => 0,
                                    'name'          => 'Estimasi HPP 35% (resep belum ada)',
                                    'unit'          => 'Porsi',
                                    'quantity'      => $quantity,
                                    'cost'          => round($itemRevenue * self::FALLBACK_HPP_RATE, 2),
                                ];
                            }
                        }

                        // Akumulasi cost harian (total + per kelompok laporan)
                        foreach ($usedIngredients as $ing) {
                            $cost = (float) $ing['cost'];
                            $costByDate[$date] += $cost;
                            if ($categoryType === 'kitchen') {
                                $costKitchenByDate[$date] += $cost;
                            } elseif ($categoryType === 'bar') {
                                $costBarByDate[$date] += $cost;
                            } else {
                                $costUnknownByDate[$date] += $cost;
                            }
                        }

                        // ==========================
                        // NORMALIZED ROW
                        // ==========================
                        $row = [
                            'name'          => $baseKey,
                            'category'      => $categoryId,
                            'quantity'      => $quantity,
                            'base_price'    => $basePrice,
                            'variant_price' => $variantPricePerItem,
                            'total_price'   => ($basePrice + $variantPricePerItem) * $quantity * $discountRatio,
                            'variants'      => $variantItems,
                            'used_ingredients' => $usedIngredients,
                        ];

                        // ==========================
                        // BUCKET + MERGE CEPAT (tanpa merge/groupBy collection berulang)
                        // ==========================
                        if ($categoryType === 'kitchen') {
                            $key = $baseKey;

                            if (!isset($transFood[$key])) {
                                $transFood[$key] = $row;
                                $transFood[$key]['_ing_map'] = []; // internal map
                            } else {
                                $transFood[$key]['quantity'] += $quantity;
                                $transFood[$key]['total_price'] += $row['total_price'];
                            }

                            // accumulate ingredients
                            foreach ($usedIngredients as $ing) {
                                $id = $ing['bahan_baku_id'];
                                if (!isset($transFood[$key]['_ing_map'][$id])) {
                                    $transFood[$key]['_ing_map'][$id] = $ing;
                                } else {
                                    $transFood[$key]['_ing_map'][$id]['quantity'] += $ing['quantity'];
                                    $transFood[$key]['_ing_map'][$id]['cost'] += $ing['cost'];
                                }
                            }
                        } elseif ($categoryType === 'bar') {
                            $key = $drinkKey;
                            $row['menu'] = $key;

                            if (!isset($transDrink[$key])) {
                                $transDrink[$key] = $row;
                                $transDrink[$key]['_ing_map'] = [];
                            } else {
                                $transDrink[$key]['quantity'] += $quantity;
                                $transDrink[$key]['total_price'] += $row['total_price'];
                            }

                            foreach ($usedIngredients as $ing) {
                                $id = $ing['bahan_baku_id'];
                                if (!isset($transDrink[$key]['_ing_map'][$id])) {
                                    $transDrink[$key]['_ing_map'][$id] = $ing;
                                } else {
                                    $transDrink[$key]['_ing_map'][$id]['quantity'] += $ing['quantity'];
                                    $transDrink[$key]['_ing_map'][$id]['cost'] += $ing['cost'];
                                }
                            }
                        } else {
                            $transUnknown[] = $row;
                        }
                    }
                }
            });

        // ==========================
        // FINALIZE: convert _ing_map -> used_ingredients
        // ==========================
        foreach ($transFood as $k => $row) {
            $transFood[$k]['used_ingredients'] = array_values($row['_ing_map'] ?? []);
            unset($transFood[$k]['_ing_map']);
        }
        foreach ($transDrink as $k => $row) {
            $transDrink[$k]['used_ingredients'] = array_values($row['_ing_map'] ?? []);
            unset($transDrink[$k]['_ing_map']);
        }

        // ==========================
        // SUM BAHAN BAKU KESELURUHAN
        // ==========================
        $allItems = array_merge(array_values($transFood), array_values($transDrink), array_values($transUnknown));

        foreach ($allItems as $item) {
            foreach ($item['used_ingredients'] as $ingredient) {
                $id = $ingredient['bahan_baku_id'];

                if (!isset($sumIngredients[$id])) {
                    $sumIngredients[$id] = [
                        'bahan_baku_id' => $id,
                        'name'          => $ingredient['name'],
                        'unit'          => $ingredient['unit'],
                        'quantity'      => 0,
                        'cost'          => 0,
                    ];
                }

                $sumIngredients[$id]['quantity'] += (float) $ingredient['quantity'];
                $sumIngredients[$id]['cost'] += (float) $ingredient['cost'];
            }
        }

        return [
            'transactions_food'    => array_values($transFood),
            'transactions_drink'   => array_values($transDrink),
            'transactions_unknown' => array_values($transUnknown),
            'sum_ingredients'      => array_values($sumIngredients),
            'cost_by_date'         => collect($costByDate),
            'cost_by_date_bar'     => collect($costBarByDate),
            'cost_by_date_kitchen' => collect($costKitchenByDate),
            'cost_by_date_unknown' => collect($costUnknownByDate),
        ];
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
