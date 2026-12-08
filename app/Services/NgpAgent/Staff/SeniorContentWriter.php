<?php

namespace App\Services\NgpAgent\Staff;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SeniorContentWriter
{
    /**
     * Tulis artikel bisnis mendalam, 100% fokus sesuai judul (zero out-of-topic),
     * berorientasi ranking #1 Google & konversi orderan untuk PT. Nazwa Graha Pratama.
     */
    public function writeArticle(array $topicData): string
    {
        $apiKey = config('ngp_agent.gemini.api_key');

        if (! empty($apiKey)) {
            $generatedViaAi = $this->generateWithGemini($topicData, $apiKey);
            if (
                ! empty($generatedViaAi)
                && str_word_count(strip_tags($generatedViaAi)) >= 1100
                && $this->isStrictlyAlignedWithTitle($topicData['title'], $generatedViaAi)
            ) {
                return $generatedViaAi;
            }
        }

        // Fallback Cerdas Berbasis Kategori & Judul (100% Terisolasi per Bidang, Anti-OOT)
        return $this->generateDomainFocusedArticle($topicData);
    }

    /**
     * Petakan service_slug ke URL layanan resmi di routes/web.php agar tidak pernah 404.
     */
    protected function resolveServiceUrl(string $category): string
    {
        return match ($category) {
            'SEO & DIGITAL' => '/jasa-seo-murah',
            'INFRASTRUKTUR IT' => '/instalasi-jaringan-lan',
            'HARDWARE PC' => '/pengadaan-komputer',
            'KONSULTAN IT' => '/konsultan-it-maintenance',
            default => '/jasa-pembuatan-website-murah',
        };
    }

    /**
     * Panggil Gemini API dengan Role Wajib: 100% Kunci Judul, Anti-Melebar, SEO/GEO Ranking #1 & Conversion.
     */
    protected function generateWithGemini(array $topicData, string $apiKey): ?string
    {
        $title = $topicData['title'];
        $focus = $topicData['focus_keyword'];
        $angle = $topicData['topic_angle'] ?? $title;
        $audience = $topicData['target_audience'] ?? 'Pemilik usaha, UMKM, dan perusahaan di Bogor';
        $geo = $topicData['geo_target'];
        $problem = $topicData['field_problem_highlight'];
        $category = $topicData['category'];
        $serviceUrl = $this->resolveServiceUrl($category);
        $secondaryList = implode(', ', $topicData['secondary_keywords_seed'] ?? []);
        $lsiList = implode(', ', $topicData['lsi_entities_seed'] ?? []);
        $forbiddenOffTopics = $this->getForbiddenOffTopicsByCategory($category);

        $systemPrompt = <<<PROMPT
Anda adalah Principal SEO Strategist, Senior IT Consultant, dan Conversion Copywriter di PT. Nazwa Graha Pratama (NGP), konsultan solusi digital & IT terpercaya di Ciawi, Bogor (Jl. Banjarwangi 1 Blok A2 No.9, Ciawi, Bogor | WhatsApp: 0812-9850-6111).

====================================================================
ATURAN MUTLAK (ROLE WAJIB - HARAM DILANGGAR):
====================================================================
1. KUNCI JUDUL 100% (STRICT TITLE-LOCK):
   - Judul yang ditetapkan adalah: "{$title}"
   - Fokus pembahasan WAJIB: {$angle}
   - Target pembaca: {$audience}
   - SETIAP heading (<h2>, <h3>), paragraf, studi kasus, tabel perbandingan, checklist, dan CTA WAJIB membahas secara langsung dan spesifik isi dari judul di atas.
   - DILARANG KERAS melebar ke topik layanan lain yang tidak diminta oleh judul!
   - TOPIK TERLARANG (JANGAN PERNAH DIBAHAS DI ARTIKEL INI): {$forbiddenOffTopics}

2. TARGET RANKING #1 GOOGLE & BANJIR ORDERAN:
   - Sisipkan Focus Keyword "{$focus}" secara natural di paragraf pembuka (100 kata pertama), minimal 2 sub-heading <h2>/<h3>, dan paragraf penutup.
   - Integrasikan secara organik Secondary Keywords: {$secondaryList}
   - Integrasikan secara natural LSI & Semantic Entities: {$lsiList}
   - Gunakan pendekatan problem-solving nyata untuk masalah: "{$problem}"
   - Bangun kepercayaan (E-E-A-T) dengan data realistis, langkah audit konkret, rincian estimasi/spesifikasi yang transparan, serta ajakan konsultasi WhatsApp (0812-9850-6111) yang persuasif menuju halaman layanan resmi ({$serviceUrl}).

3. GAYA BAHASA MANUSIAWI & BERWIBAWA:
   - 100% Bahasa Indonesia profesional, luwes, tajam, to-the-point, dan mudah dipahami pemilik bisnis.
   - DILARANG menggunakan kalimat klise AI seperti: "Di era digital yang berkembang pesat ini", "Seperti yang kita ketahui bersama", "Tidak dapat dipungkiri", "Kesimpulannya".
   - Jangan bertele-tele atau mengulang kalimat yang sama demi panjang kata. Setiap paragraf harus memberi nilai nyata.

4. FORMAT HTML BERSIH (UNTUK HALAMAN LIGHT MODE):
   - Kembalikan HANYA HTML isi artikel murni (TANPA <html>, <head>, <body>, <h1>, dan TANPA pembungkus markdown ```html).
   - JANGAN gunakan class dark-mode seperti text-white, bg-slate-900, text-slate-200! Gunakan tag HTML semantik bersih:
     * <h2 id="slug-bagian">...</h2> (6 sampai 7 bab utama yang 100% relevan dengan judul)
     * <h3>...</h3> untuk sub-bab
     * <p>...</p>, <ul><li>...</li></ul>, <ol><li>...</li></ol>
     * <blockquote>...</blockquote> untuk kutipan insight/studi kasus
     * <div class="article-highlight-box"><div class="article-highlight-title">...</div><p>...</p></div> untuk sorotan penting
     * <div class="table-responsive-wrapper"><table class="article-table"><thead>...</thead><tbody>...</tbody></table></div> untuk tabel perbandingan/rincian yang relevan dengan judul
   - JANGAN menuliskan bagian FAQ di dalam isi artikel karena FAQ sudah dirender di komponen FAQ khusus di bawah artikel.
   - Panjang ideal: 1.800 – 2.400 kata yang padat, fokus, dan langsung menjawab seluruh intent pembaca dari judul "{$title}".
PROMPT;

        $userPrompt = "Tulis artikel SEO & konversi lengkap yang 100% fokus pada judul: \"{$title}\" | Kategori: {$category} | Wilayah Target: {$geo} | Focus Keyword: {$focus}. Pastikan setiap bab langsung menjawab judul tanpa melebar ke topik lain.";

        $configuredModel = config('ngp_agent.gemini.model', 'gemini-2.0-flash');
        $modelsToTry = array_values(array_unique([$configuredModel, 'gemini-2.0-flash', 'gemini-1.5-flash']));

        foreach ($modelsToTry as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $response = Http::timeout(90)->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $systemPrompt."\n\n".$userPrompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => (float) config('ngp_agent.gemini.temperature', 0.55),
                        'maxOutputTokens' => (int) config('ngp_agent.gemini.max_tokens', 8192),
                    ],
                ]);

                if ($response->successful()) {
                    $candidates = $response->json('candidates');
                    if (! empty($candidates[0]['content']['parts'][0]['text'])) {
                        $rawText = $candidates[0]['content']['parts'][0]['text'];
                        $cleanHtml = preg_replace('/^```(?:html)?\s*/i', '', trim($rawText));
                        $cleanHtml = preg_replace('/\s*```$/', '', $cleanHtml);
                        // Hapus tag H1 jika AI tidak sengaja menyertakannya (H1 sudah ada di template)
                        $cleanHtml = preg_replace('/<h1[^>]*>.*?<\/h1>/is', '', $cleanHtml);

                        return trim($cleanHtml);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("NGP Agent SeniorContentWriter Gemini ({$model}) gagal: ".$e->getMessage());
            }
        }

