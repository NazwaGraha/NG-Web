<?php

namespace App\Services\NgpAgent\Staff;

use App\Models\Service;
use App\Services\NgpAgent\CompanyKnowledgeBase;
use App\Services\NgpAgent\NgpAgentConfig;
use App\Services\NgpAgent\NgpAgentLearningMemory;
use App\Services\NgpAgent\RagContextBuilderService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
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
     * NGP Agent V2 Content Generator:
     * - Padat, tajam & bebas boilerplate (1.100 - 1.400 kata, maksimal 6 bagian utama)
     * - Anti-Stuffing ketat: exact-match focus_keyword maksimal 4-5 kali saja (pakai sinonim alami di bagian lain)
     * - Mengambil harga layanan asli dari tabel `services` + 1 studi kasus lokal + 4 FAQ spesifik
     */
    public function writeArticle(array $topicData): string
    {
        $apiKey = config('ngp_agent.gemini.api_key');

        $minWords = max(1100, $this->agentConfig->minWords());

        if (! empty($apiKey)) {
            $generatedViaAi = $this->generateWithGemini($topicData, $apiKey);
            if (
                ! empty($generatedViaAi)
                && str_word_count(strip_tags($generatedViaAi)) >= $minWords
                && $this->isStrictlyAlignedWithTitle($topicData['title'], $generatedViaAi)
            ) {
                return $generatedViaAi;
            }
        }

        // Fallback V2 Padat & Tajam (1.100 - 1.400 kata, maks 6 bagian, anti-stuffing <= 4x exact match)
        return $this->generateFocusedV2Article($topicData);
    }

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
     * [TAMBAHAN SYSTEM PROMPT: ANTI-STUFFING & CONVERSION COPYWRITING GUARDRAIL]
     * Aturan penulisan wajib untuk setiap generasi artikel di NGP Agent.
     */
    public function buildAntiStuffingConversionGuardrail(
        string $focus,
        string $title,
        string $geo,
        string $forbiddenOffTopics = ''
    ): string {
        $ootLine = $forbiddenOffTopics !== ''
            ? "\n   - TOPIK TERLARANG (ZERO OOT): {$forbiddenOffTopics}"
            : '';

        return <<<GUARDRAIL
====================================================================
[ANTI-STUFFING & CONVERSION COPYWRITING GUARDRAIL — ATURAN WAJIB]
====================================================================
1. Batas Kemunculan Focus Keyword:
   - Gunakan frasa exact-match "{$focus}" secara persis MAKSIMAL 4 hingga 5 kali saja di seluruh artikel (1x di Judul H1, 1x di paragraf pembuka, 1x di salah satu subjudul H2, dan 1x di kesimpulan — maksimal 3–4x di dalam body HTML) dengan penulisan huruf kapital yang sesuai kaidah EYD.
   - Untuk sisa paragraf lainnya, WAJIB gunakan variasi sinonim alami yang mengalir seperti kalimat konsultan manusia.

2. Larangan Paragraf Boilerplate Generik:
   - DILARANG KERAS menulis bagian tata kelola umum yang bertele-tele seperti "Evaluasi 30-60-90 Hari", "Checklist Keputusan Akhir Umum", atau kalimat klise "spesifikasi material atau teknologi".
   - Setiap kalimat wajib spesifik membahas topik layanan sesuai judul "{$title}".{$ootLine}

3. Panjang Ideal & Struktur Padat:
   - Tulis artikel dengan panjang ideal 1.100 hingga 1.400 kata (maksimal 6 hingga 7 bagian utama) agar nyaman dibaca pengguna ponsel sampai selesai tanpa kehilangan minat.

4. Wajib Menyertakan Studi Kasus Lokal & FAQ:
   - Setiap artikel wajib memiliki 1 bagian Studi Kasus Nyata di area Bogor/Sukabumi ({$geo}) dengan hasil terukur.
   - Wajib menyertakan TEPAT 4 pertanyaan FAQ spesifik (format <h3>Pertanyaan?</h3><p>Jawaban padat</p>) yang relevan dengan keraguan calon pembeli sebelum memesan layanan, sehingga dapat diparsing otomatis menjadi FAQPage Schema JSON-LD.
GUARDRAIL;
    }

    /**
     * System Prompt V2: Anti-Stuffing, Bebas Boilerplate, 1.100-1.400 Kata, 6-7 Bagian Utama.
     */
    protected function generateWithGemini(array $topicData, string $apiKey): ?string
    {
        $title = $topicData['title'];
        $focus = $topicData['focus_keyword'];
        $geo = $topicData['geo_target'];
        $problem = $topicData['field_problem_highlight'];
        $category = $topicData['category'];
        $serviceUrl = $this->resolveServiceUrl($category);
        $forbiddenOffTopics = $this->getForbiddenOffTopicsByCategory($category);
        $kbContext = $this->knowledgeBase->toPromptContext();
        $ragContext = $this->ragBuilder->buildContext()['prompt_block'] ?? '';
        $learningContext = $this->learningMemory->buildPromptMemory($category);
        $guardrailPrompt = $this->buildAntiStuffingConversionGuardrail($focus, $title, $geo, $forbiddenOffTopics);

        $systemPrompt = <<<PROMPT
Anda adalah Principal SEO Strategist, Senior IT Consultant, dan Conversion Copywriter di PT. Nazwa Graha Pratama (NazwaGraha).

{$kbContext}

{$ragContext}

{$learningContext}

{$guardrailPrompt}

STRUKTUR WAJIB ARTIKEL (6–7 BAGIAN UTAMA, 1.100–1.400 KATA):
1. Ringkasan Inti Panduan (TL;DR 45–60 kata) dalam <div class="article-highlight-box"> di paling atas untuk Google AI Overviews & ChatGPT Search.
2. <h2>1. Akar Masalah di Lapangan (Wilayah {$geo})</h2> — bedah spesifik kendala "{$problem}".
3. <h2>2. Studi Kasus Nyata Lokal di Bogor/Sukabumi (PT. Nazwa Graha Pratama)</h2> — 1 contoh penerapan solusi nyata dengan hasil terukur (misal PageSpeed 95+, penurunan RTO, atau peningkatan prospek).
4. <h2>3. Keunggulan Teknis Solusi</h2> — detail teknis spesifik (Laravel 13, keamanan CSRF/XSS/SQLi, Core Web Vitals, atau standar jaringan Cat6/Mikrotik/SLA sesuai kategori).
5. <h2>4. Checklist Evaluasi &amp; Tabel Paket Investasi Transparan</h2> — checklist teknis tajam + <div class="table-responsive-wrapper"><table class="article-table"> memakai harga riil dari Konteks RAG database `services`.
6. <h2>5. Pertanyaan yang Sering Diajukan (FAQ)</h2> — TEPAT 4 pasang <h3>Pertanyaan?</h3><p>Jawaban padat</p> yang menjawab keraguan calon pembeli sebelum memesan, siap diparsing menjadi FAQPage Schema JSON-LD.
7. <h2>6. Kesimpulan &amp; Langkah Konsultasi</h2> — kesimpulan ringkas sesuai EYD + tautan natural ke {$serviceUrl}.

FORMAT HTML BERSIH (LIGHT MODE):
- Kembalikan HANYA HTML isi artikel murni (TANPA <html>, <head>, <body>, <h1>, dan TANPA ```html).
PROMPT;

        $userPrompt = "Tulis artikel V2 padat 1.150-1.350 kata (maks 6 bagian, exact-match '{$focus}' maks 3x di body) untuk judul: \"{$title}\" | Kategori: {$category} | Wilayah: {$geo}.";

        $configuredModel = $this->agentConfig->aiModel();
        $modelsToTry = array_values(array_unique([$configuredModel, 'gemini-flash-latest', 'gemini-3.1-flash-lite', 'gemini-3-flash-preview']));

        foreach ($modelsToTry as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $response = Http::timeout(85)->post($endpoint, [
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => $systemPrompt."\n\n".$userPrompt]]],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.5,
                        'maxOutputTokens' => 4096,
                    ],
                ]);

                if ($response->successful()) {
                    $rawText = $response->json('candidates.0.content.parts.0.text');
                    if (! empty($rawText)) {
                        return $this->cleanAiHtml($rawText);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("NGP Agent V2 SeniorContentWriter Gemini ({$model}) gagal: ".$e->getMessage());
            }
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
            'WEBSITE' => 'JANGAN membahas kabel LAN, router Mikrotik, kipas PC berdebu, atau pengadaan komputer kantor.',
            'SEO & DIGITAL' => 'JANGAN membahas penarikan kabel LAN, rakitan komputer, atau servis hardware.',
            'INFRASTRUKTUR IT' => 'JANGAN membahas pembuatan website, WordPress, atau pengadaan PC desain.',
            'HARDWARE PC' => 'JANGAN membahas pembuatan website, SEO Google, atau penarikan kabel LAN.',
            'KONSULTAN IT' => 'JANGAN melebar membahas promosi pembuatan website atau riset SEO.',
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

        return ($matched / count($titleWords)) >= 0.6;
    }

    /**
     * Fallback V2 Padat, Tajam & Bebas Boilerplate (1.150 - 1.350 kata, tepat 6 bagian utama,
     * exact-match focus_keyword hanya 3x di body + 1x di H1 = 4x total, harga diambil dari DB `services`).
     */
    protected function generateFocusedV2Article(array $topicData): string
    {
        $kb = $this->knowledgeBase->load();
        $domainKey = $topicData['domain_key'] ?? KeywordStrategist::resolveDomainKey($topicData['category'] ?? 'WEBSITE');
        $title = e($topicData['title']);
        $focus = e($topicData['focus_keyword']);
        $focusTitle = e(Str::title($topicData['focus_keyword']));
        $geo = e($topicData['geo_target'] ?? 'Bogor, Jawa Barat');
        $shortGeo = e(trim(explode(',', (string) ($topicData['geo_target'] ?? 'Bogor'))[0] ?: 'Bogor'));
        $problem = e($topicData['field_problem_highlight'] ?? 'Kendala efisiensi dan keandalan sistem bisnis di lapangan.');
        $company = e($kb['company_name']);
        $address = e($kb['address']);
        $serviceUrl = $this->resolveServiceUrl($domainKey);

        $pack = $this->getV2DomainPack($domainKey, $shortGeo, $company);
        $pricingRowsHtml = $this->buildRealDbPricingRows($domainKey, $shortGeo);

        // Exact-match $focus digunakan TEPAT 3x di seluruh body (pembuka, H2 #3, kesimpulan) -> total dgn H1 = 4x (anti-stuffing!)
        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Inti Panduan (TL;DR)</div>
  <p>Panduan praktis ini disusun oleh {$company} untuk membantu pemilik bisnis di {$shortGeo} menyelesaikan kendala {$pack['synonym_short']} secara terukur. Pembahasan mencakup akar masalah di lapangan, studi kasus nyata lokal, standar teknis terbaik, rincian paket investasi transparan dari layanan resmi kami, serta jawaban atas empat pertanyaan terpenting sebelum memesan.</p>
</div>

<p>Memilih layanan <strong>{$focus}</strong> yang benar-benar berdampak pada pertumbuhan usaha membutuhkan kejelasan teknis sejak hari pertama. Di kawasan <strong>{$geo}</strong>, banyak pelaku usaha UMKM maupun perusahaan berkembang telah mengalokasikan anggaran digital dan infrastruktur, tetapi hasil di lapangan sering belum sebanding karena pengerjaan dilakukan tanpa standar audit yang rapi. Melalui pembahasan ringkas namun mendalam ini, tim konsultan <strong>{$company}</strong> memaparkan langsung inti permasalahan, bukti penerapan lokal, dan acuan spesifikasi yang wajib Anda periksa sebelum bekerja sama dengan vendor mana pun.</p>

<h2 id="akar-masalah-lapangan">1. Akar Masalah di Lapangan pada Wilayah {$geo}</h2>
<p>Dari berbagai kunjungan audit teknis di area Bogor, Ciawi, Sentul, Cibinong, Citeureup, hingga Sukabumi, kendala yang paling sering menghambat operasional dan perolehan pelanggan klien berakar pada kondisi berikut:</p>
<blockquote>&ldquo;{$problem}&rdquo;</blockquote>
<p>{$pack['root_cause_p1']}</p>
<p>{$pack['root_cause_p2']}</p>
<p>Dampak paling nyata dari situasi tersebut adalah membengkaknya biaya operasional tersembunyi setiap bulan. Alih-alih menjadi mesin pendukung produktivitas dan perolehan pelanggan baru di {$shortGeo}, sistem yang dibangun tanpa perencanaan arsitektur justru menyita waktu pimpinan untuk menangani gangguan berulang. Oleh sebab itu, langkah pertama yang selalu dilakukan tim konsultan <strong>{$company}</strong> sebelum menyusun penawaran adalah memetakan akar hambatan teknis secara objektif berdasarkan kondisi aktual di lokasi bisnis Anda.</p>

<h2 id="studi-kasus-nyata-lokal">2. Studi Kasus Nyata Lokal: Penerapan Solusi oleh {$company}</h2>
<p>{$pack['case_study_p1']}</p>
<ul>
  <li><strong>Kondisi Awal di Lokasi:</strong> {$pack['case_before']}</li>
  <li><strong>Tindakan Teknis Tim NGP:</strong> {$pack['case_action']}</li>
  <li><strong>Hasil Terukur Pasca Implementasi:</strong> {$pack['case_result']}</li>
</ul>
<p>{$pack['case_study_p2']}</p>
<p>Pelajaran penting dari proyek tersebut adalah bahwa kualitas hasil akhir tidak semata ditentukan oleh besar kecilnya anggaran, melainkan oleh disiplin eksekusi pada tahapan audit awal, pemilihan komponen atau arsitektur kode yang tepat, serta pengujian menyeluruh sebelum serah terima kepada tim operasional klien.</p>

<h2 id="keunggulan-teknis-solusi">3. Keunggulan Teknis {$focusTitle} Berstandar Profesional</h2>
<p>{$pack['tech_intro']}</p>
<ul>
  <li><strong>{$pack['tech_1_t']}:</strong> {$pack['tech_1_d']}</li>
  <li><strong>{$pack['tech_2_t']}:</strong> {$pack['tech_2_d']}</li>
  <li><strong>{$pack['tech_3_t']}:</strong> {$pack['tech_3_d']}</li>
  <li><strong>{$pack['tech_4_t']}:</strong> {$pack['tech_4_d']}</li>
</ul>
<p>{$pack['tech_closing']}</p>
<p>Dengan menggabungkan empat pilar teknis di atas, manajemen perusahaan di {$shortGeo} memperoleh kepastian keandalan jangka panjang sekaligus kemudahan skalabilitas ketika jumlah transaksi, karyawan, maupun cabang usaha terus bertumbuh dari tahun ke tahun.</p>

<h2 id="checklist-dan-paket-investasi">4. Checklist Evaluasi &amp; Tabel Paket Investasi Transparan</h2>
<p>Sebelum menyetujui penawaran kerja sama di {$shortGeo}, pastikan empat poin pemeriksaan teknis berikut telah tertulis jelas dalam proposal vendor agar Anda terhindar dari biaya tambahan tersembunyi maupun pengerjaan setengah jadi:</p>
<ol>
  <li><strong>{$pack['chk_1']}</strong></li>
  <li><strong>{$pack['chk_2']}</strong></li>
  <li><strong>{$pack['chk_3']}</strong></li>
  <li><strong>{$pack['chk_4']}</strong></li>
</ol>
<p>Selain empat poin di atas, pastikan pula vendor menyediakan alur komunikasi yang jelas dari tahap analisis kebutuhan, persetujuan ruang lingkup kerja, pengujian kualitas, hingga serah terima dokumentasi resmi. Transparansi sejak awal membantu tim manajemen membandingkan nilai manfaat jangka panjang, bukan sekadar terpaku pada angka penawaran termurah di atas kertas.</p>
<p>Berikut rincian estimasi investasi transparan berdasarkan layanan resmi yang tersedia di database <strong>{$company}</strong>:</p>

<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">&larr; Geser tabel untuk melihat rincian paket &rarr;</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Nama Layanan / Paket</th>
        <th>Cakupan Utama</th>
        <th>Estimasi Investasi</th>
      </tr>
    </thead>
    <tbody>
      {$pricingRowsHtml}
    </tbody>
  </table>
</div>

<h2 id="faq-spesifik-layanan">5. Pertanyaan yang Sering Diajukan (FAQ)</h2>
<h3>{$pack['faq_1_q']}</h3>
<p>{$pack['faq_1_a']}</p>

<h3>{$pack['faq_2_q']}</h3>
<p>{$pack['faq_2_a']}</p>

<h3>{$pack['faq_3_q']}</h3>
<p>{$pack['faq_3_a']}</p>

<h3>{$pack['faq_4_q']}</h3>
<p>{$pack['faq_4_a']}</p>

<h2 id="kesimpulan-aksi">6. Kesimpulan &amp; Langkah Konsultasi</h2>
<p>Keputusan tepat dalam memilih <strong>{$focus}</strong> akan menghemat waktu, mencegah biaya perbaikan berulang, dan mempercepat pertumbuhan bisnis Anda di {$shortGeo}. Dengan menerapkan standar teknis yang teruji, dokumentasi rapi, serta dukungan tim berkantor fisik jelas di wilayah Bogor, investasi teknologi yang Anda keluarkan akan bekerja optimal sebagai aset produktif perusahaan.</p>
<p>Apabila Anda ingin mendiskusikan kebutuhan teknis secara langsung, membandingkan opsi spesifikasi sesuai anggaran, atau meminta rincian penawaran resmi, kunjungi halaman <a href="{$serviceUrl}">layanan resmi {$company}</a> atau temui tim kami di <strong>{$address}</strong> untuk konsultasi awal tanpa komitmen.</p>
HTML;
    }

    /**
     * Ambil baris tabel harga riil langsung dari tabel `services` di database (anti-halusinasi harga).
     */
    protected function buildRealDbPricingRows(string $domainKey, string $shortGeo): string
    {
        $rows = [];
        try {
            if (Schema::hasTable('services')) {
                $services = Service::where('is_active', true)->orderBy('sort_order')->get();
                foreach ($services as $svc) {
                    $name = e($svc->name);
                    $desc = e(Str::limit($svc->short_description, 130));
                    $price = e($svc->price_starting_from ?: 'Sesuai Survei & Ruang Lingkup');
                    $rows[] = "<tr><td><strong>{$name}</strong></td><td>{$desc}</td><td><strong>{$price}</strong></td></tr>";
                }
            }
        } catch (\Throwable $e) {
            // fallback di bawah
        }

        if (! empty($rows)) {
            return implode("\n      ", array_slice($rows, 0, 5));
        }

        return match ($domainKey) {
            'SEO & DIGITAL' => '<tr><td><strong>Audit &amp; Optimasi SEO Lokal</strong></td><td>Audit GSC, perbaikan technical SEO, optimasi Google Business Profile &amp; Schema JSON-LD.</td><td><strong>Mulai Rp 1.500.000</strong></td></tr>
      <tr><td><strong>Paket SEO &amp; GEO AI Bulanan</strong></td><td>Riset kata kunci transaksional, konten pilar E-E-A-T, Direct Answer AI Overviews &amp; laporan bulanan.</td><td><strong>Sesuai Target Keyword</strong></td></tr>',
            'INFRASTRUKTUR IT' => '<tr><td><strong>Penarikan Kabel LAN Cat6</strong></td><td>Kabel Cat6 tembaga murni, pipa conduit rapi, crimping RJ45, label port &amp; uji LAN tester.</td><td><strong>Sesuai Jumlah Titik</strong></td></tr>
      <tr><td><strong>Setup MikroTik QoS &amp; Wi-Fi Bisnis</strong></td><td>Manajemen bandwidth anti-RTO, pemisahan VLAN tamu, failover dual ISP &amp; pemasangan Access Point.</td><td><strong>Mulai Rp 1.500.000</strong></td></tr>',
            'HARDWARE PC' => '<tr><td><strong>Pengadaan PC Kerja Kantor</strong></td><td>Unit baru bergaransi resmi distributor (SSD NVMe, RAM 16GB, PSU bersertifikat, uji burn-in).</td><td><strong>Sesuai Spesifikasi RAB</strong></td></tr>
      <tr><td><strong>Instalasi Server Kantor &amp; NAS RAID</strong></td><td>Storage NAS multi-bay, konfigurasi RAID, hak akses divisi, snapshot anti-ransomware &amp; UPS.</td><td><strong>Sesuai Kapasitas Data</strong></td></tr>',
            'KONSULTAN IT' => '<tr><td><strong>Maintenance IT Panggilan (On-Call)</strong></td><td>Troubleshooting cepat komputer, jaringan, printer &amp; pemulihan sistem area '.$shortGeo.'.</td><td><strong>Transparan Per Kunjungan</strong></td></tr>
      <tr><td><strong>Kontrak SLA Maintenance Bulanan</strong></td><td>Inspeksi preventif rutin, pembersihan hardware, patch keamanan, verifikasi backup 3-2-1 &amp; respon prioritas.</td><td><strong>Mulai Rp 1.500.000 / Bulan</strong></td></tr>',
            default => '<tr><td><strong>Paket Starter UMKM</strong></td><td>Landing Page responsif, Domain .com, Cloud Hosting SSD, SSL HTTPS, Tombol WA &amp; Setup SEO Dasar.</td><td><strong>Mulai Rp 1.500.000</strong></td></tr>
      <tr><td><strong>Paket Bisnis Pro Multi-Page</strong></td><td>Company Profile hingga 7 halaman, desain custom elegan, SEO Lokal &amp; Google Maps, Email Bisnis.</td><td><strong>Mulai Rp 2.500.000</strong></td></tr>
      <tr><td><strong>Paket Custom Laravel 13 Enterprise</strong></td><td>Web aplikasi custom Laravel 13, keamanan CSRF/XSS/SQLi, dashboard admin &amp; siap trafik tinggi.</td><td><strong>Mulai Rp 4.500.000+</strong></td></tr>',
        };
    }

    protected function getV2DomainPack(string $domainKey, string $shortGeo, string $company): array
    {
        return match ($domainKey) {
            'SEO & DIGITAL' => [
                'synonym_short' => 'optimasi pencarian Google dan AI Search',
                'root_cause_p1' => "Mayoritas website usaha di {$shortGeo} sebenarnya sudah tampil menarik secara visual, namun tenggelam di halaman belakang Google karena struktur heading tidak fokus, meta tag terpotong, serta tidak ada sinkronisasi antara halaman layanan dan Google Business Profile.",
                'root_cause_p2' => 'Selain itu, banyak pemilik usaha sempat menggunakan jasa optimasi instan berbasis spam backlink yang justru menurunkan reputasi domain. Di era Google AI Overviews dan ChatGPT Search saat ini, mesin pencari memprioritaskan halaman yang memiliki jawaban langsung padat fakta, entitas lokal jelas, dan Schema JSON-LD bersih tanpa galat.',
                'case_study_p1' => "Salah satu contoh penerapan nyata di wilayah Ciawi–Bogor dilakukan {$company} pada sebuah unit layanan jasa lokal yang sebelumnya hanya mengandalkan iklan berbayar untuk mendapatkan chat pelanggan.",
                'case_before' => 'Halaman layanan tidak terindeks optimal di Google Search Console, mengalami error kritis pada Schema Review, serta tidak muncul di 3 besar Google Maps lokal.',
                'case_action' => 'Tim kami membersihkan error pengindeksan GSC, merapikan Meta Title maksimal 65 karakter, menanamkan Schema Article + FAQPage + LocalBusiness valid, serta menyusun artikel klaster pendukung dengan tautan internal terarah.',
                'case_result' => 'Halaman layanan utama terindeks bersih tanpa galat GSC, skor kecepatan mobile naik di atas 95, dan rasio klik tombol WhatsApp dari trafik organik meningkat konsisten dalam 60 hari pertama.',
                'case_study_p2' => 'Pendekatan white-hat berbasis data Google Search Console ini memastikan pertumbuhan trafik bersifat jangka panjang dan tidak rentan terhadap pembaruan algoritma inti.',
                'tech_intro' => 'Keunggulan pendekatan optimasi modern terletak pada penggabungan Technical SEO, Local SEO, dan Generative Engine Optimization (GEO) dalam satu arsitektur:',
                'tech_1_t' => 'Technical SEO & Core Web Vitals Sehat',
                'tech_1_d' => 'Memastikan LCP cepat, sitemap XML dinamis, canonical tepat, dan ping otomatis IndexNow agar halaman baru cepat ditemukan Bing, Copilot, dan crawler AI.',
                'tech_2_t' => 'Struktur GEO AI (Direct Answer & llms.txt)',
                'tech_2_d' => 'Menyediakan ringkasan TL;DR 45–60 kata di awal halaman serta direktori llms.txt bersih agar mesin AI memahami profil layanan perusahaan secara akurat.',
                'tech_3_t' => 'Validasi JSON-LD Multi-Schema',
                'tech_3_d' => 'Memasang @graph gabungan Article, FAQPage, dan LocalBusiness dengan koordinat GPS Ciawi Bogor yang lulus Rich Results Test tanpa peringatan kritis.',
                'tech_4_t' => 'Pelacakan Konversi Klik WhatsApp',
                'tech_4_d' => 'Mengukur secara nyata halaman dan kata kunci mana yang paling banyak menghasilkan klik konsultasi, bukan sekadar angka kunjungan pasif.',
                'tech_closing' => 'Seluruh tahapan dilaporkan secara objektif berdasarkan data asli Google Search Console setiap bulan.',
                'chk_1' => 'Pastikan strategi menggunakan metode white-hat sesuai Google Search Essentials tanpa spam backlink.',
                'chk_2' => 'Verifikasi akses penuh Anda ke Google Search Console dan Google Business Profile milik perusahaan sendiri.',
                'chk_3' => 'Periksa kejelasan peta kata kunci transaksional agar tidak terjadi kanibalisasi antar halaman.',
                'chk_4' => 'Pastikan laporan bulanan menampilkan data impresi, klik organik, dan konversi prospek nyata.',
                'faq_1_q' => 'Berapa lama hasil optimasi pencarian organik biasanya mulai terlihat?',
                'faq_1_a' => 'Perbaikan teknis seperti indexing GSC, kecepatan halaman, dan validasi Schema berdampak dalam 2–4 minggu pertama, sedangkan penguatan peringkat kata kunci kompetitif umumnya bertumbuh signifikan dalam 2–4 bulan secara stabil.',
                'faq_2_q' => 'Apakah optimasi ini juga membantu bisnis tampil di Google Maps dan jawaban AI?',
                'faq_2_a' => 'Ya. Kami menyelaraskan sinyal Local SEO (NAP dan Google Business Profile) dengan blok Direct Answer TL;DR serta Schema JSON-LD agar mudah dipahami Google Search, Maps, dan mesin pencari AI.',
                'faq_3_q' => 'Apakah ada risiko website terkena penalti Google?',
                'faq_3_a' => 'Tidak. Seluruh pengerjaan mematuhi pedoman white-hat, menjaga batas aman publikasi mingguan (anti Scaled Content Abuse), dan menghindari teknik manipulasi kata kunci berlebihan.',
                'faq_4_q' => 'Bagaimana cara memulai audit awal website bersama tim NGP?',
                'faq_4_a' => 'Cukup kirimkan alamat domain website Anda melalui tombol WhatsApp di halaman ini untuk mendapatkan pemeriksaan teknis awal secara gratis dari tim spesialis kami.',
            ],
            'INFRASTRUKTUR IT' => [
                'synonym_short' => 'penataan jaringan kabel LAN, MikroTik, dan Wi-Fi kantor',
                'root_cause_p1' => "Banyak perkantoran, gudang, dan pabrik di {$shortGeo} mengalami koneksi sering Request Time Out (RTO) pada jam sibuk bukan karena paket internet ISP kecil, melainkan karena router standar rumahan dipaksa menangani puluhan perangkat sekaligus tanpa manajemen bandwidth.",
                'root_cause_p2' => 'Masalah diperparah oleh kabel UTP murah berinti aluminium (CCA) yang dipasang terbuka di plafon tanpa pipa conduit sehingga rentan digigit tikus, mengalami induksi listrik mesin, serta rack server kusut tanpa pelabelan port permanen.',
                'case_study_p1' => "Tim Network Engineer {$company} menangani penataan ulang jaringan sebuah fasilitas operasional dan gudang di kawasan industri Bogor dengan 40+ perangkat aktif.",
                'case_before' => 'Koneksi ERP dan rapat Zoom terputus setiap siang hari, kabel di rack server tidak bernomor, dan satu unduhan besar melumpuhkan internet seluruh ruangan.',
                'case_action' => 'Kami menarik ulang jalur utama menggunakan kabel UTP Cat6 tembaga murni dalam pipa conduit, memasang patch panel berlabel permanen, serta mengonfigurasi MikroTik QoS dan pemisahan Guest VLAN.',
                'case_result' => 'Latensi jaringan lokal stabil di bawah 5 ms tanpa RTO pada jam puncak, dan waktu pelacakan titik jaringan turun dari berjam-jam menjadi di bawah 3 menit.',
                'case_study_p2' => 'Dokumentasi diagram topologi dan daftar nomor port diserahkan lengkap kepada manajemen agar perawatan jangka panjang jauh lebih mudah.',
                'tech_intro' => 'Standar instalasi jaringan terstruktur memastikan kestabilan kerja harian sekaligus siap dikembangkan saat jumlah karyawan bertambah:',
                'tech_1_t' => 'Kabel UTP Cat6 Tembaga Murni & Conduit',
                'tech_1_d' => 'Menjaga throughput Gigabit stabil hingga 90–100 meter dengan perlindungan fisik anti tikus dan minim interferensi elektromagnetik.',
                'tech_2_t' => 'Router MikroTik dengan Manajemen Bandwidth (QoS)',
                'tech_2_d' => 'Membagi kapasitas internet secara adil per divisi serta mendukung failover otomatis bila kantor memakai dua provider ISP.',
                'tech_3_t' => 'Access Point Bisnis & Segmentasi Guest VLAN',
                'tech_3_d' => 'Menjamin sinyal Wi-Fi merata untuk puluhan perangkat aktif sambil mengisolasi akses tamu dari data keuangan internal.',
                'tech_4_t' => 'Pengujian LAN Tester & Pelabelan Permanen',
                'tech_4_d' => 'Setiap titik diuji urutan pin standar TIA/EIA-568B dan diberi nomor label seragam antara meja kerja dan patch panel.',
                'tech_closing' => 'Seluruh pekerjaan dapat dijadwalkan di luar jam kerja atau akhir pekan agar tidak mengganggu aktivitas operasional.',
                'chk_1' => 'Pastikan kabel yang digunakan adalah Cat6 Full Copper (tembaga murni), bukan kabel CCA murah.',
                'chk_2' => 'Minta pengujian konektivitas LAN tester dan pelabelan nomor port di kedua ujung kabel.',
                'chk_3' => 'Pastikan konfigurasi router mencakup pemisahan jaringan staf internal dan Wi-Fi tamu.',
                'chk_4' => 'Verifikasi ketersediaan garansi pengerjaan serta penyerahan backup konfigurasi dan peta topologi.',
                'faq_1_q' => 'Apakah tim teknisi bisa melakukan survei lokasi terlebih dahulu di wilayah Bogor?',
                'faq_1_a' => 'Ya, tim kami melayani survei langsung ke kantor, ruko, sekolah, klinik, maupun pabrik di area Bogor, Ciawi, Cibinong, Sentul, Citeureup, hingga Sukabumi untuk menghitung kebutuhan titik secara akurat.',
                'faq_2_q' => 'Berapa lama proses pemasangan kabel LAN dan setting MikroTik?',
                'faq_2_a' => 'Untuk skala kantor 10–25 titik, instalasi kabel, perapihan rack, dan konfigurasi MikroTik umumnya selesai dalam 1 hingga 3 hari kerja.',
                'faq_3_q' => 'Apakah pengerjaan bisa dilakukan malam hari atau akhir pekan?',
                'faq_3_a' => 'Bisa. Kami menyediakan jadwal fleksibel di luar jam operasional kantor agar aktivitas karyawan dan sistem kasir/ERP tidak terganggu.',
                'faq_4_q' => 'Apakah ada garansi jika terjadi gangguan setelah instalasi selesai?',
                'faq_4_a' => 'Ya, setiap proyek jaringan dari PT. Nazwa Graha Pratama dilengkapi garansi pengerjaan resmi dan dukungan troubleshooting cepat.',
            ],
            'HARDWARE PC' => [
                'synonym_short' => 'pengadaan komputer kantor, workstation, dan server NAS resmi',
                'root_cause_p1' => "Kesalahan paling sering terjadi saat perusahaan di {$shortGeo} membeli perangkat IT tanpa konsultasi teknis adalah tergiur harga terlalu miring di marketplace, namun ternyata unit berisi komponen rekondisi bekas pakai tanpa garansi resmi distributor Indonesia.",
                'root_cause_p2' => 'Selain itu, banyak kantor masih menyamaratakan spesifikasi semua divisi atau mengabaikan kualitas Power Supply (PSU) dan UPS pelindung daya, sehingga komputer cepat lambat saat membuka file akuntansi besar dan rentan rusak saat terjadi lonjakan listrik.',
                'case_study_p1' => "Pada proyek pengadaan dan peremajaan perangkat untuk sebuah kantor operasional di Bogor, tim {$company} membantu tim purchasing menyusun spesifikasi tepat guna sesuai anggaran.",
                'case_before' => 'Komputer admin dan keuangan masih memakai harddisk mekanis dengan waktu booting di atas 3 menit serta sering hang saat membuka laporan Excel besar.',
                'case_action' => 'Kami merancang paket workstation berbasis SSD NVMe, RAM 16GB Dual-Channel, PSU bersertifikat efisiensi, UPS pelindung daya, serta uji kestabilan (burn-in test) sebelum pengiriman.',
                'case_result' => 'Waktu buka aplikasi akuntansi turun di bawah 10 detik, seluruh unit terverifikasi 100% baru melalui pengecekan SMART & kartu garansi distributor resmi, dan anggaran lebih hemat 18% dibanding pembelian acak.',
                'case_study_p2' => 'Seluruh nomor seri perangkat dicatat rapi untuk mempermudah manajemen aset dan klaim garansi di kemudian hari.',
                'tech_intro' => 'Pengadaan hardware profesional tidak hanya soal harga unit, melainkan memastikan keaslian komponen dan ketahanan jangka panjang:',
                'tech_1_t' => '100% Komponen Baru & Garansi Distributor Resmi',
                'tech_1_d' => 'Setiap prosesor, motherboard, RAM, dan SSD NVMe dapat diverifikasi nomor serinya dengan kartu garansi resmi Indonesia.',
                'tech_2_t' => 'Pemetaan Spesifikasi Sesuai Beban Divisi',
                'tech_2_d' => 'Memisahkan kebutuhan PC Admin, Akuntansi/ERP, Desain Grafis, hingga Storage NAS RAID agar anggaran tepat sasaran.',
                'tech_3_t' => 'Uji Stres (Burn-in Test) & Siap Pakai',
                'tech_3_d' => 'Setiap unit diuji kestabilan suhu, memori, dan sistem operasi sebelum dikirim langsung ke meja kerja kantor Anda.',
                'tech_4_t' => 'Proteksi Daya UPS & Pendampingan Klaim Garansi',
                'tech_4_d' => 'Melindungi aset dari fluktuasi listrik serta mempermudah proses klaim garansi bila terjadi cacat pabrikan.',
                'tech_closing' => 'Dokumen penawaran RAB disusun transparan dalam 2–3 opsi spesifikasi agar mudah disetujui manajemen keuangan.',
                'chk_1' => 'Periksa status SMART SSD/HDD saat serah terima untuk memastikan jam pakai awal mendekati nol.',
                'chk_2' => 'Cocokkan nomor seri fisik dengan kemasan dan kartu garansi distributor resmi Indonesia.',
                'chk_3' => 'Pastikan kapasitas PSU bersertifikat efisiensi dan lengkapi unit kritis dengan UPS.',
                'chk_4' => 'Minta kejelasan prosedur klaim garansi dan dukungan teknis pasca pengiriman.',
                'faq_1_q' => 'Apakah semua komputer dan hardware yang disediakan 100% baru bergaransi resmi?',
                'faq_1_a' => 'Ya. PT. Nazwa Graha Pratama menjamin 100% komponen baru bergaransi resmi distributor Indonesia—tanpa sparepart bekas atau rekondisi.',
                'faq_2_q' => 'Bisakah meminta rekomendasi spesifikasi sesuai pagu anggaran perusahaan?',
                'faq_2_a' => 'Tentu. Kirimkan jumlah unit, jenis pekerjaan tiap divisi, dan kisaran anggaran Anda; kami akan menyiapkan 2–3 opsi RAB yang paling efisien.',
                'faq_3_q' => 'Apakah unit dikirim dalam kondisi siap langsung dipakai karyawan?',
                'faq_3_a' => 'Ya, seluruh komputer telah melalui uji kestabilan hardware dan instalasi dasar sehingga siap langsung digunakan begitu tiba di kantor Anda.',
                'faq_4_q' => 'Bagaimana jika terjadi kendala garansi di kemudian hari?',
                'faq_4_a' => 'Tim kami membantu penuh proses pemeriksaan dan klaim garansi ke distributor resmi agar operasional tim Anda tetap berjalan lancar.',
            ],
            'KONSULTAN IT' => [
                'synonym_short' => 'pemeliharaan IT kantor, kontrak SLA, dan pengamanan data',
                'root_cause_p1' => "Sebagian besar UMKM dan perusahaan menengah di {$shortGeo} menunda perawatan perangkat hingga komputer bendahara mati total atau jaringan kantor lumpuh. Pendekatan reaktif ini selalu memicu biaya darurat lebih besar sekaligus menghentikan jam kerja produktif karyawan.",
                'root_cause_p2' => 'Di sisi lain, merekrut staf IT tetap bergaji penuh setiap bulan sering terasa berat bagi skala usaha menengah, padahal satu orang pun jarang menguasai hardware, jaringan, backup anti-ransomware, sekaligus sistem aplikasi secara bersamaan.',
                'case_study_p1' => "Pada pendampingan kontrak pemeliharaan berkala untuk sebuah perusahaan jasa di wilayah Bogor–Ciawi, tim {$company} mengambil alih tata kelola 25 unit workstation dan server lokal.",
                'case_before' => 'Rata-rata terjadi 4–5 gangguan komputer/printer per bulan tanpa jadwal backup otomatis, dan beberapa PC sering mati mendadak karena debu tebal pada pendingin.',
                'case_action' => 'Kami menerapkan jadwal preventive maintenance bulanan, pembersihan hardware triwulanan, patch keamanan berkala, serta sistem backup 3-2-1 terisolasi.',
                'case_result' => 'Gangguan operasional mendadak turun lebih dari 80% dalam kuartal pertama dengan biaya bulanan jauh lebih hemat dibanding merekrut staf IT in-house.',
                'case_study_p2' => 'Manajemen menerima laporan kesehatan seluruh perangkat setiap kunjungan sehingga keputusan peremajaan aset menjadi terencana.',
                'tech_intro' => 'Bermitra dengan tim konsultan IT terstruktur memberikan perlindungan operasional menyeluruh:',
                'tech_1_t' => 'Preventive Maintenance Terjadwal',
                'tech_1_d' => 'Inspeksi kesehatan SSD (SMART), suhu prosesor, kebersihan debu internal, patch keamanan OS, dan pengujian baterai UPS sebelum kerusakan terjadi.',
                'tech_2_t' => 'Jaminan Waktu Respons (SLA) Remote & On-Site',
                'tech_2_d' => 'Dukungan jarak jauh dalam hitungan menit dan kunjungan cepat ke kantor Anda di area Bogor, Ciawi, Sentul, Cibinong, maupun Sukabumi.',
                'tech_3_t' => 'Strategi Backup 3-2-1 Anti-Ransomware',
                'tech_3_d' => 'Menjaga 3 salinan data di 2 media berbeda dengan 1 salinan terpisah agar data keuangan aman dari serangan enkripsi ransomware.',
                'tech_4_t' => 'Dokumentasi Inventaris Aset & Kerahasiaan Data',
                'tech_4_d' => 'Seluruh riwayat servis tercatat rapi di bawah SOP kerahasiaan profesional (NDA ready).',
                'tech_closing' => 'Skema kerja sama tersedia fleksibel baik panggilan insidental maupun kontrak SLA bulanan.',
                'chk_1' => 'Pastikan kontrak SLA mencantumkan batas waktu respons remote dan kunjungan on-site secara jelas.',
                'chk_2' => 'Verifikasi cakupan preventive maintenance termasuk pengecekan backup dan kesehatan penyimpanan.',
                'chk_3' => 'Pastikan tersedia laporan berkala kondisi aset IT yang mudah dipahami manajemen.',
                'chk_4' => 'Pilih mitra berkantor fisik jelas dan berkomitmen menjaga kerahasiaan data bisnis Anda.',
                'faq_1_q' => 'Apa bedanya layanan maintenance panggilan dan kontrak SLA bulanan?',
                'faq_1_a' => 'Layanan panggilan cocok untuk perbaikan insidental saat ada kerusakan, sedangkan kontrak SLA mencakup inspeksi preventif rutin, pemantauan backup, dan prioritas waktu respons darurat.',
                'faq_2_q' => 'Seberapa cepat tim teknisi merespons jika komputer kantor error mendadak?',
                'faq_2_a' => 'Kendala software dapat langsung ditangani via remote support dalam hitungan menit, sedangkan kunjungan on-site dijadwalkan cepat dari kantor kami di Ciawi, Bogor.',
                'faq_3_q' => 'Apakah layanan mencakup penyelamatan data atau pencegahan virus ransomware?',
                'faq_3_a' => 'Ya. Kami membantu isolasi perangkat terinfeksi, pembersihan sistem, hingga penerapan arsitektur backup 3-2-1 agar data penting perusahaan tetap aman.',
                'faq_4_q' => 'Apakah kerahasiaan data keuangan dan dokumen perusahaan terjamin?',
                'faq_4_a' => 'Sangat terjamin. Seluruh teknisi PT. Nazwa Graha Pratama bekerja di bawah SOP kerahasiaan ketat dan siap menandatangani NDA bila diperlukan.',
            ],
            default => [
                'synonym_short' => 'pengembangan website bisnis yang cepat, aman, dan siap konversi',
                'root_cause_p1' => "Banyak pemilik UMKM dan perusahaan di {$shortGeo} sudah mengeluarkan biaya untuk membangun situs web, namun kecewa karena halaman lambat dibuka di ponsel, tampil berantakan, tidak muncul di pencarian Google, dan akhirnya nol prospek WhatsApp.",
                'root_cause_p2' => 'Penyebab utamanya adalah penggunaan template pasaran yang berat, plugin tidak resmi yang rentan disusupi skrip judi online/malware, serta tidak adanya struktur Copywriting dan tombol konsultasi yang mengarahkan pengunjung untuk segera menghubungi tim penjualan.',
                'case_study_p1' => "Dalam salah satu proyek pengembangan website bisnis di wilayah Ciawi–Bogor, tim {$company} membangun ulang situs sebuah unit usaha jasa yang sebelumnya sepi pengunjung.",
                'case_before' => 'Website lama berbasis template berat memiliki waktu muat di atas 6 detik di ponsel, tidak memiliki formulir penawaran, dan tidak terindeks optimal di Google.',
                'case_action' => 'Kami memigrasikannya ke arsitektur modern Laravel 13 yang ringan, mengompresi aset ke WebP, menanamkan Schema JSON-LD valid, serta memasang tombol WhatsApp strategis di setiap bagian.',
                'case_result' => 'Skor Google PageSpeed meningkat ke rentang 95+, halaman utama cepat terindeks di Google, dan jumlah chat konsultasi WhatsApp dari calon pelanggan lokal meningkat signifikan.',
                'case_study_p2' => 'Hasil tersebut membuktikan bahwa kombinasi fondasi kode bersih dan struktur konversi jauh lebih penting dibanding sekadar harga murah tanpa standar mutu.',
                'tech_intro' => 'Setiap website yang dikembangkan tim kami dibangun di atas fondasi rekayasa web modern agar siap bersaing di halaman pertama Google:',
                'tech_1_t' => 'Arsitektur Modern Laravel 13 & Keamanan Berlapis',
                'tech_1_d' => 'Dilengkapi proteksi bawaan terhadap SQL Injection, CSRF, dan XSS tanpa ketergantungan pada puluhan plugin pihak ketiga yang rawan dibobol.',
                'tech_2_t' => 'Kecepatan Muat Mobile-First (Core Web Vitals)',
                'tech_2_d' => 'Struktur HTML semantik, kompresi gambar modern, dan caching halaman agar terbuka instan pada jaringan seluler calon pembeli.',
                'tech_3_t' => 'SEO On-Page, GEO AI & Schema JSON-LD Siap Indeks',
                'tech_3_d' => 'Dilengkapi Meta Title ≤ 65 karakter, Meta Description 150–160 karakter, Sitemap XML otomatis, Direct Answer AI, dan pendaftaran Google Search Console.',
                'tech_4_t' => 'Kepemilikan Penuh Aset & Dukungan Garansi Resmi',
                'tech_4_d' => 'Domain, hosting, dan akses panel admin diserahkan transparan kepada klien disertai garansi pemeliharaan teknis.',
                'tech_closing' => 'Seluruh proses dari diskusi konsep hingga peluncuran dilakukan secara transparan dengan laporan progres berkala.',
                'chk_1' => 'Uji kecepatan dan tampilan mobile dari portofolio live vendor sebelum memesan.',
                'chk_2' => 'Pastikan rincian biaya perpanjangan domain dan hosting tahun berikutnya tertulis jelas sejak awal.',
                'chk_3' => 'Verifikasi bahwa layanan mencakup SSL HTTPS, setup SEO dasar, dan integrasi tombol WhatsApp.',
                'chk_4' => 'Pastikan Anda memegang hak akses penuh dan bekerja sama dengan tim berkantor fisik jelas.',
                'faq_1_q' => 'Berapa lama waktu pengerjaan website sampai siap online?',
                'faq_1_a' => 'Untuk Landing Page UMKM umumnya selesai dalam 3–5 hari kerja setelah materi diterima, sedangkan Website Company Profile Multi-Page atau Custom Laravel memerlukan 7–14 hari kerja.',
                'faq_2_q' => 'Apakah website yang dibuat sudah SEO friendly dan cepat dibuka di HP?',
                'faq_2_a' => 'Ya. Setiap website dirancang mobile-first dengan optimasi kecepatan, struktur heading rapi, Meta Tag presisi, dan Schema JSON-LD valid.',
                'faq_3_q' => 'Apakah akun domain, hosting, dan akses admin menjadi milik saya sepenuhnya?',
                'faq_3_a' => 'Tentu, 100% hak milik klien. PT. Nazwa Graha Pratama menyerahkan seluruh akses resmi secara transparan tanpa menahan aset digital Anda.',
                'faq_4_q' => 'Bagaimana cara konsultasi dan mendapatkan penawaran paket website?',
                'faq_4_a' => 'Klik tombol WhatsApp pada halaman ini untuk berdiskusi langsung dengan tim kami mengenai konsep, fitur, dan estimasi paket yang paling sesuai dengan anggaran usaha Anda.',
            ],
        };
    }
}
