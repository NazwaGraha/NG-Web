<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Service;
use App\Services\NgpAgent\CompanyKnowledgeBase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class LlmsTxtController extends Controller
{
    /**
     * Sajikan rute publik `/llms.txt` dalam format Markdown bersih untuk crawler AI
     * (ChatGPT Search, Google Gemini, Perplexity, ClaudeBot, dll).
     */
    public function index(CompanyKnowledgeBase $knowledgeBase): Response
    {
        $content = $this->buildMarkdown($knowledgeBase);

        return response($content, 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * Susun konten Markdown bersih `/llms.txt` dari Knowledge Base, layanan aktif, & 15 artikel pilar terbaru.
     */
    public function buildMarkdown(CompanyKnowledgeBase $knowledgeBase): string
    {
        $kb = $knowledgeBase->load();
        $baseUrl = rtrim($kb['website_url'] ?: 'https://nazwagraha.com', '/');

        $lines = [
            "# {$kb['company_name']} ({$kb['brand_name']})",
            '',
            "> {$kb['company_profile']}",
            '',
            '## Profil & Kontak Resmi',
            "- **Website**: {$baseUrl}",
            '- **Alamat Kantor**: Jl. Banjarwangi 1 Blok A2 no.9 RT.2 RW.2 Banjarwangi, Ciawi, Bogor, Jawa Barat 16720',
            '- **WhatsApp / Telepon**: +6281298506111 (https://wa.me/6281298506111)',
            "- **Email**: {$kb['email']}",
            '- **Jam Operasional**: Senin–Sabtu 08:00–21:00 WIB',
            '- **Cakupan Layanan**: Ciawi, Bogor, Sentul, Cibinong, Citeureup, Gunung Putri, Depok, Jakarta, Tangerang, Bekasi, Sukabumi & seluruh Indonesia',
            '',
            '## Layanan Utama & Estimasi Harga Transparan',
            "- **Pembuatan Website Bisnis & Landing Page** (Landing Page mulai Rp 499.000 | Website Company Profile / Bisnis Lengkap mulai Rp 799.000): {$baseUrl}/jasa-pembuatan-website-murah",
            "- **Instalasi Jaringan LAN, Wi-Fi Kantor & Rack Server** (Gratis Survey & Audit Jaringan area Bogor & Ciawi | Paket mulai Rp 650.000): {$baseUrl}/instalasi-jaringan-lan",
            "- **Jasa SEO & GEO Lokal (Google & AI Search)** (Mulai Rp 850.000): {$baseUrl}/jasa-seo-murah",
            "- **Pengadaan Komputer Kantor & Hardware IT** (Unit baru bergaransi resmi distributor sesuai spesifikasi): {$baseUrl}/pengadaan-komputer",
            "- **Konsultan IT & Maintenance Kantor (SLA)** (Mulai Rp 350.000 — dukungan Remote & On-Site): {$baseUrl}/konsultan-it-maintenance",
        ];

        $lines[] = '';
        $lines[] = '## Artikel Pilar & Panduan Terbaru';

        if (Schema::hasTable('articles')) {
            $articles = Article::published()
                ->orderByDesc('published_at')
                ->take(15)
                ->get(['title', 'slug', 'category', 'ai_tldr_summary', 'ai_summary', 'excerpt']);

            if ($articles->isEmpty()) {
                $lines[] = "- Daftar artikel & edukasi IT: {$baseUrl}/berita";
            } else {
                foreach ($articles as $art) {
                    $summary = trim((string) ($art->ai_tldr_summary ?: ($art->ai_summary ?: $art->excerpt)));
                    $summaryShort = \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', strip_tags($summary)), 180);
                    $lines[] = "- [{$art->title}]({$baseUrl}/{$art->slug}) — [{$art->category}] {$summaryShort}";
                }
            }
        }

        $lines[] = '';
        $lines[] = '## Tautan Penting & Sitemap';
        $lines[] = "- Halaman Utama: {$baseUrl}/";
        $lines[] = "- News & Edukasi Teknologi: {$baseUrl}/berita";
        $lines[] = "- Kontak & Konsultasi: {$baseUrl}/contact-us";
        $lines[] = "- Sitemap XML: {$baseUrl}/sitemap.xml";

        return implode("\n", $lines)."\n";
    }

    /**
     * Simpan output Markdown `llms.txt` ke file fisik `public/llms.txt` (agar terbaca langsung oleh web server/CDN).
     */
    public function writeStaticFile(CompanyKnowledgeBase $knowledgeBase, ?string $targetPath = null): string
    {
        $path = $targetPath ?: public_path('llms.txt');
        $markdown = $this->buildMarkdown($knowledgeBase);
        File::put($path, $markdown);

        return $path;
    }
}
