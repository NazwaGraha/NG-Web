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
        $markdown = $this->buildMarkdown($knowledgeBase);

        return response($markdown, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Susun konten Markdown bersih `/llms.txt` dari Knowledge Base, layanan aktif, & 15 artikel pilar terbaru.
     */
    public function buildMarkdown(CompanyKnowledgeBase $knowledgeBase): string
    {
        $kb = $knowledgeBase->load();

        $lines = [
            "# {$kb['company_name']} ({$kb['brand_name']})",
            '',
            "> {$kb['company_profile']}",
            '',
            '## Profil & Kontak Resmi',
            "- **Website**: {$kb['website_url']}",
            "- **Alamat Kantor**: {$kb['address']}",
            "- **WhatsApp / Telepon**: {$kb['phone_display']} (https://wa.me/62".ltrim($kb['whatsapp'], '0').')',
            "- **Email**: {$kb['email']}",
            "- **Area Layanan**: {$kb['target_market']}",
            '',
            '## Layanan Utama & Estimasi Harga Mulai',
        ];

        $hasServices = false;
        if (Schema::hasTable('services')) {
            $services = Service::where('is_active', true)->orderBy('sort_order')->get();
            foreach ($services as $svc) {
                $hasServices = true;
                $rawPrice = trim((string) ($svc->price_starting_from ?? ''));
                if ($rawPrice !== '') {
                    $hasPrefix = (bool) preg_match('/^(mulai|sesuai|konsultasi)\b/i', $rawPrice);
                    $price = $hasPrefix ? " ({$rawPrice})" : " (Mulai {$rawPrice})";
                } else {
                    $price = '';
                }
                $lines[] = "- **{$svc->name}**{$price}: {$svc->short_description}";
            }
        }

        if (! $hasServices) {
            $lines[] = '- **Jasa Pembuatan Website Murah & Custom Laravel**: '.url('/jasa-pembuatan-website-murah');
            $lines[] = '- **Jasa SEO & GEO AI Optimization**: '.url('/jasa-seo-murah');
            $lines[] = '- **Instalasi Jaringan LAN & Wi-Fi Kantor**: '.url('/instalasi-jaringan-lan');
            $lines[] = '- **Pengadaan Komputer Kantor & Hardware IT**: '.url('/pengadaan-komputer');
            $lines[] = '- **Konsultan IT & Kontrak SLA Maintenance**: '.url('/konsultan-it-maintenance');
        }

        $lines[] = '';
        $lines[] = '## 15 Artikel Pilar & Panduan Terbaru';

        if (Schema::hasTable('articles')) {
            $articles = Article::published()
                ->orderByDesc('published_at')
                ->take(15)
                ->get(['title', 'slug', 'category', 'ai_tldr_summary', 'ai_summary', 'excerpt']);

            if ($articles->isEmpty()) {
                $lines[] = '- Daftar artikel edukasi: '.route('articles.index');
            } else {
                foreach ($articles as $art) {
                    $summary = trim((string) ($art->ai_tldr_summary ?: ($art->ai_summary ?: $art->excerpt)));
                    $summaryShort = \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', strip_tags($summary)), 180);
                    $lines[] = "- [{$art->title}](".route('articles.show', $art->slug).") — [{$art->category}] {$summaryShort}";
                }
            }
        }

        $lines[] = '';
        $lines[] = '## Sitemap & Kebijakan';
        $lines[] = '- Sitemap XML: '.route('sitemap');
        $lines[] = '- Kontak & Konsultasi: '.route('contact.index');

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
