<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台案例分类
 */
class AiworkCaseCategory extends Model
{
    protected ?string $table = 'aiwork_case_category';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
