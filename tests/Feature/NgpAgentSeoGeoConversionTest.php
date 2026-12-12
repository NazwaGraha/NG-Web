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

        // 4. Cek 3 tab UI baru di /admin/ngp-agent
        $this->actingAs($admin)->get(route('admin.ngp_agent.index', ['tab' => 'keywords']))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.ngp_agent.index', ['tab' => 'review']))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.ngp_agent.index', ['tab' => 'guardrail']))->assertStatus(200);
    }
}
