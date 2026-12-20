<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\NgpAgentKeywordOpportunity;
use App\Models\User;
use App\Services\NgpAgent\EeatAntiSpamGuardrailService;
use App\Services\NgpAgent\IntentKeywordStrategistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NgpAgentSeoGeoConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_intent_keyword_strategist_generates_5_local_opportunities_without_cannibalization(): void
    {
        $service = app(IntentKeywordStrategistService::class);
        $created = $service->generateOpportunities(5);

        $this->assertCount(5, $created);
        $this->assertEquals(5, NgpAgentKeywordOpportunity::count());
        foreach ($created as $opp) {
            $this->assertContains($opp->intent, ['transactional', 'commercial']);
            $this->assertEquals('suggested', $opp->status);
        }
    }

    public function test_ngp_agent_generates_pending_review_article_with_tldr_schema_eeat_and_cro_whatsapp(): void
    {
        Config::set('ngp_agent.gemini.api_key', '');
        $this->artisan('ngp:run-agent', ['--mode' => 'draft'])->assertExitCode(0);

        $article = Article::latest('id')->first();
        $this->assertNotNull($article);
        $this->assertFalse((bool) $article->is_published);
        $this->assertEquals('pending_review', $article->review_status);

        // AI TL;DR Summary 45-60 kata
        $tldrWords = str_word_count(strip_tags((string) $article->ai_tldr_summary));
        $this->assertGreaterThanOrEqual(45, $tldrWords);
        $this->assertLessThanOrEqual(60, $tldrWords);

        // Schema JSON-LD valid dengan Article, FAQPage, dan LocalBusiness
        $decoded = json_decode((string) $article->schema_json_ld, true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('@graph', $decoded);
        $types = array_column($decoded['@graph'], '@type');
        $this->assertContains('Article', $types);
        $this->assertContains('LocalBusiness', $types);
        $this->assertContains('FAQPage', $types);

        // E-E-A-T score & CRO WhatsApp mid/end CTA boxes
        $this->assertGreaterThanOrEqual(80, (int) $article->eeat_score);
        $this->assertNotEmpty($article->cta_service_slug);
        $this->assertStringContainsString('Halo NGP, saya membaca panduan', (string) $article->cta_whatsapp_text);
        $this->assertStringContainsString('data-ngp-cro-cta="mid"', $article->content);
        $this->assertStringContainsString('data-ngp-cro-cta="end"', $article->content);
    }

    public function test_llms_txt_and_indexnow_verification_and_approve_publish_ping(): void
    {
        Config::set('ngp_agent.gemini.api_key', '');
        Config::set('ngp_agent.indexnow_key', 'ngp-test-indexnow-key-2026');
        Http::fake([
            'https://api.indexnow.org/indexnow' => Http::response(['ok' => true], 200),
        ]);

        $admin = User::first() ?? User::factory()->create();

        // 1. Cek /llms.txt
        $this->get('/llms.txt')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertSee('PT. Nazwa Graha Pratama')
            ->assertSee('Layanan Utama');

        // 2. Cek /{INDEXNOW_KEY}.txt
        $this->get('/ngp-test-indexnow-key-2026.txt')
            ->assertStatus(200)
            ->assertSee('ngp-test-indexnow-key-2026');

        // 3. Buat Draft & Approve & Publish -> harus trigger IndexNow ping
        $this->artisan('ngp:run-agent', ['--mode' => 'draft'])->assertExitCode(0);
        $article = Article::latest('id')->first();

        $this->actingAs($admin)
            ->post(route('admin.ngp_agent.articles.approve_publish', $article->id))
            ->assertRedirect();

        $fresh = $article->fresh();
        $this->assertTrue((bool) $fresh->is_published);
        $this->assertEquals('published', $fresh->review_status);
        $this->assertEquals(app(EeatAntiSpamGuardrailService::class)->currentQuotaWeek(), $fresh->published_quota_week);

        Http::assertSent(fn ($req) => $req->url() === 'https://api.indexnow.org/indexnow'
            && $req['key'] === 'ngp-test-indexnow-key-2026');

        // 3b. Pastikan file fisik public/llms.txt otomatis diperbarui saat approve & publish
        $this->assertFileExists(public_path('llms.txt'));
        $this->assertStringContainsString($fresh->title, (string) file_get_contents(public_path('llms.txt')));

        // 3c. Uji command manual php artisan ngp:generate-llms
        $this->artisan('ngp:generate-llms')
            ->expectsOutputToContain('File public/llms.txt berhasil dibuat/diperbarui')
            ->assertExitCode(0);

        // 4. Cek 3 tab UI baru di /admin/ngp-agent
        $this->actingAs($admin)->get(route('admin.ngp_agent.index', ['tab' => 'keywords']))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.ngp_agent.index', ['tab' => 'review']))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.ngp_agent.index', ['tab' => 'guardrail']))->assertStatus(200);
    }

    public function test_v2_anti_stuffing_linter_faq_schema_4_items_smart_internal_links_and_wa_click_tracking(): void
    {
        Config::set('ngp_agent.gemini.api_key', '');
        $admin = User::first() ?? User::factory()->create();

        // Buat 1 artikel pilar published agar auto-internal linking punya target artikel pilar
        Article::create([
            'title' => 'Panduan Keamanan Website Bisnis di Bogor',
            'slug' => 'panduan-keamanan-website-bisnis-di-bogor',
            'category' => 'WEBSITE',
            'excerpt' => 'Ringkasan panduan keamanan website bisnis.',
            'content' => '<p>Konten artikel pilar keamanan website.</p>',
            'focus_keyword' => 'keamanan website bisnis',
            'image' => 'assets/images/logo-nazwagraha.webp',
            'is_published' => true,
            'published_at' => now()->subDay(),
        ]);

        // 1. Uji System Prompt Guardrail V3 (Anti-Stuffing, >=2.500 kata, 4-5 FAQ, FAQPage Schema JSON-LD)
        $writer = app(\App\Services\NgpAgent\Staff\SeniorContentWriter::class);
        $guardrailPrompt = $writer->buildAntiStuffingConversionGuardrail('jasa website bogor', 'Jasa Website Bogor', 'Bogor & Sukabumi');
        $this->assertStringContainsString('kaidah EYD', $guardrailPrompt);
        $this->assertStringContainsString('Evaluasi 30-60-90 Hari', $guardrailPrompt);
        $this->assertStringContainsString('minimal 2.500 kata', $guardrailPrompt);
        $this->assertStringContainsString('FAQPage Schema JSON-LD', $guardrailPrompt);

        // 1b. Uji linter keyword stuffing langsung (> 6 kali harus warning = true)
        $guardrail = app(EeatAntiSpamGuardrailService::class);
        $stuffedHtml = str_repeat('<p>Gunakan jasa website bogor terpercaya untuk bisnis Anda.</p>', 7);
        $lintStuffed = $guardrail->lintKeywordStuffing('Panduan Jasa Website Bogor', $stuffedHtml, 'jasa website bogor');
        $this->assertGreaterThan(6, $lintStuffed['count']);
        $this->assertTrue($lintStuffed['warning']);

        // 2. Jalankan NGP Agent V2 dan verifikasi anti-stuffing, 4 FAQ Schema, dan 2-3 internal link
        $this->artisan('ngp:run-agent', ['--mode' => 'draft'])->assertExitCode(0);
        $article = Article::latest('id')->first();

        $this->assertNotNull($article);
        $this->assertFalse((bool) $article->keyword_stuffing_warning, 'Artikel V2 tidak boleh memicu peringatan keyword stuffing.');
        $this->assertLessThanOrEqual(6, (int) $article->focus_keyword_count);

        // Pastikan tidak ada boilerplate generik V1
        $this->assertStringNotContainsString('Evaluasi 30-60-90 Hari', $article->content);

        // Pastikan 2-3 internal link cerdas disisipkan
        $internalLinkCount = substr_count($article->content, 'data-ngp-internal-link="1"');
        $this->assertGreaterThanOrEqual(2, $internalLinkCount);
        $this->assertLessThanOrEqual(3, $internalLinkCount);

        // Pastikan FAQPage Schema mengekstrak 4-5 pasang Q&A dari konten FAQ
        $decoded = json_decode((string) $article->schema_json_ld, true);
        $faqNode = collect($decoded['@graph'] ?? [])->firstWhere('@type', 'FAQPage');
        $this->assertNotNull($faqNode);
        $this->assertGreaterThanOrEqual(4, count($faqNode['mainEntity'] ?? []));
        $this->assertLessThanOrEqual(5, count($faqNode['mainEntity'] ?? []));

        // 3. Publikasikan dan uji pelacakan klik WhatsApp (Order Attribution Tracking)
        $article->update(['is_published' => true, 'published_at' => now()]);
        $opp = NgpAgentKeywordOpportunity::create([
            'keyword' => $article->focus_keyword ?: 'jasa website bogor',
            'intent' => 'transactional',
            'target_location' => 'Bogor & Sukabumi',
            'priority_score' => 92,
            'status' => 'published',
            'article_id' => $article->id,
        ]);

        // Pastikan halaman publik artikel memuat JSON-LD dan script track-wa-click
        $this->get(route('articles.show', $article->slug))
            ->assertStatus(200)
            ->assertSee('FAQPage')
            ->assertSee('track-wa-click');

        // Kirim 2 klik ke POST /api/articles/{article}/track-wa-click
        $this->postJson(route('api.articles.track_wa_click', $article->id))
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'wa_clicks_count' => 1]);

        $this->postJson(route('api.articles.track_wa_click', $article->id))
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'wa_clicks_count' => 2]);

        $this->assertEquals(2, (int) $article->fresh()->wa_clicks_count);
        $this->assertEquals(2, (int) $opp->fresh()->wa_clicks_count);

        // Pastikan dashboard admin menampilkan kolom Klik WA & angka 2
        $this->actingAs($admin)
            ->get(route('admin.ngp_agent.index', ['tab' => 'dashboard']))
            ->assertStatus(200)
            ->assertSee('Klik WA');

        // 4. Regresi klasifikasi topik kustom: "tips memperbaiki PC Intel Core I3 Blank" TIDAK boleh masuk INFRASTRUKTUR IT (karena substring "lan" di "blank")
        $this->assertEquals(
            'KONSULTAN IT',
            \App\Services\NgpAgent\Staff\KeywordStrategist::resolveDomainKey('tips memperbaiki PC Intel Core I3 Blank')
        );

        // 5. Uji Auto-Archive keyword >5 hari & Restore ke daftar Aktif
        $staleOpp = NgpAgentKeywordOpportunity::create([
            'keyword' => 'jasa jaringan lama ciawi',
            'intent' => 'transactional',
            'target_location' => 'Ciawi, Bogor',
            'priority_score' => 85,
            'status' => 'suggested',
            'article_id' => null,
        ]);
        \Illuminate\Support\Facades\DB::table('ngp_agent_keyword_opportunities')
            ->where('id', $staleOpp->id)
            ->update(['created_at' => now()->subDays(6)]);

        $this->actingAs($admin)
            ->get(route('admin.ngp_agent.index', ['tab' => 'keywords']))
            ->assertStatus(200)
            ->assertSee('Tanggal Dibuat')
            ->assertDontSee('jasa jaringan lama ciawi');

        $this->assertNotNull($staleOpp->fresh()->archived_at);

        $this->actingAs($admin)
            ->get(route('admin.ngp_agent.index', ['tab' => 'keywords', 'kw_view' => 'archived']))
            ->assertStatus(200)
            ->assertSee('jasa jaringan lama ciawi');

        $this->actingAs($admin)
            ->post(route('admin.ngp_agent.keywords.restore', $staleOpp->id))
            ->assertRedirect();

        $this->assertNull($staleOpp->fresh()->archived_at);
    }
}
