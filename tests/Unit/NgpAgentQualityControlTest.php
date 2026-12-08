<?php

namespace Tests\Unit;

use App\Services\NgpAgent\Staff\QualityControlAuditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NgpAgentQualityControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_qc_auditor_flags_short_content_and_invalid_meta_lengths(): void
    {
        $auditor = app(QualityControlAuditor::class);

        $report = $auditor->evaluate(
            topicData: ['title' => 'Jasa Pembuatan Website Murah di Bogor'],
            contentHtml: '<h2>Pendahuluan</h2><p>Konten terlalu singkat tentang website.</p>',
            metaData: [
                'focus_keyword' => 'jasa pembuatan website murah di bogor',
                'meta_title' => str_repeat('Judul Terlalu Panjang ', 5),
                'meta_description' => 'Terlalu pendek',
                'excerpt' => 'Ringkasan',
                'ai_summary' => 'Singkat',
                'semantic_entities' => '',
                'faqs' => [],
            ],
            imageData: [
                'path' => 'assets/images/missing.webp',
                'verified' => false,
                'logo_verified' => false,
                'verification_error' => 'File tidak ditemukan',
            ]
        );

        $this->assertEquals(QualityControlAuditor::STATUS_FAILED, $report['status']);
        $this->assertFalse($report['checks']['qc2_word_count']['passed']);
        $this->assertFalse($report['checks']['qc4_seo_validation']['passed']);
        $this->assertFalse($report['checks']['qc9_image_validation']['passed']);
        $this->assertNotEmpty($report['critical_failures']);
    }
}
