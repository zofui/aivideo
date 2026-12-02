<?php

declare(strict_types=1);

namespace App\Model\Site;

use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 
 * @property string $name 
 * @property int $status 
 * @property int $endtime 
 * @property string $headimg 
 * @property string $remark 
 * @property \Carbon\Carbon $created_at 
 * @property \Carbon\Carbon $updated_at 
 * @property string $tel 
 * @property int $unset 
 * @property int $adminid 
 */
class App extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'apps';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = ['id' => 'integer', 'status' => 'integer', 'endtime' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'unset' => 'integer', 'adminid' => 'integer'];
}