        return null;
    }

    /**
     * Daftar topik terlarang (anti-melebar) berdasarkan kategori agar artikel tidak pernah OOT.
     */
    protected function getForbiddenOffTopicsByCategory(string $category): string
    {
        return match ($category) {
            'WEBSITE' => 'JANGAN membahas kabel LAN, gigitan tikus di plafon, pemasangan router Mikrotik, kipas PC berdebu, grounding petir PLN, atau pengadaan komputer kantor. Fokus 100% pada website, desain, kecepatan web, keamanan web, SEO dasar web, dan konversi orderan sesuai judul.',
            'SEO & DIGITAL' => 'JANGAN membahas penarikan kabel LAN, gigitan tikus, rakitan komputer, power supply, atau pembersihan debu PC. Fokus 100% pada SEO, kata kunci, Google Search, Google Maps, Schema Markup, GEO AI Overviews, dan pertumbuhan trafik/orderan organik sesuai judul.',
            'INFRASTRUKTUR IT' => 'JANGAN membahas jasa pembuatan website, template WordPress, plugin judi online, atau pengadaan PC admin/desain grafis. Fokus 100% pada jaringan LAN, kabel Cat6, Fiber Optic, Mikrotik, Wi-Fi Access Point, manajemen bandwidth, dan rack server sesuai judul.',
            'HARDWARE PC' => 'JANGAN membahas pembuatan website, optimasi SEO Google, atau penarikan kabel LAN plafon. Fokus 100% pada pengadaan komputer, PC rakitan vs built-up/AIO, server kantor, storage NAS, spesifikasi hardware, garansi distributor resmi, dan UPS sesuai judul.',
            'KONSULTAN IT' => 'JANGAN melebar membahas promosi pembuatan website atau riset kata kunci SEO kecuali sangat relevan dengan judul. Fokus 100% pada maintenance IT kantor, SLA, troubleshooting, keamanan virus/ransomware, SOP pemeliharaan perangkat, dan efisiensi konsultan IT sesuai judul.',
            default => 'JANGAN melebar ke topik yang tidak berhubungan langsung dengan judul artikel.',
        };
    }

    /**
     * Validasi keterkaitan isi artikel dengan kata-kata inti dari judul.
     */
    protected function isStrictlyAlignedWithTitle(string $title, string $html): bool
    {
        $stopWords = ['dan', 'di', 'ke', 'dari', 'untuk', 'yang', 'dengan', 'ini', 'itu', 'pada', 'atau', 'cara', 'tips', 'panduan', 'lengkap', 'terbaik', 'tahun', 'anda', 'bisnis', 'solusi', 'mengapa', 'berapa', 'apa', 'bisa', 'agar', 'tanpa'];
        $cleanTitle = strtolower(preg_replace('/[^a-z0-9\s]/i', ' ', $title));
        $titleWords = array_values(array_unique(array_filter(
            preg_split('/\s+/', trim($cleanTitle)),
            fn ($w) => strlen($w) >= 3 && ! in_array($w, $stopWords, true)
        )));

        if (empty($titleWords)) {
            return true;
        }

        $plainBody = strtolower(strip_tags($html));
        $matched = 0;
        foreach ($titleWords as $word) {
            if (str_contains($plainBody, $word)) {
                $matched++;
            }
        }

        // Minimal 60% kata kunci inti dari judul wajib muncul secara substansial di dalam artikel
        return ($matched / count($titleWords)) >= 0.6;
    }

    /**
     * Fallback Cerdas Berbasis Domain & Judul (100% Terfokus per Kategori & Sub-Topik Judul).
     * Menggantikan template tunggal lama agar tidak pernah melenceng 70% dari judul.
     */
    protected function generateDomainFocusedArticle(array $topicData): string
    {
        return match ($topicData['category']) {
            'SEO & DIGITAL' => $this->buildSeoArticle($topicData),
            'INFRASTRUKTUR IT' => $this->buildNetworkArticle($topicData),
            'HARDWARE PC' => $this->buildHardwareArticle($topicData),
            'KONSULTAN IT' => $this->buildMaintenanceArticle($topicData),
            default => $this->buildWebsiteArticle($topicData),
        };
    }

    /**
     * Generator Khusus Kategori WEBSITE (100% Fokus Website, Tanpa Bahas LAN/Hardware).
     */
    protected function buildWebsiteArticle(array $topicData): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $serviceUrl = $this->resolveServiceUrl('WEBSITE');
        $waText = urlencode("Halo PT. Nazwa Graha Pratama, saya membaca artikel \"{$topicData['title']}\" dan ingin konsultasi pembuatan website.");
        $lowerTitle = strtolower($topicData['title']);

        $isLaravel = Str::contains($lowerTitle, ['laravel', 'custom', 'keamanan']);
        $isPrice = Str::contains($lowerTitle, ['biaya', 'harga', 'estimasi', 'rincian']);
        $isFactory = Str::contains($lowerTitle, ['pabrik', 'citeureup', 'company profile', 'industri']);
        $isSpeed = Str::contains($lowerTitle, ['cepat', 'speed', 'rto', '95+']);

        $specificSectionHeading = 'Standar Wajib Website Bisnis Modern yang Siap Mendatangkan Orderan';
        $specificSectionBody = <<<HTML
<p>Agar investasi <strong>{$focus}</strong> benar-benar menghasilkan prospek dan bukan sekadar pajangan digital, ada lima standar teknis yang wajib dipenuhi sejak hari pertama peluncuran:</p>
<ul>
  <li><strong>Kecepatan Muat Mobile di Bawah 2,5 Detik:</strong> Mayoritas calon pembeli di {$geo} mengakses Google lewat ponsel. Halaman yang lambat membuat lebih dari 53% pengunjung langsung menekan tombol kembali sebelum sempat melihat penawaran Anda.</li>
  <li><strong>Struktur Copywriting Berorientasi Konversi:</strong> Headline langsung menjawab masalah pembeli, menampilkan portofolio/bukti nyata, rincian layanan yang transparan, dan tombol WhatsApp melayang (floating CTA) yang mudah diklik.</li>
  <li><strong>Arsitektur SEO On-Page &amp; Schema Markup Valid:</strong> Tag H1–H3 rapi, URL bersih, meta title &amp; description menarik klik, sitemap XML otomatis, serta integrasi Google Search Console agar cepat terindeks halaman 1.</li>
  <li><strong>Keamanan HTTPS SSL &amp; Proteksi Anti-Malware:</strong> Bebas dari tema atau plugin bajakan yang sering menjadi celah sisipan halaman judi online yang merusak reputasi domain bisnis.</li>
  <li><strong>Kepemilikan Penuh Domain &amp; Akses Hosting:</strong> Klien memegang kendali penuh atas aset digitalnya, lengkap dengan garansi pemeliharaan teknis resmi dari tim developer.</li>
