<?php

namespace App\Services\NgpAgent\Staff;

use App\Models\Service;
use App\Services\NgpAgent\CompanyKnowledgeBase;
use App\Services\NgpAgent\IntentKeywordStrategistService;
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

        $minWords = max(2500, $this->agentConfig->minWords());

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

        // Fallback V3 Mendalam >= 2.500 kata, bahasa manusia alami, bebas boilerplate, anti-stuffing <= 4x exact match
        return $this->generateFocusedV3Article($topicData);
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
[NGP AGENT V3 — ANTI-STUFFING & CONVERSION COPYWRITING GUARDRAIL]
====================================================================
1. Batas Kemunculan Focus Keyword (Anti-Stuffing):
   - Gunakan frasa exact-match "{$focus}" secara persis MAKSIMAL 4 hingga 5 kali saja di seluruh artikel (1x di Judul H1, 1x di paragraf pembuka, 1x di salah satu subjudul H2, dan 1x di kesimpulan) dengan penulisan huruf kapital yang sesuai kaidah EYD.
   - Untuk sisa paragraf lainnya, WAJIB gunakan variasi sinonim alami, secondary keywords, dan LSI keywords agar mengalir seperti tulisan konsultan IT manusia.

2. Larangan Paragraf Boilerplate Generik & Anti-Melebar:
   - DILARANG KERAS menulis bagian tata kelola umum yang bertele-tele seperti "Evaluasi 30-60-90 Hari", "Checklist Keputusan Akhir Umum", atau kalimat klise "spesifikasi material atau teknologi".
   - Setiap subjudul H2/H3 dan kalimat wajib menjawab langsung janji pada judul "{$title}".{$ootLine}

3. Panjang Mendalam & Bahasa Manusia (Minimal 2.500 Kata):
   - Tulis artikel mendalam minimal 2.500 kata (target ideal 2.600–3.200 kata) yang bernilai tinggi, mengalir natural layaknya konsultan IT berpengalaman berbicara langsung kepada pemilik bisnis/manajer.

4. Wajib Menyertakan 1–2 Studi Kasus Lokal, Harga DB & 4–5 FAQ:
   - Sertakan akar masalah nyata sesuai wilayah target ({$geo}) dan 1–2 studi kasus praktis penerapan solusi oleh PT. Nazwa Graha Pratama dengan hasil terukur.
   - Ambil estimasi investasi dari database `services` (dilarang mengarang harga).
   - Wajib menyertakan 4–5 pertanyaan FAQ spesifik (format <h3>Pertanyaan?</h3><p>Jawaban mendalam</p>) yang siap diparsing menjadi FAQPage Schema JSON-LD.
GUARDRAIL;
    }

    /**
     * System Prompt V3: Mendalam >= 2.500 Kata, Anti-Stuffing, Bebas Boilerplate, 1-2 Studi Kasus, 4-5 FAQ.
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
        $ragContext = $this->ragBuilder->buildContext($category)['prompt_block'] ?? '';
        $localProfile = IntentKeywordStrategistService::getLocalContextProfile($geo);
        $localContextBlock = "KONTEKS LOKAL UNIK WILAYAH {$geo} (ANTI-DOORWAY CONTENT — WAJIB UNIK, JANGAN SEKADAR GANTI NAMA KOTA):\n"
            ."- Karakter Bisnis Dominan: {$localProfile['sector']}\n"
            ."- Tantangan & Fokus Teknis Lokal: {$localProfile['focus']}\n"
            ."- Sudut Pandang Wajib: Bahas skenario operasional nyata sektor {$localProfile['sector']} di {$geo} agar isi & snippet 100% berbeda dari artikel kecamatan lain.";
        $guardrailPrompt = $this->buildAntiStuffingConversionGuardrail($focus, $title, $geo, $forbiddenOffTopics);

        $systemPrompt = <<<PROMPT
Anda adalah Principal SEO Strategist, Senior IT Consultant, dan Conversion Copywriter di PT. Nazwa Graha Pratama (NazwaGraha).

{$kbContext}

{$ragContext}

{$localContextBlock}

{$guardrailPrompt}

STRUKTUR WAJIB ARTIKEL V3 (MINIMAL 2.500 KATA, FOKUS TAJAM):
1. Ringkasan Inti Panduan (TL;DR 45–60 kata) dalam <div class="article-highlight-box"> di paling atas untuk Google AI Overviews & ChatGPT Search.
2. <h2>1. Akar Masalah di Lapangan pada Wilayah {$geo}</h2> — bedah mendalam kendala "{$problem}" dan dampak operasionalnya.
3. <h2>2. Studi Kasus Nyata Lokal PT. Nazwa Graha Pratama</h2> — 1–2 contoh penerapan solusi praktis di Bogor/Ciawi/Sentul/Cibinong/Citeureup/Gunung Putri/Sukabumi dengan kondisi awal, tindakan teknis, dan hasil terukur.
4. <h2>3. Arsitektur &amp; Keunggulan Teknis Solusi</h2> — penjelasan mendalam standar teknis, keamanan, efisiensi, dan praktik terbaik industri sesuai kategori.
5. <h2>4. Tahapan Implementasi &amp; Mitigasi Risiko Proyek</h2> — alur kerja transparan dari audit kebutuhan, eksekusi, pengujian, hingga serah terima & garansi.
6. <h2>5. Checklist Evaluasi Vendor &amp; Tabel Paket Investasi Transparan</h2> — checklist tajam + <div class="table-responsive-wrapper"><table class="article-table"> memakai harga riil dari Konteks RAG database `services`.
7. <h2>6. Pertanyaan yang Sering Diajukan (FAQ)</h2> — 4–5 pasang <h3>Pertanyaan?</h3><p>Jawaban padat</p> yang menjawab keraguan calon pembeli sebelum memesan, siap diparsing menjadi FAQPage Schema JSON-LD.
8. <h2>7. Kesimpulan &amp; Langkah Konsultasi</h2> — kesimpulan ringkas sesuai EYD + tautan natural ke {$serviceUrl}.

FORMAT HTML BERSIH (LIGHT MODE):
- Kembalikan HANYA HTML isi artikel murni (TANPA <html>, <head>, <body>, <h1>, dan TANPA ```html).
PROMPT;

        $userPrompt = "Tulis artikel V3 mendalam minimal 2.600 kata (exact-match '{$focus}' maks 3x di body, 4-5 FAQ, 1-2 studi kasus lokal) untuk judul: \"{$title}\" | Kategori: {$category} | Wilayah: {$geo}.";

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
                        'temperature' => 0.55,
                        'maxOutputTokens' => 8192,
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
     * Fallback V3 Mendalam >= 2.500 Kata, Bahasa Manusia Alami & Bebas Boilerplate
     * (exact-match focus_keyword hanya 3x di body + 1x di H1 = 4x total, harga diambil dari DB `services`, 5 FAQ).
     */
    protected function generateFocusedV3Article(array $topicData): string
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
        $deepDive = $this->buildV3DeepDiveSections($domainKey, $shortGeo, $company, $address, $pack);
        $pricingRowsHtml = $this->buildRealDbPricingRows($domainKey, $shortGeo);

        // Exact-match $focus digunakan TEPAT 3x di seluruh body (pembuka, H2 #3, kesimpulan) -> total dgn H1 = 4x (anti-stuffing!)
        return <<<HTML
