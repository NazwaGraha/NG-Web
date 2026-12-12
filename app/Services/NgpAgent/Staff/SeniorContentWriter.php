<?php

namespace App\Services\NgpAgent\Staff;

use App\Services\NgpAgent\CompanyKnowledgeBase;
use App\Services\NgpAgent\NgpAgentConfig;
use App\Services\NgpAgent\NgpAgentLearningMemory;
use App\Services\NgpAgent\RagContextBuilderService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SeniorContentWriter
{
    public function __construct(
        protected NgpAgentConfig $agentConfig,
        protected CompanyKnowledgeBase $knowledgeBase,
        protected NgpAgentLearningMemory $learningMemory,
        protected RagContextBuilderService $ragBuilder
    ) {}

    /**
     * Tulis artikel bisnis mendalam minimal 2.500 kata (sesuai konfigurasi min_words),
     * 100% fokus sesuai judul (zero out-of-topic), berbasis Knowledge Base PT. Nazwa Graha Pratama.
     */
    public function writeArticle(array $topicData): string
    {
        $apiKey = config('ngp_agent.gemini.api_key');
        $minWords = $this->agentConfig->minWords();

        if (! empty($apiKey)) {
            $generatedViaAi = $this->generateWithGemini($topicData, $apiKey, $minWords);
            if (! empty($generatedViaAi) && $this->isStrictlyAlignedWithTitle($topicData['title'], $generatedViaAi)) {
                $currentWords = str_word_count(strip_tags($generatedViaAi));
                if ($currentWords >= $minWords) {
                    return $generatedViaAi;
                }

                // Jika hasil pertama berkualitas tapi belum mencapai min_words, lakukan ekspansi terfokus
                if ($currentWords >= 1200) {
                    $expanded = $this->expandWithGemini($topicData, $generatedViaAi, $apiKey, $minWords);
                    if (! empty($expanded) && str_word_count(strip_tags($expanded)) >= $minWords) {
                        return $expanded;
                    }
                }
            }
        }

        // Fallback Cerdas Berbasis Domain, Judul & Knowledge Base (Terjamin >= 2.500 kata & 100% Anti-OOT)
        return $this->generateDomainFocusedArticle($topicData);
    }

    /**
     * Petakan kategori ke URL layanan resmi di routes/web.php agar tidak pernah 404.
     */
    protected function resolveServiceUrl(string $category): string
    {
        return match (KeywordStrategist::resolveDomainKey($category)) {
            'SEO & DIGITAL' => '/jasa-seo-murah',
            'INFRASTRUKTUR IT' => '/instalasi-jaringan-lan',
            'HARDWARE PC' => '/pengadaan-komputer',
            'KONSULTAN IT' => '/konsultan-it-maintenance',
            default => '/jasa-pembuatan-website-murah',
        };
    }

    /**
     * Panggil Gemini API dengan Role Wajib: 100% Kunci Judul, Knowledge Base Resmi, Anti-Fabrikasi, >= 2.500 Kata.
     */
    protected function generateWithGemini(array $topicData, string $apiKey, int $minWords): ?string
    {
        $title = $topicData['title'];
        $focus = $topicData['focus_keyword'];
        $angle = $topicData['topic_angle'] ?? $title;
        $audience = $topicData['target_audience'] ?? 'Pemilik usaha, UMKM, dan perusahaan';
        $geo = $topicData['geo_target'];
        $problem = $topicData['field_problem_highlight'];
        $category = $topicData['category'];
        $serviceUrl = $this->resolveServiceUrl($category);
        $secondaryList = implode(', ', $topicData['secondary_keywords_seed'] ?? []);
        $lsiList = implode(', ', $topicData['lsi_entities_seed'] ?? []);
        $outlineText = implode("\n- ", $topicData['outline'] ?? []);
        $forbiddenOffTopics = $this->getForbiddenOffTopicsByCategory($category);
        $kbContext = $this->knowledgeBase->toPromptContext();
        $ragContext = $this->ragBuilder->buildContext()['prompt_block'] ?? '';
        $learningContext = $this->learningMemory->buildPromptMemory($category);
        $style = $this->agentConfig->all()['writing_style'] ?? 'Profesional, Edukatif, Bahasa Manusia Indonesia';

        $systemPrompt = <<<PROMPT
Anda adalah Principal SEO Strategist, Senior IT Consultant, dan Technical Writer di PT. Nazwa Graha Pratama (NazwaGraha).

{$kbContext}

{$ragContext}

{$learningContext}

====================================================================
ATURAN MUTLAK (ROLE WAJIB - HARAM DILANGGAR):
====================================================================
1. KUNCI JUDUL 100% (STRICT TITLE-LOCK):
   - Judul yang ditetapkan: "{$title}"
   - Fokus pembahasan WAJIB: {$angle}
   - Target pembaca: {$audience}
   - Batasan pembahasan: {$forbiddenOffTopics}
   - Ikuti kerangka outline berikut secara logis:
     - {$outlineText}

2. STANDAR PANJANG & KUALITAS MANUSIA:
   - Panjang isi utama WAJIB MINIMAL {$minWords} KATA (target ideal 2.600 - 3.200 kata) yang benar-benar mendalam, edukatif, dan terstruktur—BUKAN pengulangan kalimat atau paragraf kosong.
   - Gaya penulisan: {$style}.
   - HINDARI frasa klise AI: "Di era digital yang berkembang pesat ini", "Seperti yang kita ketahui bersama", "Tidak dapat dipungkiri bahwa".

3. SEO, GEO & KONVERSI TANPA KLAIM PALSU:
   - Sisipkan Focus Keyword "{$focus}" secara natural di paragraf awal, minimal 2 sub-heading, dan penutup.
   - Integrasikan Secondary Keywords ({$secondaryList}) dan LSI/Semantic Entities ({$lsiList}) secara organik.
   - Angkat kendala nyata: "{$problem}"
   - DILARANG mengarang statistik, studi kasus palsu, testimoni fiktif, atau menjanjikan pasti ranking #1 Google / pasti dikutip AI Overviews.
   - Sertakan referensi sumber kredibel (Google Search Central, W3C, IEEE, NIST/BSSN sesuai topik) dan tautan internal natural ke {$serviceUrl}.

4. FORMAT HTML BERSIH (LIGHT MODE):
   - Kembalikan HANYA HTML isi artikel murni (TANPA <html>, <head>, <body>, <h1>, dan TANPA blok markdown ```html).
   - Gunakan <h2 id="...">, <h3>, <p>, <ul>, <ol>, <blockquote>, <div class="article-highlight-box">, dan <div class="table-responsive-wrapper"><table class="article-table">...</table></div>.
   - JANGAN masukkan bagian FAQ di dalam body karena FAQ dirender terpisah di komponen FAQ khusus.
PROMPT;

        $userPrompt = "Tulis artikel mendalam minimal {$minWords} kata yang 100% fokus pada judul: \"{$title}\" | Kategori: {$category} | Wilayah: {$geo} | Focus Keyword: {$focus}.";

        $configuredModel = $this->agentConfig->aiModel();
        $modelsToTry = array_values(array_unique([$configuredModel, 'gemini-flash-latest', 'gemini-3.1-flash-lite', 'gemini-3-flash-preview', 'gemini-2.5-flash']));

        foreach ($modelsToTry as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $response = Http::timeout(100)->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $systemPrompt."\n\n".$userPrompt]],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => (float) config('ngp_agent.gemini.temperature', 0.55),
                        'maxOutputTokens' => (int) config('ngp_agent.gemini.max_tokens', 8192),
                    ],
                ]);

                if ($response->successful()) {
                    $rawText = $response->json('candidates.0.content.parts.0.text');
                    if (! empty($rawText)) {
                        return $this->cleanAiHtml($rawText);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("NGP Agent SeniorContentWriter Gemini ({$model}) gagal: ".$e->getMessage());
            }
        }

        return null;
    }

    /**
     * Perluas artikel Gemini secara mendalam dan relevan apabila output pertama belum mencapai min_words.
     */
    protected function expandWithGemini(array $topicData, string $existingHtml, string $apiKey, int $minWords): ?string
    {
        $title = $topicData['title'];
        $currentWords = str_word_count(strip_tags($existingHtml));
        $needed = max(600, ($minWords - $currentWords) + 250);
        $forbidden = $this->getForbiddenOffTopicsByCategory($topicData['category']);

        $prompt = <<<PROMPT
Anda adalah Technical Writer PT. Nazwa Graha Pratama. Artikel berjudul "{$title}" saat ini berjumlah {$currentWords} kata dan membutuhkan tambahan sekitar {$needed} kata agar memenuhi standar minimal {$minWords} kata.

Tulis 2 sampai 3 sub-bab <h2> tambahan yang SANGAT MENDALAM, PRAKTIS, dan 100% FOKUS pada judul "{$title}" (misalnya: panduan audit teknis lanjutan, skenario penerapan nyata per skala bisnis, manajemen risiko & mitigasi kegagalan, serta pedoman evaluasi vendor).
ATURAN:
- {$forbidden}
- DILARANG mengulang informasi yang sudah ada atau mengarang statistik/testimoni palsu.
- Kembalikan HANYA potongan HTML bersih (<h2 id="...">, <h3>, <p>, <ul>, <ol>) tanpa markdown ```html dan tanpa <h1>.
PROMPT;

        try {
            $model = $this->agentConfig->aiModel();
            $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
            $response = Http::timeout(75)->post($endpoint, [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => $prompt]],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.5,
                    'maxOutputTokens' => 4096,
                ],
            ]);

            if ($response->successful()) {
                $rawExtra = $response->json('candidates.0.content.parts.0.text');
                if (! empty($rawExtra)) {
                    return trim($existingHtml)."\n\n".$this->cleanAiHtml($rawExtra);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('NGP Agent SeniorContentWriter expansion gagal: '.$e->getMessage());
        }

        return null;
    }

    protected function cleanAiHtml(string $rawText): string
    {
        $cleanHtml = preg_replace('/^```(?:html)?\s*/i', '', trim($rawText));
        $cleanHtml = preg_replace('/\s*```$/', '', $cleanHtml);
        $cleanHtml = preg_replace('/<h1[^>]*>.*?<\/h1>/is', '', $cleanHtml);

        return trim($cleanHtml);
    }

    protected function getForbiddenOffTopicsByCategory(string $category): string
    {
        return match (KeywordStrategist::resolveDomainKey($category)) {
            'WEBSITE' => 'JANGAN membahas kabel LAN, tikus plafon, router Mikrotik, kipas PC berdebu, grounding petir, atau pengadaan PC kantor. Fokus 100% pada website, desain, kecepatan web, keamanan web, SEO dasar web, dan konversi.',
            'SEO & DIGITAL' => 'JANGAN membahas penarikan kabel LAN, rakitan komputer, power supply, atau pembersihan debu PC. Fokus 100% pada SEO, riset kata kunci, Google Search Console, Google Business Profile, Schema Markup, dan GEO AI.',
            'INFRASTRUKTUR IT' => 'JANGAN membahas jasa pembuatan website, WordPress, atau pengadaan PC desain grafis. Fokus 100% pada jaringan LAN Cat6, Fiber Optic, Mikrotik, Wi-Fi Access Point, QoS bandwidth, dan rack server.',
            'HARDWARE PC' => 'JANGAN membahas pembuatan website, SEO Google, atau penarikan kabel LAN. Fokus 100% pada pengadaan komputer kantor, PC rakitan vs built-up/AIO, server/NAS RAID, spesifikasi hardware, garansi distributor resmi, dan UPS.',
            'KONSULTAN IT' => 'JANGAN melebar membahas promosi pembuatan website atau riset SEO. Fokus 100% pada maintenance IT kantor, kontrak SLA, troubleshooting, keamanan virus/ransomware, backup 3-2-1, SOP pemeliharaan, dan konsultan IT.',
            default => 'JANGAN melebar ke topik yang tidak berhubungan langsung dengan judul artikel.',
        };
    }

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

        return ($matched / count($titleWords)) >= 0.65;
    }

    /**
     * Generator Artikel Mendalam Terisolasi per Domain & Judul (Fallback Terjamin >= 2.500 kata).
     * Seluruh bagian 100% relevan dengan kategori & judul, mengacu pada Knowledge Base PT. Nazwa Graha Pratama.
     */
    protected function generateDomainFocusedArticle(array $topicData): string
    {
        $kb = $this->knowledgeBase->load();

        $domainKey = $topicData['domain_key'] ?? KeywordStrategist::resolveDomainKey($topicData['category'] ?? 'WEBSITE');

        $coreHtml = match ($domainKey) {
            'SEO & DIGITAL' => $this->buildSeoArticle($topicData, $kb),
            'INFRASTRUKTUR IT' => $this->buildNetworkArticle($topicData, $kb),
            'HARDWARE PC' => $this->buildHardwareArticle($topicData, $kb),
            'KONSULTAN IT' => $this->buildMaintenanceArticle($topicData, $kb),
            default => $this->buildWebsiteArticle($topicData, $kb),
        };

        // Tambahkan bab pendalaman teknis, tata kelola, mitigasi risiko, referensi, dan kesimpulan yang 100% sesuai domain & judul
        $deepDiveHtml = $this->buildDomainDeepDiveChapters($topicData, $kb);

        return trim($coreHtml)."\n\n".trim($deepDiveHtml);
    }

    protected function buildWebsiteArticle(array $topicData, array $kb): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $company = e($kb['company_name']);
        $address = e($kb['address']);
        $phone = e($kb['phone_display']);
        $wa = e($kb['whatsapp']);
        $serviceUrl = $this->resolveServiceUrl('WEBSITE');
        $waText = urlencode("Halo {$kb['company_name']}, saya membaca artikel \"{$topicData['title']}\" dan ingin konsultasi pembuatan website.");
        $lowerTitle = strtolower($topicData['title']);

        $isLaravel = Str::contains($lowerTitle, ['laravel', 'custom', 'keamanan']);
        $isPrice = Str::contains($lowerTitle, ['biaya', 'harga', 'estimasi', 'rincian']);
        $isFactory = Str::contains($lowerTitle, ['pabrik', 'citeureup', 'company profile', 'industri']);
        $isSpeed = Str::contains($lowerTitle, ['cepat', 'speed', 'rto', '95+']);

        $specificHeading = 'Arsitektur & Standar Wajib Website Bisnis Modern yang Siap Mendatangkan Prospek';
        $specificBody = <<<HTML
