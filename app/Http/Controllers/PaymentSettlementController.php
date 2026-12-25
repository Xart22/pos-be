<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\PaymentSettlement;
use App\Models\PaymentSettlementItem;
use App\Models\Transaction;
use App\Services\BankService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PaymentSettlementController extends Controller
{
    public function __construct(private BankService $banks) {}

    public function index()
    {
        $this->ensureAdmin();

        $settledIds = PaymentSettlementItem::pluck('transaction_id');
        $unsettled = Transaction::excludeCanceled()
            ->whereIn('payment_method', ['QRIS', 'TRANSFER'])
            ->whereNotNull('paid_at')
            ->whereNotIn('id', $settledIds)
            ->orderBy('paid_at')
            ->get(['id', 'order_id', 'paid_at', 'payment_method', 'total_price', 'customer_name'])
            ->map(fn (Transaction $trx) => [
                'id' => $trx->id,
                'order_id' => $trx->order_id,
                'paid_at' => $trx->paid_at?->format('Y-m-d H:i'),
                'payment_method' => $trx->payment_method,
                'total_price' => (float) $trx->total_price,
                'customer_name' => $trx->customer_name,
            ]);

        $settlements = PaymentSettlement::with('bankAccount:id,name')
            ->withCount('items')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (PaymentSettlement $s) => [
                'id' => $s->id,
                'tanggal' => $s->tanggal,
                'bank_account' => $s->bankAccount?->name ?? '-',
                'gross_amount' => (float) $s->gross_amount,
                'fee_amount' => (float) $s->fee_amount,
                'net_amount' => (float) $s->net_amount,
                'note' => $s->note,
                'items_count' => $s->items_count,
                'created_at' => $s->created_at?->format('Y-m-d H:i'),
            ]);

        return Inertia::render('cash-flow/settlements/page', [
            'unsettled' => $unsettled,
            'settlements' => $settlements,
            'accounts' => BankAccount::where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']),
            'today' => BusinessDay::dateFor(now()),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'transaction_ids' => 'required|array|min:1',
            'transaction_ids.*' => 'required|integer|exists:transactions,id',
            'bank_account_id' => 'required|integer|exists:bank_accounts,id',
            'tanggal' => 'required|date',
            'fee_amount' => 'nullable|numeric|min:0',
            'note' => 'nullable|string|max:500',
        ]);

        try {
            $this->banks->settle(
                $validated['transaction_ids'],
                (int) $validated['bank_account_id'],
                $validated['tanggal'],
                (int) round((float) ($validated['fee_amount'] ?? 0)),
                $validated['note'] ?? null,
                Auth::id()
            );

            return back()->with('success', 'Settlement berhasil disimpan dan saldo rekening bertambah.');
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            return back()->with('error', 'Gagal settlement: ' . $th->getMessage());
        }
    }

    private function ensureAdmin(): void
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');
    }
}
