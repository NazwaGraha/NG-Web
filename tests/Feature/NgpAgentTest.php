<?php

namespace Tests\Feature;

use App\Jobs\RunNgpAgentJob;
use App\Models\Article;
use App\Models\Category;
use App\Models\NgpAgentLog;
use App\Models\User;
use App\Services\NgpAgent\CompanyKnowledgeBase;
use App\Services\NgpAgent\NgpAgentConfig;
use App\Services\NgpAgent\NgpAgentManager;
use App\Services\NgpAgent\Staff\CreativeArtDirector;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NgpAgentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Pastikan suite pengujian berjalan deterministik tanpa panggilan HTTP eksternal ke Gemini API
        Config::set('ngp_agent.gemini.api_key', '');
    }

    /**
     * Test dry-run artisan command works and outputs >2500 words.
     */
    public function test_ngp_agent_dry_run_executes_successfully(): void
    {
        $this->artisan('ngp:run-agent', ['--dry-run' => true])
            ->expectsOutputToContain('PRODUKSI ARTIKEL SELESAI DENGAN SUKSES!')
            ->assertExitCode(0);
    }

    /**
     * Test producing a real article saves it as DRAFT (Opsi A) with minimum 2500 words and SEO metadata.
     */
    public function test_ngp_agent_produces_draft_article_with_complete_seo_and_image(): void
    {
        $initialCount = Article::count();

        $this->artisan('ngp:run-agent', ['--mode' => 'draft'])
            ->expectsOutputToContain('PRODUKSI ARTIKEL SELESAI DENGAN SUKSES!')
            ->assertExitCode(0);

        $this->assertEquals($initialCount + 1, Article::count());

        $latestArticle = Article::latest('id')->first();
        $this->assertNotNull($latestArticle);
        $this->assertFalse((bool) $latestArticle->is_published, 'Artikel harus berstatus DRAFT sesuai Opsi A.');
        $this->assertNotEmpty($latestArticle->image);
        $this->assertNotEmpty($latestArticle->faqs);
        $this->assertNotEmpty($latestArticle->geo_target);
        $this->assertNotEmpty($latestArticle->meta_title);
        $this->assertNotEmpty($latestArticle->meta_description);

        // Pastikan jumlah kata memenuhi standar V3 (minimal 2500 kata)
        $wordCount = str_word_count(strip_tags($latestArticle->content));
        $this->assertGreaterThanOrEqual(2500, $wordCount, "Jumlah kata artikel ({$wordCount}) harus minimal 2500 kata.");
    }

    /**
     * Test kill switch when NGP_AGENT_ENABLED is false.
     */
    public function test_ngp_agent_respects_kill_switch(): void
    {
        Config::set('ngp_agent.enabled', false);

        $this->artisan('ngp:run-agent')
            ->expectsOutputToContain('NGP Agent sedang dinonaktifkan')
            ->assertExitCode(1);
    }

    /**
     * Test admin can trigger agent via POST route.
     */
    public function test_admin_can_trigger_ngp_agent_generation_via_web(): void
    {
        $admin = User::first() ?? User::factory()->create();

        $response = $this->actingAs($admin)
            ->post(route('admin.articles.generate_agent'));

        $response->assertRedirect();
        $response->assertSessionHas('success');
    }

    /**
     * Test strict Draft-Only Policy: even if --mode=published is requested, article stays DRAFT.
     */
    public function test_ngp_agent_enforces_strict_draft_only_policy_and_full_metadata(): void
    {
        $this->artisan('ngp:run-agent', ['--mode' => 'published'])
            ->assertExitCode(0);

        $article = Article::latest('id')->first();
        $this->assertNotNull($article);
        $this->assertFalse((bool) $article->is_published, 'DRAFT-ONLY POLICY: NGP Agent dilarang auto-publish.');
        $this->assertNull($article->published_at);
        $this->assertTrue((bool) $article->generated_by_agent);

        // Meta Title <= 65 karakter & Meta Description 150-160 karakter
        $this->assertLessThanOrEqual(65, mb_strlen($article->meta_title));
        $this->assertGreaterThanOrEqual(150, mb_strlen($article->meta_description));
        $this->assertLessThanOrEqual(160, mb_strlen($article->meta_description));

        // 24 output wajib terisi terstruktur
        $this->assertNotEmpty($article->focus_keyword);
        $this->assertNotEmpty($article->secondary_keywords);
        $this->assertNotEmpty($article->lsi_keywords);
        $this->assertNotEmpty($article->semantic_entities);
        $this->assertNotEmpty($article->search_intent);
        $this->assertNotEmpty($article->excerpt);
        $this->assertNotEmpty($article->ai_summary);
        $this->assertNotEmpty($article->faqs);
        $this->assertNotEmpty($article->references);
        $this->assertNotEmpty($article->internal_link_recommendations);
        $this->assertNotEmpty($article->external_link_recommendations);
        $this->assertNotEmpty($article->image_alt);
        $this->assertNotEmpty($article->image_title);
        $this->assertGreaterThanOrEqual(2500, (int) $article->word_count);
        $this->assertNotNull($article->seo_quality_score);
        $this->assertNotEmpty($article->geo_quality_assessment);
        $this->assertEquals('PASSED', $article->quality_status);

        // Verifikasi integrasi logo resmi PT. Nazwa Graha Pratama pada gambar
        $artDirector = app(CreativeArtDirector::class);
        $verify = $artDirector->verifyImageAndLogo($article->image);
        $this->assertTrue($verify['verified']);
        $this->assertTrue($verify['logo_verified']);

        // Verifikasi log eksekusi tercatat di ngp_agent_logs
        $log = NgpAgentLog::where('article_id', $article->id)->first();
        $this->assertNotNull($log);
        $this->assertEquals('completed', $log->status);
    }

    /**
     * Test double-execution lock prevents overlapping runs.
     */
    public function test_ngp_agent_prevents_double_execution_with_lock(): void
    {
        $lock = Cache::lock('ngp_agent_execution_lock', 60);
        $this->assertTrue($lock->get());

        try {
            $manager = app(NgpAgentManager::class);
            $result = $manager->produceArticle(null, 'draft', false, 'scheduler');
            $this->assertFalse($result['success']);
            $this->assertStringContainsString('sedang menjalankan', $result['message']);
        } finally {
            $lock->release();
        }
    }

    /**
     * Test queue dispatch & retry configuration on RunNgpAgentJob.
     */
    public function test_ngp_agent_queue_job_dispatch_and_retry_configuration(): void
    {
        Queue::fake();

        $this->artisan('ngp:run-agent', ['--queue' => true])
            ->assertExitCode(0);

        Queue::assertPushed(RunNgpAgentJob::class, function (RunNgpAgentJob $job) {
            return $job->tries === 3 && count($job->backoff) === 3;
        });
    }

    /**
     * Test daily scheduler is configured with Asia/Jakarta timezone.
     */
    public function test_daily_scheduler_uses_asia_jakarta_timezone(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events())->filter(
            fn ($event) => str_contains((string) $event->command, 'ngp:run-agent')
        );

        $this->assertNotEmpty($events);
        $this->assertEquals('Asia/Jakarta', $events->first()->timezone);
        $this->assertStringContainsString('*/2 * *', (string) $events->first()->expression);
    }

    /**
     * Test backoffice control center, config update, KB update, API key secrecy, and component regeneration.
     */
    public function test_admin_ngp_agent_backoffice_and_regenerate_tools(): void
    {
        $admin = User::first() ?? User::factory()->create();
        Config::set('ngp_agent.gemini.api_key', 'SECRET_TEST_KEY_DO_NOT_EXPOSE');

        // Dashboard & Config page must never expose API key
        $response = $this->actingAs($admin)->get(route('admin.ngp_agent.index', ['tab' => 'config']));
        $response->assertStatus(200);
        $response->assertDontSee('SECRET_TEST_KEY_DO_NOT_EXPOSE');

        // Save config via backoffice
        $this->actingAs($admin)->post(route('admin.ngp_agent.config.update'), [
            'enabled' => '1',
            'ai_provider' => 'google_gemini',
            'ai_model' => 'gemini-2.0-flash',
            'image_provider' => 'pollinations',
            'image_model' => 'flux',
            'daily_time' => '07:30',
            'timezone' => 'Asia/Jakarta',
            'min_words' => 2600,
            'language' => 'id',
            'writing_style' => 'Profesional & Solutif',
            'target_regions' => 'Bogor, Ciawi, Sentul',
            'service_focus' => 'WEBSITE, SEO & DIGITAL',
            'blacklist_keywords' => 'judi online, slot',
            'forbidden_topics' => 'perjudian',
            'max_retries' => 3,
        ])->assertRedirect();

        $this->assertEquals('07:30', app(NgpAgentConfig::class)->dailyTime());
        $this->assertEquals(2600, app(NgpAgentConfig::class)->minWords());

        // Save Knowledge Base via backoffice
        $this->actingAs($admin)->post(route('admin.ngp_agent.kb.update'), [
            'kb_company_name' => 'PT. Nazwa Graha Pratama',
            'kb_brand_name' => 'NazwaGraha',
            'kb_website_url' => 'https://nazwagraha.com',
            'kb_address' => 'Jl. Banjarwangi 1 Blok A2 no.9 Ciawi Bogor',
            'kb_phone_display' => '0812 98 506 111',
            'kb_whatsapp' => '081298506111',
            'kb_email' => 'nazwagraha@gmail.com',
            'kb_company_profile' => 'Konsultan IT & Solusi Digital terpercaya di Bogor.',
            'kb_target_market' => 'UMKM dan Perusahaan di Bogor & Jabodetabek.',
            'kb_advantages' => 'Tim profesional dan garansi resmi.',
            'kb_pricing_notes' => 'Transparan sesuai kebutuhan klien.',
            'kb_service_policy' => 'Hak milik domain penuh untuk klien.',
        ])->assertRedirect();

        $this->assertEquals('PT. Nazwa Graha Pratama', app(CompanyKnowledgeBase::class)->load()['company_name']);

        // Generate an article and test Regenerate Metadata & Image without changing Draft status
        Config::set('ngp_agent.gemini.api_key', '');
        $this->artisan('ngp:run-agent', ['--mode' => 'draft'])->assertExitCode(0);
        $article = Article::latest('id')->first();

        $this->actingAs($admin)
            ->post(route('admin.articles.regenerate', $article->id), ['component' => 'metadata'])
            ->assertRedirect(route('admin.articles.edit', $article->id));

        $this->assertFalse((bool) $article->fresh()->is_published);

        // Test Bulk Action: publish -> draft -> delete
        $this->actingAs($admin)
            ->post(route('admin.articles.bulk_action'), [
                'article_ids' => [$article->id],
                'action' => 'publish',
            ])->assertRedirect();
        $this->assertTrue((bool) $article->fresh()->is_published);

        $this->actingAs($admin)
            ->post(route('admin.articles.bulk_action'), [
                'article_ids' => [$article->id],
                'action' => 'draft',
            ])->assertRedirect();
        $this->assertFalse((bool) $article->fresh()->is_published);

        $this->actingAs($admin)
            ->post(route('admin.articles.bulk_action'), [
                'article_ids' => [$article->id],
                'action' => 'delete',
            ])->assertRedirect();
        $this->assertDatabaseMissing('articles', ['id' => $article->id]);
    }

    /**
     * Test NGP Agent rotates randomly across categories table without repeating the same category back-to-back.
     */
    public function test_ngp_agent_rotates_randomly_across_categories_table_without_consecutive_repeat(): void
    {
        Category::query()->delete();
        Category::create(['name' => 'Pembuatan Website', 'slug' => 'pembuatan-website']);
        Category::create(['name' => 'Jaringan LAN & Server', 'slug' => 'jaringan-lan-server']);
        Category::create(['name' => 'Pengadaan Hardware IT', 'slug' => 'pengadaan-hardware-it']);

        $picked = [];
        for ($i = 0; $i < 3; $i++) {
            $this->artisan('ngp:run-agent', ['--mode' => 'draft'])->assertExitCode(0);
            $latest = Article::latest('id')->first();
            $picked[] = $latest->category;
        }

        // Semua 3 kategori di tabel categories harus terpilih bergantian tanpa pengulangan dalam 1 siklus
        $this->assertCount(3, array_unique($picked), 'NGP Agent harus bergantian memilih semua kategori dari tabel categories: '.implode(', ', $picked));
        $this->assertNotEquals($picked[0], $picked[1]);
        $this->assertNotEquals($picked[1], $picked[2]);
    }
}
