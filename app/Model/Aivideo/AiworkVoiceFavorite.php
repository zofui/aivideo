<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台音色收藏
 */
class AiworkVoiceFavorite extends Model
{
    protected ?string $table = 'aiwork_voice_favorite';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'voice_id' => 'integer',
        'created_at' => 'datetime',
    ];
}
