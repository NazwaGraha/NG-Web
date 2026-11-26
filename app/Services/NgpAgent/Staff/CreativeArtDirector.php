<?php

namespace App\Services\NgpAgent\Staff;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class CreativeArtDirector
{
    /**
     * Hasilkan gambar thumbnail artikel (16:9) secara gratis tanpa biaya langganan.
     * Menggunakan Pollinations.ai (Free Flux/SDXL endpoint) dengan fallback generator lokal.
     */
    public function generateArticleImage(string $title, string $category, string $slug): array
    {
        $storageDir = public_path('assets/images/articles');
        if (! File::isDirectory($storageDir)) {
            File::makeDirectory($storageDir, 0755, true, true);
        }

        $filename = time().'_'.Str::slug(Str::limit($slug, 40, '')).'.webp';
        $fullPath = $storageDir.'/'.$filename;
        $publicRelativePath = 'assets/images/articles/'.$filename;

        // Susun prompt gambar bertema konsisten: Dark Slate #0B1120, Orange #F2801B glow, Cyber-Tech Isometric 3D
        $cleanTitle = Str::ascii($title);
        $prompt = "Modern high tech 3D isometric representation of {$cleanTitle}, related to {$category}, corporate dark charcoal background #0B1120, glowing vibrant orange accents #F2801B, glowing blue server racks, clean data cables, professional IT infrastructure, high end digital agency quality, octane render, photorealistic, 8k, cinematic lighting, 16:9 ratio, no text watermarks";
        $encodedPrompt = urlencode($prompt);

        $imageUrl = "https://image.pollinations.ai/prompt/{$encodedPrompt}?width=1200&height=675&nologo=true&model=flux";

        $imageSaved = false;

        // Coba unduh dari Pollinations.ai dengan timeout aman
        try {
            $response = Http::timeout(15)->get($imageUrl);
            if ($response->successful() && strlen($response->body()) > 5000) {
                File::put($fullPath, $response->body());
                $imageSaved = true;
            }
        } catch (\Throwable $e) {
            // Silently fallback jika network offline
            $imageSaved = false;
        }

        // Fallback jika unduhan gagal (misal koneksi server sedang offline)
        // Kita buat gambar SVG branded NGP resolusi tinggi dan simpan sebagai webp/svg
        if (! $imageSaved) {
            $fallbackSvg = $this->generateFallbackSvg($title, $category);
            $filenameSvg = time().'_'.Str::slug(Str::limit($slug, 40, '')).'.svg';
            File::put($storageDir.'/'.$filenameSvg, $fallbackSvg);
            $publicRelativePath = 'assets/images/articles/'.$filenameSvg;
        }

        return [
            'path' => $publicRelativePath,
            'alt' => 'Ilustrasi panduan '.$title.' oleh Nazwa Graha Pratama Bogor',
        ];
    }

    /**
     * Fallback SVG modern jika jaringan eksternal sedang offline.
     */
    protected function generateFallbackSvg(string $title, string $category): string
    {
        $escapedTitle = htmlspecialchars(Str::limit($title, 65), ENT_QUOTES, 'UTF-8');
        $escapedCategory = htmlspecialchars(strtoupper($category), ENT_QUOTES, 'UTF-8');

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 675" width="1200" height="675">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#0B1120"/>
      <stop offset="50%" stop-color="#0F172A"/>
      <stop offset="100%" stop-color="#020617"/>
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
  <rect width="1200" height="675" fill="url(#grid)" opacity="0.6"/>
  
  <circle cx="1050" cy="150" r="280" fill="#F2801B" opacity="0.12" filter="blur(60px)"/>
  <circle cx="150" cy="525" r="220" fill="#3B82F6" opacity="0.10" filter="blur(50px)"/>

  <g transform="translate(100, 180)">
    <!-- Category Badge -->
    <rect x="0" y="0" width="220" height="38" rx="19" fill="#1E293B" stroke="#F2801B" stroke-width="1.5"/>
    <text x="110" y="24" fill="#F2801B" font-family="system-ui, -apple-system, sans-serif" font-size="13" font-weight="bold" text-anchor="middle" letter-spacing="1">{$escapedCategory}</text>
    
    <!-- Title -->
    <text x="0" y="110" fill="#FFFFFF" font-family="system-ui, -apple-system, sans-serif" font-size="38" font-weight="800" width="1000">
      <tspan x="0" dy="0">{$escapedTitle}</tspan>
    </text>
    
    <text x="0" y="210" fill="#94A3B8" font-family="system-ui, -apple-system, sans-serif" font-size="20">
      Solusi IT Konsultan Terpercaya &amp; Teruji Lapangan di Bogor
    </text>

    <!-- Brand Signature -->
    <g transform="translate(0, 270)">
      <rect x="0" y="0" width="240" height="48" rx="8" fill="url(#orangeGlow)"/>
      <text x="120" y="30" fill="#FFFFFF" font-family="system-ui, -apple-system, sans-serif" font-size="16" font-weight="bold" text-anchor="middle">Nazwa Graha Pratama</text>
    </g>
  </g>
</svg>
SVG;
    }
}
