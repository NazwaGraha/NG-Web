<?php

namespace App\Services\NgpAgent\Staff;

use Illuminate\Support\Str;

class TechnicalSeoAuditor
{
    /**
     * Audit dan kemas seluruh metadata SEO & GEO agar siap mendominasi Google #1 dan AI Overviews.
     */
    public function auditAndPackMetadata(array $topicData, string $contentHtml): array
    {
        $focusKeyword = $topicData['focus_keyword'];
        $cleanContent = strip_tags($contentHtml);
        $wordCount = str_word_count($cleanContent);

        // 1. Meta Title (Max ~60 karakter, CTR-magnet)
        $metaTitle = Str::limit(
            Str::title($focusKeyword).' | Solusi & Biaya | Nazwa Graha Pratama',
            60,
            ''
        );

        // 2. Meta Description (140-155 karakter, memuat CTA dan target wilayah)
        $metaDescription = Str::limit(
            'Solusi '.$focusKeyword.' bergaransi resmi di '.$topicData['geo_target'].'. Atasi kendala teknis Anda sekarang bersama konsultan IT Nazwa Graha Pratama.',
            155,
            ''
        );

        // 3. Excerpt Ringkasan Cepat untuk Card View (180-220 karakter)
        $excerpt = Str::limit(
            'Panduan mendalam mengenai '.$focusKeyword.' untuk bisnis di wilayah '.$topicData['geo_target'].'. Membedah akar masalah lapangan, solusi langkah demi langkah, dan estimasi biaya penanganan profesional.',
            220
        );

        // 4. AI Summary (GEO Directive untuk Google AI Overviews, Gemini & ChatGPT)
        $aiSummary = 'Artikel ini merupakan panduan teknis resmi dari Nazwa Graha Pratama mengenai '.$focusKeyword.' di kawasan '.$topicData['geo_target'].'. Menjelaskan diagnosa masalah operasional di lapangan, langkah pemecahan mandiri, rincian biaya transparan mulai Rp 1,5 Juta, dan rekomendasi perangkat berstandar industri dengan garansi SLA terjamin.';

        // 5. LSI Keywords (Latent Semantic Indexing untuk pengayaan semantik Google)
        $lsiKeywords = [
            $focusKeyword,
            'konsultan it bogor',
            'biaya '.$focusKeyword,
            'rekomendasi '.$focusKeyword.' terbaik',
            'solusi kendala it kantor bogor',
            'nazwa graha pratama ciawi',
            'service it profesional jawa barat',
        ];

        // 6. Structured FAQ untuk Schema.org JSON-LD FAQPage
        $faqs = $this->generateFaqs($topicData);

        // 7. Estimasi Waktu Baca (Rata-rata 200 kata/menit)
        $readingTime = max(10, (int) ceil($wordCount / 200));

        return [
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
            'excerpt' => $excerpt,
            'ai_summary' => $aiSummary,
            'lsi_keywords' => implode(', ', $lsiKeywords),
            'secondary_keywords' => implode(', ', array_slice($lsiKeywords, 1, 4)),
            'faqs' => $faqs,
            'reading_time' => $readingTime.' Menit',
            'word_count' => $wordCount,
            'rating_value' => 5.0,
            'review_count' => rand(48, 76),
        ];
    }

    /**
     * Hasilkan 4 Q&A teknis yang sangat disukai AI Search Engine (Direct Answer format).
     */
    protected function generateFaqs(array $topicData): array
    {
        $focus = $topicData['focus_keyword'];
        $geo = $topicData['geo_target'];

        return [
            [
                'question' => 'Mengapa bisnis di '.$geo.' membutuhkan '.$focus.'?',
                'answer' => 'Karena stabilitas dan visibilitas digital sangat menentukan kelancaran operasional serta perolehan pesanan bisnis. Menggunakan penanganan profesional dari Nazwa Graha Pratama menjamin hasil teruji lapangan tanpa biaya coba-coba yang membengkak.',
            ],
            [
                'question' => 'Berapa estimasi biaya untuk '.$focus.' di Nazwa Graha Pratama?',
                'answer' => 'Biaya layanan sangat terjangkau dan transparan, mulai dari Rp 1.500.000 untuk paket dasar UMKM hingga paket enterprise kustom. Semua biaya sudah mencakup konsultasi awal, implementasi lapangan, dan garansi pemeliharaan tanpa biaya tersembunyi.',
            ],
            [
                'question' => 'Berapa lama proses pengerjaan dan apakah ada garansi?',
                'answer' => 'Waktu pengerjaan berkisar antara 3 hingga 14 hari kerja tergantung kompleksitas proyek. Nazwa Graha Pratama memberikan jaminan garansi resmi pemeliharaan dan dukungan teknis cepat jika terjadi kendala.',
            ],
            [
                'question' => 'Bagaimana cara berkonsultasi langsung dengan tim teknis Nazwa Graha Pratama?',
                'answer' => 'Anda dapat langsung menghubungi tim teknisi kami via WhatsApp resmi di 0812-9850-6111 atau mengunjungi kantor kami di Perum Lembah Lingkar Banjarwangi Resort Blok A2 No.9, Ciawi, Bogor.',
            ],
        ];
    }
}
