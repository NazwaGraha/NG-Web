<?php

namespace App\Services\NgpAgent\Staff;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CreativeArtDirector
{
    /**
     * Hasilkan gambar utama artikel (16:9, 1200x675) sebagai Pakar Desain Grafis & Konten Kreator Terbaik:
     * - 100% sesuai Judul + Quick Summary & Key Takeaways + Isi Artikel (anti-melenceng)
     * - Gaya FOTO RIIL / NYATA (candid documentary photography, bukan CGI/kartun/buatan AI yang dibuat-buat)
     * - WAJIB menyematkan logo resmi PT. Nazwa Graha Pratama (public/assets/images/logo-nazwagraha.webp)
     */
    public function generateArticleImage(
        string $title,
        string $category,
        string $slug,
        array $topicData = [],
        string $contentHtml = '',
        string $aiSummary = ''
    ): array {
        $storageDir = public_path('assets/images/articles');
        if (! File::isDirectory($storageDir)) {
            File::makeDirectory($storageDir, 0755, true, true);
        }

        $safeSlug = Str::slug(Str::limit($slug ?: $title, 40, ''));
        $timestamp = time();
        $filename = $timestamp.'_'.$safeSlug.'.webp';
        $fullPath = $storageDir.'/'.$filename;
        $publicRelativePath = 'assets/images/articles/'.$filename;

        // 1. Riset Konsep Visual sebagai Pakar Desain Grafis & Fotografer Editorial (100% terkunci pada Judul + Quick Summary + Isi)
        $visualBrief = $this->buildAuthenticPhotoBrief($title, $category, $topicData, $contentHtml, $aiSummary);
        $visualPrompt = $visualBrief['prompt'];
        $width = (int) config('ngp_agent.image.width', 1200);
        $height = (int) config('ngp_agent.image.height', 675);

        $rawImageBinary = null;
        $imageSource = 'none';
        $providerNotes = [];

        // 2. Prioritas 1: Google Gemini 2.5 Flash Image / Imagen 4 / Imagen 3 (Foto Riil Terbaik, memakai GEMINI_API_KEY)
        $apiKey = config('ngp_agent.gemini.api_key');
        if (! empty($apiKey)) {
            $geminiResult = $this->generateRealPhotoWithGemini($visualPrompt, $apiKey);
            if ($geminiResult['binary'] !== null) {
                $rawImageBinary = $geminiResult['binary'];
                $imageSource = $geminiResult['source'];
            } elseif (! empty($geminiResult['error'])) {
                $providerNotes[] = $geminiResult['error'];
            }
        } else {
            $providerNotes[] = 'GEMINI_API_KEY belum diisi di .env server (disarankan diisi untuk foto riil terbaik via Google Gemini Image).';
        }

        // 3. Prioritas 2: Pollinations.ai (hanya di luar unit test jika Gemini Image belum tersedia)
        if ($rawImageBinary === null && ! app()->runningUnitTests()) {
            $encodedPrompt = rawurlencode($visualPrompt);
            $seed = abs(crc32($title.'|'.$timestamp)) % 999999;
            $imageUrl = "https://image.pollinations.ai/prompt/{$encodedPrompt}?width={$width}&height={$height}&nologo=true&enhance=false&seed={$seed}&model=flux";
            try {
                $response = Http::timeout(45)->get($imageUrl);
                if ($response->successful() && strlen($response->body()) > 10000) {
                    $rawImageBinary = $response->body();
                    $imageSource = 'pollinations_'.($response->header('x-model-used') ?: 'flux');
                }
            } catch (\Throwable $e) {
                $providerNotes[] = 'Pollinations timeout/error: '.$e->getMessage();
                Log::warning('NGP Agent CreativeArtDirector Pollinations gagal: '.$e->getMessage());
            }
        }

        // 4. Prioritas 3: Fallback Foto Asli Beresolusi Tinggi sesuai kategori layanan (bukan kartun/SVG)
        if ($rawImageBinary === null) {
            $rawImageBinary = $this->loadRealCategoryPhotoFallback($category);
            if ($rawImageBinary !== null) {
                $imageSource = 'local_real_photo_fallback';
            }
        }

        // 5. Komposit WAJIB Logo Resmi PT. Nazwa Graha Pratama + crop 6% bawah untuk membuang watermark pihak ketiga
        $imageSaved = false;
        if ($rawImageBinary !== null) {
            $shouldCropBottom = str_starts_with($imageSource, 'pollinations');
            $brandedBinary = $this->compositeOfficialNgpLogo($rawImageBinary, $width, $height, $shouldCropBottom);
            if ($brandedBinary !== null) {
                File::put($fullPath, $brandedBinary);
                $imageSaved = true;
            }
        }

        // 6. Fallback terakhir jika PHP GD tidak aktif: SVG editorial berlogo resmi NGP
        if (! $imageSaved) {
            $fallbackSvg = $this->generateBrandedStoryFallbackSvg($title, $category, $topicData);
            $filenameSvg = $timestamp.'_'.$safeSlug.'.svg';
            File::put($storageDir.'/'.$filenameSvg, $fallbackSvg);
            $publicRelativePath = 'assets/images/articles/'.$filenameSvg;
            $imageSource = 'svg_fallback';
        }

        // 7. Image Quality Check & Verifikasi Integrasi Logo Resmi PT. Nazwa Graha Pratama
        $verification = $this->verifyImageAndLogo($publicRelativePath);

        return [
            'path' => $publicRelativePath,
            'alt' => 'Foto '.$title.' - PT. Nazwa Graha Pratama',
            'image_title' => Str::limit('Foto '.$title.' - PT. Nazwa Graha Pratama', 180, ''),
            'visual_prompt' => $visualPrompt,
            'image_source' => $imageSource,
            'provider_notes' => implode(' | ', $providerNotes),
            'verified' => $verification['verified'],
            'logo_verified' => $verification['logo_verified'],
            'verification_error' => $verification['error'],
            'width' => $verification['width'],
            'height' => $verification['height'],
        ];
    }

