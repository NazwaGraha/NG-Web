<?php

namespace Tests\Feature;

use App\Models\Inquiry;
use App\Models\LeadEvent;
use App\Models\User;
use App\Services\NgpAgent\LeadQualifierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadTrackingAndQualifierTest extends TestCase
{
    use RefreshDatabase;

    public function test_track_lead_endpoint_records_event(): void
    {
        $response = $this->postJson('/api/track-lead', [
            'service_type' => 'Instalasi Jaringan LAN',
            'source_url' => 'https://nazwagraha.com/instalasi-jaringan-lan',
            'cta_label' => 'card_jaringan_survey',
        ]);

        $response->assertStatus(200)->assertJson(['ok' => true]);

        $this->assertDatabaseHas('lead_events', [
            'service_type' => 'Instalasi Jaringan LAN',
            'cta_label' => 'card_jaringan_survey',
        ]);
    }

    public function test_lead_qualifier_scores_bogor_onsite_corporate_lead_as_hot(): void
    {
        $qualifier = app(LeadQualifierService::class);
        $result = $qualifier->qualify([
            'name' => 'Pak Hendra',
            'service_name' => 'Instalasi Jaringan (LAN) & Wi-Fi',
            'company_name' => 'PT Maju Industri',
            'budget_range' => '3 Juta - 5 Juta',
            'message' => 'Butuh tarik 20 titik kabel Cat6 dan setting MikroTik di pabrik Ciawi Bogor.',
        ]);

        $this->assertSame('Hot', $result['priority']);
        $this->assertSame('Instalasi Jaringan LAN', $result['service_type']);
        $this->assertStringContainsString('GRATIS survey', $result['reply_draft']);
    }

    public function test_inquiry_form_qualifies_lead_and_records_lead_event(): void
    {
        $response = $this->post(route('inquiry.store'), [
            'name' => 'Ibu Rina',
            'whatsapp' => '081234567890',
            'service_name' => 'Instalasi Jaringan (LAN) & Wi-Fi',
            'company_name' => 'CV Sukses Sentul',
            'budget_range' => '3 Juta - 5 Juta',
            'message' => 'Request survey jaringan kantor 15 titik di Sentul Bogor.',
        ]);

        $response->assertStatus(302);
        $inquiry = Inquiry::latest('id')->first();
        $this->assertNotNull($inquiry);
        $this->assertSame('Hot', $inquiry->lead_priority);
        $this->assertNotEmpty($inquiry->ai_reply_draft);

        $this->assertDatabaseHas('lead_events', [
            'service_type' => 'Instalasi Jaringan LAN',
            'cta_label' => 'form_submit',
        ]);
    }

    public function test_mini_estimator_and_admin_lead_dashboard_render_cleanly(): void
    {
        $this->get('/')->assertStatus(200)->assertSee('id="mini-estimasi"', false);
        $this->get('/instalasi-jaringan-lan')->assertStatus(200)->assertSee('id="mini-estimasi"', false);

        LeadEvent::create([
            'service_type' => 'Instalasi Jaringan LAN',
            'source_url' => 'https://nazwagraha.com/instalasi-jaringan-lan',
            'cta_label' => 'mini_estimator_wa',
            'created_at' => now(),
        ]);

        $admin = User::factory()->create();
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertStatus(200)
            ->assertSee('Statistik Klik WhatsApp &amp; Sumber Lead per Layanan', false)
            ->assertSee('Instalasi Jaringan LAN');
    }
}
