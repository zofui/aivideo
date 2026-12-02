<?php

declare(strict_types=1);

namespace App\Model\Order;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property string $afterid 
 * @property int $oid 
 * @property int $status 
 * @property int $type 
 * @property string $expressname 
 * @property string $expressno 
 * @property string $params 
 * @property string $closetime 
 * @property string $successtime 
 * @property string $autofail 
 * @property string $autosuccess 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class OrderAfter extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'order_after';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'oid' => 'integer', 'status' => 'integer', 'type' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
