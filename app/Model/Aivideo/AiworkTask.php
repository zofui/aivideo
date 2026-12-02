<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台生成任务
 */
class AiworkTask extends Model
{
    protected ?string $table = 'aiwork_task';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'chatid' => 'integer',
        'workspace_id' => 'integer',
        'canvas_id' => 'integer',
        'canvas_node_id' => 'integer',
        'project_id' => 'integer',
        'project_dispatch_task_id' => 'integer',
        'modal_id' => 'integer',
        'version_id' => 'integer',
        'progress' => 'integer',
        'deduct_status' => 'integer',
        'consume_money' => 'float',
        'consume_jifen' => 'float',
        'poll_attempts' => 'integer',
        'is_abnormal' => 'integer',
        'unset' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'next_poll_at' => 'datetime',
    ];
}