<p>Agar investasi <strong>{$focus}</strong> benar-benar berfungsi sebagai kanal akuisisi pelanggan dan bukan sekadar halaman profil pasif, ada lima pilar rekayasa web yang wajib dipenuhi sejak tahap perancangan awal:</p>
<ul>
  <li><strong>Performa Mobile-First &amp; Core Web Vitals Sehat:</strong> Sebagian besar pencari layanan di {$geo} membuka hasil pencarian Google melalui perangkat seluler. Mengoptimalkan <em>Largest Contentful Paint (LCP)</em>, <em>Interaction to Next Paint (INP)</em>, dan <em>Cumulative Layout Shift (CLS)</em> memastikan pengunjung langsung melihat informasi utama tanpa menunggu lama atau mengalami pergeseran tombol saat mengetuk layar.</li>
  <li><strong>Struktur Pesan &amp; Copywriting Berbasis Kebutuhan Pembeli:</strong> Halaman utama dan halaman layanan harus langsung menjelaskan siapa target klien Anda, masalah apa yang diselesaikan, bukti kapabilitas nyata, rincian alur pemesanan, serta tombol konsultasi WhatsApp yang mudah dijangkau di setiap layar.</li>
  <li><strong>Fondasi SEO On-Page &amp; Data Terstruktur Valid:</strong> Setiap halaman wajib memiliki tepat satu tag H1 yang jelas, struktur H2–H3 terorganisasi, URL slug ringkas, meta title maksimal 65 karakter, meta description 150–160 karakter, sitemap XML otomatis, serta Schema Markup JSON-LD yang lulus pengujian Rich Results Test Google.</li>
  <li><strong>Keamanan HTTPS SSL &amp; Kebersihan Kode:</strong> Penggunaan tema atau plugin tidak resmi adalah penyebab utama website perusahaan disusupi tautan spam. Memakai stack modern yang bersih dengan sertifikat SSL aktif, pembaruan rutin, dan backup terjadwal menjaga reputasi domain jangka panjang.</li>
  <li><strong>Transparansi Kepemilikan Aset Digital:</strong> Nama domain, akun hosting, dan akses pengelolaan konten harus transparan menjadi hak milik bisnis Anda sehingga perusahaan tidak terjebak ketergantungan pada satu pihak.</li>
</ul>
HTML;

        if ($isLaravel) {
            $specificHeading = 'Keunggulan Teknis Website Custom Laravel untuk Keamanan Tinggi &amp; Trafik Besar';
            $specificBody = <<<HTML
<p>Untuk perusahaan berkembang, instansi, maupun bisnis yang memproses data penting pelanggan, memilih <strong>{$focus}</strong> berbasis framework Laravel memberikan fondasi teknis yang jauh lebih terkendali dibandingkan CMS instan dengan puluhan plugin pihak ketiga:</p>
<ul>
  <li><strong>Keamanan Terintegrasi di Level Framework:</strong> Laravel menyediakan perlindungan bawaan terhadap serangan <em>SQL Injection</em> melalui Eloquent ORM &amp; parameter binding, proteksi <em>Cross-Site Request Forgery (CSRF)</em> pada seluruh formulir, serta sanitasi output Blade terhadap <em>Cross-Site Scripting (XSS)</em>.</li>
  <li><strong>Kinerja Stabil Saat Lonjakan Pengunjung:</strong> Arsitektur MVC yang bersih memungkinkan optimasi query database, route caching, config caching, dan view caching sehingga server tetap responsif saat ratusan hingga ribuan pengguna mengakses halaman secara bersamaan.</li>
  <li><strong>Bebas Celah Plugin Bajakan:</strong> Tidak ada ketergantungan pada plugin komersial retakan yang kerap menjadi pintu masuk skrip berbahaya. Setiap fitur ditulis sesuai kebutuhan operasional bisnis Anda.</li>
  <li><strong>Skalabilitas Fitur Jangka Panjang:</strong> Website dapat dikembangkan bertahap menjadi portal pelanggan, sistem manajemen katalog, dashboard backoffice terpadu, hingga integrasi API pihak ketiga tanpa harus membangun ulang dari nol.</li>
</ul>
HTML;
        } elseif ($isFactory) {
            $specificHeading = 'Standar Website Company Profile Pabrik &amp; Bisnis B2B untuk Mendukung Kredibilitas Tender';
            $specificBody = <<<HTML
<p>Di sektor manufaktur, kontraktor, dan supplier kawasan industri {$geo}, website company profile berfungsi sebagai dokumen verifikasi digital pertama yang diperiksa tim <em>procurement</em> maupun calon mitra korporat:</p>
<ul>
  <li><strong>Profil Perusahaan, Legalitas &amp; Kapasitas Produksi:</strong> Sajikan ringkasan profil badan usaha, ruang lingkup produksi, standar mutu yang diterapkan, serta informasi lokasi pabrik secara akurat dan profesional.</li>
  <li><strong>Katalog Produk Industri &amp; Alur Permintaan Penawaran (RFQ):</strong> Susun kategori produk beserta spesifikasi teknis utama agar bagian pembelian klien dapat langsung mengirimkan permintaan penawaran melalui formulir atau WhatsApp resmi.</li>
  <li><strong>Integrasi Domain Resmi &amp; Email Korporat:</strong> Penggunaan domain resmi perusahaan dipadukan dengan alamat email berdomain sendiri meningkatkan kredibilitas saat korespondensi penawaran dan dokumen legal.</li>
  <li><strong>Visibilitas Pencarian B2B Lokal &amp; Nasional:</strong> Struktur halaman layanan yang jelas memudahkan tim pengadaan menemukan perusahaan Anda saat mencari vendor manufaktur di wilayah {$geo} dan Jabodetabek.</li>
</ul>
HTML;
        } elseif ($isSpeed) {
            $specificHeading = 'Rekayasa Kecepatan Website: Mengoptimalkan Core Web Vitals &amp; Kestabilan Server';
            $specificBody = <<<HTML
<p>Website yang cepat dan jarang mengalami galat akses bukan hasil kebetulan, melainkan kombinasi disiplin pada sisi server, kode front-end, dan manajemen aset media dalam pengerjaan <strong>{$focus}</strong>:</p>
<ul>
  <li><strong>Pemilihan Infrastruktur Server &amp; Storage SSD/NVMe:</strong> Menghindari lingkungan shared hosting yang kelebihan beban agar waktu respons awal server (<em>Time to First Byte / TTFB</em>) tetap rendah dan terhindar dari galat 503 saat trafik meningkat.</li>
  <li><strong>Optimasi Media Modern (Format WebP &amp; Dimensi Tepat):</strong> Mengonversi foto berukuran besar ke format WebP ringan disertai atribut <code>width</code>, <code>height</code>, dan <code>loading="lazy"</code> untuk gambar di bawah layar utama.</li>
  <li><strong>Minimalisasi Skrip Penghambat Render:</strong> Memuat CSS penting secara ringkas dan menunda skrip non-kritis menggunakan atribut <code>defer</code> agar konten utama langsung tampil di ponsel pengguna.</li>
  <li><strong>Caching Halaman &amp; Kompresi Aset:</strong> Mengaktifkan kompresi Gzip/Brotli serta header browser caching yang tepat untuk mempercepat kunjungan berulang.</li>
</ul>
HTML;
        } elseif ($isPrice) {
            $specificHeading = 'Membedah Komponen Pembentuk Biaya Pembuatan Website Secara Transparan';
            $specificBody = <<<HTML
<p>Rentang penawaran harga pembuatan website di pasaran sangat lebar—mulai dari paket ekonomis hingga pengembangan sistem kustom. Memahami komponen pembentuk <strong>{$focus}</strong> membantu Anda menilai kewajaran anggaran secara objektif:</p>
<ul>
  <li><strong>Registrasi Domain &amp; Biaya Perpanjangan Tahunan:</strong> Ekstensi domain seperti <code>.com</code> atau <code>.co.id</code> memiliki biaya registrasi serta perpanjangan tahunan resmi yang harus diinformasikan terbuka sejak awal.</li>
  <li><strong>Spesifikasi Hosting, SSL &amp; Backup:</strong> Kapasitas penyimpanan SSD, alokasi memori, sertifikat SSL, serta ketersediaan backup berkala sangat memengaruhi stabilitas website harian.</li>
  <li><strong>Kompleksitas Desain UI/UX &amp; Jumlah Halaman:</strong> Landing page satu halaman tentu berbeda cakupan kerjanya dibanding website company profile multi-halaman atau aplikasi web kustom dengan dashboard pengelolaan data.</li>
  <li><strong>Konfigurasi SEO Dasar, Integrasi Kontak &amp; Garansi Pemeliharaan:</strong> Layanan profesional mencakup pengaturan metadata, pendaftaran Google Search Console, integrasi WhatsApp, pelatihan singkat admin, dan masa garansi perbaikan bug.</li>
</ul>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Inti Panduan</div>
  <p><strong>{$title}</strong> — Website yang cepat, aman, mudah dipahami pengunjung, dan terstruktur sesuai kaidah SEO merupakan aset pemasaran digital penting bagi UMKM maupun perusahaan di <strong>{$geo}</strong>. Panduan dari <strong>{$company}</strong> ini mengulas tantangan umum di lapangan, standar teknis wajib, rincian estimasi investasi yang transparan, hingga langkah implementasi yang terukur.</p>
</div>

<p>Memilih layanan <strong>{$focus}</strong> membutuhkan pertimbangan yang matang di luar sekadar membandingkan angka harga termurah. Bagi pelaku usaha di <strong>{$geo}</strong>, website berfungsi sebagai kantor digital yang buka 24 jam: tempat calon pelanggan memeriksa kredibilitas perusahaan, mempelajari layanan, membandingkan penawaran, hingga memutuskan menghubungi tim pemasaran Anda melalui WhatsApp atau formulir penawaran.</p>

<p>Sayangnya, masih banyak pelaku usaha yang merasa kecewa setelah membuat website karena halaman tersebut sepi pengunjung, lambat dibuka dari ponsel, atau sulit diperbarui ketika ada perubahan produk dan harga. Melalui panduan komprehensif ini, tim <strong>{$company}</strong> memaparkan kerangka kerja praktis agar website yang Anda bangun benar-benar relevan dengan target pasar, patuh pada standar teknis mesin pencari modern, dan mampu mendukung pertumbuhan permintaan penawaran secara berkelanjutan.</p>

<h2 id="akar-masalah-website-bisnis">1. Tantangan Nyata Website Bisnis di {$geo} dan Penyebab Minimnya Prospek</h2>
<p>Dalam evaluasi berbagai website usaha di wilayah {$geo}, kendala paling sering muncul berakar pada pola berikut:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Ketika pembuatan website hanya difokuskan pada tampilan visual semata tanpa memperhatikan arsitektur informasi, kecepatan muat, dan niat pencarian (<em>search intent</em>) calon pembeli, halaman tersebut akan kesulitan bersaing di hasil pencarian Google. Pengunjung yang berhasil masuk pun sering kebingungan menemukan informasi harga, cakupan layanan, atau tombol kontak yang jelas sehingga langsung menutup halaman sebelum terjadi interaksi.</p>

<p>Selain faktor pengalaman pengguna, kesalahan pemilihan fondasi teknologi juga sering menimbulkan biaya tambahan di kemudian hari. Penggunaan template berat yang tidak terawat membuat pemilik bisnis kesulitan menambahkan halaman baru, lambat saat diakses jaringan seluler, serta rentan terhadap celah keamanan yang merusak kepercayaan pelanggan.</p>

<h2 id="standar-teknis-website">2. {$specificHeading}</h2>
{$specificBody}

<h2 id="checklist-audit-website">3. Checklist Evaluasi Sebelum Memesan {$focus}</h2>
<p>Sebelum Anda menentukan mitra pengembang website, gunakan daftar periksa objektif berikut untuk memastikan kualitas hasil dan menghindari biaya tersembunyi:</p>
<ol>
  <li><strong>Verifikasi Kecepatan &amp; Responsivitas Contoh Website:</strong> Uji tampilan contoh website yang pernah dikerjakan pada layar ponsel dan desktop. Pastikan teks terbaca jelas tanpa perlu diperbesar manual dan navigasi tidak terpotong.</li>
  <li><strong>Minta Rincian Tertulis Ruang Lingkup &amp; Biaya Perpanjangan:</strong> Pastikan penawaran mencantumkan secara jelas spesifikasi domain, kapasitas hosting, jumlah halaman, batas revisi, serta estimasi biaya perpanjangan tahunan.</li>
  <li><strong>Periksa Kesiapan SEO Teknis Dasar:</strong> Pastikan website sudah mendukung pengaturan Meta Title, Meta Description, URL bersih, sitemap XML, robots.txt, serta siap dihubungkan ke Google Search Console.</li>
  <li><strong>Pastikan Kepemilikan &amp; Akses Penuh:</strong> Tanyakan mekanisme serah terima akses admin dan pengelolaan domain agar bisnis Anda memiliki kendali penuh atas aset digitalnya.</li>
  <li><strong>Cek Kejelasan Alamat Kantor &amp; Dukungan Purna Jual:</strong> Bermitra dengan badan usaha yang memiliki lokasi kantor jelas memudahkan diskusi kebutuhan, revisi, hingga pemeliharaan teknis setelah website tayang.</li>
</ol>

<h2 id="rincian-paket-biaya-website">4. Rincian Paket &amp; Estimasi Investasi di {$company}</h2>
<p>Untuk membantu perencanaan anggaran pelaku usaha di {$geo}, berikut gambaran paket layanan <strong>{$focus}</strong> yang transparan dan disesuaikan dengan tahap pertumbuhan bisnis:</p>

<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk melihat detail paket →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Kategori Paket</th>
        <th>Cakupan Fitur Utama</th>
        <th>Skala Bisnis yang Sesuai</th>
        <th>Estimasi Investasi</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Paket Starter UMKM</strong></td>
        <td>Landing Page responsif, Domain .com, Cloud Hosting SSD, SSL HTTPS, Tombol WhatsApp, Setup SEO Dasar, Garansi pemeliharaan awal.</td>
        <td>UMKM, usaha jasa lokal, dan toko di {$geo}.</td>
        <td><strong>Mulai Rp 1.500.000</strong></td>
      </tr>
      <tr>
        <td><strong>Paket Bisnis Pro</strong></td>
        <td>Website Company Profile multi-halaman, desain profesional sesuai identitas merek, optimasi SEO lokal, integrasi peta lokasi, email bisnis, dukungan garansi.</td>
        <td>CV/PT, klinik, sekolah, restoran, properti, dan layanan B2B.</td>
        <td><strong>Mulai Rp 2.500.000</strong></td>
      </tr>
      <tr>
        <td><strong>Paket Custom Laravel / Web App</strong></td>
        <td>Pengembangan sistem kustom berbasis Laravel, database terstruktur, panel admin khusus, keamanan berlapis, dan skalabilitas fitur sesuai alur bisnis.</td>
        <td>Pabrik manufaktur, perusahaan menengah-besar, dan kebutuhan sistem khusus.</td>
        <td><strong>Sesuai Ruang Lingkup</strong></td>
      </tr>
    </tbody>
  </table>
</div>

<h2 id="alur-pengerjaan-website">5. Alur Pengerjaan Terstruktur dari Konsultasi hingga Serah Terima</h2>
<p>Proses pengembangan di <strong>{$company}</strong> dirancang ringkas dan transparan agar pemilik bisnis tetap bisa memantau progres tanpa terbebani detail teknis harian:</p>
<ol>
  <li><strong>Diskusi Kebutuhan &amp; Pemetaan Tujuan:</strong> Menyelaraskan profil bisnis, layanan prioritas, target wilayah {$geo}, dan tujuan utama website (permintaan penawaran, katalog, atau kredibilitas korporat).</li>
  <li><strong>Perancangan Struktur Halaman &amp; Desain:</strong> Menyusun tata letak yang nyaman dibaca di ponsel maupun desktop dengan identitas warna dan logo resmi perusahaan Anda.</li>
  <li><strong>Pengembangan, Uji Kecepatan &amp; Setup SEO:</strong> Membangun halaman, mengoptimalkan ukuran gambar, menyiapkan metadata SEO, serta melakukan pengujian fungsional formulir dan tombol WhatsApp.</li>
  <li><strong>Peluncuran, Panduan Admin &amp; Garansi:</strong> Website ditayangkan pada domain resmi disertai panduan pengelolaan konten dan dukungan pemeliharaan sesuai kesepakatan.</li>
</ol>

<div class="article-highlight-box">
  <div class="article-highlight-title">Konsultasi Kebutuhan Website Bersama {$company}</div>
  <p>Anda dapat mengunjungi kantor kami di <strong>{$address}</strong>, mempelajari detail layanan pada halaman <a href="{$serviceUrl}">Jasa Pembuatan Website {$company}</a>, atau berdiskusi langsung melalui WhatsApp resmi <a href="https://wa.me/62{$wa}?text={$waText}" target="_blank" rel="noopener">{$phone}</a>.</p>
</div>
HTML;
    }

    protected function buildSeoArticle(array $topicData, array $kb): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $company = e($kb['company_name']);
        $address = e($kb['address']);
        $phone = e($kb['phone_display']);
        $wa = e($kb['whatsapp']);
        $serviceUrl = $this->resolveServiceUrl('SEO & DIGITAL');
        $waText = urlencode("Halo {$kb['company_name']}, saya membaca artikel \"{$topicData['title']}\" dan ingin konsultasi audit SEO & GEO.");
        $lowerTitle = strtolower($topicData['title']);

        $isGeoAi = Str::contains($lowerTitle, ['geo', 'gemini', 'chatgpt', 'ai']);
        $isAudit = Str::contains($lowerTitle, ['audit', 'sepi', 'memperbaiki']);
        $isMaps = Str::contains($lowerTitle, ['maps', 'riset kata kunci', 'lokal']);
        $isSchema = Str::contains($lowerTitle, ['schema', 'on-page']);

        $coreTitle = 'Empat Pilar Optimasi SEO White-Hat untuk Pertumbuhan Trafik Organik Berkelanjutan';
        $coreBody = <<<HTML
