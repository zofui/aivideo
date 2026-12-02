<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 视频工作空间
 *
 * @property int $id
 * @property int $uniacid
 * @property string $name
 * @property string|null $description
 * @property int $modal_id
 * @property string $ratio
 * @property int $duration
 * @property string $resolution
 * @property int $status 0启用 1停用
 * @property int $is_default
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Workspace extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'workspace';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'modal_id' => 'string',
        'version_id' => 'string',
        'duration' => 'string',
        'voice' => 'string',
        'format' => 'string',
        'status' => 'integer',
        'is_default' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
