<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkProjectEvent extends Model
{
    protected ?string $table = 'aiwork_project_event';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'project_id' => 'integer',
        'uniacid' => 'integer',
        'seq' => 'integer',
        'role_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
