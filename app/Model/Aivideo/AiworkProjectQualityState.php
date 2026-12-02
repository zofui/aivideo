<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkProjectQualityState extends Model
{
    protected ?string $table = 'aiwork_project_quality_state';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'project_id' => 'integer',
        'uniacid' => 'integer',
        'creative_type' => 'string',
        'revision_count' => 'integer',
        'pending_recheck' => 'string',
        'best_score' => 'integer',
        'best_artifact_id' => 'integer',
        'best_artifact_version' => 'integer',
        'best_qa_event_id' => 'integer',
        'recovery_artifact_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
