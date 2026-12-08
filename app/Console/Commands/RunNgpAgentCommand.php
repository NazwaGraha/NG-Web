<?php

namespace App\Console\Commands;

use App\Jobs\RunNgpAgentJob;
use App\Services\NgpAgent\NgpAgentManager;
use Illuminate\Console\Command;

class RunNgpAgentCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'ngp:run-agent 
                            {--topic= : Topik kustom yang ingin ditulis} 
                            {--mode=draft : Mode penerbitan (Draft-Only Policy: selalu disimpan sebagai Draft)} 
                            {--queue : Jalankan melalui Laravel Queue Job dengan mekanisme retry}
                            {--source=manual_cli : Sumber pemicu eksekusi (scheduler, manual_cli, retry)}
                            {--dry-run : Uji coba penulisan tanpa menyimpan ke database}';

    /**
     * The console command description.
     */
    protected $description = 'Jalankan NGP AI Agent untuk memproduksi artikel SEO/GEO 2.500+ kata + logo resmi (Draft-Only)';

    /**
     * Execute the console command.
     */
    public function handle(NgpAgentManager $agentManager): int
    {
        $this->info('====================================================');
        $this->info('🤖 Memulai Siklus NGP Agent (Autonomous Marketing Team)');
        $this->info('====================================================');

        $customTopic = $this->option('topic') ?: null;
        $isDryRun = (bool) $this->option('dry-run');
        $useQueue = (bool) $this->option('queue');
        $source = (string) ($this->option('source') ?: 'manual_cli');

        if ($useQueue && ! $isDryRun) {
            RunNgpAgentJob::dispatch($customTopic, $source);
            $this->info('✅ Job RunNgpAgentJob berhasil dikirim ke antrean (Queue) dengan Draft-Only Policy.');

            return self::SUCCESS;
        }

        $this->line('• Kebijakan Terbit : <fg=yellow>DRAFT-ONLY (Wajib Review Admin)</>');
        $this->line('• Dry Run          : '.($isDryRun ? '<fg=cyan>YA</>' : '<fg=green>TIDAK</>'));
        if ($customTopic) {
            $this->line('• Topik Kustom     : <fg=magenta>'.$customTopic.'</>');
        }

        $this->newLine();
        $this->info('⏳ Memproses (KB -> Keyword -> Writer 2500+ -> SEO/GEO -> Image+Logo -> 10-Stage QC -> Draft)...');

        $result = $agentManager->produceArticle($customTopic, 'draft', $isDryRun, $source);

        if (! $result['success']) {
            $this->error('❌ Gagal: '.$result['message']);

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('====================================================');
        $this->info('✅ PRODUKSI ARTIKEL SELESAI DENGAN SUKSES!');
        $this->info('====================================================');

        if ($isDryRun) {
            $this->line('• Judul           : <fg=green>'.$result['topic']['title'].'</>');
            $this->line('• Target Keyword  : <fg=yellow>'.$result['meta']['focus_keyword'].'</>');
            $this->line('• Target Wilayah  : '.$result['topic']['geo_target']);
            $this->line('• Jumlah Kata     : <fg=cyan>'.$result['word_count'].' kata</>');
            $this->line('• QC Status       : <fg=green>'.($result['qc']['status'] ?? 'N/A').' (Skor Internal: '.($result['qc']['internal_score'] ?? 0).'/100)</>');
            $this->line('• File Gambar     : '.$result['image']['path']);
            $this->newLine();
            $this->line('Cuplikan Awal Konten:');
            $this->comment($result['preview_content']);
        } else {
            $article = $result['article'];
            $this->line('• ID Artikel      : <fg=cyan>'.$article->id.'</>');
            $this->line('• Judul           : <fg=green>'.$article->title.'</>');
            $this->line('• Slug            : '.$article->slug);
            $this->line('• Kategori        : '.$article->category);
            $this->line('• Target GEO      : '.$article->geo_target);
            $this->line('• Jumlah Kata     : <fg=cyan>'.$result['word_count'].' kata</>');
            $this->line('• Status DB       : <fg=yellow>DRAFT (Menunggu Persetujuan Admin)</>');
            $this->line('• QC Internal     : <fg=green>'.$article->quality_status.' ('.$article->seo_quality_score.'/100)</>');
            $this->line('• Path Gambar     : '.$article->image);
            $this->newLine();
            $this->info('👉 Artikel dapat ditinjau dan disetujui Admin di: '.url('/admin/articles/'.$article->id.'/edit'));
        }

        $this->newLine();

        return self::SUCCESS;
    }
}
