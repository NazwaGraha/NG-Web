<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Schema;
use RalphJSmit\Laravel\SEO\Support\HasSEO;
use RalphJSmit\Laravel\SEO\Support\SEOData;

class Article extends Model
{
    use HasSEO;
    protected $fillable = [
        'title',
        'slug',
        'meta_title',
        'focus_keyword',
        'secondary_keywords',
        'lsi_keywords',
        'semantic_entities',
        'search_intent',
        'cluster_pillar_id',
        'geo_target',
        'category',
        'excerpt',
        'meta_description',
        'ai_summary',
        'ai_tldr_summary',
        'schema_json_ld',
        'eeat_score',
        'cta_service_slug',
        'cta_whatsapp_text',
        'published_quota_week',
        'review_status',
        'wa_clicks_count',
        'keyword_stuffing_warning',
        'focus_keyword_count',
        'content',
        'faqs',
        'references',
        'internal_link_recommendations',
        'external_link_recommendations',
        'image',
        'image_alt',
        'image_title',
        'author',
        'reading_time',
        'word_count',
        'seo_quality_score',
        'geo_quality_assessment',
        'quality_status',
        'quality_report',
        'generated_by_agent',
        'published_at',
        'is_published',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'is_published' => 'boolean',
        'generated_by_agent' => 'boolean',
        'faqs' => 'array',
        'references' => 'array',
        'internal_link_recommendations' => 'array',
        'external_link_recommendations' => 'array',
        'geo_quality_assessment' => 'array',
        'quality_report' => 'array',
        'word_count' => 'integer',
        'seo_quality_score' => 'integer',
        'eeat_score' => 'integer',
        'cluster_pillar_id' => 'integer',
        'wa_clicks_count' => 'integer',
        'keyword_stuffing_warning' => 'boolean',
        'focus_keyword_count' => 'integer',
    ];

    public function addSEO(): static
    {
        if (Schema::hasTable('seo')) {
            $this->seo()->create();
        }

        return $this;
    }

    /**
     * Sinkronisasi data SEO dinamis langsung dari hasil riset NGP Agent
     * untuk dirender oleh ralphjsmit/laravel-seo ({!! seo()->for($article) !!}).
     */
    public function getDynamicSEOData(): SEOData
    {
        $canonicalUrl = ! empty($this->slug)
            ? route('articles.show', $this->slug)
            : url()->current();

        $imagePath = ! empty($this->image)
            ? $this->image
            : 'assets/images/hero-technology.webp';

        $absoluteImage = str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')
            ? $imagePath
            : asset(ltrim($imagePath, '/'));

        return new SEOData(
            title: $this->meta_title ?: $this->title,
            description: $this->meta_description ?: $this->excerpt,
            author: $this->author ?: 'PT. Nazwa Graha Pratama',
            image: $absoluteImage,
            url: $canonicalUrl,
            enableTitleSuffix: false,
            published_time: $this->published_at,
            modified_time: $this->updated_at,
            section: $this->category ?: null,
            type: 'article',
            site_name: config('seo.site_name', 'PT. Nazwa Graha Pratama (NazwaGraha)'),
            locale: 'id_ID',
            robots: 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1',
            canonical_url: $canonicalUrl,
        );
    }

    public function clusterPillar(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cluster_pillar_id');
    }

    public function clusterChildren(): HasMany
    {
        return $this->hasMany(self::class, 'cluster_pillar_id');
    }

    public function keywordOpportunity(): HasOne
    {
        return $this->hasOne(NgpAgentKeywordOpportunity::class, 'article_id');
    }

    /**
     * Scope for articles that are currently live and visible to the public.
     * Must be marked as is_published AND published_at <= now() (or null).
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where(function ($q) {
                $q->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }

    /**
     * Scope for articles scheduled to be published in the future.
     */
    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->whereNotNull('published_at')
            ->where('published_at', '>', now());
    }

    /**
     * Check if article is currently scheduled for future publishing.
     */
    public function isScheduled(): bool
    {
        return $this->is_published && $this->published_at && $this->published_at->isFuture();
    }

    /**
     * Check if article is actively live.
     */
    public function isLive(): bool
    {
        return $this->is_published && (! $this->published_at || $this->published_at->isPast());
    }

    /**
     * Get human-readable publication status label.
     */
    public function getStatusLabelAttribute(): string
    {
        if (! $this->is_published) {
            return 'Draft';
        }

        if ($this->isScheduled()) {
            return 'Terjadwal';
        }

        return 'Terbit (Live)';
    }
}
