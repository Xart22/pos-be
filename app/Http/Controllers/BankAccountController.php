<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\BankMutation;
use App\Models\PaymentSettlement;
use App\Models\Transaction;
use App\Services\BankService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class BankAccountController extends Controller
{
    public function __construct(private BankService $banks) {}

    public function index(Request $request)
    {
        $this->ensureAdmin();

        $monthDate = now()->startOfMonth();
        if ($request->filled('month')) {
            try {
                $monthDate = Carbon::createFromFormat('!Y-m', (string) $request->query('month'))->startOfMonth();
            } catch (\Throwable) {
                $monthDate = now()->startOfMonth();
            }
        }
        $month = $monthDate->format('Y-m');
        $startOfMonth = $monthDate->toDateString();
        $endOfMonth = $monthDate->copy()->endOfMonth()->toDateString();
        [$rangeStart, $rangeEnd] = BusinessDay::rangeFor($startOfMonth, $endOfMonth);

        $accounts = BankAccount::orderBy('name')->get();
        $allMutations = BankMutation::orderBy('tanggal')->orderBy('id')->get();

        $accountSummaries = $accounts->map(function (BankAccount $account) use ($allMutations, $startOfMonth, $endOfMonth) {
            $accountMutations = $allMutations->where('bank_account_id', $account->id);
            $before = $accountMutations->filter(fn (BankMutation $m) => $m->tanggal < $startOfMonth);
            $inMonth = $accountMutations->filter(fn (BankMutation $m) => $m->tanggal >= $startOfMonth && $m->tanggal <= $endOfMonth);

            $opening = (int) $account->opening_balance
                + (int) $before->where('type', 'credit')->sum('amount')
                - (int) $before->where('type', 'debit')->sum('amount');
            $credit = (int) $inMonth->where('type', 'credit')->sum('amount');
            $debit = (int) $inMonth->where('type', 'debit')->sum('amount');

            return [
                'id' => $account->id,
                'name' => $account->name,
                'opening_balance' => $opening,
                'credit' => $credit,
                'debit' => $debit,
                'ending_balance' => $opening + $credit - $debit,
                'current_balance' => (int) $account->current_balance,
            ];
        })->values();

        $totals = [
            'opening_balance' => (int) $accountSummaries->sum('opening_balance'),
            'credit' => (int) $accountSummaries->sum('credit'),
            'debit' => (int) $accountSummaries->sum('debit'),
            'ending_balance' => (int) $accountSummaries->sum('ending_balance'),
        ];

        $nonCashSales = (int) round((float) Transaction::excludeCanceled()
            ->paidBetween($rangeStart, $rangeEnd)
            ->whereIn('payment_method', ['QRIS', 'TRANSFER'])
            ->sum('total_price'));

        $accountNames = $accounts->pluck('name', 'id');
        $rangeStartCarbon = Carbon::parse($rangeStart);
        $rangeEndCarbon = Carbon::parse($rangeEnd);
        $settlements = PaymentSettlement::whereDate('tanggal', '>=', $startOfMonth)
            ->whereDate('tanggal', '<=', $endOfMonth)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get()
            ->map(function (PaymentSettlement $settlement) use ($rangeStartCarbon, $rangeEndCarbon, $accountNames) {
                $items = DB::table('payment_settlement_items as psi')
                    ->join('transactions as t', 't.id', '=', 'psi.transaction_id')
                    ->where('psi.payment_settlement_id', $settlement->id)
                    ->select('psi.amount', 't.paid_at', 't.created_at')
                    ->get();

                $previous = 0;
                $current = 0;
                $other = 0;
                foreach ($items as $item) {
                    $paid = Carbon::parse($item->paid_at ?? $item->created_at);
                    if ($paid->lt($rangeStartCarbon)) {
                        $previous += (int) $item->amount;
                    } elseif ($paid->lte($rangeEndCarbon)) {
                        $current += (int) $item->amount;
                    } else {
                        $other += (int) $item->amount;
                    }
                }

                return [
                    'id' => $settlement->id,
                    'tanggal' => $settlement->tanggal,
                    'bank_account' => $accountNames[$settlement->bank_account_id] ?? '-',
                    'gross_amount' => (float) $settlement->gross_amount,
                    'fee_amount' => (float) $settlement->fee_amount,
                    'net_amount' => (float) $settlement->net_amount,
                    'previous_sales_amount' => $previous,
                    'current_sales_amount' => $current,
                    'other_amount' => $other,
                ];
            })
            ->values();

        $mutations = BankMutation::with('bankAccount:id,name')
            ->whereDate('tanggal', '>=', $startOfMonth)
            ->whereDate('tanggal', '<=', $endOfMonth)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get()
            ->map(fn (BankMutation $mutation) => [
                'id' => $mutation->id,
                'tanggal' => $mutation->tanggal,
                'bank_account' => $mutation->bankAccount?->name ?? '-',
                'type' => $mutation->type,
                'amount' => (float) $mutation->amount,
                'description' => $mutation->description,
                'reference' => $mutation->reference_type
                    ? class_basename($mutation->reference_type) . ' #' . $mutation->reference_id
                    : '-',
            ]);

        return Inertia::render('cash-flow/bank-accounts/page', [
            'accounts' => $accounts,
            'mutations' => $mutations,
            'month' => $month,
            'cashflow' => [
                'accounts' => $accountSummaries,
                'totals' => $totals,
                'non_cash_sales' => $nonCashSales,
                'settlements' => $settlements,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:bank,qris,ewallet',
            'account_number' => 'nullable|string|max:100',
            'opening_balance' => 'required|numeric|min:0',
        ]);

        $this->banks->createAccount($validated);

        return back()->with('success', 'Rekening berhasil ditambahkan.');
    }

    public function storeMutation(Request $request, BankAccount $bankAccount)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'tanggal' => 'required|date',
            'type' => 'required|in:credit,debit',
            'amount' => 'required|numeric|gt:0',
            'description' => 'required|string|max:500',
        ]);

        $this->banks->recordMutation(
            $bankAccount,
            $validated['type'],
            (int) round((float) $validated['amount']),
            $validated['tanggal'],
            $validated['description'],
            null,
            Auth::id()
        );

        return back()->with('success', 'Mutasi rekening berhasil disimpan.');
    }

    private function ensureAdmin(): void
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');
    }
}
