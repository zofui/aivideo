<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台对话结果
 */
class AiworkChatResult extends Model
{
    protected ?string $table = 'aiwork_chat_result';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'taskid' => 'integer',
        'chatid' => 'integer',
        'content' => 'string',
        'reasoning_content' => 'string',
        'finish_reason' => 'string',
        'usage_json' => 'string',
        'result_json' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
