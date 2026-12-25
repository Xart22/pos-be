<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\BankMutation;
use App\Services\BankService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class BankAccountController extends Controller
{
    public function __construct(private BankService $banks) {}

    public function index()
    {
        $this->ensureAdmin();

        $accounts = BankAccount::orderBy('name')->get();
        $mutations = BankMutation::with('bankAccount:id,name')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(300)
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