<p>Membangun visibilitas pencarian organik yang stabil di wilayah {$geo} membutuhkan pendekatan <strong>{$focus}</strong> yang mematuhi pedoman Google Search Essentials dan berfokus pada manfaat nyata bagi pencari informasi:</p>
<ul>
  <li><strong>Pemetaan Kata Kunci Berbasis Niat Pencarian (Search Intent):</strong> Membedakan kata kunci informasional, komersial, dan transaksional agar setiap halaman menjawab kebutuhan pembaca secara tepat—baik yang sedang mencari panduan maupun yang siap meminta penawaran.</li>
  <li><strong>Kualitas Konten Berprinsip E-E-A-T:</strong> Menyajikan informasi yang akurat, terstruktur rapi dengan hierarki H1–H3, transparan mengenai identitas penerbit, serta bebas dari pengulangan kata kunci berlebihan (<em>keyword stuffing</em>).</li>
  <li><strong>Kesehatan Technical SEO:</strong> Memastikan seluruh halaman penting dapat dirayapi (<em>crawlable</em>) dan diindeks di Google Search Console, memiliki canonical URL yang konsisten, sitemap XML yang aktif, serta kecepatan muat mobile yang baik.</li>
  <li><strong>Penguatan Sinyal Lokal (Local SEO):</strong> Menyelaraskan informasi nama usaha, alamat, nomor telepon (NAP), dan profil Google Business Profile agar calon pelanggan di sekitar {$geo} mudah menemukan lokasi dan kontak resmi Anda.</li>
</ul>
HTML;

        if ($isGeoAi) {
            $coreTitle = 'Prinsip Generative Engine Optimization (GEO) untuk Mendukung Keterbacaan Mesin AI';
            $coreBody = <<<HTML
<p>Sistem pencarian berbasis AI seperti Google AI Overviews dan SearchGPT mengevaluasi kejelasan jawaban, konsistensi entitas, dan kredibilitas sumber sebelum merangkum informasi. Strategi <strong>{$focus}</strong> yang sehat berfokus pada kualitas struktur informasi—bukan trik manipulasi:</p>
<ul>
  <li><strong>Direct Answer / Ringkasan Inti (TL;DR):</strong> Menyediakan ringkasan 2–3 kalimat padat dan jelas di awal artikel yang langsung menjawab pertanyaan utama pembaca sehingga mudah dipahami oleh pengguna maupun sistem pemroses bahasa alami.</li>
  <li><strong>Konten Berbasis Entitas (Entity-Based Content):</strong> Menjelaskan konsep, teknologi, layanan, dan cakupan wilayah {$geo} secara kontekstual dan konsisten antar halaman.</li>
  <li><strong>Structured Data JSON-LD Valid:</strong> Menerapkan skema seperti <code>BlogPosting</code>, <code>BreadcrumbList</code>, <code>FAQPage</code>, dan <code>LocalBusiness</code> sesuai dokumentasi resmi Schema.org dan Google Search Central tanpa error kritis.</li>
  <li><strong>Transparansi &amp; Rujukan Kredibel:</strong> Menyertakan sumber dokumentasi resmi dan menghindari klaim absolut yang tidak dapat diverifikasi. Perlu dipahami bahwa keputusan penayangan kutipan pada AI Overviews sepenuhnya berada di kendali algoritma masing-masing platform.</li>
</ul>
HTML;
        } elseif ($isAudit) {
            $coreTitle = 'Diagnosa 5 Akar Masalah Website Sepi Pengunjung di Google Search Console';
            $coreBody = <<<HTML
<p>Ketika menjalankan <strong>{$focus}</strong>, pemeriksaan menyeluruh berbasis data Google Search Console biasanya mengungkap hambatan teknis dan konten berikut:</p>
<ul>
  <li><strong>Hambatan Pengindeksan &amp; Crawlability:</strong> Halaman penting tidak tercantum di sitemap XML, keliru diberi tag <code>noindex</code>, atau terhalang aturan <code>robots.txt</code>.</li>
  <li><strong>Ketidakcocokan Kata Kunci &amp; Search Intent:</strong> Judul dan isi halaman terlalu umum atau justru membidik beberapa topik sekaligus sehingga Google kesulitan menentukan relevansi utama halaman.</li>
  <li><strong>Snippet SERP Kurang Relevan:</strong> Meta Title melebihi 65 karakter hingga terpotong atau Meta Description tidak menjelaskan nilai manfaat artikel, menyebabkan rasio klik (CTR) rendah meskipun halaman sudah tampil.</li>
  <li><strong>Kinerja Mobile &amp; Struktur Heading Lemah:</strong> Gambar tidak terkompresi memperlambat LCP, sementara struktur heading yang acak mengurangi keterbacaan.</li>
  <li><strong>Kesalahan Validasi Schema Markup:</strong> Penggunaan tipe skema yang tidak sesuai pedoman Google Rich Results memicu peringatan kritis di laporan penyempurnaan GSC.</li>
</ul>
HTML;
        } elseif ($isMaps) {
            $coreTitle = 'Metode Riset Kata Kunci Lokal &amp; Penguatan Profil Google Maps di {$geo}';
            $coreBody = <<<HTML
<p>Bagi bisnis yang melayani pelanggan di area geografis tertentu, kombinasi <strong>{$focus}</strong> dan optimasi Google Business Profile menjadi kanal efektif untuk menjangkau calon pembeli terdekat:</p>
<ul>
  <li><strong>Kombinasi Layanan Inti + Modifier Wilayah Nyata:</strong> Memetakan pencarian spesifik yang relevan dengan cakupan layanan perusahaan di {$geo} tanpa menyebar nama kota secara acak yang tidak dilayani.</li>
  <li><strong>Kelengkapan &amp; Akurasi Google Business Profile:</strong> Memastikan kategori bisnis, jam operasional, deskripsi layanan, tautan website resmi, dan foto aktual kantor selalu mutakhir.</li>
  <li><strong>Konsistensi Data NAP di Website &amp; Direktori:</strong> Alamat dan nomor telepon di halaman kontak website harus konsisten dengan data pada profil peta.</li>
  <li><strong>Pengelolaan Ulasan Pelanggan Secara Organik:</strong> Mendorong pelanggan asli memberikan umpan balik jujur dan menanggapi setiap ulasan secara profesional.</li>
</ul>
HTML;
        } elseif ($isSchema) {
            $coreTitle = 'Panduan Praktis Optimasi On-Page &amp; Validasi Schema Markup JSON-LD';
            $coreBody = <<<HTML
<p>Penerapan <strong>{$focus}</strong> yang disiplin membantu mesin pencari memahami hierarki topik halaman secara presisi sekaligus meminimalkan risiko galat di Google Search Console:</p>
<ul>
  <li><strong>Struktur Heading &amp; URL Bersih:</strong> Gunakan satu H1 yang mencerminkan topik inti, URL slug pendek mengandung kata kunci, serta pembagian H2 dan H3 yang logis.</li>
  <li><strong>Optimasi Meta Title (≤ 65 Karakter) &amp; Meta Description (150–160 Karakter):</strong> Pastikan ringkas, akurat, memuat focus keyword secara alami, dan mencerminkan isi halaman.</li>
  <li><strong>Internal Linking &amp; Alt Text Deskriptif:</strong> Hubungkan artikel edukatif ke halaman layanan terkait menggunakan anchor text kontekstual, dan lengkapi setiap gambar dengan teks alternatif yang menggambarkan isi visual.</li>
  <li><strong>Schema JSON-LD Sesuai Tipe Halaman:</strong> Gunakan <code>BlogPosting</code>, <code>BreadcrumbList</code>, dan <code>FAQPage</code> pada halaman artikel; hindari menempelkan <code>aggregateRating</code> pada entitas yang tidak didukung oleh pedoman Review Snippet Google.</li>
</ul>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Inti Panduan SEO &amp; GEO</div>
  <p><strong>{$title}</strong> — Membangun visibilitas organik yang kuat di Google Search, Google Maps, dan sistem pencarian AI membutuhkan strategi yang terukur, patuh pedoman resmi, dan berorientasi pada kualitas konten. Panduan <strong>{$company}</strong> ini mengulas diagnosa hambatan visibilitas, langkah optimasi praktis, dan perbandingan nilai jangka panjang untuk bisnis di <strong>{$geo}</strong>.</p>
</div>

<p>Pencarian organik melalui Google tetap menjadi salah satu sumber prospek dengan tingkat niat beli tertinggi bagi pelaku usaha di <strong>{$geo}</strong>. Ketika seseorang mengetikkan nama layanan atau masalah spesifik yang sedang mereka hadapi, bisnis yang tampil dengan informasi paling jelas, relevan, dan tepercaya memiliki peluang jauh lebih besar untuk dihubungi terlebih dahulu. Panduan <strong>{$focus}</strong> ini disusun agar pemilik usaha dan tim pemasaran memahami langkah nyata yang dapat dievaluasi secara transparan.</p>

<h2 id="masalah-visibilitas-google">1. Mengapa Banyak Website Bisnis Sulit Tampil di Halaman Pertama?</h2>
<p>Dalam praktik pendampingan website lokal di {$geo}, kendala paling sering ditemui antara lain:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Kesalahan umum yang sering terjadi adalah menganggap publikasi website sebagai akhir pekerjaan, padahal optimasi mesin pencari merupakan proses berkelanjutan yang menggabungkan fondasi teknis, kualitas konten yang benar-benar menjawab pertanyaan pengguna, serta kredibilitas merek di mata mesin pencari.</p>

<h2 id="strategi-inti-seo">2. {$coreTitle}</h2>
{$coreBody}

<h2 id="perbandingan-seo-vs-iklan">3. Perbandingan Strategis: SEO Organik vs Iklan Berbayar</h2>
<p>Memahami perbedaan karakteristik antara kampanye iklan berbayar dan investasi <strong>{$focus}</strong> membantu perusahaan mengalokasikan anggaran pemasaran secara lebih seimbang:</p>

<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk melihat perbandingan →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Aspek Evaluasi</th>
        <th>Iklan Berbayar (SEM / Ads)</th>
        <th>Optimasi SEO &amp; GEO Organik</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Kecepatan Hasil Awal</strong></td>
        <td>Cepat tampil segera setelah kampanye aktif.</td>
        <td>Bertahap seiring pengindeksan dan penguatan otoritas topik.</td>
      </tr>
      <tr>
        <td><strong>Keberlanjutan Trafik</strong></td>
        <td>Berhenti ketika anggaran iklan dihentikan.</td>
        <td>Tetap mengalir selama halaman relevan dan dirawat.</td>
      </tr>
      <tr>
        <td><strong>Aset Jangka Panjang</strong></td>
        <td>Tidak membentuk aset konten organik permanen.</td>
        <td>Membangun pustaka artikel, struktur internal link, dan kredibilitas domain.</td>
      </tr>
      <tr>
        <td><strong>Transparansi Evaluasi</strong></td>
        <td>Diukur melalui dashboard platform iklan.</td>
        <td>Diukur objektif melalui Google Search Console dan analitik konversi.</td>
      </tr>
    </tbody>
  </table>
</div>

<h2 id="tahapan-eksekusi-seo">4. Tahapan Kerja Optimasi Terukur di {$company}</h2>
<ol>
  <li><strong>Audit Teknis &amp; Google Search Console:</strong> Memeriksa status indeks, struktur sitemap, canonical, kecepatan mobile, dan validitas Schema Markup.</li>
  <li><strong>Riset Kata Kunci &amp; Pemetaan Topic Cluster:</strong> Menyusun prioritas kata kunci layanan dan artikel pendukung agar tidak terjadi kanibalisasi antar halaman.</li>
  <li><strong>Optimasi On-Page, Konten &amp; GEO:</strong> Memperbaiki meta snippet, menyusun konten mendalam berbasis E-E-A-T, Direct Answer, serta FAQ yang relevan.</li>
  <li><strong>Monitoring &amp; Evaluasi Berkala:</strong> Memantau pergerakan impresi, klik, dan rasio konversi secara berkala untuk menyempurnakan halaman prioritas.</li>
</ol>

<div class="article-highlight-box">
  <div class="article-highlight-title">Diskusikan Audit SEO Website Anda Bersama {$company}</div>
  <p>Pelajari cakupan layanan kami di <a href="{$serviceUrl}">Halaman Jasa SEO {$company}</a>, kunjungi kantor kami di <strong>{$address}</strong>, atau kirimkan alamat website Anda via WhatsApp <a href="https://wa.me/62{$wa}?text={$waText}" target="_blank" rel="noopener">{$phone}</a>.</p>
</div>
HTML;
    }

    protected function buildNetworkArticle(array $topicData, array $kb): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $company = e($kb['company_name']);
        $address = e($kb['address']);
        $phone = e($kb['phone_display']);
        $wa = e($kb['whatsapp']);
        $serviceUrl = $this->resolveServiceUrl('INFRASTRUKTUR IT');
        $waText = urlencode("Halo {$kb['company_name']}, saya membaca artikel \"{$topicData['title']}\" dan ingin survei/konsultasi jaringan LAN & Wi-Fi.");
        $lowerTitle = strtolower($topicData['title']);

        $isWifi = Str::contains($lowerTitle, ['wi-fi', 'wifi', 'bandwidth', 'access point']);
        $isRack = Str::contains($lowerTitle, ['rack', 'perapihan', 'cibinong']);
        $isFactory = Str::contains($lowerTitle, ['pabrik', 'tikus', 'fiber optic']);

        $techTitle = 'Standar Teknis Instalasi Jaringan LAN Cat6 &amp; Konfigurasi Mikrotik';
        $techBody = <<<HTML
