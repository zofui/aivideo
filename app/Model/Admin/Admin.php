<?php

declare(strict_types=1);

namespace App\Model\Admin;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property string $username 
 * @property string $password 
 * @property int $status 
 * @property string $joinip 
 * @property string $lastip 
 * @property string $remark 
 * @property string $starttime 
 * @property string $endtime 
 * @property int $type 
 * @property string $name 
 * @property string $tel 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 * @property int $usetype 
 * @property int $adminid 
 * @property string $email 
 */
class Admin extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'admin';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'status' => 'integer', 'type' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'usetype' => 'integer', 'adminid' => 'integer'];
}
