<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\CashDrawerService;
use App\Services\TransactionService;
use App\Services\WahaClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RedeemController extends Controller
{
    public function __construct(
        private TransactionService $transactions,
        private CashDrawerService $drawers,
        private WahaClient $waha,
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
            $this->notifyRedeem($transaction);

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

    private function notifyRedeem(Transaction $transaction): void
    {
        try {
            $chatIds = array_values(array_filter(array_map(
                'trim',
                explode(',', (string) config('services.waha.chat_id'))
            )));
            if (empty($chatIds)) {
                return;
            }

            $transaction->loadMissing(['details.menu', 'details.variants.variantOption.variant', 'user']);
            $lines = [
                '*REDEEM*',
                'Order: ' . $transaction->order_id,
                'Waktu: ' . ($transaction->paid_at ?? $transaction->created_at)?->format('d/m/Y H:i'),
                'Customer: ' . ($transaction->customer_name ?: '-'),
                'Tipe: ' . ($transaction->type === 'DINE_IN' ? 'Dine In' : 'Take Away'),
                'Meja: ' . ($transaction->table_number ?: '-'),
                'Kasir: ' . ($transaction->user?->name ?? '-'),
                'Item:',
            ];

            foreach ($transaction->details as $detail) {
                $line = '- ' . (int) $detail->quantity . 'x ' . ($detail->menu?->name ?? 'Menu');
                $variants = $detail->variants
                    ->map(fn ($variant) => $variant->variantOption?->name)
                    ->filter()
                    ->values();
                if ($variants->isNotEmpty()) {
                    $line .= ' (' . $variants->implode(', ') . ')';
                }
                if (!empty($detail->note)) {
                    $line .= ' [Catatan: ' . $detail->note . ']';
                }
                $lines[] = $line;
            }

            $text = implode("\n", $lines);
            foreach ($chatIds as $chatId) {
                $result = $this->waha->sendText($chatId, $text);
                if (!$result['ok']) {
                    Log::warning("Gagal kirim notif redeem ke {$chatId}: " . ($result['error'] ?? 'unknown'));
                }
            }
        } catch (\Throwable $th) {
            Log::warning('Gagal kirim notif redeem: ' . $th->getMessage());
        }
    }
}
