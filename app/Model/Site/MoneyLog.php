<?php

declare(strict_types=1);

namespace App\Model\Site;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property int $type 
 * @property string $fee 
 * @property string $orderid 
 * @property string $tarid 
 * @property string $lastfee 
 * @property \Carbon\Carbon $updated_at 
 * @property string $mark 
 * @property \Carbon\Carbon $created_at 
 */
class MoneyLog extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'money_log';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'type' => 'integer', 'updated_at' => 'datetime', 'created_at' => 'datetime'];
}
