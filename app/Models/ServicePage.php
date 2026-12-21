<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use RalphJSmit\Laravel\SEO\Support\HasSEO;
use RalphJSmit\Laravel\SEO\Support\SEOData;

class ServicePage extends Model
{
    use HasSEO;

    protected $table = 'service_pages';

    protected $fillable = [
        'slug',
        'service_title',
        'eyebrow',
        'hero_h1',
        'hero_lead',
        'hero_image',
        'hero_badges',
        'pricing_packages',
        'comparison_data',
        'faq_items',
        'meta_title',
        'meta_description',
        'focus_keyword',
        'is_active',
    ];

    protected $casts = [
        'hero_badges' => 'array',
        'pricing_packages' => 'array',
        'comparison_data' => 'array',
        'faq_items' => 'array',
        'is_active' => 'boolean',
    ];

    public function addSEO(): static
    {
        if (Schema::hasTable('seo')) {
            $this->seo()->create();
        }

        return $this;
    }

    public function getDynamicSEOData(): SEOData
    {
        $slugToPath = [
            'website' => '/jasa-pembuatan-website-murah',
            'seo' => '/jasa-seo-murah',
            'network' => '/instalasi-jaringan-lan',
            'hardware' => '/pengadaan-komputer',
            'maintenance' => '/konsultan-it-maintenance',
        ];

        $path = $slugToPath[$this->slug] ?? ('/'.ltrim((string) $this->slug, '/'));
        $canonicalUrl = url($path);

        $imagePath = ! empty($this->hero_image)
            ? $this->hero_image
            : 'assets/images/hero-jasa-website-bogor.webp';

        $absoluteImage = str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')
            ? $imagePath
            : asset(ltrim($imagePath, '/'));

        return new SEOData(
            title: $this->meta_title ?: ($this->service_title.' | NazwaGraha'),
            description: $this->meta_description ?: $this->hero_lead,
            author: 'PT. Nazwa Graha Pratama',
            image: $absoluteImage,
            url: $canonicalUrl,
            enableTitleSuffix: false,
            type: 'website',
            site_name: config('seo.site_name', 'PT. Nazwa Graha Pratama (NazwaGraha)'),
            locale: 'id_ID',
            robots: 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1',
            canonical_url: $canonicalUrl,
        );
    }
}
