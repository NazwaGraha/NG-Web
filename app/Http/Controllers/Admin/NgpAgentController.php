<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LlmsTxtController;
use App\Models\Article;
use App\Models\NgpAgentKeywordOpportunity;
use App\Models\NgpAgentLog;
use App\Models\SiteSetting;
use App\Services\NgpAgent\CompanyKnowledgeBase;
use App\Services\NgpAgent\ContentMaintainerService;
use App\Services\NgpAgent\CroWhatsappInjectorService;
use App\Services\NgpAgent\EeatAntiSpamGuardrailService;
use App\Services\NgpAgent\IntentKeywordStrategistService;
use App\Services\NgpAgent\NgpAgentConfig;
use App\Services\NgpAgent\NgpAgentLearningMemory;
use App\Services\NgpAgent\NgpAgentManager;
use App\Services\NgpAgent\SearchEngineIndexingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class NgpAgentController extends Controller
{
    public function index(
        NgpAgentConfig $agentConfig,
        CompanyKnowledgeBase $knowledgeBase,
        EeatAntiSpamGuardrailService $guardrailService,
        CroWhatsappInjectorService $croInjector,
        SearchEngineIndexingService $indexingService,
        ContentMaintainerService $contentMaintainer
    ) {
        $config = $agentConfig->all();
        $kb = $knowledgeBase->load();

        $totalArticles = Schema::hasTable('articles') ? Article::count() : 0;
        $agentArticles = Schema::hasTable('articles') && Schema::hasColumn('articles', 'generated_by_agent')
            ? Article::where('generated_by_agent', true)->count()
            : 0;
        $draftArticles = Schema::hasTable('articles') ? Article::where('is_published', false)->count() : 0;
        $publishedArticles = Schema::hasTable('articles') ? Article::published()->count() : 0;

        $logs = collect();
        $failedRuns = 0;
        $lastRun = null;
        if (Schema::hasTable('ngp_agent_logs')) {
            $logs = NgpAgentLog::with('article')->latest('id')->take(25)->get();
            $failedRuns = NgpAgentLog::where('status', 'failed')->count();
            $lastRun = $logs->first();
        }

        // Data Riset & Peluang Keyword (Modul A) + Auto-Sync Status Published + Auto-Archive > 5 hari
        $rawKwView = (string) request('kw_view', 'active');
        $keywordView = in_array($rawKwView, ['active', 'published', 'archived'], true) ? $rawKwView : 'active';
        $keywordOpportunities = collect();
        $publishedKeywordOpportunities = collect();
        $archivedKeywordOpportunities = collect();
        $publishedKeywordsCount = 0;
        $archivedKeywordsCount = 0;

        if (Schema::hasTable('ngp_agent_keyword_opportunities')) {
            // Auto-sync: jika artikel terkait sudah berstatus is_published = true, otomatis ubah status keyword menjadi 'published'
            if (Schema::hasTable('articles')) {
                NgpAgentKeywordOpportunity::where('status', '!=', 'published')
                    ->whereNotNull('article_id')
                    ->whereHas('article', fn ($q) => $q->where('is_published', true))
                    ->update(['status' => 'published']);
            }

            $hasArchivedAt = Schema::hasColumn('ngp_agent_keyword_opportunities', 'archived_at');

            if ($hasArchivedAt) {
                // Otomatis pindahkan keyword status 'suggested' tanpa artikel yang sudah > 5 hari ke folder Arsip
                NgpAgentKeywordOpportunity::whereNull('archived_at')
                    ->whereNull('article_id')
                    ->where('status', 'suggested')
                    ->where('created_at', '<=', now()->subDays(5))
                    ->update(['archived_at' => now()]);

                // Daftar Aktif: hanya yang BELUM terbit (suggested / drafted) dan BELUM diarsipkan
                $keywordOpportunities = NgpAgentKeywordOpportunity::with('article')
                    ->whereNull('archived_at')
                    ->where('status', '!=', 'published')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->take(50)
                    ->get();

                $publishedKeywordOpportunities = NgpAgentKeywordOpportunity::with('article')
                    ->where('status', 'published')
                    ->orderByDesc('updated_at')
                    ->orderByDesc('id')
                    ->take(50)
                    ->get();

                $archivedKeywordOpportunities = NgpAgentKeywordOpportunity::with('article')
                    ->whereNotNull('archived_at')
                    ->where('status', '!=', 'published')
                    ->orderByDesc('archived_at')
                    ->orderByDesc('id')
                    ->take(50)
                    ->get();

                $publishedKeywordsCount = NgpAgentKeywordOpportunity::where('status', 'published')->count();
                $archivedKeywordsCount = NgpAgentKeywordOpportunity::whereNotNull('archived_at')->where('status', '!=', 'published')->count();
            } else {
                $keywordOpportunities = NgpAgentKeywordOpportunity::with('article')
                    ->where('status', '!=', 'published')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->take(50)
                    ->get();

                $publishedKeywordOpportunities = NgpAgentKeywordOpportunity::with('article')
                    ->where('status', 'published')
                    ->orderByDesc('updated_at')
                    ->orderByDesc('id')
                    ->take(50)
                    ->get();

                $publishedKeywordsCount = NgpAgentKeywordOpportunity::where('status', 'published')->count();
            }
        }

        // Data Antrean Review & Skor E-E-A-T (Modul D)
        $pendingReviewArticles = Schema::hasTable('articles')
            ? Article::where('is_published', false)->orderByDesc('id')->take(25)->get()
            : collect();

        // Daftar Artikel Terbit & Atribusi Klik WA (Order Tracking V2)
        $publishedArticlesList = Schema::hasTable('articles')
            ? Article::published()
                ->when(Schema::hasColumn('articles', 'wa_clicks_count'), fn ($q) => $q->orderByDesc('wa_clicks_count'))
                ->orderByDesc('published_at')
                ->take(25)
                ->get()
            : collect();
        $totalWaClicks = Schema::hasTable('articles') && Schema::hasColumn('articles', 'wa_clicks_count')
            ? (int) Article::sum('wa_clicks_count')
            : 0;

        // Executive Dashboard: Sebaran Kategori Artikel & Laporan Pemeliharaan Konten (Divisi 4)
        $categoryDistribution = [];
        if (Schema::hasTable('articles') && $totalArticles > 0) {
            $categoryDistribution = Article::query()
                ->selectRaw("COALESCE(NULLIF(TRIM(category), ''), 'UMUM') as cat_name, COUNT(*) as total")
                ->groupBy('cat_name')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row) => [
                    'name' => $row->cat_name,
                    'count' => (int) $row->total,
                    'percent' => (int) round(((int) $row->total / max(1, $totalArticles)) * 100),
                ])
                ->all();
        }
        $maintenanceReport = $contentMaintainer->getLatestReport();

        // Status Kuota Mingguan Anti-Spam & IndexNow
        $weeklyQuota = $guardrailService->getWeeklyQuotaStatus();
        $guardrailSettings = [
            'weekly_quota_limit' => $guardrailService->weeklyQuotaLimit(),
            'conversion_whatsapp' => $croInjector->conversionWhatsappNumber(),
            'indexnow_configured' => $indexingService->isConfigured(),
            'indexnow_verify_url' => $indexingService->keyVerificationUrl(),
            'llms_txt_url' => route('llms.txt'),
        ];

        $tz = $config['timezone'] ?? 'Asia/Jakarta';
        $dailyTime = $config['daily_time'] ?? '06:00';
        $nowTz = Carbon::now($tz);
        $nextRun = Carbon::parse($nowTz->toDateString().' '.$dailyTime, $tz);
        if ($nextRun->lte($nowTz)) {
            $nextRun->addDay();
        }

        $systemHealth = [
            'has_gemini_key' => $agentConfig->hasGeminiApiKey(),
            'logo_exists' => File::exists(public_path('assets/images/logo-nazwagraha.webp')),
            'gd_available' => function_exists('imagecreatefromstring') && function_exists('imagejpeg'),
            'queue_connection' => config('queue.default', 'database'),
        ];

        return view('admin.ngp-agent.index', compact(
            'config',
            'kb',
            'totalArticles',
            'agentArticles',
            'draftArticles',
            'publishedArticles',
            'failedRuns',
            'lastRun',
            'nextRun',
            'logs',
            'systemHealth',
            'keywordOpportunities',
            'publishedKeywordOpportunities',
            'publishedKeywordsCount',
            'archivedKeywordOpportunities',
            'archivedKeywordsCount',
            'keywordView',
            'pendingReviewArticles',
            'publishedArticlesList',
            'totalWaClicks',
            'weeklyQuota',
            'guardrailSettings',
            'categoryDistribution',
            'maintenanceReport'
        ));
    }

    public function runMaintenanceAudit(ContentMaintainerService $contentMaintainer)
    {
        $report = $contentMaintainer->auditPublishedArticles();

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'dashboard'])
            ->with('success', 'Audit Content Maintainer selesai: '.$report['needs_maintenance_count'].' dari '.$report['total_published'].' artikel terbit memerlukan penyegaran.');
    }

    public function generateKeywords(IntentKeywordStrategistService $intentStrategist)
    {
        $created = $intentStrategist->generateOpportunities(5);

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'keywords'])
            ->with('success', $created->count().' peluang kata kunci lokal baru (Commercial & Transactional) berhasil dianalisis tanpa kanibalisasi.');
    }

    public function draftFromKeyword(
        NgpAgentKeywordOpportunity $opportunity,
        NgpAgentManager $agentManager,
        IntentKeywordStrategistService $intentStrategist
    ) {
        $titleProposal = $intentStrategist->buildUniqueLocalTitle($opportunity);
        $result = $agentManager->produceArticle($titleProposal, 'draft', false, 'keyword_opportunity');

        if ($result['success']) {
            $opportunity->update([
                'status' => 'drafted',
                'article_id' => $result['article']->id,
            ]);

            return redirect()->route('admin.ngp_agent.index', ['tab' => 'review'])
                ->with('success', 'Draf artikel berhasil dibuat dari keyword "'.$opportunity->keyword.'" dan masuk Antrean Review (pending_review).');
        }

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'keywords'])
            ->with('error', $result['message']);
    }

    public function restoreKeyword(NgpAgentKeywordOpportunity $opportunity)
    {
        if (Schema::hasColumn('ngp_agent_keyword_opportunities', 'archived_at')) {
            $opportunity->archived_at = null;
            $opportunity->created_at = now();
            $opportunity->save();
        }

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'keywords', 'kw_view' => 'active'])
            ->with('success', 'Keyword "'.$opportunity->keyword.'" berhasil dipulihkan dari Arsip ke daftar Aktif (masa aktif 5 hari baru).');
    }

    public function approveAndPublish(
        Article $article,
        EeatAntiSpamGuardrailService $guardrailService,
        SearchEngineIndexingService $indexingService,
        LlmsTxtController $llmsTxtController,
        CompanyKnowledgeBase $knowledgeBase
    ) {
        $quotaStatusBefore = $guardrailService->getWeeklyQuotaStatus();
        $quotaWeek = $guardrailService->currentQuotaWeek();

        $article->update([
            'is_published' => true,
            'review_status' => 'published',
            'published_at' => now(),
            'published_quota_week' => $quotaWeek,
        ]);

        if (Schema::hasTable('ngp_agent_keyword_opportunities')) {
            NgpAgentKeywordOpportunity::where('article_id', $article->id)
                ->update(['status' => 'published']);
        }

        // Urutan wajib pasca-publish:
        // 1. Auto-Upgrade Knowledge & Learning Memory
        // 2. Bersihkan cache pengetahuan/SEO halaman
        // 3. Perbarui file statis public/llms.txt
        // 4. Kirim ping IndexNow
        try {
            app(NgpAgentLearningMemory::class)->refreshKnowledge('published', $article->fresh());
            Cache::forget('seo_article_'.$article->slug);
            Cache::forget('sitemap_xml_cache');
            $llmsTxtController->writeStaticFile($knowledgeBase);
        } catch (\Throwable $e) {
            // Jangan gagalkan publikasi bila filesystem read-only
        }

        $ping = $indexingService->pingUrl(route('articles.show', $article->slug));
        $pingNote = $ping['sent'] ? ' + IndexNow ping terkirim (HTTP '.$ping['status'].').' : ' ('.$ping['message'].')';
        $quotaNote = $quotaStatusBefore['warning_active']
            ? ' [Peringatan Anti-Spam: Kuota aman mingguan ('.$quotaStatusBefore['label'].') telah terlampaui!]'
            : '';

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'review'])
            ->with('success', 'Artikel "'.$article->title.'" berhasil di-Approve & Publish + public/llms.txt diperbarui'.$pingNote.$quotaNote);
    }

    public function updateGuardrailConfig(Request $request)
    {
        $validated = $request->validate([
            'weekly_quota_limit' => ['required', 'integer', 'min:1', 'max:14'],
            'conversion_whatsapp' => ['required', 'string', 'max:25'],
        ]);

        SiteSetting::set('ngp_agent_weekly_quota_limit', (string) $validated['weekly_quota_limit'], 'ngp_agent');
        SiteSetting::set('ngp_agent_conversion_whatsapp', preg_replace('/[^0-9]/', '', $validated['conversion_whatsapp']), 'ngp_agent');

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'guardrail'])
            ->with('success', 'Pengaturan Anti-Spam Guardrail & WhatsApp Konversi berhasil diperbarui.');
    }

    public function updateConfig(Request $request, NgpAgentConfig $agentConfig)
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'ai_provider' => ['required', 'string', 'max:50'],
            'ai_model' => ['required', 'string', 'max:80'],
            'image_provider' => ['required', 'string', 'max:50'],
            'image_model' => ['required', 'string', 'max:50'],
            'daily_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'timezone' => ['required', 'string', 'max:60'],
            'min_words' => ['required', 'integer', 'min:2500', 'max:6000'],
            'language' => ['required', 'string', 'max:10'],
            'writing_style' => ['nullable', 'string', 'max:255'],
            'target_regions' => ['nullable', 'string', 'max:1000'],
            'service_focus' => ['nullable', 'string', 'max:500'],
            'blacklist_keywords' => ['nullable', 'string', 'max:1000'],
            'forbidden_topics' => ['nullable', 'string', 'max:1000'],
            'max_retries' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $validated['enabled'] = $request->boolean('enabled');
        $agentConfig->save($validated);

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'config'])
            ->with('success', 'Konfigurasi NGP Agent & Strategi Konten berhasil diperbarui (Draft-Only Policy tetap aktif).');
    }

    public function updateKnowledgeBase(Request $request, CompanyKnowledgeBase $knowledgeBase)
    {
        $validated = $request->validate([
            'kb_company_name' => ['required', 'string', 'max:150'],
            'kb_brand_name' => ['required', 'string', 'max:100'],
            'kb_website_url' => ['required', 'url', 'max:150'],
            'kb_address' => ['required', 'string', 'max:500'],
            'kb_phone_display' => ['required', 'string', 'max:50'],
            'kb_whatsapp' => ['required', 'string', 'max:30'],
            'kb_email' => ['required', 'email', 'max:150'],
            'kb_company_profile' => ['required', 'string', 'max:2000'],
            'kb_target_market' => ['required', 'string', 'max:1000'],
            'kb_advantages' => ['required', 'string', 'max:2000'],
            'kb_pricing_notes' => ['nullable', 'string', 'max:2000'],
            'kb_service_policy' => ['nullable', 'string', 'max:2000'],
        ]);

        $knowledgeBase->save($validated);

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'kb'])
            ->with('success', 'Knowledge Base resmi PT. Nazwa Graha Pratama berhasil diperbarui.');
    }

    public function runNow(Request $request, NgpAgentManager $agentManager)
    {
        $customTopic = trim((string) $request->input('topic', '')) ?: null;
        $result = $agentManager->produceArticle($customTopic, 'draft', false, 'manual_web');

        if ($result['success']) {
            return redirect()->route('admin.articles.edit', $result['article']->id)
                ->with('success', $result['message']);
        }

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'logs'])
            ->with('error', $result['message']);
    }

    public function testConnection(NgpAgentConfig $agentConfig)
    {
        $apiKey = config('ngp_agent.gemini.api_key');
        if (empty($apiKey)) {
            return redirect()->route('admin.ngp_agent.index', ['tab' => 'config'])
                ->with('error', 'GEMINI_API_KEY belum terisi di file .env server. Tambahkan GEMINI_API_KEY=... di .env lalu jalankan php artisan config:clear.');
        }

        $configuredModel = $agentConfig->aiModel();
        $modelsToTry = array_values(array_unique([$configuredModel, 'gemini-3.1-flash-lite', 'gemini-flash-latest']));
        $lastStatus = 0;

        foreach ($modelsToTry as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $response = Http::timeout(20)->post($endpoint, [
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => 'Balas singkat: OK']]],
                    ],
                    'generationConfig' => ['maxOutputTokens' => 16],
                ]);

                if ($response->successful()) {
                    return redirect()->route('admin.ngp_agent.index', ['tab' => 'dashboard'])
                        ->with('success', "Koneksi Google Gemini AI ({$model}) BERHASIL! NGP Agent aktif penuh untuk penulisan SEO/GEO cerdas.");
                }
                $lastStatus = $response->status();
            } catch (\Throwable $e) {
                return redirect()->route('admin.ngp_agent.index', ['tab' => 'config'])
                    ->with('error', 'Gagal menghubungi Google Gemini API: '.$e->getMessage());
            }
        }

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'config'])
            ->with('error', "Koneksi Gemini ({$configuredModel}) gagal (HTTP {$lastStatus}). Coba pilih model gemini-3.1-flash-lite di tab Konfigurasi.");
    }

    public function retryLog(NgpAgentLog $log, NgpAgentManager $agentManager)
    {
        $result = $agentManager->produceArticle(
            customTopic: $log->topic ?: null,
            mode: 'draft',
            dryRun: false,
            triggerSource: 'retry',
            retryCount: ((int) $log->retry_count) + 1
        );

        if ($result['success']) {
            return redirect()->route('admin.articles.edit', $result['article']->id)
                ->with('success', 'Retry berhasil! '.$result['message']);
        }

        return redirect()->route('admin.ngp_agent.index', ['tab' => 'logs'])
            ->with('error', 'Retry gagal: '.$result['message']);
    }
}
