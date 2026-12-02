<?php

declare(strict_types=1);

namespace App\Model\Site;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property string $key 
 * @property string $name 
 * @property string $desc 
 * @property string $thumb 
 * @property string $qrcode 
 * @property string $tag 
 * @property string $features 
 * @property int $status 
 * @property int $useday 
 * @property int $ishide 
 * @property string $price 
 * @property string $nextprice 
 * @property string $unit 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 * @property int $number 
 * @property int $istop 
 * @property string $oldprice 
 */
class Module extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'module';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'status' => 'integer', 'useday' => 'integer', 'ishide' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'number' => 'integer', 'istop' => 'integer'];
}
