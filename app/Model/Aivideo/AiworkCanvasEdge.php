<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 无限画布节点关系
 */
class AiworkCanvasEdge extends Model
{
    protected ?string $table = 'aiwork_canvas_edge';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'canvas_id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'node_id' => 'integer',
        'parent_node_id' => 'integer',
        'sort_order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
