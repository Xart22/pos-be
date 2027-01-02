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

    public function index()
    {
        $this->ensureAdmin();

        $accounts = BankAccount::orderBy('name')->get();
        $startDates = $accounts->whereNotNull('balance_start_date')
            ->mapWithKeys(fn (BankAccount $account) => [$account->id => $account->balance_start_date->toDateString()]);
        $mutations = BankMutation::with('bankAccount:id,name')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get()
            ->filter(function (BankMutation $mutation) use ($startDates) {
                $startDate = $startDates->get($mutation->bank_account_id);
                return !$startDate || $mutation->tanggal >= $startDate;
            })
            ->take(300)
            ->values()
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

    public function resetBalance(Request $request, BankAccount $bankAccount)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'start_date' => 'nullable|date',
        ]);
        $periodStart = Carbon::parse($validated['start_date'] ?? now()->startOfMonth())->startOfMonth();
        $startDate = $periodStart->toDateString();
        $periodEnd = $periodStart->copy()->endOfMonth()->toDateString();
        [$rangeStart, $rangeEnd] = BusinessDay::rangeFor($startDate, $periodEnd);

        // Penjualan non-tunai bulan ini (cash tidak masuk rekening).
        $nonCashSales = (float) Transaction::excludeCanceled()
            ->paidBetween($rangeStart, $rangeEnd)
            ->whereIn('payment_method', ['QRIS', 'TRANSFER'])
            ->sum('total_price');
        $fees = (float) PaymentSettlement::whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $periodEnd)
            ->sum('fee_amount');

        // Mutasi credit non-settlement (mis. bunga/koreksi manual) tetap dihitung.
        $otherCredits = (int) BankMutation::where('bank_account_id', $bankAccount->id)
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $periodEnd)
            ->where('type', 'credit')
            ->where(function ($query) {
                $query->whereNull('reference_type')
                    ->orWhere('reference_type', '!=', PaymentSettlement::class);
            })
            ->sum('amount');
        $debit = (int) BankMutation::where('bank_account_id', $bankAccount->id)
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $periodEnd)
            ->where('type', 'debit')
            ->sum('amount');

        $net = (int) round($nonCashSales - $fees + $otherCredits - $debit);

        DB::transaction(function () use ($bankAccount, $startDate, $net) {
            $bankAccount->update([
                'opening_balance' => 0,
                'current_balance' => $net,
                'balance_start_date' => $startDate,
            ]);
        });

        return back()->with(
            'success',
            "Saldo {$bankAccount->name} direset mulai {$startDate}: Rp " . number_format($net, 0, ',', '.')
        );
    }

    private function ensureAdmin(): void
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');
    }
}
