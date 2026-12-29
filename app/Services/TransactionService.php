<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\Menu;
use App\Models\MenuOption;
use App\Models\PoolPrintKitchen;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\TransactionDetailIngredient;
use App\Models\TransactionDetailVariant;
use App\Models\VariantOption;
use App\Support\BusinessDay;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionService
{
    public function __construct(
        private RecipeResolver $recipes,
        private PeriodClosingService $periods,
    ) {}

    public function process(array $data, bool $isRedeem = false): Transaction
    {
        $this->periods->assertOpen(BusinessDay::dateFor(now()));
        $this->validateOptions($data['items']);

        return DB::transaction(function () use ($data, $isRedeem) {
            $items = $data['items'];
            $paymentMethod = $isRedeem ? 'REDEEM' : ($data['payment_method'] ?? 'CASH');

            if ($isRedeem) {
                $subTotal = $this->itemsTotal($items);
                $discount = $subTotal;
                $total = 0.0;
                $cash = 0.0;
                $change = 0.0;
            } else {
                $subTotal = $this->itemsTotal($items);
                [$subTotal, $discount, $total] = $this->resolveAmounts($data, $subTotal);
                [$cash, $change] = $this->resolveCash($data, $total, $paymentMethod);
            }

            $transaction = Transaction::create([
                'order_id' => $data['transaction_id'],
                'user_id' => $data['user_id'] ?? Auth::id() ?? 1,
                'promo_id' => $data['promo_id'] ?? null,
                'type' => $data['type'],
                'status' => $data['status'] ?? 'PROCESS',
                'is_redeem' => $isRedeem,
                'table_number' => $data['table_number'] ?? null,
                'customer_name' => $data['customer_name'] ?? null,
                'payment_method' => $paymentMethod,
                'cash' => $cash,
                'change' => $change,
                'discount' => $discount,
                'total_price' => $total,
                'payment_proof' => $isRedeem ? null : ($data['payment_proof'] ?? null),
                'sub_total' => $subTotal,
                'payment_status' => 'PAID',
                'paid_at' => now(),
            ]);

            $this->storeItems($transaction, $items, $isRedeem);

            return $transaction;
        });
    }

    public function openBill(array $data): Transaction
    {
        $this->periods->assertOpen(BusinessDay::dateFor(now()));
        $this->validateOptions($data['items']);

        return DB::transaction(function () use ($data) {
            $subTotal = $this->itemsTotal($data['items']);
            [$subTotal, $discount, $total] = $this->resolveAmounts($data, $subTotal);

            $transaction = Transaction::create([
                'order_id' => $data['transaction_id'],
                'user_id' => $data['user_id'] ?? Auth::id() ?? 1,
                'type' => $data['type'],
                'status' => 'PROCESS',
                'is_redeem' => false,
                'table_number' => $data['table_number'] ?? null,
                'customer_name' => $data['customer_name'] ?? null,
                // ponytail: payment_method is a NOT NULL enum; placeholder until settle.
                'payment_method' => 'CASH',
                'cash' => 0,
                'change' => 0,
                'discount' => $discount,
                'total_price' => $total,
                'sub_total' => $subTotal,
                'payment_status' => 'UNPAID',
                'paid_at' => null,
            ]);

            $this->storeItems($transaction, $data['items'], false);

            return $transaction->refresh();
        });
    }

    public function addItems(Transaction $transaction, array $data): Transaction
    {
        $this->periods->assertOpen(BusinessDay::dateFor(now()));
        $this->ensureUnpaid($transaction);

        $items = $data['items'] ?? [];
        if ($items) {
            $this->validateOptions($items);
        }

        return DB::transaction(function () use ($transaction, $items, $data) {
            $updates = array_filter([
                'table_number' => $data['table_number'] ?? null,
                'customer_name' => $data['customer_name'] ?? null,
            ], fn ($value) => $value !== null);

            if ($updates) {
                $transaction->update($updates);
            }

            if ($items) {
                $this->storeItems($transaction, $items, false);
            }

            $subTotal = $this->detailsTotal($transaction);
            $existingDiscount = $transaction->discount ?? 0;
            $amountData = $data;
            if (!array_key_exists('discount', $amountData) || $amountData['discount'] === null) {
                $amountData['discount'] = $existingDiscount;
            }
            [$subTotal, $discount, $total] = $this->resolveAmounts($amountData, $subTotal);

            $transaction->update([
                'discount' => $discount,
                'total_price' => $total,
                'sub_total' => $subTotal,
            ]);

            return $transaction->refresh();
        });
    }

    public function settle(Transaction $transaction, array $data): Transaction
    {
        $this->periods->assertOpen(BusinessDay::dateFor(now()));
        $this->ensureUnpaid($transaction);

        return DB::transaction(function () use ($transaction, $data) {
            $subTotal = $this->detailsTotal($transaction);
            $amountData = $data;
            if (!array_key_exists('discount', $amountData) || $amountData['discount'] === null) {
                $amountData['discount'] = $transaction->discount ?? 0;
            }
            [$subTotal, $discount, $total] = $this->resolveAmounts($amountData, $subTotal);
            [$cash, $change] = $this->resolveCash($data, $total, $data['payment_method']);

            $transaction->update([
                'payment_method' => $data['payment_method'],
                'cash' => $cash,
                'change' => $change,
                'discount' => $discount,
                'total_price' => $total,
                'sub_total' => $subTotal,
                'payment_proof' => $data['payment_proof'] ?? null,
                'payment_status' => 'PAID',
                'paid_at' => now(),
            ]);

            return $transaction->refresh();
        });
    }

    /**
     * Hitung ulang nominal di server dan tolak kalau nominal dari client tidak konsisten.
     */
    private function resolveAmounts(array $data, float $computedSubTotal): array
    {
        $discount = (float) ($data['discount'] ?? 0);
        if ($discount < 0) {
            throw ValidationException::withMessages([
                'discount' => 'Diskon tidak boleh negatif.',
            ]);
        }
        if ($discount > $computedSubTotal + 0.001) {
            throw ValidationException::withMessages([
                'discount' => 'Diskon melebihi subtotal.',
            ]);
        }

        $total = max(0.0, $computedSubTotal - $discount);

        if (array_key_exists('sub_total', $data) && $data['sub_total'] !== null
            && abs((float) $data['sub_total'] - $computedSubTotal) > 0.001) {
            throw ValidationException::withMessages([
                'sub_total' => 'Subtotal tidak sesuai harga menu. Muat ulang menu lalu coba lagi.',
            ]);
        }
        if (array_key_exists('total', $data) && $data['total'] !== null
            && abs((float) $data['total'] - $total) > 0.001) {
            throw ValidationException::withMessages([
                'total' => 'Total tidak sesuai subtotal dan diskon. Muat ulang menu lalu coba lagi.',
            ]);
        }

        return [$computedSubTotal, $discount, $total];
    }

    private function resolveCash(array $data, float $total, string $paymentMethod): array
    {
        if ($paymentMethod !== 'CASH') {
            return [0.0, 0.0];
        }

        $cash = (float) ($data['cash'] ?? 0);
        if ($cash + 0.001 < $total) {
            throw ValidationException::withMessages([
                'cash' => 'Uang tunai kurang dari total transaksi.',
            ]);
        }

        $change = $cash - $total;
        if (array_key_exists('change', $data) && $data['change'] !== null && $data['change'] !== ''
            && abs((float) $data['change'] - $change) > 0.001) {
            throw ValidationException::withMessages([
                'change' => 'Kembalian tidak sesuai uang tunai dan total.',
            ]);
        }

        return [$cash, $change];
    }

    private function detailsTotal(Transaction $transaction): float
    {
        $details = $transaction->details()->with('variants.variantOption')->get();
        $total = 0.0;
        foreach ($details as $detail) {
            $basePrice = (float) ($detail->price ?? $detail->menu?->price ?? 0);
            $variantPrice = (float) $detail->variants->sum(
                fn ($variant) => (float) ($variant->price ?? $variant->variantOption?->price ?? 0)
            );
            $total += ($basePrice + $variantPrice) * (int) $detail->quantity;
        }

        return $total;
    }

    private function ensureUnpaid(Transaction $transaction): void
    {
        if ($transaction->payment_status !== 'UNPAID') {
            throw ValidationException::withMessages([
                'transaction' => 'Bill sudah dibayar.',
            ]);
        }
    }

    private function storeItems(Transaction $transaction, array $items, bool $isRedeem): void
    {
        $menus = Menu::with(['category', 'recipes.bahanBakus.bahanBaku'])
            ->whereIn('id', collect($items)->pluck('menu_id')->unique())
            ->get()
            ->keyBy('id');

        $variantOptionIds = collect($items)
            ->flatMap(fn ($item) => collect($item['options'] ?? [])->pluck('variant_option_id'))
            ->filter()
            ->unique()
            ->values();

        $variantOptions = VariantOption::whereIn('id', $variantOptionIds)->get()->keyBy('id');

        $hasFoodItem = false;

        foreach ($items as $item) {
            $menu = $menus->get($item['menu_id']);
            $quantity = (int) $item['quantity'];
            $options = $item['options'] ?? [];

            // Menu stock is display stock; ingredient stock is the source of truth.
            Menu::whereKey($menu->id)->decrement('stock', $quantity);

            $detail = TransactionDetail::create([
                'transaction_id' => $transaction->id,
                'menu_id' => $menu->id,
                'quantity' => $quantity,
                'price' => $menu->price,
                'note' => $item['note'] ?? null,
            ]);

            foreach ($options as $option) {
                TransactionDetailVariant::create([
                    'transaction_detail_id' => $detail->id,
                    'variant_id' => $option['variant_id'],
                    'variant_options_id' => $option['variant_option_id'],
                    'price' => $variantOptions->get($option['variant_option_id'])?->price ?? 0,
                ]);
            }

            if (($menu->category?->type ?? null) === 'kitchen') {
                $hasFoodItem = true;
            }

            $recipe = $this->recipes->resolve(
                $menu,
                collect($options)->pluck('variant_option_id')->all()
            );

            if (!$recipe) {
                continue;
            }

            foreach ($recipe->bahanBakus as $bahanResep) {
                $bahan = BahanBaku::whereKey($bahanResep->bahan_baku_id)->lockForUpdate()->first();
                if (!$bahan) {
                    continue;
                }

                $excluded = $isRedeem && $bahan->is_redeem_excluded;
                $usage = $excluded ? 0.0 : (float) $bahanResep->jumlah * $quantity;
                $perUnit = (float) $bahan->per_unit > 0 ? (float) $bahan->per_unit : 1.0;
                $unitCost = (float) $bahan->harga / $perUnit;

                if (!$excluded) {
                    $stockBefore = (float) $bahan->stock;
                    if ($stockBefore < $usage) {
                        throw ValidationException::withMessages([
                            'stock' => "Stok bahan {$bahan->name} tidak cukup.",
                        ]);
                    }

                    $bahan->decrement('stock', $usage);
                    StockMovement::create([
                        'bahan_baku_id' => $bahan->id,
                        'type' => $isRedeem ? 'redeem' : 'sale',
                        'reference_type' => Transaction::class,
                        'reference_id' => $transaction->id,
                        'quantity' => -$usage,
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockBefore - $usage,
                        'note' => "Menu: {$menu->name}",
                    ]);
                }

                TransactionDetailIngredient::create([
                    'transaction_detail_id' => $detail->id,
                    'bahan_baku_id' => $bahan->id,
                    'name' => $bahan->name,
                    'unit' => $bahanResep->satuan,
                    'quantity' => $usage,
                    'unit_cost' => $unitCost,
                    'total_cost' => $unitCost * $usage,
                ]);
            }
        }

        if ($hasFoodItem) {
            PoolPrintKitchen::create([
                'transaction_id' => $transaction->id,
                'printed' => false,
            ]);
        }
    }

    private function itemsTotal(array $items): float
    {
        $menus = Menu::whereIn('id', collect($items)->pluck('menu_id')->unique())->get()->keyBy('id');
        $variantOptions = VariantOption::whereIn(
            'id',
            collect($items)
                ->flatMap(fn ($item) => collect($item['options'] ?? [])->pluck('variant_option_id'))
                ->filter()
                ->unique()
                ->values()
        )->get()->keyBy('id');

        $total = 0.0;
        foreach ($items as $item) {
            $menu = $menus->get($item['menu_id']);
            $price = (float) ($menu?->price ?? 0);
            foreach ($item['options'] ?? [] as $option) {
                $price += (float) ($variantOptions->get($option['variant_option_id'])?->price ?? 0);
            }
            $total += $price * (int) $item['quantity'];
        }

        return $total;
    }

    private function validateOptions(array $items): void
    {
        foreach ($items as $index => $item) {
            $menuId = $item['menu_id'];
            foreach ($item['options'] ?? [] as $optionIndex => $option) {
                $valid = MenuOption::where('menu_id', $menuId)
                    ->where('variant_id', $option['variant_id'])
                    ->exists()
                    && VariantOption::where('id', $option['variant_option_id'])
                        ->where('variant_id', $option['variant_id'])
                        ->exists();

                if (!$valid) {
                    throw ValidationException::withMessages([
                        "items.{$index}.options.{$optionIndex}.variant_option_id" => 'Varian tidak sesuai dengan menu yang dipilih.',
                    ]);
                }
            }
        }
    }
}
