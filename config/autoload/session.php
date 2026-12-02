<?php

declare(strict_types=1);

use App\Handler\SessionHandler;
use function Hyperf\Support\env;

//use Hyperf\Session\Handler;

return [
    // 文件驱动
    //'handler' => Handler\FileHandler::class,

    //hyper的 redis驱动
    'handler' => Hyperf\Session\Handler\RedisHandler::class,
    
    'options' => [
        'connection' => 'default',
        'path' => BASE_PATH . '/runtime/session',

        // session 10天过期
        'gc_maxlifetime' => max(1, (int) env('SESSION_GC_MAXLIFETIME', 864000)),
        'session_name' => (string) env('SESSION_NAME', 'Bear_SESSION_ID'),
        'domain' => (string) env('SESSION_DOMAIN', ''),

        // 时间需要和session时间一致，否则登录也会在cookie到期失效
        'cookie_lifetime' => max(1, (int) env('SESSION_COOKIE_LIFETIME', 864000)),
        'cookie_same_site' => (string) env('SESSION_SAME_SITE', 'lax'),
        'availablepath' => [
            '/emqx/notify',
            '/emqx/loginin',
            '/emqx/actionauth'
        ],
    ],
];
