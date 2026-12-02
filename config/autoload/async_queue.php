<?php

declare(strict_types=1);


use Hyperf\AsyncQueue\Driver\RedisDriver;

use function Hyperf\Support\env;

$appName = trim((string) env('APP_NAME', 'Bear'));
$appName = preg_replace('/[^\p{L}\p{N}._-]+/u', '-', $appName) ?: 'app';

return [
    'default' => [
        'driver' => RedisDriver::class,
        'redis' => [
            'pool' => 'default',
        ],
        'channel' => '{queue}',
        'timeout' => 2,
        'retry_seconds' => 5,
        'handle_timeout' => 10,
        'processes' => 1,
        'concurrent' => [
            'limit' => 10,
        ],
        'max_messages' => 0,
    ],

    // AI 工作台生图专用队列：处理时间高于火山接口 300 秒超时
    'aiwork' => [
        'driver' => RedisDriver::class,
        'redis' => [
            'pool' => 'default',
        ],
        'channel' => $appName.':aiwork:generate',
        'timeout' => 2,
        'retry_seconds' => 10,
        'handle_timeout' => 360,
        'processes' => max(1, min(50, intval(env('AIWORK_GENERATE_PROCESSES', 15)))),
        'concurrent' => [
            'limit' => 1,
        ],
        'max_messages' => 0,
    ],

    // 资产转存与ZIP归档：耗时任务不能占用AI生成队列。
    'aiwork_asset' => [
        'driver' => RedisDriver::class,
        'redis' => [
            'pool' => 'default',
        ],
        'channel' => $appName.':aiwork:asset',
        'timeout' => 2,
        'retry_seconds' => 10,
        'handle_timeout' => 1800,
        'processes' => 1,
        'concurrent' => [
            'limit' => 1,
        ],
        'max_messages' => 0,
    ],

    // AI 项目组角色任务：单项目内串行调度，不同项目可并行。
    'aiwork_project' => [
        'driver' => RedisDriver::class,
        'redis' => [
            'pool' => 'default',
        ],
        'channel' => $appName.':aiwork:project',
        'timeout' => 2,
        'retry_seconds' => 10,
        'handle_timeout' => 600,
        'processes' => 1,
        'concurrent' => [
            'limit' => 3,
        ],
        'max_messages' => 0,
    ],

    // AI 项目组媒体提交与结果同步：与角色模型调用隔离，避免阻塞画布节点更新。
    'aiwork_project_execution' => [
        'driver' => RedisDriver::class,
        'redis' => [
            'pool' => 'default',
        ],
        'channel' => $appName.':aiwork:project:execute',
        'timeout' => 2,
        'retry_seconds' => 10,
        'handle_timeout' => 180,
        'processes' => 5,
        'concurrent' => [
            'limit' => 3,
        ],
        'max_messages' => 0,
    ],

];
