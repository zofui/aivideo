<?php

declare(strict_types=1);

namespace App\Model\File;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property string $path 
 * @property string $name 
 * @property int $type 
 * @property int $sortid 
 * @property string $filekey 
 * @property int $adminid 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 * @property int $ufrom 
 * @property int $size 
 * @property int $usetype 
 * @property string $apsort 
 */
class File extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'file';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'type' => 'integer', 'sortid' => 'integer', 'adminid' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'ufrom' => 'integer', 'size' => 'integer', 'usetype' => 'integer'];
}
