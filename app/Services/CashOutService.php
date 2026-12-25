<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\BankAccount;
use App\Models\CashDrawer;
use App\Models\CashOut;
use App\Models\StockMovement;
use App\Support\BusinessDay;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashOutService
{
    public function __construct(
        private BankService $banks,
        private PeriodClosingService $periods,
    ) {}

    /**
     * Pembelian/restock bahan baku atau pengeluaran non-stok:
     * update stok (kalau ada bahan) + cash_out + stock movement + mutasi bank (kalau Debit).
     */
    public function purchase(array $data): CashOut
    {
        $source = $data['source'] ?? null;
        $activeDrawer = CashDrawer::whereNull('closed_at')->latest('id')->first();

        if ($source === 'Cash' && !$activeDrawer) {
            throw ValidationException::withMessages([
                'cash_drawer' => 'Cash drawer belum dibuka atau sudah ditutup. Buka drawer dulu untuk cash out tunai.',
            ]);
        }

        // Tanggal dikunci ke hari operasional drawer aktif (atau hari operasional sekarang untuk Debit).
        $businessDate = $activeDrawer?->business_date ?: BusinessDay::dateFor(now());
        $this->periods->assertOpen($businessDate, 'tanggal');

        $bankAccount = null;
        if ($source === 'Debit') {
            if (empty($data['bank_account_id'])) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Pilih rekening bank untuk Cash Out Debit.',
                ]);
            }
            $bankAccount = BankAccount::whereKey($data['bank_account_id'])->where('is_active', true)->first();
            if (!$bankAccount) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Rekening bank tidak ditemukan atau tidak aktif.',
                ]);
            }
        }

        return DB::transaction(function () use ($data, $source, $businessDate, $bankAccount) {
            $desc = $data['description'] ?? '';
            $movements = [];
            $rows = $data['rows'] ?? [];
            $computedTotal = 0.0;

            // Lock bahan dalam urutan id supaya dua pembelian bersamaan tidak saling menimpa stok.
            $ids = collect($rows)->pluck('bahan_baku_id')->filter()->unique()->sort()->values();
            $locked = BahanBaku::whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

            foreach ($rows as $item) {
                $bahanBaku = $locked->get($item['bahan_baku_id']);
                if (!$bahanBaku) {
                    throw ValidationException::withMessages([
                        'rows' => 'Bahan baku tidak ditemukan.',
                    ]);
                }

                $oldPerUnit = (float) $bahanBaku->per_unit > 0 ? (float) $bahanBaku->per_unit : 1.0;
                $newPerUnit = (float) ($item['per_unit'] ?? $oldPerUnit);
                if ($newPerUnit <= 0) {
                    $newPerUnit = $oldPerUnit;
                }

                $oldStock = (float) $bahanBaku->stock;
                $oldUnitCost = (float) $bahanBaku->harga / $oldPerUnit;
                $qty = (float) $item['quantity'];
                $newUnitCost = (float) $item['harga'] / $newPerUnit;
                $newStock = $oldStock + $qty;
                $computedTotal += (float) $item['harga'] * ($qty / $newPerUnit);

                if ($newStock > 0) {
                    $avgUnitCost = (($oldStock * $oldUnitCost) + ($qty * $newUnitCost)) / $newStock;
                    $bahanBaku->harga = (int) round($avgUnitCost * $newPerUnit);
                }
                $bahanBaku->stock = $newStock;
                $bahanBaku->per_unit = $newPerUnit;

                $desc .= " \n Pembelian - {$bahanBaku->name}: +{$qty} \n Stock: {$oldStock} -> {$newStock} \n";
                $desc .= "Harga rata-rata: {$bahanBaku->harga} \n";
                $bahanBaku->save();

                $movements[] = [
                    'bahan_baku_id' => $bahanBaku->id,
                    'type' => 'purchase',
                    'quantity' => $qty,
                    'stock_before' => $oldStock,
                    'stock_after' => $newStock,
                    'note' => "Harga beli: {$item['harga']} / {$newPerUnit}",
                ];
            }

            // Nominal pembelian bahan dihitung ulang di server dari rincian harga/qty/per_unit.
            $amount = count($rows) > 0
                ? (int) round($computedTotal)
                : (int) round((float) $data['total']);

            $cashOut = CashOut::create([
                'amount' => $amount,
                'description' => trim($desc),
                'tanggal' => $businessDate,
                'kategori' => $data['kategori'] ?? null,
                'source' => $source,
                'bahan_baku_id' => $movements[0]['bahan_baku_id'] ?? null,
                'bank_account_id' => $source === 'Debit' ? $bankAccount?->id : null,
            ]);

            foreach ($movements as $movement) {
                StockMovement::create($movement + [
                    'reference_type' => CashOut::class,
                    'reference_id' => $cashOut->id,
                ]);
            }

            if ($source === 'Debit' && $bankAccount) {
                $this->banks->recordMutation(
                    $bankAccount,
                    'debit',
                    $amount,
                    $businessDate,
                    'Cash Out #' . $cashOut->id,
                    $cashOut,
                    Auth::id()
                );
            }

            return $cashOut;
        });
    }
}