<p>Kestabilan jaringan kantor di {$geo} sangat ditentukan oleh ketepatan pemilihan material dan kerapian topologi. Dalam pelaksanaan <strong>{$focus}</strong>, standar teknis berikut menjadi acuan utama:</p>
<ul>
  <li><strong>Kabel UTP Cat6 Tembaga Murni (Full Copper):</strong> Mengacu pada standar TIA/EIA-568 untuk menjaga integritas sinyal Gigabit Ethernet hingga batas jarak instalasi terstruktur 90–100 meter tanpa degradasi berlebihan.</li>
  <li><strong>Proteksi Jalur Pipa Conduit &amp; Tray Kabel:</strong> Melindungi kabel dari risiko fisik, kelembapan, gangguan hama, serta menjaga jarak aman dari jalur listrik arus kuat guna meminimalkan interferensi elektromagnetik.</li>
  <li><strong>Manajemen Router Mikrotik &amp; Pembagian Bandwidth (QoS):</strong> Mengatur prioritas trafik aplikasi kerja, mendukung mekanisme <em>failover</em> dual ISP bila kantor memiliki koneksi cadangan, dan mencegah satu pengguna menghabiskan seluruh kapasitas internet.</li>
  <li><strong>Pengujian &amp; Pelabelan Setiap Titik:</strong> Setiap ujung kabel diuji konektivitasnya dengan LAN tester, diberi nomor label permanen yang seragam dengan port patch panel, dan dicatat dalam dokumen topologi.</li>
</ul>
HTML;

        if ($isWifi) {
            $techTitle = 'Penanganan Wi-Fi Kantor Lemot: Manajemen Bandwidth &amp; Access Point Kelas Bisnis';
            $techBody = <<<HTML
<p>Menaikkan paket kecepatan ISP sering kali belum menyelesaikan keluhan Wi-Fi putus-nyambung apabila perangkat pemancar dan manajemen trafiknya masih mengandalkan modem standar rumahan. Solusi <strong>{$focus}</strong> mencakup:</p>
<ul>
  <li><strong>Access Point Bisnis Dual-Band / Wi-Fi 6:</strong> Dirancang menangani puluhan perangkat aktif secara bersamaan dengan distribusi sinyal merata dan dukungan perpindahan otomatis antar titik (<em>roaming</em>).</li>
  <li><strong>Konfigurasi QoS &amp; Pembatasan Bandwidth Per Pengguna:</strong> Memastikan trafik rapat daring dan sistem operasional tetap lancar meski ada perangkat lain yang mengunduh file berukuran besar.</li>
  <li><strong>Pemisahan Jaringan Internal &amp; Wi-Fi Tamu (Guest VLAN):</strong> Melindungi perangkat server, printer, dan data keuangan kantor dari akses langsung perangkat tamu.</li>
  <li><strong>Pemetaan Penempatan (Site Survey):</strong> Menentukan titik pasang Access Point agar bebas <em>dead zone</em> dan meminimalkan tumpang tindih kanal frekuensi 2,4 GHz maupun 5 GHz.</li>
</ul>
HTML;
        } elseif ($isRack) {
            $techTitle = 'Prosedur Perapihan Rack Server &amp; Cabling Management yang Aman bagi Operasional';
            $techBody = <<<HTML
<p>Rack server yang dipenuhi kabel kusut tanpa label memperpanjang waktu perbaikan saat terjadi gangguan. Pelaksanaan <strong>{$focus}</strong> dilakukan dengan prosedur terencana:</p>
<ul>
  <li><strong>Inventarisasi &amp; Tracing Port Aktif:</strong> Memetakan seluruh perangkat terhubung (server, switch, router, NVR, Access Point, dan titik meja kerja) sebelum dilakukan penataan ulang.</li>
  <li><strong>Instalasi Patch Panel &amp; Wire Management:</strong> Menggunakan patch cord Cat6 dengan panjang proporsional dan jalur sisir kabel horizontal/vertikal agar aliran udara pendingin rack tidak terhalang.</li>
  <li><strong>Kode Warna &amp; Pelabelan Permanen:</strong> Memudahkan staf IT maupun teknisi mengidentifikasi jalur uplink, server, dan workstation dalam hitungan detik.</li>
  <li><strong>Penjadwalan Minim Downtime:</strong> Proses migrasi kabel dapat dijadwalkan di luar jam kerja utama atau akhir pekan disertai dokumentasi peta port akhir.</li>
</ul>
HTML;
        } elseif ($isFactory) {
            $techTitle = 'Arsitektur Jaringan Pabrik: Proteksi Fisik Kabel, Fiber Optic &amp; Segmentasi VLAN';
            $techBody = <<<HTML
<p>Area produksi dan gudang di kawasan industri {$geo} memiliki tantangan fisik dan elektrikal yang lebih berat dibanding ruang perkantoran biasa. Penerapan <strong>{$focus}</strong> membutuhkan desain khusus:</p>
<ul>
  <li><strong>Backbone Fiber Optic Antar Bangunan:</strong> Mengatasi batas jarak kabel tembaga (>90 meter) serta kebal terhadap gangguan interferensi elektromagnetik mesin industri berat.</li>
  <li><strong>Pelindung Conduit Tebal &amp; Jalur Tertutup:</strong> Mengurangi risiko kabel putus akibat hama tikus, debu pabrik, atau aktivitas bongkar muat gudang.</li>
  <li><strong>Segmentasi VLAN Produksi, Administrasi &amp; Tamu:</strong> Memisahkan lalu lintas data sistem produksi/inventori dari jaringan nirkabel tamu untuk meningkatkan keamanan internal.</li>
  <li><strong>Proteksi Daya UPS pada Rack Distribusi:</strong> Menjaga switch utama dan perangkat pencatatan logistik tetap beroperasi stabil saat terjadi fluktuasi listrik.</li>
</ul>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Teknis Infrastruktur Jaringan</div>
  <p><strong>{$title}</strong> — Infrastruktur jaringan lokal (LAN) dan Wi-Fi yang terstruktur rapi adalah fondasi utama kelancaran kerja harian perkantoran, gudang, dan pabrik di <strong>{$geo}</strong>. Panduan dari <strong>{$company}</strong> ini mengulas diagnosa akar gangguan koneksi, standar instalasi kabel dan perangkat aktif, hingga tahapan survei lokasi yang transparan.</p>
</div>

<p>Koneksi jaringan yang tidak stabil—sering mengalami <em>Request Time Out (RTO)</em>, kecepatan turun drastis di jam sibuk, atau akses aplikasi lokal terputus—berdampak langsung pada efisiensi kerja tim. Melalui panduan <strong>{$focus}</strong> ini, kami membagikan standar perancangan dan penataan jaringan yang teruji agar perusahaan di <strong>{$geo}</strong> memiliki koneksi yang handal, mudah dirawat, dan siap mendukung pertumbuhan jumlah karyawan.</p>

<h2 id="masalah-jaringan-kantor">1. Sumber Gangguan Jaringan yang Paling Sering Terjadi di Lapangan</h2>
<p>Dari berbagai evaluasi instalasi jaringan di area {$geo}, keluhan operasional umumnya berawal dari kondisi berikut:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Banyak kantor memulai jaringan dengan beberapa kabel dan switch sederhana yang terus ditambah secara bercabang (<em>daisy-chain</em>) tanpa perencanaan ulang topologi. Ketika jumlah perangkat bertambah, beban pemrosesan router meningkat tajam, kabel tanpa pelindung mulai rusak, dan ketiadaan dokumentasi membuat setiap gangguan membutuhkan waktu lama untuk dilacak.</p>

<h2 id="standar-instalasi-jaringan">2. {$techTitle}</h2>
{$techBody}

<h2 id="audit-mandiri-jaringan">3. Langkah Audit Awal Kondisi Jaringan Kantor Anda</h2>
<ol>
  <li><strong>Uji Kestabilan Latensi (Ping Test):</strong> Jalankan pengujian ping berkelanjutan dari komputer kerja menuju gateway router lokal dan DNS publik untuk membedakan apakah gangguan berasal dari jaringan internal atau dari jalur ISP.</li>
  <li><strong>Periksa Suhu &amp; Ventilasi Perangkat Aktif:</strong> Pastikan router, modem, dan switch utama berada di ruang atau rack dengan sirkulasi udara memadai agar tidak mengalami panas berlebih.</li>
  <li><strong>Tinjau Kondisi Fisik Kabel &amp; Konektor:</strong> Identifikasi kabel yang tertekuk tajam, konektor RJ45 longgar, atau jalur kabel yang menempel langsung pada kabel daya listrik.</li>
  <li><strong>Evaluasi Kebijakan Akses Perangkat:</strong> Pastikan perangkat tamu dan ponsel pribadi terpisah dari segmen jaringan komputer keuangan dan server internal.</li>
</ol>

<h2 id="skema-layanan-jaringan">4. Ruang Lingkup Layanan Jaringan di {$company}</h2>
<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk melihat ruang lingkup →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Jenis Pekerjaan</th>
        <th>Cakupan Teknis Utama</th>
        <th>Keluaran / Deliverable</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Instalasi Kabel LAN Cat6 Terstruktur</strong></td>
        <td>Survei jalur, penarikan kabel Cat6, pipa conduit/ducting, terminasi RJ45/faceplate, pengujian titik.</td>
        <td>Jaringan siap pakai, label port permanen &amp; laporan uji konektivitas.</td>
      </tr>
      <tr>
        <td><strong>Konfigurasi Mikrotik &amp; Wi-Fi Bisnis</strong></td>
        <td>Setup manajemen bandwidth QoS, VLAN internal/tamu, failover dual ISP, penempatan Access Point.</td>
        <td>Koneksi merata, trafik terkendali &amp; dokumentasi konfigurasi.</td>
      </tr>
      <tr>
        <td><strong>Perapihan Rack Server &amp; Cabling</strong></td>
        <td>Tracing kabel aktif, pemasangan patch panel &amp; cable management, penggantian patch cord rapi.</td>
        <td>Rack bersih, aliran udara optimal &amp; diagram topologi jaringan.</td>
      </tr>
    </tbody>
  </table>
</div>

<div class="article-highlight-box">
  <div class="article-highlight-title">Jadwalkan Survei Jaringan Bersama {$company}</div>
  <p>Lihat detail layanan di <a href="{$serviceUrl}">Halaman Instalasi Jaringan LAN &amp; Wi-Fi {$company}</a>, kunjungi kantor kami di <strong>{$address}</strong>, atau hubungi WhatsApp <a href="https://wa.me/62{$wa}?text={$waText}" target="_blank" rel="noopener">{$phone}</a> untuk penjadwalan survei lokasi di {$geo}.</p>
</div>
HTML;
    }

    protected function buildHardwareArticle(array $topicData, array $kb): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $company = e($kb['company_name']);
        $address = e($kb['address']);
        $phone = e($kb['phone_display']);
        $wa = e($kb['whatsapp']);
        $serviceUrl = $this->resolveServiceUrl('HARDWARE PC');
        $waText = urlencode("Halo {$kb['company_name']}, saya membaca artikel \"{$topicData['title']}\" dan ingin penawaran pengadaan komputer/hardware IT.");
        $lowerTitle = strtolower($topicData['title']);

        $isNas = Str::contains($lowerTitle, ['server', 'nas', 'ransomware', 'penyimpanan']);
        $isCompare = Str::contains($lowerTitle, ['rakitan', 'built-up', 'aio']);
        $isTips = Str::contains($lowerTitle, ['boncos', 'bekas', 'sparepart', 'tips membeli']);

        $hwTitle = 'Pemetaan Spesifikasi Komputer Kerja Berdasarkan Beban Tugas Divisi';
        $hwBody = <<<HTML
