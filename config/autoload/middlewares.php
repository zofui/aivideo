<?php

declare(strict_types=1);

return [
    'http' => [
        // session
        \Hyperf\Session\Middleware\SessionMiddleware::class => 999,
        // 验证器
        \Hyperf\Validation\Middleware\ValidationMiddleware::class => 980
    ],
    'ws' => [
        \Hyperf\Session\Middleware\SessionMiddleware::class,
        //\Ws\Middleware\UserLoginAuth::class => 990,
    ]
];