</ul>
HTML;

        if ($isLaravel) {
            $specificSectionHeading = 'Mengapa Website Custom Laravel Jauh Lebih Aman &amp; Kencang Dibanding CMS Pasaran?';
            $specificSectionBody = <<<HTML
<p>Untuk perusahaan yang membutuhkan stabilitas tinggi dan perlindungan reputasi merek, memilih <strong>{$focus}</strong> berbasis framework Laravel memberikan keunggulan struktural yang tidak bisa ditandingi template CMS instan:</p>
<ul>
  <li><strong>Kebal dari Celah Plugin Bajakan &amp; Malware Judi Online:</strong> Laravel tidak bergantung pada puluhan plugin pihak ketiga yang rawan dibobol. Proteksi bawaan terhadap SQL Injection, XSS, dan CSRF sudah aktif di level inti kode.</li>
  <li><strong>Tahan Lonjakan Ribuan Pengunjung Sekaligus:</strong> Dengan arsitektur MVC yang bersih, query database teroptimasi, serta dukungan Redis/OPcache, website tetap responsif saat kampanye iklan atau promosi besar berjalan.</li>
  <li><strong>Fitur 100% Custom Sesuai Alur Bisnis:</strong> Mulai dari kalkulator penawaran otomatis, portal klien, manajemen katalog produk, integrasi payment gateway, hingga dashboard admin ringan yang mudah dipakai staf non-IT.</li>
  <li><strong>Skor Core Web Vitals &amp; PageSpeed 95+:</strong> Tanpa skrip bloatware yang tidak terpakai, halaman terbuka seketika sehingga disukai algoritma peringkat Google.</li>
</ul>
HTML;
        } elseif ($isFactory) {
            $specificSectionHeading = 'Elemen Wajib Website Company Profile Pabrik &amp; Perusahaan B2B agar Lolos Verifikasi Tender';
            $specificSectionBody = <<<HTML
<p>Bagi manufaktur, supplier, dan kontraktor di kawasan industri {$geo}, website company profile adalah wajah kredibilitas pertama yang diperiksa tim procurement dan buyer korporat sebelum menjadwalkan kunjungan pabrik:</p>
<ul>
  <li><strong>Profil Legalitas, Kapasitas Produksi &amp; Sertifikasi:</strong> Tampilkan profil perusahaan, standar mutu (ISO/SNI), kapasitas mesin, serta galeri fasilitas produksi yang meyakinkan.</li>
  <li><strong>Katalog Produk &amp; Spesifikasi Teknis Terstruktur:</strong> Permudah tim purchasing klien menemukan spesifikasi material, minimum order, dan tombol Request for Quotation (RFQ) langsung ke tim sales Anda.</li>
  <li><strong>Domain Resmi .co.id &amp; Email Korporat:</strong> Penggunaan email berdomain sendiri seperti <code>sales@perusahaananda.co.id</code> meningkatkan tingkat kepercayaan secara drastis dibandingkan email gratisan saat mengirim penawaran tender.</li>
  <li><strong>Optimasi Kata Kunci B2B Lokal &amp; Nasional:</strong> Menangkap pencarian buyer yang mengetikkan nama produk manufaktur atau jasa industri di area {$geo} dan Jabodetabek.</li>
</ul>
HTML;
        } elseif ($isSpeed) {
            $specificSectionHeading = 'Rahasia Teknis Mencapai Skor Google PageSpeed 95+ dan Bebas RTO';
            $specificSectionBody = <<<HTML
<p>Website cepat bukan kebetulan, melainkan hasil rekayasa teknis yang disiplin sejak tahap perancangan. Berikut komponen utama yang diterapkan tim <strong>PT. Nazwa Graha Pratama</strong> dalam layanan <strong>{$focus}</strong>:</p>
<ul>
  <li><strong>Cloud Server NVMe dengan Uptime 99,9%:</strong> Menghindari shared hosting murahan yang penuh sesak ribuan situs sehingga bebas dari galat 503 atau Request Time Out (RTO).</li>
  <li><strong>Optimasi Aset Modern (WebP &amp; Lazy Loading):</strong> Seluruh gambar dikompresi ke format WebP ringan tanpa mengurangi ketajaman visual, sehingga metrik Largest Contentful Paint (LCP) terjaga di bawah 2 detik.</li>
  <li><strong>Kode Bersih Tanpa Bloatware:</strong> Meminimalkan JavaScript dan CSS yang memblokir rendering (render-blocking resources) agar tampilan langsung muncul di layar ponsel pengguna.</li>
  <li><strong>Caching Multi-Layer &amp; CDN Ready:</strong> Memastikan respon server (TTFB) sangat rendah baik untuk pengunjung lokal {$geo} maupun seluruh Indonesia.</li>
</ul>
HTML;
        } elseif ($isPrice) {
            $specificSectionHeading = 'Bedah Komponen Biaya Pembuatan Website: Apa Saja yang Sebenarnya Anda Bayar?';
            $specificSectionBody = <<<HTML
<p>Banyak pemilik usaha di {$geo} bingung mengapa ada penawaran website seharga Rp 300 ribu sementara yang lain Rp 2,5 juta hingga belasan juta. Memahami komponen pembentuk <strong>{$focus}</strong> melindungi Anda dari jebakan biaya tersembunyi:</p>
<ul>
  <li><strong>Registrasi Domain Resmi (.com / .co.id):</strong> Identitas merek jangka panjang yang wajib didaftarkan atas nama bisnis Anda dengan biaya perpanjangan tahunan yang jelas sejak awal.</li>
  <li><strong>Kualitas Cloud Hosting &amp; SSL:</strong> Menentukan kecepatan akses, kapasitas penyimpanan, serta kestabilan website agar tidak sering down.</li>
  <li><strong>Desain UI/UX &amp; Copywriting Penjualan:</strong> Website yang dirancang khusus sesuai karakter bisnis Anda jauh lebih efektif mengonversi pengunjung menjadi pembeli dibanding template generik.</li>
  <li><strong>Setup SEO Dasar, Integrasi WhatsApp &amp; Garansi Maintenance:</strong> Termasuk pendaftaran Google Search Console, sitemap, backup berkala, serta dukungan teknis jika ada kendala.</li>
</ul>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Inti Panduan</div>
  <p><strong>{$title}</strong> — Memiliki website bisnis yang cepat, aman, dan teroptimasi SEO adalah aset penjualan 24 jam bagi pelaku usaha di <strong>{$geo}</strong>. Panduan ini membedah akar masalah website sepi orderan, standar teknis wajib agar tembus halaman 1 Google, rincian paket biaya transparan mulai Rp 1.500.000, hingga cara memulai bersama <strong>PT. Nazwa Graha Pratama</strong>.</p>
</div>

<p>Memilih layanan <strong>{$focus}</strong> yang tepat bukan sekadar mencari harga paling murah, melainkan memastikan setiap rupiah yang Anda investasikan mampu mendatangkan calon pelanggan baru secara konsisten. Di wilayah <strong>{$geo}</strong>, persaingan bisnis digital makin ketat: calon pembeli kini selalu mencari referensi di Google sebelum menghubungi penjual lewat WhatsApp.</p>

<h2 id="akar-masalah-website-bisnis">1. Realita di Lapangan: Mengapa Banyak Website Bisnis di {$geo} Gagal Menghasilkan Orderan?</h2>
<p>Dari hasil audit puluhan website UMKM dan perusahaan di {$geo}, tim web developer <strong>PT. Nazwa Graha Pratama</strong> menemukan pola masalah yang terus berulang:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Sebagian besar kasus berawal dari keputusan terburu-buru memilih jasa pembuatan web yang hanya mengejar tampilan sekilas tanpa memperhatikan fondasi teknis. Website selesai dalam sehari menggunakan template berat, namun tidak pernah diatur struktur kata kuncinya, tidak ramah pengguna HP, dan tidak memiliki alur ajakan konsultasi (CTA) yang jelas. Akibatnya, website tenggelam di halaman belakang Google dan pemilik usaha merasa kapok berinvestasi di dunia digital.</p>

<h2 id="standar-teknis-website">2. {$specificSectionHeading}</h2>
{$specificSectionBody}

<h2 id="checklist-audit-website">3. Checklist Evaluasi Sebelum Anda Memesan {$focus}</h2>
<p>Sebelum menyetujui penawaran dari vendor mana pun, pastikan Anda menanyakan dan memverifikasi 6 poin berikut agar tidak kecewa di kemudian hari:</p>
<ol>
  <li><strong>Cek Portofolio Live &amp; Kecepatannya:</strong> Buka contoh website yang pernah dibuat vendor tersebut di ponsel Anda, lalu uji skornya di Google PageSpeed Insights.</li>
  <li><strong>Pastikan Transparansi Biaya Perpanjangan Tahun Berikutnya:</strong> Tanyakan secara tertulis berapa biaya perpanjangan domain dan hosting di tahun ke-2 agar tidak kaget dengan tagihan mendadak.</li>
  <li><strong>Tanyakan Struktur SEO &amp; Indexing Google:</strong> Pastikan layanan sudah mencakup pengaturan Meta Title, Meta Description, Sitemap XML, dan pendaftaran Google Search Console.</li>
  <li><strong>Verifikasi Hak Akses Penuh:</strong> Pastikan Anda menerima akses login admin website dan transparansi kepemilikan domain.</li>
  <li><strong>Keamanan &amp; Backup Berkala:</strong> Pastikan website bebas dari plugin bajakan serta dilengkapi sertifikat SSL aktif dan jadwal backup rutin.</li>
  <li><strong>Alamat Kantor Fisik &amp; Garansi Resmi:</strong> Pilih mitra berbadan usaha atau berkantor jelas di {$geo} agar mudah diajak berdiskusi dan bertanggung jawab penuh setelah proyek serah terima.</li>
</ol>

<h2 id="rincian-paket-biaya-website">4. Rincian Paket &amp; Estimasi Biaya Pembuatan Website di PT. Nazwa Graha Pratama</h2>
<p>Kami menyusun pilihan paket <strong>{$focus}</strong> yang transparan tanpa biaya tersembunyi, disesuaikan dengan skala bisnis UMKM hingga korporat di {$geo}:</p>

<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk melihat detail lengkap →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Paket Layanan Website</th>
        <th>Spesifikasi &amp; Fitur Utama</th>
        <th>Ideal Untuk</th>
        <th>Estimasi Investasi</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Paket Starter UMKM</strong></td>
        <td>Landing Page konversi tinggi, Gratis Domain .com, Cloud Hosting SSD, SSL HTTPS, Tombol Order WhatsApp, Setup SEO Dasar, Garansi 3 Bulan.</td>
        <td>UMKM, Toko Lokal, Penyedia Jasa Perorangan di {$geo}.</td>
        <td><strong>Mulai Rp 1.500.000</strong></td>
      </tr>
      <tr>
        <td><strong>Paket Bisnis Pro (Favorit)</strong></td>
        <td>Website Company Profile Multi-Page (hingga 7 halaman), Desain Custom Elegan, Optimasi SEO Lokal &amp; Google Maps, Skor Speed 90+, Email Bisnis, Garansi 6 Bulan.</td>
        <td>Perusahaan CV/PT, Klinik, Sekolah, Restoran, Villa &amp; Properti.</td>
        <td><strong>Mulai Rp 2.500.000</strong></td>
      </tr>
      <tr>
        <td><strong>Paket Custom Laravel Enterprise</strong></td>
        <td>Aplikasi Web Custom Framework Laravel, Database MySQL Teroptimasi, Dashboard Admin Khusus, Keamanan Anti-Malware, Tahan Trafik Tinggi, Garansi 12 Bulan.</td>
        <td>Pabrik Manufaktur, Portal Bisnis, Startup, Sistem Informasi Khusus.</td>
        <td><strong>Mulai Rp 4.500.000+</strong></td>
      </tr>
    </tbody>
  </table>
</div>

<h2 id="alur-pengerjaan-website">5. Alur Pengerjaan Cepat, Rapi, dan Terima Beres</h2>
<p>Anda tidak perlu pusing memikirkan istilah teknis yang rumit. Tim <strong>PT. Nazwa Graha Pratama</strong> menangani seluruh proses secara terstruktur dalam 4 tahap:</p>
<ol>
  <li><strong>Konsultasi Kebutuhan &amp; Riset Kata Kunci:</strong> Kami memetakan target pembeli Anda di {$geo}, layanan unggulan, dan kata kunci potensial di Google.</li>
  <li><strong>Perancangan Desain &amp; Pengembangan:</strong> Tim desainer dan developer membangun tampilan responsif mobile-first beserta struktur konten yang persuasif.</li>
  <li><strong>Uji Kecepatan, Keamanan &amp; Setup SEO:</strong> Website diuji di berbagai perangkat, dioptimasi kecepatannya, dipasangi Schema Markup valid, dan didaftarkan ke Google Search Console.</li>
  <li><strong>Peluncuran, Pelatihan Singkat &amp; Garansi:</strong> Website resmi tayang, Anda mendapatkan panduan penggunaan dashboard, serta dukungan garansi teknis penuh.</li>
</ol>

<h2 id="keunggulan-ngp-website">6. Mengapa Pengusaha di {$geo} Mempercayakan Website Bisnisnya kepada PT. Nazwa Graha Pratama?</h2>
<p>Berlokasi nyata di <strong>Jl. Banjarwangi 1 Blok A2 No.9, Ciawi, Bogor</strong>, <strong>PT. Nazwa Graha Pratama</strong> menggabungkan ketangguhan rekayasa web modern dengan pemahaman tajam tentang strategi SEO lokal. Kami tidak hanya membuat website yang enak dilihat, melainkan mesin pencari prospek yang bekerja 24 jam untuk meningkatkan omzet Anda.</p>

<div class="article-highlight-box">
  <div class="article-highlight-title">Siap Punya Website Profesional yang Menghasilkan Orderan?</div>
  <p>Konsultasikan rencana website bisnis Anda secara gratis bersama tim ahli kami. Lihat detail paket lengkap di halaman <a href="{$serviceUrl}">Layanan Jasa Pembuatan Website PT. Nazwa Graha Pratama</a> atau langsung chat WhatsApp ke <a href="https://wa.me/6281298506111?text={$waText}" target="_blank" rel="noopener">0812-9850-6111</a> untuk mendapatkan estimasi RAB dan rekomendasi konsep terbaik hari ini.</p>
</div>
HTML;
    }

    /**
     * Generator Khusus Kategori SEO & DIGITAL (100% Fokus SEO, Google Maps, Schema & GEO AI).
     */
    protected function buildSeoArticle(array $topicData): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $serviceUrl = $this->resolveServiceUrl('SEO & DIGITAL');
        $waText = urlencode("Halo PT. Nazwa Graha Pratama, saya membaca artikel \"{$topicData['title']}\" dan ingin konsultasi audit & optimasi SEO.");
        $lowerTitle = strtolower($topicData['title']);

        $isGeoAi = Str::contains($lowerTitle, ['geo', 'gemini', 'chatgpt', 'ai']);
        $isAudit = Str::contains($lowerTitle, ['audit', 'sepi', 'memperbaiki']);
        $isMaps = Str::contains($lowerTitle, ['maps', 'riset kata kunci', 'lokal']);
        $isSchema = Str::contains($lowerTitle, ['schema', 'on-page']);

        $coreStrategyTitle = 'Pilar Strategi SEO Modern untuk Mendominasi Halaman 1 Google';
        $coreStrategyHtml = <<<HTML
