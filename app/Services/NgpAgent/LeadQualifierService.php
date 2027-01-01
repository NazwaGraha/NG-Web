<?php

namespace App\Services\NgpAgent;

class LeadQualifierService
{
    /**
     * Kualifikasi prospek masuk (Hot / Warm / Cold) berdasarkan layanan, budget, dan lokasi,
     * serta susun draf balasan WhatsApp pembuka yang sopan & siap pakai untuk admin.
     */
    public function qualify(array $leadData): array
    {
        $name = trim((string) ($leadData['name'] ?? 'Bapak/Ibu'));
        $serviceRaw = trim((string) ($leadData['service_name'] ?? 'Konsultasi Umum'));
        $budgetRaw = trim((string) ($leadData['budget_range'] ?? ''));
        $company = trim((string) ($leadData['company_name'] ?? ''));
        $message = trim((string) ($leadData['message'] ?? ''));

        $serviceType = self::normalizeServiceType($serviceRaw.' '.$message);
        $combined = mb_strtolower($serviceRaw.' '.$budgetRaw.' '.$company.' '.$message);

        $isPriorityLocation = (bool) preg_match('/\b(ciawi|bogor|sentul|citeureup|cibinong|gunung putri|sukabumi)\b/u', $combined);
        $isOnSiteService = in_array($serviceType, ['Instalasi Jaringan LAN', 'Maintenance IT', 'Pengadaan Komputer'], true);
        $isHighBudget = str_contains($combined, 'di atas 5 juta')
            || str_contains($combined, '3 juta - 5 juta')
            || str_contains($combined, 'korporat')
            || str_contains($combined, 'pabrik')
            || str_contains($combined, 'enterprise');
        $isMidBudget = str_contains($combined, '1 juta - 3 juta');

        $score = 0;
        $reasons = [];

        if ($isHighBudget) {
            $score += 50;
            $reasons[] = 'Estimasi anggaran / skala bisnis menengah-atas';
        } elseif ($isMidBudget) {
            $score += 30;
            $reasons[] = 'Estimasi anggaran standar bisnis';
        } else {
            $score += 15;
        }

        if ($isPriorityLocation && $isOnSiteService) {
            $score += 45;
            $reasons[] = 'Lokasi prioritas Bogor/Ciawi untuk layanan on-site';
        } elseif ($isPriorityLocation) {
            $score += 25;
            $reasons[] = 'Berada di area layanan utama Bogor/Ciawi';
        }

        if ($company !== '') {
            $score += 15;
            $reasons[] = 'Prospek B2B / perusahaan terdaftar';
        }

        if (mb_strlen($message) >= 25) {
            $score += 10;
            $reasons[] = 'Kebutuhan teknis ditulis spesifik';
        }

        $priority = $score >= 60 ? 'Hot' : ($score >= 35 ? 'Warm' : 'Cold');
        $replyDraft = $this->buildOpeningReplyDraft($name, $serviceType, $company, $isPriorityLocation, $isOnSiteService);

        return [
            'priority' => $priority,
            'score' => $score,
            'service_type' => $serviceType,
            'reason' => implode('; ', $reasons) ?: 'Prospek konsultasi awal',
            'reply_draft' => $replyDraft,
        ];
    }

    public static function normalizeServiceType(string $text): string
    {
        $lower = mb_strtolower($text);

        if (str_contains($lower, 'jaringan') || str_contains($lower, 'lan') || str_contains($lower, 'mikrotik') || str_contains($lower, 'wifi') || str_contains($lower, 'wi-fi') || str_contains($lower, 'rack')) {
            return 'Instalasi Jaringan LAN';
        }
        if (str_contains($lower, 'seo') || str_contains($lower, 'geo')) {
            return 'SEO/GEO';
        }
        if (str_contains($lower, 'pengadaan') || str_contains($lower, 'hardware') || str_contains($lower, 'komputer') || str_contains($lower, 'laptop')) {
            return 'Pengadaan Komputer';
        }
        if (str_contains($lower, 'maintenance') || str_contains($lower, 'konsultan') || str_contains($lower, 'sla') || str_contains($lower, 'support')) {
            return 'Maintenance IT';
        }
        if (str_contains($lower, 'website') || str_contains($lower, 'web') || str_contains($lower, 'landing') || str_contains($lower, 'laravel')) {
            return 'Website';
        }

        return 'General';
    }

    protected function buildOpeningReplyDraft(
        string $name,
        string $serviceType,
        string $company,
        bool $isPriorityLocation,
        bool $isOnSiteService
    ): string {
        $orgSuffix = $company !== '' ? " ({$company})" : '';

        if ($serviceType === 'Instalasi Jaringan LAN') {
            $surveyOffer = $isPriorityLocation
                ? 'Untuk area Ciawi & Bogor kami menyediakan GRATIS survey & audit jaringan lokasi. Kapan waktu yang nyaman untuk tim teknisi kami berkunjung?'
                : 'Boleh dibantu info lokasi kantor dan estimasi jumlah titik kabel LAN / Access Point yang dibutuhkan agar kami siapkan estimasi transparannya?';

            return "Halo Bapak/Ibu {$name}{$orgSuffix}, terima kasih telah menghubungi PT. Nazwa Graha Pratama (NazwaGraha) terkait kebutuhan Instalasi Jaringan LAN & Wi-Fi. {$surveyOffer}";
        }

        if ($serviceType === 'Website') {
            return "Halo Bapak/Ibu {$name}{$orgSuffix}, terima kasih telah menghubungi PT. Nazwa Graha Pratama. Untuk pembuatan website kami menyediakan paket transparan (Landing Page mulai Rp 499.000 & Company Profile Bisnis mulai Rp 799.000). Boleh dibantu info jenis usaha dan fitur utama yang diinginkan?";
        }

        if ($serviceType === 'SEO/GEO') {
            return "Halo Bapak/Ibu {$name}{$orgSuffix}, terima kasih telah menghubungi PT. Nazwa Graha Pratama terkait layanan Jasa SEO & GEO Lokal (mulai Rp 850.000). Boleh kirimkan alamat website Anda agar tim kami bisa lakukan audit awal gratis?";
        }

        if ($serviceType === 'Maintenance IT' || $isOnSiteService) {
            return "Halo Bapak/Ibu {$name}{$orgSuffix}, terima kasih telah menghubungi PT. Nazwa Graha Pratama terkait layanan {$serviceType} (mulai Rp 350.000, dukungan remote & on-site). Boleh dibantu info lokasi kantor dan jumlah unit perangkat yang perlu ditangani?";
        }

        return "Halo Bapak/Ibu {$name}{$orgSuffix}, terima kasih telah menghubungi PT. Nazwa Graha Pratama (NazwaGraha). Tim konsultan kami siap membantu kebutuhan teknologi bisnis Anda. Boleh dibantu detail singkat kebutuhan dan lokasi Anda?";
    }
}
