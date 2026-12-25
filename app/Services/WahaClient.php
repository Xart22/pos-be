<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class WahaClient
{
    public function sessionName(): string
    {
        return (string) (config('services.waha.session') ?: 'default');
    }

    public function status(): array
    {
        $session = $this->sessionName();

        try {
            $response = Http::withHeaders($this->headers())
                ->acceptJson()
                ->timeout(10)
                ->get($this->baseUrl() . '/api/sessions/' . rawurlencode($session));

            if ($response->status() === 404) {
                return $this->payload('STOPPED', $session);
            }
            if (!$response->successful()) {
                return $this->payload('UNREACHABLE', $session, 'WAHA HTTP ' . $response->status());
            }

            $data = $response->json() ?: [];
            return $this->payload(
                strtoupper((string) ($data['status'] ?? 'UNKNOWN')),
                (string) ($data['name'] ?? $session),
                null,
                $data['me'] ?? null
            );
        } catch (\Throwable $e) {
            return $this->payload('UNREACHABLE', $session, $e->getMessage());
        }
    }

    public function start(): array
    {
        try {
            $response = Http::withHeaders($this->headers())
                ->acceptJson()
                ->timeout(15)
                ->post($this->baseUrl() . '/api/sessions/start', [
                    'name' => $this->sessionName(),
                ]);

            if (!$response->successful()) {
                return $this->payload('UNREACHABLE', $this->sessionName(), 'WAHA HTTP ' . $response->status());
            }

            return $this->status();
        } catch (\Throwable $e) {
            return $this->payload('UNREACHABLE', $this->sessionName(), $e->getMessage());
        }
    }

    public function qr(): array
    {
        $session = $this->sessionName();
        try {
            $response = Http::withHeaders(array_merge($this->headers(), ['Accept' => 'image/png']))
                ->timeout(20)
                ->get($this->baseUrl() . '/api/' . rawurlencode($session) . '/auth/qr', [
                    'format' => 'image',
                ]);

            if (!$response->successful()) {
                return ['ok' => false, 'error' => 'WAHA HTTP ' . $response->status()];
            }

            $contentType = (string) $response->header('Content-Type');
            if (!str_contains(strtolower($contentType), 'image')) {
                return ['ok' => false, 'error' => 'QR belum tersedia. Pastikan sesi berstatus SCAN_QR_CODE.'];
            }

            return ['ok' => true, 'body' => $response->body(), 'content_type' => $contentType];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function logout(): array
    {
        $session = $this->sessionName();
        try {
            $response = Http::withHeaders($this->headers())
                ->acceptJson()
                ->timeout(15)
                ->post($this->baseUrl() . '/api/sessions/' . rawurlencode($session) . '/logout');

            if ($response->status() === 404) {
                $response = Http::withHeaders($this->headers())
                    ->acceptJson()
                    ->timeout(15)
                    ->post($this->baseUrl() . '/api/sessions/logout', [
                        'name' => $session,
                    ]);
            }

            if (!$response->successful() && $response->status() !== 404) {
                return ['ok' => false, 'error' => 'WAHA HTTP ' . $response->status()];
            }

            return ['ok' => true];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function payload(string $status, string $session, ?string $error = null, $me = null): array
    {
        return [
            'status' => $status,
            'name' => $session,
            'connected' => $status === 'WORKING',
            'me' => $me,
            'error' => $error,
        ];
    }

    private function headers(): array
    {
        return ['X-Api-Key' => (string) config('services.waha.api_key')];
    }

    private function baseUrl(): string
    {
        $baseUrl = rtrim((string) config('services.waha.base_url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('WAHA_URL belum diatur.');
        }

        return $baseUrl;
    }
}
