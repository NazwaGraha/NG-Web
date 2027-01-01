<?php

namespace App\Services\NgpAgent;

use App\Models\Portfolio;
use App\Models\Service;
use App\Models\ServicePage;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class CompanyKnowledgeBase
{
    public const CACHE_KEY = 'ngp_agent_company_knowledge_snapshot';
    /**
     * Muat sumber kebenaran bisnis PT. Nazwa Graha Pratama dari database existing
     * (site_settings, services, portfolios) agar NGP Agent tidak mengarang fakta bisnis.
     */
    public function load(): array
    {
        $site = $this->readSettingsByGroup('general');
        $kb = $this->readSettingsByGroup('knowledge_base');

        $services = $this->loadVerifiedServices();
        $servicePages = $this->loadVerifiedServicePages();
        $portfolios = $this->loadVerifiedPortfolios();

        return [
            'company_name' => $kb['kb_company_name'] ?? 'PT. Nazwa Graha Pratama',
            'brand_name' => $kb['kb_brand_name'] ?? ($site['site_name'] ?? 'NazwaGraha'),
            'website_url' => $kb['kb_website_url'] ?? 'https://nazwagraha.com',
            'address' => $kb['kb_address'] ?? ($site['address'] ?? 'Jl. Banjarwangi 1 Blok A2 no.9 RT.2 RW.2 Banjarwangi Ciawi Bogor, Jawa Barat'),
            'phone_display' => $kb['kb_phone_display'] ?? ($site['phone_display'] ?? '0812 98 506 111'),
            'whatsapp' => $kb['kb_whatsapp'] ?? ($site['whatsapp'] ?? '081298506111'),
            'email' => $kb['kb_email'] ?? ($site['email'] ?? 'nazwagraha@gmail.com'),
            'company_profile' => $kb['kb_company_profile'] ?? 'PT. Nazwa Graha Pratama (NazwaGraha) adalah perusahaan konsultan solusi digital dan infrastruktur IT berbasis di Ciawi, Bogor yang melayani UMKM, perusahaan swasta, pabrik, sekolah, klinik, dan instansi di Bogor, Jabodetabek, hingga seluruh Indonesia.',
            'target_market' => $kb['kb_target_market'] ?? 'UMKM, Perusahaan CV/PT, Pabrik Manufaktur, Klinik, Sekolah/Yayasan, Hotel/Villa, dan Instansi di wilayah Bogor, Ciawi, Sentul, Cibinong, Citeureup, Depok, serta Jabodetabek.',
            'advantages' => $kb['kb_advantages'] ?? 'Kantor fisik jelas di Ciawi Bogor, tim spesialis lintas bidang (Web Development, SEO/GEO, Jaringan LAN & Mikrotik, Pengadaan Hardware Resmi, IT Maintenance), harga transparan tanpa biaya tersembunyi, serta dukungan garansi pemeliharaan dan SLA resmi.',
            'approved_pricing_notes' => $kb['kb_pricing_notes'] ?? 'Single Source of Truth Harga Resmi PT. Nazwa Graha Pratama: Landing Page / Web Profil Sederhana mulai Rp 499.000; Website Company Profile / Bisnis Lengkap mulai Rp 799.000; Jasa SEO & GEO Lokal mulai Rp 850.000; Konsultan IT & Maintenance (SLA) mulai Rp 350.000; Instalasi Jaringan LAN & Wi-Fi Gratis Survey area Bogor & Ciawi (paket mulai Rp 650.000, harga final menyesuaikan hasil survey lokasi). Jam operasional: Senin–Sabtu 08:00–21:00 WIB.',
            'service_policy' => $kb['kb_service_policy'] ?? 'Hak kepemilikan penuh domain & hosting diserahkan ke klien. Pengadaan hardware menggunakan komponen baru bergaransi distributor resmi. Setiap layanan teknis dilengkapi dokumentasi dan dukungan purna jual.',
            'verified_services' => $services,
            'verified_service_pages' => $servicePages,
            'verified_portfolios' => $portfolios,
            'official_logo_path' => 'assets/images/logo-nazwagraha.webp',
        ];
    }

    /**
     * Auto-Upgrade Knowledge Base: baca ulang layanan aktif, harga riil dari `services` & `service_pages`,
     * serta portofolio resmi dari database lalu simpan snapshot ke `site_settings` & cache.
     */
    public function refreshKnowledge(): array
    {
        $kb = $this->load();

        $snapshot = [
            'refreshed_at' => now('Asia/Jakarta')->toIso8601String(),
            'company_name' => $kb['company_name'],
            'website_url' => $kb['website_url'],
            'services_count' => count($kb['verified_services']),
            'service_pages_count' => count($kb['verified_service_pages']),
            'portfolios_count' => count($kb['verified_portfolios']),
            'verified_services' => $kb['verified_services'],
            'verified_service_pages' => $kb['verified_service_pages'],
        ];

        try {
            Cache::put(self::CACHE_KEY, $snapshot, now()->addHours(12));

            if (Schema::hasTable('site_settings')) {
                SiteSetting::set(
                    'ngp_company_knowledge_snapshot',
                    (string) json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'knowledge_base'
                );
            }
        } catch (\Throwable $e) {
            // fail-safe
        }

        return $snapshot;
    }

    /**
     * Format Knowledge Base menjadi blok ringkas untuk disuntikkan ke prompt AI.
     */
    public function toPromptContext(): string
    {
        $kb = $this->load();
        $serviceLines = [];
        foreach ($kb['verified_services'] as $svc) {
            $price = ! empty($svc['price_starting_from']) ? " (Estimasi: {$svc['price_starting_from']})" : '';
            $serviceLines[] = "- {$svc['name']}{$price}: {$svc['short_description']}";
        }
        $servicesText = ! empty($serviceLines)
            ? implode("\n", $serviceLines)
            : "- Jasa Pembuatan Website & Web Application\n- Jasa SEO & Optimasi Pencarian\n- Instalasi & Maintenance Jaringan LAN / Wi-Fi\n- Pengadaan Peralatan IT & Komputer Kantor\n- Konsultan IT & Maintenance";

        return <<<CTX
KNOWLEDGE BASE RESMI PERUSAHAAN (SUMBER KEBENARAN - JANGAN MENGARANG DI LUAR DATA INI):
- Nama Resmi: {$kb['company_name']} (Brand: {$kb['brand_name']})
- Website Resmi: {$kb['website_url']}
- Alamat Kantor Resmi: {$kb['address']}
- WhatsApp / Telepon Resmi: {$kb['phone_display']} (WA: {$kb['whatsapp']})
- Email Resmi: {$kb['email']}
- Profil: {$kb['company_profile']}
- Target Pasar: {$kb['target_market']}
- Keunggulan Terverifikasi: {$kb['advantages']}
- Kebijakan Harga Disetujui: {$kb['approved_pricing_notes']}
- Kebijakan Layanan: {$kb['service_policy']}
- Layanan Resmi Terdaftar:
{$servicesText}

LARANGAN KERAS ANTI-HALUSINASI:
- JANGAN mengarang alamat cabang lain, jumlah pelanggan fiktif, testimoni fiktif, statistik survei palsu, skor PageSpeed yang belum diukur, atau jaminan ranking #1 absolut yang tidak dapat dibuktikan.
CTX;
    }

    /**
     * Simpan pembaruan Knowledge Base dari Backoffice tanpa mengubah source code.
     */
    public function save(array $input): void
    {
        $fields = [
            'kb_company_name',
            'kb_brand_name',
            'kb_website_url',
            'kb_address',
            'kb_phone_display',
            'kb_whatsapp',
            'kb_email',
            'kb_company_profile',
            'kb_target_market',
            'kb_advantages',
            'kb_pricing_notes',
            'kb_service_policy',
        ];

        foreach ($fields as $key) {
            if (array_key_exists($key, $input)) {
                SiteSetting::set($key, trim((string) $input[$key]), 'knowledge_base');
            }
        }
    }

    protected function readSettingsByGroup(string $group): array
    {
        try {
            if (! Schema::hasTable('site_settings')) {
                return [];
            }

            return SiteSetting::where('group', $group)->pluck('value', 'key')->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function loadVerifiedServices(): array
    {
        try {
            if (! Schema::hasTable('services')) {
                return [];
            }

            return Service::where('is_active', true)
                ->orderBy('sort_order')
                ->get(['name', 'slug', 'short_description', 'price_starting_from'])
                ->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function loadVerifiedServicePages(): array
    {
        try {
            if (! Schema::hasTable('service_pages')) {
                return [];
            }

            $slugToPath = [
                'website' => '/jasa-pembuatan-website-murah',
                'seo' => '/jasa-seo-murah',
                'network' => '/instalasi-jaringan-lan',
                'hardware' => '/pengadaan-komputer',
                'maintenance' => '/konsultan-it-maintenance',
            ];

            return ServicePage::where('is_active', true)
                ->get(['slug', 'service_title', 'meta_title', 'focus_keyword', 'pricing_packages'])
                ->map(function (ServicePage $page) use ($slugToPath) {
                    $packages = is_array($page->pricing_packages) ? $page->pricing_packages : [];
                    $packageSummary = collect($packages)
                        ->take(4)
                        ->map(fn ($pkg) => trim(($pkg['name'] ?? '').': '.($pkg['price'] ?? '')))
                        ->filter(fn ($txt) => $txt !== ':')
                        ->values()
                        ->all();

                    return [
                        'slug' => $page->slug,
                        'url' => $slugToPath[$page->slug] ?? ('/'.ltrim($page->slug, '/')),
                        'title' => $page->service_title,
                        'focus_keyword' => $page->focus_keyword,
                        'packages' => $packageSummary,
                    ];
                })
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function loadVerifiedPortfolios(): array
    {
        try {
            if (! Schema::hasTable('portfolios')) {
                return [];
            }

            return Portfolio::where('is_active', true)
                ->orderBy('sort_order')
                ->take(10)
                ->get(['title', 'category', 'description'])
                ->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