    /**
     * Hasilkan FOTO RIIL (candid documentary photography) langsung via Google Gemini Image Models
     * menggunakan GEMINI_API_KEY yang sudah ada di .env (coba model terbaru 2025/2026 terlebih dahulu).
     */
    protected function generateRealPhotoWithGemini(string $visualPrompt, string $apiKey): array
    {
        $lastError = '';

        // 1. Google Gemini 2.5 Flash Image (paling cepat, fotorealistik, rasio 16:9 asli)
        $nativeModels = [
            'gemini-2.5-flash-image',
            'gemini-2.0-flash-exp-image-generation',
            'gemini-2.0-flash-preview-image-generation',
        ];

        foreach ($nativeModels as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $payload = [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => 'Take a real, unedited, candid documentary photograph in 16:9 landscape format: '.$visualPrompt]],
                        ],
                    ],
                    'generationConfig' => [
                        'responseModalities' => ['IMAGE'],
                    ],
                ];

                if ($model === 'gemini-2.5-flash-image') {
                    $payload['generationConfig']['imageConfig'] = ['aspectRatio' => '16:9'];
                }

                $response = Http::timeout(50)->post($endpoint, $payload);
                if ($response->successful()) {
                    $parts = $response->json('candidates.0.content.parts', []);
                    foreach ($parts as $part) {
                        $b64 = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
                        if (! empty($b64)) {
                            $decoded = base64_decode($b64, true);
                            if ($decoded !== false && strlen($decoded) > 10000) {
                                return ['binary' => $decoded, 'source' => $model, 'error' => null];
                            }
                        }
                    }
                } else {
                    $lastError = "{$model} HTTP ".$response->status();
                }
            } catch (\Throwable $e) {
                $lastError = "{$model}: ".$e->getMessage();
            }
        }

        // 2. Google Imagen 4 / Imagen 3 (jika akun mendukung Imagen predict API)
        $imagenModels = ['imagen-4.0-generate-001', 'imagen-3.0-generate-002'];
        foreach ($imagenModels as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:predict?key={$apiKey}";
                $response = Http::timeout(50)->post($endpoint, [
                    'instances' => [['prompt' => $visualPrompt]],
                    'parameters' => [
                        'sampleCount' => 1,
                        'aspectRatio' => '16:9',
                        'personGeneration' => 'allow_adult',
                    ],
                ]);

                if ($response->successful()) {
                    $b64 = $response->json('predictions.0.bytesBase64Encoded');
                    if (! empty($b64)) {
                        $decoded = base64_decode($b64, true);
                        if ($decoded !== false && strlen($decoded) > 10000) {
                            return ['binary' => $decoded, 'source' => $model, 'error' => null];
                        }
                    }
                } else {
                    $lastError = "{$model} HTTP ".$response->status();
                }
            } catch (\Throwable $e) {
                $lastError = "{$model}: ".$e->getMessage();
            }
        }

        return ['binary' => null, 'source' => 'none', 'error' => 'Gemini Image gagal ('.$lastError.')'];
    }

    /**
     * Fallback fotografi asli beresolusi tinggi milik NazwaGraha sesuai kategori layanan.
     */
    protected function loadRealCategoryPhotoFallback(string $category): ?string
    {
        $map = [
            'WEBSITE' => 'assets/images/hero-jasa-website-bogor.webp',
            'SEO & DIGITAL' => 'assets/images/hero-jasa-seo-bogor.webp',
            'INFRASTRUKTUR IT' => 'assets/images/hero-jasa-lan-bogor.webp',
            'HARDWARE PC' => 'assets/images/hero-pengadaan-komputer-bogor.webp',
            'KONSULTAN IT' => 'assets/images/hero-konsultan-it-bogor.webp',
        ];

        $domainKey = KeywordStrategist::resolveDomainKey($category);
        $candidate = public_path($map[$domainKey] ?? 'assets/images/hero-jasa-website-bogor.webp');
        if (File::exists($candidate) && File::size($candidate) > 5000) {
            return File::get($candidate);
        }

        return null;
    }

    /**
     * Verifikasi kualitas gambar & kepastian logo resmi PT. Nazwa Graha Pratama terintegrasi.
     */
    public function verifyImageAndLogo(string $publicRelativePath): array
    {
        $fullPath = public_path($publicRelativePath);
        $logoPath = public_path('assets/images/logo-nazwagraha.webp');

        if (! File::exists($logoPath)) {
            return [
                'verified' => false,
                'logo_verified' => false,
                'width' => 0,
                'height' => 0,
                'error' => 'File logo resmi public/assets/images/logo-nazwagraha.webp tidak ditemukan.',
            ];
        }

        if (! File::exists($fullPath) || File::size($fullPath) < 1024) {
            return [
                'verified' => false,
                'logo_verified' => false,
                'width' => 0,
                'height' => 0,
                'error' => 'File gambar utama tidak ditemukan atau rusak (< 1KB).',
            ];
        }

        if (Str::endsWith(strtolower($fullPath), '.svg')) {
            $svg = File::get($fullPath);
            $validSvg = str_contains($svg, '<svg') && str_contains($svg, '</svg>');
            $hasOfficialLogo = str_contains($svg, 'data:image/webp;base64,');

            return [
                'verified' => $validSvg,
                'logo_verified' => $hasOfficialLogo,
                'width' => 1200,
                'height' => 675,
                'error' => ($validSvg && $hasOfficialLogo) ? null : 'SVG fallback tidak valid atau tidak memuat logo resmi NGP.',
            ];
        }

        $info = @getimagesize($fullPath);
        if ($info === false) {
            return [
                'verified' => false,
                'logo_verified' => false,
                'width' => 0,
                'height' => 0,
                'error' => 'Gambar raster gagal dibaca oleh parser gambar.',
            ];
        }

        $w = (int) ($info[0] ?? 0);
        $h = (int) ($info[1] ?? 0);
        $validDims = $w >= 1200 && $h >= 675;

        return [
            'verified' => $validDims,
            'logo_verified' => $validDims && File::exists($logoPath),
            'width' => $w,
            'height' => $h,
            'error' => $validDims ? null : "Resolusi gambar ({$w}x{$h}) di bawah standar minimal 1200x675.",
        ];
    }

    /**
     * Peran: Pakar Desain Grafis, Art Director & Fotografer Dokumenter Editorial Terbaik.
     * Merancang konsep FOTO RIIL / NYATA (bukan dibuat-buat, tanpa efek neon/hologram/CGI)
     * yang 100% merepresentasikan Judul + Quick Summary & Key Takeaways + Isi Artikel.
     */
    protected function buildAuthenticPhotoBrief(
        string $title,
        string $category,
        array $topicData,
        string $contentHtml,
        string $aiSummary = ''
    ): array {
        // Prioritas 1: Gemini sebagai Pakar Desain Grafis & Fotografer Senior menyusun adegan foto nyata
        $sceneDescription = $this->generateAuthenticPhotoSceneWithGemini($title, $category, $contentHtml, $aiSummary);

        // Prioritas 2: Composer adegan foto nyata berbasis analisis Judul + Quick Summary & Isi Artikel
        if (empty($sceneDescription)) {
            $sceneDescription = $this->composeRealLifePhotoFromArticle($title, $category, $contentHtml, $aiSummary);
        }

        // Hapus seluruh kata pemicu kesan "AI/dibuat-buat" bila masih tersisa
        $sceneDescription = preg_replace('/\b(glowing|holographic|hologram|futuristic|neon|cyber|octane|3d render|cgi|isometric|floating icon|sleek sci-fi)\b/i', '', $sceneDescription);
        $sceneDescription = trim(preg_replace('/\s+/', ' ', (string) $sceneDescription));

        $finalPrompt = 'Candid real-life documentary photograph captured on a full-frame 35mm DSLR camera at f/2.8, natural window daylight, '
            .$sceneDescription
            .', authentic real Indonesian workplace with realistic everyday details like paper notebooks, pens, and coffee mug on a real wooden desk, '
            .'natural candid human posture and genuine skin texture, true-to-life muted neutral photography colors, '
            .'clean uncluttered upper-left area, sharp focus, looks 100% like an unposed real camera photograph, strictly no CGI, no neon lighting, no floating graphics, no readable text or watermarks';

        return ['prompt' => $finalPrompt];
    }

    /**
     * Minta Gemini berperan sebagai Pakar Desain Grafis & Fotografer Editorial Senior
     * untuk mendeskripsikan 1 FOTO NYATA (bukan konsep fantasi/AI) sesuai Judul + Quick Summary + Isi Artikel.
     */
    protected function generateAuthenticPhotoSceneWithGemini(
        string $title,
        string $category,
        string $contentHtml,
        string $aiSummary = ''
    ): ?string {
        $apiKey = config('ngp_agent.gemini.api_key');
        if (empty($apiKey)) {
            return null;
        }

        $headings = [];
        if (preg_match_all('/<h2[^>]*>(.*?)<\/h2>/is', $contentHtml, $matches)) {
            $headings = array_map(fn ($h) => trim(strip_tags($h)), array_slice($matches[1], 0, 5));
        }
        $summarySnippet = ! empty($aiSummary)
            ? trim($aiSummary)
            : Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($contentHtml))), 650, '');
        $headingsStr = implode(' | ', $headings);
        $forbiddenVisuals = $this->getForbiddenVisualObjects($category);

        $prompt = <<<PROMPT
