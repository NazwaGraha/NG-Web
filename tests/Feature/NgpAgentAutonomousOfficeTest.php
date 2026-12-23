<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use App\Services\NgpAgent\ContentMaintainerService;
use App\Services\NgpAgent\Staff\CreativeArtDirector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class NgpAgentAutonomousOfficeTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_maintainer_flags_stale_low_conversion_articles(): void
    {
        $staleArticle = Article::create([
            'title' => 'Artikel Lama Jaringan LAN Bogor',
            'slug' => 'artikel-lama-jaringan-lan-bogor',
            'category' => 'INFRASTRUKTUR IT',
            'meta_title' => 'Meta Title Terlalu Panjang Sekali Hingga Melebihi Batas 65 Karakter Standar Google SEO',
            'meta_description' => 'Terlalu pendek.',
            'excerpt' => 'Ringkasan lama.',
            'content' => '<p>Konten lama tanpa link internal dan tanpa tombol konsultasi.</p>',
            'image' => 'assets/images/hero-technology.webp',
            'is_published' => true,
            'published_at' => now()->subDays(105),
            'wa_clicks_count' => 0,
            'eeat_score' => 60,
        ]);
        Article::where('id', $staleArticle->id)->update(['updated_at' => now()->subDays(100)]);

        $service = app(ContentMaintainerService::class);
        $report = $service->auditPublishedArticles(60, 90);

        $this->assertSame(1, $report['total_published']);
        $this->assertSame(1, $report['needs_maintenance_count']);
        $this->assertSame(1, $report['high_priority_count']);
        $this->assertSame('HIGH', $report['items'][0]['priority']);
        $this->assertNotEmpty($report['items'][0]['reasons']);
        $this->assertNotEmpty($report['items'][0]['recommendations']);
    }

    public function test_artisan_audit_content_command_runs_and_refreshes_keywords(): void
    {
        $this->artisan('ngp:audit-content --refresh-keywords')
            ->assertSuccessful();
    }

    public function test_visual_director_compresses_generated_image_under_1mb(): void
    {
        $director = app(CreativeArtDirector::class);
        $result = $director->generateArticleImage(
            'Jasa Instalasi Jaringan LAN & Wi-Fi Kantor di Bogor',
            'INFRASTRUKTUR IT',
            'test-visual-under-1mb-lan-bogor',
            ['focus_keyword' => 'jasa instalasi jaringan lan bogor'],
            '<h2>1. Akar Masalah Jaringan</h2><p>Penataan kabel UTP Cat6.</p>'
        );

        $fullPath = public_path($result['path']);
        $this->assertFileExists($fullPath);
        $this->assertLessThan(1024 * 1024, File::size($fullPath), 'Ukuran file gambar utama harus < 1 MB');

        // Bersihkan file test sementara
        @unlink($fullPath);
    }

    public function test_executive_dashboard_displays_4_divisions_categories_and_maintenance_panel(): void
    {
        $admin = User::factory()->create();

        Article::create([
            'title' => 'Panduan Website Bisnis Bogor',
            'slug' => 'panduan-website-bisnis-bogor',
            'category' => 'WEBSITE',
            'excerpt' => 'Ringkasan.',
            'content' => '<p>Konten panduan website.</p>',
            'image' => 'assets/images/hero-technology.webp',
            'is_published' => true,
            'published_at' => now()->subDays(75),
            'wa_clicks_count' => 4,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.ngp_agent.index', ['tab' => 'dashboard']));
        $response->assertStatus(200);
        $response->assertSee('Sebaran Kategori Artikel (Rotasi Otonom)', false);
        $response->assertSee('Status 4 Divisi Kantor Digital Otonom', false);
        $response->assertSee('Daftar Artikel Butuh Pemeliharaan (Divisi 4 — Content Maintainer)', false);
    }
}
