<?php

namespace App\Services\NgpAgent;

use Illuminate\Support\Str;

class GeoSchemaGeneratorService
{
    public function __construct(
        protected CompanyKnowledgeBase $knowledgeBase
    ) {}

    /**
     * Modul C (1): Hasilkan ringkasan Direct Answer (ai_tldr_summary) presisi 45-60 kata
     * untuk ditempatkan tepat di bawah H1 (Google AI Overviews & ChatGPT Search).
     */
    public function buildAiTldrSummary(string $title, string $focusKeyword, string $geoTarget, string $rawSummary = ''): string
    {
        $kb = $this->knowledgeBase->load();
        $shortGeo = trim(explode(',', $geoTarget)[0] ?? 'Bogor');

        $candidate = trim(preg_replace('/\s+/', ' ', strip_tags($rawSummary)));
        $words = $candidate !== '' ? preg_split('/\s+/', $candidate) : [];

        if (count($words) < 45 || count($words) > 60) {
            $candidate = "{$title} merupakan panduan praktis dari {$kb['company_name']} untuk membantu pemilik usaha di {$shortGeo} memilih solusi {$focusKeyword} yang tepat, transparan, dan terukur. Artikel ini mengulas akar kendala umum di lapangan, standar teknis wajib, perbandingan opsi investasi sesuai skala bisnis, serta langkah konsultasi langsung bersama tim konsultan resmi kami di Ciawi, Bogor untuk hasil optimal dan bergaransi.";
            $words = preg_split('/\s+/', trim($candidate));
        }

        if (count($words) > 60) {
            $candidate = rtrim(implode(' ', array_slice($words, 0, 58)), ' ,;:-').'.';
        } elseif (count($words) < 45) {
            $pad = ' Hubungi tim ahli kami melalui WhatsApp resmi untuk memperoleh rekomendasi spesifikasi terbaik bagi kebutuhan bisnis Anda hari ini.';
            $merged = preg_split('/\s+/', trim($candidate.$pad));
            $candidate = rtrim(implode(' ', array_slice($merged, 0, min(58, count($merged)))), ' ,;:-').'.';
        }

        return $candidate;
    }

    /**
     * Ekstrak 4 pasang pertanyaan & jawaban dari bagian FAQ HTML artikel (<h3>...</h3><p>...</p>).
     * Jika HTML belum memiliki 4 pasang lengkap, lengkapi secara otomatis dari $fallbackFaqs.
     */
    public function extractFaqsFromHtml(string $contentHtml, array $fallbackFaqs = [], int $limit = 4): array
    {
        $extracted = [];

        if ($contentHtml !== '') {
            // Prioritaskan blok setelah heading FAQ / Pertanyaan
            $faqChunk = $contentHtml;
            if (preg_match('/<h2\b[^>]*>[^<]*(?:FAQ|Pertanyaan)[^<]*<\/h2>(.*)$/is', $contentHtml, $secMatch)) {
                $faqChunk = $secMatch[1];
                // Potong sebelum CTA akhir jika ada
                $faqChunk = preg_replace('/<div[^>]*data-ngp-cro-cta="[^"]*"[^>]*>.*$/is', '', $faqChunk) ?? $faqChunk;
            }

            if (preg_match_all('/<h3\b[^>]*>(.*?)<\/h3>\s*<p\b[^>]*>(.*?)<\/p>/is', $faqChunk, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $q = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $a = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($q !== '' && $a !== '') {
                        $extracted[] = [
                            'question' => $q,
                            'answer' => $a,
                        ];
                    }
                    if (count($extracted) >= $limit) {
                        break;
                    }
                }
            }
        }

        // Lengkapi dari fallbackFaqs bila kurang dari $limit
        if (count($extracted) < $limit) {
            $existingQuestions = array_map(fn ($item) => mb_strtolower($item['question']), $extracted);
            foreach ($fallbackFaqs as $fb) {
                $q = trim(strip_tags((string) ($fb['question'] ?? '')));
                $a = trim(strip_tags((string) ($fb['answer'] ?? '')));
                if ($q === '' || $a === '') {
                    continue;
                }
                if (in_array(mb_strtolower($q), $existingQuestions, true)) {
                    continue;
                }
                $extracted[] = [
                    'question' => $q,
                    'answer' => $a,
                ];
                $existingQuestions[] = mb_strtolower($q);
                if (count($extracted) >= $limit) {
                    break;
                }
            }
        }

        return array_slice($extracted, 0, $limit);
    }

