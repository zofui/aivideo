<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkProjectAgent extends Model
{
    protected ?string $table = 'aiwork_project_agent';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'project_id' => 'integer',
        'uniacid' => 'integer',
        'modal_id' => 'integer',
        'version_id' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
