<?php

declare(strict_types=1);

namespace App\Model\Site;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property string $name 
 * @property string $key 
 * @property string $desc 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 * @property string $price 
 * @property int $useday 
 * @property string $path 
 * @property string $thumb 
 * @property string $detail 
 * @property string $images 
 * @property int $status 
 * @property int $ishide 
 * @property int $isauth 
 * @property int $adminid 
 * @property int $number 
 * @property int $commonauth 
 */
class Plugin extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'plugin';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'useday' => 'integer', 'status' => 'integer', 'ishide' => 'integer', 'isauth' => 'integer', 'adminid' => 'integer', 'number' => 'integer', 'commonauth' => 'integer'];
}
