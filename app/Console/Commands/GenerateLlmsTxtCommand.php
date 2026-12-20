<?php

namespace App\Console\Commands;

use App\Http\Controllers\LlmsTxtController;
use App\Services\NgpAgent\CompanyKnowledgeBase;
use Illuminate\Console\Command;

class GenerateLlmsTxtCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'ngp:generate-llms';

    /**
     * The console command description.
     */
    protected $description = 'Generate file fisik public/llms.txt dari profil perusahaan, layanan aktif, dan 15 artikel pilar terbaru';

    public function handle(LlmsTxtController $llmsTxtController, CompanyKnowledgeBase $knowledgeBase): int
    {
        $path = $llmsTxtController->writeStaticFile($knowledgeBase);
        $bytes = @filesize($path) ?: 0;

        $this->info("File public/llms.txt berhasil dibuat/diperbarui: {$path} ({$bytes} bytes)");

        return self::SUCCESS;
    }
}
