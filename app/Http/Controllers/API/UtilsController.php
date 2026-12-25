<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\BahanBaku;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UtilsController extends Controller
{
    public function tes()
    {
        $bahan = BahanBaku::where('per_unit', '!=', 0)->get();
        $textMassage = "Stok Bahan Baku yang hampir habis:\n\n";
        $apiKey = config('services.waha.api_key');
        $number = config('services.waha.chat_id');
        $baseUrl = rtrim(config('services.waha.base_url'), '/');
        try {
            Http::withHeaders([
                'X-Api-Key' => $apiKey,
            ])->post(
                "{$baseUrl}/api/startTyping",
                [
                    'chatId' => $number,
                    'session' => 'default',
                ]
            );
            Log::info('Memulai mengetik pesan stok bahan baku hampir habis.');
        } catch (\Throwable $th) {
            Log::error('Gagal memulai mengetik pesan stok bahan baku hampir habis: ' . $th->getMessage());
        }
        foreach ($bahan as $item) {
            $alertStock =  $item->per_unit;
            if (str_contains($item->name, 'JNC')) {
                $alertStock =  $item->per_unit * 2;
            }

            if (str_contains($item->kode, 'UHT')) {
                $alertStock =  $item->per_unit * 24;
            }
            if ($alertStock >= $item->stock) {
                $textMassage .= "- " . $item->name . " (Stok: " . $item->stock . ")\n";
            }
        }
        if (strlen($textMassage) > strlen("Stok Bahan Baku yang hampir habis:\n\n")) {

            try {
                Http::withHeaders([
                    'X-Api-Key' => $apiKey,
                ])->post(
                    "{$baseUrl}/api/sendText",
                    [
                        'chatId' => $number,
                        'text' => $textMassage,
                        'session' => 'default',
                    ]
                );
                Log::info('Stok bahan baku hampir habis, pesan telah dikirim.');
            } catch (\Throwable $th) {
                Log::error('Gagal mengirim pesan stok bahan baku hampir habis: ' . $th->getMessage());
            }
        }
        return 0;
    }
}
