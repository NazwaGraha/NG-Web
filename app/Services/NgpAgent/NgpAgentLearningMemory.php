<?php

namespace App\Services\NgpAgent;

use App\Models\Article;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;

class NgpAgentLearningMemory
{
    /**
     * Auto-Update Learning Memory setiap kali draf dibuat atau artikel dipublikasikan:
     * Menyimpan daftar artikel pilar terbaru, kategori terakhir (untuk rotasi 2 hari),
     * ringkasan focus_keyword & internal link aktif, serta performa klik WA tertinggi.
     */
    public function recordCycleSnapshot(Article $article, string $event = 'draft_created'): array
    {
        $snapshot = [
            'last_event' => $event,
            'last_article_id' => $article->id,
            'last_category_used' => $article->category,
            'last_focus_keyword' => $article->focus_keyword,
            'updated_at' => now('Asia/Jakarta')->toIso8601String(),
            'pillar_articles' => [],
            'top_wa_converting' => [],
        ];

        try {
            if (Schema::hasTable('articles')) {
                $pillars = Article::published()
                    ->orderByDesc('published_at')
                    ->take(10)
                    ->get(['id', 'title', 'slug', 'category', 'focus_keyword', 'wa_clicks_count']);

                $snapshot['pillar_articles'] = $pillars->map(fn ($p) => [
                    'id' => $p->id,
                    'title' => $p->title,
                    'url' => '/'.$p->slug,
                    'category' => $p->category,
                    'focus_keyword' => $p->focus_keyword,
                    'wa_clicks_count' => (int) ($p->wa_clicks_count ?? 0),
                ])->values()->all();

                if (Schema::hasColumn('articles', 'wa_clicks_count')) {
                    $topConverting = Article::published()
                        ->where('wa_clicks_count', '>', 0)
                        ->orderByDesc('wa_clicks_count')
                        ->take(5)
                        ->get(['category', 'focus_keyword', 'title', 'wa_clicks_count']);

                    $snapshot['top_wa_converting'] = $topConverting->map(fn ($t) => [
                        'category' => $t->category,
                        'focus_keyword' => $t->focus_keyword,
                        'title' => $t->title,
                        'wa_clicks_count' => (int) $t->wa_clicks_count,
                    ])->values()->all();
                }
            }

            if (Schema::hasTable('site_settings')) {
                SiteSetting::set(
                    'ngp_agent_learning_memory',
                    (string) json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'ngp_agent'
                );
            }
        } catch (\Throwable $e) {
            // fail-safe
        }

        return $snapshot;
    }

    /**
     * Bangun blok memori pembelajaran otomatis dari riwayat artikel terbit, performa klik WA,
     * dan hasil audit QC sebelumnya agar NGP Agent semakin hari semakin pintar dan berorientasi konversi.
     */
    public function buildPromptMemory(string $category): string
    {
        try {
            if (! Schema::hasTable('articles')) {
                return '';
            }

            $recentPublished = Article::published()
                ->orderByDesc('published_at')
                ->take(8)
                ->get(['title', 'slug', 'category', 'focus_keyword']);

            $topWaArticles = Schema::hasColumn('articles', 'wa_clicks_count')
                ? Article::published()
                    ->where('wa_clicks_count', '>', 0)
                    ->orderByDesc('wa_clicks_count')
                    ->take(5)
                    ->get(['title', 'category', 'focus_keyword', 'wa_clicks_count'])
                : collect();

            $recentQcLessons = [];
            if (Schema::hasColumn('articles', 'quality_report')) {
                $recentAgentArticles = Article::where('generated_by_agent', true)
                    ->orderByDesc('id')
                    ->take(5)
                    ->get(['quality_report']);

                foreach ($recentAgentArticles as $art) {
                    $report = is_array($art->quality_report) ? $art->quality_report : [];
                    foreach (array_merge($report['critical_failures'] ?? [], $report['warnings'] ?? []) as $issue) {
                        if (is_string($issue) && $issue !== '') {
                            $recentQcLessons[] = $issue;
                        }
                    }
                }
            }
            $recentQcLessons = array_slice(array_values(array_unique($recentQcLessons)), 0, 5);

            $lines = ['MEMORI PEMBELAJARAN & KONTEKS KONTEN EXISTING (AGAR SEMAKIN PINTAR & TERHUBUNG):'];

            if ($recentPublished->isNotEmpty()) {
                $lines[] = '- Artikel yang SUDAH TERBIT di nazwagraha.com (JANGAN duplikasi sudut pandang; sisipkan 1-2 tautan internal natural jika relevan):';
                foreach ($recentPublished as $pub) {
                    $lines[] = "  * [{$pub->category}] {$pub->title} (URL: /{$pub->slug} | Keyword: {$pub->focus_keyword})";
                }
            }

            if ($topWaArticles->isNotEmpty()) {
                $lines[] = '- Topik & kata kunci dengan konversi KLIK WHATSAPP tertinggi (prioritaskan gaya persuasif & kedalaman serupa):';
                foreach ($topWaArticles as $top) {
                    $lines[] = "  * [{$top->category}] \"{$top->focus_keyword}\" — {$top->wa_clicks_count} klik WA ({$top->title})";
                }
            }

            if (! empty($recentQcLessons)) {
                $lines[] = '- Catatan evaluasi QC sebelumnya yang WAJIB dihindari pada artikel ini:';
                foreach ($recentQcLessons as $lesson) {
                    $lines[] = "  * {$lesson}";
                }
            } else {
                $lines[] = '- Pertahankan standar kualitas tinggi: kedalaman teknis nyata >= 2.500 kata, struktur heading rapi, bebas klaim palsu, dan fokus konversi konsultasi.';
            }

            return implode("\n", $lines);
        } catch (\Throwable $e) {
            return '';
        }
    }
}
