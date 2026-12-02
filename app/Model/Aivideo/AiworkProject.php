<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkProject extends Model
{
    protected ?string $table = 'aiwork_project';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'schema_version' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'workspace_id' => 'integer',
        'chat_id' => 'integer',
        'project_mode' => 'string',
        'progress' => 'integer',
        'current_role_sort' => 'integer',
        'next_role_id' => 'integer',
        'final_review_done' => 'integer',
        'requirements_ready' => 'integer',
        'dynamic_scheduling' => 'integer',
        'event_seq' => 'integer',
        'total_tokens' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
