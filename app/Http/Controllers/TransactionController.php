<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Models\CashDrawer;
use App\Services\VoidTransactionService;
use App\Support\BusinessDay;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TransactionController extends Controller
{
    public function getTransactions($date = null)
    {
        $date = $date ?? BusinessDay::dateFor(now());

        [$startAt, $endAt] = BusinessDay::windowFor($date);
        $transactions = Transaction::paidBetween($startAt, $endAt)
            ->with(['user', 'details.menu'])
            ->orderByRaw('COALESCE(paid_at, created_at) DESC')
            ->get();

        $cashDrawer = CashDrawer::where('business_date', $date)->latest('id')->first();

        return Inertia::render('transactions/page', [
            'transactions' => $transactions,
            'cashDrawer' => $cashDrawer,
            'selectedDate' => $date,
            'canCorrectDrawer' => Auth::user()?->role === 'admin',
        ]);
    }

    public function voidTransaction(Request $request, Transaction $transaction, VoidTransactionService $voids)
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $voids->void($transaction, Auth::id(), $validated['reason'] ?? null);

            return back()->with('success', 'Transaksi dibatalkan dan stok bahan dikembalikan.');
        } catch (ValidationException $th) {
            return back()->with('error', collect($th->errors())->flatten()->first());
        }
    }

    public function getTransactionsById($id)
    {
        $transaction = Transaction::with([
            'details.menu.category',
            'details.variants.variantOption.variant'
        ])->where('id', $id)->first();

        if (!$transaction) {
            return redirect()->route('transactions.index')
                ->with('error', 'Transaksi tidak ditemukan');
        }

        $order = [];
        foreach ($transaction->details as $detail) {
            $basePrice = (float) ($detail->price ?? $detail->menu->price);
            $variantPrice = (float) $detail->variants->sum(function ($variant) {
                return (float) ($variant->price ?? $variant->variantOption->price ?? 0);
            });
            $itemTotal = ($basePrice + $variantPrice) * $detail->quantity;

            $order[] = [
                'menu' => $detail->menu->name,
                'category' => $detail->menu->category->id ?? null,
                'quantity' => $detail->quantity,
                'base_price' => $basePrice,
                'variant_price' => $variantPrice,
                'total_price' => $itemTotal,
                'variants' => $detail->variants->map(function ($variant) {
                    return [
                        'variant_name' => $variant->variantOption->variant->name,
                        'name' => $variant->variantOption->name,
                        'price' => (float) ($variant->price ?? $variant->variantOption->price)
                    ];
                }),
            ];
        }
        $data = [
            'order_number' => $transaction->order_id,
            'order_date' => $transaction->created_at->format('Y-m-d H:i:s'),
            'type' => $transaction->type,
            'is_redeem' => (bool) $transaction->is_redeem,
            'customer_name' => $transaction->customer_name,
            'table_number' => $transaction->table_number,
            'sub_total' => $transaction->sub_total,
            'discount' => $transaction->discount,
            'total' => $transaction->total_price,
            'payment_method' => $transaction->payment_method,
            'cash' => $transaction->cash,
            'change' => $transaction->change,
            'payment_proof' => $transaction->payment_proof,
            'data' => $order,
        ];

        return Inertia::render('transactions/show', [
            'transaction' => $data,
        ]);
    }
}
