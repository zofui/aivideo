<?php

declare(strict_types=1);

use function Hyperf\Support\env;

$poolMin = max(1, (int) env('REDIS_POOL_MIN', 1));
$poolMax = max($poolMin, (int) env('REDIS_POOL_MAX', 10));

return [
    'default' => [
        'host' => env('REDIS_HOST', 'localhost'),
        'auth' => env('REDIS_AUTH', null),
        'port' => (int) env('REDIS_PORT', 6379),
        'db' => (int) env('REDIS_DB', 0),
        'pool' => [
            'min_connections' => $poolMin,
            'max_connections' => $poolMax,
            'connect_timeout' => max(0.1, (float) env('REDIS_CONNECT_TIMEOUT', 10)),
            'wait_timeout' => max(0.1, (float) env('REDIS_WAIT_TIMEOUT', 3)),
            'heartbeat' => (float) env('REDIS_HEARTBEAT', -1),
            'max_idle_time' => (float) env('REDIS_MAX_IDLE_TIME', 60),
        ],
    ],
];