<p>Pengadaan perangkat yang efektif dalam layanan <strong>{$focus}</strong> dimulai dari pemetaan kebutuhan nyata masing-masing divisi agar perusahaan tidak mengalami <em>under-spec</em> (komputer lambat) maupun <em>over-spec</em> (pemborosan anggaran):</p>
<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk melihat spesifikasi →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Divisi Kerja</th>
        <th>Rekomendasi Spesifikasi Dasar</th>
        <th>Prioritas Kinerja</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Administrasi, CS &amp; Operasional Umum</strong></td>
        <td>Prosesor generasi modern kelas menengah-awal, RAM 8–16GB, SSD NVMe 256–512GB, Monitor IPS nyaman di mata.</td>
        <td>Booting cepat, aplikasi perkantoran &amp; browser multi-tab lancar.</td>
      </tr>
      <tr>
        <td><strong>Keuangan, Akuntansi &amp; ERP</strong></td>
        <td>Prosesor kelas menengah (Core i5 / Ryzen 5 setara), RAM 16GB Dual-Channel, SSD NVMe 512GB, PSU bersertifikat efisiensi, UPS pelindung daya.</td>
        <td>Pengolahan spreadsheet besar stabil &amp; data aman saat gangguan listrik.</td>
      </tr>
      <tr>
        <td><strong>Desain Grafis, Teknis &amp; Konten</strong></td>
        <td>Prosesor multi-core tinggi, RAM 32GB, SSD NVMe 1TB, kartu grafis dedicated, monitor IPS akurasi warna baik.</td>
        <td>Pengolahan grafis, CAD, dan rendering tanpa hambatan memori.</td>
      </tr>
    </tbody>
  </table>
</div>
HTML;

        if ($isNas) {
            $hwTitle = 'Perancangan Server Kantor &amp; Storage NAS dengan RAID serta Proteksi Backup';
            $hwBody = <<<HTML
<p>Menyimpan dokumen penting perusahaan secara tersebar di komputer masing-masing staf meningkatkan risiko kehilangan data. Implementasi <strong>{$focus}</strong> dengan Storage NAS atau Server lokal memberikan kendali terpusat:</p>
<ul>
  <li><strong>Redundansi Media Penyimpanan (RAID 1 / RAID 5 / RAID 10):</strong> Melindungi ketersediaan data apabila salah satu harddisk mengalami kerusakan fisik mendadak.</li>
  <li><strong>Snapshot Berkala &amp; Manajemen Hak Akses:</strong> Membatasi akses folder per departemen serta menyediakan titik pemulihan cepat bila terjadi penghapusan tidak sengaja atau insiden ransomware.</li>
  <li><strong>Harddisk Khusus Kelas NAS / Enterprise:</strong> Dirancang untuk beban kerja operasi terus-menerus 24 jam dengan ketahanan getaran lebih baik dibanding harddisk desktop biasa.</li>
  <li><strong>Integrasi UPS dengan Auto-Shutdown:</strong> Memastikan perangkat server atau NAS melakukan proses <em>graceful shutdown</em> ketika listrik padam guna mencegah kerusakan sistem berkas.</li>
</ul>
HTML;
        } elseif ($isCompare) {
            $hwTitle = 'Perbandingan Objektif PC Rakitan Komponen Resmi vs PC Built-up vs All-in-One (AIO)';
            $hwBody = <<<HTML
<p>Setiap bentuk perangkat memiliki keunggulan spesifik dalam perencanaan <strong>{$focus}</strong>:</p>
<ul>
  <li><strong>PC Rakitan Komponen Resmi:</strong> Unggul pada rasio performa per biaya, kemudahan penggantian komponen individual, dan fleksibilitas upgrade RAM maupun penyimpanan di masa depan.</li>
  <li><strong>PC Built-up (Branded):</strong> Menawarkan standardisasi unit seragam, garansi terpusat dari merek, serta pilihan casing ringkas (<em>Small Form Factor / Mini PC</em>) untuk lingkungan korporat.</li>
  <li><strong>All-in-One (AIO):</strong> Sangat ringkas dan estetis untuk meja resepsionis atau ruang pelayanan depan, namun memiliki ruang upgrade internal yang lebih terbatas dibandingkan desktop standar.</li>
</ul>
HTML;
        } elseif ($isTips) {
            $hwTitle = 'Checklist Verifikasi Keaslian Komponen &amp; Garansi Resmi Distributor';
            $hwBody = <<<HTML
<p>Untuk menghindari risiko mendapatkan komponen bekas pakai berbalut casing baru saat melakukan <strong>{$focus}</strong>, lakukan langkah verifikasi berikut pada saat penerimaan barang:</p>
<ol>
  <li><strong>Pemeriksaan Status SMART Media Penyimpanan:</strong> Pastikan SSD/HDD baru memiliki jam pakai awal minimal dan status kesehatan 100%.</li>
  <li><strong>Pencocokan Serial Number &amp; Stiker Distributor Resmi:</strong> Cocokkan nomor seri pada fisik komponen dengan kemasan serta kartu garansi distributor resmi Indonesia.</li>
  <li><strong>Cek Generasi Prosesor, Bukan Sekadar Nama Seri:</strong> Evaluasi generasi arsitektur prosesor dan efisiensi dayanya, bukan hanya label seri lama yang sudah tidak diproduksi.</li>
  <li><strong>Perhatikan Kualitas Power Supply (PSU):</strong> Komponen penyuplai daya yang baik melindungi seluruh perangkat keras di dalam casing dari fluktuasi tegangan.</li>
</ol>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Panduan Pengadaan Perangkat IT</div>
  <p><strong>{$title}</strong> — Pengadaan komputer kantor, server, dan perangkat keras IT di <strong>{$geo}</strong> memerlukan keseimbangan antara kecocokan spesifikasi kerja, keaslian garansi resmi distributor, dan efisiensi total biaya kepemilikan. Panduan ini disusun oleh tim <strong>{$company}</strong> sebagai acuan objektif bagi pemilik bisnis dan tim purchasing.</p>
</div>

<p>Perangkat komputer merupakan alat produksi utama bagi hampir seluruh divisi perusahaan modern. Keputusan belanja perangkat yang kurang tepat dalam <strong>{$focus}</strong> sering berdampak panjang: staf bekerja lambat menunggu aplikasi merespons, komponen cepat rusak sebelum masa pakai wajar, hingga biaya perawatan yang melampaui harga pembelian awal. Panduan ini membantu Anda menyusun standar pengadaan yang terukur dan akuntabel.</p>

<h2 id="masalah-pengadaan-komputer">1. Kendala yang Sering Ditemui dalam Pengadaan Hardware Kantor</h2>
<p>Beberapa hambatan klasik yang kerap terjadi di lapangan antara lain:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Tanpa konsultasi teknis sebelum pembelian, keputusan pengadaan sering hanya bertumpu pada harga termurah tanpa mengevaluasi kualitas power supply, keaslian garansi distributor, maupun kesiapan sistem pendukung seperti UPS dan proteksi listrik.</p>

<h2 id="spesifikasi-dan-solusi-hardware">2. {$hwTitle}</h2>
{$hwBody}

<h2 id="standar-pengadaan-ngp">3. Standar Layanan Pengadaan Hardware di {$company}</h2>
<ul>
  <li><strong>Komponen Baru Bergaransi Resmi Distributor:</strong> Mengutamakan kejelasan asal komponen, nomor seri, dan garansi resmi sesuai kebijakan layanan kami.</li>
  <li><strong>Penyusunan Opsi RAB Transparan:</strong> Membantu tim purchasing membandingkan beberapa skenario spesifikasi sesuai pagu anggaran perusahaan.</li>
  <li><strong>Uji Kestabilan Sebelum Serah Terima:</strong> Setiap unit diperiksa kestabilan fungsi dan suhunya sebelum dikirim agar siap langsung digunakan oleh staf di {$geo}.</li>
  <li><strong>Pendampingan Purna Jual &amp; Klaim Garansi:</strong> Memudahkan perusahaan saat membutuhkan dukungan teknis maupun pengurusan klaim garansi pabrikan.</li>
</ul>

<div class="article-highlight-box">
  <div class="article-highlight-title">Minta Rekomendasi Spesifikasi &amp; Penawaran RAB di {$company}</div>
  <p>Pelajari detail layanan kami di <a href="{$serviceUrl}">Halaman Pengadaan Komputer &amp; Hardware IT {$company}</a>, kunjungi kantor di <strong>{$address}</strong>, atau hubungi WhatsApp <a href="https://wa.me/62{$wa}?text={$waText}" target="_blank" rel="noopener">{$phone}</a>.</p>
</div>
HTML;
    }

    protected function buildMaintenanceArticle(array $topicData, array $kb): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $problem = e($topicData['field_problem_highlight']);
        $company = e($kb['company_name']);
        $address = e($kb['address']);
        $phone = e($kb['phone_display']);
        $wa = e($kb['whatsapp']);
        $serviceUrl = $this->resolveServiceUrl('KONSULTAN IT');
        $waText = urlencode("Halo {$kb['company_name']}, saya membaca artikel \"{$topicData['title']}\" dan ingin konsultasi layanan maintenance/konsultan IT.");
        $lowerTitle = strtolower($topicData['title']);

        $isRansomware = Str::contains($lowerTitle, ['virus', 'ransomware', 'menyelamatkan', 'recovery']);
        $isSop = Str::contains($lowerTitle, ['sop', 'pemeliharaan rutin', 'awet']);
        $isOutsource = Str::contains($lowerTitle, ['rekrut', 'karyawan', 'konsultan it']);

        $coreTitle = 'Pendekatan Preventive Maintenance &amp; Kontrak SLA untuk Menekan Risiko Downtime';
        $coreBody = <<<HTML
<p>Perbedaan utama antara pemeliharaan reaktif (memanggil teknisi saat sudah rusak) dan <strong>{$focus}</strong> berbasis <em>Service Level Agreement (SLA)</em> terletak pada kemampuan mencegah gangguan sebelum menghentikan jam kerja:</p>
<ul>
  <li><strong>Inspeksi Preventif Terjadwal:</strong> Pemantauan kesehatan SSD/harddisk, kebersihan sistem pendingin, pembaruan keamanan sistem operasi, dan pengujian baterai UPS secara berkala.</li>
  <li><strong>Kejelasan Waktu Respons &amp; Eskalasi:</strong> Perusahaan memiliki jalur dukungan remote maupun kunjungan on-site yang terukur ketika terjadi kendala mendesak di {$geo}.</li>
  <li><strong>Dokumentasi Aset &amp; Riwayat Perawatan:</strong> Setiap perangkat memiliki catatan kondisi sehingga manajemen dapat merencanakan peremajaan perangkat sebelum terjadi kerusakan mendadak.</li>
  <li><strong>Efisiensi Biaya Operasional:</strong> Menghindari pembengkakan biaya perbaikan darurat dan kerugian jam kerja karyawan yang terhenti.</li>
</ul>
HTML;

        if ($isRansomware) {
            $coreTitle = 'Prosedur Tanggap Darurat Penanganan Virus &amp; Ransomware serta Strategi Backup 3-2-1';
            $coreBody = <<<HTML
<p>Ketika indikasi infeksi ransomware muncul di lingkungan kantor, ketepatan tindakan pada menit-menit awal dalam <strong>{$focus}</strong> menentukan seberapa banyak data yang dapat diselamatkan:</p>
<ol>
  <li><strong>Isolasi Perangkat dari Jaringan:</strong> Segera putuskan koneksi kabel LAN dan Wi-Fi pada komputer terdampak untuk menghambat penyebaran ke folder bersama (<em>shared folder</em>) dan perangkat lain.</li>
  <li><strong>Hindari Format Terburu-buru &amp; Dokumentasikan Gejala:</strong> Catat ekstensi file terdampak dan pesan sistem untuk membantu proses diagnosa teknis.</li>
  <li><strong>Pembersihan Tuntas &amp; Pemulihan dari Backup Bersih:</strong> Lakukan instalasi ulang sistem pada lingkungan aman dan pulihkan data dari salinan cadangan terverifikasi.</li>
  <li><strong>Penerapan Aturan Backup 3-2-1:</strong> Simpan 3 salinan data pada minimal 2 media berbeda dengan 1 salinan terpisah (offline/off-site) mengacu pada praktik terbaik ketahanan siber (CISA/NIST).</li>
</ol>
HTML;
        } elseif ($isSop) {
            $coreTitle = 'Kerangka SOP Pemeliharaan Rutin Perangkat IT Kantor (Mingguan hingga Tahunan)';
            $coreBody = <<<HTML
<p>Menjalankan <strong>{$focus}</strong> secara disiplin membantu memperpanjang umur pakai perangkat keras dan menjaga kestabilan sistem kerja:</p>
<ul>
  <li><strong>Evaluasi Mingguan:</strong> Memastikan jadwal backup berjalan sukses, memantau sisa kapasitas penyimpanan, dan memeriksa pembaruan definisi proteksi keamanan.</li>
  <li><strong>Perawatan Bulanan:</strong> Memasang patch keamanan sistem operasi, meninjau aplikasi yang berjalan otomatis saat startup, serta mengecek kondisi fisik UPS.</li>
  <li><strong>Pembersihan Triwulanan:</strong> Membersihkan debu pada kipas dan sirip pendingin casing komputer, mengecek indikator kesehatan SMART penyimpanan, dan merapikan kabel meja kerja.</li>
  <li><strong>Audit Tahunan:</strong> Evaluasi thermal paste prosesor pada unit beban berat, peninjauan hak akses akun staf, dan perencanaan kapasitas perangkat tahun berikutnya.</li>
</ul>
HTML;
        } elseif ($isOutsource) {
            $coreTitle = 'Perbandingan Efisiensi: Staf IT In-House vs Bermitra dengan Konsultan IT Profesional';
            $coreBody = <<<HTML
<p>Bagi UMKM dan perusahaan menengah di {$geo}, mempertimbangkan <strong>{$focus}</strong> memberikan fleksibilitas biaya sekaligus cakupan kompetensi yang lebih luas:</p>
<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">← Geser tabel untuk melihat perbandingan →</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Aspek Pertimbangan</th>
        <th>Staf IT Internal (1 Orang)</th>
        <th>Layanan Konsultan IT ({$company})</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Struktur Biaya</strong></td>
        <td>Beban gaji tetap bulanan, tunjangan, dan alat kerja.</td>
        <td>Fleksibel sesuai paket pemeliharaan &amp; kebutuhan perangkat.</td>
      </tr>
      <tr>
        <td><strong>Cakupan Keahlian</strong></td>
        <td>Bergantung pada spesialisasi satu individu.</td>
        <td>Didukung tim lintas bidang (hardware, jaringan, keamanan data, sistem).</td>
      </tr>
      <tr>
        <td><strong>Keberlanjutan Dokumentasi</strong></td>
        <td>Rentan terputus apabila staf berpindah kerja.</td>
        <td>Terdokumentasi terstandar di bawah badan usaha resmi.</td>
      </tr>
    </tbody>
  </table>
</div>
HTML;
        }

        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Solusi Maintenance &amp; Konsultan IT</div>
  <p><strong>{$title}</strong> — Keberlanjutan operasional bisnis modern sangat bergantung pada kesehatan perangkat komputer, keamanan data, dan kecepatan penanganan saat gangguan terjadi. Panduan dari <strong>{$company}</strong> ini mengulas strategi pemeliharaan terukur bagi pelaku usaha di <strong>{$geo}</strong>.</p>
