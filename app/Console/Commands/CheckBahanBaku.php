<?php

namespace App\Console\Commands;

use App\Models\BahanBaku;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

class CheckBahanBaku extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:check-bahan-baku';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kirim notifikasi WhatsApp untuk stok bahan baku yang hampir habis';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $chatIds = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) config('services.waha.chat_id'))
        )));

        if (empty($chatIds)) {
            $this->warn('WAHA_CHAT_ID belum diatur.');
            return 0;
        }

        $bahan = BahanBaku::where('per_unit', '!=', 0)->get();
        $alerts = [];
        foreach ($bahan as $item) {
            $alertStock = (float) $item->per_unit;
            if (str_contains($item->name, 'JNC')) {
                $alertStock = (float) $item->per_unit * 2;
            }
            if (str_contains($item->kode, 'UHT')) {
                $alertStock = (float) $item->per_unit * 24;
            }

            if ($alertStock >= (float) $item->stock) {
                $alerts[] = [
                    'name' => $item->name,
                    'stock' => (float) $item->stock,
                    'unit' => $item->satuan ?: '',
                    'alert' => $alertStock,
                ];
            }
        }

        if (empty($alerts)) {
            Log::info('Tidak ada stok bahan baku yang hampir habis.');
            return 0;
        }

        usort($alerts, function (array $a, array $b): int {
            return ($a['stock'] <=> $b['stock']) ?: strcmp($a['name'], $b['name']);
        });

        $formatQty = function (float $value): string {
            $formatted = number_format($value, 3, ',', '.');
            return rtrim(rtrim($formatted, '0'), ',');
        };

        $textMessage = "Stok Bahan Baku yang hampir habis (urut dari paling sedikit):\n\n";
        foreach ($alerts as $index => $alert) {
            $unit = $alert['unit'] !== '' ? ' ' . $alert['unit'] : '';
            $textMessage .= ($index + 1) . '. ' . $alert['name']
                . ' — sisa ' . $formatQty($alert['stock']) . $unit
                . ' (batas ' . $formatQty($alert['alert']) . $unit . ")\n";
        }

        $apiKey = config('services.waha.api_key');
        $baseUrl = rtrim((string) config('services.waha.base_url'), '/');

        foreach ($chatIds as $number) {
            try {
                Http::withHeaders(['X-Api-Key' => $apiKey])->post(
                    "{$baseUrl}/api/startTyping",
                    [
                        'chatId' => $number,
                        'session' => 'default',
                    ]
                );
            } catch (\Throwable $th) {
                Log::error('Gagal memulai mengetik pesan stok bahan baku hampir habis: ' . $th->getMessage());
            }

            Sleep::sleep(5);

            try {
                Http::withHeaders(['X-Api-Key' => $apiKey])->post(
                    "{$baseUrl}/api/stopTyping",
                    [
                        'chatId' => $number,
                        'session' => 'default',
                    ]
                );
            } catch (\Throwable $th) {
                Log::error('Gagal menghentikan mengetik pesan stok bahan baku hampir habis: ' . $th->getMessage());
            }

            Sleep::sleep(2);

            try {
                Http::withHeaders(['X-Api-Key' => $apiKey])->post(
                    "{$baseUrl}/api/sendText",
                    [
                        'chatId' => $number,
                        'text' => $textMessage,
                        'session' => 'default',
                    ]
                );
                Log::info("Stok bahan baku hampir habis, pesan telah dikirim ke {$number}.");
            } catch (\Throwable $th) {
                Log::error("Gagal mengirim pesan stok bahan baku hampir habis ke {$number}: " . $th->getMessage());
            }
        }

        return 0;
    }
}
