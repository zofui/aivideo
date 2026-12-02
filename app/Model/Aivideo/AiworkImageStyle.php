<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkImageStyle extends Model
{
    protected ?string $table = 'aiwork_image_style';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'category_id' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
