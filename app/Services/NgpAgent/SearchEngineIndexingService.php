<?php

namespace App\Services\NgpAgent;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SearchEngineIndexingService
{
    public function getIndexNowKey(): string
    {
        return trim((string) config('ngp_agent.indexnow_key', env('INDEXNOW_KEY', '')));
    }

    public function isConfigured(): bool
    {
        return $this->getIndexNowKey() !== '';
    }

    public function keyVerificationUrl(): ?string
    {
        $key = $this->getIndexNowKey();

        return $key !== '' ? url('/'.$key.'.txt') : null;
    }

    /**
     * Kirim ping otomatis ke IndexNow API (Bing, Copilot, Yandex, & AI crawlers)
     * saat artikel berubah status menjadi published.
     */
    public function pingUrl(string $articleUrl): array
    {
        $key = $this->getIndexNowKey();
        if ($key === '') {
            return [
                'sent' => false,
                'status' => null,
                'message' => 'INDEXNOW_KEY belum dikonfigurasi di .env.',
            ];
        }

        $host = parse_url($articleUrl, PHP_URL_HOST) ?: parse_url(url('/'), PHP_URL_HOST) ?: 'nazwagraha.com';

        try {
            $response = Http::timeout(15)->post('https://api.indexnow.org/indexnow', [
                'host' => $host,
                'key' => $key,
                'keyLocation' => url('/'.$key.'.txt'),
                'urlList' => [$articleUrl],
            ]);

            $ok = $response->successful() || in_array($response->status(), [200, 202], true);

            Log::info('IndexNow ping executed', [
                'url' => $articleUrl,
                'status' => $response->status(),
                'ok' => $ok,
            ]);

            return [
                'sent' => $ok,
                'status' => $response->status(),
                'message' => $ok
                    ? "IndexNow ping berhasil dikirim (HTTP {$response->status()})."
                    : "IndexNow merespons HTTP {$response->status()}.",
            ];
        } catch (\Throwable $e) {
            Log::warning('IndexNow ping gagal: '.$e->getMessage());

            return [
                'sent' => false,
                'status' => null,
                'message' => 'Gagal mengirim ping IndexNow: '.$e->getMessage(),
            ];
        }
    }
}
