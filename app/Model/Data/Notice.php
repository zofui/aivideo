<?php

declare(strict_types=1);

namespace App\Model\Data;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property string $code 
 * @property string $title 
 * @property string $name 
 * @property string $path 
 * @property int $status 
 * @property int $istop 
 * @property int $istip 
 * @property string $content 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class Notice extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'notice';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'status' => 'integer', 'istop' => 'integer', 'istip' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
