<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkProjectArtifact extends Model
{
    protected ?string $table = 'aiwork_project_artifact';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'project_id' => 'integer',
        'uniacid' => 'integer',
        'agent_id' => 'integer',
        'version' => 'integer',
        'parent_artifact_id' => 'integer',
        'dispatch_task_id' => 'integer',
        'source_event_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
