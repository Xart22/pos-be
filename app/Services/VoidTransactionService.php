<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\CashDrawer;
use App\Models\CashOut;
use App\Models\Menu;
use App\Models\PaymentSettlementItem;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Support\BusinessDay;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoidTransactionService
{
    public function __construct(
        private RecipeResolver $recipes,
        private PeriodClosingService $periods,
    ) {}

    /**
     * Void transaksi: tanda CANCEL, kembalikan stok bahan (snapshot/resep), catat stock movement void.
     */
    public function void(Transaction $transaction, ?int $userId = null, ?string $reason = null): Transaction
    {
        return DB::transaction(function () use ($transaction, $userId, $reason) {
            $transaction = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($transaction->status === 'CANCEL') {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi sudah dibatalkan.',
                ]);
            }

            if (trim((string) $reason) === '') {
                throw ValidationException::withMessages([
                    'reason' => 'Alasan void wajib diisi.',
                ]);
            }

            if (TransactionReturn::where('transaction_id', $transaction->id)->exists()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi sudah memiliki retur sebagian; void penuh ditolak.',
                ]);
            }

            if (PaymentSettlementItem::where('transaction_id', $transaction->id)->exists()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi sudah di-settle ke rekening. Reversal settlement belum didukung; void ditolak.',
                ]);
            }

            // Baik periode transaksi asal maupun periode void saat ini tidak boleh sudah ditutup.
            $this->periods->assertOpen(BusinessDay::dateFor($transaction->paid_at ?? $transaction->created_at), 'transaction');
            $this->periods->assertOpen(BusinessDay::dateFor(now()), 'transaction');

            $restore = [];
            $details = $transaction->details()
                ->with(['ingredients', 'variants', 'menu.recipes.bahanBakus.bahanBaku'])
                ->get();

            foreach ($details as $detail) {
                $menu = $detail->menu;
                if (!$menu) {
                    continue;
                }

                if ($detail->ingredients->isNotEmpty()) {
                    foreach ($detail->ingredients as $ing) {
                        $qty = (float) $ing->quantity;
                        if ($qty <= 0) {
                            continue;
                        }
                        $restore[$ing->bahan_baku_id] = ($restore[$ing->bahan_baku_id] ?? 0.0) + $qty;
                    }
                } else {
                    $recipe = $this->recipes->resolve(
                        $menu,
                        $detail->variants->pluck('variant_options_id')->all()
                    );
                    if ($recipe) {
                        foreach ($recipe->bahanBakus as $bahanResep) {
                            $bb = $bahanResep->bahanBaku;
                            if (!$bb) {
                                continue;
                            }
                            if ($transaction->is_redeem && $bb->is_redeem_excluded) {
                                continue;
                            }
                            $qty = (float) $bahanResep->jumlah * (int) $detail->quantity;
                            if ($qty <= 0) {
                                continue;
                            }
                            $restore[$bb->id] = ($restore[$bb->id] ?? 0.0) + $qty;
                        }
                    }
                }

                // Balikkan counter display menu juga.
                Menu::whereKey($menu->id)->increment('stock', (int) $detail->quantity);
            }

            ksort($restore);
            foreach ($restore as $bahanId => $qty) {
                $bahan = BahanBaku::whereKey($bahanId)->lockForUpdate()->first();
                if (!$bahan) {
                    continue;
                }

                $stockBefore = (float) $bahan->stock;
                $stockAfter = $stockBefore + $qty;
                $bahan->stock = $stockAfter;
                $bahan->save();

                StockMovement::create([
                    'bahan_baku_id' => $bahan->id,
                    'type' => 'void',
                    'reference_type' => Transaction::class,
                    'reference_id' => $transaction->id,
                    'quantity' => $qty,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'note' => trim('Void ' . $transaction->order_id . ($reason ? ': ' . $reason : '')),
                ]);
            }

            // Refund tunai dari transaksi yang sudah dibayar di sesi drawer sebelumnya
            // (atau saat tidak ada drawer aktif) dicatat sebagai Cash Out Cash,
            // supaya expected drawer sesi sekarang ikut berkurang.
            // Void di sesi yang sama tidak perlu Cash Out karena penjualan sudah keluar dari expected.
            $paidAt = $transaction->paid_at;
            if ($transaction->payment_method === 'CASH' && $paidAt !== null) {
                $activeDrawer = CashDrawer::whereNull('closed_at')->latest('id')->first();
                $sameSession = $activeDrawer && $paidAt->gte($activeDrawer->created_at);
                if (!$sameSession) {
                    CashOut::create([
                        'tanggal' => BusinessDay::dateFor(now()),
                        'description' => trim('Refund void ' . $transaction->order_id . ($reason ? ': ' . $reason : '')),
                        'kategori' => 'Lainnya',
                        'source' => 'Cash',
                        'amount' => (int) round((float) $transaction->total_price),
                        'bahan_baku_id' => null,
                    ]);
                }
            }

            $transaction->update([
                'status' => 'CANCEL',
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => $reason ?: null,
            ]);

            return $transaction->refresh();
        });
    }
}
