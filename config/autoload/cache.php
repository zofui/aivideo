<?php

declare(strict_types=1);

use function Hyperf\Support\env;

return [
    'default' => [
        'driver' => Hyperf\Cache\Driver\RedisDriver::class,
        'packer' => Hyperf\Codec\Packer\JsonPacker::class,
        'prefix' => (string) env('CACHE_STORE_PREFIX', 'cache:'),
        'skip_cache_results' => [],
    ],
];
