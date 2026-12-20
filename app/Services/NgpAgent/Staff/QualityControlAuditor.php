<?php

namespace App\Services\NgpAgent\Staff;

use App\Models\Article;
use App\Services\NgpAgent\CompanyKnowledgeBase;
use App\Services\NgpAgent\NgpAgentConfig;

class QualityControlAuditor
{
    public const STATUS_PASSED = 'PASSED';

    public const STATUS_NEEDS_REVISION = 'NEEDS_REVISION';

    public const STATUS_FAILED = 'FAILED';

    public const STATUS_NEEDS_HUMAN_REVIEW = 'NEEDS_HUMAN_REVIEW';

    public function __construct(
        protected NgpAgentConfig $agentConfig,
        protected CompanyKnowledgeBase $knowledgeBase
    ) {}

    /**
     * Jalankan 10 tahap pemeriksaan kualitas internal (QC 1 - QC 10) sebelum artikel disimpan sebagai Draft.
     * Catatan: Skor internal ini BUKAN skor resmi Google.
     */
    public function evaluate(
        array $topicData,
        string $contentHtml,
        array $metaData,
        array $imageData,
        ?int $ignoreArticleId = null
    ): array {
        $minWords = $this->agentConfig->minWords();
        $kb = $this->knowledgeBase->load();
        $plainBody = trim(preg_replace('/\s+/', ' ', strip_tags($contentHtml)));
        $wordCount = str_word_count($plainBody);

        $checks = [
            'qc1_title_relevance' => $this->checkTitleRelevance($topicData['title'] ?? '', $contentHtml),
            'qc2_word_count' => $this->checkWordCount($wordCount, $minWords),
            'qc3_human_readability' => $this->checkHumanReadability($contentHtml, $plainBody),
            'qc4_seo_validation' => $this->checkSeoValidation($topicData, $contentHtml, $metaData),
            'qc5_geo_validation' => $this->checkGeoValidation($metaData),
            'qc6_fact_verification' => $this->checkFactVerification($plainBody),
            'qc7_business_accuracy' => $this->checkBusinessAccuracy($plainBody, $kb),
            'qc8_duplicate_content' => $this->checkDuplicateContent($topicData['title'] ?? '', $metaData['focus_keyword'] ?? '', $ignoreArticleId),
            'qc9_image_validation' => $this->checkImageValidation($imageData),
            'qc10_final_validation' => $this->checkFinalCompleteness($topicData, $contentHtml, $metaData, $imageData),
        ];

        $passedCount = 0;
        $criticalFailures = [];
        $warnings = [];

        foreach ($checks as $key => $result) {
            if ($result['passed']) {
                $passedCount++;
            } else {
                if (! empty($result['critical'])) {
                    $criticalFailures[] = $result['label'].': '.$result['message'];
                } else {
                    $warnings[] = $result['label'].': '.$result['message'];
                }
            }
        }

        // Hitung skor kualitas internal (0-100)
        $internalScore = (int) round(($passedCount / count($checks)) * 100);

        if (! empty($criticalFailures)) {
            $status = count($criticalFailures) >= 2 ? self::STATUS_FAILED : self::STATUS_NEEDS_REVISION;
        } elseif (! empty($warnings)) {
            $status = self::STATUS_NEEDS_HUMAN_REVIEW;
        } else {
            $status = self::STATUS_PASSED;
        }

        return [
            'status' => $status,
            'internal_score' => $internalScore,
            'word_count' => $wordCount,
            'passed_checks' => $passedCount,
            'total_checks' => count($checks),
            'critical_failures' => $criticalFailures,
            'warnings' => $warnings,
            'checks' => $checks,
            'disclaimer' => 'Skor ini adalah penilaian kualitas internal NGP Agent, bukan skor resmi Google.',
        ];
    }

    protected function checkTitleRelevance(string $title, string $html): array
    {
        $stopWords = ['dan', 'di', 'ke', 'dari', 'untuk', 'yang', 'dengan', 'ini', 'itu', 'pada', 'atau', 'cara', 'tips', 'panduan', 'lengkap', 'terbaik', 'tahun', 'anda', 'bisnis', 'solusi', 'mengapa', 'berapa', 'apa', 'bisa', 'agar', 'tanpa'];
        $cleanTitle = strtolower(preg_replace('/[^a-z0-9\s]/i', ' ', $title));
        $titleWords = array_values(array_unique(array_filter(
            preg_split('/\s+/', trim($cleanTitle)),
            fn ($w) => strlen($w) >= 3 && ! in_array($w, $stopWords, true)
        )));

        $plain = strtolower(strip_tags($html));
        $matched = 0;
        foreach ($titleWords as $w) {
            if (str_contains($plain, $w)) {
                $matched++;
            }
        }

        $ratio = empty($titleWords) ? 1.0 : ($matched / count($titleWords));
        $passed = $ratio >= 0.65;

        return [
            'label' => 'QC 1 — Title Relevance',
            'passed' => $passed,
            'critical' => true,
            'message' => $passed
                ? 'Kesesuaian isi terhadap kata inti judul '.round($ratio * 100).'%.'
                : 'Kesesuaian isi terhadap judul rendah ('.round($ratio * 100).'%).',
        ];
    }

