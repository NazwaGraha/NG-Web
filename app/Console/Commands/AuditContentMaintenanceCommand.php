<?php

namespace App\Console\Commands;

use App\Services\NgpAgent\ContentMaintainerService;
use App\Services\NgpAgent\IntentKeywordStrategistService;
use App\Models\NgpAgentKeywordOpportunity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class AuditContentMaintenanceCommand extends Command
{
    protected $signature = 'ngp:audit-content
                            {--days=60 : Batas usia hari artikel terbit untuk ditandai perlu penyegaran}
                            {--refresh-keywords : Otomatis riset 5 peluang keyword baru jika antrean aktif < 5}';

    protected $description = 'Divisi 4 (Content Maintainer): Audit berkala artikel terbit (>60-90 hari / 0 klik WA / meta tidak ideal) & jaga stok peluang keyword';

    public function handle(
        ContentMaintainerService $maintainer,
        IntentKeywordStrategistService $strategist
    ): int {
        $days = max(1, (int) $this->option('days'));
        $this->info("Menjalankan Audit Pemeliharaan Konten NGP Agent (ambang usia >= {$days} hari)...");

        $report = $maintainer->auditPublishedArticles($days, max($days + 30, 90));

        $newKeywordsCount = 0;
        if ($this->option('refresh-keywords') && Schema::hasTable('ngp_agent_keyword_opportunities')) {
            $activeQuery = NgpAgentKeywordOpportunity::where('status', '!=', 'published');
            if (Schema::hasColumn('ngp_agent_keyword_opportunities', 'archived_at')) {
                $activeQuery->whereNull('archived_at');
            }
            if ($activeQuery->count() < 5) {
                $newKeywordsCount = $strategist->generateOpportunities(5)->count();
            }
        }

        $this->table(
            ['Metrik Audit Content Maintainer', 'Nilai'],
            [
                ['Total Artikel Terbit Diaudit', (string) ($report['total_published'] ?? 0)],
                ['Artikel Butuh Pemeliharaan', (string) ($report['needs_maintenance_count'] ?? 0)],
                ['Prioritas Tinggi (HIGH)', (string) ($report['high_priority_count'] ?? 0)],
                ['Peluang Keyword Baru Ditambahkan', (string) $newKeywordsCount],
                ['Waktu Audit', (string) ($report['audited_at'] ?? now('Asia/Jakarta')->toIso8601String())],
            ]
        );

        $this->info('Audit Content Maintainer selesai.');

        return self::SUCCESS;
    }
}
