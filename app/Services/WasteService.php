<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\StockMovement;
use App\Models\Waste;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WasteService
{
    public function __construct(private PeriodClosingService $periods) {}

    public function record(array $data, ?int $userId = null): Waste
    {
        $this->periods->assertOpen((string) $data['tanggal'], 'tanggal');

        return DB::transaction(function () use ($data, $userId) {
            $bahan = BahanBaku::whereKey($data['bahan_baku_id'])->lockForUpdate()->firstOrFail();
            $quantity = (float) $data['quantity'];
            $stockBefore = (float) $bahan->stock;

            if ($stockBefore < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => "Stok bahan {$bahan->name} tidak cukup untuk waste.",
                ]);
            }

            $perUnit = (float) $bahan->per_unit > 0 ? (float) $bahan->per_unit : 1.0;
            $unitCost = (float) $bahan->harga / $perUnit;
            $totalCost = $unitCost * $quantity;
            $stockAfter = $stockBefore - $quantity;

            $bahan->decrement('stock', $quantity);

            $waste = Waste::create([
                'tanggal' => $data['tanggal'],
                'bahan_baku_id' => $bahan->id,
                'user_id' => $userId,
                'quantity' => $quantity,
                'unit' => $bahan->satuan,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'note' => $data['note'] ?? null,
            ]);

            StockMovement::create([
                'bahan_baku_id' => $bahan->id,
                'type' => 'waste',
                'reference_type' => Waste::class,
                'reference_id' => $waste->id,
                'quantity' => -$quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'note' => $data['note'] ?? 'Waste',
            ]);

            return $waste;
        });
    }
}
