<?php

declare(strict_types=1);

namespace App\Model\Admin;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property int $adminid 
 * @property string $ip 
 * @property int $status 
 * @property string $username 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 */
class AdminLoginlog extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'admin_loginlog';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'adminid' => 'integer', 'status' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
