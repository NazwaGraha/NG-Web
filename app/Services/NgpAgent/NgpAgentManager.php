<?php

namespace App\Services\NgpAgent;

use App\Models\Article;
use App\Models\NgpAgentLog;
use App\Services\NgpAgent\Staff\CreativeArtDirector;
use App\Services\NgpAgent\Staff\KeywordStrategist;
use App\Services\NgpAgent\Staff\PublishingManager;
use App\Services\NgpAgent\Staff\QualityControlAuditor;
use App\Services\NgpAgent\Staff\SeniorContentWriter;
use App\Services\NgpAgent\Staff\TechnicalSeoAuditor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class NgpAgentManager
{
    public function __construct(
        protected NgpAgentConfig $agentConfig,
        protected KeywordStrategist $strategist,
        protected SeniorContentWriter $writer,
        protected CreativeArtDirector $artDirector,
        protected TechnicalSeoAuditor $seoAuditor,
        protected QualityControlAuditor $qcAuditor,
        protected PublishingManager $publisher,
        protected IntentKeywordStrategistService $intentStrategist,
        protected GeoSchemaGeneratorService $geoSchemaGenerator,
        protected EeatAntiSpamGuardrailService $guardrailService,
        protected CroWhatsappInjectorService $croInjector,
        protected NgpAgentLearningMemory $learningMemory
    ) {}

    /**
     * Jalankan siklus penuh produksi artikel otomatis oleh tim staff NGP Agent.
     * DRAFT-ONLY POLICY: Artikel selalu disimpan sebagai Draft untuk ditinjau Admin.
     */
    public function produceArticle(
        ?string $customTopic = null,
        ?string $mode = null,
        bool $dryRun = false,
        string $triggerSource = 'manual',
        int $retryCount = 0
    ): array {
        if (! $this->agentConfig->isEnabled()) {
            return [
                'success' => false,
                'message' => 'NGP Agent sedang dinonaktifkan (NGP_AGENT_ENABLED=false).',
            ];
        }

        // Anti Double-Execution Lock (lewati lock hanya saat dry-run)
        $lock = Cache::lock('ngp_agent_execution_lock', 600);
        if (! $dryRun && ! $lock->get()) {
            return [
                'success' => false,
                'message' => 'NGP Agent sedang menjalankan produksi artikel lain. Mohon tunggu hingga proses selesai.',
            ];
        }

        $startedAt = microtime(true);
        $agentLog = $this->startExecutionLog($triggerSource, $customTopic, $retryCount, $dryRun);
        $currentStage = 'keyword_research';

        try {
            // 0. Auto-Upgrade Knowledge & Learning Memory sebelum riset & penulisan artikel
            $this->learningMemory->refreshKnowledge('before_produce_article');

            // 1. Keyword Research, Anti-Cannibalization, Search Intent & Outline
            $this->updateLogStage($agentLog, $currentStage);
            $topicData = $this->strategist->determineNextTopic($customTopic);
            if ($agentLog) {
                $agentLog->update(['topic' => Str::limit($topicData['title'], 250, '')]);
            }

            // 2. Penulisan Artikel V3 (>= 2.500 Kata, Anti-Stuffing, Berbasis RAG Database)
            $currentStage = 'content_generation';
            $this->updateLogStage($agentLog, $currentStage);
            $contentHtml = $this->writer->writeArticle($topicData);
            $contentHtml = $this->ensureFocusKeywordInBody($contentHtml, (string) ($topicData['focus_keyword'] ?? ''));

            // 2a. Auto-Internal Linking Cerdas (2-3 internal link kontekstual ke layanan & artikel pilar)
            $slugTemp = Str::slug($topicData['title']);
            $contentHtml = $this->croInjector->injectSmartInternalLinks(
                $contentHtml,
                $topicData['category'],
                $slugTemp,
                3
            );

            // 2b. Modul D — CRO WhatsApp Injector (sisipkan kotak CTA di tengah & akhir artikel)
            $croResult = $this->croInjector->injectIntoHtml(
                $contentHtml,
                $topicData['title'],
                $topicData['service_slug'] ?? 'jasa-pembuatan-website-murah',
                $topicData['geo_target'] ?? 'Bogor'
            );
            $contentHtml = $croResult['html'];

            // 3. SEO & GEO Metadata + References + Internal/External Links
            $currentStage = 'seo_geo_metadata';
            $this->updateLogStage($agentLog, $currentStage);
            $metaData = $this->seoAuditor->auditAndPackMetadata($topicData, $contentHtml);

            // 3a. Ekstrak 4-5 pasang FAQ spesifik dari HTML konten artikel untuk FAQPage Schema & Accordion
            $metaData['faqs'] = $this->geoSchemaGenerator->extractFaqsFromHtml(
                $contentHtml,
                $metaData['faqs'] ?? [],
                5
            );

            // 3b. Post-Generation Anti-Stuffing Linter (hitung exact-match focus_keyword; warning jika > 6)
            $stuffingLint = $this->guardrailService->lintKeywordStuffing(
                $topicData['title'],
                $contentHtml,
                (string) ($metaData['focus_keyword'] ?? $topicData['focus_keyword'])
            );
            $metaData['focus_keyword_count'] = $stuffingLint['count'];
            $metaData['keyword_stuffing_warning'] = $stuffingLint['warning'];

            // 3c. Modul C — Direct Answer TL;DR (45-60 kata) + Topic Cluster Pillar
            $metaData['ai_tldr_summary'] = $this->geoSchemaGenerator->buildAiTldrSummary(
                $topicData['title'],
                $metaData['focus_keyword'] ?? $topicData['focus_keyword'],
                $topicData['geo_target'] ?? 'Bogor',
                (string) ($metaData['ai_summary'] ?? '')
            );
            $metaData['cluster_pillar_id'] = $this->intentStrategist->findClusterPillarId($topicData['category']);
            $metaData['cta_service_slug'] = $croResult['cta_service_slug'];
            $metaData['cta_whatsapp_text'] = $croResult['cta_whatsapp_text'];

            // 4. Featured Image Fotografi Profesional dari Judul + Quick Summary + Isi Artikel + Logo Resmi NGP
            $currentStage = 'featured_image_generation';
            $this->updateLogStage($agentLog, $currentStage);
            $imageData = $this->artDirector->generateArticleImage(
                $topicData['title'],
                $topicData['category'],
                $slugTemp,
                $topicData,
                $contentHtml,
                (string) ($metaData['ai_tldr_summary'] ?: ($metaData['ai_summary'] ?? ''))
            );

            // 4b. Modul C — JSON-LD Valid (Article + FAQPage 4 Q&A + LocalBusiness PT. Nazwa Graha Pratama Banjarwangi Ciawi Bogor)
            $metaData['schema_json_ld'] = $this->geoSchemaGenerator->buildArticleSchemaJsonLd([
                'title' => $topicData['title'],
                'slug' => $slugTemp,
                'category' => $topicData['category'],
                'focus_keyword' => $metaData['focus_keyword'] ?? $topicData['focus_keyword'],
                'meta_description' => $metaData['meta_description'] ?? '',
                'excerpt' => $metaData['excerpt'] ?? '',
                'ai_tldr_summary' => $metaData['ai_tldr_summary'],
                'image' => $imageData['path'] ?? null,
            ], $metaData['faqs'] ?? [], $contentHtml);

            // 4c. Modul D — Skor E-E-A-T Internal
            $metaData['eeat_score'] = $this->guardrailService->calculateEeatScore($metaData);

            // 5. Internal Quality Control Engine (QC 1 - QC 10)
            $currentStage = 'quality_control';
            $this->updateLogStage($agentLog, $currentStage);
            $qcReport = $this->qcAuditor->evaluate($topicData, $contentHtml, $metaData, $imageData);

            // Dry Run: kembalikan ringkasan tanpa menyimpan ke database
            if ($dryRun) {
                $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
                $this->finishExecutionLog($agentLog, 'completed', 'dry_run_done', $durationMs, null, null, [
                    'word_count' => $metaData['word_count'],
                    'qc_status' => $qcReport['status'],
                    'qc_score' => $qcReport['internal_score'],
                ]);

                return [
                    'success' => true,
                    'dry_run' => true,
                    'topic' => $topicData,
                    'word_count' => $metaData['word_count'],
                    'image' => $imageData,
                    'meta' => $metaData,
                    'qc' => $qcReport,
                    'preview_content' => substr(strip_tags($contentHtml), 0, 300).'...',
                ];
            }

            // 6. Simpan ke Database sebagai DRAFT (Strict Draft-Only Policy)
            $currentStage = 'save_draft';
            $this->updateLogStage($agentLog, $currentStage);
            $article = $this->publisher->saveArticle(
                $topicData,
                $contentHtml,
                $imageData,
                $metaData,
                'draft',
                $qcReport
            );

            // Auto-update Learning Memory dengan kategori terakhir, artikel pilar, & data performa klik WA
            $this->learningMemory->recordCycleSnapshot($article, 'draft_created');

            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $logStatus = $qcReport['status'] === QualityControlAuditor::STATUS_PASSED ? 'completed' : 'needs_review';
            $this->finishExecutionLog($agentLog, $logStatus, 'saved_as_draft', $durationMs, $article->id, null, [
                'word_count' => $metaData['word_count'],
                'qc_status' => $qcReport['status'],
                'qc_score' => $qcReport['internal_score'],
            ]);

            Log::info('NGP Agent successfully produced draft article:', [
                'id' => $article->id,
                'title' => $article->title,
                'status' => 'DRAFT',
                'words' => $metaData['word_count'],
                'qc_status' => $qcReport['status'],
            ]);

            return [
                'success' => true,
                'dry_run' => false,
                'article' => $article,
                'word_count' => $metaData['word_count'],
                'qc' => $qcReport,
                'status' => 'DRAFT',
                'message' => 'Artikel berhasil dibuat oleh NGP Agent ('.$metaData['word_count'].' kata, QC: '.$qcReport['status'].') dan tersimpan sebagai DRAFT untuk ditinjau Admin.',
            ];
        } catch (\Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $this->finishExecutionLog($agentLog, 'failed', $currentStage, $durationMs, null, $e->getMessage());
            Log::error('NGP Agent execution failed at stage '.$currentStage.': '.$e->getMessage());

            return [
                'success' => false,
                'stage' => $currentStage,
                'message' => 'Gagal pada tahap '.$currentStage.': '.$e->getMessage(),
            ];
        } finally {
            if (! $dryRun) {
                $lock->release();
            }
        }
    }

    /**
     * Generate ulang isi konten artikel existing (tanpa mengubah status publikasi).
     */
    public function regenerateArticleContent(Article $article): Article
    {
        $topicData = $this->strategist->determineNextTopic($article->title);
        $topicData['category'] = $article->category ?: $topicData['category'];
        $topicData['geo_target'] = $article->geo_target ?: $topicData['geo_target'];
        if (! empty($article->focus_keyword)) {
            $topicData['focus_keyword'] = Str::lower(trim($article->focus_keyword));
        }

        $contentHtml = $this->writer->writeArticle($topicData);
        $contentHtml = $this->ensureFocusKeywordInBody($contentHtml, (string) ($topicData['focus_keyword'] ?? ''));
        $metaData = $this->seoAuditor->auditAndPackMetadata($topicData, $contentHtml);
        $imageVerification = $this->artDirector->verifyImageAndLogo($article->image);
        $imageData = [
            'path' => $article->image,
            'alt' => $article->image_alt ?: $article->title,
            'verified' => $imageVerification['verified'],
            'logo_verified' => $imageVerification['logo_verified'],
            'verification_error' => $imageVerification['error'],
        ];
        $qcReport = $this->qcAuditor->evaluate($topicData, $contentHtml, $metaData, $imageData, $article->id);

        $article->update([
            'content' => $contentHtml,
            'word_count' => $metaData['word_count'],
            'reading_time' => $metaData['reading_time'],
            'seo_quality_score' => $qcReport['internal_score'],
            'quality_status' => $qcReport['status'],
            'quality_report' => $qcReport,
        ]);

        return $article->fresh();
    }

    /**
     * Generate ulang seluruh metadata SEO, GEO, Direct Answer, dan FAQ dari judul & isi artikel saat ini.
     */
    public function regenerateArticleMetadata(Article $article): Article
    {
        $topicData = $this->strategist->determineNextTopic($article->title);
        $topicData['category'] = $article->category ?: $topicData['category'];
        $topicData['geo_target'] = $article->geo_target ?: $topicData['geo_target'];
        if (! empty($article->focus_keyword)) {
            $topicData['focus_keyword'] = Str::lower(trim($article->focus_keyword));
        }

        $contentHtml = $this->ensureFocusKeywordInBody((string) $article->content, (string) ($topicData['focus_keyword'] ?? ''));
        if ($contentHtml !== (string) $article->content) {
            $article->update(['content' => $contentHtml]);
        }

        $metaData = $this->seoAuditor->auditAndPackMetadata($topicData, $contentHtml);
        $imageVerification = $this->artDirector->verifyImageAndLogo($article->image);
        $imageData = [
            'path' => $article->image,
            'alt' => $article->image_alt ?: $article->title,
            'verified' => $imageVerification['verified'],
            'logo_verified' => $imageVerification['logo_verified'],
            'verification_error' => $imageVerification['error'],
        ];
        $qcReport = $this->qcAuditor->evaluate($topicData, (string) $article->content, $metaData, $imageData, $article->id);

        $article->update([
            'focus_keyword' => $metaData['focus_keyword'],
            'search_intent' => $metaData['search_intent'],
            'secondary_keywords' => $metaData['secondary_keywords'],
            'lsi_keywords' => $metaData['lsi_keywords'],
            'semantic_entities' => $metaData['semantic_entities'],
            'meta_title' => $metaData['meta_title'],
            'meta_description' => $metaData['meta_description'],
            'excerpt' => $metaData['excerpt'],
            'ai_summary' => $metaData['ai_summary'],
            'faqs' => $metaData['faqs'],
            'references' => $metaData['references'],
            'internal_link_recommendations' => $metaData['internal_link_recommendations'],
            'external_link_recommendations' => $metaData['external_link_recommendations'],
            'geo_quality_assessment' => $metaData['geo_quality_assessment'],
            'word_count' => $metaData['word_count'],
            'reading_time' => $metaData['reading_time'],
            'seo_quality_score' => $qcReport['internal_score'],
            'quality_status' => $qcReport['status'],
            'quality_report' => $qcReport,
        ]);

        return $article->fresh();
    }

    /**
     * Generate ulang Featured Image storytelling dengan logo resmi PT. Nazwa Graha Pratama.
     */
    public function regenerateArticleImage(Article $article): Article
    {
        $topicData = $this->strategist->determineNextTopic($article->title);
        $topicData['category'] = $article->category ?: $topicData['category'];
        $topicData['geo_target'] = $article->geo_target ?: $topicData['geo_target'];

        $imageData = $this->artDirector->generateArticleImage(
            $article->title,
            $topicData['category'],
            $article->slug ?: Str::slug($article->title),
            $topicData,
            (string) $article->content,
            (string) ($article->ai_summary ?? '')
        );

        $metaData = [
            'focus_keyword' => $article->focus_keyword,
            'meta_title' => $article->meta_title,
            'meta_description' => $article->meta_description,
            'excerpt' => $article->excerpt,
            'ai_summary' => $article->ai_summary,
            'semantic_entities' => $article->semantic_entities ?: $article->lsi_keywords,
            'faqs' => $article->faqs,
        ];
        $qcReport = $this->qcAuditor->evaluate($topicData, (string) $article->content, $metaData, $imageData, $article->id);

        $article->update([
            'image' => $imageData['path'],
            'image_alt' => $imageData['alt'],
            'image_title' => $imageData['image_title'] ?? $article->title,
            'seo_quality_score' => $qcReport['internal_score'],
            'quality_status' => $qcReport['status'],
            'quality_report' => $qcReport,
        ]);

        return $article->fresh();
    }

    /**
     * Pastikan focus_keyword benar-benar muncul minimal 1x secara natural di paragraf pembuka
     * (mencegah QC 4 gagal "Focus keyword belum muncul di isi artikel" jika AI melakukan parafrase berlebih).
     */
    protected function ensureFocusKeywordInBody(string $contentHtml, string $focusKeyword): string
    {
        $kw = trim(preg_replace('/\s+/', ' ', $focusKeyword));
        if ($kw === '' || $contentHtml === '') {
            return $contentHtml;
        }

        $plain = mb_strtolower(trim(preg_replace('/\s+/', ' ', strip_tags($contentHtml))));
        if (str_contains($plain, mb_strtolower($kw))) {
            return $contentHtml;
        }

        $safeKw = e($kw);
        $leadSentence = "<p>Panduan komprehensif mengenai <strong>{$safeKw}</strong> ini disusun oleh tim spesialis PT. Nazwa Graha Pratama agar Anda mendapatkan langkah teknis yang tepat, transparan, dan terukur.</p>\n";

        if (preg_match('/<\/div>\s*/i', $contentHtml, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1] + strlen($m[0][0]);

            return substr($contentHtml, 0, $pos).$leadSentence.substr($contentHtml, $pos);
        }

        return $leadSentence.$contentHtml;
    }

    protected function startExecutionLog(string $triggerSource, ?string $topic, int $retryCount, bool $dryRun): ?NgpAgentLog
    {
        if ($dryRun) {
            return null;
        }

        try {
            if (! Schema::hasTable('ngp_agent_logs')) {
                return null;
            }

            return NgpAgentLog::create([
                'trigger_source' => $triggerSource,
                'stage' => 'init',
                'status' => 'running',
                'retry_count' => $retryCount,
                'topic' => $topic ? Str::limit($topic, 250, '') : null,
                'started_at' => now(),
            ]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function updateLogStage(?NgpAgentLog $log, string $stage): void
    {
        if (! $log) {
            return;
        }
        try {
            $log->update(['stage' => $stage]);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    protected function finishExecutionLog(
        ?NgpAgentLog $log,
        string $status,
        string $stage,
        int $durationMs,
        ?int $articleId = null,
        ?string $errorMessage = null,
        ?array $context = null
    ): void {
        if (! $log) {
            return;
        }
        try {
            $log->update([
                'status' => $status,
                'stage' => $stage,
                'duration_ms' => $durationMs,
                'article_id' => $articleId,
                'error_message' => $errorMessage,
                'context' => $context,
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
