<?php

namespace App\Services;

use App\Support\NotificationSettings;
use Illuminate\Support\Facades\Log;

class WhatsAppNotifier
{
    public function __construct(private WahaClient $waha) {}

    public function sendToSetting(string $key, string $text): void
    {
        $this->sendToChatIds(NotificationSettings::chatIds($key), $text);
    }

    public function sendToChatIds(array $chatIds, string $text): void
    {
        foreach (array_unique($chatIds) as $chatId) {
            try {
                $result = $this->waha->sendText($chatId, $text);
                if (!($result['ok'] ?? false)) {
                    Log::warning("Gagal kirim notifikasi WA ke {$chatId}: " . ($result['error'] ?? 'unknown'));
                }
            } catch (\Throwable $th) {
                Log::warning("Gagal kirim notifikasi WA ke {$chatId}: " . $th->getMessage());
            }
        }
    }
}
