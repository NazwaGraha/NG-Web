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
}
