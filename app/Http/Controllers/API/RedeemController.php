<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\CashDrawerService;
use App\Services\TransactionService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RedeemController extends Controller
{
    public function __construct(
        private TransactionService $transactions,
        private CashDrawerService $drawers,
    ) {}

    public function process(Request $request)
    {
        $this->drawers->assertOpen();

        $validated = $request->validate([
            'transaction_id' => 'required|string|max:255|unique:transactions,order_id',
            'promo_id' => 'nullable|exists:promos,id',
            'type' => 'required|in:DINE_IN,TAKE_AWAY,GOFOOD,GRABFOOD,SHOPPEFOOD',
            'status' => 'nullable|in:PROCESS,READY',
            'table_number' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.menu_id' => 'required|exists:menus,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.options' => 'nullable|array',
            'items.*.options.*.variant_id' => 'required|exists:variants,id',
            'items.*.options.*.variant_option_id' => 'required|exists:variant_options,id',
            'items.*.note' => 'nullable|string|max:500',
        ]);

        try {
            $transaction = $this->transactions->process($validated, true);

            return response()->json([
                'message' => 'Redeem processed successfully',
                'data' => $transaction,
            ], 201);
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            return response()->json([
                'message' => 'Failed to process redeem',
                'error' => $th->getMessage(),
            ], 500);
        }
    }
}