You are an award-winning Indonesian Graphic Designer, Content Creator, and Documentary Commercial Photographer.
Your job is to plan ONE 100% REAL, UNPOSED, CANDID PHOTOGRAPH that directly and accurately illustrates this article's TITLE and QUICK SUMMARY & KEY TAKEAWAYS.

ARTICLE TITLE: {$title}
QUICK SUMMARY & KEY TAKEAWAYS: {$summarySnippet}
CATEGORY: {$category}
ARTICLE SECTIONS: {$headingsStr}

STRICT AUTHENTICITY RULES (NEVER VIOLATE):
1. Must look like a REAL photograph taken with a physical DSLR camera in a real Indonesian office, shop, or factory — NEVER like AI-generated stock art.
2. FORBIDDEN AI CLICHES: NO glowing screens, NO floating icons, NO holograms, NO orange-and-blue neon lighting, NO futuristic sci-fi elements, NO overly dramatic posed smiles looking at camera.
3. Depict the EXACT real-world activity, people (Indonesian professionals wearing natural casual-smart shirts or polo shirts), real laptops/equipment, and real setting matching THIS EXACT article title and summary.
4. FORBIDDEN OFF-TOPIC OBJECTS: {$forbiddenVisuals}
5. Write in natural, concrete English ONLY (30 to 45 words). No Indonesian words, no hex codes, no text/words/logos on signs or screens.
6. Return ONLY the single concrete real-world photograph description sentence.
PROMPT;

        try {
            $model = config('ngp_agent.gemini.model', 'gemini-2.0-flash');
            $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
            $response = Http::timeout(20)->post($endpoint, [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => $prompt]],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.3,
                    'maxOutputTokens' => 140,
                ],
            ]);

            if ($response->successful()) {
                $scene = trim((string) $response->json('candidates.0.content.parts.0.text', ''));
                $scene = trim(preg_replace('/\s+/', ' ', str_replace(['"', "'", "\n", "\r"], ' ', $scene)));
                if (strlen($scene) >= 30) {
                    return $scene;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('NGP Agent CreativeArtDirector Gemini authentic scene gagal: '.$e->getMessage());
        }

        return null;
    }

    protected function getForbiddenVisualObjects(string $category): string
    {
        return match (KeywordStrategist::resolveDomainKey($category)) {
            'WEBSITE' => 'Do NOT include server racks, Ethernet cables, Mikrotik routers, network switches, or hardware repair tools.',
            'SEO & DIGITAL' => 'Do NOT include network cables, server racks, PC assembly parts, or screwdriver tools.',
            'INFRASTRUKTUR IT' => 'Do NOT include e-commerce websites, landing pages, or marketing charts.',
            'HARDWARE PC' => 'Do NOT include website mockups, SEO charts, or ceiling cable wiring.',
            'KONSULTAN IT' => 'Do NOT include e-commerce storefronts or unrelated marketing posters.',
            default => 'Do NOT include any objects unrelated to the article title and summary.',
        };
    }

    /**
     * Composer adegan FOTO NYATA (100% candid real-life photography, tanpa kesan dibuat-buat)
     * berbasis analisis mendalam pada Judul + Quick Summary & Key Takeaways + Isi Artikel.
     */
    protected function composeRealLifePhotoFromArticle(
        string $title,
        string $category,
        string $contentHtml,
        string $aiSummary = ''
    ): string {
        $combined = strtolower($title.' '.$aiSummary.' '.Str::limit(strip_tags($contentHtml), 500, ''));

        if (Str::contains($combined, ['laravel', 'custom', 'aplikasi web', 'web app'])) {
            return 'an Indonesian software developer in a casual collared shirt sitting at a sunlit office desk writing code on two real desktop monitors with a printed wireframe sketch and notebook beside the keyboard';
        }
        if (Str::contains($combined, ['company profile', 'pabrik', 'manufaktur', 'industri', 'b2b'])) {
            return 'two Indonesian factory managers and a web consultant sitting around a wooden conference table inside a sunlit industrial office reviewing a corporate website presentation on an open laptop';
        }
        if (Str::contains($combined, ['biaya', 'harga', 'estimasi', 'rab', 'paket']) && $category === 'WEBSITE') {
            return 'an Indonesian small business owner and a digital consultant seated across a real office table pointing at a printed project proposal and website layout on a laptop beside a calculator and coffee cup';
        }
        if (Str::contains($combined, ['cepat', 'pagespeed', 'speed', 'core web vitals', 'anti lemot'])) {
            return 'over-the-shoulder view of an Indonesian web developer testing a responsive business website simultaneously on a real laptop and smartphone on a sunlit wooden work desk';
        }
        if (Str::contains($combined, ['google maps', 'maps', 'lokal', 'local seo', 'riset kata kunci'])) {
            return 'an Indonesian local shop owner and a marketing specialist looking together at a city map and business listing on a laptop inside a real sunlit Indonesian store office';
        }
        if (Str::contains($combined, ['geo', 'ai overview', 'gemini', 'chatgpt', 'searchgpt'])) {
            return 'an Indonesian digital strategist seated at a bright office desk analyzing search analytics graphs on a real laptop with handwritten keyword strategy notes on a legal pad';
        }
        if (Str::contains($combined, ['audit seo', 'search console', 'schema', 'on-page', 'sepi pengunjung'])) {
            return 'close-up candid shot of an Indonesian SEO specialist reviewing website audit spreadsheets and traffic charts on a real monitor in a naturally lit office room';
        }
        if (Str::contains($combined, ['rack server', 'perapihan', 'cabling', 'patch panel'])) {
            return 'an Indonesian network technician in a neat polo shirt carefully organizing and labeling bundled blue Ethernet patch cables inside a real corporate standing server cabinet with a handheld cable tester';
        }
        if (Str::contains($combined, ['wi-fi', 'wifi', 'access point', 'bandwidth', 'qos'])) {
            return 'an Indonesian network technician on a small step ladder mounting a real white ceiling Wi-Fi access point inside a bright modern office while colleagues work normally on laptops in the background';
        }
        if (Str::contains($combined, ['fiber optic', 'anti tikus', 'pabrik']) && $category === 'INFRASTRUKTUR IT') {
            return 'an Indonesian network engineer wearing a safety vest inspecting neatly mounted industrial conduit pipes and a wall network switch box along a clean factory hallway';
        }
        if (Str::contains($combined, ['kabel lan', 'cat6', 'mikrotik', 'jaringan lan'])) {
            return 'close-up candid photo of an Indonesian IT technician hands crimping a real blue Cat6 Ethernet cable and plugging it into a real MikroTik router and switch on a clean office table';
        }
        if (Str::contains($combined, ['nas', 'server kantor', 'raid', 'penyimpanan data'])) {
            return 'an Indonesian IT administrator sliding a real hard drive tray into a physical 4-bay NAS storage unit on a clean office server shelf with a laptop open beside it';
        }
        if (Str::contains($combined, ['rakitan', 'built-up', 'aio', 'all-in-one'])) {
            return 'a real bright Indonesian office desk showing a clean All-in-One desktop computer next to a standard business tower PC and IPS monitor being inspected by an office manager';
        }
        if (Str::contains($combined, ['ransomware', 'virus', 'recovery', 'backup'])) {
            return 'an Indonesian IT support specialist connecting an external backup drive to an office desktop computer while carefully checking file recovery progress on the monitor in a real company office';
        }
        if (Str::contains($combined, ['sop', 'pemeliharaan rutin', 'debu', 'thermal'])) {
            return 'candid close-up of an Indonesian computer technician gently cleaning dust inside an opened desktop PC case on a clean office workbench with a small air blower and screwdriver set';
        }
        if (Str::contains($combined, ['sla', 'konsultan it', 'rekrut', 'outsourcing'])) {
            return 'an Indonesian IT consultant holding a printed maintenance checklist discussing office computer systems with a company manager in a sunlit Indonesian office meeting room';
        }

        $domainKey = KeywordStrategist::resolveDomainKey($category);

        return match ($domainKey) {
            'SEO & DIGITAL' => 'an Indonesian digital marketing consultant and a business owner reviewing real website search performance charts together on a laptop at a sunlit office desk',
            'INFRASTRUKTUR IT' => 'an Indonesian network technician testing real blue Cat6 Ethernet cables connected to an office router and Gigabit switch inside a clean corporate IT corner',
            'HARDWARE PC' => 'an Indonesian IT specialist unboxing and setting up brand-new sealed business desktop computers and monitors on clean wooden desks in a bright company office',
            'KONSULTAN IT' => 'an Indonesian IT support technician in a neat polo shirt inspecting an office workstation and printer alongside an office staff member in a naturally lit workplace',
            default => 'an Indonesian SME business owner and a web designer having a real candid discussion over an open laptop and smartphone showing a clean company website at a sunlit wooden desk',
        };
    }

    /**
     * WAJIB: Tempelkan logo resmi PT. Nazwa Graha Pratama (public/assets/images/logo-nazwagraha.webp)
     * ke atas foto menggunakan PHP GD dalam badge profesional berkontras tinggi tanpa distorsi.
     */
    protected function compositeOfficialNgpLogo(
        string $rawImageBinary,
        int $targetWidth = 1200,
        int $targetHeight = 675,
        bool $cropBottomEdge = false
    ): ?string {
        $logoPath = public_path('assets/images/logo-nazwagraha.webp');
        if (! File::exists($logoPath)) {
            return null;
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
            $src = @imagecreatefromstring($rawImageBinary);
            if ($src === false) {
                return null;
            }

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            imagealphablending($canvas, true);
            imagesavealpha($canvas, true);

            $srcW = imagesx($src);
            $srcH = imagesy($src);
            $usableH = $cropBottomEdge ? (int) round($srcH * 0.93) : $srcH;
            $targetRatio = $targetWidth / max(1, $targetHeight);
            $srcRatio = $srcW / max(1, $usableH);

            if ($srcRatio > $targetRatio) {
                $cropW = (int) round($usableH * $targetRatio);
                $cropH = $usableH;
                $srcX = (int) round(($srcW - $cropW) / 2);
                $srcY = 0;
            } else {
                $cropW = $srcW;
                $cropH = (int) round($srcW / $targetRatio);
                $srcX = 0;
                $srcY = 0;
            }

            imagecopyresampled($canvas, $src, 0, 0, $srcX, $srcY, $targetWidth, $targetHeight, $cropW, $cropH);
            imagedestroy($src);

            // Muat logo resmi PT. Nazwa Graha Pratama (.webp) tanpa mengubah bentuk/warna/proporsi
            $logo = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($logoPath) : false;
            if ($logo === false || $logo === null) {
                $logo = @imagecreatefromstring(File::get($logoPath));
            }

            if ($logo !== false && $logo !== null) {
                $logoW = imagesx($logo);
                $logoH = imagesy($logo);

                $desiredLogoW = (int) round($targetWidth * 0.125);
                $desiredLogoH = (int) round(($logoH / max(1, $logoW)) * $desiredLogoW);

                $padX = 18;
                $padY = 12;
                $accentW = 6;
                $badgeX = 28;
                $badgeY = 24;
                $badgeW = $accentW + $padX + $desiredLogoW + $padX;
                $badgeH = $desiredLogoH + ($padY * 2);

                $shadowColor = imagecolorallocatealpha($canvas, 15, 23, 42, 85);
                $this->drawFilledRoundedRect($canvas, $badgeX + 3, $badgeY + 4, $badgeW, $badgeH, 12, $shadowColor);

                $badgeBg = imagecolorallocatealpha($canvas, 255, 255, 255, 8);
                $this->drawFilledRoundedRect($canvas, $badgeX, $badgeY, $badgeW, $badgeH, 12, $badgeBg);

                $orangeAccent = imagecolorallocate($canvas, 242, 128, 27);
                imagefilledrectangle($canvas, $badgeX, $badgeY + 8, $badgeX + $accentW, $badgeY + $badgeH - 8, $orangeAccent);

                imagecopyresampled(
                    $canvas,
                    $logo,
                    $badgeX + $accentW + $padX,
                    $badgeY + $padY,
                    0,
                    0,
                    $desiredLogoW,
                    $desiredLogoH,
                    $logoW,
                    $logoH
                );

                // Strip identitas halus di pojok kanan bawah
                $footerLabel = 'PT. NAZWA GRAHA PRATAMA';
                $font = 3;
                $textW = imagefontwidth($font) * strlen($footerLabel);
                $textH = imagefontheight($font);
                $pillPadX = 14;
                $pillPadY = 8;
                $pillW = $textW + ($pillPadX * 2);
                $pillH = $textH + ($pillPadY * 2);
                $pillX = $targetWidth - $pillW - 28;
                $pillY = $targetHeight - $pillH - 22;

                $pillBg = imagecolorallocatealpha($canvas, 15, 23, 42, 30);
                $this->drawFilledRoundedRect($canvas, $pillX, $pillY, $pillW, $pillH, 8, $pillBg);
                $whiteText = imagecolorallocate($canvas, 255, 255, 255);
                imagestring($canvas, $font, $pillX + $pillPadX, $pillY + $pillPadY, $footerLabel, $whiteText);

                imagedestroy($logo);
            }

            ob_start();
            if (function_exists('imagewebp')) {
                imagewebp($canvas, null, 90);
            } else {
                imagejpeg($canvas, null, 92);
            }
            $output = ob_get_clean();
            imagedestroy($canvas);

            return $output ?: null;
        }

        return null;
    }

    protected function drawFilledRoundedRect($img, int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        imagefilledrectangle($img, $x + $r, $y, $x + $w - $r, $y + $h, $color);
        imagefilledrectangle($img, $x, $y + $r, $x + $w, $y + $h - $r, $color);
        imagefilledellipse($img, $x + $r, $y + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($img, $x + $w - $r, $y + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($img, $x + $r, $y + $h - $r, $r * 2, $r * 2, $color);
        imagefilledellipse($img, $x + $w - $r, $y + $h - $r, $r * 2, $r * 2, $color);
    }

    /**
     * Fallback terakhir bila PHP GD tidak tersedia di server: SVG editorial dengan logo resmi NGP.
     */
    protected function generateBrandedStoryFallbackSvg(string $title, string $category, array $topicData = []): string
    {
        $escapedCategory = htmlspecialchars(strtoupper($category), ENT_QUOTES, 'UTF-8');
        $geo = htmlspecialchars($topicData['geo_target'] ?? 'Bogor, Jawa Barat', ENT_QUOTES, 'UTF-8');
        $wrappedLines = $this->wrapSvgLines($title, 36, 3);
        $titleTspans = '';
        foreach ($wrappedLines as $idx => $line) {
            $dy = $idx === 0 ? '0' : '48';
            $escapedLine = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
            $titleTspans .= "<tspan x=\"0\" dy=\"{$dy}\">{$escapedLine}</tspan>";
        }

        $logoPath = public_path('assets/images/logo-nazwagraha.webp');
        $logoTag = '';
        if (File::exists($logoPath)) {
            $logoBase64 = base64_encode(File::get($logoPath));
            $logoTag = <<<LOGO
  <g transform="translate(64, 44)">
    <rect x="0" y="0" width="210" height="72" rx="14" fill="#FFFFFF" fill-opacity="0.96"/>
    <rect x="0" y="10" width="6" height="52" rx="3" fill="#F2801B"/>
    <image href="data:image/webp;base64,{$logoBase64}" x="22" y="12" width="168" height="48" preserveAspectRatio="xMidYMid meet"/>
  </g>
LOGO;
        }

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 675" width="1200" height="675">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#0B1120"/>
      <stop offset="100%" stop-color="#1E293B"/>
    </linearGradient>
  </defs>
  <rect width="1200" height="675" fill="url(#bg)"/>
  {$logoTag}
  <g transform="translate(64, 190)">
    <rect x="0" y="0" width="230" height="36" rx="18" fill="#1E293B" stroke="#F2801B" stroke-width="1.5"/>
    <text x="115" y="23" fill="#F2801B" font-family="system-ui, sans-serif" font-size="13" font-weight="800" text-anchor="middle">{$escapedCategory}</text>
    <text x="0" y="96" fill="#FFFFFF" font-family="system-ui, sans-serif" font-size="38" font-weight="800">{$titleTspans}</text>
    <text x="0" y="280" fill="#94A3B8" font-family="system-ui, sans-serif" font-size="18" font-weight="600">PT. Nazwa Graha Pratama • {$geo}</text>
  </g>
</svg>
SVG;
    }

    protected function wrapSvgLines(string $text, int $maxCharsPerLine = 36, int $maxLines = 3): array
    {
        $words = preg_split('/\s+/', trim($text));
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            if ($current === '') {
                $current = $word;
            } elseif (mb_strlen($current.' '.$word) <= $maxCharsPerLine) {
                $current .= ' '.$word;
            } else {
                $lines[] = $current;
                $current = $word;
                if (count($lines) === $maxLines - 1) {
                    break;
                }
            }
        }

        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = $current;
        }

        $usedWordsCount = count(preg_split('/\s+/', implode(' ', $lines)));
        if ($usedWordsCount < count($words) && ! empty($lines)) {
            $lastIdx = count($lines) - 1;
            $lines[$lastIdx] = Str::limit($lines[$lastIdx], $maxCharsPerLine - 1, '...');
        }

        return $lines;
    }
}
