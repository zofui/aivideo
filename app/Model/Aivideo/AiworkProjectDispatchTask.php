<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkProjectDispatchTask extends Model
{
    protected ?string $table = 'aiwork_project_dispatch_task';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'project_id' => 'integer',
        'uniacid' => 'integer',
        'dispatch_request_id' => 'integer',
        'agent_id' => 'integer',
        'event_id' => 'integer',
        'sort' => 'integer',
        'requires_paid_generation' => 'integer',
        'aiwork_task_id' => 'integer',
        'result_artifact_id' => 'integer',
        'source_artifact_id' => 'integer',
        'source_item_index' => 'integer',
        'product_index' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
