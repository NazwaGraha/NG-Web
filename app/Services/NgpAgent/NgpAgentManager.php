<?php

namespace App\Services\NgpAgent;

use App\Services\NgpAgent\Staff\CreativeArtDirector;
use App\Services\NgpAgent\Staff\KeywordStrategist;
use App\Services\NgpAgent\Staff\PublishingManager;
use App\Services\NgpAgent\Staff\SeniorContentWriter;
use App\Services\NgpAgent\Staff\TechnicalSeoAuditor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NgpAgentManager
{
    public function __construct(
        protected KeywordStrategist $strategist,
        protected SeniorContentWriter $writer,
        protected CreativeArtDirector $artDirector,
        protected TechnicalSeoAuditor $seoAuditor,
        protected PublishingManager $publisher
    ) {}

    /**
     * Jalankan siklus penuh produksi artikel otomatis oleh tim staff NGP Agent.
     */
    public function produceArticle(?string $customTopic = null, ?string $mode = null, bool $dryRun = false): array
    {
        if (! config('ngp_agent.enabled', true)) {
            return [
                'success' => false,
                'message' => 'NGP Agent sedang dinonaktifkan (NGP_AGENT_ENABLED=false).',
            ];
        }

        // 1. Staff 1 (KeywordStrategist): Tentukan topik & target kata kunci
        $topicData = $this->strategist->determineNextTopic($customTopic);

        // 2. Staff 2 (SeniorContentWriter): Tulis artikel mendalam 100% sesuai judul (anti-melebar)
        $contentHtml = $this->writer->writeArticle($topicData);

        // 3. Staff 3 (CreativeArtDirector): Hasilkan visual storytelling sesuai isi artikel + Logo Resmi NGP
        $slugTemp = Str::slug($topicData['title']);
        $imageData = $this->artDirector->generateArticleImage(
            $topicData['title'],
            $topicData['category'],
            $slugTemp,
            $topicData,
            $contentHtml
        );

        // 4. Staff 4 (TechnicalSeoAuditor): Audit SEO, GEO Direct Answer, dan Schema FAQ 100% sesuai judul & isi
        $metaData = $this->seoAuditor->auditAndPackMetadata($topicData, $contentHtml);

        // Jika dry run, kembalikan hasil tanpa menyimpan ke database
        if ($dryRun) {
            return [
                'success' => true,
                'dry_run' => true,
                'topic' => $topicData,
                'word_count' => $metaData['word_count'],
                'image' => $imageData,
                'meta' => $metaData,
                'preview_content' => substr(strip_tags($contentHtml), 0, 300).'...',
            ];
        }

        // 5. Staff 5 (PublishingManager): Simpan ke database (Default: Draft / Opsi A)
        $article = $this->publisher->saveArticle(
            $topicData,
            $contentHtml,
            $imageData,
            $metaData,
            $mode
        );

        Log::info('NGP Agent successfully produced article:', [
            'id' => $article->id,
            'title' => $article->title,
            'status' => $article->is_published ? 'PUBLISHED' : 'DRAFT',
            'words' => $metaData['word_count'],
        ]);

        return [
            'success' => true,
            'dry_run' => false,
            'article' => $article,
            'word_count' => $metaData['word_count'],
            'status' => $article->is_published ? 'PUBLISHED' : 'DRAFT',
            'message' => 'Artikel berhasil dibuat oleh NGP Agent dan tersimpan sebagai '.($article->is_published ? 'PUBLISHED' : 'DRAFT (Opsi A: Siap Ditinjau di /admin)'),
        ];
    }
}
