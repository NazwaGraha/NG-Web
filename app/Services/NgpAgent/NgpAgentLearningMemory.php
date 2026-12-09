<?php

namespace App\Services\NgpAgent;

use App\Models\Article;
use Illuminate\Support\Facades\Schema;

class NgpAgentLearningMemory
{
    /**
     * Bangun blok memori pembelajaran otomatis dari riwayat artikel terbit & hasil audit QC sebelumnya
     * agar NGP Agent semakin hari semakin pintar, konsisten, bebas pengulangan, dan otomatis membangun internal link.
     */
    public function buildPromptMemory(string $category): string
    {
        try {
            if (! Schema::hasTable('articles')) {
                return '';
            }

            $recentPublished = Article::published()
                ->orderByDesc('published_at')
                ->take(8)
                ->get(['title', 'slug', 'category', 'focus_keyword']);

            $recentQcLessons = [];
            if (Schema::hasColumn('articles', 'quality_report')) {
                $recentAgentArticles = Article::where('generated_by_agent', true)
                    ->orderByDesc('id')
                    ->take(5)
                    ->get(['quality_report']);

                foreach ($recentAgentArticles as $art) {
                    $report = is_array($art->quality_report) ? $art->quality_report : [];
                    foreach (array_merge($report['critical_failures'] ?? [], $report['warnings'] ?? []) as $issue) {
                        if (is_string($issue) && $issue !== '') {
                            $recentQcLessons[] = $issue;
                        }
                    }
                }
            }
            $recentQcLessons = array_slice(array_values(array_unique($recentQcLessons)), 0, 5);

            $lines = ["MEMORI PEMBELAJARAN & KONTEKS KONTEN EXISTING (AGAR SEMAKIN PINTAR & TERHUBUNG):"];

            if ($recentPublished->isNotEmpty()) {
                $lines[] = '- Artikel yang SUDAH TERBIT di nazwagraha.com (JANGAN duplikasi sudut pandang; sisipkan 1-2 tautan internal natural jika relevan):';
                foreach ($recentPublished as $pub) {
                    $lines[] = "  * [{$pub->category}] {$pub->title} (URL: /{$pub->slug} | Keyword: {$pub->focus_keyword})";
                }
            }

            if (! empty($recentQcLessons)) {
                $lines[] = '- Catatan evaluasi QC sebelumnya yang WAJIB dihindari pada artikel ini:';
                foreach ($recentQcLessons as $lesson) {
                    $lines[] = "  * {$lesson}";
                }
            } else {
                $lines[] = '- Pertahankan standar kualitas tinggi: kedalaman teknis nyata, struktur heading rapi, bebas klaim palsu, dan fokus konversi konsultasi.';
            }

            return implode("\n", $lines);
        } catch (\Throwable $e) {
            return '';
        }
    }
}
