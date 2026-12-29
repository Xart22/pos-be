<?php

namespace App\Support;

use App\Models\Setting;

class NotificationSettings
{
    public const STOCK = 'notif_stock_numbers';
    public const SHIFT = 'notif_shift_numbers';
    public const CASHBON = 'notif_cashbon_numbers';

    public static function chatIds(string $key): array
    {
        $value = Setting::where('name', $key)->value('value');

        if (blank($value)) {
            if (app()->runningUnitTests()) {
                $value = $key === self::STOCK ? (string) config('services.waha.chat_id') : '';
            } else {
                $value = match ($key) {
                    self::STOCK => (string) config('services.waha.chat_id'),
                    self::SHIFT, self::CASHBON => '6282218902325@c.us',
                    default => '',
                };
            }
        }

        return self::parse((string) $value);
    }

    public static function parse(string $value): array
    {
        $parts = preg_split('/[\n,;]+/', trim($value)) ?: [];
        $ids = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (str_contains($part, '@')) {
                $ids[] = $part;
                continue;
            }

            $digits = preg_replace('/\D+/', '', $part) ?? '';
            if ($digits === '') {
                continue;
            }
            if (str_starts_with($digits, '0')) {
                $digits = '62' . substr($digits, 1);
            } elseif (str_starts_with($digits, '8')) {
                $digits = '62' . $digits;
            }
            $ids[] = $digits . '@c.us';
        }

        return array_values(array_unique($ids));
    }

    public static function normalize(string $value): string
    {
        return implode(',', self::parse($value));
    }

    public static function chatIdForPhone(?string $phone): ?string
    {
        return self::parse((string) $phone)[0] ?? null;
    }
}
