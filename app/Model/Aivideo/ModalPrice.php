<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $uniacid 
 * @property int $mid 
 * @property int $vid 
 * @property string $ruleid 固定规格组合规则ID，例如 videoy|480p
 * @property string $price 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class ModalPrice extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'modal_price';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'uniacid' => 'integer', 'mid' => 'integer', 'vid' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
