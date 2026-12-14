<?php

namespace App\Services\NgpAgent\Staff;

use App\Models\Article;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PublishingManager
{
    /**
     * Simpan artikel ke database dengan ATURAN WAJIB DRAFT-ONLY POLICY.
     * NGP Agent DILARANG KERAS melakukan auto-publish; seluruh publikasi wajib disetujui Admin.
     */
    public function saveArticle(
        array $topicData,
        string $contentHtml,
        array $imageData,
        array $metaData,
        ?string $overrideMode = null,
        ?array $qcReport = null
    ): Article {
        // STRICT DRAFT-ONLY POLICY: Selalu false, tanpa pengecualian!
        $isPublished = false;

        // Buat slug unik
        $baseSlug = Str::slug($topicData['title']);
        $slug = $baseSlug;
        $counter = 1;
        while (Article::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.(++$counter);
        }

        $author = config('ngp_agent.content.author_default', 'Tim Ahli IT PT. Nazwa Graha Pratama');

        $payload = [
            'title' => $topicData['title'],
            'slug' => $slug,
            'meta_title' => $metaData['meta_title'],
            'focus_keyword' => $metaData['focus_keyword'] ?? $topicData['focus_keyword'],
            'secondary_keywords' => $metaData['secondary_keywords'],
            'lsi_keywords' => $metaData['lsi_keywords'],
            'semantic_entities' => $metaData['semantic_entities'] ?? $metaData['lsi_keywords'],
            'search_intent' => $metaData['search_intent'] ?? ($topicData['search_intent'] ?? 'commercial'),
            'cluster_pillar_id' => $metaData['cluster_pillar_id'] ?? null,
            'geo_target' => $topicData['geo_target'],
            'category' => $topicData['category'],
            'excerpt' => $metaData['excerpt'],
            'meta_description' => $metaData['meta_description'],
            'ai_summary' => $metaData['ai_summary'],
            'ai_tldr_summary' => $metaData['ai_tldr_summary'] ?? $metaData['ai_summary'],
            'schema_json_ld' => $metaData['schema_json_ld'] ?? null,
            'eeat_score' => $metaData['eeat_score'] ?? 0,
            'cta_service_slug' => $metaData['cta_service_slug'] ?? ($topicData['service_slug'] ?? null),
            'cta_whatsapp_text' => $metaData['cta_whatsapp_text'] ?? null,
            'review_status' => 'pending_review',
            'content' => $contentHtml,
            'faqs' => $metaData['faqs'],
            'references' => $metaData['references'] ?? null,
            'internal_link_recommendations' => $metaData['internal_link_recommendations'] ?? null,
            'external_link_recommendations' => $metaData['external_link_recommendations'] ?? null,
            'image' => $imageData['path'],
            'image_alt' => $imageData['alt'],
            'image_title' => $imageData['image_title'] ?? ($metaData['image_title'] ?? $topicData['title']),
            'author' => $author,
            'reading_time' => $metaData['reading_time'],
            'word_count' => $metaData['word_count'] ?? str_word_count(strip_tags($contentHtml)),
            'seo_quality_score' => $qcReport['internal_score'] ?? null,
            'geo_quality_assessment' => $metaData['geo_quality_assessment'] ?? null,
            'quality_status' => $qcReport['status'] ?? QualityControlAuditor::STATUS_NEEDS_HUMAN_REVIEW,
            'quality_report' => $qcReport,
            'generated_by_agent' => true,
            'published_at' => null,
            'is_published' => $isPublished,
        ];

        // Proteksi schema kolom V2 agar tidak gagal SQLSTATE 1054 bila migrasi belum dijalankan di server
        if (Schema::hasColumn('articles', 'keyword_stuffing_warning')) {
            $payload['keyword_stuffing_warning'] = (bool) ($metaData['keyword_stuffing_warning'] ?? false);
        }
        if (Schema::hasColumn('articles', 'focus_keyword_count')) {
            $payload['focus_keyword_count'] = (int) ($metaData['focus_keyword_count'] ?? 0);
        }

        return Article::create($payload);
    }
}
