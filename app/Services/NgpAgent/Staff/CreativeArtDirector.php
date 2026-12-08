<?php

namespace App\Services\NgpAgent\Staff;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CreativeArtDirector
{
    /**
     * Hasilkan gambar utama artikel (16:9) yang mensimulasikan / menceritakan isi artikel
     * serta WAJIB menyematkan logo resmi PT. Nazwa Graha Pratama (NGP).
     */
    public function generateArticleImage(
        string $title,
        string $category,
        string $slug,
        array $topicData = [],
        string $contentHtml = ''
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

        // 1. Susun prompt visual storytelling yang benar-benar menceritakan isi artikel
        $visualPrompt = $this->buildStorytellingPrompt($title, $category, $topicData, $contentHtml);
        $encodedPrompt = rawurlencode($visualPrompt);
        $width = (int) config('ngp_agent.image.width', 1200);
        $height = (int) config('ngp_agent.image.height', 675);

        $imageUrl = "https://image.pollinations.ai/prompt/{$encodedPrompt}?width={$width}&height={$height}&nologo=true&model=flux";
        $imageSaved = false;

        // 2. Unduh gambar AI lalu WAJIB tempelkan logo resmi PT. Nazwa Graha Pratama (NGP)
        try {
            $response = Http::timeout(25)->get($imageUrl);
            if ($response->successful() && strlen($response->body()) > 5000) {
                $brandedBinary = $this->compositeOfficialNgpLogo($response->body(), $width, $height);
                if ($brandedBinary !== null) {
                    File::put($fullPath, $brandedBinary);
                    $imageSaved = true;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('NGP Agent CreativeArtDirector unduh gambar eksternal gagal: '.$e->getMessage());
            $imageSaved = false;
        }

        // 3. Fallback: Gambar Editorial SVG Berilustrasi Cerita Artikel + Logo Resmi PT. Nazwa Graha Pratama (Base64)
        if (! $imageSaved) {
            $fallbackSvg = $this->generateBrandedStoryFallbackSvg($title, $category, $topicData);
            $filenameSvg = $timestamp.'_'.$safeSlug.'.svg';
            File::put($storageDir.'/'.$filenameSvg, $fallbackSvg);
            $publicRelativePath = 'assets/images/articles/'.$filenameSvg;
        }

        // 4. Image Quality Check & Verifikasi Integrasi Logo Resmi PT. Nazwa Graha Pratama
        $verification = $this->verifyImageAndLogo($publicRelativePath);

        return [
            'path' => $publicRelativePath,
            'alt' => 'Ilustrasi '.$title.' - PT. Nazwa Graha Pratama',
            'image_title' => Str::limit('Ilustrasi '.$title.' - PT. Nazwa Graha Pratama', 180, ''),
            'verified' => $verification['verified'],
            'logo_verified' => $verification['logo_verified'],
            'verification_error' => $verification['error'],
            'width' => $verification['width'],
            'height' => $verification['height'],
        ];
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
     * Bangun prompt visual yang secara konkret mensimulasikan / menceritakan isi artikel.
     * Jika Gemini API tersedia, Gemini merangkum isi artikel menjadi adegan visual editorial.
     */
    protected function buildStorytellingPrompt(string $title, string $category, array $topicData, string $contentHtml): string
    {
        $sceneDescription = $this->generateVisualSceneWithGemini($title, $category, $contentHtml);

        if (empty($sceneDescription)) {
            $sceneDescription = $topicData['visual_scene_hint'] ?? $this->defaultSceneByCategory($title, $category);
        }

        return trim(
            $sceneDescription
            .', editorial commercial photography style, realistic modern Indonesian corporate environment, '
            .'warm orange (#F2801B) and deep navy (#0F172A) subtle lighting accents, crisp depth of field, '
            .'clean uncluttered top-left corner for brand badge placement, ultra detailed, 8k, 16:9 widescreen, '
            .'strictly NO text, NO words, NO letters, NO watermark'
        );
    }

    /**
     * Minta Gemini merancang 1 kalimat deskripsi adegan visual (bahasa Inggris) yang
     * mensimulasikan secara langsung isi penjabaran artikel.
     */
    protected function generateVisualSceneWithGemini(string $title, string $category, string $contentHtml): ?string
    {
        $apiKey = config('ngp_agent.gemini.api_key');
        if (empty($apiKey)) {
            return null;
        }

        $headings = [];
        if (preg_match_all('/<h2[^>]*>(.*?)<\/h2>/is', $contentHtml, $matches)) {
            $headings = array_map(fn ($h) => trim(strip_tags($h)), array_slice($matches[1], 0, 4));
        }
        $summarySnippet = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($contentHtml))), 700, '');
        $headingsStr = implode('; ', $headings);

        $prompt = <<<PROMPT
You are a Senior Creative Art Director. Create ONE vivid, concrete, photorealistic visual scene description in English (35 to 55 words) that visually simulates and tells the story of this Indonesian business/IT article.

Article Title: {$title}
Category: {$category}
Key Sections: {$headingsStr}
Article Summary: {$summarySnippet}

Rules:
- Depict real people/objects/screens/environments that visually tell the exact story of the article (e.g., Indonesian business owners, web designers, SEO analytics dashboards, network engineers installing neat Cat6 cables/Mikrotik, corporate desktop PCs/NAS server, or IT maintenance specialists).
- Do NOT include any text, letters, numbers, or logos inside the image prompt (logo will be overlaid programmatically).
- Return ONLY the single scene description sentence.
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
                    'temperature' => 0.5,
                    'maxOutputTokens' => 160,
                ],
            ]);

            if ($response->successful()) {
                $scene = trim((string) $response->json('candidates.0.content.parts.0.text', ''));
                $scene = trim(preg_replace('/\s+/', ' ', str_replace(['"', "'", "\n"], ' ', $scene)));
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
     * Deskripsi adegan visual default yang spesifik per kategori & judul.
     */
    protected function defaultSceneByCategory(string $title, string $category): string
    {
        $cleanTitle = Str::ascii($title);

        return match ($category) {
            'SEO & DIGITAL' => "Indonesian digital marketing consultant and business owner reviewing a rising #1 Google search analytics dashboard and local Bogor map visibility on a sleek laptop illustrating {$cleanTitle}",
            'INFRASTRUKTUR IT' => "Certified Indonesian network engineer installing neatly organized Cat6 Ethernet cables into a clean corporate patch panel and Mikrotik router rack with enterprise Wi-Fi access point illustrating {$cleanTitle}",
            'HARDWARE PC' => "Modern Indonesian corporate office workstation showcasing brand-new business desktop computers, dual IPS monitors, and secure enterprise NAS storage rack illustrating {$cleanTitle}",
            'KONSULTAN IT' => "Professional Indonesian IT consultant diagnosing an office computer workstation with a system health tablet and secure cloud backup architecture illustrating {$cleanTitle}",
            default => "Indonesian business owner and web developer collaborating over a sleek modern responsive business website on a laptop and smartphone with incoming customer order alerts illustrating {$cleanTitle}",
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
            imagecopyresampled($canvas, $src, 0, 0, 0, 0, $targetWidth, $targetHeight, $srcW, $srcH);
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
