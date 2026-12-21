<?php

namespace App\Console\Commands;

use App\Services\NgpAgent\NgpAgentLearningMemory;
use Illuminate\Console\Command;

class RefreshNgpKnowledgeCommand extends Command
{
    protected $signature = 'ngp:refresh-knowledge';

    protected $description = 'Sinkronkan CompanyKnowledgeBase & NgpAgentLearningMemory (layanan, harga riil, inventaris keyword, internal link, klik WA, dan evaluasi QC/logs)';

    public function handle(NgpAgentLearningMemory $learningMemory): int
    {
        $this->info('Menjalankan Auto-Upgrade Knowledge & Learning Memory NGP Agent...');

        $snapshot = $learningMemory->refreshKnowledge('artisan_command');

        $this->table(
            ['Metrik Pengetahuan NGP Agent', 'Jumlah / Nilai'],
            [
                ['Layanan Aktif Disinkronkan (`services`)', (string) ($snapshot['services_synced'] ?? 0)],
                ['Halaman Layanan Disinkronkan (`service_pages`)', (string) ($snapshot['service_pages_synced'] ?? 0)],
                ['Inventaris Artikel Terpantau (Anti-Kanibalisasi)', (string) count($snapshot['tracked_articles_inventory'] ?? [])],
                ['Artikel Pilar Aktif (`published`)', (string) count($snapshot['pillar_articles'] ?? [])],
                ['Top Konverter Klik WA (`articles`)', (string) count($snapshot['top_wa_converting'] ?? [])],
                ['Top Konverter Klik WA (`keyword_opportunities`)', (string) count($snapshot['top_converting_opportunities'] ?? [])],
                ['Catatan Evaluasi QC & Logs Tersimpan', (string) count($snapshot['evaluation_lessons'] ?? [])],
                ['Kategori Terakhir Dipakai', (string) ($snapshot['last_category_used'] ?: '-')],
                ['Waktu Sinkronisasi', (string) ($snapshot['refreshed_at'] ?? now('Asia/Jakarta')->toIso8601String())],
            ]
        );

        $this->info('Knowledge Base & Learning Memory NGP Agent berhasil diperbarui.');

        return self::SUCCESS;
    }
}
