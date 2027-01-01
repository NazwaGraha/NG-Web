<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\Faq;
use App\Models\Service;
use App\Models\ServicePage;
use App\Models\SiteSetting;
use App\Services\NgpAgent\GeoSchemaGeneratorService;
use App\Services\NgpAgent\IntentKeywordStrategistService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class RefineLocalSeoContentCommand extends Command
{
    protected $signature = 'content:refine-local-seo
                            {--dry-run : Pratinjau seluruh perubahan tanpa menulis ke database}';

    protected $description = 'Perbaiki judul artikel lokal doorway, klaim ranking 1, dan inkonsistensi harga/FAQ di database secara idempotent tanpa mengubah slug';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun
            ? '[DRY-RUN] Memeriksa data lokal SEO/GEO (tidak ada perubahan yang disimpan)...'
            : 'Menjalankan penyelarasan data lokal SEO/GEO (idempotent, slug tidak diubah)...'
        );

        $articleChanges = $this->refineLocalArticles($dryRun);
        $geoBackfill = $this->backfillArticleGeoAndSchema($dryRun);
        $siteChanges = $this->refineSiteSettings($dryRun);
        $serviceChanges = $this->refineServices($dryRun);
        $servicePageChanges = $this->refineServicePages($dryRun);
        $faqChanges = $this->refineFaqs($dryRun);

        $this->newLine();
        $this->info('Ringkasan Perubahan:');
        $this->table(
            ['Modul Database', 'Jumlah Item Diperbarui'],
            [
                ['Artikel Lokal (Judul & Meta Title, Slug Tetap)', (string) count($articleChanges)],
                ['Artikel Lama (Backfill Schema JSON-LD & AI TL;DR)', (string) count($geoBackfill)],
                ['Site Settings (Meta Title/Desc & Hero Lead)', (string) count($siteChanges)],
                ['Layanan Unggulan (Badge & Harga Seragam)', (string) count($serviceChanges)],
                ['Halaman Layanan ServicePages (Meta & Anti-Ranking-1)', (string) count($servicePageChanges)],
                ['FAQ Halaman Utama (Harga & Klaim Kredibel)', (string) count($faqChanges)],
            ]
        );

        if (! empty($articleChanges)) {
            $this->newLine();
            $this->info('Detail Perubahan Judul Artikel (Slug Tidak Berubah):');
            $this->table(
                ['ID', 'Slug (Tetap)', 'Judul Lama', 'Judul Baru'],
                $articleChanges
            );
        }

        if ($dryRun) {
            $this->warn('Mode --dry-run aktif. Jalankan tanpa --dry-run untuk menerapkan ke database.');
        } else {
            $this->info('Seluruh penyelarasan database selesai diterapkan secara aman.');
        }

        return self::SUCCESS;
    }

    /**
     * Rapikan judul artikel lokal berpola doorway tanpa mengubah slug.
     */
    protected function refineLocalArticles(bool $dryRun): array
    {
        if (! Schema::hasTable('articles')) {
            return [];
        }

        $changes = [];
        $articles = Article::query()->orderBy('id')->get();

        foreach ($articles as $article) {
            $oldTitle = trim((string) $article->title);
            $newTitle = $this->resolveRefinedArticleTitle($article);

            if ($newTitle === null || $newTitle === $oldTitle) {
                continue;
            }

            $newMetaTitle = Str::limit($newTitle, 52, '').' | NazwaGraha';
            if (mb_strlen($newMetaTitle) > 65) {
                $newMetaTitle = Str::limit($newTitle, 65, '');
            }

            $changes[] = [
                (string) $article->id,
                $article->slug,
                $oldTitle,
                $newTitle,
            ];

            if (! $dryRun) {
                $article->update([
                    'title' => $newTitle,
                    'meta_title' => $newMetaTitle,
                ]);
            }
        }

        return $changes;
    }

    protected function resolveRefinedArticleTitle(Article $article): ?string
    {
        $titleLower = mb_strtolower(trim((string) $article->title));
        $slugLower = mb_strtolower(trim((string) $article->slug));

        // 1. Pemetaan presisi untuk artikel lokal prioritas (Ciawi, Citeureup, Gunung Putri, Sentul)
        if (str_contains($slugLower, 'jasa-seo-murah-bergaransi-ciawi') || (str_contains($titleLower, 'seo') && str_contains($titleLower, 'ciawi') && str_contains($titleLower, 'panduan lengkap'))) {
            return 'Strategi SEO & GEO Lokal untuk Bisnis di Ciawi, Bogor';
        }

        if (str_contains($slugLower, 'jasa-pembuatan-website-murah-citeureup') || (str_contains($titleLower, 'website') && str_contains($titleLower, 'citeureup') && str_contains($titleLower, 'panduan lengkap'))) {
            return 'Panduan Pembuatan Website Bisnis & Katalog Industri di Citeureup';
        }

        if (str_contains($slugLower, 'konsultan-it-murah-maintenance-citeureup') || (str_contains($titleLower, 'konsultan it') && str_contains($titleLower, 'citeureup') && str_contains($titleLower, 'murah'))) {
            return 'Panduan Maintenance Jaringan & SLA Kantor untuk Pabrik di Citeureup';
        }

        if (str_contains($slugLower, 'kontrak-sla-maintenance-it-kantor-bulanan-citeureup') || (str_contains($titleLower, 'kontrak sla') && str_contains($titleLower, 'citeureup') && str_contains($titleLower, 'panduan lengkap'))) {
            return 'Skema Kontrak SLA Maintenance IT Bulanan untuk Kawasan Industri Citeureup';
        }

        if (str_contains($slugLower, 'konsultan-it-murah-maintenance-gunung-putri') || (str_contains($titleLower, 'gunung putri') && str_contains($titleLower, 'panduan lengkap'))) {
            return 'Layanan Infrastruktur Jaringan & IT Helpdesk Kawasan Industri Gunung Putri';
        }

        if (str_contains($slugLower, 'jasa-pembuatan-website-laravel-sentul') || (str_contains($titleLower, 'laravel') && str_contains($titleLower, 'sentul') && str_contains($titleLower, 'panduan lengkap'))) {
            return 'Pengembangan Website Bisnis Laravel Cepat & Aman untuk Area Sentul';
        }

        // 2. Fallback umum untuk artikel lokal lain yang masih memakai suffix doorway ": Panduan Lengkap & Solusi Resmi"
        if (str_contains($titleLower, ': panduan lengkap & solusi resmi') || str_contains($titleLower, '- panduan lengkap & solusi resmi')) {
            $base = trim((string) preg_replace('/[:\-]\s*panduan lengkap\s*&\s*solusi resmi.*$/iu', '', (string) $article->title));
            $base = trim((string) preg_replace('/\bmurah\b/iu', '', $base));
            $base = trim((string) preg_replace('/\s+/', ' ', $base));
            $profile = IntentKeywordStrategistService::getLocalContextProfile((string) ($article->geo_target ?: $article->title));

            return $base !== '' ? $base.': '.$profile['title_angle'] : null;
        }

        return null;
    }

    /**
     * Hilangkan klaim absolut "ranking 1 di Google" & keyword stuffing di site_settings bila masih ada.
     */
    protected function refineSiteSettings(bool $dryRun): array
    {
        if (! Schema::hasTable('site_settings')) {
            return [];
        }

        $targets = [
            'meta_title' => 'Jasa Pembuatan Website, Instalasi Jaringan & Konsultan IT Bogor | NazwaGraha',
            'meta_description' => 'Partner IT terpercaya di Ciawi, Bogor & Jabodetabek. Melayani pembuatan website bisnis, instalasi jaringan LAN, dan maintenance IT bergaransi. Gratis konsultasi & survey!',
            'hero_lead' => 'Solusi digital dan infrastruktur IT dengan biaya transparan, bergaransi resmi, serta dukungan remote & on-site untuk perusahaan dan UMKM.',
        ];

        $changed = [];
        foreach ($targets as $key => $desiredValue) {
            $current = SiteSetting::where('key', $key)->first();
            if (! $current) {
                continue;
            }
            $currVal = trim((string) $current->value);
            $needsUpdate = str_contains(mb_strtolower($currVal), 'ranking 1')
                || str_contains(mb_strtolower($currVal), 'website murah & konsultan it murah');

            if ($needsUpdate && $currVal !== $desiredValue) {
                $changed[] = $key;
                if (! $dryRun) {
                    $current->update(['value' => $desiredValue]);
                }
            }
        }

        return $changed;
    }

    /**
     * Sinkronkan badge "Target Ranking 1" -> "Target Halaman 1" & harga website seragam di tabel services.
     */
    protected function refineServices(bool $dryRun): array
    {
        if (! Schema::hasTable('services')) {
            return [];
        }

        $changed = [];
        foreach (Service::all() as $svc) {
            $updates = [];

            if (mb_strtolower(trim((string) $svc->badge)) === 'target ranking 1') {
                $updates['badge'] = 'Target Halaman 1';
            }

            if (str_contains((string) $svc->slug, 'website') && trim((string) $svc->price_starting_from) === 'Mulai Rp 799.000') {
                $updates['price_starting_from'] = 'Mulai Rp 499.000 (Landing) / Rp 799.000 (Bisnis)';
            }

            if (! empty($updates)) {
                $changed[] = $svc->slug;
                if (! $dryRun) {
                    $svc->update($updates);
                }
            }
        }

        return $changed;
    }

    /**
     * Sinkronkan jawaban FAQ biaya website (Rp 499.000 & Rp 799.000) dan hilangkan klaim "ranking 1 Google".
     */
    protected function refineFaqs(bool $dryRun): array
    {
        if (! Schema::hasTable('faqs')) {
            return [];
        }

        $changed = [];
        foreach (Faq::all() as $faq) {
            $qLower = mb_strtolower((string) $faq->question);
            $aLower = mb_strtolower((string) $faq->answer);
            $updates = [];

            if (str_contains($qLower, 'biaya') && str_contains($qLower, 'website') && ! str_contains($aLower, '799.000')) {
                $updates['question'] = 'Berapa biaya pembuatan website, SEO, dan konsultan IT di NazwaGraha?';
                $updates['answer'] = 'Biaya layanan di PT. Nazwa Graha Pratama disusun transparan tanpa biaya tersembunyi: Landing Page / Web Profil Sederhana mulai Rp 499.000, Website Company Profile / Bisnis Lengkap mulai Rp 799.000, Jasa SEO & GEO Lokal mulai Rp 850.000, dan Konsultan IT & Maintenance mulai Rp 350.000.';
            } elseif (str_contains($qLower, 'ranking 1') || str_contains($aLower, 'ranking 1')) {
                $updates['question'] = 'Bagaimana layanan SEO & GEO NazwaGraha membantu website tampil di halaman pertama Google & AI Search?';
                $updates['answer'] = 'Kami menerapkan optimasi SEO On-Page, Technical SEO, Local SEO (Google Business Profile), dan struktur GEO ramah AI Search menggunakan praktik White-Hat yang aman dengan laporan performa transparan berbasis Google Search Console.';
            }

            if (! empty($updates)) {
                $changed[] = (string) $faq->id;
                if (! $dryRun) {
                    $faq->update($updates);
                }
            }
        }

        return $changed;
    }

    /**
     * Sinkronkan `service_pages` di DB agar tidak menimpa meta high-CTR & tidak mengandung klaim "Ranking 1".
     */
    protected function refineServicePages(bool $dryRun): array
    {
        if (! Schema::hasTable('service_pages')) {
            return [];
        }

        $targets = [
            'jasa-pembuatan-website-murah' => [
                'meta_title' => 'Jasa Pembuatan Website Bisnis & UMKM Bogor | NazwaGraha',
                'meta_description' => 'Pembuatan website bisnis & UMKM Bogor: Landing Page mulai Rp 499rb & Company Profile mulai Rp 799rb. Cepat PageSpeed 95+, gratis domain & SSL. Chat WA!',
            ],
            'jasa-seo-murah' => [
                'eyebrow' => '📈 TARGET HALAMAN 1 GOOGLE & AI SEARCH',
                'hero_h1' => 'Jasa SEO & GEO Lokal: Tembus Halaman Pertama Google & AI Search',
                'meta_title' => 'Jasa SEO & GEO AI Lokal Bogor Bergaransi | NazwaGraha',
                'meta_description' => 'Jasa SEO & GEO lokal Bogor mulai Rp 850rb/bln. Optimasi halaman pertama Google, Google Business Profile & AI Search secara White-Hat. Konsultasi gratis!',
            ],
            'instalasi-jaringan-lan' => [
                'hero_h1' => 'Jasa Instalasi Jaringan LAN & Wi-Fi Kantor di Bogor',
                'meta_title' => 'Jasa Instalasi Jaringan LAN & Wi-Fi Kantor Bogor Bergaransi | NazwaGraha',
                'meta_description' => 'Jasa instalasi jaringan LAN, penarikan kabel UTP/STP rapi, setting Mikrotik/Cisco & rack server di Bogor, Ciawi & Jabodetabek. Gratis survey lokasi!',
            ],
            'pengadaan-komputer' => [
                'meta_title' => 'Jasa Pengadaan Komputer & IT Kantor Bogor | NazwaGraha',
                'meta_description' => 'Pengadaan PC kantor, laptop bisnis, UPS & server NAS di Bogor, Citeureup, Gunung Putri & Cibinong. 100% baru garansi distributor resmi. Minta RAB!',
            ],
            'konsultan-it-maintenance' => [
                'meta_title' => 'Jasa Konsultan IT & Maintenance SLA Bogor | NazwaGraha',
                'meta_description' => 'Jasa konsultan IT & kontrak SLA maintenance komputer kantor di Bogor, Ciawi, Sentul & Citeureup mulai Rp 350rb. Respon cepat on-site & remote. Chat WA!',
            ],
        ];

        $changed = [];
        foreach (ServicePage::all() as $page) {
            if (! isset($targets[$page->slug])) {
                continue;
            }
            $updates = [];
            foreach ($targets[$page->slug] as $field => $desired) {
                $curr = trim((string) ($page->{$field} ?? ''));
                if ($curr !== $desired) {
                    $updates[$field] = $desired;
                }
            }
            if (! empty($updates)) {
                $changed[] = $page->slug;
                if (! $dryRun) {
                    $page->update($updates);
                }
            }
        }

        return $changed;
    }

    /**
     * Lengkapi schema_json_ld & ai_tldr_summary untuk artikel terbit lama yang belum memilikinya (GEO Readiness).
     */
    protected function backfillArticleGeoAndSchema(bool $dryRun): array
    {
        if (! Schema::hasTable('articles') || ! Schema::hasColumn('articles', 'schema_json_ld')) {
            return [];
        }

        $geoGenerator = app(GeoSchemaGeneratorService::class);
        $changed = [];

        $articles = Article::published()
            ->where(function ($q) {
                $q->whereNull('schema_json_ld')
                    ->orWhere('schema_json_ld', '')
                    ->orWhereNull('ai_tldr_summary')
                    ->orWhere('ai_tldr_summary', '');
            })
            ->get();

        foreach ($articles as $article) {
            $updates = [];
            $focusKw = trim((string) ($article->focus_keyword ?: $article->title));
            $geoTarget = trim((string) ($article->geo_target ?: 'Bogor, Ciawi, Jawa Barat'));

            $tldr = trim((string) ($article->ai_tldr_summary ?? ''));
            if ($tldr === '') {
                $tldr = $geoGenerator->buildAiTldrSummary(
                    (string) $article->title,
                    $focusKw,
                    $geoTarget,
                    (string) ($article->ai_summary ?: $article->excerpt)
                );
                $updates['ai_tldr_summary'] = $tldr;
            }

            if (trim((string) ($article->schema_json_ld ?? '')) === '') {
                $faqs = is_array($article->faqs) ? $article->faqs : [];
                $updates['schema_json_ld'] = $geoGenerator->buildArticleSchemaJsonLd([
                    'title' => (string) $article->title,
                    'slug' => (string) $article->slug,
                    'category' => (string) ($article->category ?: 'IT & DIGITAL'),
                    'focus_keyword' => $focusKw,
                    'meta_description' => (string) ($article->meta_description ?: $article->excerpt),
                    'excerpt' => (string) $article->excerpt,
                    'ai_tldr_summary' => $tldr,
                    'image' => $article->image,
                ], $faqs, (string) $article->content);
            }

            if (! empty($updates)) {
                $changed[] = (string) $article->id;
                if (! $dryRun) {
                    $article->update($updates);
                }
            }
        }

        return $changed;
    }
}