</div>

<p>Banyak organisasi baru menyadari pentingnya perawatan teknologi ketika operasional terhenti akibat komputer utama rusak, data penting hilang, atau sistem kerja melambat drastis. Melalui panduan <strong>{$focus}</strong> ini, kami menyajikan kerangka pemeliharaan preventif dan manajemen risiko IT yang realistis untuk diterapkan oleh UMKM maupun perusahaan di <strong>{$geo}</strong>.</p>

<h2 id="masalah-operasional-it">1. Dampak Nyata Ketiadaan Manajemen Pemeliharaan IT di Kantor</h2>
<p>Di lapangan, kendala yang paling sering memicu gangguan operasional meliputi:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>Gangguan yang dibiarkan menumpuk tidak hanya memperpendek usia pakai perangkat keras, tetapi juga menciptakan risiko kehilangan data transaksi dan menurunkan kualitas layanan perusahaan kepada pelanggan.</p>

<h2 id="solusi-inti-maintenance">2. {$coreTitle}</h2>
{$coreBody}

<h2 id="keunggulan-sla-ngp">3. Standar Layanan Konsultan &amp; Maintenance IT {$company}</h2>
<ul>
  <li><strong>Kedekatan Lokasi di Ciawi, Bogor:</strong> Memudahkan koordinasi kunjungan on-site untuk area {$geo} dan sekitarnya.</li>
  <li><strong>Laporan Kondisi Perangkat Berkala:</strong> Memberikan visibilitas jelas bagi manajemen terkait kesehatan aset IT dan rekomendasi pencegahan.</li>
  <li><strong>Komitmen Kerahasiaan Data:</strong> Penanganan perangkat dilakukan sesuai prosedur keamanan dan privasi informasi bisnis klien.</li>
  <li><strong>Pilihan Skema Fleksibel:</strong> Tersedia dukungan panggilan insidental maupun kontrak pemeliharaan berkala sesuai skala kantor.</li>
</ul>

<div class="article-highlight-box">
  <div class="article-highlight-title">Konsultasikan Kebutuhan Maintenance IT Kantor Anda</div>
  <p>Pelajari detail layanan di <a href="{$serviceUrl}">Halaman Konsultan IT &amp; Maintenance {$company}</a>, kunjungi kantor kami di <strong>{$address}</strong>, atau hubungi WhatsApp <a href="https://wa.me/62{$wa}?text={$waText}" target="_blank" rel="noopener">{$phone}</a>.</p>
