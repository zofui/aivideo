<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkProjectGenerationApproval extends Model
{
    protected ?string $table = 'aiwork_project_generation_approval';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'project_id' => 'integer',
        'uniacid' => 'integer',
        'dispatch_request_id' => 'integer',
        'adminid' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'decided_at' => 'datetime',
    ];
}
