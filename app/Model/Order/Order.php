<?php

declare(strict_types=1);

namespace App\Model\Order;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property string $fee 
 * @property string $orderid 
 * @property int $status 
 * @property int $unset 
 * @property int $type 
 * @property string $title 
 * @property string $name 
 * @property string $tel 
 * @property int $paytype 
 * @property string $tradeno 
 * @property string $params 
 * @property string $platform 
 * @property int $isback 
 * @property int $apitype 
 * @property int $issever 
 * @property string $mchid 
 * @property string $ucarddis 
 * @property string $carddis 
 * @property string $expressfee 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class Order extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'order';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'status' => 'integer', 'unset' => 'integer', 'type' => 'integer', 'paytype' => 'integer', 'isback' => 'integer', 'apitype' => 'integer', 'issever' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