</div>
HTML;
    }

    /**
     * Bab pendalaman strategis & teknis (100% terikat kategori & judul, non-repetitif)
     * agar setiap artikel fallback konsisten mencapai >= 2.500 kata edukatif berkualitas manusia.
     */
    protected function buildDomainDeepDiveChapters(array $topicData, array $kb): string
    {
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $geo = e($topicData['geo_target']);
        $category = $topicData['category'];
        $company = e($kb['company_name']);
        $serviceUrl = $this->resolveServiceUrl($category);

        $domainPack = $this->getDomainDeepDivePack($category, $focus, $geo, $company);

        return <<<HTML
<h2 id="penerapan-per-skala-bisnis">6. Penyesuaian Strategi {$focus} Berdasarkan Skala Usaha di {$geo}</h2>
<p>Setiap organisasi memiliki prioritas, keterbatasan sumber daya, dan tingkat kompleksitas operasional yang berbeda. Menerapkan pendekatan seragam untuk semua skala bisnis sering menyebabkan pemborosan di satu sisi atau kekurangan kapasitas di sisi lain. Berikut pemetaan penerapan <strong>{$focus}</strong> yang proporsional bagi pelaku usaha di wilayah <strong>{$geo}</strong>:</p>

<h3>A. Skala UMKM dan Usaha Jasa Berkembang</h3>
<p>{$domainPack['umkm']}</p>
<p>Pada tahap ini, kunci keberhasilan bukanlah memilih solusi paling mahal, melainkan memastikan fondasi yang dibangun sudah benar sejak awal sehingga mudah dikembangkan ketika volume transaksi meningkat. Dokumentasi sederhana mengenai akun, spesifikasi, dan jadwal evaluasi bulanan akan sangat membantu pemilik usaha menjaga kendali penuh tanpa perlu merekrut tim teknis besar.</p>

<h3>B. Skala Perusahaan Menengah (CV/PT, Klinik, Sekolah &amp; Perhotelan)</h3>
<p>{$domainPack['midsize']}</p>
<p>Untuk organisasi dengan banyak pengguna dan alur persetujuan lintas divisi, konsistensi standar menjadi prioritas utama. Setiap perubahan teknis sebaiknya melalui tahap pengujian singkat, pencatatan riwayat pembaruan, serta pembagian hak akses yang jelas agar tidak bergantung pada satu individu saja.</p>

<h3>C. Skala Pabrik, Kawasan Industri &amp; Perusahaan Multi-Divisi</h3>
<p>{$domainPack['enterprise']}</p>
<p>Di lingkungan dengan tuntutan operasional ketat, keandalan (<em>reliability</em>) dan keamanan data menempati urutan tertinggi. Perencanaan kapasitas jangka menengah untuk 2 hingga 3 tahun ke depan, kesiapan cadangan sistem (<em>redundancy</em>), serta audit berkala memastikan pertumbuhan bisnis tidak terhambat oleh kemacetan infrastruktur.</p>

<h2 id="manajemen-risiko-dan-mitigasi">7. Manajemen Risiko: 6 Kesalahan Umum yang Wajib Dihindari dalam {$focus}</h2>
<p>Berdasarkan pengalaman pendampingan teknis, sebagian besar pembengkakan biaya pada proyek teknologi bukan berasal dari harga komponen awal, melainkan dari biaya perbaikan akibat kesalahan perencanaan di awal. Berikut enam risiko utama terkait <strong>{$focus}</strong> beserta langkah mitigasinya:</p>
<ol>
  <li><strong>{$domainPack['risk_1_title']}:</strong> {$domainPack['risk_1_body']}</li>
  <li><strong>{$domainPack['risk_2_title']}:</strong> {$domainPack['risk_2_body']}</li>
  <li><strong>{$domainPack['risk_3_title']}:</strong> {$domainPack['risk_3_body']}</li>
  <li><strong>{$domainPack['risk_4_title']}:</strong> {$domainPack['risk_4_body']}</li>
  <li><strong>{$domainPack['risk_5_title']}:</strong> {$domainPack['risk_5_body']}</li>
  <li><strong>{$domainPack['risk_6_title']}:</strong> {$domainPack['risk_6_body']}</li>
</ol>

<h2 id="metrik-evaluasi-keberhasilan">8. Cara Mengukur Keberhasilan Implementasi {$focus} Secara Objektif</h2>
<p>Agar investasi teknologi dapat dipertanggungjawabkan kepada pemilik usaha maupun manajemen keuangan, evaluasi tidak boleh hanya mengandalkan perasaan subjektif. Tetapkan indikator kinerja yang dapat diamati dan dicatat secara berkala sejak bulan pertama implementasi:</p>
<ul>
  <li><strong>{$domainPack['kpi_1']}</strong></li>
  <li><strong>{$domainPack['kpi_2']}</strong></li>
  <li><strong>{$domainPack['kpi_3']}</strong></li>
  <li><strong>{$domainPack['kpi_4']}</strong></li>
  <li><strong>{$domainPack['kpi_5']}</strong></li>
</ul>
<p>Dengan mencatat kondisi awal (<em>baseline</em>) sebelum perbaikan dilakukan dan membandingkannya setelah 30, 60, dan 90 hari, perusahaan di {$geo} dapat melihat secara transparan dampak nyata dari investasi <strong>{$focus}</strong> terhadap efisiensi operasional maupun perolehan prospek baru.</p>

<h2 id="panduan-memilih-mitra-profesional">9. Kriteria Objektif Memilih Mitra Layanan {$focus} di {$geo}</h2>
<p>Saat membandingkan beberapa penyedia jasa, jangan hanya melihat penawaran harga terendah di baris akhir. Gunakan lima parameter berikut untuk menilai profesionalisme calon vendor:</p>
<ul>
  <li><strong>Kejelasan Ruang Lingkup &amp; Dokumentasi Penawaran:</strong> Mitra yang baik selalu merinci item pekerjaan, spesifikasi material atau teknologi, jadwal pengerjaan, serta hal-hal yang termasuk dan tidak termasuk dalam biaya.</li>
  <li><strong>Pendekatan Konsultatif, Bukan Sekadar Menjual Paket:</strong> Penyedia layanan profesional akan terlebih dahulu menggali kendala nyata dan tujuan bisnis Anda sebelum merekomendasikan solusi yang paling efisien.</li>
  <li><strong>Transparansi Hak Akses &amp; Garansi:</strong> Pastikan tidak ada klausul yang mengunci aset perusahaan Anda, serta pahami prosedur dukungan teknis apabila terjadi kendala setelah serah terima.</li>
  <li><strong>Kejelasan Identitas &amp; Lokasi Kantor:</strong> Keberadaan kantor fisik yang dapat dikunjungi memberikan rasa aman lebih tinggi untuk kerja sama jangka panjang di area {$geo}.</li>
  <li><strong>Kesiapan Layanan Lanjutan:</strong> Kebutuhan bisnis akan terus berkembang; memilih mitra yang memahami tata kelola sistem secara menyeluruh memudahkan skalabilitas di masa mendatang.</li>
</ul>

<h2 id="persiapan-dan-rencana-90-hari">10. Persiapan Internal &amp; Rencana Evaluasi 30-60-90 Hari Pasca Implementasi</h2>
<p>Keberhasilan proyek <strong>{$focus}</strong> di wilayah <strong>{$geo}</strong> tidak hanya bergantung pada tim pelaksana eksternal, melainkan juga pada kesiapan koordinasi internal perusahaan sejak sebelum proyek dimulai hingga tiga bulan pertama operasional:</p>

<h3>Tahap Persiapan Sebelum Pelaksanaan (Hari ke-0)</h3>
<p>Tunjuk satu penanggung jawab proyek (<em>Person in Charge / PIC</em>) dari pihak perusahaan yang memiliki kewenangan menyetujui jadwal, memberikan akses informasi kebutuhan, serta memverifikasi hasil serah terima. Kumpulkan seluruh kebutuhan prioritas dari masing-masing divisi secara tertulis agar tidak terjadi perubahan ruang lingkup mendadak di tengah pengerjaan. Pastikan juga perusahaan telah menyiapkan alokasi anggaran pendukung yang transparan sesuai skala prioritas yang telah disepakati bersama tim konsultan.</p>

<h3>Evaluasi 30 Hari Pertama: Stabilisasi &amp; Verifikasi Fungsi</h3>
<p>Pada bulan pertama setelah <strong>{$focus}</strong> selesai diterapkan, fokuskan pengawasan pada kestabilan operasional harian. Catat seluruh masukan dari pengguna internal maupun calon pelanggan, verifikasi apakah seluruh fitur atau perangkat bekerja sesuai spesifikasi serah terima, serta pastikan staf terkait telah memahami prosedur penggunaan standar. Apabila ditemukan penyesuaian minor, segera komunikasikan dengan tim teknis mumpung masih dalam masa pendampingan awal.</p>

<h3>Evaluasi 60 Hari Kedua: Optimalisasi Efisiensi &amp; Kinerja</h3>
<p>Memasuki bulan kedua, lakukan perbandingan objektif terhadap kondisi sebelum implementasi (<em>baseline</em>). Evaluasi apakah hambatan lama sudah benar-benar hilang, bagaimana kecepatan respons sistem pada jam sibuk, serta apakah alur kerja antar divisi menjadi lebih ringkas. Pada tahap ini, manajemen juga dapat mulai menyempurnakan materi pendukung, tata kelola akses pengguna, maupun jadwal pemeliharaan rutin agar performa tetap konsisten.</p>

<h3>Evaluasi 90 Hari Ketiga: Pengukuran Dampak Bisnis &amp; Skalabilitas</h3>
<p>Di akhir kuartal pertama, tinjau dampak menyeluruh investasi <strong>{$focus}</strong> terhadap efisiensi waktu kerja, keamanan aset perusahaan, serta pertumbuhan permintaan penawaran atau kelancaran layanan pelanggan. Dokumentasikan seluruh pembelajaran yang diperoleh sebagai dasar perencanaan pengembangan tahap berikutnya—sehingga setiap keputusan teknologi di masa depan selalu berlandaskan data aktual, bukan asumsi semata.</p>

<h3>Standar Dokumentasi &amp; Serah Terima Aset Perusahaan</h3>
<p>Salah satu kebiasaan terbaik yang selalu diterapkan <strong>{$company}</strong> pada setiap proyek <strong>{$focus}</strong> di {$geo} adalah penyusunan dokumen serah terima yang rapi dan mudah dipahami oleh pihak manajemen. Dokumen ini memuat ringkasan spesifikasi akhir, daftar akun atau akses administratif yang menjadi milik penuh perusahaan, panduan operasional singkat untuk staf pengguna harian, jadwal pemeliharaan preventif yang disarankan, serta jalur kontak dukungan teknis resmi apabila dibutuhkan di masa mendatang. Dengan dokumentasi yang tertib, operasional bisnis Anda tetap aman dan terjaga meskipun suatu saat terjadi rotasi staf internal di perusahaan.</p>

<h2 id="audit-kesiapan-dan-tata-kelola">11. Panduan Audit Kesiapan &amp; Tata Kelola Jangka Panjang untuk {$focus}</h2>
<p>Banyak organisasi di {$geo} berhasil menyelesaikan tahap implementasi awal, namun mengalami penurunan kualitas setelah enam hingga dua belas bulan karena tidak memiliki standar tata kelola internal. Untuk memastikan investasi <strong>{$focus}</strong> tetap memberikan manfaat maksimal secara berkelanjutan, manajemen perlu menetapkan kerangka evaluasi lintas aspek yang sederhana namun disiplin.</p>

<h3>A. Pemetaan Kebutuhan Teknis dan Non-Teknis Sebelum Eksekusi</h3>
<p>Sebelum proyek <strong>{$focus}</strong> dimulai, lakukan pertemuan singkat antara pimpinan usaha, perwakilan pengguna harian, dan tim teknis. Catat kendala paling mendesak yang menghambat pekerjaan saat ini, target perbaikan yang ingin dicapai dalam tiga bulan pertama, serta batasan anggaran yang realistis. Semakin jelas rumusan kebutuhan di awal, semakin kecil risiko pekerjaan ulang yang membuang waktu dan biaya. Hindari keputusan impulsif yang hanya mengikuti tren tanpa menilai kesesuaiannya dengan alur kerja perusahaan Anda di {$geo}.</p>

<h3>B. Standar Pengujian Kualitas Sebelum Serah Terima Resmi</h3>
<p>Setiap tahapan pengerjaan wajib melalui proses verifikasi bersama (<em>User Acceptance Verification</em>) sebelum dinyatakan selesai. Jangan ragu meminta simulasi penggunaan nyata pada skenario jam sibuk, pemeriksaan kelengkapan akses administratif, serta pengujian skenario pemulihan jika terjadi kendala. Apabila seluruh hasil uji telah dicatat dalam berita acara serah terima, perusahaan memiliki acuan objektif untuk menilai kinerja sistem maupun mitra pelaksana.</p>

<h3>C. Pelatihan Singkat Pengguna &amp; Kebiasaan Kerja Aman</h3>
<p>Teknologi terbaik sekalipun tidak akan optimal apabila staf yang mengoperasikannya setiap hari tidak memahami prosedur dasar penggunaan dan keamanan. Sediakan sesi orientasi singkat selama satu hingga dua jam bagi tim terkait untuk membahas alur kerja standar, cara melaporkan gangguan dengan informasi yang lengkap, serta larangan dasar yang menjaga stabilitas sistem. Kebiasaan sederhana seperti mengelola kata sandi secara aman, tidak memasang aplikasi tidak resmi, dan rutin memeriksa notifikasi sistem mampu mencegah sebagian besar gangguan operasional harian.</p>

<h3>D. Jadwal Tinjauan Berkala &amp; Skalabilitas Pertumbuhan Bisnis</h3>
<p>Seiring bertambahnya jumlah pelanggan, karyawan, maupun cabang layanan di {$geo}, kapasitas sistem yang dahulu memadai perlahan akan mencapai batasnya. Jadwalkan tinjauan menyeluruh setiap enam bulan sekali untuk mengevaluasi beban penggunaan terkini, efektivitas biaya operasional, serta peluang peningkatan fitur atau kapasitas. Melalui pendekatan proaktif ini, perusahaan Anda selalu siap menangkap peluang pasar baru tanpa terhambat masalah teknis mendadak di saat krusial.</p>

<h3>E. Transparansi Komunikasi dengan Mitra Konsultan IT</h3>
<p>Hubungan kerja sama jangka panjang dengan mitra seperti <strong>{$company}</strong> akan berjalan paling efektif apabila dibangun di atas komunikasi yang terbuka. Sampaikan secara jujur target bisnis, kendala anggaran, maupun rencana ekspansi perusahaan Anda. Dengan memahami konteks bisnis secara utuh, tim konsultan dapat menyusun rekomendasi teknis yang proporsional, hemat biaya, dan benar-benar mendukung pertumbuhan omzet serta efisiensi operasional perusahaan Anda di wilayah {$geo}.</p>

<h3>F. Checklist Keputusan Akhir untuk Manajemen &amp; Pemilik Usaha</h3>
<p>Sebelum menandatangani surat perintah kerja atau melakukan pembayaran uang muka untuk layanan <strong>{$focus}</strong>, pastikan lima hal mendasar berikut sudah terkonfirmasi secara tertulis agar pelaksanaan berjalan mulus tanpa kesalahpahaman:</p>
<ol>
  <li><strong>Kejelasan Hasil Akhir (Deliverables):</strong> Seluruh rincian pekerjaan, spesifikasi teknis, jumlah halaman atau titik perangkat, serta batas waktu pengerjaan tercantum rapi di dalam dokumen penawaran resmi.</li>
  <li><strong>Transparansi Struktur Biaya &amp; Pemeliharaan Lanjutan:</strong> Tidak ada biaya tersembunyi di luar kesepakatan, dan estimasi biaya pemeliharaan atau perpanjangan tahunan sudah dijelaskan terbuka sejak awal diskusi.</li>
  <li><strong>Kepastian Hak Kepemilikan &amp; Akses Penuh:</strong> Seluruh aset digital, dokumentasi konfigurasi, nomor seri perangkat, dan kredensial utama tercatat atas nama perusahaan Anda sebagai pemilik sah.</li>
  <li><strong>Prosedur Dukungan Teknis &amp; Garansi Pasca Serah Terima:</strong> Tersedia saluran komunikasi resmi yang responsif apabila staf Anda memerlukan bantuan operasional atau penyesuaian minor setelah serah terima.</li>
  <li><strong>Kesesuaian dengan Tujuan Bisnis di {$geo}:</strong> Setiap komponen yang dibeli atau dibangun benar-benar menjawab permasalahan operasional utama perusahaan dan mendukung pertumbuhan pelanggan secara nyata.</li>
</ol>
<p>Dengan menjadikan daftar periksa di atas sebagai standar baku perusahaan setiap kali menjalankan inisiatif teknologi, manajemen dapat mengambil keputusan secara objektif, meminimalkan risiko pemborosan anggaran, serta memastikan setiap rupiah yang dikeluarkan untuk <strong>{$focus}</strong> memberikan dampak positif jangka panjang bagi daya saing bisnis Anda.</p>

<h2 id="referensi-standar-kredibel">12. Referensi &amp; Pedoman Standar Industri Terpercaya</h2>
<p>Seluruh prinsip teknis dalam panduan <strong>{$title}</strong> ini disusun dengan mengacu pada dokumentasi resmi dan praktik terbaik industri yang dapat diverifikasi secara terbuka:</p>
<ul>
  <li>{$domainPack['ref_1']}</li>
  <li>{$domainPack['ref_2']}</li>
  <li>{$domainPack['ref_3']}</li>
</ul>

<h2 id="kesimpulan-panduan">13. Kesimpulan &amp; Langkah Selanjutnya</h2>
<p>Keberhasilan penerapan <strong>{$focus}</strong> di wilayah <strong>{$geo}</strong> ditentukan oleh ketepatan perencanaan sejak awal, disiplin penerapan standar teknis, serta pemilihan mitra kerja yang transparan dan bertanggung jawab. Dengan menghindari pendekatan coba-coba dan berpegang pada checklist evaluasi di atas, perusahaan Anda dapat membangun fondasi teknologi yang stabil, aman, dan benar-benar mendorong pertumbuhan bisnis.</p>
<p>Apabila Anda membutuhkan diskusi teknis, audit awal, atau penyusunan estimasi anggaran yang disesuaikan dengan kondisi bisnis Anda saat ini, tim <strong>{$company}</strong> siap membantu secara terbuka melalui halaman <a href="{$serviceUrl}">layanan resmi kami</a> maupun saluran WhatsApp resmi perusahaan. Langkah awal yang tepat hari ini akan menghemat biaya perbaikan di masa depan sekaligus memastikan operasional perusahaan Anda di {$geo} berjalan lebih tenang, cepat, dan siap berkembang menghadapi persaingan pasar digital modern.</p>
HTML;
    }

    protected function getDomainDeepDivePack(string $category, string $focus, string $geo, string $company): array
    {
        return match (KeywordStrategist::resolveDomainKey($category)) {
            'SEO & DIGITAL' => [
                'umkm' => "Untuk UMKM dan usaha jasa lokal di {$geo}, prioritas utama {$focus} adalah membangun fondasi Google Business Profile yang lengkap, merapikan halaman layanan inti agar jelas memuat wilayah cakupan, serta mempublikasikan artikel edukatif yang menjawab pertanyaan paling sering diajukan calon pembeli sebelum transaksi.",
                'midsize' => "Perusahaan menengah dengan beberapa lini layanan perlu menyusun arsitektur topic cluster yang terpisah jelas antar kategori layanan, menautkan artikel pendukung ke halaman konversi utama, serta rutin memantau laporan Google Search Console untuk mencegah halaman saling bersaing pada kata kunci yang sama.",
                'enterprise' => "Bagi perusahaan berskala besar atau multi-cabang, optimasi mencakup tata kelola technical SEO tingkat lanjut, manajemen canonical & crawl budget, sinkronisasi data terstruktur JSON-LD di seluruh templat halaman, serta audit kualitas konten berkala sesuai prinsip E-E-A-T.",
                'risk_1_title' => 'Membidik Kata Kunci Tanpa Melihat Niat Pembeli',
                'risk_1_body' => 'Mengejar volume pencarian besar namun tidak relevan dengan layanan hanya mendatangkan kunjungan singkat tanpa permintaan penawaran. Fokuslah pada kata kunci komersial dan transaksional yang sesuai profil klien Anda.',
                'risk_2_title' => 'Membuat Banyak Halaman dengan Kata Kunci Utama Identik',
                'risk_2_body' => 'Praktik ini memicu keyword cannibalization sehingga mesin pencari bingung menentukan halaman mana yang harus diprioritaskan. Tetapkan satu halaman pilar utama untuk setiap target kata kunci inti.',
                'risk_3_title' => 'Tergiur Janji Peringkat Instan dengan Teknik Spam',
                'risk_3_body' => 'Penggunaan backlink otomatis berkualitas rendah atau teks tersembunyi berisiko menurunkan reputasi domain. Selalu gunakan strategi white-hat yang mematuhi Google Search Essentials.',
                'risk_4_title' => 'Mengabaikan Pengalaman Pengguna Mobile',
                'risk_4_body' => 'Google menerapkan mobile-first indexing; halaman yang lambat, font terlalu kecil, atau tombol sulit diklik di ponsel akan menghambat performa peringkat dan konversi.',
                'risk_5_title' => 'Tidak Memantau Error di Google Search Console',
                'risk_5_body' => 'Kesalahan pengalihan (redirect), halaman 404, atau error Schema Markup yang dibiarkan berbulan-bulan dapat menurunkan visibilitas halaman penting secara diam-diam.',
                'risk_6_title' => 'Konten Tidak Pernah Diperbarui',
                'risk_6_body' => 'Informasi harga, regulasi, dan kebutuhan pasar terus berubah. Lakukan penyegaran berkala pada artikel pilar agar tetap akurat dan relevan.',
                'kpi_1' => 'Pertumbuhan impresi dan klik organik pada Google Search Console untuk kelompok kata kunci layanan prioritas di '.$geo.'.',
                'kpi_2' => 'Persentase halaman penting yang berstatus terindeks bersih tanpa galat kritis pada laporan penyempurnaan dan schema.',
                'kpi_3' => 'Peningkatan rasio klik (CTR) organik seiring penyempurnaan Meta Title (≤ 65 karakter) dan Meta Description (150–160 karakter).',
                'kpi_4' => 'Jumlah interaksi prospek organik yang berasal dari pencarian Google (klik tombol WhatsApp, pengisian formulir penawaran, atau panggilan telepon).',
                'kpi_5' => 'Stabilitas skor Core Web Vitals (LCP, INP, CLS) pada perangkat seluler maupun desktop.',
                'ref_1' => 'Google Search Central — <em>Google Search Essentials &amp; Creating Helpful, Reliable, People-First Content</em> (<a href="https://developers.google.com/search/docs/fundamentals/creating-helpful-content" target="_blank" rel="noopener noreferrer">developers.google.com</a>).',
                'ref_2' => 'Schema.org — <em>Dokumentasi Resmi Structured Data JSON-LD (BlogPosting, FAQPage, LocalBusiness)</em> (<a href="https://schema.org/" target="_blank" rel="noopener noreferrer">schema.org</a>).',
                'ref_3' => 'Google Search Central — <em>Panduan Data Terstruktur &amp; Rich Results</em> (<a href="https://developers.google.com/search/docs/appearance/structured-data/intro-structured-data" target="_blank" rel="noopener noreferrer">developers.google.com</a>).',
            ],
            'INFRASTRUKTUR IT' => [
                'umkm' => "Untuk kantor skala kecil atau ruko di {$geo} dengan 5–15 perangkat, fokus utama {$focus} adalah menggunakan satu router bisnis yang andal (seperti Mikrotik), menarik kabel Cat6 rapi ke komputer kasir/admin utama, serta menempatkan Access Point bisnis di titik strategis agar koneksi Wi-Fi tidak berebut kapasitas.",
                'midsize' => "Kantor menengah dengan 20–60 pengguna memerlukan switch Gigabit terkelola (managed switch), pemisahan VLAN antara jaringan operasional dan Wi-Fi tamu, manajemen bandwidth (QoS) per divisi, serta rack wallmount rapi lengkap dengan patch panel dan UPS.",
                'enterprise' => "Lingkungan pabrik dan gedung bertingkat membutuhkan backbone Fiber Optic antar area, jalur conduit pelindung fisik yang kuat, redundansi jalur internet (dual ISP failover), segmentasi keamanan jaringan ketat, serta dokumentasi diagram topologi terstandar.",
                'risk_1_title' => 'Memakai Kabel CCA Murah Alih-alih Tembaga Murni',
                'risk_1_body' => 'Kabel aluminium lapis tembaga (CCA) memiliki hambatan listrik lebih tinggi, mudah rapuh saat ditarik, dan sering gagal menjaga kecepatan Gigabit pada jarak menengah.',
                'risk_2_title' => 'Menyambung Switch Mini Secara Berantai (Daisy-Chaining)',
                'risk_2_body' => 'Topologi bercabang tanpa perencanaan menciptakan titik kegagalan berantai (single point of failure) dan menyulitkan pelacakan saat terjadi looping jaringan.',
                'risk_3_title' => 'Meletakkan Kabel LAN Berhimpitan dengan Kabel Listrik Arus Kuat',
                'risk_3_body' => 'Induksi elektromagnetik dari jalur listrik tegangan tinggi dapat menurunkan kualitas sinyal data dan memicu paket hilang (packet loss).',
                'risk_4_title' => 'Mengandalkan Router Bawaan ISP untuk Beban Kantor',
                'risk_4_body' => 'Perangkat standar rumahan memiliki kapasitas tabel koneksi terbatas sehingga mudah panas dan hang saat dipakai puluhan perangkat secara bersamaan.',
                'risk_5_title' => 'Ketiadaan Pelabelan Nomor Port &amp; Dokumentasi',
                'risk_5_body' => 'Tanpa label permanen di kedua ujung kabel, setiap perbaikan titik jaringan di masa depan akan memakan waktu jauh lebih lama dan berisiko salah cabut.',
                'risk_6_title' => 'Mengabaikan Proteksi Daya UPS pada Rack Jaringan',
                'risk_6_body' => 'Fluktuasi tegangan listrik dapat merusak adaptor switch dan menyebabkan konfigurasi perangkat aktif terganggu saat pemadaman mendadak.',
                'kpi_1' => 'Stabilitas latensi jaringan lokal dan internet tanpa lonjakan Request Time Out (RTO) pada jam operasional sibuk.',
                'kpi_2' => 'Seluruh titik kabel lulus uji kontinuitas dan urutan pin (TIA/EIA-568B) menggunakan alat LAN tester.',
                'kpi_3' => 'Pemerataan throughput bandwidth antar divisi sesuai kebijakan QoS sehingga rapat video dan aplikasi kerja tetap lancar.',
                'kpi_4' => 'Ketersediaan dokumentasi peta port, label fisik permanen, dan backup file konfigurasi router.',
                'kpi_5' => 'Penurunan drastis frekuensi keluhan jaringan terputus dari staf operasional setiap bulannya.',
                'ref_1' => 'IEEE 802.3 — <em>Standar Internasional Protokol Ethernet &amp; Kabel Terstruktur</em> (<a href="https://standards.ieee.org/" target="_blank" rel="noopener noreferrer">standards.ieee.org</a>).',
                'ref_2' => 'TIA/EIA-568 — <em>Commercial Building Telecommunications Cabling Standard</em> untuk instalasi kabel UTP Cat6 dan terminasi RJ45.',
                'ref_3' => 'Dokumentasi Teknis MikroTik RouterOS — <em>Bandwidth Management (Queue) &amp; VLAN Best Practices</em> (<a href="https://help.mikrotik.com/" target="_blank" rel="noopener noreferrer">help.mikrotik.com</a>).',
            ],
            'HARDWARE PC' => [
                'umkm' => "Untuk UMKM dan kantor kecil di {$geo}, fokus {$focus} adalah memastikan setiap unit menggunakan SSD NVMe dan kapasitas RAM yang cukup agar staf admin dapat bekerja cepat tanpa harus membeli komponen kelas gaming yang tidak relevan dengan pekerjaan kantor.",
                'midsize' => "Perusahaan menengah sebaiknya menerapkan standardisasi spesifikasi per kelompok jabatan (Admin, Akuntansi, Desain) agar pengadaan suku cadang, instalasi aplikasi, dan pemeliharaan berkala menjadi jauh lebih mudah dan seragam.",
                'enterprise' => "Organisasi berskala besar perlu melengkapi pengadaan workstation dengan penyimpanan terpusat (Server/NAS berkonfigurasi RAID), perlindungan UPS yang memadai, serta pencatatan nomor seri aset untuk memudahkan audit garansi dan siklus peremajaan perangkat.",
                'risk_1_title' => 'Membeli Komputer Berdasarkan Harga Termurah Tanpa Cek Keaslian Garansi',
                'risk_1_body' => 'Unit dengan komponen rekondisi sering tidak memiliki garansi distributor resmi sehingga perusahaan menanggung biaya penuh ketika rusak dalam beberapa bulan.',
                'risk_2_title' => 'Menghemat Secara Berlebihan pada Power Supply (PSU)',
                'risk_2_body' => 'PSU berkualitas rendah tidak stabil menyuplai tegangan dan berisiko merusak motherboard, prosesor, hingga media penyimpanan data saat terjadi lonjakan listrik.',
                'risk_3_title' => 'Masih Menggunakan Harddisk Mekanis Sebagai Drive Sistem Utama',
                'risk_3_body' => 'Sistem operasi modern membutuhkan kecepatan baca-tulis SSD agar booting dan pembukaan dokumen tidak menyita waktu kerja karyawan.',
                'risk_4_title' => 'Menyamaratakan Spesifikasi Divisi Desain dan Divisi Admin',
                'risk_4_body' => 'Tanpa pemetaan beban kerja, divisi desain akan terkendala lag sementara divisi admin membayar fitur grafis yang tidak pernah terpakai.',
                'risk_5_title' => 'Mengabaikan Perangkat UPS Pelindung Daya',
                'risk_5_body' => 'Pemadaman listrik mendadak saat komputer memproses data pembukuan berisiko menyebabkan file korup dan memperpendek umur SSD/HDD.',
                'risk_6_title' => 'Tidak Melakukan Uji Stres (Burn-in Test) Sebelum Serah Terima',
                'risk_6_body' => 'Cacat bawaan pabrik pada memori atau pendingin jauh lebih mudah dideteksi melalui pengujian awal sebelum unit dipakai untuk pekerjaan harian.',
                'kpi_1' => '100% unit terverifikasi baru melalui pengecekan serial number, kartu garansi distributor resmi, dan status kesehatan SMART media penyimpanan.',
                'kpi_2' => 'Kesesuaian performa aktual terhadap aplikasi kerja utama masing-masing divisi tanpa hambatan memori atau penyimpanan.',
                'kpi_3' => 'Stabilitas suhu operasional dan kestabilan daya selama uji fungsi awal sebelum unit diserahkan.',
                'kpi_4' => 'Efisiensi total biaya kepemilikan (Total Cost of Ownership) melalui minimnya tingkat kerusakan komponen pada tahun pertama hingga ketiga.',
                'kpi_5' => 'Kelengkapan dokumen serah terima, inventaris nomor seri aset, dan kejelasan prosedur klaim garansi bersama '.$company.'.',
                'ref_1' => 'SNIA (Storage Networking Industry Association) — <em>Panduan Konfigurasi RAID &amp; Redundansi Penyimpanan Data</em> (<a href="https://www.snia.org/" target="_blank" rel="noopener noreferrer">snia.org</a>).',
                'ref_2' => 'NIST Computer Security Resource Center — <em>Pedoman Perlindungan Aset Perangkat Keras &amp; Ketersediaan Sistem</em> (<a href="https://csrc.nist.gov/" target="_blank" rel="noopener noreferrer">csrc.nist.gov</a>).',
                'ref_3' => 'Dokumentasi Resmi Distributor &amp; Pabrikan Perangkat Keras mengenai standar efisiensi PSU (80 PLUS) dan verifikasi garansi resmi.',
            ],
            'KONSULTAN IT' => [
                'umkm' => "Untuk UMKM di {$geo} yang belum memiliki staf IT tetap, skema {$focus} secara berkala atau panggilan terencana memungkinkan pemilik usaha menjaga kesehatan komputer kasir, backup pembukuan, dan keamanan email bisnis tanpa beban gaji bulanan tetap.",
                'midsize' => "Perusahaan menengah dengan puluhan komputer membutuhkan kontrak SLA Maintenance bulanan agar inspeksi preventif, pembaruan patch keamanan, manajemen antivirus, dan verifikasi backup berjalan disiplin setiap bulan.",
                'enterprise' => "Organisasi besar memerlukan tata kelola aset IT menyeluruh, prosedur tanggap insiden (incident response), audit hak akses berkala, serta pengujian pemulihan backup (disaster recovery drill) untuk menjamin kontinuitas bisnis.",
                'risk_1_title' => 'Hanya Memanggil Teknisi Ketika Sistem Sudah Mati Total',
                'risk_1_body' => 'Perawatan reaktif selalu memicu biaya darurat lebih tinggi dan menghentikan produktivitas staf dibandingkan inspeksi preventif berkala.',
                'risk_2_title' => 'Menyimpan Backup di Komputer atau Harddisk yang Terhubung Terus-Menerus',
                'risk_2_body' => 'Jika terjadi serangan ransomware, salinan backup yang terhubung permanen ikut terenkripsi. Terapkan isolasi backup sesuai prinsip 3-2-1.',
                'risk_3_title' => 'Menggunakan Software Tanpa Lisensi Resmi',
                'risk_3_body' => 'Aplikasi tidak resmi dan activator bajakan merupakan jalur masuk paling umum bagi malware pencuri kredensial dan ransomware.',
                'risk_4_title' => 'Tidak Pernah Menguji File Backup',
                'risk_4_body' => 'Backup yang tidak pernah diuji pemulihannya berisiko gagal dibuka justru pada saat paling dibutuhkan.',
                'risk_5_title' => 'Menunda Pembaruan Keamanan Sistem Operasi',
                'risk_5_body' => 'Celah keamanan lama yang tidak ditambal menjadi sasaran empuk serangan otomatis di jaringan internet.',
                'risk_6_title' => 'Tidak Memiliki Dokumentasi Aset &amp; Konfigurasi IT',
                'risk_6_body' => 'Ketiadaan inventaris perangkat dan catatan konfigurasi memperlambat penanganan insiden ketika terjadi pergantian staf.',
                'kpi_1' => 'Penurunan jumlah insiden gangguan perangkat keras dan sistem kerja per kuartal.',
                'kpi_2' => 'Kecepatan waktu respons (response time) dan waktu penyelesaian (resolution time) sesuai kesepakatan SLA.',
                'kpi_3' => 'Tingkat keberhasilan jadwal backup otomatis dan kesiapan pemulihan data saat diuji berkala.',
                'kpi_4' => 'Kepatuhan pembaruan patch keamanan sistem operasi dan proteksi endpoint di seluruh komputer kantor.',
                'kpi_5' => 'Kelengkapan laporan pemeliharaan berkala dan pemutakhiran daftar inventaris aset IT.',
                'ref_1' => 'CISA (Cybersecurity &amp; Infrastructure Security Agency) — <em>Panduan Pencegahan &amp; Pemulihan Ransomware serta Backup 3-2-1</em> (<a href="https://www.cisa.gov/stopransomware" target="_blank" rel="noopener noreferrer">cisa.gov</a>).',
                'ref_2' => 'NIST Cybersecurity Framework — <em>Standar Manajemen Risiko &amp; Kontinuitas Sistem Informasi</em> (<a href="https://www.nist.gov/cyberframework" target="_blank" rel="noopener noreferrer">nist.gov</a>).',
                'ref_3' => 'BSSN (Badan Siber dan Sandi Negara) — <em>Pedoman Umum Keamanan Siber untuk Organisasi di Indonesia</em> (<a href="https://www.bssn.go.id/" target="_blank" rel="noopener noreferrer">bssn.go.id</a>).',
            ],
            default => [
                'umkm' => "Untuk UMKM dan usaha jasa di {$geo}, strategi {$focus} terbaik adalah memulai dari halaman profil atau landing page yang ringan, jelas menampilkan keunggulan layanan, mudah diakses dari ponsel, dan langsung terhubung ke tombol WhatsApp resmi agar setiap pengunjung potensial dapat segera berkonsultasi.",
                'midsize' => "Perusahaan menengah seperti CV/PT, klinik, sekolah, dan penginapan membutuhkan website multi-halaman dengan struktur kategori layanan rapi, halaman portofolio nyata, integrasi peta lokasi, serta panel admin yang memudahkan staf memperbarui artikel dan informasi promo secara mandiri.",
                'enterprise' => "Untuk pabrik, perusahaan B2B, dan organisasi berskala besar, pengembangan diarahkan pada arsitektur kustom seperti Laravel yang mengutamakan keamanan data, integrasi formulir RFQ, katalog terstruktur, serta kesiapan menampung lonjakan trafik tinggi tanpa penurunan performa.",
                'risk_1_title' => 'Memilih Jasa Website Hanya Berdasarkan Harga Paling Murah Tanpa Cek Kualitas Server',
                'risk_1_body' => 'Hosting yang terlalu padat membuat website lambat dibuka dan sering gagal diakses pada jam sibuk, sehingga calon pembeli langsung beralih ke kompetitor.',
                'risk_2_title' => 'Menggunakan Tema atau Plugin Bajakan',
                'risk_2_body' => 'Komponen tidak resmi sering membawa celah keamanan yang menyebabkan website disusupi halaman spam dan merusak kepercayaan pelanggan.',
                'risk_3_title' => 'Tidak Memperhatikan Tampilan pada Layar Ponsel (Mobile UX)',
                'risk_3_body' => 'Mengingat mayoritas calon pelanggan mengakses dari smartphone, tata letak yang berantakan di layar kecil langsung menurunkan rasio konsultasi.',
                'risk_4_title' => 'Mengabaikan Struktur SEO Dasar Saat Peluncuran',
                'risk_4_body' => 'Website yang diluncurkan tanpa Meta Title, Meta Description, Sitemap XML, dan pendaftaran Google Search Console akan sangat lambat ditemukan di pencarian organik.',
                'risk_5_title' => 'Akses Domain &amp; Hosting Tidak Transparan',
                'risk_5_body' => 'Pastikan bisnis Anda memiliki kejelasan kepemilikan domain dan prosedur perpanjangan tahunan agar aset digital tidak hilang ketika kerja sama berakhir.',
                'risk_6_title' => 'Tidak Ada Rencana Pemeliharaan &amp; Pembaruan Konten',
                'risk_6_body' => 'Website yang dibiarkan tanpa backup dan tanpa pembaruan informasi produk akan tertinggal dari kompetitor yang aktif memperbarui halamannya.',
                'kpi_1' => 'Kecepatan muat halaman dan kestabilan Core Web Vitals (LCP, INP, CLS) saat diuji pada perangkat seluler maupun desktop.',
                'kpi_2' => 'Keterindeksan halaman utama dan halaman layanan secara bersih pada Google Search Console tanpa galat teknis.',
                'kpi_3' => 'Jumlah interaksi prospek nyata seperti klik tombol WhatsApp, pengiriman formulir kontak, atau permintaan penawaran.',
                'kpi_4' => 'Kestabilan akses website (uptime) serta keberhasilan jadwal backup berkala tanpa kendala keamanan.',
                'kpi_5' => 'Kemudahan tim internal dalam memperbarui konten, layanan, maupun artikel edukasi melalui dashboard admin.',
                'ref_1' => 'Google Search Central — <em>Panduan Core Web Vitals &amp; Pengalaman Halaman</em> (<a href="https://developers.google.com/search/docs/appearance/core-web-vitals" target="_blank" rel="noopener noreferrer">developers.google.com</a>).',
                'ref_2' => 'World Wide Web Consortium (W3C) — <em>Standar HTML Semantik, Aksesibilitas &amp; Web Performance</em> (<a href="https://www.w3.org/" target="_blank" rel="noopener noreferrer">w3.org</a>).',
                'ref_3' => 'Dokumentasi Resmi Laravel — <em>Security Best Practices (CSRF, XSS, &amp; SQL Injection Protection)</em> (<a href="https://laravel.com/docs" target="_blank" rel="noopener noreferrer">laravel.com/docs</a>).',
            ],
        };
    }
}
