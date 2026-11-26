<?php

namespace App\Services\NgpAgent\Staff;

use App\Models\Article;
use Illuminate\Support\Str;

class PublishingManager
{
    /**
     * Simpan artikel ke database sesuai Opsi A (Mode Draft / Review oleh Admin).
     */
    public function saveArticle(
        array $topicData,
        string $contentHtml,
        array $imageData,
        array $metaData,
        ?string $overrideMode = null
    ): Article {
        $mode = $overrideMode ?: config('ngp_agent.publish_mode', 'draft');
        $isPublished = ($mode === 'published');

        // Buat slug unik
        $baseSlug = Str::slug($topicData['title']);
        $slug = $baseSlug;
        $counter = 1;
        while (Article::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.(++$counter);
        }

        $author = config('ngp_agent.content.author_default', 'Tim Ahli IT Nazwa Graha Pratama');

        // Simpan ke database menggunakan Eloquent standar Laravel
        return Article::create([
            'title' => $topicData['title'],
            'slug' => $slug,
            'meta_title' => $metaData['meta_title'],
            'focus_keyword' => $topicData['focus_keyword'],
            'secondary_keywords' => $metaData['secondary_keywords'],
            'lsi_keywords' => $metaData['lsi_keywords'],
            'geo_target' => $topicData['geo_target'],
            'category' => $topicData['category'],
            'excerpt' => $metaData['excerpt'],
            'meta_description' => $metaData['meta_description'],
            'ai_summary' => $metaData['ai_summary'],
            'content' => $contentHtml,
            'faqs' => $metaData['faqs'],
            'image' => $imageData['path'],
            'image_alt' => $imageData['alt'],
            'author' => $author,
            'reading_time' => $metaData['reading_time'],
            'rating_value' => $metaData['rating_value'],
            'review_count' => $metaData['review_count'],
            'published_at' => now(),
            'is_published' => $isPublished,
        ]);
    }
}
