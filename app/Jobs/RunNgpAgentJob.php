<?php

namespace App\Jobs;

use App\Services\NgpAgent\NgpAgentManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class RunNgpAgentJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Jumlah maksimal percobaan ulang otomatis bila terjadi gangguan jaringan/AI.
     */
    public int $tries = 3;

    /**
     * Jeda antar retry (detik): 1 menit, 5 menit, 15 menit.
     *
     * @var array<int, int>
     */
    public array $backoff = [60, 300, 900];

    /**
     * Durasi kunci keunikan job agar tidak terjadi double execution (15 menit).
     */
    public int $uniqueFor = 900;

    public function __construct(
        public ?string $customTopic = null,
        public string $triggerSource = 'scheduler'
    ) {}

    public function uniqueId(): string
    {
        return 'ngp_agent_daily_job_'.($this->customTopic ? md5($this->customTopic) : date('Y-m-d'));
    }

    public function handle(NgpAgentManager $agentManager): void
    {
        $retryCount = max(0, $this->attempts() - 1);

        $result = $agentManager->produceArticle(
            customTopic: $this->customTopic,
            mode: 'draft', // STRICT DRAFT-ONLY POLICY
            dryRun: false,
            triggerSource: $this->triggerSource,
            retryCount: $retryCount
        );

        if (! ($result['success'] ?? false)) {
            throw new RuntimeException($result['message'] ?? 'NGP Agent job execution failed.');
        }
    }
}
