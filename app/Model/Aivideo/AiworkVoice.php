<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台音色模板与用户上传音色。
 */
class AiworkVoice extends Model
{
    protected ?string $table = 'aiwork_voice';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'category_id' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
