<?php

namespace App\Console\Commands;

use App\Services\NgpAgent\GscFeedbackLoopService;
use Illuminate\Console\Command;

class ImportGscFeedbackCommand extends Command
{
    protected $signature = 'ngp:import-gsc
                            {file? : Path ke file ekspor CSV/JSON dari Google Search Console (kosongkan untuk memakai baseline GSC aktual)}';

    protected $description = 'Impor data Google Search Console (CSV/JSON) ke GSC Feedback Loop NGP Agent untuk memprioritaskan kueri Striking Distance (posisi 8-30) & kueri lokal';

    public function handle(GscFeedbackLoopService $gscService): int
    {
        $file = $this->argument('file');

        $insights = ! empty($file)
            ? $gscService->importFromFile((string) $file)
            : $gscService->seedBaselineFromCurrentGsc();

        $this->info('GSC Feedback Loop NGP Agent berhasil diperbarui (sumber: '.$insights['source'].').');

        $this->table(
            ['Metrik GSC Feedback Loop', 'Jumlah'],
            [
                ['Total Kueri Dianalisis', (string) ($insights['total_queries_analyzed'] ?? 0)],
                ['Kueri Striking Distance (Posisi 8-30, CTR < 2%)', (string) count($insights['striking_distance_queries'] ?? [])],
                ['Kueri Lokal Prioritas Tinggi', (string) count($insights['local_high_intent_queries'] ?? [])],
            ]
        );

        if (! empty($insights['striking_distance_queries'])) {
            $this->info('Prioritas Striking Distance (Target Naik ke Halaman 1):');
            $this->table(
                ['Kueri', 'Tayangan', 'Klik', 'CTR (%)', 'Posisi'],
                array_map(fn ($q) => [
                    $q['query'],
                    (string) $q['impressions'],
                    (string) $q['clicks'],
                    $q['ctr'].'%',
                    (string) $q['position'],
                ], array_slice($insights['striking_distance_queries'], 0, 5))
            );
        }

        return self::SUCCESS;
    }
}
