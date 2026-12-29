<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\CashDrawerService;
use App\Services\TransactionService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function __construct(
        private TransactionService $transactions,
        private CashDrawerService $drawers,
    ) {}

    public function getOrderNumber()
    {
        $prefix = 'S' . now()->format('dmy') . '-';
        $max = Transaction::where('order_id', 'like', $prefix . '%')
            ->pluck('order_id')
            ->map(fn ($id) => (int) substr($id, strlen($prefix)))
            ->max() ?? 0;
        $next = str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
        $orderNumber = $prefix . $next;

        return response()->json([
            'message' => 'Order number generated successfully',
            'order_number' => $orderNumber
        ]);
    }

    public function processTransaction(Request $request)
    {
        $this->drawers->assertOpen();

        if ($request->filled('payment_method')) {
            $request->merge(['payment_method' => strtoupper((string) $request->input('payment_method'))]);
        }

        $validated = $request->validate([
            'transaction_id' => 'required|string|max:255|unique:transactions,order_id',
            'promo_id' => 'nullable|exists:promos,id',
            'type' => 'required|in:DINE_IN,TAKE_AWAY,GOFOOD,GRABFOOD,SHOPPEFOOD',
            'status' => 'nullable|in:PROCESS,READY',
            'table_number' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:255',
            'payment_method' => 'nullable|in:CASH,TRANSFER,QRIS',
            'cash' => 'nullable|numeric|min:0',
            'change' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'total' => 'nullable|numeric|min:0',
            'sub_total' => 'nullable|numeric|min:0',
            'payment_proof' => 'nullable|string|max:2048',
            'items' => 'required|array|min:1',
            'items.*.menu_id' => 'required|exists:menus,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.options' => 'nullable|array',
            'items.*.options.*.variant_id' => 'required|exists:variants,id',
            'items.*.options.*.variant_option_id' => 'required|exists:variant_options,id',
            'items.*.note' => 'nullable|string|max:500',
        ]);

        try {
            $this->transactions->process($validated);

            return response()->json([
                'message' => 'Transaction processed successfully',
                'data'    => $request->all(),
            ]);
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            return response()->json([
                'message' => 'Failed to process transaction',
                'error'   => $th->getMessage(),
            ], 500);
        }
    }

    public function openBill(Request $request)
    {
        $this->drawers->assertOpen();

        $validated = $request->validate([
            'transaction_id' => 'required|string|max:255|unique:transactions,order_id',
            'type' => 'required|in:DINE_IN,TAKE_AWAY,GOFOOD,GRABFOOD,SHOPPEFOOD',
            'table_number' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:255',
            'discount' => 'nullable|numeric|min:0',
            'total' => 'nullable|numeric|min:0',
            'sub_total' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.menu_id' => 'required|exists:menus,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.options' => 'nullable|array',
            'items.*.options.*.variant_id' => 'required|exists:variants,id',
            'items.*.options.*.variant_option_id' => 'required|exists:variant_options,id',
            'items.*.note' => 'nullable|string|max:500',
        ]);

        try {
            $transaction = $this->transactions->openBill($validated);

            return response()->json([
                'message' => 'Open bill created successfully',
                'order_id' => $transaction->order_id,
            ], 201);
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            return response()->json([
                'message' => 'Failed to create open bill',
                'error' => $th->getMessage(),
            ], 500);
        }
    }

    public function getOpenBills()
    {
        $transactions = Transaction::where('payment_status', 'UNPAID')
            ->with(['details.menu', 'details.variants'])
            ->oldest()
            ->get();

        $data = $transactions->map(fn ($transaction) => [
            'id' => $transaction->id,
            'order_id' => $transaction->order_id,
            'type' => $transaction->type,
            'table_number' => $transaction->table_number,
            'customer_name' => $transaction->customer_name,
            'sub_total' => (float) $transaction->sub_total,
            'discount' => (float) $transaction->discount,
            'total_price' => (float) $transaction->total_price,
            'created_at' => $transaction->created_at->format('Y-m-d H:i:s'),
            'items' => $transaction->details->map(fn ($detail) => [
                'menu_id' => $detail->menu_id,
                'quantity' => $detail->quantity,
                'note' => $detail->note,
                'variants' => $detail->variants->map(fn ($variant) => [
                    'variant_id' => $variant->variant_id,
                    'variant_option_id' => $variant->variant_options_id,
                ])->values(),
            ])->values(),
        ]);

        return response()->json([
            'message' => 'Open bills retrieved successfully',
            'data' => $data,
        ]);
    }

    public function addOpenBillItems(Request $request, string $orderId)
    {
        $this->drawers->assertOpen();
        $transaction = $this->findOpenBill($orderId);

        $validated = $request->validate([
            'table_number' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:255',
            'discount' => 'nullable|numeric|min:0',
            'total' => 'nullable|numeric|min:0',
            'sub_total' => 'nullable|numeric|min:0',
            'items' => 'nullable|array',
            'items.*.menu_id' => 'required_with:items|exists:menus,id',
            'items.*.quantity' => 'required_with:items|integer|min:1',
            'items.*.options' => 'nullable|array',
            'items.*.options.*.variant_id' => 'required|exists:variants,id',
            'items.*.options.*.variant_option_id' => 'required|exists:variant_options,id',
            'items.*.note' => 'nullable|string|max:500',
        ]);

        try {
            $this->transactions->addItems($transaction, $validated);

            return response()->json(['message' => 'Open bill updated successfully']);
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            return response()->json([
                'message' => 'Failed to update open bill',
                'error' => $th->getMessage(),
            ], 500);
        }
    }

    public function settleOpenBill(Request $request, string $orderId)
    {
        $this->drawers->assertOpen();
        $transaction = $this->findOpenBill($orderId);

        if ($request->filled('payment_method')) {
            $request->merge(['payment_method' => strtoupper((string) $request->input('payment_method'))]);
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:CASH,TRANSFER,QRIS',
            'cash' => 'nullable|numeric|min:0',
            'change' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'total' => 'nullable|numeric|min:0',
            'sub_total' => 'nullable|numeric|min:0',
            'payment_proof' => 'nullable|string|max:2048',
        ]);

        try {
            $this->transactions->settle($transaction, $validated);

            return response()->json(['message' => 'Open bill settled successfully']);
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            return response()->json([
                'message' => 'Failed to settle open bill',
                'error' => $th->getMessage(),
            ], 500);
        }
    }

    private function findOpenBill(string $orderId): Transaction
    {
        $transaction = Transaction::where('order_id', $orderId)->first();

        if (!$transaction) {
            abort(404, 'Open bill not found');
        }

        if ($transaction->payment_status !== 'UNPAID') {
            abort(422, 'Bill is not open');
        }

        return $transaction;
    }

    public function getTodayTransactions()
    {
        [$start, $end] = BusinessDay::windowFor(BusinessDay::dateFor(now()));

        $transactions = Transaction::excludeCanceled()
            ->paidBetween($start, $end)
            ->with(['user', 'details'])
            ->get();

        $activeDrawer = $this->drawers->active();

        return response()->json([
            'message' => 'Today transactions retrieved successfully',

            'data' => $transactions,
            'cash_drawer' => $activeDrawer ? (float) $activeDrawer->opening_balance : 0
        ]);
    }

    public function getTransactionsById($id)
    {
        $transaction = Transaction::with([
            'details.menu',
            'details.variants.variantOption.variant'
        ])->where('id', $id)->first();

        if (!$transaction) {
            return response()->json([
                'message' => 'Transaction not found'
            ], 404);
        }

        $order = [];
        foreach ($transaction->details as $detail) {
            $basePrice = (float) ($detail->price ?? $detail->menu->price);
            $variantPrice = (float) $detail->variants->sum(function ($variant) {
                return (float) ($variant->price ?? $variant->variantOption->price ?? 0);
            });
            $order[] = [
                'menu' => $detail->menu->name,
                'category' => $detail->menu->category->id,
                'category_type' => $detail->menu->category->type ?? null,
                'note' => $detail->note,
                'quantity' => $detail->quantity,
                'base_price' => $basePrice,
                'variant_price' => $variantPrice,
                'total_price' => ($basePrice + $variantPrice) * $detail->quantity,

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

        return response()->json([
            'message' => 'Transaction retrieved successfully',
            'data' => $data
        ]);
    }
}
