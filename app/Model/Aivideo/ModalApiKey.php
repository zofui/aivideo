<?php

declare(strict_types=1);

namespace App\Model\Aivideo;

use Hyperf\DbConnection\Model\Model;

/**
 * AI 模型 API Key
 *
 * @property int $id
 * @property int $uniacid
 * @property int $mid 所属模型ID
 * @property string $apikey
 * @property int $sort 轮询顺序
 * @property int $status 0启用 1禁用
 * @property \Carbon\Carbon|null $disabled_at 禁用开始时间
 * @property \Carbon\Carbon|null $refresh_at 自动恢复时间
 * @property \Carbon\Carbon|null $last_used_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class ModalApiKey extends Model
{
    protected ?string $table = 'modal_api_key';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'uniacid' => 'integer',
        'mid' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
        'disabled_at' => 'datetime',
        'refresh_at' => 'datetime',
        'last_used_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