<p>Agar website bisnis Anda di {$geo} konsisten naik ke posisi teratas tanpa takut terkena penalti algoritma Google, optimasi <strong>{$focus}</strong> wajib menerapkan 4 pilar teknik white-hat berikut:</p>
<ul>
  <li><strong>Riset Kata Kunci Berbasis Buyer Intent:</strong> Memprioritaskan kata kunci yang diketik orang saat siap membeli atau memesan jasa (transaksional), bukan sekadar kata kunci umum yang ramai klik tapi nol konversi.</li>
  <li><strong>Optimasi On-Page &amp; Arsitektur Konten E-E-A-T:</strong> Menyusun judul, heading H1–H3, meta snippet, dan isi konten yang langsung menjawab kebutuhan calon pelanggan secara mendalam dan kredibel.</li>
  <li><strong>Technical SEO &amp; Core Web Vitals Sehat:</strong> Memastikan sitemap XML, canonical URL, kecepatan muat mobile, dan pengindeksan di Google Search Console bersih dari error kritis.</li>
  <li><strong>Otoritas Lokal (Local SEO &amp; Google Business Profile):</strong> Menyinkronkan data NAP (Nama, Alamat, Nomor Telepon) antara website dan Google Maps agar bisnis Anda muncul di kotak 3 besar peta Google.</li>
</ul>
HTML;

        if ($isGeoAi) {
            $coreStrategyTitle = 'Cara Kerja GEO (Generative Engine Optimization) agar Brand Anda Direkomendasikan Gemini &amp; ChatGPT';
            $coreStrategyHtml = <<<HTML
<p>Mesin pencari AI seperti Google AI Overviews, Gemini, dan SearchGPT tidak sekadar mencocokkan kata kunci—mereka membaca <strong>entitas, struktur fakta langsung, dan kredibilitas sumber</strong>. Berikut teknik inti <strong>{$focus}</strong> yang terbukti efektif:</p>
<ul>
  <li><strong>Blok Direct Answer (TL;DR) di Awal Halaman:</strong> Menyajikan ringkasan 2–3 kalimat padat fakta yang langsung menjawab pertanyaan utama pencari sehingga mudah dikutip oleh Google AI Overviews.</li>
  <li><strong>Structured Data JSON-LD Tanpa Error:</strong> Menggunakan skema <code>LocalBusiness</code>, <code>BlogPosting</code>, <code>BreadcrumbList</code>, dan <code>FAQPage</code> secara valid agar mesin AI memahami siapa Anda, apa layanan Anda, dan di mana lokasi kantor Anda.</li>
  <li><strong>Pengayaan Semantic Entities &amp; LSI:</strong> Menyebutkan istilah teknis, cakupan wilayah {$geo}, kisaran harga transparan, dan bukti layanan nyata untuk memperkuat topical authority.</li>
  <li><strong>Format Konten Mudah Dipindai (Tabel &amp; Daftar Terstruktur):</strong> Mesin AI menyukai tabel perbandingan dan poin langkah konkret sebagai bahan rujukan jawaban ringkas.</li>
</ul>
HTML;
        } elseif ($isAudit) {
            $coreStrategyTitle = '5 Penyebab Utama Website Sepi Pengunjung (Hasil Audit Google Search Console)';
            $coreStrategyHtml = <<<HTML
<p>Saat tim <strong>PT. Nazwa Graha Pratama</strong> menjalankan <strong>{$focus}</strong>, berikut 5 masalah teknis paling sering ditemukan yang membuat website bisnis sepi pengunjung:</p>
<ul>
  <li><strong>Halaman Tidak Terindeks atau Terblokir Robots/Noindex:</strong> Website bisa dibuka manual, tetapi Google tidak menyimpannya ke indeks pencarian karena kesalahan konfigurasi teknis atau sitemap rusak.</li>
  <li><strong>Kanibalisasi &amp; Salah Bidik Kata Kunci:</strong> Judul halaman terlalu umum sehingga gagal bersaing dengan portal raksasa, sementara kata kunci lokal {$geo} berniat beli tinggi malah tidak dibidik.</li>
  <li><strong>Meta Title &amp; Description Tidak Menarik Klik (CTR Rendah):</strong> Tampil di Google namun terpotong atau tidak meyakinkan, sehingga pencari lebih memilih mengklik kompetitor di bawahnya.</li>
  <li><strong>Loading Mobile Lambat &amp; Struktur Heading Acak:</strong> Penggunaan gambar berukuran megabyte dan banyak tag H1 ganda membuat pengalaman pengguna buruk dan bounce rate tinggi.</li>
  <li><strong>Error Schema Markup di GSC:</strong> Pemasangan struktur data yang keliru memicu peringatan kritis di Google Search Console dan menghambat tampilnya Rich Snippet.</li>
</ul>
HTML;
        } elseif ($isMaps) {
            $coreStrategyTitle = 'Metode Riset Kata Kunci Lokal &amp; Dominasi Google Maps (Local Pack) di {$geo}';
            $coreStrategyHtml = <<<HTML
<p>Pencarian lokal seperti <em>"jasa ... terdekat di {$geo}"</em> memiliki tingkat konversi telepon dan WhatsApp jauh lebih tinggi dibanding pencarian nasional. Begini cara mengeksekusi <strong>{$focus}</strong> secara tepat:</p>
<ul>
  <li><strong>Pemetaan Kata Kunci Layanan + Kecamatan/Kota:</strong> Kombinasikan kata kunci inti layanan dengan area potensial seperti Ciawi, Sentul, Cibinong, Kota Bogor, dan sekitarnya.</li>
  <li><strong>Optimasi Profil Google Business Profile 100%:</strong> Lengkapi kategori utama &amp; tambahan, jam operasional, deskripsi berkunci kata, foto asli kantor/tim ber-geotag, serta tautan ke halaman layanan website.</li>
  <li><strong>Strategi Ulasan Pelanggan Berkata Kunci Alami:</strong> Ajak klien puas memberikan ulasan autentik yang menyebutkan layanan yang mereka gunakan, lalu balas setiap ulasan secara profesional.</li>
  <li><strong>Halaman Landing Lokal yang Relevan:</strong> Buat konten edukatif dan halaman layanan yang secara nyata membahas kebutuhan pelanggan di area {$geo}.</li>
</ul>
HTML;
        } elseif ($isSchema) {
            $coreStrategyTitle = 'Checklist Optimasi On-Page &amp; Pemasangan Schema Markup JSON-LD Valid GSC';
            $coreStrategyHtml = <<<HTML
<p>Menerapkan <strong>{$focus}</strong> yang benar membantu crawler Google memahami konteks halaman dalam hitungan milidetik sekaligus membuka peluang tampilnya Rich Results:</p>
<ul>
  <li><strong>Hierarki Heading Presisi:</strong> Gunakan tepat 1 tag <code>&lt;h1&gt;</code> berisi focus keyword, diikuti <code>&lt;h2&gt;</code> dan <code>&lt;h3&gt;</code> yang logis dan fokus pada satu topik utama.</li>
  <li><strong>Meta Title (≤ 65 Karakter) &amp; Meta Description (150–160 Karakter):</strong> Pastikan tidak terpotong di SERP Google dan memuat manfaat utama + ajakan aksi.</li>
  <li><strong>Internal Linking Kontekstual:</strong> Hubungkan artikel pendukung ke halaman layanan utama dengan anchor text yang relevan untuk mengalirkan otoritas halaman.</li>
  <li><strong>Validasi Schema JSON-LD:</strong> Gunakan tipe skema yang tepat (<code>BlogPosting</code> + <code>BreadcrumbList</code> + <code>FAQPage</code> pada artikel; <code>LocalBusiness</code> pada halaman utama/layanan) dan hindari menempelkan <code>aggregateRating</code> pada tipe <code>Service</code> yang memicu error kritis di GSC.</li>
</ul>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Inti Panduan SEO &amp; GEO</div>
  <p><strong>{$title}</strong> — Mendominasi hasil pencarian Google dan rekomendasi AI di wilayah <strong>{$geo}</strong> adalah cara paling efisien untuk mendatangkan pelanggan potensial tanpa terus-menerus membakar anggaran iklan harian. Panduan ini mengulas diagnosa masalah visibilitas, langkah optimasi terukur, serta estimasi layanan SEO bergaransi dari <strong>PT. Nazwa Graha Pratama</strong>.</p>
</div>

<p>Setiap hari, ratusan hingga ribuan calon pelanggan di <strong>{$geo}</strong> mengetikkan kebutuhan produk dan jasa mereka langsung di kolom pencarian Google maupun asisten AI. Jika website bisnis Anda tidak berada di halaman pertama, hampir seluruh peluang transaksi tersebut otomatis diambil oleh kompetitor. Melalui panduan <strong>{$focus}</strong> ini, kami membagikan kerangka kerja nyata yang terbukti meningkatkan peringkat dan rasio chat masuk.</p>

<h2 id="masalah-visibilitas-google">1. Mengapa Website Bisnis Anda Sulit Ditemukan di Halaman 1 Google?</h2>
<p>Berdasarkan pengalaman tim SEO <strong>PT. Nazwa Graha Pratama</strong> menangani klien lokal di {$geo}, kendala paling sering dialami pemilik usaha adalah:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Banyak pemilik bisnis mengira setelah website selesai dibuat, pengunjung akan otomatis berdatangan. Padahal, tanpa optimasi kata kunci, pembenahan teknis Google Search Console, dan penguatan sinyal lokal, Google tidak memiliki alasan kuat untuk menempatkan website Anda di atas pesaing yang sudah lebih dulu mengoptimasi halamannya.</p>

<h2 id="strategi-inti-seo">2. {$coreStrategyTitle}</h2>
{$coreStrategyHtml}

<h2 id="perbandingan-seo-vs-iklan">3. Perbandingan ROI: Optimasi SEO Organik vs Iklan Berbayar Jangka Panjang</h2>
<p>Berikut perbandingan objektif mengapa <strong>{$focus}</strong> menjadi investasi pemasaran paling sehat untuk pertumbuhan bisnis berkelanjutan di {$geo}:</p>

<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk melihat perbandingan →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Aspek Evaluasi</th>
        <th>Iklan Berbayar (Ads)</th>
        <th>Optimasi SEO &amp; GEO Organik (NGP)</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Keberlanjutan Trafik</strong></td>
        <td>Langsung hilang begitu saldo iklan habis.</td>
        <td><strong>Stabil jangka panjang</strong> selama halaman terawat di posisi atas.</td>
      </tr>
      <tr>
        <td><strong>Tingkat Kepercayaan Pembeli</strong></td>
        <td>Sebagian pengguna melewati label "Bersponsor".</td>
        <td><strong>Lebih dipercaya</strong> karena tampil organik di Google Search, Maps &amp; AI.</td>
      </tr>
      <tr>
        <td><strong>Biaya Per Prospek (CPL)</strong></td>
        <td>Cenderung naik seiring ketatnya lelang kata kunci.</td>
        <td><strong>Semakin murah</strong> seiring bertambahnya kata kunci yang ranking #1.</td>
      </tr>
      <tr>
        <td><strong>Aset Digital Perusahaan</strong></td>
        <td>Tidak meninggalkan aset halaman permanen.</td>
        <td><strong>Membangun otoritas domain</strong> dan perpustakaan konten permanen.</td>
      </tr>
    </tbody>
  </table>
</div>

<h2 id="langkah-eksekusi-seo">4. Tahapan Kerja Optimasi SEO Transparan di PT. Nazwa Graha Pratama</h2>
<ol>
  <li><strong>Audit Teknis &amp; Google Search Console:</strong> Pembersihan error indexing, validasi schema JSON-LD, perbaikan kecepatan halaman, dan arsitektur URL.</li>
  <li><strong>Pemetaan Kata Kunci Transaksional {$geo}:</strong> Menentukan daftar kata kunci prioritas yang paling cepat menghasilkan prospek WhatsApp dan telepon.</li>
  <li><strong>Optimasi On-Page, Konten &amp; GEO AI:</strong> Pembaruan meta tag, penguatan halaman layanan, serta publikasi artikel pilar berstandar E-E-A-T dan Direct Answer AI.</li>
  <li><strong>Pelaporan Transparan Bulanan:</strong> Anda menerima laporan pergerakan peringkat kata kunci, pertumbuhan klik/impresi GSC, dan evaluasi konversi leads setiap bulan.</li>
</ol>

<h2 id="mulai-dominasi-google">5. Siap Membawa Bisnis Anda ke Peringkat #1 Google di {$geo}?</h2>
<p>Jangan biarkan kompetitor terus mengambil pelanggan yang seharusnya menjadi milik Anda. Tim spesialis SEO &amp; GEO <strong>PT. Nazwa Graha Pratama</strong> di Ciawi Bogor siap melakukan audit awal website Anda dan menyusun peta jalan optimasi yang terukur.</p>

<div class="article-highlight-box">
  <div class="article-highlight-title">Dapatkan Audit SEO Awal Gratis untuk Website Bisnis Anda</div>
  <p>Pelajari rincian paket optimasi kami di <a href="{$serviceUrl}">Halaman Jasa SEO Murah Bergaransi PT. Nazwa Graha Pratama</a> atau kirimkan alamat website Anda via WhatsApp ke <a href="https://wa.me/6281298506111?text={$waText}" target="_blank" rel="noopener">0812-9850-6111</a> sekarang juga.</p>
</div>
HTML;
    }

    /**
     * Generator Khusus Kategori INFRASTRUKTUR IT (100% Fokus Jaringan LAN, Wi-Fi, Mikrotik, Rack Server).
     */
    protected function buildNetworkArticle(array $topicData): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $serviceUrl = $this->resolveServiceUrl('INFRASTRUKTUR IT');
        $waText = urlencode("Halo PT. Nazwa Graha Pratama, saya membaca artikel \"{$topicData['title']}\" dan ingin survei/konsultasi jaringan kantor.");
        $lowerTitle = strtolower($topicData['title']);

        $isWifi = Str::contains($lowerTitle, ['wi-fi', 'wifi', 'bandwidth', 'access point']);
        $isRack = Str::contains($lowerTitle, ['rack', 'perapihan', 'cibinong']);
        $isFactory = Str::contains($lowerTitle, ['pabrik', 'tikus', 'fiber optic']);

        $techSectionTitle = 'Standar Teknis Instalasi Jaringan LAN Cat6 &amp; Mikrotik Anti-RTO';
        $techSectionBody = <<<HTML
