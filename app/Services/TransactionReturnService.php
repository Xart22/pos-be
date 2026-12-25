<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\Menu;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\TransactionReturnItem;
use App\Support\BusinessDay;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionReturnService
{
    public function __construct(
        private PeriodClosingService $periods,
        private CashOutService $cashOuts,
    ) {}

    public function create(Transaction $transaction, array $data, ?int $userId): TransactionReturn
    {
        $tanggal = BusinessDay::dateFor(now());
        $this->periods->assertOpen($tanggal, 'tanggal');

        return DB::transaction(function () use ($transaction, $data, $userId, $tanggal) {
            $transaction = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($transaction->status === 'CANCEL') {
                throw ValidationException::withMessages(['transaction' => 'Transaksi sudah dibatalkan.']);
            }
            if ($transaction->is_redeem) {
                throw ValidationException::withMessages(['transaction' => 'Transaksi redeem tidak bisa diretur.']);
            }
            if ($transaction->payment_status === 'UNPAID' || !$transaction->paid_at) {
                throw ValidationException::withMessages(['transaction' => 'Transaksi belum dibayar.']);
            }

            $details = $transaction->details()
                ->with(['ingredients', 'variants.variantOption', 'menu'])
                ->get()
                ->keyBy('id');
            $items = collect($data['items'] ?? []);
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Pilih minimal satu item untuk diretur.']);
            }
            if ($items->pluck('transaction_detail_id')->map(fn ($id) => (int) $id)->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => 'Item yang sama tidak boleh dipilih dua kali dalam satu retur.']);
            }

            $subTotal = (float) $transaction->sub_total;
            $netTotal = (float) $transaction->total_price;
            if ($netTotal <= 0) {
                throw ValidationException::withMessages(['transaction' => 'Total transaksi 0; retur tidak menghasilkan refund.']);
            }
            $ratio = $subTotal > 0 ? ($netTotal / $subTotal) : 0.0;

            $prepared = [];
            $restore = [];
            $totalRefund = 0;
            $totalHppReversed = 0;

            foreach ($items as $item) {
                $detail = $details->get((int) $item['transaction_detail_id']);
                if (!$detail) {
                    throw ValidationException::withMessages(['items' => 'Item transaksi tidak ditemukan.']);
                }

                $qty = (int) ($item['quantity'] ?? 0);
                if ($qty < 1) {
                    throw ValidationException::withMessages(['items' => 'Quantity retur harus minimal 1.']);
                }
                $alreadyReturned = (int) TransactionReturnItem::where('transaction_detail_id', $detail->id)->sum('quantity');
                if ($alreadyReturned + $qty > (int) $detail->quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Quantity retur {$detail->menu?->name} melebihi sisa yang bisa diretur (" . max(0, (int) $detail->quantity - $alreadyReturned) . ').',
                    ]);
                }

                $unitGross = (float) ($detail->price ?? $detail->menu?->price ?? 0)
                    + (float) $detail->variants->sum(fn ($v) => (float) ($v->price ?? $v->variantOption?->price ?? 0));
                $amount = (int) round($unitGross * $ratio * $qty);
                $restock = filter_var($item['restock'] ?? true, FILTER_VALIDATE_BOOLEAN);
                $hppReversed = 0;

                if ($restock) {
                    $ratioQty = $qty / max(1, (int) $detail->quantity);
                    foreach ($detail->ingredients as $ing) {
                        if ((float) $ing->quantity <= 0) {
                            continue;
                        }
                        $qtyRestore = (float) $ing->quantity * $ratioQty;
                        if ($qtyRestore <= 0) {
                            continue;
                        }
                        $restore[$ing->bahan_baku_id] = ($restore[$ing->bahan_baku_id] ?? 0.0) + $qtyRestore;
                        $hppReversed += (float) $ing->total_cost * $ratioQty;
                    }
                    Menu::whereKey($detail->menu_id)->increment('stock', $qty);
                }

                $prepared[] = [
                    'transaction_detail_id' => $detail->id,
                    'quantity' => $qty,
                    'amount' => $amount,
                    'restock' => $restock,
                ];
                $totalRefund += $amount;
                $totalHppReversed += $hppReversed;
            }

            if ($totalRefund <= 0) {
                throw ValidationException::withMessages(['items' => 'Total refund 0; retur tidak bisa diproses.']);
            }

            $refundMethod = $data['refund_method'] ?? 'Cash';
            $cashOut = $this->cashOuts->purchase([
                'source' => $refundMethod === 'Cash' ? 'Cash' : 'Debit',
                'bank_account_id' => $refundMethod === 'Cash' ? null : ($data['bank_account_id'] ?? null),
                'kategori' => 'Lainnya',
                'description' => 'Refund retur ' . $transaction->order_id,
                'total' => $totalRefund,
                'rows' => [],
            ]);

            $return = TransactionReturn::create([
                'transaction_id' => $transaction->id,
                'user_id' => $userId,
                'approved_by' => $userId,
                'tanggal' => $tanggal,
                'refund_method' => $refundMethod,
                'bank_account_id' => $refundMethod === 'Cash' ? null : ($data['bank_account_id'] ?? null),
                'total_refund' => $totalRefund,
                'hpp_reversed' => (int) round($totalHppReversed),
                'cash_out_id' => $cashOut->id,
                'reason' => $data['reason'],
            ]);

            foreach ($prepared as $row) {
                TransactionReturnItem::create($row + ['transaction_return_id' => $return->id]);
            }

            ksort($restore);
            foreach ($restore as $bahanId => $qty) {
                $bahan = BahanBaku::whereKey($bahanId)->lockForUpdate()->first();
                if (!$bahan) {
                    continue;
                }
                $before = (float) $bahan->stock;
                $after = $before + $qty;
                $bahan->stock = $after;
                $bahan->save();

                StockMovement::create([
                    'bahan_baku_id' => $bahan->id,
                    'type' => 'return',
                    'reference_type' => TransactionReturn::class,
                    'reference_id' => $return->id,
                    'quantity' => $qty,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'note' => 'Retur ' . $transaction->order_id . ': ' . $data['reason'],
                ]);
            }

            return $return->load('items');
        });
    }
}
