<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NgpAgentLog extends Model
{
    protected $table = 'ngp_agent_logs';

    protected $fillable = [
        'article_id',
        'trigger_source',
        'stage',
        'status',
        'duration_ms',
        'retry_count',
        'topic',
        'error_message',
        'context',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'context' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration_ms' => 'integer',
        'retry_count' => 'integer',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