<p>Untuk memastikan koneksi kantor di {$geo} berjalan stabil sepanjang jam operasional, tim Network Engineer <strong>PT. Nazwa Graha Pratama</strong> menerapkan standar instalasi terstruktur berikut:</p>
<ul>
  <li><strong>Kabel UTP Cat6 Tembaga Murni (Full Copper):</strong> Menjamin kecepatan Gigabit stabil hingga jarak 90–100 meter tanpa penurunan sinyal seperti pada kabel CCA murahan.</li>
  <li><strong>Pelindung Jalur Pipa Conduit &amp; Tray Kabel Rapi:</strong> Melindungi kabel dari gigitan tikus, kelembapan plafon, serta menjaga jarak aman dari kabel listrik tegangan tinggi untuk mencegah interferensi.</li>
  <li><strong>Router Mikrotik dengan Manajemen Bandwidth (QoS):</strong> Membagi jatah internet secara adil antar divisi dan mendukung failover otomatis jika Anda memakai 2 provider ISP.</li>
  <li><strong>Pengujian &amp; Pelabelan Setiap Titik:</strong> Setiap port dan ujung kabel diberi label nomor permanen dan diuji menggunakan LAN tester sebelum serah terima.</li>
</ul>
HTML;

        if ($isWifi) {
            $techSectionTitle = 'Solusi Konkret Mengatasi Wi-Fi Kantor Lemot: Manajemen Bandwidth &amp; Access Point Bisnis';
            $techSectionBody = <<<HTML
<p>Menambah kecepatan paket internet ISP saja tidak akan menyelesaikan masalah Wi-Fi lemot jika perangkat pemancar dan pembagian trafiknya masih standar rumahan. Berikut langkah perbaikan <strong>{$focus}</strong> yang tepat:</p>
<ul>
  <li><strong>Upgrade ke Access Point Kelas Bisnis (Wi-Fi 6 Dual-Band):</strong> Mampu menampung 50–100+ perangkat aktif bersamaan tanpa hang, lengkap dengan fitur seamless roaming antar lantai kantor.</li>
  <li><strong>Konfigurasi Bandwidth Management (Simple Queue / Queue Tree):</strong> Membatasi kecepatan maksimal per perangkat agar satu orang yang mengunduh file besar tidak melumpuhkan rapat Zoom direksi.</li>
  <li><strong>Segmentasi SSID Staf dan Wi-Fi Tamu (Guest VLAN):</strong> Memisahkan trafik tamu dari jaringan internal kantor demi keamanan data keuangan dan stabilitas bandwidth kerja.</li>
  <li><strong>Pemetaan Penempatan (Site Survey) Anti Dead-Zone:</strong> Menentukan titik pemasangan Access Point di plafon agar sinyal merata hingga ruang rapat dan sudut kantor.</li>
</ul>
HTML;
        } elseif ($isRack) {
            $techSectionTitle = 'Tahapan Profesional Perapihan Rack Server &amp; Cabling Management Tanpa Mengganggu Operasional';
            $techSectionBody = <<<HTML
<p>Rack server yang penuh kabel kusut (<em>spaghetti cable</em>) adalah bom waktu operasional. Berikut standar pengerjaan <strong>{$focus}</strong> oleh tim kami:</p>
<ul>
  <li><strong>Tracing &amp; Inventarisasi Port Sebelum Pencabutan:</strong> Memetakan seluruh koneksi aktif (server, switch, NVR CCTV, Access Point, PC divisi) agar tidak ada titik yang salah sambung.</li>
  <li><strong>Pemasangan Patch Panel &amp; Wire Management:</strong> Menggunakan patch cord Cat6 pendek berkualitas tinggi dengan jalur sisir kabel horizontal/vertikal yang simetris.</li>
  <li><strong>Pelabelan Permanen &amp; Kode Warna Kabel:</strong> Membedakan kabel server, uplink ISP, Access Point, dan workstation sehingga troubleshooting di masa depan hanya butuh hitungan menit.</li>
  <li><strong>Optimasi Pendinginan Rack &amp; Dokumentasi Topologi:</strong> Memastikan kipas exhaust rack berfungsi optimal serta menyerahkan peta diagram jaringan lengkap kepada manajemen.</li>
</ul>
HTML;
        } elseif ($isFactory) {
            $techSectionTitle = 'Arsitektur Jaringan Komputer Pabrik: Anti Tikus, Backbone Fiber Optic &amp; Keamanan VLAN';
            $techSectionBody = <<<HTML
<p>Lingkungan pabrik dan gudang di kawasan industri {$geo} memiliki tantangan ekstrem dibanding kantor biasa. Implementasi <strong>{$focus}</strong> wajib memenuhi standar industrial:</p>
<ul>
  <li><strong>Backbone Fiber Optic Antar Gedung/Gudang:</strong> Jarak di atas 90 meter antar bangunan wajib menggunakan Fiber Optic agar kebal terhadap interferensi elektromagnetik mesin produksi dan lonjakan petir.</li>
  <li><strong>Proteksi Pipa Conduit Galvanis/PVC Tebal:</strong> Mencegah kerusakan fisik kabel akibat hama tikus, debu industri, maupun aktivitas forklift di area gudang.</li>
  <li><strong>Segmentasi VLAN Produksi, Administrasi &amp; Tamu:</strong> Mengisolasi jaringan mesin/ERP produksi dari perangkat pribadi atau Wi-Fi tamu untuk mencegah kebocoran data dan penyebaran virus lokal.</li>
  <li><strong>Redundansi Switch &amp; Proteksi UPS Rack:</strong> Menjaga sistem pencetakan surat jalan dan absensi tetap menyala saat terjadi kedipan listrik pabrik.</li>
</ul>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Teknis Infrastruktur Jaringan</div>
  <p><strong>{$title}</strong> — Koneksi jaringan lokal yang stabil, rapi, dan bebas Request Time Out (RTO) adalah tulang punggung produktivitas perkantoran dan pabrik di <strong>{$geo}</strong>. Panduan ini membahas diagnosa akar gangguan jaringan, standar instalasi kabel Cat6/Mikrotik/Wi-Fi bisnis, serta estimasi pengerjaan bergaransi oleh <strong>PT. Nazwa Graha Pratama</strong>.</p>
</div>

<p>Gangguan internet dan jaringan lokal yang sering putus-nyambung bukan sekadar masalah sepele—setiap satu jam jaringan mati pada kantor berisi 20 karyawan berarti hilangnya 20 jam kerja produktif, tertundanya pengiriman barang, hingga gagalnya rapat penting dengan klien. Melalui panduan <strong>{$focus}</strong> ini, tim Network Engineer kami memaparkan standar teknis yang terbukti menciptakan jaringan stabil jangka panjang.</p>

<h2 id="masalah-jaringan-kantor">1. Masalah Jaringan yang Paling Sering Kami Temui di {$geo}</h2>
<p>Saat melakukan survei dan audit jaringan di perkantoran, klinik, gudang, hingga pabrik di {$geo}, keluhan berikut hampir selalu menjadi pemicu utama:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Akar masalahnya jarang berada pada provider internet semata, melainkan pada desain topologi jaringan internal yang tidak dirancang untuk bertumbuh (<em>non-scalable</em>), penggunaan perangkat kelas rumahan untuk beban kerja komersial, serta instalasi kabel tanpa pelindung dan dokumentasi.</p>

<h2 id="standar-instalasi-jaringan">2. {$techSectionTitle}</h2>
{$techSectionBody}

<h2 id="audit-mandiri-jaringan">3. 4 Langkah Cek Cepat Kondisi Jaringan Kantor Anda Hari Ini</h2>
<ol>
  <li><strong>Uji Stabilitas Ping Berkelanjutan:</strong> Jalankan perintah <code>ping 8.8.8.8 -t</code> di Command Prompt selama 5 menit. Jika latency melonjak di atas 100ms atau muncul <em>Request Time Out</em>, ada bottleneck di router atau kabel internal.</li>
  <li><strong>Periksa Suhu Router &amp; Switch Utama:</strong> Perangkat yang terlalu panas di ruang tertutup tanpa ventilasi akan mengalami <em>thermal throttling</em> dan sering restart sendiri.</li>
  <li><strong>Cek Kerapian &amp; Label Kabel:</strong> Pastikan tidak ada kabel terkelupas, konektor RJ45 longgar, atau tumpukan switch mini yang disambung berantai (<em>daisy-chain</em>).</li>
  <li><strong>Evaluasi Pembagian Akses Tamu:</strong> Pastikan tamu atau ponsel pribadi karyawan tidak terhubung ke segmen jaringan yang sama dengan server keuangan/ERP kantor.</li>
</ol>

<h2 id="estimasi-layanan-jaringan">4. Skema Layanan &amp; Transparansi Pengerjaan Jaringan PT. Nazwa Graha Pratama</h2>
<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk detail layanan →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Jenis Pekerjaan Jaringan</th>
        <th>Cakupan Teknis</th>
        <th>Estimasi Pengerjaan</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Penarikan Kabel LAN Cat6 Terstruktur</strong></td>
        <td>Kabel Cat6 tembaga murni, pipa conduit/ducting rapi, crimping RJ45, pelabelan port &amp; uji LAN tester.</td>
        <td>1 – 3 Hari Kerja (Sesuai jumlah titik)</td>
      </tr>
      <tr>
        <td><strong>Konfigurasi Router Mikrotik &amp; Wi-Fi Bisnis</strong></td>
        <td>Setting QoS manajemen bandwidth, failover dual ISP, Guest VLAN, pemasangan Access Point plafon.</td>
        <td>1 Hari Kerja (On-site)</td>
      </tr>
      <tr>
        <td><strong>Perapihan Rack Server &amp; Cabling Management</strong></td>
        <td>Tracing kabel, instalasi patch panel, penggantian patch cord pendek, pelabelan &amp; diagram topologi.</td>
        <td>1 – 2 Hari Kerja (Bisa akhir pekan / di luar jam kerja)</td>
      </tr>
    </tbody>
  </table>
</div>

<h2 id="konsultasi-survei-jaringan">5. Jadwalkan Survei Lokasi &amp; Audit Jaringan di {$geo}</h2>
<p>Tim teknisi <strong>PT. Nazwa Graha Pratama</strong> yang berbasis di Ciawi Bogor siap datang langsung ke kantor, ruko, atau pabrik Anda untuk melakukan survei topologi, menghitung kebutuhan material secara transparan, dan memberikan garansi pengerjaan resmi.</p>

<div class="article-highlight-box">
  <div class="article-highlight-title">Bebaskan Kantor Anda dari Internet Lemot &amp; RTO Sekarang</div>
  <p>Lihat detail layanan lengkap di <a href="{$serviceUrl}">Halaman Jasa Instalasi Jaringan LAN &amp; Wi-Fi PT. Nazwa Graha Pratama</a> atau hubungi tim teknis kami via WhatsApp <a href="https://wa.me/6281298506111?text={$waText}" target="_blank" rel="noopener">0812-9850-6111</a> untuk penjadwalan survei.</p>
</div>
HTML;
    }

    /**
     * Generator Khusus Kategori HARDWARE PC (100% Fokus Pengadaan Komputer, Spek, Server & NAS).
     */
    protected function buildHardwareArticle(array $topicData): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $serviceUrl = $this->resolveServiceUrl('HARDWARE PC');
        $waText = urlencode("Halo PT. Nazwa Graha Pratama, saya membaca artikel \"{$topicData['title']}\" dan ingin penawaran pengadaan hardware/komputer kantor.");
        $lowerTitle = strtolower($topicData['title']);

        $isNas = Str::contains($lowerTitle, ['server', 'nas', 'ransomware', 'penyimpanan']);
        $isCompare = Str::contains($lowerTitle, ['rakitan', 'built-up', 'aio']);
        $isTips = Str::contains($lowerTitle, ['boncos', 'bekas', 'sparepart', 'tips membeli']);

        $hardwareFocusTitle = 'Rekomendasi Spesifikasi Komputer Kantor Tepat Guna Berdasarkan Divisi (2026)';
        $hardwareFocusHtml = <<<HTML
