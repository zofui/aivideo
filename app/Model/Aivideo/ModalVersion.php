<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 模型版本
 *
 * @property int $id
 * @property int $uniacid
 * @property int $mid 所属模型ID
 * @property string $version
 * @property string $price
 * @property string $unit
 * @property string $channel
 * @property string $node
 * @property string $success_rate
 * @property int $pricetype
 * @property int $pricetype_img
 * @property int $isvideo
 * @property int $isimage
 * @property int $iscurrent 1为当前使用版本
 * @property int $status 0启用 1停用
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class ModalVersion extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'modal_version';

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
        'pricetype' => 'integer',
        'pricetype_img' => 'integer',
        'isvideo' => 'integer',
        'isimage' => 'integer',
        'iscurrent' => 'integer',
        'status' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