    protected function checkWordCount(int $wordCount, int $minWords): array
    {
        $passed = $wordCount >= $minWords;

        return [
            'label' => 'QC 2 — Word Count',
            'passed' => $passed,
            'critical' => true,
            'message' => $passed
                ? "Jumlah kata isi utama {$wordCount} kata (memenuhi minimal {$minWords} kata)."
                : "Jumlah kata isi utama baru {$wordCount} kata (di bawah minimal {$minWords} kata).",
        ];
    }

    protected function checkHumanReadability(string $html, string $plain): array
    {
        $cliches = ['di era digital yang berkembang pesat ini', 'seperti yang kita ketahui bersama', 'tidak dapat dipungkiri bahwa'];
        $lower = strtolower($plain);
        $foundCliches = array_values(array_filter($cliches, fn ($c) => str_contains($lower, $c)));
        $h2Count = preg_match_all('/<h2\b/i', $html);
        $pCount = preg_match_all('/<p\b/i', $html);

        $passed = empty($foundCliches) && $h2Count >= 4 && $pCount >= 10;

        return [
            'label' => 'QC 3 — Human Readability',
            'passed' => $passed,
            'critical' => false,
            'message' => $passed
                ? "Struktur enak dibaca ({$h2Count} sub-bab H2, {$pCount} paragraf, bebas frasa klise AI)."
                : 'Struktur paragraf/sub-bab perlu peninjauan atau mengandung frasa klise AI.',
        ];
    }

