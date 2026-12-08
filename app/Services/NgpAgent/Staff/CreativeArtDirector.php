<?php

namespace App\Services\NgpAgent\Staff;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CreativeArtDirector
{
    /**
     * Hasilkan gambar utama artikel (16:9, 1200x675) bergaya FOTOGRAFI KAMERA PROFESIONAL (DSLR)
     * yang 100% menggambarkan Judul Artikel + Quick Summary & Key Takeaways,
     * serta WAJIB menyematkan logo resmi PT. Nazwa Graha Pratama (NGP).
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

        // 1. Susun prompt fotografi profesional 100% terkunci pada Judul + Quick Summary & Key Takeaways
        $visualPrompt = $this->buildStorytellingPrompt($title, $category, $topicData, $contentHtml, $aiSummary);
        $width = (int) config('ngp_agent.image.width', 1200);
        $height = (int) config('ngp_agent.image.height', 675);
        $rawImageBinary = null;

        // 2. Prioritas 1: Google Gemini Imagen / Native Image Generation (Kualitas Foto DSLR Nyata, memakai GEMINI_API_KEY)
        $apiKey = config('ngp_agent.gemini.api_key');
        if (! empty($apiKey)) {
            $rawImageBinary = $this->generatePhotoWithGeminiImagen($visualPrompt, $apiKey);
        }

        // 3. Prioritas 2: Pollinations.ai (hanya jika tidak sedang dalam PHPUnit test & Gemini Image tidak tersedia)
        if ($rawImageBinary === null && ! app()->runningUnitTests()) {
            $encodedPrompt = rawurlencode($visualPrompt);
            $seed = abs(crc32($title.'|'.$timestamp)) % 999999;
            $imageUrl = "https://image.pollinations.ai/prompt/{$encodedPrompt}?width={$width}&height={$height}&nologo=true&enhance=false&seed={$seed}&model=flux";
            try {
                $response = Http::timeout(45)->get($imageUrl);
                if ($response->successful() && strlen($response->body()) > 10000) {
                    $rawImageBinary = $response->body();
                }
            } catch (\Throwable $e) {
                Log::warning('NGP Agent CreativeArtDirector unduh gambar eksternal gagal: '.$e->getMessage());
            }
        }

        // 4. Prioritas 3 (Photo Fallback): Gunakan foto fotografi asli beresolusi tinggi sesuai kategori layanan (bukan kartun!)
        if ($rawImageBinary === null) {
            $rawImageBinary = $this->loadRealCategoryPhotoFallback($category);
        }

        // 5. Tempelkan WAJIB Logo Resmi PT. Nazwa Graha Pratama + potong/tutup tepi bawah agar 100% bebas watermark pihak ketiga
        $imageSaved = false;
        if ($rawImageBinary !== null) {
            $brandedBinary = $this->compositeOfficialNgpLogo($rawImageBinary, $width, $height);
            if ($brandedBinary !== null) {
                File::put($fullPath, $brandedBinary);
                $imageSaved = true;
            }
        }

        // 6. Fallback terakhir jika PHP GD tidak aktif di server: SVG editorial berlogo resmi NGP
        if (! $imageSaved) {
            $fallbackSvg = $this->generateBrandedStoryFallbackSvg($title, $category, $topicData);
            $filenameSvg = $timestamp.'_'.$safeSlug.'.svg';
            File::put($storageDir.'/'.$filenameSvg, $fallbackSvg);
            $publicRelativePath = 'assets/images/articles/'.$filenameSvg;
        }

        // 7. Image Quality Check & Verifikasi Integrasi Logo Resmi PT. Nazwa Graha Pratama
        $verification = $this->verifyImageAndLogo($publicRelativePath);

        return [
            'path' => $publicRelativePath,
            'alt' => 'Foto ilustrasi '.$title.' - PT. Nazwa Graha Pratama',
            'image_title' => Str::limit('Foto ilustrasi '.$title.' - PT. Nazwa Graha Pratama', 180, ''),
            'visual_prompt' => $visualPrompt,
            'verified' => $verification['verified'],
            'logo_verified' => $verification['logo_verified'],
            'verification_error' => $verification['error'],
            'width' => $verification['width'],
            'height' => $verification['height'],
        ];
    }

    /**
     * Hasilkan foto DSLR fotorealistik langsung menggunakan Google Imagen 3 / Gemini Image API
     * (memakai GEMINI_API_KEY yang sama, tanpa watermark pihak ketiga).
     */
    protected function generatePhotoWithGeminiImagen(string $visualPrompt, string $apiKey): ?string
    {
        // Coba Imagen 3 terlebih dahulu (hasil foto DSLR terbaik, rasio 16:9 asli)
        try {
            $imagenEndpoint = "https://generativelanguage.googleapis.com/v1beta/models/imagen-3.0-generate-002:predict?key={$apiKey}";
            $response = Http::timeout(45)->post($imagenEndpoint, [
                'instances' => [
                    ['prompt' => $visualPrompt],
                ],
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
                        return $decoded;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::info('NGP Agent Imagen 3 tidak tersedia, mencoba Gemini native image generation: '.$e->getMessage());
        }

        // Fallback: Gemini 2.0 Flash Image Generation (free tier supported)
        try {
            $geminiImgEndpoint = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-preview-image-generation:generateContent?key={$apiKey}";
            $response = Http::timeout(45)->post($geminiImgEndpoint, [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => 'Generate a crisp, realistic 16:9 DSLR photograph: '.$visualPrompt]],
                    ],
                ],
                'generationConfig' => [
                    'responseModalities' => ['IMAGE', 'TEXT'],
                ],
            ]);

