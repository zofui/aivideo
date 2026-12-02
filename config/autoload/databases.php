<?php

declare(strict_types=1);

use function Hyperf\Support\env;

$poolMin = max(1, (int) env('DB_POOL_MIN', 1));
$poolMax = max($poolMin, (int) env('DB_POOL_MAX', 10));
$readWriteEnabled = filter_var(
    env('DB_READ_WRITE_ENABLED', false),
    FILTER_VALIDATE_BOOLEAN
);
$parseHosts = static function (string $value, string $fallback): array {
    $hosts = array_values(array_filter(array_map('trim', explode(',', $value))));
    return $hosts ?: [$fallback];
};

$database = [
    'default' => [
        'driver' => env('DB_DRIVER', 'mysql'),
        'host' => env('DB_HOST', 'localhost'),
        'sticky' => filter_var(env('DB_STICKY', true), FILTER_VALIDATE_BOOLEAN),
        'database' => env('DB_DATABASE', ''),
        'port' => env('DB_PORT', 3306),
        'username' => env('DB_USERNAME', ''),
        'password' => env('DB_PASSWORD', ''),
        'charset' => env('DB_CHARSET', 'utf8'),
        'collation' => env('DB_COLLATION', 'utf8_unicode_ci'),
        'prefix' => env('DB_PREFIX', ''),
        'pool' => [
            'min_connections' => $poolMin,
            'max_connections' => $poolMax,
            'connect_timeout' => max(0.1, (float) env('DB_CONNECT_TIMEOUT', 10)),
            'wait_timeout' => max(0.1, (float) env('DB_WAIT_TIMEOUT', 3)),
            'heartbeat' => (float) env('DB_HEARTBEAT', -1),
            'max_idle_time' => (float) env('DB_MAX_IDLE_TIME', 60),
        ],
        'commands' => [
            'gen:model' => [
                'path' => 'app/Model',
                'force_casts' => true,
                'inheritance' => 'Model',
            ],
        ],
        'cache' => [
            'handler' => \Hyperf\ModelCache\Handler\RedisHandler::class,
            'cache_key' => 'mc:%s:m:%s:%s:%s',
            'prefix' => 'default',
            'ttl' => max(1, (int) env('MODEL_CACHE_TTL', 864000)),
            'empty_model_ttl' => max(1, (int) env('MODEL_CACHE_EMPTY_TTL', 3600)),
            'load_script' => true,
            'use_default_value' => false,
        ]
    ],
];

if ($readWriteEnabled) {
    $database['default']['write'] = [
        'host' => $parseHosts(
            (string) env('DB_WRITE_HOSTS', ''),
            (string) env('DB_HOST', 'localhost')
        ),
        'port' => max(1, (int) env('DB_WRITE_PORT', env('DB_PORT', 3306))),
        'database' => (string) env('DB_WRITE_DATABASE', env('DB_DATABASE', '')),
        'username' => (string) env('DB_WRITE_USERNAME', env('DB_USERNAME', '')),
        'password' => (string) env('DB_WRITE_PASSWORD', env('DB_PASSWORD', '')),
        'charset' => (string) env('DB_WRITE_CHARSET', env('DB_CHARSET', 'utf8mb4')),
        'collation' => (string) env(
            'DB_WRITE_COLLATION',
            env('DB_COLLATION', 'utf8mb4_unicode_ci')
        ),
    ];
    $database['default']['read'] = [
        'host' => $parseHosts(
            (string) env('DB_READ_HOSTS', ''),
            (string) env('DB_WRITE_HOSTS', env('DB_HOST', 'localhost'))
        ),
        'port' => max(1, (int) env('DB_READ_PORT', env('DB_PORT', 3306))),
        'database' => (string) env('DB_READ_DATABASE', env('DB_DATABASE', '')),
        'username' => (string) env('DB_READ_USERNAME', env('DB_USERNAME', '')),
        'password' => (string) env('DB_READ_PASSWORD', env('DB_PASSWORD', '')),
        'charset' => (string) env('DB_READ_CHARSET', env('DB_CHARSET', 'utf8mb4')),
        'collation' => (string) env(
            'DB_READ_COLLATION',
            env('DB_COLLATION', 'utf8mb4_unicode_ci')
        ),
    ];
}

return $database;
