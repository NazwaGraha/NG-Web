<?php

namespace App\Services\NgpAgent;

use App\Models\Article;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ContentMaintainerService
{
    public const CACHE_KEY = 'ngp_agent_content_maintenance_report';

    /**
     * Divisi 4 — Content Maintainer & CRO Auditor:
     * Mengaudit seluruh artikel terbit (terutama yang berusia >= 60-90 hari atau performanya menurun)
     * untuk memberikan rekomendasi penyegaran judul, meta tag, internal link, dan CTA WhatsApp.
     */
    public function auditPublishedArticles(int $staleDays = 60, int $criticalDays = 90): array
    {
        $report = [
            'audited_at' => now('Asia/Jakarta')->toIso8601String(),
            'total_published' => 0,
            'needs_maintenance_count' => 0,
            'high_priority_count' => 0,
            'items' => [],
        ];

        try {
            if (! Schema::hasTable('articles')) {
                return $report;
            }

            $articles = Article::published()
                ->orderBy('updated_at')
                ->get();

            $report['total_published'] = $articles->count();
            $items = [];

            foreach ($articles as $article) {
                $referenceDate = $article->updated_at ?? $article->published_at ?? $article->created_at;
                $ageDays = $referenceDate ? (int) $referenceDate->diffInDays(now()) : 0;

                $reasons = [];
                $recommendations = [];
                $priorityScore = 0;

                if ($ageDays >= $criticalDays) {
                    $reasons[] = "Artikel belum diperbarui selama {$ageDays} hari (> {$criticalDays} hari)";
                    $recommendations[] = 'Segarkan judul, data terbaru, dan tambahkan update tahun berjalan.';
                    $priorityScore += 45;
                } elseif ($ageDays >= $staleDays) {
                    $reasons[] = "Artikel berusia {$ageDays} hari (>= {$staleDays} hari)";
                    $recommendations[] = 'Evaluasi relevansi isi, meta description, dan internal link baru.';
                    $priorityScore += 25;
                }

                $waClicks = (int) ($article->wa_clicks_count ?? 0);
                if ($ageDays >= 30 && $waClicks === 0) {
                    $reasons[] = 'Belum menghasilkan klik WhatsApp (0 klik WA)';
                    $recommendations[] = 'Perkuat penawaran CTA WhatsApp di tengah & akhir artikel.';
                    $priorityScore += 25;
                }

                $metaTitleLen = mb_strlen(trim((string) ($article->meta_title ?? '')));
                if ($metaTitleLen === 0 || $metaTitleLen > 65) {
                    $reasons[] = $metaTitleLen === 0
                        ? 'Meta Title masih kosong'
                        : "Meta Title terlalu panjang ({$metaTitleLen} > 65 karakter)";
                    $recommendations[] = 'Rapikan Meta Title maksimal 65 karakter dengan focus keyword.';
                    $priorityScore += 15;
                }

                $metaDescLen = mb_strlen(trim((string) ($article->meta_description ?? '')));
                if ($metaDescLen < 150 || $metaDescLen > 160) {
                    $reasons[] = "Meta Description ({$metaDescLen} karakter) di luar standar 150-160 karakter";
                    $recommendations[] = 'Optimalkan Meta Description 150-160 karakter berorientasi CTR.';
                    $priorityScore += 15;
                }

                $contentHtml = (string) ($article->content ?? '');
                if ($contentHtml !== '' && ! str_contains($contentHtml, 'wa.me/')) {
                    $reasons[] = 'Belum memiliki tombol CTA WhatsApp di dalam isi artikel';
                    $recommendations[] = 'Sisipkan blok CTA WhatsApp dengan pesan pra-isi kontekstual.';
                    $priorityScore += 20;
                }

                if ($contentHtml !== '' && ! preg_match('/href=["\']https?:\/\/nazwagraha\.com\/|href=["\']\/[a-z0-9\-]+/i', $contentHtml)) {
                    $reasons[] = 'Belum memiliki internal link ke halaman layanan / artikel pilar';
                    $recommendations[] = 'Tambahkan 2-3 internal link kontekstual ke layanan terkait.';
                    $priorityScore += 15;
                }

                $eeatScore = (int) ($article->eeat_score ?? 0);
                if ($eeatScore > 0 && $eeatScore < 75) {
                    $reasons[] = "Skor E-E-A-T rendah ({$eeatScore}/100)";
                    $recommendations[] = 'Lengkapi TL;DR, FAQ spesifik, dan bukti teknis layanan.';
                    $priorityScore += 15;
                }

                if (! empty($reasons)) {
                    $priority = $priorityScore >= 50 ? 'HIGH' : ($priorityScore >= 25 ? 'MEDIUM' : 'LOW');
                    if ($priority === 'HIGH') {
                        $report['high_priority_count']++;
                    }

                    $items[] = [
                        'id' => $article->id,
                        'title' => $article->title,
                        'slug' => $article->slug,
                        'category' => $article->category ?: 'UMUM',
                        'age_days' => $ageDays,
                        'wa_clicks_count' => $waClicks,
                        'eeat_score' => $eeatScore,
                        'priority' => $priority,
                        'priority_score' => $priorityScore,
                        'reasons' => $reasons,
                        'recommendations' => array_values(array_unique($recommendations)),
                        'updated_at' => $referenceDate ? $referenceDate->format('d M Y') : '-',
                    ];
                }
            }

            usort($items, fn (array $a, array $b) => $b['priority_score'] <=> $a['priority_score']);

            $report['needs_maintenance_count'] = count($items);
            $report['items'] = array_slice($items, 0, 20);

            Cache::put(self::CACHE_KEY, $report, now()->addHours(12));

            if (Schema::hasTable('site_settings')) {
                SiteSetting::set(
                    'ngp_content_maintenance_report',
                    (string) json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'ngp_agent'
                );
            }
        } catch (\Throwable $e) {
            // fail-safe
        }

        return $report;
    }

    /**
     * Ambil laporan pemeliharaan konten terbaru (atau jalankan audit cepat bila cache kosong).
     */
    public function getLatestReport(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached) && ! empty($cached['audited_at'])) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // fallback
        }

        return $this->auditPublishedArticles();
    }
}
