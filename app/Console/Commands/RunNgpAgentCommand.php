<?php

namespace App\Console\Commands;

use App\Services\NgpAgent\NgpAgentManager;
use Illuminate\Console\Command;

class RunNgpAgentCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'ngp:run-agent 
                            {--topic= : Topik kustom yang ingin ditulis} 
                            {--mode= : Mode penerbitan (draft atau published)} 
                            {--dry-run : Uji coba penulisan tanpa menyimpan ke database}';

    /**
     * The console command description.
     */
    protected $description = 'Jalankan NGP AI Agent untuk memproduksi artikel bisnis SEO/GEO 2.500+ kata lengkap dengan visual';

    /**
     * Execute the console command.
     */
    public function handle(NgpAgentManager $agentManager): int
    {
        $this->info('====================================================');
        $this->info('🤖 Memulai Siklus NGP Agent (Autonomous Marketing Team)');
        $this->info('====================================================');

        $customTopic = $this->option('topic');
        $mode = $this->option('mode') ?: config('ngp_agent.publish_mode', 'draft');
        $isDryRun = (bool) $this->option('dry-run');

        $this->line('• Mode Penerbitan : <fg=yellow>'.strtoupper($mode).($mode === 'draft' ? ' (Opsi A: Review Mode)' : '').'</>');
        $this->line('• Dry Run         : '.($isDryRun ? '<fg=cyan>YA</>' : '<fg=green>TIDAK</>'));
        if ($customTopic) {
            $this->line('• Topik Kustom    : <fg=magenta>'.$customTopic.'</>');
        }

        $this->newLine();
        $this->info('⏳ Sedang memproses (Strategist -> Writer -> Art Director -> SEO Auditor -> Publisher)...');

        $result = $agentManager->produceArticle($customTopic, $mode, $isDryRun);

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
            $this->line('• Target Keyword  : <fg=yellow>'.$result['topic']['focus_keyword'].'</>');
            $this->line('• Target Wilayah  : '.$result['topic']['geo_target']);
            $this->line('• Estimasi Kata   : <fg=cyan>'.$result['word_count'].' kata</>');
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
            $this->line('• Status DB       : <fg=yellow>'.$result['status'].'</>');
            $this->line('• Path Gambar     : '.$article->image);
            $this->newLine();
            $this->info('👉 Artikel dapat ditinjau dan diedit oleh Admin di: '.url('/admin/articles/'.$article->id.'/edit'));
        }

        $this->newLine();

        return self::SUCCESS;
    }
}