<p>Kesalahan paling umum dalam <strong>{$focus}</strong> adalah menyamaratakan spesifikasi semua divisi. Berikut panduan spesifikasi ideal agar anggaran efisien namun kinerja tetap ngebut:</p>
<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk detail spesifikasi →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Divisi / Beban Kerja</th>
        <th>Spesifikasi Minimal Disarankan</th>
        <th>Fokus Kinerja Utama</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Admin, CS &amp; Resepsionis</strong></td>
        <td>Intel Core i3 / Ryzen 3 Generasi Baru, RAM 8–16GB DDR4, SSD NVMe 256–512GB, Monitor IPS 22".</td>
        <td>Booting cepat, multitasking browser, WhatsApp Web &amp; Office lancar.</td>
      </tr>
      <tr>
        <td><strong>Akuntansi, Keuangan &amp; ERP</strong></td>
        <td>Intel Core i5 / Ryzen 5, RAM 16GB Dual-Channel, SSD NVMe 512GB, PSU 80+ Bronze, UPS 650VA.</td>
        <td>Olah Excel puluhan ribu baris, software akuntansi &amp; keamanan data saat mati lampu.</td>
      </tr>
      <tr>
        <td><strong>Desain Grafis, CAD &amp; Konten</strong></td>
        <td>Intel Core i5/i7 atau Ryzen 5/7, RAM 32GB, SSD NVMe 1TB, VGA Dedicated, Monitor IPS 24–27" Akurasi Warna Tinggi.</td>
        <td>Rendering cepat, editing Corel/Photoshop/Premiere tanpa lag.</td>
      </tr>
    </tbody>
  </table>
