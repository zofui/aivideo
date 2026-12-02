<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

class AiworkAssetArchive extends Model
{
    protected ?string $table = 'aiwork_asset_archive';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'adminid' => 'integer',
        'total_count' => 'integer',
        'success_count' => 'integer',
        'failed_count' => 'integer',
        'storage_uniacid' => 'integer',
        'archive_size' => 'integer',
        'expires_at' => 'datetime',
        'finished_at' => 'datetime',
        'cleaned_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
