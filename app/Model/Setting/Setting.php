<?php

declare(strict_types=1);

namespace App\Model\Setting;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property string $params 
 * @property string $type 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class Setting extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'settings';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
