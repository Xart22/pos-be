<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Models\TransactionDetailIngredient;
use App\Services\RecipeResolver;
use Illuminate\Console\Command;

class BackfillTransactionSnapshots extends Command
{
    protected $signature = 'hpp:backfill-snapshots';

    protected $description = 'Backfill price and ingredient HPP snapshots for existing transaction details';

    public function handle(RecipeResolver $recipes): int
    {
        $detailCount = 0;
        $ingredientCount = 0;

        Transaction::with([
            'details.menu',
            'details.variants.variantOption',
            'details.ingredients',
        ])->chunkById(200, function ($transactions) use ($recipes, &$detailCount, &$ingredientCount) {
            foreach ($transactions as $transaction) {
                foreach ($transaction->details as $detail) {
                    $menu = $detail->menu;
                    if (!$menu) {
                        continue;
                    }

                    if (is_null($detail->price)) {
                        $detail->price = $menu->price;
                        $detail->save();
                    }

                    foreach ($detail->variants as $variant) {
                        if (is_null($variant->price)) {
                            $variant->price = $variant->variantOption?->price ?? 0;
                            $variant->save();
                        }
                    }

                    if ($detail->ingredients->isNotEmpty()) {
                        continue;
                    }

                    $recipe = $recipes->resolve(
                        $menu,
                        $detail->variants->pluck('variant_options_id')->all()
                    );
                    if (!$recipe || $recipe->bahanBakus->isEmpty()) {
                        continue;
                    }

                    $quantity = (int) $detail->quantity;
                    foreach ($recipe->bahanBakus as $bahanResep) {
                        $bahan = $bahanResep->bahanBaku;
                        if (!$bahan) {
                            continue;
                        }

                        $excluded = $transaction->is_redeem && $bahan->is_redeem_excluded;
                        $usage = $excluded ? 0.0 : (float) $bahanResep->jumlah * $quantity;
                        $perUnit = (float) $bahan->per_unit > 0 ? (float) $bahan->per_unit : 1.0;
                        $unitCost = (float) $bahan->harga / $perUnit;

                        TransactionDetailIngredient::create([
                            'transaction_detail_id' => $detail->id,
                            'bahan_baku_id' => $bahan->id,
                            'name' => $bahan->name,
                            'unit' => $bahanResep->satuan,
                            'quantity' => $usage,
                            'unit_cost' => $unitCost,
                            'total_cost' => $unitCost * $usage,
                        ]);
                        $ingredientCount++;
                    }
                    $detailCount++;
                }
            }
        });

        $this->info("Backfilled {$detailCount} detail(s), {$ingredientCount} ingredient snapshot(s).");

        return self::SUCCESS;
    }
}
