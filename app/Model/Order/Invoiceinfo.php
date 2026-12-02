<?php

declare(strict_types=1);

namespace App\Model\Order;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id
 * @property int $adminid
 * @property string $name
 * @property string $no
 * @property string $tel
 * @property string $address
 * @property string $wx
 * @property string $email
 * @property string $bankname
 * @property string $bankno
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Invoiceinfo extends Model
{
    protected ?string $table = 'invoiceinfo';

    protected array $fillable = [];

    protected array $casts = [
        'id' => 'integer',
        'adminid' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
