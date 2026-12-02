<?php

declare(strict_types=1);

namespace App\Model\File;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property int $number 
 * @property string $name 
 * @property int $pid 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class Filesort extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'filesort';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'number' => 'integer', 'pid' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
