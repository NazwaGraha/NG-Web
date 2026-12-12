<?php

namespace App\Services\NgpAgent;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;

class CroWhatsappInjectorService
{
    public function __construct(
        protected CompanyKnowledgeBase $knowledgeBase
    ) {}

    /**
     * Nomor WhatsApp konversi default (dapat dikonfigurasi di tab Guardrail & IndexNow).
     */
    public function conversionWhatsappNumber(): string
    {
        try {
            if (Schema::hasTable('site_settings')) {
                $val = trim((string) SiteSetting::where('key', 'ngp_agent_conversion_whatsapp')->value('value'));
                if ($val !== '') {
                    return preg_replace('/[^0-9]/', '', $val);
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }

        return preg_replace('/[^0-9]/', '', (string) ($this->knowledgeBase->load()['whatsapp'] ?? '081298506111'));
    }

    /**
     * Susun teks pra-isi WhatsApp dinamis sesuai judul artikel & wilayah target.
     */
    public function buildPrefilledMessage(string $title, string $geoTarget = 'Bogor'): string
    {
        $shortGeo = trim(explode(',', $geoTarget)[0] ?? 'Bogor');

        return "Halo NGP, saya membaca panduan {$title} dan ingin konsultasi untuk kantor kami di {$shortGeo}.";
    }

    /**
     * Sisipkan kotak Call-to-Action (CTA) WhatsApp di TENGAH dan AKHIR artikel secara otomatis (idempotent).
     */
    public function injectIntoHtml(string $contentHtml, string $title, string $serviceSlug, string $geoTarget = 'Bogor'): array
    {
        $waRaw = $this->conversionWhatsappNumber();
        $waIntl = str_starts_with($waRaw, '62') ? $waRaw : '62'.ltrim($waRaw, '0');
        $prefilledText = $this->buildPrefilledMessage($title, $geoTarget);
        $waUrl = 'https://wa.me/'.$waIntl.'?text='.rawurlencode($prefilledText);
        $safeTitle = e($title);

        if (str_contains($contentHtml, 'data-ngp-cro-cta="mid"')) {
            return [
                'html' => $contentHtml,
                'cta_service_slug' => $serviceSlug,
                'cta_whatsapp_text' => $prefilledText,
            ];
        }

        $midCta = <<<HTML

<div class="article-highlight-box" data-ngp-cro-cta="mid" style="border-left:5px solid #16a34a; background:linear-gradient(135deg,#f0fdf4 0%,#ffffff 100%); border-color:#86efac;">
  <div class="article-highlight-title" style="color:#15803d;">Konsultasi Cepat via WhatsApp PT. Nazwa Graha Pratama</div>
  <p>Ingin diskusi langsung mengenai <strong>{$safeTitle}</strong> untuk bisnis atau kantor Anda? Tim konsultan kami siap membantu audit awal &amp; estimasi biaya transparan tanpa komitmen.</p>
  <p style="margin-bottom:0;"><a href="{$waUrl}" target="_blank" rel="noopener" style="display:inline-block; background:#16a34a; color:#ffffff; text-decoration:none; padding:10px 18px; border-radius:8px; font-weight:700;">Chat WhatsApp Sekarang &rarr;</a></p>
</div>
HTML;

        $endCta = <<<HTML

<div class="article-highlight-box" data-ngp-cro-cta="end" style="border-left:5px solid #f47712; background:linear-gradient(135deg,#fff7ed 0%,#ffffff 100%);">
  <div class="article-highlight-title">Siap Eksekusi Bersama Tim Ahli PT. Nazwa Graha Pratama?</div>
  <p>Dapatkan rekomendasi teknis, rincian penawaran resmi, dan jadwal konsultasi langsung bersama tim kami di Ciawi, Bogor.</p>
  <p style="margin-bottom:0;"><a href="{$waUrl}" target="_blank" rel="noopener" style="display:inline-block; background:#f47712; color:#ffffff; text-decoration:none; padding:10px 18px; border-radius:8px; font-weight:700;">Konsultasi Gratis via WhatsApp &rarr;</a></p>
</div>
HTML;

        // Sisipkan Mid-CTA di sekitar pertengahan daftar heading <h2>
        $updatedHtml = $contentHtml;
        if (preg_match_all('/<h2\b[^>]*>/i', $contentHtml, $matches, PREG_OFFSET_CAPTURE) && count($matches[0]) >= 3) {
            $midIdx = (int) floor(count($matches[0]) / 2);
            $offset = $matches[0][$midIdx][1];
            $updatedHtml = substr($contentHtml, 0, $offset).$midCta."\n".substr($contentHtml, $offset);
        } else {
            $updatedHtml .= $midCta;
        }

        $updatedHtml .= $endCta;

        return [
            'html' => $updatedHtml,
            'cta_service_slug' => $serviceSlug,
            'cta_whatsapp_text' => $prefilledText,
        ];
    }
}
