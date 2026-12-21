<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use RalphJSmit\Laravel\SEO\Support\HasSEO;
use RalphJSmit\Laravel\SEO\Support\SEOData;

class Service extends Model
{
    use HasSEO;

    protected $fillable = [
        'slug',
        'name',
        'badge',
        'short_description',
        'full_description',
        'price_starting_from',
        'icon_svg',
        'features',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'features' => 'array',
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
        $canonicalUrl = ! empty($this->slug)
            ? url('/'.ltrim($this->slug, '/'))
            : url()->current();

        return new SEOData(
            title: $this->name.' | PT. Nazwa Graha Pratama',
            description: $this->short_description ?: $this->full_description,
            author: 'PT. Nazwa Graha Pratama',
            image: asset('assets/images/hero-jasa-website-bogor.webp'),
            url: $canonicalUrl,
            enableTitleSuffix: false,
            type: 'website',
            site_name: config('seo.site_name', 'PT. Nazwa Graha Pratama (NazwaGraha)'),
            locale: 'id_ID',
            canonical_url: $canonicalUrl,
        );
    }
}
