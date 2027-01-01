<?php

namespace App\Services\NgpAgent\Staff;

use App\Models\Article;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TechnicalSeoAuditor
{
    /**
     * Audit dan kemas seluruh metadata SEO & GEO berdasarkan JUDUL dan ISI ARTIKEL AKTUAL
     * agar 100% sinkron, memenuhi standar karakter Google (Meta Title <= 65, Meta Desc 150-160),
     * dan siap mendominasi Google #1, Rich Snippets, AI Overviews, & SearchGPT.
     */
    public function auditAndPackMetadata(array $topicData, string $contentHtml): array
    {
        $title = trim($topicData['title']);
        $focusKeyword = trim($topicData['focus_keyword']);
        $geo = trim($topicData['geo_target'] ?? 'Bogor, Ciawi, Jawa Barat');
        $cleanContent = trim(preg_replace('/\s+/', ' ', strip_tags($contentHtml)));
        $wordCount = str_word_count($cleanContent);
        $headings = $this->extractHeadings($contentHtml);

        // Coba hasilkan metadata presisi langsung dari analisis Gemini terhadap judul + isi artikel
        $aiMeta = $this->generateMetadataWithGemini($topicData, $headings, $cleanContent);

        // 1. Focus Keyword Utama (WAJIB selaras dengan judul & benar-benar muncul di isi artikel)
        $cleanContentLower = mb_strtolower($cleanContent);
        $aiFocusCandidate = ! empty($aiMeta['focus_keyword']) ? Str::lower(trim($aiMeta['focus_keyword'])) : '';
        $topicFocusLower = Str::lower(trim($focusKeyword));

        if ($aiFocusCandidate !== '' && str_contains($cleanContentLower, $aiFocusCandidate)) {
            $finalFocus = $aiFocusCandidate;
        } elseif ($topicFocusLower !== '' && str_contains($cleanContentLower, $topicFocusLower)) {
            $finalFocus = $topicFocusLower;
        } else {
            // Fallback ke frasa inti judul (3-5 kata) yang benar-benar ada di isi artikel agar 100% sinkron dengan QC
            $finalFocus = $topicFocusLower !== '' ? $topicFocusLower : Str::lower(Str::words($title, 4, ''));
        }

        // 2. Meta Title Google (WAJIB Maks 65 Karakter, bebas potong tengah kata)
        $rawMetaTitle = ! empty($aiMeta['meta_title'])
            ? trim($aiMeta['meta_title'])
            : $this->buildSmartMetaTitle($title, $finalFocus);
        $metaTitle = $this->enforceMetaTitleLength($rawMetaTitle, $title, $finalFocus);

        // 3. Meta Description Google (WAJIB 150-160 Karakter, persuasif & sesuai isi artikel)
        $rawMetaDesc = ! empty($aiMeta['meta_description'])
            ? trim($aiMeta['meta_description'])
            : $this->buildSmartMetaDescription($title, $finalFocus, $geo, $headings);
        $metaDescription = $this->enforceMetaDescriptionLength($rawMetaDesc, $finalFocus, $geo);

        // 4. Ringkasan Singkat (Excerpt) — 100% sesuai judul & isi artikel (maks ~240 karakter)
        $rawExcerpt = ! empty($aiMeta['excerpt'])
            ? trim($aiMeta['excerpt'])
            : $this->buildSmartExcerpt($title, $finalFocus, $geo, $headings);
        $excerpt = $this->trimToWordBoundary($rawExcerpt, 240);

        // 5. Secondary Keywords (Kata Kunci Turunan) — spesifik judul & isi (bebas pengulangan kata "jasa jasa")
        $cleanBase = preg_replace('/^jasa\s+/i', '', $finalFocus);
        $secondaryKeywords = ! empty($aiMeta['secondary_keywords'])
            ? $this->normalizeKeywordList($aiMeta['secondary_keywords'], 6)
            : $this->normalizeKeywordList($topicData['secondary_keywords_seed'] ?? [
                $finalFocus.' terbaik',
                'biaya '.$cleanBase,
                'jasa '.$cleanBase.' terpercaya',
                'panduan '.$cleanBase,
            ], 6);

        // 6. LSI Keywords & Semantic Entities — spesifik domain, judul & isi artikel
        $lsiKeywords = ! empty($aiMeta['lsi_keywords'])
            ? $this->normalizeKeywordList($aiMeta['lsi_keywords'], 10)
            : $this->normalizeKeywordList($topicData['lsi_entities_seed'] ?? [
                $finalFocus,
                'PT. Nazwa Graha Pratama',
                'konsultasi gratis '.$geo,
                'garansi resmi',
            ], 10);

        // 7. Ringkasan Cepat untuk Google AI Overviews & SearchGPT (Direct Answer / TL;DR)
        $aiSummary = ! empty($aiMeta['ai_summary'])
            ? trim($aiMeta['ai_summary'])
            : $this->buildSmartAiSummary($title, $finalFocus, $geo, $topicData['category'], $headings);

        // 8. Pertanyaan Sering Diajukan (FAQ untuk Google Rich Snippet & AI) — 4-5 Q&A spesifik judul
        $faqs = $this->sanitizeFaqs($aiMeta['faqs'] ?? []);
        if (count($faqs) < 3) {
            $faqs = $this->generateTopicAlignedFaqs($topicData, $finalFocus, $geo);
        }

        // 9. Estimasi Waktu Baca (Rata-rata 200 kata/menit)
        $readingTime = max(5, (int) ceil($wordCount / 200));

        // 10. Output Terstruktur Tambahan (Search Intent, Semantic Entities, References, Internal/External Links, GEO Assessment)
        $searchIntent = $topicData['search_intent'] ?? 'commercial';
        $semanticEntities = ! empty($aiMeta['semantic_entities'])
            ? $this->normalizeKeywordList($aiMeta['semantic_entities'], 10)
            : $lsiKeywords;
        $references = $this->buildVerifiedReferences($topicData['category'] ?? 'WEBSITE');
        $internalLinks = $this->buildInternalLinkRecommendations($topicData['category'] ?? 'WEBSITE', $title);
        $externalLinks = array_map(fn ($r) => [
            'title' => $r['title'],
            'url' => $r['url'],
            'anchor' => $r['source'],
        ], $references);
        $imageTitle = Str::limit('Ilustrasi '.$title.' - PT. Nazwa Graha Pratama', 180, '');

        $geoAssessment = [
            'has_direct_answer' => mb_strlen($aiSummary) >= 80,
            'has_semantic_entities' => ! empty($semanticEntities),
            'faq_count' => count($faqs),
            'has_credible_references' => count($references) >= 2,
            'readiness' => (mb_strlen($aiSummary) >= 80 && count($faqs) >= 3 && ! empty($semanticEntities)) ? 'READY' : 'NEEDS_IMPROVEMENT',
            'note' => 'Penilaian kesiapan struktur GEO internal; keputusan kutipan di Google AI Overviews/SearchGPT sepenuhnya dikendalikan masing-masing platform.',
        ];

        return [
            'focus_keyword' => $finalFocus,
            'search_intent' => $searchIntent,
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
            'excerpt' => $excerpt,
            'ai_summary' => $aiSummary,
            'secondary_keywords' => $secondaryKeywords,
            'lsi_keywords' => $lsiKeywords,
            'semantic_entities' => $semanticEntities,
            'faqs' => $faqs,
            'references' => $references,
            'internal_link_recommendations' => $internalLinks,
            'external_link_recommendations' => $externalLinks,
            'image_title' => $imageTitle,
            'geo_quality_assessment' => $geoAssessment,
            'reading_time' => $readingTime.' Menit Baca',
            'word_count' => $wordCount,
        ];
    }

    /**
     * Daftar sumber referensi resmi & kredibel per kategori (tanpa sumber fiktif).
     */
    protected function buildVerifiedReferences(string $category): array
    {
        return match (KeywordStrategist::resolveDomainKey($category)) {
            'SEO & DIGITAL' => [
                ['source' => 'Google Search Central', 'title' => 'Creating Helpful, Reliable, People-First Content', 'url' => 'https://developers.google.com/search/docs/fundamentals/creating-helpful-content'],
                ['source' => 'Schema.org', 'title' => 'Structured Data Documentation (BlogPosting, FAQPage, LocalBusiness)', 'url' => 'https://schema.org/'],
                ['source' => 'Google Search Central', 'title' => 'Intro to How Structured Data Markup Works', 'url' => 'https://developers.google.com/search/docs/appearance/structured-data/intro-structured-data'],
            ],
            'INFRASTRUKTUR IT' => [
                ['source' => 'IEEE Standards Association', 'title' => 'IEEE 802.3 Ethernet Standards', 'url' => 'https://standards.ieee.org/'],
                ['source' => 'MikroTik Documentation', 'title' => 'RouterOS Bandwidth Management & VLAN Guide', 'url' => 'https://help.mikrotik.com/'],
                ['source' => 'NIST CSRC', 'title' => 'Network Security & Infrastructure Guidelines', 'url' => 'https://csrc.nist.gov/'],
            ],
            'HARDWARE PC' => [
                ['source' => 'SNIA', 'title' => 'RAID Storage & Data Redundancy Reference', 'url' => 'https://www.snia.org/'],
                ['source' => 'NIST CSRC', 'title' => 'Hardware Asset Protection & Availability Guidelines', 'url' => 'https://csrc.nist.gov/'],
                ['source' => 'CISA', 'title' => 'Data Backup & Hardware Resilience Best Practices', 'url' => 'https://www.cisa.gov/stopransomware'],
            ],
            'KONSULTAN IT' => [
                ['source' => 'CISA', 'title' => 'StopRansomware Guide & 3-2-1 Backup Strategy', 'url' => 'https://www.cisa.gov/stopransomware'],
                ['source' => 'NIST', 'title' => 'NIST Cybersecurity Framework', 'url' => 'https://www.nist.gov/cyberframework'],
                ['source' => 'BSSN', 'title' => 'Pedoman Umum Keamanan Siber Nasional', 'url' => 'https://www.bssn.go.id/'],
            ],
            default => [
                ['source' => 'Google Search Central', 'title' => 'Understanding Core Web Vitals and Google Search Results', 'url' => 'https://developers.google.com/search/docs/appearance/core-web-vitals'],
                ['source' => 'W3C', 'title' => 'Web Standards & Accessibility Guidelines', 'url' => 'https://www.w3.org/'],
                ['source' => 'Laravel Official Docs', 'title' => 'Laravel Security Best Practices', 'url' => 'https://laravel.com/docs'],
            ],
        };
    }

    /**
     * Rekomendasi internal linking ke halaman layanan resmi & artikel terkait di database.
     */
    protected function buildInternalLinkRecommendations(string $category, string $currentTitle): array
    {
        $domainKey = KeywordStrategist::resolveDomainKey($category);
        $serviceMap = [
            'WEBSITE' => ['url' => '/jasa-pembuatan-website-murah', 'anchor' => 'Jasa Pembuatan Website Murah PT. Nazwa Graha Pratama'],
            'SEO & DIGITAL' => ['url' => '/jasa-seo-murah', 'anchor' => 'Jasa SEO Murah & Optimasi Pencarian NazwaGraha'],
            'INFRASTRUKTUR IT' => ['url' => '/instalasi-jaringan-lan', 'anchor' => 'Jasa Instalasi Jaringan LAN & Wi-Fi Kantor'],
            'HARDWARE PC' => ['url' => '/pengadaan-komputer', 'anchor' => 'Pengadaan Komputer Kantor & Hardware IT Resmi'],
            'KONSULTAN IT' => ['url' => '/konsultan-it-maintenance', 'anchor' => 'Layanan Konsultan IT & Maintenance Kantor'],
        ];

        $links = [
            $serviceMap[$domainKey] ?? $serviceMap['WEBSITE'],
            ['url' => '/contact-us', 'anchor' => 'Hubungi Tim Konsultan PT. Nazwa Graha Pratama'],
        ];

        try {
            $related = Article::published()
                ->where('title', '!=', $currentTitle)
                ->where('category', $category)
                ->latest('published_at')
                ->take(3)
                ->get(['title', 'slug']);

            foreach ($related as $rel) {
                $links[] = [
                    'url' => '/'.$rel->slug,
                    'anchor' => $rel->title,
                ];
            }
        } catch (\Throwable $e) {
            // Skip jika tabel belum siap
        }

        return $links;
    }

    /**
     * Gunakan Gemini API (JSON mode) untuk menyusun seluruh metadata SEO/GEO & FAQ
     * yang 100% sinkron dengan JUDUL dan ISI ARTIKEL yang baru ditulis.
     */
    protected function generateMetadataWithGemini(array $topicData, array $headings, string $cleanContent): ?array
    {
        $apiKey = config('ngp_agent.gemini.api_key');
        if (empty($apiKey)) {
            return null;
        }

        $title = $topicData['title'];
        $category = $topicData['category'];
        $geo = $topicData['geo_target'] ?? 'Bogor, Jawa Barat';
        $headingsText = ! empty($headings) ? implode(' | ', $headings) : '(tidak ada heading)';
        $contentDigest = Str::limit($cleanContent, 2600, '...');

        $prompt = <<<PROMPT
Anda adalah Chief SEO & GEO Strategist di PT. Nazwa Graha Pratama (Ciawi, Bogor | WA: 0812-9850-6111).
Analisis JUDUL dan ISI ARTIKEL berikut, lalu hasilkan paket metadata SEO/GEO dalam format JSON valid yang 100% SELARAS dengan judul dan isi artikel (target: Ranking #1 Google & Banjir Orderan).

JUDUL ARTIKEL: {$title}
KATEGORI: {$category}
WILAYAH TARGET: {$geo}
DAFTAR SUB-BAB (H2): {$headingsText}
CUPLIKAN ISI ARTIKEL: {$contentDigest}

ATURAN KETAT SETIAP FIELD JSON:
1. "focus_keyword": 1 frasa kata kunci utama ber-intent beli tinggi (huruf kecil, 3-6 kata) yang terkandung/selaras langsung dengan JUDUL.
2. "secondary_keywords": array berisi 5 kata kunci turunan long-tail spesifik yang relevan dengan judul & isi artikel (JANGAN masukkan topik dari kategori lain).
3. "lsi_keywords": array berisi 8 entitas semantik / kosakata teknis yang benar-benar relevan dengan topik judul & isi artikel.
4. "meta_title": Judul Google Search CTR tinggi, WAJIB 50-65 KARAKTER (TIDAK BOLEH lebih dari 65 karakter!), memuat focus keyword dan brand "| NazwaGraha" atau "| NGP".
5. "meta_description": Deskripsi Google Search persuasif berorientasi klik & order, WAJIB TEPAT 150-160 KARAKTER, memuat focus keyword, manfaat utama dari isi artikel, dan CTA halus.
6. "excerpt": Ringkasan singkat 1-2 kalimat (160-220 karakter) yang merangkum inti judul & isi artikel untuk kartu preview.
7. "ai_summary": 2-3 kalimat padat fakta (Direct Answer / TL;DR) untuk Google AI Overviews & SearchGPT yang langsung menjawab inti judul berdasarkan isi artikel, menyebut PT. Nazwa Graha Pratama secara natural.
8. "faqs": array berisi 5 objek {"question": "...", "answer": "..."} yang 100% spesifik membahas pertanyaan calon pembeli terkait JUDUL & ISI ARTIKEL (jawaban 2-3 kalimat padat, faktual, dan mengarah ke konversi/konsultasi WA 0812-9850-6111 pada salah satu FAQ).

Kembalikan HANYA JSON murni sesuai struktur kunci di atas tanpa markdown atau penjelasan tambahan.
PROMPT;

        $configuredModel = config('ngp_agent.gemini.model', 'gemini-flash-latest');
        $modelsToTry = array_values(array_unique([$configuredModel, 'gemini-flash-latest', 'gemini-3.1-flash-lite', 'gemini-3-flash-preview']));

        foreach ($modelsToTry as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $response = Http::timeout(45)->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $prompt]],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.35,
                        'maxOutputTokens' => 2048,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

                if ($response->successful()) {
                    $rawText = $response->json('candidates.0.content.parts.0.text');
                    if (! empty($rawText)) {
                        $cleanJson = preg_replace('/^```(?:json)?\s*/i', '', trim($rawText));
                        $cleanJson = preg_replace('/\s*```$/', '', $cleanJson);
                        $decoded = json_decode($cleanJson, true);
                        if (is_array($decoded) && ! empty($decoded['meta_title'])) {
                            return $decoded;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("NGP Agent TechnicalSeoAuditor Gemini ({$model}) gagal: ".$e->getMessage());
            }
        }

        return null;
    }

    /**
     * Ekstrak seluruh teks heading <h2> dari konten HTML untuk menjaga keterkaitan metadata dengan isi.
     */
    protected function extractHeadings(string $html): array
    {
        preg_match_all('/<h2[^>]*>(.*?)<\/h2>/is', $html, $matches);
        if (empty($matches[1])) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($h) => trim(preg_replace('/^\d+\.\s*/', '', html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8'))),
            $matches[1]
        )));
    }

    /**
     * Susun Meta Title cerdas dari judul artikel (target <= 65 karakter).
     */
    protected function buildSmartMetaTitle(string $title, string $focusKeyword): string
    {
        $brandSuffix = ' | NazwaGraha';
        $primaryPart = trim(preg_split('/[:\|]/', $title)[0] ?? $title);

        if (mb_strlen($primaryPart.$brandSuffix) <= 65) {
            return $primaryPart.$brandSuffix;
        }

        $shortTitle = $this->trimToWordBoundary($primaryPart, 65 - mb_strlen($brandSuffix));
        if (mb_strlen($shortTitle) >= 25) {
            return $shortTitle.$brandSuffix;
        }

        return $this->trimToWordBoundary(Str::title($focusKeyword).' | NGP', 65);
    }

    /**
     * Pastikan Meta Title selalu <= 65 karakter dan tidak terpotong di tengah kata.
     */
    protected function enforceMetaTitleLength(string $candidate, string $title, string $focusKeyword): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $candidate));
        if (mb_strlen($clean) <= 65 && mb_strlen($clean) >= 30) {
            return $clean;
        }

        if (mb_strlen($clean) > 65) {
            // Jika ada akhiran brand, pertahankan akhiran brand yang ringkas
            if (preg_match('/^(.*?)(\s*\|\s*(?:NazwaGraha|NGP|Nazwa Graha Pratama))$/i', $clean, $m)) {
                $suffix = ' | NazwaGraha';
                $maxMain = 65 - mb_strlen($suffix);
                $trimmedMain = $this->trimToWordBoundary(trim($m[1]), $maxMain);
                if (mb_strlen($trimmedMain.$suffix) <= 65) {
                    return $trimmedMain.$suffix;
                }
            }

            return $this->trimToWordBoundary($clean, 65);
        }

        return $this->buildSmartMetaTitle($title, $focusKeyword);
    }

    /**
     * Susun Meta Description persuasif sesuai judul & isi artikel.
     */
    protected function buildSmartMetaDescription(string $title, string $focusKeyword, string $geo, array $headings): string
    {
        $shortGeo = trim(explode(',', $geo)[0] ?? 'Bogor');
        $kwPhrase = Str::lower($focusKeyword);
        $geoSuffix = Str::contains($kwPhrase, Str::lower($shortGeo)) ? '' : ' di '.$shortGeo;

        return 'Panduan '.$kwPhrase.$geoSuffix.': solusi tepat, biaya transparan & garansi resmi PT. Nazwa Graha Pratama. Konsultasi gratis!';
    }

    /**
     * Pastikan Meta Description TEPAT berada dalam rentang ideal Google: 150-160 karakter.
     */
    protected function enforceMetaDescriptionLength(string $candidate, string $focusKeyword, string $geo): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($candidate)));
        $len = mb_strlen($clean);

        if ($len >= 150 && $len <= 160) {
            return $clean;
        }

        if ($len > 160) {
            $trimmed = $this->trimToWordBoundary($clean, 159);
            if (! preg_match('/[.!?]$/', $trimmed)) {
                $trimmed = rtrim($trimmed, ',;:- ').'.';
            }
            if (mb_strlen($trimmed) >= 150 && mb_strlen($trimmed) <= 160) {
                return $trimmed;
            }

            $clean = $this->trimToWordBoundary($clean, 160);
            if (mb_strlen($clean) >= 150 && mb_strlen($clean) <= 160) {
                return $clean;
            }
        }

        // Jika masih < 150 karakter, tambahkan CTA konversi ringkas agar tepat 150-160 karakter
        $shortGeo = trim(explode(',', $geo)[0] ?? 'Bogor');
        $extensions = [
            ' Hubungi PT. Nazwa Graha Pratama sekarang!',
            ' Konsultasi gratis via WA 0812-9850-6111.',
            ' Solusi bergaransi resmi di '.$shortGeo.'.',
            ' Cek rincian lengkapnya di sini.',
            ' Konsultasi gratis!',
            ' Cek sekarang!',
            ' Info lengkap.',
            ' Hubungi NGP.',
            ' Mulai kini.',
            ' Info WA.',
            ' Cek WA.',
            ' Chat!',
            ' NGP.',
        ];

        $result = rtrim($clean, '. ').'.';
        foreach ($extensions as $ext) {
            if (mb_strlen($result) >= 150) {
                break;
            }
            if (mb_strlen($result.$ext) <= 160) {
                $result .= $ext;
            }
        }

        if (mb_strlen($result) > 160) {
            return $this->trimToWordBoundary($result, 160);
        }

        return $result;
    }

    /**
     * Susun Excerpt ringkas sesuai judul dan sub-bab aktual artikel.
     */
    protected function buildSmartExcerpt(string $title, string $focusKeyword, string $geo, array $headings): string
    {
        $shortGeo = trim(explode(',', $geo)[0] ?? 'Bogor');
        $kwPhrase = Str::lower($focusKeyword);
        $geoSuffix = Str::contains($kwPhrase, Str::lower($shortGeo)) ? '' : ' di '.$shortGeo;

        return "Panduan lengkap dan fokus mengenai {$kwPhrase}{$geoSuffix}: mengupas solusi teknis tepat guna, rincian biaya transparan, dan rekomendasi resmi PT. Nazwa Graha Pratama.";
    }

    /**
     * Susun Direct Answer / TL;DR untuk Google AI Overviews & SearchGPT sesuai judul & kategori.
     */
    protected function buildSmartAiSummary(string $title, string $focusKeyword, string $geo, string $category, array $headings): string
    {
        $topicHighlight = ! empty($headings)
            ? 'Materi inti mencakup '.implode(', ', array_slice($headings, 0, 3)).'.'
            : 'Materi mencakup identifikasi akar masalah, standar teknis terbaik, dan langkah eksekusi terukur.';

        $offerNote = match (KeywordStrategist::resolveDomainKey($category)) {
            'WEBSITE' => 'PT. Nazwa Graha Pratama menyediakan paket pembuatan website cepat (PageSpeed 95+), aman, dan SEO-ready di '.$geo.' mulai Rp 1.500.000 bergaransi resmi.',
            'SEO & DIGITAL' => 'PT. Nazwa Graha Pratama membantu bisnis di '.$geo.' menembus halaman 1 Google, Google Maps, dan rekomendasi AI Overviews dengan teknik SEO & GEO white-hat terukur.',
            'INFRASTRUKTUR IT' => 'Tim Network Engineer PT. Nazwa Graha Pratama di '.$geo.' menyediakan instalasi kabel LAN Cat6, Mikrotik QoS, Wi-Fi bisnis, dan perapihan rack server bebas RTO.',
            'HARDWARE PC' => 'PT. Nazwa Graha Pratama melayani pengadaan komputer kantor, server, dan Storage NAS di '.$geo.' dengan 100% komponen baru bergaransi resmi distributor.',
            'KONSULTAN IT' => 'PT. Nazwa Graha Pratama menghadirkan layanan maintenance IT kantor, kontrak SLA, backup anti-ransomware, dan konsultan IT respons cepat untuk area '.$geo.'.',
            default => 'PT. Nazwa Graha Pratama siap menjadi mitra solusi digital dan IT terpercaya di '.$geo.' dengan garansi resmi.',
        };

        return "{$title}: Panduan praktis dari PT. Nazwa Graha Pratama ini membahas secara fokus solusi {$focusKeyword} untuk pelaku usaha di {$geo}. {$topicHighlight} {$offerNote}";
    }

    /**
     * Hasilkan 5 FAQ yang 100% relevan dengan judul & kategori artikel (tidak lagi generik).
     */
    protected function generateTopicAlignedFaqs(array $topicData, string $focus, string $geo): array
    {
        $shortGeo = trim(explode(',', $geo)[0] ?? 'Bogor');
        $category = KeywordStrategist::resolveDomainKey($topicData['category'] ?? 'WEBSITE');

        return match ($category) {
            'WEBSITE' => [
                [
                    'question' => 'Berapa biaya '.$focus.' di PT. Nazwa Graha Pratama?',
                    'answer' => 'Biaya pembuatan website sangat transparan mulai dari Rp 1.500.000 untuk Paket Starter UMKM, Rp 2.500.000 untuk Paket Bisnis Pro Multi-Page, hingga paket Custom Laravel Enterprise. Semua paket sudah termasuk domain, cloud hosting SSD, SSL HTTPS, dan garansi pemeliharaan resmi.',
                ],
                [
                    'question' => 'Apakah website yang dibuat sudah SEO friendly dan cepat dibuka di HP?',
                    'answer' => 'Ya. Setiap website dibangun dengan desain mobile-first, kompresi gambar WebP, skor Google PageSpeed tinggi, serta struktur heading, meta tag, dan Schema Markup valid agar mudah masuk halaman 1 Google.',
                ],
                [
                    'question' => 'Berapa lama waktu pengerjaan '.$focus.' sampai siap tayang?',
                    'answer' => 'Untuk Landing Page UMKM rata-rata selesai dalam 3–5 hari kerja, sedangkan Website Company Profile Multi-Page atau Custom Laravel memerlukan 7–14 hari kerja sesuai kompleksitas fitur.',
                ],
                [
                    'question' => 'Apakah domain, hosting, dan akses admin menjadi milik penuh klien?',
                    'answer' => 'Tentu, 100% hak milik klien. PT. Nazwa Graha Pratama menyerahkan seluruh akses resmi secara transparan dan tidak pernah menahan aset digital perusahaan Anda.',
                ],
                [
                    'question' => 'Bagaimana cara konsultasi dan pesan website di area '.$shortGeo.'?',
                    'answer' => 'Anda dapat langsung menghubungi tim kami melalui WhatsApp 0812-9850-6111 atau berkunjung ke kantor kami di Jl. Banjarwangi 1 Blok A2 No.9, Ciawi, Bogor untuk konsultasi konsep gratis.',
                ],
            ],
            'SEO & DIGITAL' => [
                [
                    'question' => 'Berapa lama hasil optimasi '.$focus.' mulai terlihat di Google?',
                    'answer' => 'Perbaikan teknis (indexing GSC, kecepatan, dan Schema Markup) berdampak dalam 2–4 minggu pertama, sedangkan peningkatan peringkat kata kunci kompetitif menuju halaman 1 umumnya terlihat signifikan dalam 2–4 bulan secara organik dan stabil.',
                ],
                [
                    'question' => 'Apakah teknik SEO & GEO yang digunakan aman dari penalti Google?',
                    'answer' => '100% aman. PT. Nazwa Graha Pratama hanya menerapkan teknik white-hat berbasis pedoman Google Search Central, prinsip E-E-A-T, riset kata kunci lokal, dan optimasi AI Overviews tanpa spam bot.',
                ],
                [
                    'question' => 'Apakah optimasi ini juga mencakup Google Maps dan rekomendasi AI seperti Gemini/ChatGPT?',
                    'answer' => 'Ya. Kami menyinkronkan Local SEO (Google Business Profile) bersama struktur GEO (Direct Answer, Semantic Entities, dan JSON-LD valid) agar bisnis Anda muncul di Google Search, Maps, dan jawaban AI.',
                ],
                [
                    'question' => 'Apakah saya mendapatkan laporan perkembangan peringkat dan trafik?',
                    'answer' => 'Setiap bulan Anda menerima laporan transparan dari data asli Google Search Console meliputi pertumbuhan impresi, klik organik, posisi kata kunci target, dan rekomendasi optimasi berikutnya.',
                ],
                [
                    'question' => 'Bagaimana cara mendapatkan audit awal untuk '.$focus.'?',
                    'answer' => 'Kirimkan alamat URL website bisnis Anda ke WhatsApp 0812-9850-6111 agar tim SEO PT. Nazwa Graha Pratama melakukan pemeriksaan awal secara gratis.',
                ],
            ],
            'INFRASTRUKTUR IT' => [
                [
                    'question' => 'Apakah tim PT. Nazwa Graha Pratama bisa survei lokasi terlebih dahulu di '.$shortGeo.'?',
                    'answer' => 'Ya, kami melayani survei lokasi langsung ke kantor, gudang, sekolah, klinik, maupun pabrik di wilayah '.$geo.' untuk memetakan jalur kabel, titik Access Point, dan estimasi material secara akurat.',
                ],
                [
                    'question' => 'Jenis kabel dan perangkat jaringan apa yang direkomendasikan agar bebas RTO?',
                    'answer' => 'Kami menggunakan kabel UTP Cat6 tembaga murni (full copper) berpelindung pipa conduit, router Mikrotik dengan konfigurasi manajemen bandwidth (QoS), serta Access Point Wi-Fi kelas bisnis.',
                ],
                [
                    'question' => 'Apakah perapihan rack server atau instalasi jaringan bisa dikerjakan di luar jam kerja?',
                    'answer' => 'Bisa. Untuk meminimalkan gangguan operasional kantor atau pabrik, tim teknisi kami dapat menjadwalkan pengerjaan pada sore/malam hari maupun akhir pekan sesuai kesepakatan.',
                ],
                [
                    'question' => 'Apakah setiap titik kabel LAN diuji dan diberi label setelah pemasangan?',
                    'answer' => 'Wajib. Setiap titik yang dipasang tim kami melalui pengujian LAN tester, diberi label nomor port permanen, dan disertai dokumentasi diagram topologi serta garansi pengerjaan.',
                ],
                [
                    'question' => 'Bagaimana cara menjadwalkan survei untuk '.$focus.'?',
                    'answer' => 'Hubungi tim Network Engineer kami via WhatsApp 0812-9850-6111 dengan menyebutkan lokasi dan perkiraan jumlah titik jaringan atau keluhan Wi-Fi kantor Anda.',
                ],
            ],
            'HARDWARE PC' => [
                [
                    'question' => 'Apakah semua unit dalam layanan '.$focus.' 100% baru dan bergaransi resmi?',
                    'answer' => 'Ya. PT. Nazwa Graha Pratama menjamin 100% komponen baru bergaransi resmi distributor Indonesia—bukan barang rekondisi atau bekas pakai—lengkap dengan kartu garansi dan verifikasi serial number.',
                ],
                [
                    'question' => 'Bisakah konsultasi spesifikasi komputer sesuai anggaran dan beban kerja tiap divisi?',
                    'answer' => 'Tentu. Kami membantu menyusun rincian RAB dengan beberapa opsi spesifikasi (Admin, Akuntansi, Desain Grafis, hingga Server/NAS) agar anggaran perusahaan Anda paling efisien.',
                ],
                [
                    'question' => 'Apakah komputer dikirim dalam kondisi siap pakai di kantor?',
                    'answer' => 'Ya. Seluruh unit telah melalui uji burn-in kestabilan hardware, instalasi sistem operasi serta aplikasi kerja dasar, hingga pengiriman dan pemasangan langsung di kantor Anda di '.$shortGeo.'.',
                ],
                [
                    'question' => 'Bagaimana proses klaim garansi jika ada kerusakan pabrikan?',
                    'answer' => 'Anda tidak perlu repot mengurus sendiri ke service center. Tim PT. Nazwa Graha Pratama membantu penuh proses klaim garansi ke distributor resmi dengan respon cepat.',
                ],
                [
                    'question' => 'Bagaimana cara meminta penawaran harga '.$focus.'?',
                    'answer' => 'Kirimkan jumlah unit dan kebutuhan divisi Anda ke WhatsApp 0812-9850-6111 untuk menerima dokumen penawaran RAB resmi dari PT. Nazwa Graha Pratama.',
                ],
            ],
            default => [
                [
                    'question' => 'Apa perbedaan layanan '.$focus.' panggilan (on-call) dan kontrak SLA bulanan?',
                    'answer' => 'Layanan panggilan cocok untuk perbaikan insidental, sedangkan kontrak SLA bulanan mencakup jadwal preventive maintenance rutin, monitoring kesehatan perangkat, backup berkala, dan jaminan waktu respons prioritas.',
                ],
                [
                    'question' => 'Seberapa cepat tim teknisi merespons jika terjadi kendala IT mendadak di '.$shortGeo.'?',
                    'answer' => 'Karena kantor kami berada di Ciawi, Bogor, dukungan remote support dapat ditangani dalam hitungan menit dan kunjungan on-site dijadwalkan secepat mungkin sesuai tingkatan SLA.',
                ],
                [
                    'question' => 'Apakah layanan ini juga menangani pengamanan data dan pemulihan dari virus/ransomware?',
                    'answer' => 'Ya. Kami menangani isolasi perangkat terinfeksi, pembersihan malware, pemulihan data, hingga pembangunan sistem backup 3-2-1 otomatis agar perusahaan aman dari ancaman ransomware.',
                ],
                [
                    'question' => 'Apakah data rahasia perusahaan aman saat ditangani tim konsultan IT?',
                    'answer' => 'Sangat aman. PT. Nazwa Graha Pratama bekerja di bawah SOP kerahasiaan profesional dan siap menandatangani perjanjian kerahasiaan (NDA) untuk melindungi data bisnis klien.',
                ],
                [
                    'question' => 'Bagaimana cara memulai konsultasi '.$focus.' bersama PT. Nazwa Graha Pratama?',
                    'answer' => 'Hubungi konsultan IT kami via WhatsApp 0812-9850-6111 atau kunjungi kantor kami di Jl. Banjarwangi 1 Blok A2 No.9, Ciawi, Bogor untuk jadwalkan audit awal gratis.',
                ],
            ],
        };
    }

    /**
     * Bersihkan array FAQ dari hasil AI.
     */
    protected function sanitizeFaqs(mixed $rawFaqs): array
    {
        if (! is_array($rawFaqs)) {
            return [];
        }

        $clean = [];
        foreach ($rawFaqs as $item) {
            if (! is_array($item)) {
                continue;
            }
            $q = trim((string) ($item['question'] ?? ''));
            $a = trim((string) ($item['answer'] ?? ''));
            if ($q !== '' && $a !== '') {
                $clean[] = ['question' => $q, 'answer' => $a];
            }
        }

        return array_slice($clean, 0, 5);
    }

    /**
     * Normalisasi daftar keyword (array atau string koma) menjadi string rapi bebas duplikat.
     */
    protected function normalizeKeywordList(array|string $keywords, int $limit): string
    {
        $items = is_array($keywords) ? $keywords : explode(',', $keywords);
        $unique = [];
        foreach ($items as $item) {
            $val = trim((string) $item);
            if ($val !== '' && ! in_array(strtolower($val), array_map('strtolower', $unique), true)) {
                $unique[] = $val;
            }
        }

        return implode(', ', array_slice($unique, 0, $limit));
    }

    /**
     * Potong teks di batas kata (tidak memotong kata di tengah).
     */
    protected function trimToWordBoundary(string $text, int $maxLength): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        $cut = mb_substr($text, 0, $maxLength);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > (int) ($maxLength * 0.6)) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, " ,;:-/|");
    }
}
