<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkProjectAgentLog extends Model
{
    protected ?string $table = 'aiwork_project_agent_log';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'project_id' => 'integer',
        'event_id' => 'integer',
        'agent_id' => 'integer',
        'modal_id' => 'integer',
        'version_id' => 'integer',
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'total_tokens' => 'integer',
        'estimated_yuan' => 'float',
        'deduct_status' => 'integer',
        'consume_money' => 'float',
        'consume_jifen' => 'float',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
