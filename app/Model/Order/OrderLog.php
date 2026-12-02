<?php

declare(strict_types=1);

namespace App\Model\Order;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property int $oid 
 * @property string $msg 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class OrderLog extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'order_log';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'oid' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
