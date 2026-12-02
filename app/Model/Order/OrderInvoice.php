<?php

declare(strict_types=1);

namespace App\Model\Order;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property int $shopid 
 * @property int $oid 
 * @property string $name 
 * @property string $no 
 * @property string $url 
 * @property string $tel 
 * @property string $address 
 * @property string $email 
 * @property string $wx 
 * @property string $bankname 
 * @property string $bankno 
 * @property string $reason 
 * @property int $status 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class OrderInvoice extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'order_invoice';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'shopid' => 'integer', 'oid' => 'integer', 'status' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
