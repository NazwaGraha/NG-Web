<?php

namespace App\Services\NgpAgent;

use App\Models\Article;
use App\Models\NgpAgentKeywordOpportunity;
use App\Models\NgpAgentLog;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class NgpAgentLearningMemory
{
    public const CACHE_KEY = 'ngp_agent_learning_memory_snapshot';

    public function __construct(
        protected ?CompanyKnowledgeBase $knowledgeBase = null
    ) {}

    /**
     * Auto-Upgrade Knowledge & Learning Memory secara menyeluruh:
     * 1. Menyegarkan CompanyKnowledgeBase (layanan aktif & harga asli dari `services` + `service_pages`).
     * 2. Menyinkronkan daftar focus_keyword, slug, category, dan geo_target dari seluruh artikel
     *    (`published` maupun `pending_review`) untuk anti-kanibalisasi & rotasi kategori.
     * 3. Membangun peta internal linking aktif per kategori (URL layanan + artikel pilar terbaru).
     * 4. Menganalisis skor konversi (`wa_clicks_count`) dari `articles` & `ngp_agent_keyword_opportunities`.
     * 5. Mengumpulkan catatan evaluasi/koreksi dari `ngp_agent_logs` & `quality_report` (termasuk
     *    peringatan keyword stuffing / panjang meta) agar agen tidak mengulang kesalahan yang sama.
     */
    public function refreshKnowledge(string $triggerEvent = 'scheduled_refresh', ?Article $triggerArticle = null): array
    {
        $kbService = $this->knowledgeBase ?? app(CompanyKnowledgeBase::class);
        $kbSnapshot = $kbService->refreshKnowledge();

        $snapshot = [
            'last_event' => $triggerEvent,
            'last_article_id' => $triggerArticle?->id,
            'last_category_used' => $triggerArticle?->category,
            'last_focus_keyword' => $triggerArticle?->focus_keyword,
            'refreshed_at' => now('Asia/Jakarta')->toIso8601String(),
            'updated_at' => now('Asia/Jakarta')->toIso8601String(),
            'services_synced' => $kbSnapshot['services_count'] ?? 0,
            'service_pages_synced' => $kbSnapshot['service_pages_count'] ?? 0,
            'tracked_articles_inventory' => [],
            'pillar_articles' => [],
            'internal_link_map' => [],
            'top_wa_converting' => [],
            'top_converting_opportunities' => [],
            'evaluation_lessons' => [],
        ];

        try {
            // 1. Inventaris artikel (published + pending_review / draft) untuk anti-kanibalisasi & rotasi kategori
            if (Schema::hasTable('articles')) {
                $inventoryQuery = Article::query()
                    ->orderByDesc('id')
                    ->take(100);

                $inventoryCols = ['id', 'title', 'slug', 'category', 'focus_keyword', 'geo_target', 'is_published'];
                if (Schema::hasColumn('articles', 'review_status')) {
                    $inventoryCols[] = 'review_status';
                }
                if (Schema::hasColumn('articles', 'wa_clicks_count')) {
                    $inventoryCols[] = 'wa_clicks_count';
                }

                $inventory = $inventoryQuery->get($inventoryCols);

                $snapshot['tracked_articles_inventory'] = $inventory->map(fn ($a) => [
                    'id' => $a->id,
                    'slug' => $a->slug,
                    'category' => $a->category,
                    'focus_keyword' => $a->focus_keyword,
                    'geo_target' => $a->geo_target,
                    'status' => $a->is_published ? 'published' : ($a->review_status ?? 'pending_review'),
                    'wa_clicks_count' => (int) ($a->wa_clicks_count ?? 0),
                ])->values()->all();

                if (empty($snapshot['last_category_used'])) {
                    $lastAgent = Article::query()
                        ->when(Schema::hasColumn('articles', 'generated_by_agent'), fn ($q) => $q->where('generated_by_agent', true))
                        ->orderByDesc('id')
                        ->first(['id', 'category', 'focus_keyword']);
                    if ($lastAgent) {
                        $snapshot['last_article_id'] = $snapshot['last_article_id'] ?? $lastAgent->id;
                        $snapshot['last_category_used'] = $lastAgent->category;
                        $snapshot['last_focus_keyword'] = $snapshot['last_focus_keyword'] ?? $lastAgent->focus_keyword;
                    }
                }

                // 2. Artikel pilar terbaru (published) & Peta Internal Linking aktif per kategori
                $pillars = Article::published()
                    ->orderByDesc('published_at')
                    ->take(15)
                    ->get($inventoryCols);

                $snapshot['pillar_articles'] = $pillars->map(fn ($p) => [
                    'id' => $p->id,
                    'title' => $p->title,
                    'url' => '/'.$p->slug,
                    'category' => $p->category,
                    'focus_keyword' => $p->focus_keyword,
                    'geo_target' => $p->geo_target,
                    'wa_clicks_count' => (int) ($p->wa_clicks_count ?? 0),
                ])->values()->all();

                $linkMap = [
                    'services' => collect($kbSnapshot['verified_service_pages'] ?? [])
                        ->map(fn ($sp) => [
                            'title' => $sp['title'] ?? '',
                            'url' => $sp['url'] ?? '/',
                            'focus_keyword' => $sp['focus_keyword'] ?? '',
                        ])->values()->all(),
                    'by_category' => [],
                ];

                foreach ($pillars as $p) {
                    $catKey = strtoupper(trim((string) ($p->category ?: 'UMUM')));
                    $linkMap['by_category'][$catKey][] = [
                        'title' => $p->title,
                        'url' => '/'.$p->slug,
                        'focus_keyword' => $p->focus_keyword,
                    ];
                }
                $snapshot['internal_link_map'] = $linkMap;

                // 3. Performa konversi klik WA tertinggi dari tabel `articles`
                if (Schema::hasColumn('articles', 'wa_clicks_count')) {
                    $topConverting = Article::published()
                        ->where('wa_clicks_count', '>', 0)
                        ->orderByDesc('wa_clicks_count')
                        ->take(8)
                        ->get(['category', 'focus_keyword', 'geo_target', 'title', 'wa_clicks_count']);

                    $snapshot['top_wa_converting'] = $topConverting->map(fn ($t) => [
                        'category' => $t->category,
                        'focus_keyword' => $t->focus_keyword,
                        'geo_target' => $t->geo_target,
                        'title' => $t->title,
                        'wa_clicks_count' => (int) $t->wa_clicks_count,
                    ])->values()->all();
                }
            }

            // 4. Performa konversi klik WA tertinggi dari `ngp_agent_keyword_opportunities`
            if (
                Schema::hasTable('ngp_agent_keyword_opportunities')
                && Schema::hasColumn('ngp_agent_keyword_opportunities', 'wa_clicks_count')
            ) {
                $topOpps = NgpAgentKeywordOpportunity::query()
                    ->where('wa_clicks_count', '>', 0)
                    ->orderByDesc('wa_clicks_count')
                    ->take(8)
                    ->get(['keyword', 'intent', 'target_location', 'wa_clicks_count']);

                $snapshot['top_converting_opportunities'] = $topOpps->map(fn ($o) => [
                    'keyword' => $o->keyword,
                    'intent' => $o->intent,
                    'target_location' => $o->target_location,
                    'wa_clicks_count' => (int) $o->wa_clicks_count,
                ])->values()->all();
            }

            // 5. Catatan evaluasi & koreksi dari `ngp_agent_logs` + `articles` (QC & keyword stuffing)
            $lessons = [];

            if (Schema::hasTable('articles')) {
                if (Schema::hasColumn('articles', 'keyword_stuffing_warning')) {
                    $stuffedCount = Article::where('keyword_stuffing_warning', true)->count();
                    if ($stuffedCount > 0) {
                        $lessons[] = "Terdeteksi {$stuffedCount} draf sebelumnya dengan keyword stuffing (>6x exact-match): WAJIB batasi exact-match focus_keyword maksimal 4-5x dan gunakan sinonim alami.";
                    }
                }

                if (Schema::hasColumn('articles', 'quality_report')) {
                    $recentAgentArticles = Article::where('generated_by_agent', true)
                        ->orderByDesc('id')
                        ->take(8)
                        ->get(['quality_report']);

                    foreach ($recentAgentArticles as $art) {
                        $report = is_array($art->quality_report) ? $art->quality_report : [];
                        foreach (array_merge($report['critical_failures'] ?? [], $report['warnings'] ?? []) as $issue) {
                            if (is_string($issue) && trim($issue) !== '') {
                                $lessons[] = trim($issue);
                            }
                        }
                    }
                }
            }

            if (Schema::hasTable('ngp_agent_logs')) {
                $recentIssueLogs = NgpAgentLog::query()
                    ->whereIn('status', ['failed', 'needs_review'])
                    ->orderByDesc('id')
                    ->take(10)
                    ->get(['stage', 'status', 'error_message', 'context']);

                foreach ($recentIssueLogs as $log) {
                    if (! empty($log->error_message)) {
                        $lessons[] = "[Log {$log->stage}] ".mb_substr(trim((string) $log->error_message), 0, 140);
                    }
                    $ctx = is_array($log->context) ? $log->context : [];
                    if (! empty($ctx['qc_status']) && $ctx['qc_status'] !== 'PASSED') {
                        $lessons[] = "Audit sebelumnya berstatus {$ctx['qc_status']}: pastikan meta_title <= 65 karakter, meta_description 150-160 karakter, dan panjang artikel >= 2.500 kata.";
                    }
                }
            }

            $snapshot['evaluation_lessons'] = array_slice(array_values(array_unique($lessons)), 0, 8);

            // Simpan snapshot ke Cache & SiteSetting
            Cache::put(self::CACHE_KEY, $snapshot, now()->addHours(12));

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
     * Auto-Update Learning Memory setiap kali draf dibuat atau artikel dipublikasikan.
     */
    public function recordCycleSnapshot(Article $article, string $event = 'draft_created'): array
    {
        return $this->refreshKnowledge($event, $article);
    }

    /**
     * Ambil snapshot terbaru dari cache/database (atau lakukan refresh bila belum tersedia).
     */
    public function getLatestSnapshot(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached) && ! empty($cached['refreshed_at'])) {
                return $cached;
            }

            if (Schema::hasTable('site_settings')) {
                $raw = SiteSetting::get('ngp_agent_learning_memory');
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                if (is_array($decoded) && ! empty($decoded)) {
                    return $decoded;
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }

        return $this->refreshKnowledge('lazy_init');
    }

    /**
     * Bangun blok memori pembelajaran otomatis dari riwayat artikel terbit, performa klik WA,
     * peta internal linking, dan hasil audit QC/logs sebelumnya agar NGP Agent semakin pintar.
     */
    public function buildPromptMemory(string $category): string
    {
        try {
            $snapshot = $this->getLatestSnapshot();
            $pillars = array_slice($snapshot['pillar_articles'] ?? [], 0, 8);
            $topWa = array_slice($snapshot['top_wa_converting'] ?? [], 0, 5);
            $topOpps = array_slice($snapshot['top_converting_opportunities'] ?? [], 0, 5);
            $lessons = array_slice($snapshot['evaluation_lessons'] ?? [], 0, 6);
            $catKey = strtoupper(trim($category));
            $catLinks = array_slice($snapshot['internal_link_map']['by_category'][$catKey] ?? [], 0, 4);

            $lines = ['MEMORI PEMBELAJARAN & AUTO-UPGRADE KNOWLEDGE (AGAR SEMAKIN PINTAR & TERHUBUNG):'];

            if (! empty($pillars)) {
                $lines[] = '- Artikel pilar yang SUDAH TERBIT di nazwagraha.com (JANGAN duplikasi keyword/sudut pandang; sisipkan 1-2 tautan internal natural bila relevan):';
                foreach ($pillars as $pub) {
                    $lines[] = "  * [{$pub['category']}] {$pub['title']} (URL: {$pub['url']} | Keyword: {$pub['focus_keyword']})";
                }
            }

            if (! empty($catLinks)) {
                $lines[] = "- Peta Internal Link khusus kategori {$category}:";
                foreach ($catLinks as $lnk) {
                    $lines[] = "  * {$lnk['title']} -> {$lnk['url']}";
                }
            }

            if (! empty($topWa) || ! empty($topOpps)) {
                $lines[] = '- Topik, gaya judul & wilayah dengan konversi KLIK WHATSAPP tertinggi (prioritaskan pendekatan persuasif serupa):';
                foreach ($topWa as $top) {
                    $loc = ! empty($top['geo_target']) ? " ({$top['geo_target']})" : '';
                    $lines[] = "  * [{$top['category']}] \"{$top['focus_keyword']}\"{$loc} — {$top['wa_clicks_count']} klik WA ({$top['title']})";
                }
                foreach ($topOpps as $opp) {
                    $lines[] = "  * Keyword peluang \"{$opp['keyword']}\" [{$opp['intent']} | {$opp['target_location']}] — {$opp['wa_clicks_count']} klik WA";
                }
            }

            if (! empty($lessons)) {
                $lines[] = '- Catatan evaluasi QC & Logs sebelumnya yang WAJIB dihindari pada siklus ini:';
                foreach ($lessons as $lesson) {
                    $lines[] = "  * {$lesson}";
                }
            } else {
                $lines[] = '- Pertahankan standar kualitas tinggi: kedalaman teknis nyata >= 2.500 kata, meta_title <= 65 karakter, meta_description 150-160 karakter, bebas klaim palsu, dan fokus konversi konsultasi.';
            }

            // Suntikkan sinyal GSC Feedback Loop (Striking Distance pos 8-30 & kueri lokal berkonversi tinggi)
            $gscInsights = app(GscFeedbackLoopService::class)->getLatestInsights();
            if (! empty($gscInsights['striking_distance_queries'])) {
                $lines[] = '- Sinyal Google Search Console (Striking Distance Posisi 8-30 — prioritaskan judul high-CTR & internal link ke kueri ini):';
                foreach (array_slice($gscInsights['striking_distance_queries'], 0, 4) as $gq) {
                    $lines[] = "  * \"{$gq['query']}\" (Pos {$gq['position']} | {$gq['impressions']} tayangan | CTR {$gq['ctr']}%)";
                }
            }

            return implode("\n", $lines);
        } catch (\Throwable $e) {
            return '';
        }
    }
}
