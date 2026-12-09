<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\NgpAgentLog;
use App\Services\NgpAgent\CompanyKnowledgeBase;
use App\Services\NgpAgent\NgpAgentConfig;
use App\Services\NgpAgent\NgpAgentManager;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class NgpAgentController extends Controller
{
    public function index(NgpAgentConfig $agentConfig, CompanyKnowledgeBase $knowledgeBase)
    {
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

        // Hitung jadwal harian berikutnya sesuai timezone Asia/Jakarta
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
            'gd_available' => function_exists('imagecreatefromstring') && function_exists('imagewebp'),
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
            'systemHealth'
        ));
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