    /**
     * Modul C (2): Hasilkan JSON-LD @graph valid berisi Article, FAQPage (4 Q&A), dan LocalBusiness
     * (PT. Nazwa Graha Pratama dengan koordinat presisi Banjarwangi, Ciawi, Bogor) untuk <head> halaman artikel.
     */
    public function buildArticleSchemaJsonLd(array $articleData, array $faqs = [], string $contentHtml = ''): string
    {
        $resolvedFaqs = $this->extractFaqsFromHtml($contentHtml, $faqs, 4);
        $kb = $this->knowledgeBase->load();
        $slug = $articleData['slug'] ?? Str::slug($articleData['title'] ?? 'artikel');
        $articleUrl = url('/'.$slug);
        $imageUrl = ! empty($articleData['image']) ? asset($articleData['image']) : asset('assets/images/logo-nazwagraha.webp');

        $graph = [
            [
                '@type' => 'Article',
                '@id' => $articleUrl.'#article',
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id' => $articleUrl,
                ],
                'headline' => $articleData['title'] ?? 'Artikel NazwaGraha',
                'description' => $articleData['meta_description'] ?? ($articleData['excerpt'] ?? ''),
                'abstract' => $articleData['ai_tldr_summary'] ?? ($articleData['ai_summary'] ?? ''),
                'image' => $imageUrl,
                'inLanguage' => 'id-ID',
                'keywords' => $articleData['focus_keyword'] ?? '',
                'articleSection' => $articleData['category'] ?? 'WEBSITE',
                'datePublished' => now()->toIso8601String(),
                'dateModified' => now()->toIso8601String(),
                'author' => [
                    '@type' => 'Organization',
                    'name' => $kb['company_name'],
                    'url' => url('/'),
                ],
                'publisher' => [
                    '@type' => 'LocalBusiness',
                    '@id' => url('/').'#localbusiness',
                ],
            ],
            [
                '@type' => 'LocalBusiness',
                '@id' => url('/').'#localbusiness',
                'name' => $kb['company_name'],
                'alternateName' => $kb['brand_name'],
                'url' => $kb['website_url'],
                'logo' => asset('assets/images/logo-nazwagraha.webp'),
                'image' => asset('assets/images/logo-nazwagraha.webp'),
                'telephone' => '+62'.ltrim($kb['whatsapp'], '0'),
                'email' => $kb['email'],
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => $kb['address'],
                    'addressLocality' => 'Banjarwangi, Ciawi, Bogor',
                    'addressRegion' => 'Jawa Barat',
                    'postalCode' => '16720',
                    'addressCountry' => 'ID',
                ],
                'geo' => [
                    '@type' => 'GeoCoordinates',
                    'latitude' => -6.6698,
                    'longitude' => 106.8532,
                ],
                'areaServed' => ['Bogor', 'Ciawi', 'Cibinong', 'Sentul', 'Citeureup', 'Sukabumi', 'Jabodetabek'],
            ],
        ];

        $faqEntities = [];
        foreach ($resolvedFaqs as $f) {
            if (! empty($f['question']) && ! empty($f['answer'])) {
                $faqEntities[] = [
                    '@type' => 'Question',
                    'name' => $f['question'],
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => strip_tags((string) $f['answer']),
                    ],
                ];
            }
        }

        if (! empty($faqEntities)) {
            $graph[] = [
                '@type' => 'FAQPage',
                '@id' => $articleUrl.'#faq',
                'mainEntity' => $faqEntities,
            ];
        }

        return (string) json_encode([
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
