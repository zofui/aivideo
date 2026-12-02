<?php

declare(strict_types=1);

namespace App\Model\Site;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property string $plugin 
 * @property int $ismenu 
 * @property int $status 
 * @property int $endtime 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class AppsPlugin extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'apps_plugin';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'ismenu' => 'integer', 'status' => 'integer', 'endtime' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