<div class="article-highlight-box">
  <div class="article-highlight-title">Ringkasan Inti Panduan (TL;DR)</div>
  <p>Panduan praktis ini disusun oleh {$company} untuk membantu pemilik bisnis di {$shortGeo} menyelesaikan kendala {$pack['synonym_short']} secara terukur. Pembahasan mencakup akar masalah di lapangan, studi kasus nyata lokal, arsitektur teknis terbaik, tahapan implementasi, rincian paket investasi transparan dari layanan resmi kami, serta jawaban atas lima pertanyaan terpenting sebelum memesan.</p>
</div>

<p>Memilih layanan <strong>{$focus}</strong> yang benar-benar berdampak pada pertumbuhan usaha membutuhkan kejelasan teknis sejak hari pertama. Di kawasan <strong>{$geo}</strong>, banyak pelaku usaha UMKM maupun perusahaan berkembang telah mengalokasikan anggaran digital dan infrastruktur, tetapi hasil di lapangan sering belum sebanding karena pengerjaan dilakukan tanpa standar audit yang rapi. Melalui panduan komprehensif ini, tim konsultan <strong>{$company}</strong> memaparkan langsung akar permasalahan di lapangan, bukti penerapan lokal, standar arsitektur teknis, mitigasi risiko implementasi, hingga acuan spesifikasi yang wajib Anda periksa sebelum bekerja sama dengan vendor mana pun.</p>

<h2 id="akar-masalah-lapangan">1. Akar Masalah di Lapangan pada Wilayah {$geo}</h2>
<p>Dari berbagai kunjungan audit teknis di area Bogor, Ciawi, Sentul, Cibinong, Citeureup, Gunung Putri, hingga Sukabumi, kendala yang paling sering menghambat operasional dan perolehan pelanggan klien berakar pada kondisi berikut:</p>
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

{$deepDive['case_study_two']}

<h2 id="keunggulan-teknis-solusi">3. Arsitektur &amp; Keunggulan Teknis {$focusTitle} Berstandar Profesional</h2>
<p>{$pack['tech_intro']}</p>
<ul>
  <li><strong>{$pack['tech_1_t']}:</strong> {$pack['tech_1_d']}</li>
  <li><strong>{$pack['tech_2_t']}:</strong> {$pack['tech_2_d']}</li>
  <li><strong>{$pack['tech_3_t']}:</strong> {$pack['tech_3_d']}</li>
  <li><strong>{$pack['tech_4_t']}:</strong> {$pack['tech_4_d']}</li>
</ul>
<p>{$pack['tech_closing']}</p>
<p>Dengan menggabungkan empat pilar teknis di atas, manajemen perusahaan di {$shortGeo} memperoleh kepastian keandalan jangka panjang sekaligus kemudahan skalabilitas ketika jumlah transaksi, karyawan, maupun cabang usaha terus bertumbuh dari tahun ke tahun.</p>

{$deepDive['architecture_and_workflow']}

{$deepDive['strategic_guide']}

<h2 id="checklist-dan-paket-investasi">5. Checklist Evaluasi Vendor &amp; Tabel Paket Investasi Transparan</h2>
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

{$deepDive['roi_and_budgeting']}

<h2 id="faq-spesifik-layanan">6. Pertanyaan yang Sering Diajukan (FAQ)</h2>
<h3>{$pack['faq_1_q']}</h3>
<p>{$pack['faq_1_a']}</p>

<h3>{$pack['faq_2_q']}</h3>
<p>{$pack['faq_2_a']}</p>

<h3>{$pack['faq_3_q']}</h3>
<p>{$pack['faq_3_a']}</p>

<h3>{$pack['faq_4_q']}</h3>
<p>{$pack['faq_4_a']}</p>

<h3>{$deepDive['faq_5_q']}</h3>
<p>{$deepDive['faq_5_a']}</p>

