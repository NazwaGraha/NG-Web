<?php

namespace App\Services\NgpAgent;

use App\Models\Article;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;

class EeatAntiSpamGuardrailService
{
    public const DEFAULT_WEEKLY_QUOTA = 3;

    /**
     * Format minggu berjalan: YYYY-WW (ISO-8601 week).
     */
    public function currentQuotaWeek(): string
    {
        return now('Asia/Jakarta')->format('o-W');
    }

    /**
     * Batas aman publikasi per minggu (default 3 artikel/minggu untuk mencegah Google Scaled Content Abuse).
     * Prioritas: pengaturan admin di site_settings -> config('ngp_agent.weekly_publish_limit') / NGP_WEEKLY_PUBLISH_LIMIT -> default 3.
     */
    public function weeklyQuotaLimit(): int
    {
        try {
            if (Schema::hasTable('site_settings')) {
                $val = SiteSetting::where('key', 'ngp_agent_weekly_quota_limit')->value('value');
                if ($val !== null && is_numeric($val)) {
                    return max(1, min(14, (int) $val));
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }

        $envLimit = (int) config('ngp_agent.weekly_publish_limit', self::DEFAULT_WEEKLY_QUOTA);

        return max(1, min(14, $envLimit > 0 ? $envLimit : self::DEFAULT_WEEKLY_QUOTA));
    }

    /**
     * Hitung jumlah artikel yang sudah diterbitkan pada minggu berjalan.
     */
    public function publishedCountThisWeek(): int
    {
        if (! Schema::hasTable('articles')) {
            return 0;
        }

        $week = $this->currentQuotaWeek();
        $weekStart = now('Asia/Jakarta')->startOfWeek();

        return Article::where('is_published', true)
            ->where(function ($q) use ($week, $weekStart) {
                if (Schema::hasColumn('articles', 'published_quota_week')) {
                    $q->where('published_quota_week', $week)
                        ->orWhere('published_at', '>=', $weekStart);
                } else {
                    $q->where('published_at', '>=', $weekStart);
                }
            })
            ->count();
    }

    /**
     * Status kuota mingguan beserta peringatan anti-spam untuk dashboard admin.
     */
    public function getWeeklyQuotaStatus(): array
    {
        $used = $this->publishedCountThisWeek();
        $limit = $this->weeklyQuotaLimit();
        $reached = $used >= $limit;

        return [
            'week' => $this->currentQuotaWeek(),
            'used' => $used,
            'limit' => $limit,
            'label' => "{$used}/{$limit} Artikel Minggu Ini",
            'warning_active' => $reached,
            'warning_message' => $reached
                ? "Peringatan Anti-Spam (Google Scaled Content Abuse): Kuota aman publikasi minggu ini ({$used}/{$limit}) telah tercapai. Disarankan menjadwalkan artikel berikutnya untuk minggu depan."
                : null,
        ];
    }

    /**
     * Post-Generation Anti-Stuffing Linter (V2):
     * Menghitung jumlah kemunculan persis focus_keyword (case-insensitive) pada judul + isi artikel.
     * Jika muncul > 6 kali, tandai keyword_stuffing_warning = true agar direvisi sebelum publikasi.
     */
    public function lintKeywordStuffing(string $title, string $contentHtml, string $focusKeyword): array
    {
        $kw = trim(preg_replace('/\s+/', ' ', strip_tags($focusKeyword)));
        if ($kw === '') {
            return [
                'count' => 0,
                'warning' => false,
                'max_recommended' => 5,
                'threshold' => 6,
            ];
        }

        // Hapus blok CTA injeksi agar hitungan fokus pada teks editorial artikel + judul H1
        $cleanHtml = preg_replace('/<div[^>]*data-ngp-cro-cta="[^"]*"[^>]*>.*?<\/div>/is', ' ', $contentHtml) ?? $contentHtml;
        $plainText = trim(preg_replace('/\s+/', ' ', $title.' '.strip_tags($cleanHtml)));
        $pattern = '/(?<!\p{L})'.preg_quote($kw, '/').'(?!\p{L})/iu';
        $count = (int) preg_match_all($pattern, $plainText);

        return [
            'count' => $count,
            'warning' => $count > 6,
            'max_recommended' => 5,
            'threshold' => 6,
        ];
    }

    /**
     * Hitung Skor E-E-A-T internal (0-100) berdasarkan sinyal kualitas terverifikasi.
     */
    public function calculateEeatScore(array $data): int
    {
        $score = 0;
        $wordCount = (int) ($data['word_count'] ?? 0);
        if ($wordCount >= 2500) {
            $score += 25;
        } elseif ($wordCount >= 1500) {
            $score += 15;
        }

        // Direct Answer TL;DR 45-60 kata
        $tldrWords = str_word_count(strip_tags((string) ($data['ai_tldr_summary'] ?? '')));
        if ($tldrWords >= 40 && $tldrWords <= 65) {
            $score += 15;
        } elseif ($tldrWords > 0) {
            $score += 8;
        }

        // Schema JSON-LD valid
        $schemaRaw = (string) ($data['schema_json_ld'] ?? '');
        if ($schemaRaw !== '' && json_decode($schemaRaw, true) !== null) {
            $score += 15;
        }

        // FAQ terstruktur >= 3
        $faqs = is_array($data['faqs'] ?? null) ? $data['faqs'] : [];
        if (count($faqs) >= 3) {
            $score += 15;
        }

        // Referensi sumber terpercaya
        $refs = is_array($data['references'] ?? null) ? $data['references'] : [];
        if (count($refs) >= 2) {
            $score += 15;
        }

        // Identitas bisnis & CTA WA konversi
        if (! empty($data['cta_whatsapp_text'])) {
            $score += 15;
        }

        // Penalti jika terdeteksi keyword stuffing (> 6 exact-match)
        if (! empty($data['keyword_stuffing_warning'])) {
            $score = max(0, $score - 10);
        }

        return min(100, $score);
    }
}
