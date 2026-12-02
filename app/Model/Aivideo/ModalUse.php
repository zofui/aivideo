<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * 应用首选模型
 *
 * @property int $id
 * @property int $uniacid
 * @property int $mid 所属模型ID
 * @property int $vid 首选版本ID
 * @property string $product_type 产品类型
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class ModalUse extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'modal_use';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'mid' => 'integer',
        'vid' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