</div>
HTML;

        if ($isNas) {
            $hardwareFocusTitle = 'Arsitektur Server Kantor &amp; Storage NAS: Konfigurasi RAID + Snapshot Anti-Ransomware';
            $hardwareFocusHtml = <<<HTML
<p>Menyimpan data operasional di masing-masing PC karyawan sangat berisiko. Penerapan <strong>{$focus}</strong> dengan perangkat NAS bisnis (seperti Synology/QNAP) atau Server Lokal memberikan perlindungan berlapis:</p>
<ul>
  <li><strong>Redundansi Harddisk RAID 1 / RAID 5 / RAID 10:</strong> Jika salah satu harddisk rusak fisik, seluruh data perusahaan tetap aman dan operasional tidak berhenti.</li>
  <li><strong>Immutable Snapshot Anti-Ransomware:</strong> Sistem mengambil potret data berkala yang terkunci (read-only), sehingga jika ada PC karyawan terkena ransomware, seluruh folder bisa dipulihkan dalam hitungan menit.</li>
  <li><strong>Hak Akses Per Divisi &amp; Audit Log:</strong> Staf gudang tidak bisa membuka folder gaji HRD; setiap aktivitas hapus atau unduh file tercatat rapi.</li>
  <li><strong>Sinkronisasi Cloud &amp; Proteksi UPS Auto-Shutdown:</strong> Dilengkapi UPS yang mematikan NAS secara aman bila listrik padam, ditambah salinan off-site sesuai aturan 3-2-1.</li>
</ul>
HTML;
        } elseif ($isCompare) {
            $hardwareFocusTitle = 'Perbandingan Objektif: PC Rakitan Bisnis vs PC Built-up vs All-in-One (AIO)';
            $hardwareFocusHtml = <<<HTML
<p>Sebelum memutuskan belanja unit untuk kantor di {$geo}, pahami kelebihan dan keterbatasan masing-masing jenis perangkat dalam <strong>{$focus}</strong>:</p>
<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk perbandingan →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Kriteria</th>
        <th>PC Rakitan Komponen Resmi</th>
        <th>PC Built-up (Branded)</th>
        <th>PC All-in-One (AIO)</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Efisiensi Harga</strong></td>
        <td><strong>Paling hemat</strong> untuk performa setara.</td>
        <td>Menengah – Tinggi.</td>
        <td>Menengah – Tinggi.</td>
      </tr>
      <tr>
        <td><strong>Kemudahan Upgrade &amp; Servis</strong></td>
        <td><strong>Sangat mudah</strong> (sparepart standar &amp; fleksibel).</td>
        <td>Cukup mudah (sebagian part khusus).</td>
        <td>Terbatas (mirip arsitektur laptop).</td>
      </tr>
      <tr>
        <td><strong>Kerapian Meja Kerja</strong></td>
        <td>Butuh ruang casing desktop.</td>
        <td>Tersedia ukuran Mini / SFF rapi.</td>
        <td><strong>Paling ringkas</strong> (1 kabel daya).</td>
      </tr>
      <tr>
        <td><strong>Rekomendasi Terbaik</strong></td>
        <td>Divisi Akuntansi, Desain, Admin skala besar.</td>
        <td>Kantor korporat &amp; tender instansi.</td>
        <td>Meja Front Office, Resepsionis &amp; Ruang Direksi.</td>
      </tr>
    </tbody>
  </table>
</div>
HTML;
        } elseif ($isTips) {
            $hardwareFocusTitle = '5 Cara Mengenali Sparepart Bekas Berbalut Casing Baru Saat Pengadaan Komputer';
            $hardwareFocusHtml = <<<HTML
<p>Harga terlalu miring sering menyimpan jebakan komponen rekondisi. Terapkan checklist <strong>{$focus}</strong> berikut sebelum melunasi pembelian:</p>
<ol>
  <li><strong>Cek Umur Pakai SSD/HDD (Power-On Hours):</strong> Gunakan utilitas SMART (seperti CrystalDiskInfo) saat serah terima. SSD baru wajib menunjukkan <em>Power-On Hours</em> mendekati nol dan kesehatan 100%.</li>
  <li><strong>Verifikasi Stiker &amp; Kartu Garansi Distributor Resmi Indonesia:</strong> Pastikan serial number pada dus dan unit fisik cocok serta terdaftar pada distributor resmi, bukan sekadar "garansi toko 1 bulan".</li>
  <li><strong>Waspadai Prosesor Generasi Lama Berkedok "Core i7 Murah":</strong> Core i7 generasi ke-3/4 bekas pakai 10 tahun lalu performanya jauh kalah dari Core i3 generasi ke-12/13 baru yang lebih hemat listrik.</li>
  <li><strong>Periksa Kualitas Power Supply (PSU):</strong> PSU kaleng tanpa sertifikasi 80+ sangat rentan meledak saat tegangan listrik tidak stabil dan bisa ikut merusak motherboard serta SSD.</li>
  <li><strong>Minta Laporan Uji Stres (Burn-in Test) &amp; Nota Resmi:</strong> Vendor profesional selalu menguji kestabilan suhu dan memori sebelum unit dikirim ke kantor Anda.</li>
</ol>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Panduan Pengadaan Hardware IT</div>
  <p><strong>{$title}</strong> — Memilih perangkat komputer, server, dan hardware kantor di <strong>{$geo}</strong> membutuhkan keseimbangan antara spesifikasi yang tepat guna, keaslian garansi distributor resmi, dan efisiensi anggaran jangka panjang. Panduan ini disusun oleh tim spesialis hardware <strong>PT. Nazwa Graha Pratama</strong>.</p>
</div>

<p>Perangkat komputer yang lambat, sering hang, atau cepat rusak dalam hitungan bulan diam-diam menggerus produktivitas seluruh tim Anda. Melalui panduan <strong>{$focus}</strong> ini, kami membantu pemilik usaha dan tim purchasing di <strong>{$geo}</strong> mengambil keputusan belanja perangkat IT yang aman, transparan, dan bebas boncos.</p>

<h2 id="masalah-pengadaan-komputer">1. Kesalahan Umum Perusahaan Saat Belanja Perangkat IT</h2>
<p>Di lapangan, tim pengadaan kami sering dipanggil untuk mengevaluasi perangkat kantor yang baru dibeli beberapa bulan namun sudah bermasalah:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Akibatnya, perusahaan harus mengeluarkan biaya dua kali: biaya pembelian awal ditambah biaya penggantian komponen darurat serta terhentinya pekerjaan staf selama perangkat diperbaiki.</p>

<h2 id="spesifikasi-dan-solusi-hardware">2. {$hardwareFocusTitle}</h2>
{$hardwareFocusHtml}

<h2 id="standar-pengadaan-ngp">3. Standar Pengadaan Komputer Siap Pakai di PT. Nazwa Graha Pratama</h2>
<ul>
  <li><strong>100% Komponen Baru &amp; Garansi Resmi Distributor:</strong> Setiap unit dilengkapi kartu garansi resmi dan serial number terverifikasi, tanpa komponen rekondisi.</li>
  <li><strong>Konsultasi RAB Gratis Sesuai Anggaran:</strong> Kami merancang 2–3 opsi spesifikasi terbaik sesuai pagu anggaran perusahaan Anda tanpa upselling fitur yang tidak dibutuhkan.</li>
  <li><strong>Instalasi Sistem &amp; Uji Burn-in Sebelum Kirim:</strong> Komputer tiba di kantor Anda dalam kondisi siap pakai, telah diuji kestabilan suhu dan memorinya, serta dilengkapi rekomendasi UPS pelindung daya.</li>
  <li><strong>Layanan Klaim Garansi Dibantu Penuh:</strong> Jika terjadi kendala pabrikan selama masa garansi, tim kami yang mengurus proses klaim ke distributor resmi agar tim Anda tetap fokus bekerja.</li>
</ul>

<h2 id="konsultasi-pengadaan-hardware">4. Minta Penawaran RAB Pengadaan Komputer &amp; Hardware di {$geo}</h2>
<p>Baik Anda membutuhkan 3 unit PC untuk UMKM, 30 unit workstation kantor, maupun pengadaan Server &amp; Storage NAS perusahaan, <strong>PT. Nazwa Graha Pratama</strong> di Ciawi Bogor siap menjadi mitra pengadaan IT resmi Anda.</p>

<div class="article-highlight-box">
  <div class="article-highlight-title">Dapatkan Penawaran Harga &amp; Rekomendasi Spesifikasi Hari Ini</div>
  <p>Kunjungi halaman <a href="{$serviceUrl}">Layanan Pengadaan Komputer &amp; Hardware IT PT. Nazwa Graha Pratama</a> atau kirimkan daftar kebutuhan divisi Anda via WhatsApp <a href="https://wa.me/6281298506111?text={$waText}" target="_blank" rel="noopener">0812-9850-6111</a>.</p>
</div>
HTML;
    }

    /**
     * Generator Khusus Kategori KONSULTAN IT (100% Fokus Maintenance IT, SLA, Ransomware, SOP, Outsourcing).
     */
    protected function buildMaintenanceArticle(array $topicData): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $serviceUrl = $this->resolveServiceUrl('KONSULTAN IT');
        $waText = urlencode("Halo PT. Nazwa Graha Pratama, saya membaca artikel \"{$topicData['title']}\" dan ingin konsultasi layanan maintenance/konsultan IT.");
        $lowerTitle = strtolower($topicData['title']);

        $isRansomware = Str::contains($lowerTitle, ['virus', 'ransomware', 'menyelamatkan', 'recovery']);
        $isSop = Str::contains($lowerTitle, ['sop', 'pemeliharaan rutin', 'awet']);
        $isOutsource = Str::contains($lowerTitle, ['rekrut', 'karyawan', 'konsultan it']);

        $coreTitle = 'Mengapa Preventive Maintenance &amp; Kontrak SLA Jauh Lebih Hemat Dibanding Servis Darurat?';
        $coreBody = <<<HTML
