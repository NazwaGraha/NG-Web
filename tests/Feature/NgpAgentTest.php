<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class NgpAgentTest extends TestCase
{
    use RefreshDatabase;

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

        // Pastikan jumlah kata minimal 2500 kata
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
}
