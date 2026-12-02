<?php

declare(strict_types=1);


return [
    'scan' => [
        'paths' => [
            BASE_PATH . '/app',
            BASE_PATH . '/wsocket',
        ],
        'ignore_annotations' => [
            'mixin',
        ],
        // 自定义注解收集器
        'collectors' => [
            //App\Annotation\Avalidate::class,
        ],
    ],
];
