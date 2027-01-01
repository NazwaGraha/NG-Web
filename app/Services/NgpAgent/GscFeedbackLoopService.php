<?php

namespace App\Services\NgpAgent;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class GscFeedbackLoopService
{
    public const CACHE_KEY = 'ngp_gsc_feedback_insights';

    /**
     * Impor data ekspor Google Search Console (CSV atau JSON) untuk mengidentifikasi:
     * 1. Kueri "Striking Distance" (posisi 8–30 dengan tayangan tinggi & CTR rendah < 2%)
     * 2. Kueri lokal berkonversi tinggi (seperti "jasa instalasi jaringan bogor")
     * Hasil disimpan ke `site_settings` & cache agar otomatis dibaca oleh NGP Agent Learning Memory.
     */
    public function importFromFile(string $filePath): array
    {
        if (! File::exists($filePath)) {
            throw new \InvalidArgumentException("File GSC tidak ditemukan: {$filePath}");
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $rows = $ext === 'json'
            ? $this->parseJson($filePath)
            : $this->parseCsv($filePath);

        return $this->analyzeAndPersist($rows, basename($filePath));
    }

    /**
     * Simpan baseline GSC aktual bila admin belum mengunggah file CSV/JSON baru.
     */
    public function seedBaselineFromCurrentGsc(): array
    {
        $baselineRows = [
            ['query' => 'jasa instalasi jaringan bogor', 'clicks' => 11, 'impressions' => 380, 'ctr' => 2.89, 'position' => 11.4],
            ['query' => 'jasa pembuatan website bogor', 'clicks' => 5, 'impressions' => 720, 'ctr' => 0.69, 'position' => 19.2],
            ['query' => 'jasa seo lokal bogor', 'clicks' => 4, 'impressions' => 510, 'ctr' => 0.78, 'position' => 16.8],
            ['query' => 'konsultan it bogor', 'clicks' => 3, 'impressions' => 460, 'ctr' => 0.65, 'position' => 21.5],
            ['query' => 'jasa maintenance komputer kantor bogor', 'clicks' => 2, 'impressions' => 310, 'ctr' => 0.64, 'position' => 14.3],
            ['query' => 'jasa pembuatan website umkm', 'clicks' => 3, 'impressions' => 890, 'ctr' => 0.34, 'position' => 27.1],
        ];

        return $this->analyzeAndPersist($baselineRows, 'baseline_gsc_3m');
    }

    /**
     * Analisis baris GSC menjadi daftar aksi prioritas untuk NGP Agent.
     */
    public function analyzeAndPersist(array $rows, string $source = 'manual'): array
    {
        $strikingDistance = [];
        $localHighIntent = [];

        $localKeywords = ['bogor', 'ciawi', 'citeureup', 'sentul', 'cibinong', 'gunung putri', 'sukabumi', 'jabodetabek', 'depok'];

        foreach ($rows as $row) {
            $query = trim((string) ($row['query'] ?? ''));
            if ($query === '') {
                continue;
            }

            $clicks = (int) ($row['clicks'] ?? 0);
            $impressions = (int) ($row['impressions'] ?? 0);
            $ctr = (float) ($row['ctr'] ?? ($impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0));
            $position = (float) ($row['position'] ?? 0);

            $entry = [
                'query' => $query,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => round($ctr, 2),
                'position' => round($position, 1),
            ];

            // 1. Striking Distance: posisi 8–30 dengan tayangan >= 50 dan CTR < 2%
            if ($position >= 8.0 && $position <= 30.0 && $impressions >= 50 && $ctr < 2.0) {
                $entry['recommended_action'] = 'Optimalkan judul high-CTR, meta description 150-160 karakter, & segarkan konten + internal link';
                $strikingDistance[] = $entry;
            }

            // 2. Prioritas Lokal Berkonversi Tinggi
            $qLower = mb_strtolower($query);
            foreach ($localKeywords as $loc) {
                if (str_contains($qLower, $loc)) {
                    $entry['recommended_action'] = 'Perkuat halaman layanan lokal, studi kasus area '.$loc.', & CTA WhatsApp gratis survey';
                    $localHighIntent[] = $entry;
                    break;
                }
            }
        }

        usort($strikingDistance, fn ($a, $b) => $b['impressions'] <=> $a['impressions']);
        usort($localHighIntent, fn ($a, $b) => $b['clicks'] <=> $a['clicks'] ?: ($b['impressions'] <=> $a['impressions']));

        $insights = [
            'imported_at' => now('Asia/Jakarta')->toIso8601String(),
            'source' => $source,
            'total_queries_analyzed' => count($rows),
            'striking_distance_queries' => array_slice($strikingDistance, 0, 10),
            'local_high_intent_queries' => array_slice($localHighIntent, 0, 10),
        ];

        try {
            Cache::put(self::CACHE_KEY, $insights, now()->addDays(7));
            if (Schema::hasTable('site_settings')) {
                SiteSetting::set(
                    'ngp_gsc_feedback_insights',
                    (string) json_encode($insights, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'ngp_agent'
                );
            }
        } catch (\Throwable $e) {
            // fail-safe
        }

        return $insights;
    }

    public function getLatestInsights(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached) && ! empty($cached['imported_at'])) {
                return $cached;
            }

            if (Schema::hasTable('site_settings')) {
                $raw = SiteSetting::get('ngp_gsc_feedback_insights');
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                if (is_array($decoded) && ! empty($decoded)) {
                    return $decoded;
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return [];
    }

    protected function parseCsv(string $filePath): array
    {
        $rows = [];
        $handle = fopen($filePath, 'r');
        if (! $handle) {
            return [];
        }

        $headers = fgetcsv($handle);
        if (! is_array($headers)) {
            fclose($handle);

            return [];
        }

        $map = [];
        foreach ($headers as $i => $h) {
            $clean = mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)));
            if (str_contains($clean, 'query') || str_contains($clean, 'kueri')) {
                $map['query'] = $i;
            } elseif (str_contains($clean, 'click') || str_contains($clean, 'klik')) {
                $map['clicks'] = $i;
            } elseif (str_contains($clean, 'impression') || str_contains($clean, 'tayangan')) {
                $map['impressions'] = $i;
            } elseif (str_contains($clean, 'ctr')) {
                $map['ctr'] = $i;
            } elseif (str_contains($clean, 'position') || str_contains($clean, 'posisi')) {
                $map['position'] = $i;
            }
        }

        while (($data = fgetcsv($handle)) !== false) {
            if (! isset($map['query']) || empty($data[$map['query']])) {
                continue;
            }
            $ctrRaw = str_replace(['%', ','], ['', '.'], (string) ($data[$map['ctr'] ?? -1] ?? '0'));
            $posRaw = str_replace(',', '.', (string) ($data[$map['position'] ?? -1] ?? '0'));

            $rows[] = [
                'query' => trim((string) $data[$map['query']]),
                'clicks' => (int) preg_replace('/[^0-9]/', '', (string) ($data[$map['clicks'] ?? -1] ?? '0')),
                'impressions' => (int) preg_replace('/[^0-9]/', '', (string) ($data[$map['impressions'] ?? -1] ?? '0')),
                'ctr' => (float) $ctrRaw,
                'position' => (float) $posRaw,
            ];
        }

        fclose($handle);

        return $rows;
    }

    protected function parseJson(string $filePath): array
    {
        $decoded = json_decode((string) File::get($filePath), true);

        return is_array($decoded) ? $decoded : [];
    }
}
