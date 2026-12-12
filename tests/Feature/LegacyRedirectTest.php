<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_service_and_page_urls_301_redirect_to_relevant_pages(): void
    {
        $this->get('/layanan/servis-troubleshooting-komputer')
            ->assertRedirect(route('services.maintenance'))
            ->assertStatus(301);

        $this->get('/layanan/pembuatan-website')
            ->assertRedirect(route('services.website'))
            ->assertStatus(301);

        $this->get('/layanan/jaringan-lan-server')
            ->assertRedirect(route('services.network'))
            ->assertStatus(301);

        $this->get('/layanan/optimasi-seo-geo')
            ->assertRedirect(route('services.seo'))
            ->assertStatus(301);

        $this->get('/bantuan')
            ->assertRedirect(route('contact.index'))
            ->assertStatus(301);

        $this->get('/tentang-kami')
            ->assertRedirect(route('home'))
            ->assertStatus(301);

        $this->get('/artikel?kategori=jaringan-lan-server')
            ->assertRedirect(route('articles.index'))
            ->assertStatus(301);
    }

    public function test_unknown_public_urls_301_redirect_to_home_while_missing_static_assets_stay_404(): void
    {
        $this->get('/halaman-lama-tidak-ada-sama-sekali')
            ->assertRedirect(route('home'))
            ->assertStatus(301);

        $this->get('/folder-lama/sub-halaman/tidak-ada')
            ->assertRedirect(route('home'))
            ->assertStatus(301);

        $this->get('/assets/images/file-tidak-ada.webp')
            ->assertStatus(404);
    }
}
