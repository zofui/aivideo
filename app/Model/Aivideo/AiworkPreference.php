<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台管理员偏好
 */
class AiworkPreference extends Model
{
    protected ?string $table = 'aiwork_preference';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'product_type' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