    protected function checkSeoValidation(array $topicData, string $html, array $metaData): array
    {
        $mtLen = mb_strlen((string) ($metaData['meta_title'] ?? ''));
        $mdLen = mb_strlen((string) ($metaData['meta_description'] ?? ''));
        $focus = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) ($metaData['focus_keyword'] ?? ''))));
        $normalizedBody = mb_strtolower(trim(preg_replace('/\s+/', ' ', strip_tags($html))));
        $hasFocusInBody = $focus !== '' && str_contains($normalizedBody, $focus);

        // Toleransi tanda baca ringan (misal "&" vs "dan" atau tanda hubung)
        if (! $hasFocusInBody && $focus !== '') {
            $focusAlpha = trim(preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $focus));
            $bodyAlpha = trim(preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $normalizedBody));
            $hasFocusInBody = $focusAlpha !== '' && str_contains(preg_replace('/\s+/', ' ', $bodyAlpha), preg_replace('/\s+/', ' ', $focusAlpha));
        }

        $issues = [];
        if ($mtLen === 0 || $mtLen > 65) {
            $issues[] = "Meta Title ({$mtLen} karakter) harus <= 65 karakter";
        }
        if ($mdLen < 150 || $mdLen > 160) {
            $issues[] = "Meta Description ({$mdLen} karakter) harus 150-160 karakter";
        }
        if (! $hasFocusInBody) {
            $issues[] = 'Focus keyword belum muncul di isi artikel';
        }
        if (! empty($metaData['keyword_stuffing_warning'])) {
            $kwCount = (int) ($metaData['focus_keyword_count'] ?? 0);
            $issues[] = "Indikasi keyword stuffing ({$kwCount}x exact-match, batas aman <= 6x)";
        }

        $passed = empty($issues);

        return [
            'label' => 'QC 4 — SEO Validation',
            'passed' => $passed,
            'critical' => true,
            'message' => $passed
                ? "Meta Title ({$mtLen} kar), Meta Description ({$mdLen} kar), dan penempatan Focus Keyword valid."
                : implode('; ', $issues).'.',
        ];
    }

    protected function checkGeoValidation(array $metaData): array
    {
        $hasAiSummary = mb_strlen(trim((string) ($metaData['ai_summary'] ?? ''))) >= 80;
        $hasEntities = ! empty($metaData['semantic_entities'] ?? $metaData['lsi_keywords']);
        $faqCount = is_array($metaData['faqs'] ?? null) ? count($metaData['faqs']) : 0;

        $passed = $hasAiSummary && $hasEntities && $faqCount >= 3;

        return [
            'label' => 'QC 5 — GEO Validation',
            'passed' => $passed,
            'critical' => false,
            'message' => $passed
                ? "Direct Answer/TL;DR, Semantic Entities, dan {$faqCount} FAQ terverifikasi."
                : 'Komponen GEO (Direct Answer / Semantic Entities / FAQ minimal 3) belum lengkap.',
        ];
    }

    protected function checkFactVerification(string $plain): array
    {
        $lower = strtolower($plain);
        // Deteksi klaim absolut atau jaminan palsu yang dilarang
        $suspiciousClaims = [
            'pasti ranking 1 dalam 24 jam',
            'dijamin 100% langsung nomor 1 google besok',
            'pasti dikutip google ai overviews',
            'berdasarkan survei rahasia kami terhadap 10.000',
        ];
        $found = array_values(array_filter($suspiciousClaims, fn ($p) => str_contains($lower, $p)));
        $passed = empty($found);

        return [
            'label' => 'QC 6 — Fact Verification',
            'passed' => $passed,
            'critical' => false,
            'message' => $passed
                ? 'Tidak ditemukan klaim absolut atau janji yang tidak dapat dibuktikan.'
                : 'Ditemukan indikasi klaim berlebihan yang memerlukan verifikasi manusia.',
        ];
    }

    protected function checkBusinessAccuracy(string $plain, array $kb): array
    {
        $lower = strtolower($plain);
        $mentionsCompany = str_contains($lower, 'nazwa graha pratama') || str_contains($lower, 'nazwagraha');
        $passed = $mentionsCompany;

        return [
            'label' => 'QC 7 — Business Accuracy',
            'passed' => $passed,
            'critical' => false,
            'message' => $passed
                ? 'Identitas bisnis sesuai Knowledge Base resmi ('.$kb['company_name'].').'
                : 'Identitas resmi '.$kb['company_name'].' belum disebut secara jelas.',
        ];
    }

    protected function checkDuplicateContent(string $title, string $focusKeyword, ?int $ignoreArticleId): array
    {
        $query = Article::query();
        if ($ignoreArticleId) {
            $query->where('id', '!=', $ignoreArticleId);
        }

        $existing = $query->get(['id', 'title', 'focus_keyword']);
        foreach ($existing as $art) {
            similar_text(strtolower($title), strtolower((string) $art->title), $percent);
            if ($percent > 85) {
                return [
                    'label' => 'QC 8 — Duplicate Content',
                    'passed' => false,
                    'critical' => false,
                    'message' => "Judul terlalu mirip ({$percent}%) dengan artikel ID #{$art->id}.",
                ];
            }
        }

        return [
            'label' => 'QC 8 — Duplicate Content',
            'passed' => true,
            'critical' => false,
            'message' => 'Tidak ditemukan duplikasi judul terhadap artikel existing.',
        ];
    }

    protected function checkImageValidation(array $imageData): array
    {
        $verified = (bool) ($imageData['verified'] ?? false);
        $hasLogo = (bool) ($imageData['logo_verified'] ?? false);
        $passed = $verified && $hasLogo;
        $source = $imageData['image_source'] ?? 'verified';
        $notes = ! empty($imageData['provider_notes']) ? ' ('.$imageData['provider_notes'].')' : '';

        return [
            'label' => 'QC 9 — Image & Logo Validation',
            'passed' => $passed,
            'critical' => true,
            'message' => $passed
                ? "Foto utama valid & logo resmi PT. Nazwa Graha Pratama terverifikasi [Engine: {$source}]{$notes}."
                : ($imageData['verification_error'] ?? 'Gambar utama atau integrasi logo resmi gagal diverifikasi.'),
        ];
    }

    protected function checkFinalCompleteness(array $topicData, string $contentHtml, array $metaData, array $imageData): array
    {
        $missing = [];
        if (empty($topicData['title'])) {
            $missing[] = 'title';
        }
        if (empty($metaData['focus_keyword'])) {
            $missing[] = 'focus_keyword';
        }
        if (empty($metaData['excerpt'])) {
            $missing[] = 'excerpt';
        }
        if (empty($metaData['meta_title'])) {
            $missing[] = 'meta_title';
        }
        if (empty($metaData['meta_description'])) {
            $missing[] = 'meta_description';
        }
        if (empty($metaData['ai_summary'])) {
            $missing[] = 'ai_summary';
        }
        if (empty($imageData['path'])) {
            $missing[] = 'image';
        }
        if (trim(strip_tags($contentHtml)) === '') {
            $missing[] = 'content';
        }

        $passed = empty($missing);

        return [
            'label' => 'QC 10 — Final Completeness',
            'passed' => $passed,
            'critical' => true,
            'message' => $passed
                ? 'Seluruh field wajib artikel & metadata lengkap dan siap disimpan sebagai Draft.'
                : 'Field wajib belum lengkap: '.implode(', ', $missing).'.',
        ];
    }
}
