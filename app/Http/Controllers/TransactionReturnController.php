<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\TransactionReturnItem;
use App\Services\TransactionReturnService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class TransactionReturnController extends Controller
{
    public function __construct(private TransactionReturnService $returns) {}

    public function create(Transaction $transaction)
    {
        $this->ensureAdmin();

        $transaction->load(['details.menu', 'details.variants.variantOption.variant']);
        $returnedByDetail = TransactionReturnItem::query()
            ->whereIn('transaction_detail_id', $transaction->details->pluck('id'))
            ->selectRaw('transaction_detail_id, SUM(quantity) as total')
            ->groupBy('transaction_detail_id')
            ->pluck('total', 'transaction_detail_id');

        $ratio = (float) $transaction->sub_total > 0
            ? ((float) $transaction->total_price / (float) $transaction->sub_total)
            : 0.0;

        $details = $transaction->details->map(function ($detail) use ($returnedByDetail, $ratio) {
            $variantText = $detail->variants
                ->map(fn ($v) => trim(($v->variantOption?->variant?->name ?? '') . ' ' . ($v->variantOption?->name ?? '')))
                ->filter()
                ->implode(', ');
            $unitGross = (float) ($detail->price ?? $detail->menu?->price ?? 0)
                + (float) $detail->variants->sum(fn ($v) => (float) ($v->price ?? $v->variantOption?->price ?? 0));
            $returned = (int) ($returnedByDetail[$detail->id] ?? 0);

            return [
                'id' => $detail->id,
                'menu' => $detail->menu?->name ?? '-',
                'variant' => $variantText,
                'quantity' => (int) $detail->quantity,
                'returned_qty' => $returned,
                'remaining_qty' => max(0, (int) $detail->quantity - $returned),
                'unit_price' => $unitGross,
                'net_unit_price' => (int) round($unitGross * $ratio),
            ];
        })->values();

        $history = TransactionReturn::with(['user:id,name', 'bankAccount:id,name', 'items'])
            ->where('transaction_id', $transaction->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (TransactionReturn $ret) => [
                'id' => $ret->id,
                'tanggal' => $ret->tanggal,
                'refund_method' => $ret->refund_method,
                'bank_account' => $ret->bankAccount?->name,
                'total_refund' => (float) $ret->total_refund,
                'hpp_reversed' => (float) $ret->hpp_reversed,
                'reason' => $ret->reason,
                'user' => $ret->user?->name ?? '-',
                'items' => $ret->items->map(fn ($item) => [
                    'detail_id' => $item->transaction_detail_id,
                    'quantity' => $item->quantity,
                    'amount' => (float) $item->amount,
                    'restock' => (bool) $item->restock,
                ])->values(),
            ]);

        return Inertia::render('transactions/return/page', [
            'transaction' => [
                'id' => $transaction->id,
                'order_id' => $transaction->order_id,
                'payment_method' => $transaction->payment_method,
                'sub_total' => (float) $transaction->sub_total,
                'discount' => (float) $transaction->discount,
                'total_price' => (float) $transaction->total_price,
                'paid_at' => ($transaction->paid_at ?? $transaction->created_at)?->format('Y-m-d H:i'),
                'is_redeem' => (bool) $transaction->is_redeem,
                'status' => $transaction->status,
            ],
            'details' => $details,
            'history' => $history,
            'bankAccounts' => BankAccount::where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']),
        ]);
    }

    public function store(Request $request, Transaction $transaction)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'refund_method' => 'required|in:Cash,Transfer',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'reason' => 'required|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.transaction_detail_id' => 'required|integer|exists:transaction_details,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.restock' => 'nullable|boolean',
        ]);

        if ($validated['refund_method'] === 'Transfer' && empty($validated['bank_account_id'])) {
            return back()->withErrors(['bank_account_id' => 'Pilih rekening bank untuk refund Transfer.']);
        }

        $this->returns->create($transaction, $validated, Auth::id());

        return redirect()
            ->route('transactions.return.create', $transaction->id)
            ->with('success', 'Retur sebagian berhasil disimpan dan refund dicatat.');
    }

    private function ensureAdmin(): void
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');
    }
}
