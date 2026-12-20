<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NgpAgentKeywordOpportunity extends Model
{
    protected $table = 'ngp_agent_keyword_opportunities';

    protected $fillable = [
        'keyword',
        'intent',
        'target_location',
        'competitor_gap_note',
        'priority_score',
        'status',
        'article_id',
        'wa_clicks_count',
        'archived_at',
    ];

    protected $casts = [
        'priority_score' => 'integer',
        'wa_clicks_count' => 'integer',
        'archived_at' => 'datetime',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
