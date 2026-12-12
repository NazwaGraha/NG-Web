<?php

namespace App\Services\NgpAgent;

use App\Models\Article;
use App\Models\Service;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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

    /**
     * Auto-Internal Linking Cerdas (V2):
     * Menyisipkan maksimal 2 hingga 3 internal link kontekstual di dalam paragraf <p>
     * menuju URL halaman layanan utama (services) atau artikel pilar lain yang sudah berstatus published,
     * tanpa merusak tag HTML atau membuat nested <a>.
     */
    public function injectSmartInternalLinks(
        string $contentHtml,
        string $category = '',
        string $currentSlug = '',
        int $maxLinks = 3
    ): string {
        if ($contentHtml === '' || str_contains($contentHtml, 'data-ngp-internal-link="1"')) {
            return $contentHtml;
        }

        $maxLinks = max(2, min(3, $maxLinks));
        $candidates = $this->buildInternalLinkCandidates($category, $currentSlug);
        if (empty($candidates)) {
            return $contentHtml;
        }

        $insertedCount = 0;
        $usedUrls = [];

        // Tahap 1: Ganti frasa kontekstual secara alami di dalam teks paragraf <p> (tanpa tag <a> & di luar CTA)
        $updatedHtml = preg_replace_callback('/<p\b[^>]*>(.*?)<\/p>/is', function ($match) use (&$insertedCount, &$usedUrls, $candidates, $maxLinks) {
            if ($insertedCount >= $maxLinks) {
                return $match[0];
            }

            $fullTag = $match[0];
            $inner = $match[1];

            // Lewati paragraf yang sudah berisi link atau terlalu pendek
            if (preg_match('/<a\b/i', $inner) || str_word_count(strip_tags($inner)) < 12) {
                return $fullTag;
            }

            foreach ($candidates as $cand) {
                if ($insertedCount >= $maxLinks) {
                    break;
                }
                if (in_array($cand['url'], $usedUrls, true)) {
                    continue;
                }

                foreach ($cand['anchors'] as $anchor) {
                    $pattern = '/(?<![\p{L}\/>])('.preg_quote($anchor, '/').')(?![\p{L}<])/iu';
                    // Split berdasarkan tag HTML agar tidak pernah menimpa atribut tag
                    $parts = preg_split('/(<[^>]+>)/', $inner, -1, PREG_SPLIT_DELIM_CAPTURE);
                    if (! is_array($parts)) {
                        continue;
                    }

                    $replacedInThisP = false;
                    foreach ($parts as $idx => $segment) {
                        if ($idx % 2 === 1) {
                            continue; // tag HTML, lewati
                        }
                        if (preg_match($pattern, $segment)) {
                            $safeUrl = e($cand['url']);
                            $safeTitle = e($cand['title']);
                            $parts[$idx] = preg_replace(
                                $pattern,
                                '<a href="'.$safeUrl.'" title="'.$safeTitle.'" data-ngp-internal-link="1">$1</a>',
                                $segment,
                                1
                            );
                            $replacedInThisP = true;
                            break;
                        }
                    }

                    if ($replacedInThisP) {
                        $inner = implode('', $parts);
                        $usedUrls[] = $cand['url'];
                        $insertedCount++;

                        return preg_replace('/<p\b([^>]*)>.*<\/p>/is', '<p$1>'.$inner.'</p>', $fullTag, 1);
                    }
                }
            }

            return $fullTag;
        }, $contentHtml) ?? $contentHtml;

        // Tahap 2: Jika jumlah internal link yang tersisip masih < 2, sisipkan kalimat rekomendasi kontekstual
        // pada paragraf isi yang aman agar tetap mencapai 2-3 internal link tanpa merusak HTML.
        if ($insertedCount < 2) {
            $remaining = array_values(array_filter(
                $candidates,
                fn ($c) => ! in_array($c['url'], $usedUrls, true)
            ));

            if (! empty($remaining)) {
                $targetMore = min(2 - $insertedCount, count($remaining));
                $linksToAppend = array_slice($remaining, 0, $targetMore);
                $pIndex = 0;

                $updatedHtml = preg_replace_callback('/<p\b[^>]*>(.*?)<\/p>/is', function ($match) use (&$pIndex, &$linksToAppend, &$insertedCount) {
                    if (empty($linksToAppend)) {
                        return $match[0];
                    }

                    $fullTag = $match[0];
                    $inner = $match[1];

                    if (preg_match('/<a\b/i', $inner) || str_word_count(strip_tags($inner)) < 18) {
                        return $fullTag;
                    }

                    $pIndex++;
                    if ($pIndex % 2 !== 0) {
                        return $fullTag;
                    }

                    $cand = array_shift($linksToAppend);
                    $safeUrl = e($cand['url']);
                    $safeTitle = e($cand['title']);
                    $safeLabel = e($cand['label']);

                    $appended = rtrim($inner).' Pelajari rincian layanan terkait pada halaman <a href="'.$safeUrl.'" title="'.$safeTitle.'" data-ngp-internal-link="1">'.$safeLabel.'</a>.';
                    $insertedCount++;

                    return preg_replace('/<p\b([^>]*)>.*<\/p>/is', '<p$1>'.$appended.'</p>', $fullTag, 1);
                }, $updatedHtml) ?? $updatedHtml;
            }
        }

        return $updatedHtml;
    }

    /**
     * Kumpulkan kandidat URL internal dari halaman layanan utama (services) & artikel pilar published.
     */
    protected function buildInternalLinkCandidates(string $category, string $currentSlug): array
    {
        $serviceMap = [
            'WEBSITE' => [
                'url' => url('/jasa-pembuatan-website-murah'),
                'title' => 'Jasa Pembuatan Website Profesional PT. Nazwa Graha Pratama',
                'label' => 'Jasa Pembuatan Website Murah & Profesional',
                'anchors' => ['jasa pembuatan website', 'pembuatan website', 'website profesional', 'Laravel 13'],
            ],
            'SEO' => [
                'url' => url('/jasa-seo-murah'),
                'title' => 'Jasa SEO & GEO AI Search PT. Nazwa Graha Pratama',
                'label' => 'Jasa SEO Murah & Optimasi GEO',
                'anchors' => ['jasa SEO', 'optimasi SEO', 'Google Search Console', 'SEO lokal'],
            ],
            'NETWORKING' => [
                'url' => url('/instalasi-jaringan-lan'),
                'title' => 'Jasa Instalasi Jaringan LAN & Wi-Fi Kantor',
                'label' => 'Instalasi Jaringan LAN & Wi-Fi Kantor',
                'anchors' => ['instalasi jaringan LAN', 'jaringan LAN', 'kabel LAN', 'MikroTik'],
            ],
            'HARDWARE' => [
                'url' => url('/pengadaan-komputer'),
                'title' => 'Jasa Pengadaan Komputer & Perangkat IT Kantor',
                'label' => 'Pengadaan Komputer & Perangkat IT',
                'anchors' => ['pengadaan komputer', 'perangkat IT', 'komputer kantor', 'workstation'],
            ],
            'MAINTENANCE' => [
                'url' => url('/konsultan-it-maintenance'),
                'title' => 'Konsultan IT & Kontrak SLA Maintenance',
                'label' => 'Konsultan IT & Kontrak SLA Maintenance',
                'anchors' => ['kontrak SLA maintenance', 'maintenance IT', 'konsultan IT', 'SLA maintenance'],
            ],
        ];

        $catUpper = strtoupper($category);
        $ordered = [];

        // Prioritaskan layanan sesuai kategori artikel
        foreach ($serviceMap as $key => $item) {
            if (str_contains($catUpper, $key)) {
                $ordered[] = $item;
            }
        }

        // Ambil layanan aktif tambahan dari tabel services (kolom `name` & `slug`)
        try {
            if (Schema::hasTable('services')) {
                $slugToUrl = [
                    'website' => url('/jasa-pembuatan-website-murah'),
                    'seo' => url('/jasa-seo-murah'),
                    'jaringan' => url('/instalasi-jaringan-lan'),
                    'lan' => url('/instalasi-jaringan-lan'),
                    'komputer' => url('/pengadaan-komputer'),
                    'hardware' => url('/pengadaan-komputer'),
                    'maintenance' => url('/konsultan-it-maintenance'),
                    'konsultan' => url('/konsultan-it-maintenance'),
                ];

                $services = Service::where('is_active', true)->orderBy('sort_order')->take(6)->get(['name', 'slug']);
                foreach ($services as $svc) {
                    $svcName = trim((string) $svc->name);
                    $svcSlug = strtolower(trim((string) $svc->slug));
                    if ($svcName === '') {
                        continue;
                    }

                    $svcUrl = null;
                    foreach ($slugToUrl as $needle => $mappedUrl) {
                        if (str_contains($svcSlug, $needle) || str_contains(strtolower($svcName), $needle)) {
                            $svcUrl = $mappedUrl;
                            break;
                        }
                    }

                    if ($svcUrl && ! collect($ordered)->contains('url', $svcUrl)) {
                        $ordered[] = [
                            'url' => $svcUrl,
                            'title' => $svcName,
                            'label' => $svcName,
                            'anchors' => [mb_strtolower($svcName)],
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // fallback ke serviceMap
        }

        // Tambahkan artikel pilar published lain yang relevan
        try {
            if (Schema::hasTable('articles')) {
                $pillars = Article::where('is_published', true)
                    ->when($currentSlug !== '', fn ($q) => $q->where('slug', '!=', $currentSlug))
                    ->orderByDesc('published_at')
                    ->take(4)
                    ->get(['title', 'slug', 'focus_keyword']);

                foreach ($pillars as $p) {
                    $pUrl = url('/'.$p->slug);
                    $anchors = array_values(array_filter([
                        trim((string) $p->focus_keyword),
                        Str::words($p->title, 4, ''),
                    ]));
                    $ordered[] = [
                        'url' => $pUrl,
                        'title' => $p->title,
                        'label' => Str::limit($p->title, 58),
                        'anchors' => $anchors,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Lengkapi dengan sisa layanan utama
        foreach ($serviceMap as $item) {
            if (! collect($ordered)->contains('url', $item['url'])) {
                $ordered[] = $item;
            }
        }

        return $ordered;
    }
}