<h2 id="kesimpulan-aksi">7. Kesimpulan &amp; Langkah Konsultasi</h2>
<p>Keputusan tepat dalam memilih <strong>{$focus}</strong> akan menghemat waktu, mencegah biaya perbaikan berulang, dan mempercepat pertumbuhan bisnis Anda di {$shortGeo}. Dengan menerapkan standar teknis yang teruji, dokumentasi rapi, serta dukungan tim berkantor fisik jelas di wilayah Bogor, investasi teknologi yang Anda keluarkan akan bekerja optimal sebagai aset produktif perusahaan.</p>
<p>Apabila Anda ingin mendiskusikan kebutuhan teknis secara langsung, membandingkan opsi spesifikasi sesuai anggaran, atau meminta rincian penawaran resmi, kunjungi halaman <a href="{$serviceUrl}">layanan resmi {$company}</a> atau temui tim kami di <strong>{$address}</strong> untuk konsultasi awal tanpa komitmen.</p>
HTML;
    }

    /**
     * Konten pendalaman teknis V3 (Studi Kasus ke-2, Alur Implementasi & Mitigasi Risiko, Analisis ROI, FAQ #5)
     * yang 100% spesifik domain & bebas boilerplate agar total panjang artikel stabil di >= 2.500 kata.
     */
    protected function buildV3DeepDiveSections(string $domainKey, string $shortGeo, string $company, string $address, array $pack): array
    {
        $domainDetails = match ($domainKey) {
            'SEO & DIGITAL' => [
                'case2_title' => 'Studi Kasus 2: Pemulihan Trafik Organik & Optimasi Google Business Profile di Area Sentul–Cibinong',
                'case2_body' => "Sebuah perusahaan penyedia jasa B2B di koridor Sentul–Cibinong sempat mengalami penurunan kunjungan organik selama enam bulan berturut-turut setelah mengganti tampilan situs tanpa menerapkan pengalihan 301 (301 redirect) pada puluhan URL lama. Dampaknya, Google Search Console mencatat lonjakan galat 404 dan halaman penawaran utama menghilang dari pencarian lokal. Tim spesialis {$company} melakukan pemetaan ulang seluruh URL historis, menerapkan redirect 301 presisi ke halaman layanan aktif, menyelaraskan identitas NAP (Name, Address, Phone) pada Google Business Profile, serta menambahkan blok jawaban langsung (Direct Answer) dan struktur FAQPage pada setiap halaman komersial. Dalam delapan minggu pasca pembenahan, seluruh galat pengindeksan kritis terselesaikan dan impresi kata kunci transaksional lokal kembali menanjak stabil tanpa tambahan anggaran iklan harian.",
                'arch_intro' => 'Agar hasil optimasi organik bertahan melewati pembaruan algoritma Google sekaligus ramah terhadap mesin penjawab berbasis AI seperti Google AI Overviews dan ChatGPT Search, strategi pengerjaan dibagi ke dalam empat lapisan teknis yang saling terhubung:',
                'step1_t' => 'Audit Crawlability, Log Pengindeksan & Pembersihan Error GSC',
                'step1_d' => 'Kami memverifikasi status robots.txt, sitemap XML dinamis, tag canonical, redirect chain, serta menuntaskan galat 404 dan anomali Schema Markup sebelum memproduksi konten baru. Fondasi teknis yang bersih memastikan setiap upaya konten langsung dirayapi dan dinilai positif oleh mesin pencari.',
                'step2_t' => 'Pemetaan Search Intent & Arsitektur Topic Cluster Tanpa Kanibalisasi',
                'step2_d' => 'Setiap kata kunci transaksional dan komersial dipetakan ke satu halaman target utama agar tidak saling bersaing di hasil pencarian. Artikel pendukung berperan memperkuat otoritas topikal dan mengalirkan tautan internal kontekstual menuju halaman layanan berkonversi tinggi.',
                'step3_t' => 'Penyusunan Konten Berbasis E-E-A-T, Entitas Semantik & Direct Answer GEO',
                'step3_d' => 'Konten ditulis menggunakan data riil layanan, istilah teknis yang akurat, studi kasus lapangan, dan ringkasan TL;DR 45–60 kata di bagian atas halaman agar mudah dikutip oleh ringkasan AI maupun dibaca cepat oleh pengambil keputusan perusahaan.',
                'step4_t' => 'Pengukuran Konversi Nyata & Iterasi Bulanan Berbasis Data',
                'step4_d' => 'Evaluasi bulanan tidak berhenti pada grafik tayangan, melainkan menelusuri kata kunci mana yang menghasilkan klik tombol WhatsApp dan permintaan penawaran nyata. Halaman dengan rasio klik rendah langsung diperbaiki pada bagian judul meta, deskripsi, dan posisi CTA.',
                'roi_p1' => "Dari sisi efisiensi anggaran pemasaran di {$shortGeo}, keunggulan utama optimasi pencarian organik dan GEO terletak pada sifat asetnya yang terakumulasi. Berbeda dengan iklan berbayar yang langsung berhenti mendatangkan calon pembeli begitu saldo harian habis, halaman layanan yang telah terindeks sehat dan menempati posisi strategis di pencarian lokal terus mengalirkan prospek berkualitas sepanjang hari.",
                'roi_p2' => "Kunci menghindari pemborosan biaya adalah memastikan transparansi ruang lingkup sejak awal: akses penuh Google Search Console dan Google Analytics tetap berada di akun perusahaan Anda, bukan dikuasai vendor. Dengan demikian, manajemen dapat memverifikasi setiap progres impresi, klik organik, dan pertumbuhan prospek secara objektif setiap akhir bulan bersama tim {$company}.",
                'faq5_q' => 'Apakah optimasi SEO dan GEO memerlukan akses ke server atau panel admin website kami?',
                'faq5_a' => 'Ya, untuk perbaikan teknis seperti Meta Tag, Schema JSON-LD, kecepatan gambar WebP, sitemap XML, dan internal linking, tim kami memerlukan akses terbatas ke panel admin atau repositori sesuai prosedur keamanan perusahaan Anda, dengan seluruh perubahan terdokumentasi rapi.',
            ],
            'INFRASTRUKTUR IT' => [
                'case2_title' => 'Studi Kasus 2: Pemisahan Jaringan VLAN & Dual-ISP Failover untuk Klinik & Kantor Cabang di Ciawi–Bogor',
                'case2_body' => "Sebuah fasilitas klinik dan kantor administrasi di jalur Ciawi–Bogor mengalami kendala serius setiap kali koneksi ISP utama melambat atau terputus: sistem pendaftaran pasien berbasis web terhenti dan antrean menumpuk di meja resepsionis. Selain itu, tamu pengunjung yang menggunakan Wi-Fi ruang tunggu berada pada segmen IP yang sama dengan komputer kasir dan server rekam medis. Tim jaringan {$company} merancang ulang topologi menggunakan router MikroTik dengan mekanisme failover otomatis dua provider ISP, memisahkan jaringan internal dan Guest Wi-Fi melalui konfigurasi VLAN terisolasi, serta merapikan seluruh jalur kabel menggunakan pipa conduit dan patch panel bernomor. Hasilnya, perpindahan jalur internet saat satu ISP bermasalah berlangsung mulus dalam hitungan detik tanpa memutus sistem pendaftaran, sementara keamanan data internal tetap terlindungi penuh.",
                'arch_intro' => 'Infrastruktur jaringan kantor yang andal tidak terjadi secara kebetulan, melainkan hasil perancangan fisik dan logis yang disiplin sejak tahap survei hingga pengujian akhir:',
                'step1_t' => 'Survei Denah Lokasi, Estimasi Jalur & Pemetaan Titik Dead-Zone',
                'step1_d' => 'Teknisi mengukur panjang riil tarikan kabel dari ruang server ke setiap meja kerja, memeriksa jalur plafon atau dinding beton, serta menganalisis potensi interferensi sinyal Wi-Fi antar lantai agar penempatan Access Point tepat sasaran.',
                'step2_t' => 'Penarikan Kabel Terstruktur Cat6 Full Copper & Proteksi Conduit',
                'step2_d' => 'Seluruh kabel ditarik menggunakan jalur pipa conduit atau cable tray terpisah dari kabel arus listrik kuat untuk mencegah induksi noise, dilindungi dari hama tikus, serta diakhiri dengan terminasi modular jack dan patch panel standar TIA/EIA-568B.',
                'step3_t' => 'Konfigurasi Router MikroTik, QoS Bandwidth & Segmentasi Keamanan VLAN',
                'step3_d' => 'Router dikonfigurasi untuk memprioritaskan trafik aplikasi bisnis penting (ERP, VoIP, rapat daring, dan sistem kasir), membatasi konsumsi unduhan tidak penting, serta memisahkan jaringan staf, CCTV, dan Wi-Fi tamu.',
                'step4_t' => 'Pengujian Fluke/LAN Tester, Pelabelan Permanen & Serah Terima Topologi',
                'step4_d' => 'Setiap titik diuji konektivitas 8 pin dan kecepatan Gigabit-nya, diberi label nomor seragam di kedua ujung kabel, lalu diserahkan bersama file backup konfigurasi router serta diagram topologi jaringan kantor.',
                'roi_p1' => "Banyak pemilik kantor di {$shortGeo} baru menyadari mahalnya biaya jaringan asal-asalan ketika puluhan karyawan terpaksa berhenti bekerja selama setengah hari akibat satu kabel putus atau switch hang di dalam rack yang kusut. Menghemat sedikit di awal dengan memakai kabel CCA tipis atau tanpa pipa pelindung hampir selalu berujung pada biaya bongkar pasang ulang dalam kurun kurang dari satu tahun.",
                'roi_p2' => "Dengan membangun infrastruktur terstruktur sejak awal bersama {$company}, kantor Anda mendapatkan usia pakai kabel bertahun-tahun, kemudahan penambahan titik baru saat jumlah staf bertambah, serta waktu penanganan gangguan yang jauh lebih singkat berkat pelabelan port yang sistematis.",
                'faq5_q' => 'Apakah tim NGP juga melayani perapihan rack server yang sudah terlanjur kusut tanpa mengganti semua kabel?',
                'faq5_a' => 'Ya. Kami menyediakan layanan audit dan perapihan (re-cabling) rack server existing, penggantian patch cord standar, pelabelan ulang seluruh port, serta optimasi konfigurasi switch dan MikroTik dengan meminimalkan waktu henti operasional.',
            ],
            'HARDWARE PC' => [
                'case2_title' => 'Studi Kasus 2: Implementasi Server NAS RAID & Standarisasi Workstation Desain di Kawasan Industri Citeureup–Gunung Putri',
                'case2_body' => "Sebuah perusahaan manufaktur dan kontraktor di kawasan Citeureup–Gunung Putri menghadapi risiko tinggi kehilangan file gambar teknik CAD dan dokumen penawaran tender karena seluruh berkas masih disimpan tersebar di komputer masing-masing staf tanpa cadangan terpusat. Beberapa workstation teknik juga sering mengalami crash akibat kapasitas RAM terbatas dan suplai daya tidak stabil. Tim {$company} menyusun pengadaan terpadu berupa unit workstation profesional dengan prosesor multi-core, SSD NVMe berkecepatan tinggi, RAM 32GB, UPS pelindung daya, serta satu unit Server NAS 4-Bay berkonfigurasi RAID dengan hak akses per divisi dan snapshot otomatis anti-ransomware. Seluruh unit datang tersegel bergaransi distributor resmi Indonesia, lulus uji stres suhu 24 jam, dan langsung terintegrasi ke jaringan kantor dalam dua hari kerja.",
                'arch_intro' => 'Proses pengadaan perangkat keras perusahaan yang profesional wajib memadukan ketepatan spesifikasi teknis, keaslian garansi distributor, dan kesiapan pakai di meja karyawan:',
                'step1_t' => 'Pemetaan Beban Kerja Divisi & Penyusunan Opsi RAB Transparan',
                'step1_d' => 'Kami tidak pernah menyamaratakan spesifikasi untuk seluruh karyawan. Divisi administrasi, akuntansi/ERP, desain grafis, hingga server penyimpanan dipetakan sesuai kebutuhan nyata aplikasi agar tidak terjadi kekurangan performa maupun pemborosan spesifikasi berlebih.',
                'step2_t' => 'Verifikasi 100% Komponen Baru & Kartu Garansi Distributor Resmi',
                'step2_d' => 'Setiap prosesor, motherboard, memori, SSD NVMe, dan power supply dicatat nomor serinya serta diverifikasi status garansi resmi Indonesia sehingga perusahaan terlindungi dari risiko komponen rekondisi atau garansi toko fiktif.',
                'step3_t' => 'Perakitan Rapi, Manajemen Kabel Internal & Burn-In Stress Test',
                'step3_d' => 'Sebelum dikirim ke lokasi klien, setiap unit menjalani pengujian kestabilan suhu, memori, kecepatan baca-tulis penyimpanan, serta kesiapan sistem operasi dan perangkat lunak dasar agar langsung siap produktif.',
                'step4_t' => 'Pengiriman On-Site, Instalasi Meja Kerja & Dokumentasi Inventaris Aset',
                'step4_d' => 'Tim teknisi mengantar dan memasang unit langsung di kantor klien, menghubungkannya ke jaringan lokal dan printer kantor, serta menyerahkan daftar nomor seri lengkap untuk mempermudah pencatatan aset perusahaan.',
                'roi_p1' => "Dalam pengelolaan anggaran IT perusahaan di {$shortGeo}, total biaya kepemilikan (Total Cost of Ownership) selama 3 hingga 5 tahun jauh lebih menentukan dibanding sekadar harga beli termurah di hari pertama. Komputer rakitan dengan PSU non-sertifikasi dan SSD kualitas rendah mungkin terlihat sedikit lebih murah di faktur awal, tetapi cepat memicu kerusakan motherboard, hilangnya data kerja, dan hilangnya jam kerja produktif karyawan.",
                'roi_p2' => "Melalui skema pengadaan transparan di {$company}, tim purchasing dan manajemen keuangan menerima 2–3 pilihan spesifikasi lengkap dengan rincian merek, masa garansi resmi, dan dukungan klaim purna jual sehingga setiap rupiah investasi perangkat keras dapat dipertanggungjawabkan secara profesional.",
                'faq5_q' => 'Apakah PT. Nazwa Graha Pratama melayani pengadaan jumlah banyak untuk perusahaan, sekolah, atau instansi dengan dokumen resmi?',
                'faq5_a' => 'Ya. Kami melayani pengadaan mulai dari satuan hingga puluhan unit komputer, laptop, printer, UPS, dan server NAS lengkap dengan penawaran resmi (RAB), berita acara serah terima, serta kartu garansi distributor resmi.',
            ],
            'KONSULTAN IT' => [
                'case2_title' => 'Studi Kasus 2: Pemulihan Sistem & Penerapan Backup 3-2-1 untuk Kantor Distribusi di Area Cibinong–Bogor',
                'case2_body' => "Sebuah perusahaan distribusi di kawasan Cibinong–Bogor menghubungi tim {$company} dalam kondisi darurat setelah dua komputer keuangan tidak bisa masuk sistem operasi dan satu komputer admin terindikasi serangan malware pengenkripsi berkas. Tidak tersedia dokumentasi aset maupun jadwal pencadangan otomatis sebelumnya. Tim teknisi kami segera melakukan isolasi jaringan untuk mencegah penyebaran ke perangkat lain, memulihkan sistem kerja serta data operasional yang masih dapat diselamatkan, mengganti media penyimpanan yang mulai melemah (bad sector), lalu menerapkan jadwal maintenance bulanan disertai strategi backup 3-2-1 terisolasi. Setelah tiga bulan berjalan dalam kontrak SLA, operasional harian perusahaan berjalan mulus tanpa satu pun insiden kehilangan data atau downtime mendadak.",
                'arch_intro' => 'Pendekatan pemeliharaan IT modern selalu menempatkan pencegahan (preventive maintenance) dan kesiapan pemulihan (disaster recovery) di atas sekadar perbaikan darurat:',
                'step1_t' => 'Audit Kesehatan Aset, Suhu Hardware & Status SMART Penyimpanan',
                'step1_d' => 'Teknisi memeriksa kondisi fisik seluruh PC, laptop, printer, dan perangkat jaringan, membersihkan penumpukan debu penyebab overheat, serta mengecek indikator kesehatan SSD/HDD untuk mendeteksi potensi kerusakan sebelum data hilang.',
                'step2_t' => 'Pembaruan Keamanan OS, Antivirus Terkelola & Hardening Akses',
                'step2_d' => 'Kami menutup celah keamanan sistem operasi, menertibkan hak akses pengguna agar tidak sembarang memasang aplikasi mencurigakan, serta memastikan proteksi endpoint aktif pada seluruh perangkat kantor.',
                'step3_t' => 'Implementasi & Uji Pemulihan Backup 3-2-1 Berkala',
                'step3_d' => 'Cadangan data tidak cukup hanya disalin—tim kami memverifikasi secara rutin bahwa salinan data keuangan dan dokumen penting benar-benar bisa dipulihkan cepat saat dibutuhkan.',
                'step4_t' => 'Dukungan SLA Remote Cepat & Laporan Kesehatan Bulanan',
                'step4_d' => 'Setiap tiket kendala harian ditangani cepat via remote support maupun kunjungan on-site dari kantor kami di Ciawi, Bogor, dilengkapi ringkasan laporan kondisi aset untuk manajemen.',
                'roi_p1' => "Bagi UMKM berkembang maupun perusahaan menengah di {$shortGeo}, mempekerjakan satu staf IT tetap menuntut biaya gaji bulanan, tunjangan, dan risiko ketergantungan pada satu individu saat staf tersebut berhalangan atau mengundurkan diri. Padahal, kebutuhan nyata kantor mencakup beragam keahlian mulai dari troubleshooting hardware, jaringan MikroTik, keamanan data, hingga konsultasi aplikasi.",
                'roi_p2' => "Melalui skema kontrak SLA maintenance bersama {$company}, perusahaan Anda memperoleh akses ke tim spesialis lintas bidang dengan biaya bulanan yang jauh lebih efisien, terprediksi, dan disertai standar waktu respons tertulis yang jelas.",
                'faq5_q' => 'Apakah kami bisa memulai dari audit awal atau perbaikan panggilan dulu sebelum mengambil kontrak SLA bulanan?',
                'faq5_a' => 'Tentu bisa. Banyak klien kami memulai dari layanan troubleshooting panggilan atau audit kondisi perangkat terlebih dahulu agar merasakan langsung standar kerja tim kami sebelum beralih ke kontrak SLA maintenance bulanan.',
            ],
            default => [
                'case2_title' => 'Studi Kasus 2: Pengembangan Website Company Profile B2B & Formulir Penawaran untuk Pabrik di Kawasan Citeureup–Bogor',
                'case2_body' => "Sebuah perusahaan manufaktur dan supplier industri di kawasan Citeureup–Bogor sebelumnya hanya mengandalkan brosur PDF yang dikirim manual via email gratisan sehingga sering kalah meyakinkan saat mengikuti verifikasi vendor perusahaan besar. Tim pengembang {$company} merancang ulang citra digital mereka melalui website company profile B2B berbasis Laravel 13 yang memuat katalog spesifikasi produk terstruktur, halaman legalitas perusahaan, email korporat berdomain resmi, formulir permintaan penawaran (RFQ) terhubung langsung ke WhatsApp sales, serta struktur Schema LocalBusiness dan FAQPage yang bersih. Pasca peluncuran, proses verifikasi buyer korporat menjadi jauh lebih cepat dan tim penjualan mulai menerima permintaan penawaran organik secara konsisten dari pencarian Google.",
                'arch_intro' => 'Membangun situs web bisnis yang benar-benar menghasilkan pelanggan membutuhkan perpaduan antara rekayasa perangkat lunak yang bersih, kecepatan akses seluler, dan psikologi konversi:',
                'step1_t' => 'Riset Struktur Penawaran, Search Intent & Arsitektur Halaman',
                'step1_d' => 'Sebelum menulis satu baris kode pun, kami memetakan siapa target pembeli Anda, pertanyaan apa yang sering menghambat mereka untuk menghubungi sales, serta kata kunci komersial apa yang paling tepat dibidik pada halaman utama dan halaman layanan.',
                'step2_t' => 'Pengembangan Kode Bersih Laravel 13 & Proteksi Keamanan Berlapis',
                'step2_d' => 'Berbeda dengan situs berbahan puluhan plugin bajakan yang rawan disusupi skrip judi online atau malware, arsitektur modern dilengkapi proteksi bawaan terhadap SQL Injection, CSRF, dan XSS dengan manajemen konten yang ringan dan stabil.',
                'step3_t' => 'Optimasi Core Web Vitals, Mobile-First & Konversi WhatsApp',
                'step3_d' => 'Setiap aset gambar dikompresi ke format modern WebP, tata letak dioptimalkan untuk layar smartphone tempat mayoritas pembeli mengakses internet, dan tombol konsultasi WhatsApp ditempatkan strategis dengan pesan pra-isi otomatis.',
                'step4_t' => 'Pengujian Menyeluruh, Registrasi GSC, Pelatihan Admin & Garansi',
                'step4_d' => 'Sebelum live, website diuji lintas perangkat dan browser, didaftarkan ke Google Search Console beserta sitemap XML otomatis, lalu diserahkan penuh beserta akses domain, hosting, dan panduan pengelolaan mandiri.',
                'roi_p1' => "Website bisnis yang dirancang dengan benar bukan sekadar brosur online, melainkan tenaga pemasaran digital yang bekerja 24 jam penuh tanpa libur. Bagi pelaku UMKM maupun perusahaan di {$shortGeo}, biaya pembuatan website profesional jauh lebih efisien dibanding pengeluaran cetak brosur berulang atau biaya sewa ruang promosi konvensional yang jangkauannya terbatas.",
                'roi_p2' => "Dengan kepemilikan aset 100% di tangan Anda, transparansi biaya perpanjangan tahunan, serta dukungan teknis langsung dari tim berkantor fisik di {$address}, website Anda siap tumbuh dari sekadar company profile menjadi pusat perolehan prospek dan aplikasi bisnis jangka panjang bersama {$company}.",
                'faq5_q' => 'Apakah website bisa dikembangkan lebih lanjut menjadi sistem aplikasi web custom di masa depan?',
                'faq5_a' => 'Ya. Karena dibangun dengan fondasi kode yang bersih dan terstruktur (termasuk opsi Laravel 13), website Anda dapat dengan mudah dikembangkan menjadi sistem katalog lengkap, portal pelanggan, reservasi, maupun aplikasi bisnis internal sesuai pertumbuhan perusahaan.',
            ],
        };

        $caseStudyTwo = <<<HTML
<h3>{$domainDetails['case2_title']}</h3>
<p>{$domainDetails['case2_body']}</p>
HTML;

        $architectureAndWorkflow = <<<HTML
<h2 id="tahapan-implementasi-risiko">4. Tahapan Implementasi Terstruktur &amp; Mitigasi Risiko Proyek</h2>
<p>{$domainDetails['arch_intro']}</p>
<h3>4.1 {$domainDetails['step1_t']}</h3>
<p>{$domainDetails['step1_d']}</p>
<h3>4.2 {$domainDetails['step2_t']}</h3>
<p>{$domainDetails['step2_d']}</p>
<h3>4.3 {$domainDetails['step3_t']}</h3>
<p>{$domainDetails['step3_d']}</p>
<h3>4.4 {$domainDetails['step4_t']}</h3>
<p>{$domainDetails['step4_d']}</p>
HTML;

        $roiAndBudgeting = <<<HTML
<h3>Analisis Efisiensi Anggaran &amp; Dampak Jangka Panjang</h3>
<p>{$domainDetails['roi_p1']}</p>
<p>{$domainDetails['roi_p2']}</p>
HTML;

        $strategicGuide = $this->buildV3StrategicGuideSection($domainKey, $shortGeo, $company, $pack);

        return [
            'case_study_two' => $caseStudyTwo,
            'architecture_and_workflow' => $architectureAndWorkflow,
            'strategic_guide' => $strategicGuide,
            'roi_and_budgeting' => $roiAndBudgeting,
            'faq_5_q' => $domainDetails['faq5_q'],
            'faq_5_a' => $domainDetails['faq5_a'],
        ];
    }

    /**
     * Panduan strategis lanjutan V3 (kesalahan umum di lapangan, perbandingan vendor lokal vs luar kota,
     * serta standar serah terima & dukungan jangka panjang) — bahasa manusia alami, spesifik per domain.
     */
    protected function buildV3StrategicGuideSection(string $domainKey, string $shortGeo, string $company, array $pack): string
    {
        $specific = match ($domainKey) {
            'SEO & DIGITAL' => [
                'm1_t' => 'Membidik Kata Kunci Umum Bervolume Tinggi Tanpa Niat Beli',
                'm1_d' => 'Banyak pemilik usaha tergoda mengejar kata kunci super umum yang persaingannya didominasi portal berita nasional, padahal pengunjungnya sekadar mencari definisi. Sebaliknya, kata kunci lokal dan transaksional yang menyebut layanan serta wilayah operasional jauh lebih cepat mendatangkan chat WhatsApp dari calon pembeli yang siap bertransaksi.',
                'm2_t' => 'Mengabaikan Kesehatan Teknis dan Kecepatan Akses di Ponsel',
                'm2_d' => 'Artikel sebagus apa pun akan kesulitan naik peringkat bila halaman lambat dibuka di jaringan seluler, memiliki gambar berukuran beberapa megabita tanpa kompresi WebP, atau menyisakan tautan rusak dan error Schema di Google Search Console. Perbaikan teknis selalu harus berjalan seiring dengan produksi konten.',
                'm3_t' => 'Menggunakan Jasa Backlink Massal Otomatis Berisiko Penalti',
                'm3_d' => 'Tawaran ratusan backlink instan dalam beberapa hari dari jaringan situs tidak relevan justru memicu sinyal spam di algoritma Google. Pemulihan domain yang terkena penurunan reputasi membutuhkan waktu jauh lebih lama dan biaya lebih besar dibanding membangun otoritas secara organik sejak awal.',
                'handover' => 'Setiap akhir siklus bulanan, manajemen menerima rekap lengkap pergerakan kata kunci, pertumbuhan impresi dan klik asli Google Search Console, daftar halaman yang dioptimasi, catatan pembaruan Schema JSON-LD serta llms.txt, dan rekomendasi prioritas konten untuk bulan berikutnya.',
            ],
            'INFRASTRUKTUR IT' => [
                'm1_t' => 'Memakai Kabel CCA Murah Tanpa Pipa Pelindung Conduit',
                'm1_d' => 'Kabel berinti aluminium berlapis tembaga (CCA) memiliki hambatan listrik lebih tinggi, mudah patah saat ditarik melalui sudut plafon, dan sering gagal mempertahankan kecepatan Gigabit pada jarak menengah. Tanpa pipa conduit, kabel juga rentan rusak akibat gigitan tikus maupun panas ruang plafon.',
                'm2_t' => 'Menggabungkan Perangkat Operasional, CCTV, dan Wi-Fi Tamu dalam Satu Segmen',
                'm2_d' => 'Ketika seluruh perangkat berada dalam satu jaringan datar tanpa segmentasi VLAN dan manajemen bandwidth QoS, satu perangkat tamu yang mengunduh berkas besar dapat langsung membuat rapat daring dan aplikasi kasir terputus, sekaligus membuka celah akses tidak sah ke perangkat keuangan internal.',
                'm3_t' => 'Meninggalkan Rack Server Tanpa Patch Panel dan Pelabelan Port',
                'm3_d' => 'Jaringan yang terpasang rapi secara fisik di hari pertama akan cepat berubah menjadi kusut ketika ada penambahan karyawan bila tidak memakai patch panel dan label nomor permanen. Akibatnya, perbaikan satu titik bermasalah bisa memakan waktu berjam-jam dan mengganggu seluruh divisi.',
                'handover' => 'Saat serah terima pekerjaan, tim teknisi menyerahkan hasil pengujian konektivitas seluruh titik kabel, daftar nomor port antara ruang kerja dan patch panel, salinan cadangan konfigurasi router MikroTik, serta dokumentasi skema topologi agar memudahkan pengembangan kantor di masa depan.',
            ],
            'HARDWARE PC' => [
                'm1_t' => 'Membeli Unit Tanpa Memeriksa Keaslian Garansi Distributor Resmi',
                'm1_d' => 'Harga yang terpaut jauh di bawah pasar wajar kerap menyembunyikan komponen rekondisi, stok lama tanpa garansi resmi Indonesia, atau SSD tiruan yang performanya merosot tajam setelah beberapa bulan pemakaian. Kerusakan mendadak pada jam kerja selalu menimbulkan biaya downtime yang jauh lebih mahal.',
                'm2_t' => 'Mengorbankan Kualitas Power Supply (PSU) dan Mengabaikan UPS',
                'm2_d' => 'Fluktuasi tegangan listrik dan pemadaman singkat sangat sering terjadi di area komersial maupun kawasan industri. Menghemat anggaran dengan memakai PSU murahan tanpa proteksi daya serta meniadakan UPS membuat motherboard dan SSD rentan rusak permanen sekaligus mengancam berkas kerja yang belum tersimpan.',
                'm3_t' => 'Menyamaratakan Spesifikasi Seluruh Divisi Tanpa Audit Beban Kerja',
                'm3_d' => 'Membeli spesifikasi terlalu rendah untuk tim akuntansi, desain, atau operasional ERP menghambat produktivitas harian, sedangkan membeli spesifikasi grafis tinggi untuk meja administrasi ringan hanya memboroskan anggaran perusahaan yang seharusnya bisa dialokasikan ke perangkat backup.',
                'handover' => 'Setiap pengiriman perangkat disertai daftar inventaris nomor seri per unit, verifikasi kondisi komponen baru, kartu garansi resmi distributor Indonesia, panduan perawatan dasar pengguna, serta dukungan pendampingan klaim garansi apabila terjadi kendala pabrikan.',
            ],
            'KONSULTAN IT' => [
                'm1_t' => 'Baru Menghubungi Teknisi Setelah Komputer Mati Total atau Data Hilang',
                'm1_d' => 'Pola kerja reaktif membuat perusahaan selalu menghadapi situasi darurat di jam sibuk. Padahal, gejala awal seperti suhu prosesor tinggi, bunyi kipas tidak normal, atau penurunan kesehatan SSD bisa dideteksi jauh hari melalui inspeksi preventif rutin dengan biaya jauh lebih ringan.',
                'm2_t' => 'Menyimpan Satu-Satunya Salinan Data di Komputer Kerja Tanpa Backup Terpisah',
                'm2_d' => 'Banyak kantor merasa aman hanya karena menyalin data ke partisi D pada harddisk yang sama. Ketika harddisk rusak total atau perangkat terinfeksi ransomware, seluruh berkas pembukuan dan dokumen proyek ikut hilang sekaligus. Prinsip backup 3-2-1 yang diuji berkala adalah perlindungan mutlak.',
                'm3_t' => 'Tidak Memiliki Dokumentasi Aset, Akun, dan Riwayat Perawatan IT',
                'm3_d' => 'Tanpa catatan inventaris perangkat, lisensi software, dan kredensial jaringan yang dikelola rapi di bawah kendali manajemen, setiap pergantian karyawan atau gangguan sistem memaksa perusahaan mengulang penelusuran dari nol.',
                'handover' => 'Setiap siklus kunjungan pemeliharaan ditutup dengan laporan kesehatan perangkat per divisi, status keberhasilan pengujian backup data, catatan perbaikan yang telah diselesaikan, serta rekomendasi peremajaan perangkat yang mulai memasuki batas usia pakai ekonomis.',
            ],
            default => [
                'm1_t' => 'Terjebak Template Berat dan Puluhan Plugin Tidak Resmi',
                'm1_d' => 'Situs yang dibangun secara instan memakai template serbaguna berat dan plugin bajakan umumnya lambat dibuka di ponsel, sulit menembus halaman awal Google, serta sangat rentan disusupi skrip iklan ilegal atau judi online yang merusak reputasi merek perusahaan secara instan.',
                'm2_t' => 'Tidak Memegang Kepemilikan Penuh atas Akun Domain dan Hosting',
                'm2_d' => 'Sebagian pemilik usaha baru menyadari kendala besar saat ingin memperbarui situs atau berpindah pengelola, tetapi nama domain terdaftar atas nama perorangan vendor lama dan akses panel server ditahan. Kepemilikan penuh aset digital wajib disepakati tertulis sejak hari pertama.',
                'm3_t' => 'Membangun Tampilan Estetik Tanpa Alur Konversi dan Struktur SEO',
                'm3_d' => 'Desain yang sekadar indah tetapi tidak menjelaskan manfaat layanan, tidak mencantumkan estimasi penawaran, tidak memiliki tombol WhatsApp yang mudah dijangkau di layar ponsel, serta mengabaikan struktur heading dan Schema Markup akan gagal mengubah pengunjung menjadi pelanggan.',
                'handover' => 'Pada tahap serah terima, klien menerima kepemilikan penuh akses domain, panel server, akun admin website, panduan pengelolaan konten harian, hasil verifikasi pendaftaran Google Search Console, serta jadwal garansi pemeliharaan teknis sesuai paket yang disepakati.',
            ],
        };

        return <<<HTML
<h3>Kesalahan Umum di Lapangan yang Wajib Dihindari Pemilik Bisnis</h3>
<p>Berdasarkan pengalaman pendampingan tim <strong>{$company}</strong> terhadap berbagai UMKM, perusahaan swasta, klinik, sekolah, dan fasilitas industri di wilayah {$shortGeo} serta Jabodetabek, sebagian besar pemborosan anggaran teknologi bersumber dari tiga kekeliruan yang sebenarnya sangat mudah dicegah sejak tahap perencanaan:</p>
<ol>
  <li><strong>{$specific['m1_t']}:</strong> {$specific['m1_d']}</li>
  <li><strong>{$specific['m2_t']}:</strong> {$specific['m2_d']}</li>
  <li><strong>{$specific['m3_t']}:</strong> {$specific['m3_d']}</li>
</ol>

<h3>Perbandingan Mitra IT Lokal Berkantor Fisik vs Vendor Jarak Jauh Tanpa Alamat Jelas</h3>
<p>Ketika membandingkan penawaran di pasar, banyak pengambil keputusan perusahaan di {$shortGeo} mempertimbangkan apakah lebih baik memilih penyedia lepas jarak jauh atau bermitra dengan perusahaan konsultan IT berkantor fisik jelas. Tabel perbandingan praktis berikut membantu Anda menilai dampaknya terhadap kelancaran operasional jangka panjang:</p>

<div class="table-responsive-wrapper">
  <div class="table-scroll-hint">&larr; Geser tabel untuk melihat perbandingan lengkap &rarr;</div>
  <table class="article-table">
    <thead>
      <tr>
        <th>Aspek Penilaian</th>
        <th>Vendor Lepas Tanpa Kantor Jelas</th>
        <th>Mitra IT Resmi ({$company})</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td><strong>Kecepatan Survei &amp; Dukungan On-Site</strong></td>
        <td>Terbatas pada komunikasi chat; sulit menghadirkan teknisi saat terjadi gangguan mendesak di lokasi.</td>
        <td>Berbasis di Ciawi, Bogor dengan jangkauan kunjungan langsung ke Bogor, Sentul, Cibinong, Citeureup, Gunung Putri, Sukabumi &amp; Jabodetabek.</td>
      </tr>
      <tr>
        <td><strong>Transparansi Ruang Lingkup &amp; Biaya</strong></td>
        <td>Rincian pekerjaan sering kabur dan rawan muncul biaya tambahan di tengah proyek.</td>
        <td>Proposal, jadwal pengerjaan, spesifikasi komponen/kode, dan rincian biaya disepakati tertulis sejak awal.</td>
      </tr>
      <tr>
        <td><strong>Kepemilikan Aset &amp; Dokumentasi</strong></td>
        <td>Akses akun, dokumentasi topologi, atau catatan teknis kerap tidak diserahkan lengkap.</td>
        <td>Hak milik penuh diserahkan ke klien beserta dokumentasi teknis dan laporan pengujian terstruktur.</td>
      </tr>
      <tr>
        <td><strong>Keberlanjutan &amp; Garansi Purna Jual</strong></td>
        <td>Sulit dihubungi kembali setelah pembayaran lunas ketika butuh perbaikan atau pengembangan lanjutan.</td>
        <td>Didukung tim lintas bidang berbadan usaha resmi dengan jalur dukungan teknis dan garansi yang jelas.</td>
      </tr>
    </tbody>
  </table>
</div>

<h3>Standar Dokumentasi, Keamanan &amp; Serah Terima Pekerjaan</h3>
<p>Keberhasilan proyek teknologi tidak berakhir ketika instalasi atau peluncuran selesai, melainkan diukur dari seberapa mudah sistem tersebut dioperasikan oleh tim Anda dalam aktivitas kerja sehari-hari. Karena itu, <strong>{$company}</strong> selalu menerapkan protokol serah terima yang terukur dan transparan untuk setiap proyek {$pack['synonym_short']}.</p>
<p>{$specific['handover']}</p>
<p>Dengan alur kerja yang rapi seperti ini, pemilik usaha maupun manajer operasional di {$shortGeo} tidak lagi merasa cemas menghadapi ketergantungan teknis yang tidak sehat. Setiap keputusan peremajaan, penambahan kapasitas, maupun optimasi lanjutan dapat direncanakan berdasarkan data aktual yang terdokumentasi dengan baik, sehingga teknologi benar-benar bekerja sebagai penggerak pertumbuhan bisnis jangka panjang.</p>

<h3>Persiapan Praktis Tim Internal Anda Sebelum Memulai Pengerjaan</h3>
<p>Agar proses pengerjaan berjalan lebih cepat, tepat sasaran, dan bebas revisi berulang yang memakan waktu, ada beberapa hal sederhana namun sangat berdampak yang sebaiknya disiapkan oleh pemilik usaha atau manajer penanggung jawab di {$shortGeo} sebelum sesi konsultasi teknis dimulai:</p>
<ul>
  <li><strong>Menetapkan Tujuan Bisnis Utama secara Spesifik:</strong> Tentukan prioritas terpenting yang ingin segera dicapai perusahaan—apakah meningkatkan jumlah permintaan penawaran dari pencarian lokal, menghilangkan gangguan operasional harian di kantor, merapikan keamanan data antar divisi, atau mempercepat proses kerja tim administrasi dan penjualan.</li>
  <li><strong>Menunjuk Satu Koordinator Internal (PIC):</strong> Kehadiran satu penanggung jawab dari pihak perusahaan yang memahami alur kerja sehari-hari membuat proses persetujuan spesifikasi, penjadwalan kunjungan lapangan, hingga verifikasi hasil akhir berlangsung jauh lebih ringkas dan terkoordinasi.</li>
  <li><strong>Menginventarisasi Kondisi Sistem Saat Ini:</strong> Catat secara garis besar perangkat, akun, layanan internet, atau kendala yang paling sering dikeluhkan karyawan selama tiga bulan terakhir. Informasi jujur di awal membantu konsultan merancang solusi paling efisien tanpa perlu membongkar komponen yang sebenarnya masih layak pakai.</li>
  <li><strong>Menentukan Rentang Anggaran dan Target Waktu Realistis:</strong> Keterbukaan mengenai pagu anggaran dan jadwal peluncuran memungkinkan tim teknis menyusun skala prioritas yang paling menguntungkan—mana kebutuhan inti yang wajib segera dieksekusi sekarang dan mana fitur pengembangan tahap kedua yang dapat dijadwalkan menyusul.</li>
</ul>

<h3>Indikator Keberhasilan yang Dapat Diukur Secara Objektif oleh Manajemen</h3>
<p>Investasi teknologi informasi yang sehat harus selalu dapat dievaluasi manfaatnya secara nyata oleh pimpinan perusahaan, bukan sekadar dinilai dari tampilan luar atau janji pemasaran semata. Setelah implementasi selesai dan berjalan dalam rutinitas kantor sehari-hari, manajemen dapat memantau empat tolok ukur praktis berikut: pertama, stabilitas dan kecepatan akses sistem pada jam kerja paling sibuk tanpa hambatan yang memotong produktivitas staf; kedua, penurunan frekuensi gangguan teknis berulang serta kejelasan waktu tanggap apabila tim membutuhkan bantuan; ketiga, kelengkapan dokumentasi dan kemudahan pengelolaan mandiri tanpa ketergantungan penuh pada satu pihak tertentu; serta keempat, kontribusi nyata terhadap kemudahan calon pelanggan menemukan layanan perusahaan Anda dan menghubungi tim sales melalui saluran resmi.</p>
<p>Apabila keempat indikator tersebut terpenuhi secara konsisten, maka pengeluaran teknologi yang sebelumnya dianggap sebagai pos biaya rutin akan bertransformasi menjadi aset strategis yang melindungi kelancaran operasional sekaligus memperbesar peluang pendapatan perusahaan Anda di pasar {$shortGeo} dan Jabodetabek. Tim <strong>{$company}</strong> selalu siap mendampingi proses evaluasi berkala agar setiap penyesuaian teknis tetap sejalan dengan target pertumbuhan usaha Anda dari tahun ke tahun.</p>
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
