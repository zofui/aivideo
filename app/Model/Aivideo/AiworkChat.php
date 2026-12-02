<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台对话会话
 */
class AiworkChat extends Model
{
    protected ?string $table = 'aiwork_chat';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'workspace_id' => 'integer',
        'product_type' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
