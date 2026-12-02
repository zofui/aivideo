<?php

declare(strict_types=1);

namespace App\Model\Site;

use Hyperf\DbConnection\Model\Model;

/**
 */
class AppsAppsAddlog extends Model
{
    /**
     * The table associated with the model.
     */
    protected ?string $table = 'apps_apps_addlog';

    /**
     * The attributes that are mass assignable.
     */
    protected array $fillable = [];

    /**
     * The attributes that should be cast to native types.
     */
    protected array $casts = [];
}
