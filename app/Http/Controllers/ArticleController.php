<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\NgpAgentKeywordOpportunity;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ArticleController extends Controller
{
    /**
     * Get baseline site settings with database overlay.
     */
    private function getCommonSettings(): array
    {
        $settings = [
            'site_name' => 'NazwaGraha',
            'tagline' => 'Jasa Pembuatan Website Murah & Konsultan IT Murah',
            'phone' => '081298506111',
            'phone_display' => '0812 98 506 111',
            'whatsapp' => '081298506111',
            'email' => 'nazwagraha@gmail.com',
            'address' => 'Jl. Banjarwangi 1 Blok A2 no.9 RT.2 RW.2 Banjarwangi Ciawi Bogor, Jawa Barat',
            'subdistrict' => 'Ciawi',
            'city' => 'Bogor',
            'province' => 'Jawa Barat',
            'postal_code' => '16720',
            'country' => 'ID',
            'geo_latitude' => '-6.6698',
            'geo_longitude' => '106.8532',
            'geo_region' => 'ID-JB',
            'geo_placename' => 'Bogor, Jawa Barat',
            'ga_measurement_id' => env('GA_MEASUREMENT_ID', 'G-5GYSVPFZ48'),
        ];

        try {
            if (Schema::hasTable('site_settings')) {
                $dbSettings = SiteSetting::allKeyed();
                $settings = array_merge($settings, array_filter($dbSettings));
            }
        } catch (\Throwable $e) {
            // fallback
        }

        return $settings;
    }

    /**
     * Display paginated articles index (News & Events) with search and category filters.
     */
    public function index(Request $request)
    {
        $settings = $this->getCommonSettings();
        $settings['meta_title'] = 'Wawasan, Berita & Edukasi Teknologi IT Terkini | NazwaGraha';
        $settings['meta_description'] = 'Kumpulan artikel panduan jasa pembuatan website murah, strategi SEO ranking 1, instalasi jaringan LAN, pengadaan PC kantor, dan maintenance IT di Bogor & Ciawi.';

        // Amankan query string dari input array (mencegah TypeError / HTTP 500 dari bot/crawler)
        $rawSearch = $request->query('q', '');
        $search = is_scalar($rawSearch) ? trim((string) $rawSearch) : '';

        $rawCategory = $request->query('category', '');
        $category = is_scalar($rawCategory) ? trim((string) $rawCategory) : '';

        $rawPage = $request->query('page', 1);
        $page = is_scalar($rawPage) && is_numeric($rawPage) && (int) $rawPage > 1 ? (int) $rawPage : 1;

        $isFiltered = $search !== '' || ($category !== '' && strtolower($category) !== 'semua');

        // Halaman filter pencarian/kategori di-noindex agar tidak memicu duplikat kanonis di GSC
        $settings['meta_robots'] = $isFiltered
            ? 'noindex, follow'
            : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

        $settings['canonical_url'] = (! $isFiltered && $page > 1)
            ? route('articles.index', ['page' => $page])
            : route('articles.index');

        $query = Article::published();

        // Filter by search query
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('excerpt', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        // Filter by category
        if ($category !== '' && strtolower($category) !== 'semua') {
            $query->where('category', $category);
        }

        // 9 records per page
        $articles = $query->orderByDesc('published_at')
            ->paginate(9, ['*'], 'page', $page)
            ->withQueryString();

        $categories = [
            'Semua',
            'WEBSITE',
            'SEO & DIGITAL',
            'INFRASTRUKTUR IT',
            'KONSULTAN IT',
            'HARDWARE PC',
        ];

        // Schema JSON-LD for Collection Page
        $schemaCollection = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => 'Wawasan, Berita & Edukasi Teknologi NazwaGraha',
            'description' => $settings['meta_description'],
            'url' => route('articles.index'),
            'publisher' => [
                '@type' => 'LocalBusiness',
                '@id' => url('/').'#localbusiness',
                'name' => 'PT. Nazwa Graha Pratama',
                'url' => url('/'),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => asset('assets/images/logo-nazwagraha.webp'),
                ],
            ],
        ];

        $schemaBreadcrumb = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Beranda',
                    'item' => url('/'),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => 'News & Events',
                    'item' => route('articles.index'),
                ],
            ],
        ];

        return view('articles-index', compact(
            'articles',
            'categories',
            'search',
            'category',
            'settings',
            'schemaCollection',
            'schemaBreadcrumb'
        ));
    }

    /**
     * Display a single SEO & GEO optimized article.
     */
    public function show(string $slug)
    {
        $articleQuery = Article::where('slug', $slug);
        if (! auth()->check()) {
            $articleQuery->published();
        }
        $article = $articleQuery->first();

        if (! $article) {
            // Jika slug merupakan artikel Draft/Terjadwal yang memang ada di DB, tetap jaga privasi dengan 404
            if (! auth()->check() && Article::where('slug', $slug)->exists()) {
                abort(404);
            }

            // Jika URL memang tidak ada sama sekali (misal halaman lama / typo), redirect 301 ke halaman utama
            return redirect()->route('home', [], 301);
        }

        $settings = $this->getCommonSettings();

        // Custom Article Meta Tags
        $settings['meta_title'] = $article->meta_title ?: ($article->title.' | NazwaGraha');
        $settings['meta_description'] = $article->meta_description ?: $article->excerpt;
        $settings['canonical_url'] = route('articles.show', $article->slug);
        $settings['focus_keyword'] = $article->focus_keyword ?: 'jasa pembuatan website murah bogor';
        $settings['geo_target'] = $article->geo_target ?: 'Bogor, Ciawi, Jawa Barat';

        // Build rich keyword list (Focus + Secondary + LSI + GEO) secara aman tanpa risiko Array to string conversion
        $rawKeywordParts = [
            $article->focus_keyword,
            $article->secondary_keywords,
            $article->lsi_keywords,
            $article->geo_target,
            'jasa website murah',
            'konsultan it bogor',
        ];
        $keywordParts = [];
        foreach ($rawKeywordParts as $part) {
            if (is_array($part)) {
                $joined = implode(', ', array_filter(array_map(fn ($item) => is_scalar($item) ? trim((string) $item) : '', $part)));
                if ($joined !== '') {
                    $keywordParts[] = $joined;
                }
            } elseif (is_scalar($part) && trim((string) $part) !== '') {
                $keywordParts[] = trim((string) $part);
            }
        }
        $settings['all_keywords'] = implode(', ', $keywordParts);
        $articleImageUrl = asset($article->image ?: 'assets/images/hero-technology.webp');

        // Related articles
        $relatedArticles = Article::published()
            ->where('id', '!=', $article->id)
            ->orderByDesc('published_at')
            ->take(3)
            ->get();

        // 1. Article Schema JSON-LD (Google Rich Snippets)
        $schemaArticle = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => route('articles.show', $article->slug),
            ],
            'headline' => $article->title,
            'description' => $article->meta_description ?: $article->excerpt,
            'image' => $articleImageUrl,
            'author' => [
                '@type' => 'Person',
                'name' => $article->author ?: 'Tim NazwaGraha',
                'url' => url('/'),
            ],
            'publisher' => [
                '@type' => 'LocalBusiness',
                '@id' => url('/').'#localbusiness',
                'name' => 'PT. Nazwa Graha Pratama',
                'url' => url('/'),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => asset('assets/images/logo-nazwagraha.webp'),
                ],
            ],
            'datePublished' => $article->published_at ? $article->published_at->toIso8601String() : now()->toIso8601String(),
            'dateModified' => $article->updated_at ? $article->updated_at->toIso8601String() : now()->toIso8601String(),
            'articleSection' => $article->category,
            'keywords' => $settings['all_keywords'],
        ];

        // 2. Breadcrumb Schema
        $schemaBreadcrumb = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Beranda',
                    'item' => url('/'),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => 'Edukasi & Berita IT',
                    'item' => route('articles.index'),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 3,
                    'name' => $article->title,
                    'item' => route('articles.show', $article->slug),
                ],
            ],
        ];

        // 3. FAQPage Schema (Google Rich Snippets & AI Search Crawlers)
        $schemaFaq = null;
        if (! empty($article->faqs) && is_array($article->faqs)) {
            $faqElements = [];
            foreach ($article->faqs as $f) {
                if (! empty($f['question']) && ! empty($f['answer'])) {
                    $faqElements[] = [
                        '@type' => 'Question',
                        'name' => $f['question'],
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => strip_tags($f['answer']),
                        ],
                    ];
                }
            }
            if (! empty($faqElements)) {
                $schemaFaq = [
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    'mainEntity' => $faqElements,
                ];
            }
        }

        return view('article-detail', compact(
            'article',
            'settings',
            'relatedArticles',
            'schemaArticle',
            'schemaBreadcrumb',
            'schemaFaq'
        ));
    }

    /**
     * Endpoint ringan pelacakan konversi klik WhatsApp per artikel (Order Attribution Tracking).
     */
    public function trackWaClick(Article $article): JsonResponse
    {
        if (Schema::hasColumn('articles', 'wa_clicks_count')) {
            $article->increment('wa_clicks_count');
        }

        if (
            Schema::hasTable('ngp_agent_keyword_opportunities')
            && Schema::hasColumn('ngp_agent_keyword_opportunities', 'wa_clicks_count')
        ) {
            NgpAgentKeywordOpportunity::where('article_id', $article->id)
                ->increment('wa_clicks_count');
        }

        return response()->json([
            'ok' => true,
            'article_id' => $article->id,
            'wa_clicks_count' => (int) ($article->fresh()->wa_clicks_count ?? 0),
        ]);
    }
}
