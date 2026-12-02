<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 模型
 *
 * @property int $id
 * @property int $uniacid 0为平台添加，大于0为应用添加
 * @property string $code
 * @property string $name
 * @property string $subtitle
 * @property string $description
 * @property string $icon
 * @property string $type
 * @property int $apitype 接口平台
 * @property string $acctype 接口类型：normal普通接口 plan配额接口
 * @property int $status 0启用 1停用
 * @property int $sort
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Modal extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'modal';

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
        'status' => 'integer',
        'sort' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