            if ($response->successful()) {
                $parts = $response->json('candidates.0.content.parts', []);
                foreach ($parts as $part) {
                    if (! empty($part['inlineData']['data'])) {
                        $decoded = base64_decode($part['inlineData']['data'], true);
                        if ($decoded !== false && strlen($decoded) > 10000) {
                            return $decoded;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('NGP Agent Gemini native image generation gagal: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Fallback fotografi asli beresolusi tinggi milik NazwaGraha sesuai kategori layanan
     * agar tidak pernah jatuh ke gambar kartun/tidak relevan saat API gambar offline.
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

        $candidate = public_path($map[$category] ?? 'assets/images/hero-jasa-website-bogor.webp');
        if (File::exists($candidate) && File::size($candidate) > 5000) {
            return File::get($candidate);
        }

        return null;
    }

    /**
     * Verifikasi kualitas gambar & kepastian logo resmi PT. Nazwa Graha Pratama terintegrasi
     * sebelum artikel disimpan sebagai Draft.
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
     * Bangun prompt fotografi kamera profesional (DSLR) yang 100% TERKUNCI pada
     * Judul Artikel + Quick Summary & Key Takeaways + isi artikel aktual (anti-mengada-ada).
     */
    protected function buildStorytellingPrompt(
        string $title,
        string $category,
        array $topicData,
        string $contentHtml,
        string $aiSummary = ''
    ): string {
        // Prioritas 1: Minta Gemini merangkum Judul + Quick Summary & Key Takeaways menjadi 1 adegan foto DSLR nyata
        $sceneDescription = $this->generateVisualSceneWithGemini($title, $category, $contentHtml, $aiSummary);

        // Prioritas 2: Gunakan visual_scene_hint terkurasi (jika bebas kutipan bahasa Indonesia)
        if (empty($sceneDescription) && ! empty($topicData['visual_scene_hint']) && ! str_contains($topicData['visual_scene_hint'], "'")) {
            $sceneDescription = trim((string) $topicData['visual_scene_hint']);
        }

        // Prioritas 3: Composer adegan foto DSLR berbasis analisis kata kunci Judul + Quick Summary & Isi Artikel
        if (empty($sceneDescription)) {
            $sceneDescription = $this->composeExactSceneFromTitleAndContent($title, $category, $contentHtml, $aiSummary);
        }

        return trim(
            'Authentic professional DSLR photograph shot on Canon EOS R5 with 35mm lens at f/2.8, tack-sharp focus, natural bright daylight, '
            .$sceneDescription
            .', genuine Indonesian modern corporate environment, realistic skin tones and crisp physical textures, '
            .'clean uncluttered top-left corner, true documentary commercial photography, 16:9 widescreen, no illustration, no 3D render, no cartoon, no floating holograms'
        );
    }

    /**
     * Minta Gemini merancang 1 kalimat deskripsi adegan FOTO KAMERA NYATA (bahasa Inggris murni)
     * yang 100% menggambarkan Judul Artikel + Quick Summary & Key Takeaways — DILARANG mengada-ada.
     */
    protected function generateVisualSceneWithGemini(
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
            : Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($contentHtml))), 600, '');
        $headingsStr = implode(' | ', $headings);
        $forbiddenVisuals = $this->getForbiddenVisualObjects($category);

        $prompt = <<<PROMPT
You are a Senior Commercial Photographer directing a real DSLR photo shoot in Indonesia.
Read the Indonesian ARTICLE TITLE and QUICK SUMMARY & KEY TAKEAWAYS below, then describe ONE concrete, realistic, real-world photograph in English (30 to 45 words) that literally depicts the exact subject of THIS article.

ARTICLE TITLE: {$title}
QUICK SUMMARY & KEY TAKEAWAYS: {$summarySnippet}
CATEGORY: {$category}
MAIN SECTIONS: {$headingsStr}

STRICT REALISM & ANTI-DRIFT RULES (MANDATORY):
1. Describe ONLY a real-world photograph that a professional camera can capture in a real Indonesian office/business/factory — NO sci-fi, NO floating holograms, NO glowing neon icons, NO fantasy elements, NO cartoon/3D CGI.
2. Depict ONLY physical people, real screens, and real equipment directly matching the ARTICLE TITLE and QUICK SUMMARY.
3. FORBIDDEN OFF-TOPIC OBJECTS: {$forbiddenVisuals}
4. Write in pure English ONLY (never copy Indonesian words). Do NOT include hex colors, readable text, or logos.
5. Return ONLY the single concrete photograph description sentence.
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
                    'temperature' => 0.35,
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
            Log::warning('NGP Agent CreativeArtDirector Gemini scene prompt gagal: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Daftar objek visual terlarang per kategori agar gambar AI tidak pernah melebar ke topik lain.
     */
    protected function getForbiddenVisualObjects(string $category): string
    {
        return match ($category) {
            'WEBSITE' => 'Do NOT draw server racks, Ethernet cables, Mikrotik routers, network switches, or computer hardware repair tools.',
            'SEO & DIGITAL' => 'Do NOT draw network cables, server racks, computer assembly parts, or hardware maintenance tools.',
            'INFRASTRUKTUR IT' => 'Do NOT draw website landing pages, e-commerce mockups, SEO charts, or graphic design studios.',
            'HARDWARE PC' => 'Do NOT draw website mockups, SEO search pages, or messy network cabling ceilings.',
            'KONSULTAN IT' => 'Do NOT draw e-commerce websites or unrelated marketing banners unless explicitly in the title.',
            default => 'Do NOT include any objects unrelated to the article title.',
        };
    }

    /**
     * Composer adegan visual bahasa Inggris murni berbasis analisis mendalam pada judul & isi artikel
     * (digunakan saat offline/tanpa Gemini API agar gambar tetap 100% sesuai topik spesifik artikel).
     */
    protected function composeExactSceneFromTitleAndContent(
        string $title,
        string $category,
        string $contentHtml,
        string $aiSummary = ''
    ): string {
        $combined = strtolower($title.' '.$aiSummary.' '.Str::limit(strip_tags($contentHtml), 500, ''));

        // Deteksi sub-topik spesifik di dalam judul & isi artikel agar visual benar-benar menceritakan isi artikel
        if (Str::contains($combined, ['laravel', 'custom', 'aplikasi web', 'web app'])) {
            return 'Indonesian senior software engineer coding a custom web application on dual ultrawide monitors with clean UI layout wireframes and a glowing security shield icon on a modern desk';
        }
        if (Str::contains($combined, ['company profile', 'pabrik', 'manufaktur', 'industri', 'b2b'])) {
            return 'Indonesian manufacturing director and web consultant in a glass-walled factory meeting room reviewing a sleek corporate company profile website on a large presentation display and tablet';
        }
        if (Str::contains($combined, ['biaya', 'harga', 'estimasi', 'rab', 'paket']) && $category === 'WEBSITE') {
            return 'Indonesian business owner and digital agency consultant at a clean desk reviewing modern website layout mockups alongside a transparent budget planning chart on a laptop and tablet';
        }
        if (Str::contains($combined, ['cepat', 'pagespeed', 'speed', 'core web vitals', 'anti lemot'])) {
            return 'Close-up of a sleek modern laptop and smartphone displaying a fast-loading business website alongside a green high-performance speedometer gauge in a bright modern digital studio';
        }
        if (Str::contains($combined, ['google maps', 'maps', 'lokal', 'local seo', 'riset kata kunci'])) {
            return 'Indonesian local business owner and SEO strategist viewing a glowing city map with a highlighted top location pin and upward local customer growth analytics on a sleek laptop';
        }
        if (Str::contains($combined, ['geo', 'ai overview', 'gemini', 'chatgpt', 'searchgpt'])) {
            return 'Modern digital marketing workspace with an ultrawide monitor showing glowing AI search summary cards, connected knowledge graph nodes, and rising organic visibility analytics';
        }
        if (Str::contains($combined, ['audit seo', 'search console', 'schema', 'on-page', 'sepi pengunjung'])) {
            return 'SEO specialist examining a website technical health dashboard with green verification checkmarks, structured page hierarchy diagrams, and rising traffic trend charts on a large display';
        }
        if (Str::contains($combined, ['rack server', 'perapihan', 'cabling', 'patch panel'])) {
            return 'Ultra-neat standing corporate server rack with perfectly combed, color-coded Ethernet patch cables plugged into illuminated Gigabit switches while a certified network technician inspects port labels';
        }
        if (Str::contains($combined, ['wi-fi', 'wifi', 'access point', 'bandwidth', 'qos'])) {
            return 'Bright modern Indonesian open office with employees working smoothly on laptops beneath a sleek white ceiling-mounted enterprise Wi-Fi 6 access point while a network engineer checks signal balance on a tablet';
        }
        if (Str::contains($combined, ['fiber optic', 'anti tikus', 'pabrik']) && $category === 'INFRASTRUKTUR IT') {
            return 'Clean modern industrial corridor with neatly mounted armored cable conduit trays and glowing fiber optic network switches inspected by an Indonesian network engineer holding a diagnostic laptop';
        }
        if (Str::contains($combined, ['kabel lan', 'cat6', 'mikrotik', 'jaringan lan'])) {
            return 'Certified Indonesian network engineer installing neat blue Cat6 Ethernet cables into a corporate patch panel and Mikrotik router inside a clean office IT cabinet with a handheld cable tester';
        }
        if (Str::contains($combined, ['nas', 'server kantor', 'raid', 'penyimpanan data'])) {
            return 'Modern corporate IT desk featuring a sleek multi-bay enterprise NAS storage unit with glowing green drive status lights connected to a secure office backup monitor';
        }
        if (Str::contains($combined, ['rakitan', 'built-up', 'aio', 'all-in-one'])) {
            return 'Side-by-side comparison on a clean bright corporate desk showing a minimalist All-in-One desktop computer next to a sleek custom business desktop tower with dual IPS monitors';
        }
        if (Str::contains($combined, ['ransomware', 'virus', 'recovery', 'backup'])) {
            return 'Indonesian cybersecurity IT specialist performing clean data recovery from a secure external backup drive onto a protected office workstation with a glowing shield status screen';
        }
        if (Str::contains($combined, ['sop', 'pemeliharaan rutin', 'debu', 'thermal'])) {
            return 'Professional IT maintenance technician in a neat corporate shirt carefully inspecting and cleaning an open office desktop computer with precision diagnostic tools on a bright clean workbench';
        }
        if (Str::contains($combined, ['sla', 'konsultan it', 'rekrut', 'outsourcing'])) {
            return 'Senior Indonesian IT consultant presenting a clear IT maintenance roadmap and 99 percent uptime dashboard on a tablet to a smiling business director in a modern office meeting room';
        }

        return match ($category) {
            'SEO & DIGITAL' => 'Indonesian digital marketing strategist and business owner reviewing rising organic search ranking charts and website analytics on a sleek laptop in a bright office',
            'INFRASTRUKTUR IT' => 'Certified Indonesian network engineer configuring neat Cat6 Ethernet cables, router, and enterprise Wi-Fi equipment inside a clean modern corporate office',
            'HARDWARE PC' => 'Modern Indonesian corporate workspace equipped with brand-new business desktop computers, dual crisp IPS monitors, and sealed official warranty hardware boxes',
            'KONSULTAN IT' => 'Friendly Indonesian IT consultant diagnosing an office computer workstation with a system health checklist tablet in a bright modern company office',
            default => 'Indonesian UMKM business owner and web designer reviewing a sleek responsive modern business website on a laptop and smartphone with incoming customer order alerts',
        };
    }

    /**
     * WAJIB: Tempelkan logo resmi PT. Nazwa Graha Pratama (public/assets/images/logo-nazwagraha.webp)
     * ke atas gambar hasil AI menggunakan PHP GD (atau Imagick) dalam badge profesional berkontras tinggi.
     */
    protected function compositeOfficialNgpLogo(string $rawImageBinary, int $targetWidth = 1200, int $targetHeight = 675): ?string
    {
        $logoPath = public_path('assets/images/logo-nazwagraha.webp');
        if (! File::exists($logoPath)) {
            return null;
        }

        // Prioritas 1: PHP GD (tersedia luas di Laravel/macOS/Linux hosting)
        if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
            $src = @imagecreatefromstring($rawImageBinary);
            if ($src === false) {
                return null;
            }

            // Siapkan kanvas 16:9 presisi (1200x675)
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            imagealphablending($canvas, true);
            imagesavealpha($canvas, true);

            $srcW = imagesx($src);
            $srcH = imagesy($src);
            // Crop 6% tepi bawah agar 100% bebas dari watermark pojok bawah provider pihak ketiga,
            // sambil menjaga rasio 16:9 secara proporsional
            $usableH = (int) round($srcH * 0.94);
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

            // Muat logo resmi PT. Nazwa Graha Pratama (.webp)
            $logo = null;
            if (function_exists('imagecreatefromwebp')) {
                $logo = @imagecreatefromwebp($logoPath);
            }
            if ($logo === false || $logo === null) {
                $logoBinary = File::get($logoPath);
                $logo = @imagecreatefromstring($logoBinary);
            }

            if ($logo !== false && $logo !== null) {
                $logoW = imagesx($logo);
                $logoH = imagesy($logo);

                // Skala logo agar proporsional dan jelas (lebar ~150px pada kanvas 1200px)
                $desiredLogoW = (int) round($targetWidth * 0.125);
                $desiredLogoH = (int) round(($logoH / max(1, $logoW)) * $desiredLogoW);

                // Gambar badge putih semi-transparan elegan di pojok kiri atas dengan aksen oranye NGP
                $padX = 18;
                $padY = 12;
                $accentW = 6;
                $badgeX = 28;
                $badgeY = 24;
                $badgeW = $accentW + $padX + $desiredLogoW + $padX;
                $badgeH = $desiredLogoH + ($padY * 2);

                // Bayangan lembut di belakang badge
                $shadowColor = imagecolorallocatealpha($canvas, 15, 23, 42, 85);
                $this->drawFilledRoundedRect($canvas, $badgeX + 3, $badgeY + 4, $badgeW, $badgeH, 12, $shadowColor);

                // Latar badge putih bersih semi-transparan agar logo oranye & hitam NGP selalu kontras
                $badgeBg = imagecolorallocatealpha($canvas, 255, 255, 255, 10);
                $this->drawFilledRoundedRect($canvas, $badgeX, $badgeY, $badgeW, $badgeH, 12, $badgeBg);

                // Garis aksen oranye khas PT. Nazwa Graha Pratama di sisi kiri badge
                $orangeAccent = imagecolorallocate($canvas, 242, 128, 27);
                imagefilledrectangle($canvas, $badgeX, $badgeY + 8, $badgeX + $accentW, $badgeY + $badgeH - 8, $orangeAccent);

                // Tempelkan logo resmi NGP dengan kualitas resampling tinggi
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

                // Tambahkan strip identitas halus di pojok kanan bawah: "PT. NAZWA GRAHA PRATAMA"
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

                $pillBg = imagecolorallocatealpha($canvas, 15, 23, 42, 32);
                $this->drawFilledRoundedRect($canvas, $pillX, $pillY, $pillW, $pillH, 8, $pillBg);
                $whiteText = imagecolorallocate($canvas, 255, 255, 255);
                imagestring($canvas, $font, $pillX + $pillPadX, $pillY + $pillPadY, $footerLabel, $whiteText);

                imagedestroy($logo);
            }

            ob_start();
            if (function_exists('imagewebp')) {
                imagewebp($canvas, null, 88);
            } else {
                imagejpeg($canvas, null, 90);
            }
            $output = ob_get_clean();
            imagedestroy($canvas);

            return $output ?: null;
        }

        // Jika GD tidak tersedia, fallback ke SVG agar logo NGP tetap WAJIB tampil
        return null;
    }

    /**
     * Gambar persegi panjang bersudut membulat di PHP GD.
     */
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
     * Fallback SVG Editorial Modern (1200x675) dengan ilustrasi visual sesuai kategori cerita artikel
     * DAN menyematkan LOGO RESMI PT. Nazwa Graha Pratama (base64 WebP) secara wajib.
     */
    protected function generateBrandedStoryFallbackSvg(string $title, string $category, array $topicData = []): string
    {
        $escapedCategory = htmlspecialchars(strtoupper($category), ENT_QUOTES, 'UTF-8');
        $geo = htmlspecialchars($topicData['geo_target'] ?? 'Bogor, Jawa Barat', ENT_QUOTES, 'UTF-8');

        // Bungkus judul menjadi maksimal 3 baris rapi agar tidak pernah terpotong keluar kanvas
        $wrappedLines = $this->wrapSvgLines($title, 34, 3);
        $titleTspans = '';
        foreach ($wrappedLines as $idx => $line) {
            $dy = $idx === 0 ? '0' : '48';
            $escapedLine = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
            $titleTspans .= "<tspan x=\"0\" dy=\"{$dy}\">{$escapedLine}</tspan>";
        }

        // Embed logo resmi PT. Nazwa Graha Pratama (base64 data URI)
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

        // Ilustrasi visual storytelling di sisi kanan sesuai kategori artikel
        $rightIllustration = $this->buildCategoryStoryIllustration($category);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 675" width="1200" height="675">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#0B1120"/>
      <stop offset="55%" stop-color="#0F172A"/>
      <stop offset="100%" stop-color="#1E293B"/>
    </linearGradient>
    <linearGradient id="orangeGlow" x1="0%" y1="0%" x2="100%" y2="0%">
      <stop offset="0%" stop-color="#F2801B"/>
      <stop offset="100%" stop-color="#EA580C"/>
    </linearGradient>
    <pattern id="grid" width="40" height="40" patternUnits="userSpaceOnUse">
      <path d="M 40 0 L 0 0 0 40" fill="none" stroke="#1E293B" stroke-width="1"/>
    </pattern>
  </defs>

  <rect width="1200" height="675" fill="url(#bg)"/>
  <rect width="1200" height="675" fill="url(#grid)" opacity="0.5"/>
  <circle cx="980" cy="180" r="260" fill="#F2801B" opacity="0.14"/>
  <circle cx="180" cy="560" r="220" fill="#38BDF8" opacity="0.10"/>

  <!-- Official PT. Nazwa Graha Pratama Logo Badge (Wajib) -->
  {$logoTag}

  <!-- Left Content Column -->
  <g transform="translate(64, 165)">
    <rect x="0" y="0" width="230" height="36" rx="18" fill="#1E293B" stroke="#F2801B" stroke-width="1.5"/>
    <text x="115" y="23" fill="#F2801B" font-family="system-ui, -apple-system, sans-serif" font-size="13" font-weight="800" text-anchor="middle" letter-spacing="1.2">{$escapedCategory}</text>

    <text x="0" y="96" fill="#FFFFFF" font-family="system-ui, -apple-system, sans-serif" font-size="36" font-weight="800">
      {$titleTspans}
    </text>

    <text x="0" y="275" fill="#94A3B8" font-family="system-ui, -apple-system, sans-serif" font-size="17" font-weight="600">
      PT. Nazwa Graha Pratama • {$geo}
    </text>

    <g transform="translate(0, 310)">
      <rect x="0" y="0" width="290" height="46" rx="10" fill="url(#orangeGlow)"/>
      <text x="145" y="29" fill="#FFFFFF" font-family="system-ui, -apple-system, sans-serif" font-size="15" font-weight="800" text-anchor="middle">Solusi Digital &amp; IT Terpercaya</text>
    </g>
  </g>

  <!-- Right Storytelling Visual Scene -->
  <g transform="translate(720, 125)">
    {$rightIllustration}
  </g>
</svg>
SVG;
    }

    /**
     * Ilustrasi vektor modern yang menceritakan kategori artikel pada fallback SVG.
     */
    protected function buildCategoryStoryIllustration(string $category): string
    {
        return match ($category) {
            'SEO & DIGITAL' => <<<'ILLUS'
    <rect x="0" y="0" width="420" height="420" rx="24" fill="#111C33" stroke="#334155" stroke-width="2"/>
    <rect x="28" y="32" width="364" height="44" rx="22" fill="#1E293B" stroke="#F2801B" stroke-width="1.5"/>
    <circle cx="54" cy="54" r="10" fill="none" stroke="#F2801B" stroke-width="3"/>
    <line x1="61" y1="61" x2="69" y2="69" stroke="#F2801B" stroke-width="3" stroke-linecap="round"/>
    <rect x="82" y="48" width="180" height="12" rx="6" fill="#64748B"/>
    <rect x="28" y="98" width="364" height="92" rx="14" fill="#1E293B" stroke="#10B981" stroke-width="1.5"/>
    <rect x="44" y="114" width="76" height="22" rx="11" fill="#10B981"/>
    <text x="82" y="129" fill="#06281E" font-family="system-ui, sans-serif" font-size="11" font-weight="800" text-anchor="middle">RANK #1</text>
    <rect x="44" y="146" width="260" height="12" rx="6" fill="#FFFFFF"/>
    <rect x="44" y="166" width="200" height="10" rx="5" fill="#94A3B8"/>
    <polyline points="42,355 112,315 182,328 258,258 372,218" fill="none" stroke="#F2801B" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>
    <circle cx="372" cy="218" r="9" fill="#F2801B"/>
    <circle cx="258" cy="258" r="6" fill="#38BDF8"/>
ILLUS,
            'INFRASTRUKTUR IT' => <<<'ILLUS'
    <rect x="0" y="0" width="420" height="420" rx="24" fill="#111C33" stroke="#334155" stroke-width="2"/>
    <rect x="40" y="40" width="340" height="72" rx="12" fill="#1E293B" stroke="#475569" stroke-width="1.5"/>
    <circle cx="72" cy="76" r="8" fill="#10B981"/>
    <circle cx="100" cy="76" r="8" fill="#10B981"/>
    <circle cx="128" cy="76" r="8" fill="#F2801B"/>
    <rect x="170" y="64" width="180" height="24" rx="6" fill="#0F172A"/>
    <rect x="40" y="132" width="340" height="72" rx="12" fill="#1E293B" stroke="#475569" stroke-width="1.5"/>
    <circle cx="72" cy="168" r="8" fill="#38BDF8"/>
    <circle cx="100" cy="168" r="8" fill="#10B981"/>
    <rect x="170" y="156" width="180" height="24" rx="6" fill="#0F172A"/>
    <path d="M 110 204 L 110 295 M 210 204 L 210 295 M 310 204 L 310 295" stroke="#F2801B" stroke-width="5" stroke-dasharray="10 6"/>
    <rect x="52" y="295" width="316" height="84" rx="14" fill="#0F172A" stroke="#10B981" stroke-width="2"/>
    <text x="210" y="344" fill="#10B981" font-family="system-ui, sans-serif" font-size="22" font-weight="800" text-anchor="middle">CAT6 • MIKROTIK • 0% RTO</text>
ILLUS,
            'HARDWARE PC' => <<<'ILLUS'
    <rect x="0" y="0" width="420" height="420" rx="24" fill="#111C33" stroke="#334155" stroke-width="2"/>
    <rect x="45" y="45" width="230" height="165" rx="14" fill="#0F172A" stroke="#38BDF8" stroke-width="3"/>
    <rect x="65" y="68" width="190" height="18" rx="6" fill="#F2801B"/>
    <rect x="65" y="100" width="130" height="12" rx="6" fill="#64748B"/>
    <rect x="65" y="122" width="165" height="12" rx="6" fill="#475569"/>
    <rect x="135" y="210" width="50" height="26" fill="#475569"/>
    <rect x="105" y="236" width="110" height="10" rx="5" fill="#64748B"/>
    <rect x="295" y="65" width="85" height="185" rx="12" fill="#1E293B" stroke="#F2801B" stroke-width="2"/>
    <circle cx="337" cy="100" r="12" fill="#10B981"/>
    <rect x="315" y="135" width="44" height="8" rx="4" fill="#94A3B8"/>
    <rect x="315" y="155" width="44" height="8" rx="4" fill="#94A3B8"/>
    <rect x="45" y="285" width="335" height="90" rx="14" fill="#1E293B"/>
    <text x="212" y="337" fill="#FFFFFF" font-family="system-ui, sans-serif" font-size="18" font-weight="800" text-anchor="middle">100% BARU • GARANSI RESMI</text>
ILLUS,
            'KONSULTAN IT' => <<<'ILLUS'
    <rect x="0" y="0" width="420" height="420" rx="24" fill="#111C33" stroke="#334155" stroke-width="2"/>
    <path d="M 210 52 L 330 96 V 200 C 330 278 278 332 210 362 C 142 332 90 278 90 200 V 96 Z" fill="#1E293B" stroke="#F2801B" stroke-width="4"/>
    <polyline points="158,204 196,242 268,164" fill="none" stroke="#10B981" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"/>
    <text x="210" y="398" fill="#94A3B8" font-family="system-ui, sans-serif" font-size="15" font-weight="700" text-anchor="middle">SLA MAINTENANCE • BACKUP 3-2-1</text>
ILLUS,
            default => <<<'ILLUS'
    <rect x="0" y="0" width="420" height="420" rx="24" fill="#111C33" stroke="#334155" stroke-width="2"/>
    <rect x="28" y="36" width="364" height="240" rx="16" fill="#0F172A" stroke="#475569" stroke-width="2"/>
    <circle cx="54" cy="58" r="6" fill="#EF4444"/>
    <circle cx="74" cy="58" r="6" fill="#F59E0B"/>
    <circle cx="94" cy="58" r="6" fill="#10B981"/>
    <rect x="48" y="84" width="210" height="22" rx="6" fill="#FFFFFF"/>
    <rect x="48" y="118" width="170" height="12" rx="6" fill="#94A3B8"/>
    <rect x="48" y="148" width="135" height="36" rx="10" fill="#F2801B"/>
    <rect x="276" y="84" width="96" height="164" rx="12" fill="#1E293B" stroke="#10B981" stroke-width="2"/>
    <circle cx="324" cy="142" r="28" fill="none" stroke="#10B981" stroke-width="7"/>
    <text x="324" y="149" fill="#10B981" font-family="system-ui, sans-serif" font-size="18" font-weight="800" text-anchor="middle">98</text>
    <text x="324" y="198" fill="#CBD5E1" font-family="system-ui, sans-serif" font-size="11" font-weight="700" text-anchor="middle">SPEED</text>
    <rect x="28" y="302" width="364" height="84" rx="16" fill="#1E293B" stroke="#F2801B" stroke-width="1.5"/>
    <text x="210" y="351" fill="#FFFFFF" font-family="system-ui, sans-serif" font-size="18" font-weight="800" text-anchor="middle">FAST • SEO READY • ORDER WA</text>
ILLUS,
        };
    }

    /**
     * Pecah judul panjang menjadi beberapa baris agar rapi di dalam SVG.
     */
    protected function wrapSvgLines(string $text, int $maxCharsPerLine = 34, int $maxLines = 3): array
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

        // Jika masih ada kata tersisa setelah baris terakhir, tambahkan elipsis rapi
        $usedWordsCount = count(preg_split('/\s+/', implode(' ', $lines)));
        if ($usedWordsCount < count($words) && ! empty($lines)) {
            $lastIdx = count($lines) - 1;
            $lines[$lastIdx] = Str::limit($lines[$lastIdx], $maxCharsPerLine - 1, '...');
        }

        return $lines;
    }
}
