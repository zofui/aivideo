<?php

declare(strict_types=1);

namespace App\Model\Setting;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property string $serial 
 * @property string $public 
 * @property string $privary 
 * @property string $type 
 * @property string $aeskey 
 * @property \Carbon\Carbon $updated_at 
 * @property \Carbon\Carbon $created_at 
 */
class Paycert extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'paycert';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'updated_at' => 'datetime', 'created_at' => 'datetime'];
}
