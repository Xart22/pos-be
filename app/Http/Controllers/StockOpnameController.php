<?php

namespace App\Http\Controllers;

use App\Models\BahanBaku;
use App\Models\Transaction;
use App\Services\RecipeResolver;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class StockOpnameController extends Controller
{
    public function __construct(private RecipeResolver $recipes) {}

    /**
     * Display a listing of the resource.
     */

    public function index($start = null, $end = null)
    {
        try {
            // ==========================
            // 1. HANDLE TANGGAL
            // ==========================
            $endDefault = BusinessDay::dateFor(now());
            $startDate = $start
                ? Carbon::parse($start)->startOfDay()
                : Carbon::parse($endDefault)->startOfMonth();

            $endDate = $end
                ? Carbon::parse($end)->startOfDay()
                : Carbon::parse($endDefault);

            [$rangeStart, $rangeEnd] = BusinessDay::rangeFor(
                $startDate->toDateString(),
                $endDate->toDateString()
            );

            $transFood      = [];
            $transDrink     = [];
            $transUnknown   = [];
            $sumIngredients = [];

            // Kalau butuh dikirim ke FE
            $bahanBakus = BahanBaku::all();

            // ==========================
            // 2. PROSES TRANSAKSI PAKAI CHUNK (HEMAT RAM)
            // ==========================
            Transaction::excludeCanceled()->with([
                'details.menu.category',
                'details.ingredients',
                'details.menu.recipes.bahanBakus.bahanBaku',
                'details.variants.variantOption.variant',
            ])
                ->paidBetween($rangeStart, $rangeEnd)
                ->orderBy('id') // wajib untuk chunkById
                ->chunkById(300, function ($transactions) use (
                    &$transFood,
                    &$transDrink,
                    &$transUnknown
                ) {
                    foreach ($transactions as $transaction) {
                        foreach ($transaction->details as $detail) {
                            $menu = $detail->menu;

                            if (!$menu) {
                                continue;
                            }

                            $categoryId = $menu->category->id ?? null;
                            $categoryType = $menu->category->type ?? null;

                            // Hitung sekali
                            $quantity  = (int) $detail->quantity;
                            $basePrice = (float) ($detail->price ?? $menu->price ?? 0);

                            // Total harga varian per item
                            $variantPricePerItem = $detail->variants->sum(function ($variant) {
                                return (float) ($variant->price ?? $variant->variantOption?->price ?? 0);
                            });

                            // Susun info variant
                            $variantItems = $detail->variants->map(function ($variant) {
                                return [
                                    'variant_name' => $variant->variantOption->variant->name ?? null,
                                    'name'         => $variant->variantOption->name ?? null,
                                    'price'        => (float) ($variant->price ?? $variant->variantOption?->price ?? 0),
                                ];
                            });

                            // Nama varian utk pembeda minuman
                            $variantNames = $detail->variants
                                ->pluck('variantOption.name')
                                ->filter()
                                ->sort()
                                ->values()
                                ->all();

                            $baseKey  = $menu->name ?? 'Unknown';
                            $drinkKey = $variantNames
                                ? $baseKey . ' - ' . implode(', ', $variantNames)
                                : $baseKey;

                            // ==========================
                            // PILIH RECIPE BERDASARKAN VARIAN TRANSAKSI
                            // ==========================
                            $lowerDrinkKey = strtolower($drinkKey);

                            if (str_contains($lowerDrinkKey, 'large')) {
                                $drinkKey = $baseKey . ' - L';
                            } elseif (str_contains($lowerDrinkKey, 'reguler')) {
                                $drinkKey = $baseKey . ' - R';
                            }

                            // ==========================
                            // HITUNG PEMAKAIAN BAHAN BAKU
                            // Snapshot transaksi dipakai dulu; transaksi lama fallback resep master.
                            // ==========================
                            $recipe = null;
                            $usedIngredients = collect();

                            if ($detail->ingredients->isNotEmpty()) {
                                $usedIngredients = $detail->ingredients
                                    ->filter(fn ($ing) => (float) $ing->quantity > 0)
                                    ->map(fn ($ing) => [
                                        'bahan_baku_id' => $ing->bahan_baku_id,
                                        'name'          => $ing->name,
                                        'unit'          => $ing->unit,
                                        'quantity'      => (float) $ing->quantity,
                                        'cost'          => (float) $ing->total_cost,
                                    ])
                                    ->values();
                            } else {
                                $recipe = $this->recipes->resolve(
                                    $menu,
                                    $detail->variants->pluck('variant_options_id')->all()
                                );

                                if ($recipe && $recipe->bahanBakus) {
                                    $usedIngredients = $recipe->bahanBakus
                                        ->filter(function ($bahanResep) use ($transaction) {
                                            $bb = $bahanResep->bahanBaku;
                                            return $bb && !($transaction->is_redeem && $bb->is_redeem_excluded);
                                        })
                                        ->map(function ($bahanResep) use ($quantity) {
                                            $bb = $bahanResep->bahanBaku;
                                            $qty = (float) $bahanResep->jumlah * $quantity;
                                            $perUnit = (float) $bb->per_unit;
                                            if ($perUnit <= 0) $perUnit = 1;

                                            return [
                                                'bahan_baku_id' => $bahanResep->bahan_baku_id,
                                                'name'          => $bb->name,
                                                'unit'          => $bahanResep->satuan,
                                                'quantity'      => $qty,
                                                'cost'          => ((float) $bb->harga / $perUnit) * $qty,
                                            ];
                                        })
                                        ->values();
                                }
                            }

                            // ==========================
                            // NORMALIZED ROW
                            // ==========================
                            $row = [
                                'name'             => $baseKey,
                                'category'         => $categoryId,
                                'quantity'         => $quantity,
                                'base_price'       => $basePrice,
                                'variant_price'    => $variantPricePerItem,
                                'total_price'      => ($basePrice + $variantPricePerItem) * $quantity,
                                'variants'         => $variantItems,
                                'recipe'           => $recipe ? $recipe->bahanBakus : collect(),
                                'used_ingredients' => $usedIngredients,
                            ];

                            // ==========================
                            // MASUKKAN KE BUCKET
                            // ==========================

                            if ($categoryType === 'kitchen') {
                                // FOOD/KITCHEN: gabung per nama menu
                                $key = $baseKey;

                                if (!isset($transFood[$key])) {
                                    $transFood[$key] = $row;
                                } else {
                                    $transFood[$key]['quantity']    += $row['quantity'];
                                    $transFood[$key]['total_price'] += $row['total_price'];

                                    $transFood[$key]['used_ingredients'] = $transFood[$key]['used_ingredients']
                                        ->merge($row['used_ingredients'])
                                        ->groupBy('bahan_baku_id')
                                        ->map(function ($items) {
                                            $first = $items->first();

                                            return [
                                                'bahan_baku_id' => $first['bahan_baku_id'],
                                                'name'          => $first['name'],
                                                'unit'          => $first['unit'],
                                                'quantity'      => $items->sum('quantity'),
                                                'cost'          => $items->sum('cost'),
                                            ];
                                        })
                                        ->values();
                                }
                            } elseif ($categoryType === 'bar') {
                                // DRINK/BAR: gabung per menu + varian
                                $key        = $drinkKey;
                                $row['menu'] = $key;

                                if (!isset($transDrink[$key])) {
                                    $transDrink[$key] = $row;
                                } else {
                                    $transDrink[$key]['quantity']    += $row['quantity'];
                                    $transDrink[$key]['total_price'] += $row['total_price'];

                                    $transDrink[$key]['used_ingredients'] = $transDrink[$key]['used_ingredients']
                                        ->merge($row['used_ingredients'])
                                        ->groupBy('bahan_baku_id')
                                        ->map(function ($items) {
                                            $first = $items->first();

                                            return [
                                                'bahan_baku_id' => $first['bahan_baku_id'],
                                                'name'          => $first['name'],
                                                'unit'          => $first['unit'],
                                                'quantity'      => $items->sum('quantity'),
                                                'cost'          => $items->sum('cost'),
                                            ];
                                        })
                                        ->values();
                                }
                            } else {
                                // UNKNOWN CATEGORY
                                $transUnknown[] = $row;
                            }
                        }
                    }
                });

            // ==========================
            // SUM BAHAN BAKU KESELURUHAN (FOOD + DRINK)
            // ==========================
            $allItems = array_merge(array_values($transFood), array_values($transDrink), $transUnknown);

            foreach ($allItems as $item) {
                foreach ($item['used_ingredients'] as $ingredient) {

                    $id = $ingredient['bahan_baku_id'];


                    if (!isset($sumIngredients[$id])) {
                        $sumIngredients[$id] = [
                            'bahan_baku_id' => $id,
                            'name'          => $ingredient['name'],
                            'unit'          => $ingredient['unit'],
                            'quantity'      => 0,
                            'cost'          => 0,
                        ];
                    }
                    $sumIngredients[$id]['quantity'] += $ingredient['quantity'];
                    $sumIngredients[$id]['cost'] += $ingredient['cost'];
                }
            }

            return Inertia::render('stock-opname/page', [
                'startDate'            => $startDate->toDateString(),
                'endDate'              => $endDate->toDateString(),
                'transactions_food'    => array_values($transFood),
                'transactions_drink'   => array_values($transDrink),
                'transactions_unknown' => $transUnknown,
                'sum_ingredients'      => array_values($sumIngredients),
                'bahan_bakus'          => $bahanBakus,
            ]);
        } catch (\Throwable $th) {
            return redirect()
                ->back()
                ->with('error', 'Terjadi kesalahan: ' . $th->getMessage());
        }
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
