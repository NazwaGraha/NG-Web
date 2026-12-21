<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GscIndexingHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_core_public_pages_return_200_without_5xx(): void
    {
        $routes = [
            '/',
            '/jasa-pembuatan-website-murah',
            '/jasa-seo-murah',
            '/instalasi-jaringan-lan',
            '/pengadaan-komputer',
            '/konsultan-it-maintenance',
            '/berita',
            '/contact-us',
            '/sitemap.xml',
            '/llms.txt',
        ];

        foreach ($routes as $uri) {
            $response = $this->get($uri);
            $response->assertStatus(200);
        }
    }

    public function test_berita_handles_malformed_array_query_params_without_500(): void
    {
        $response = $this->get('/berita?q[]=laravel&category[]=WEBSITE&page[]=invalid');
        $response->assertStatus(200);
    }

    public function test_berita_filtered_page_uses_noindex_and_clean_canonical(): void
    {
        $response = $this->get('/berita?q=website');
        $response->assertStatus(200);
        $response->assertSee('<meta name="robots" content="noindex, follow">', false);
        $response->assertSee('<link rel="canonical" href="'.route('articles.index').'">', false);
    }

    public function test_berita_paginated_page_uses_self_referencing_canonical(): void
    {
        $response = $this->get('/berita?page=2');
        $response->assertStatus(200);
        $response->assertSee('<link rel="canonical" href="'.route('articles.index', ['page' => 2]).'">', false);
    }

    public function test_get_inquiry_redirects_301_to_contact_and_robots_txt_allows_it(): void
    {
        $this->get('/inquiry')
            ->assertStatus(301)
            ->assertRedirect(route('contact.index'));

        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringNotContainsString('Disallow: /inquiry', $robots);
        $this->assertStringContainsString('Disallow: /admin/', $robots);
    }

    public function test_missing_static_files_return_404_instead_of_hitting_article_slug(): void
    {
        $this->get('/nonexistent-asset.txt')->assertStatus(404);
        $this->get('/wp-login.php')->assertStatus(404);
    }

    public function test_laravel_seo_renders_single_unique_head_tags_for_article_and_refresh_knowledge_succeeds(): void
    {
        $this->artisan('ngp:refresh-knowledge')->assertSuccessful();

        $article = \App\Models\Article::create([
            'title' => 'Panduan Jasa Pembuatan Website Laravel Bogor 2027',
            'slug' => 'panduan-jasa-pembuatan-website-laravel-bogor-2027',
            'meta_title' => 'Jasa Pembuatan Website Laravel Bogor 2027 | NazwaGraha',
            'meta_description' => 'Butuh jasa pembuatan website Laravel cepat dan aman di Bogor? PT. Nazwa Graha Pratama siap bantu dari desain hingga SEO. Konsultasi gratis via WA sekarang!',
            'focus_keyword' => 'jasa pembuatan website laravel bogor',
            'category' => 'WEBSITE',
            'excerpt' => 'Panduan lengkap memilih jasa pembuatan website Laravel di Bogor.',
            'content' => '<p>Konten panduan jasa pembuatan website Laravel Bogor oleh PT. Nazwa Graha Pratama.</p>',
            'image' => 'assets/images/hero-technology.webp',
            'author' => 'PT. Nazwa Graha Pratama',
            'is_published' => true,
            'published_at' => now()->subHour(),
            'schema_json_ld' => json_encode([
                '@context' => 'https://schema.org',
                '@graph' => [
                    ['@type' => 'Article', 'headline' => 'Panduan Jasa Pembuatan Website Laravel Bogor 2027'],
                    ['@type' => 'FAQPage', 'mainEntity' => []],
                    ['@type' => 'LocalBusiness', 'name' => 'PT. Nazwa Graha Pratama'],
                ],
            ]),
        ]);

        $response = $this->get('/panduan-jasa-pembuatan-website-laravel-bogor-2027');
        $response->assertStatus(200);
        $html = $response->getContent();

        $this->assertSame(1, preg_match_all('/<title\b/i', $html), 'Tag <title> tidak boleh ganda');
        $this->assertSame(1, preg_match_all('/<meta\s+name="description"/i', $html), 'Tag meta description tidak boleh ganda');
        $this->assertSame(1, preg_match_all('/<link\s+rel="canonical"/i', $html), 'Tag canonical tidak boleh ganda');
        $this->assertSame(1, preg_match_all('/<meta\s+property="og:title"/i', $html), 'Tag og:title tidak boleh ganda');
        $this->assertSame(1, preg_match_all('/<meta\s+name="twitter:title"/i', $html), 'Tag twitter:title tidak boleh ganda');
        $this->assertStringContainsString('Jasa Pembuatan Website Laravel Bogor 2027 | NazwaGraha', $html);
        $this->assertStringContainsString('"@type": "FAQPage"', $html);
    }
}
