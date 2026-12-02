<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台案例收藏
 */
class AiworkCaseFavorite extends Model
{
    protected ?string $table = 'aiwork_case_favorite';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'case_id' => 'integer',
        'created_at' => 'datetime',
    ];
}
