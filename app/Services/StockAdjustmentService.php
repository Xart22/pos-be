<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockAdjustmentService
{
    public function __construct(private PeriodClosingService $periods) {}

    public function record(array $data, ?int $userId): StockAdjustment
    {
        $this->periods->assertOpen((string) $data['tanggal'], 'tanggal');

        return DB::transaction(function () use ($data, $userId) {
            $bahan = BahanBaku::whereKey($data['bahan_baku_id'])->lockForUpdate()->firstOrFail();
            $systemStock = (float) $bahan->stock;
            $physicalStock = (float) $data['physical_stock'];
            $difference = $physicalStock - $systemStock;

            if (abs($difference) < 0.0005) {
                throw ValidationException::withMessages([
                    'physical_stock' => 'Stok fisik sama dengan stok sistem; tidak ada selisih untuk disesuaikan.',
                ]);
            }

            $adjustment = StockAdjustment::create([
                'tanggal' => $data['tanggal'],
                'bahan_baku_id' => $bahan->id,
                'user_id' => $userId,
                'approved_by' => $userId,
                'system_stock' => $systemStock,
                'physical_stock' => $physicalStock,
                'difference' => $difference,
                'reason' => $data['reason'],
            ]);

            $bahan->stock = $physicalStock;
            $bahan->save();

            StockMovement::create([
                'bahan_baku_id' => $bahan->id,
                'type' => 'adjustment',
                'reference_type' => StockAdjustment::class,
                'reference_id' => $adjustment->id,
                'quantity' => $difference,
                'stock_before' => $systemStock,
                'stock_after' => $physicalStock,
                'note' => 'Stock adjustment: ' . $data['reason'],
            ]);

            return $adjustment;
        });
    }
}
