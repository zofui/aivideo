<?php

declare(strict_types=1);

namespace App\Model\File;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property int $appsize 应用自备存储已用量，单位 KB
 * @property int $sitesize 平台存储已用量，单位 KB
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class Filesize extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'filesize';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'appsize' => 'integer', 'sitesize' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