<p>Banyak perusahaan baru menghubungi teknisi ketika komputer keuangan mati total atau sistem kantor lumpuh. Pendekatan reaktif seperti ini selalu berujung mahal. Dengan <strong>{$focus}</strong> berbasis kontrak SLA (Service Level Agreement), perusahaan mendapatkan:</p>
<ul>
  <li><strong>Inspeksi Preventif Terjadwal:</strong> Pengecekan kesehatan SSD/harddisk, suhu prosesor, kebersihan debu internal, baterai UPS, dan pembaruan keamanan sistem dilakukan rutin sebelum kerusakan terjadi.</li>
  <li><strong>Jaminan Waktu Respons Cepat (SLA):</strong> Prioritas penanganan jarak jauh (remote support dalam menit) maupun kunjungan on-site cepat ke kantor Anda di {$geo}.</li>
  <li><strong>Dokumentasi Inventaris Aset IT:</strong> Seluruh serial number, lisensi software, jadwal pergantian sparepart, dan riwayat servis tercatat rapi untuk memudahkan audit manajemen.</li>
  <li><strong>Anggaran IT Terprediksi:</strong> Bebas dari tagihan perbaikan darurat tak terduga yang mengganggu arus kas bulanan.</li>
</ul>
HTML;

        if ($isRansomware) {
            $coreTitle = 'Prosedur Darurat Penyelamatan Komputer Terkena Virus &amp; Ransomware (Langkah demi Langkah)';
            $coreBody = <<<HTML
<p>Jika satu komputer di kantor Anda tiba-tiba menampilkan ekstensi file aneh atau pesan tebusan ransomware, kepanikan dapat memperparah keadaan. Lakukan prosedur <strong>{$focus}</strong> berikut secara disiplin:</p>
<ol>
  <li><strong>Isolasi Jaringan Seketika (Cabut Kabel LAN &amp; Matikan Wi-Fi):</strong> Langkah terpenting dalam 60 detik pertama untuk mencegah ransomware menyebar ke komputer divisi lain dan server/NAS kantor.</li>
  <li><strong>Jangan Langsung Format dan Jangan Membayar Tebusan:</strong> Membayar tebusan tidak menjamin kunci dekripsi diberikan, sementara memformat terburu-buru bisa menghapus peluang pemulihan forensik.</li>
  <li><strong>Identifikasi Varian &amp; Periksa Integritas Backup:</strong> Tim teknisi akan mengidentifikasi jenis enkripsi, membersihkan sistem secara tuntas di lingkungan terisolasi, lalu memulihkan data dari salinan bersih.</li>
  <li><strong>Bangun Benteng Backup 3-2-1 Permanen:</strong> 3 salinan data, di 2 media berbeda (PC + NAS/eksternal), dengan minimal 1 salinan terpisah (offline/cloud immutable) yang tidak dapat disentuh ransomware.</li>
</ol>
HTML;
        } elseif ($isSop) {
            $coreTitle = 'Checklist SOP Pemeliharaan Rutin Komputer &amp; Perangkat Kantor (Mingguan, Bulanan &amp; Triwulanan)';
            $coreBody = <<<HTML
<p>Menerapkan <strong>{$focus}</strong> secara konsisten terbukti memperpanjang usia pakai komputer kantor dari rata-rata 2 tahun menjadi 5–6 tahun lebih:</p>
<ul>
  <li><strong>Rutinitas Mingguan:</strong> Verifikasi keberhasilan backup data otomatis, pengecekan kapasitas ruang kosong SSD (minimal sisakan 20%), dan pemindaian cepat antivirus/endpoint.</li>
  <li><strong>Rutinitas Bulanan:</strong> Instalasi security patch Windows/OS, pembersihan file temporary &amp; aplikasi startup berat, serta pengujian simulasi pemadaman singkat pada baterai UPS.</li>
  <li><strong>Rutinitas Triwulanan (Setiap 90 Hari):</strong> Pembersihan fisik debu pada kipas prosesor, heatsink, dan power supply menggunakan blower, pemeriksaan status kesehatan SMART SSD/HDD, serta pengecekan kestabilan suhu ruang server.</li>
  <li><strong>Rutinitas Tahunan:</strong> Penggantian thermal paste prosesor pada unit kerja berat, audit hak akses akun karyawan yang sudah resign, dan evaluasi kapasitas perangkat untuk tahun berikutnya.</li>
</ul>
HTML;
        } elseif ($isOutsource) {
            $coreTitle = 'Simulasi Efisiensi: Rekrut Staf IT Tetap vs Bermitra dengan Konsultan IT PT. Nazwa Graha Pratama';
            $coreBody = <<<HTML
<p>Bagi UMKM, klinik, hotel, yayasan, dan perusahaan menengah di {$geo}, memilih <strong>{$focus}</strong> memberikan penghematan signifikan sekaligus akses ke tim multi-spesialis:</p>
<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk melihat perbandingan →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Komponen Biaya &amp; Risiko</th>
        <th>Rekrut 1 Staf IT Tetap (In-House)</th>
        <th>Konsultan IT PT. Nazwa Graha Pratama</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Biaya Bulanan</strong></td>
        <td>Rp 4.500.000 – Rp 6.500.000/bulan (UMK + BPJS + THR).</td>
        <td><strong>Jauh lebih hemat</strong> (paket SLA fleksibel sesuai jumlah perangkat).</td>
      </tr>
      <tr>
        <td><strong>Cakupan Keahlian</strong></td>
        <td>Terbatas keahlian 1 individu.</td>
        <td><strong>Tim lengkap:</strong> Maintenance Hardware, Jaringan, Keamanan Data &amp; Digital.</td>
      </tr>
      <tr>
        <td><strong>Risiko Resign / Cuti</strong></td>
        <td>Operasional terganggu jika staf resign atau sakit.</td>
        <td><strong>Nol downtime tim</strong> karena didukung badan usaha dengan dokumentasi terstandar.</td>
      </tr>
    </tbody>
  </table>
</div>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Solusi Maintenance &amp; Konsultan IT</div>
  <p><strong>{$title}</strong> — Menjaga stabilitas operasional komputer, keamanan data, dan kelancaran sistem kerja harian di <strong>{$geo}</strong> membutuhkan penanganan sistematis, bukan sekadar tambal sulam saat perangkat rusak. Panduan ini merangkum strategi dan standar layanan dari <strong>PT. Nazwa Graha Pratama</strong>.</p>
</div>

<p>Di balik operasional kantor yang lancar, selalu ada sistem pemeliharaan IT yang tertata rapi. Sebaliknya, satu insiden kecil—seperti komputer bendahara terkena ransomware, harddisk rusak tanpa backup, atau sistem macet di jam sibuk—dapat melumpuhkan aktivitas bisnis seharian penuh. Panduan <strong>{$focus}</strong> ini dirancang praktis agar perusahaan Anda terhindar dari downtime yang merugikan.</p>

<h2 id="masalah-operasional-it">1. Risiko Nyata Tanpa Pemeliharaan IT Terstruktur di {$geo}</h2>
<p>Berdasarkan pengalaman lapangan tim konsultan IT <strong>PT. Nazwa Graha Pratama</strong> di area {$geo}, kendala paling sering terjadi adalah:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Tanpa pemantauan rutin dan prosedur pengamanan data, kerusakan kecil yang sebenarnya bisa dicegah dengan biaya minim sering berkembang menjadi kerusakan fatal yang memakan biaya jutaan rupiah dan menghentikan layanan ke pelanggan Anda.</p>

<h2 id="solusi-inti-maintenance">2. {$coreTitle}</h2>
{$coreBody}

<h2 id="keunggulan-sla-ngp">3. Mengapa Perusahaan di {$geo} Memilih Layanan Maintenance &amp; Konsultan IT PT. Nazwa Graha Pratama?</h2>
<ul>
  <li><strong>Kantor Fisik Dekat di Ciawi Bogor:</strong> Memudahkan respon cepat on-site untuk area Ciawi, Kota Bogor, Sentul, Cibinong, Puncak, hingga Sukabumi.</li>
  <li><strong>Laporan Kesehatan Perangkat Transparan:</strong> Setiap kunjungan rutin disertai laporan kondisi tiap komputer, status backup, dan rekomendasi preventif yang jelas.</li>
  <li><strong>Kerahasiaan Data Terjamin (NDA Ready):</strong> Seluruh teknisi bekerja di bawah SOP profesional dan menjaga penuh privasi data keuangan maupun dokumen klien.</li>
  <li><strong>Fleksibel: Panggilan On-Call maupun Kontrak SLA Bulanan:</strong> Dapat disesuaikan dengan jumlah perangkat dan kebutuhan operasional perusahaan Anda.</li>
</ul>

<h2 id="konsultasi-maintenance-it">4. Amankan Operasional IT Bisnis Anda Mulai Hari Ini</h2>
<p>Jangan tunggu sampai data penting hilang atau komputer kerja mati mendadak di tengah tenggat waktu. Diskusikan kebutuhan <strong>{$focus}</strong> kantor Anda bersama konsultan IT <strong>PT. Nazwa Graha Pratama</strong>.</p>

<div class="article-highlight-box">
  <div class="article-highlight-title">Konsultasi Gratis Audit Kesehatan IT Kantor Anda</div>
  <p>Lihat detail paket layanan di <a href="{$serviceUrl}">Halaman Konsultan IT &amp; Maintenance PT. Nazwa Graha Pratama</a> atau hubungi WhatsApp kami di <a href="https://wa.me/6281298506111?text={$waText}" target="_blank" rel="noopener">0812-9850-6111</a>.</p>
</div>
HTML;
    }
}
