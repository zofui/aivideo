<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 工作台资源资产
 */
class AiworkAsset extends Model
{
    protected ?string $table = 'aiwork_asset';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'taskid' => 'integer',
        'path' => 'string',
        'url' => 'string',
        'name' => 'string',
        'filekey' => 'string',
        'storage' => 'string',
        'usetype' => 'integer',
        'type' => 'integer',
        'format' => 'string',
        'size' => 'integer',
        'resolution' => 'string',
        'source_url' => 'string',
        'is_transferred' => 'integer',
        'sync_attempts' => 'integer',
        'sync_error' => 'string',
        'next_sync_at' => 'datetime',
        'synced_at' => 'datetime',
        'status' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
