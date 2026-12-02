<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 无限画布节点
 */
class AiworkCanvasNode extends Model
{
    protected ?string $table = 'aiwork_canvas_node';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'canvas_id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
