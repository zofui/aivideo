<?php

declare(strict_types=1);

use Hyperf\Contract\StdoutLoggerInterface;
use Psr\Log\LogLevel;

use function Hyperf\Support\env;

// 注解扫描早于容器初始化，常量需在此阶段就绪
require_once __DIR__ . '/autoload/constants.php';

return [
    'app_name' => env('APP_NAME', 'Bear'),
    'app_env' => env('APP_ENV', 'dev'),
    'scan_cacheable' => env('SCAN_CACHEABLE', false),
    
    // websocket 保活心跳，和redis过期时间一致
    'websocket_heartbeat' => max(1, (int) env('WEBSOCKET_HEARTBEAT_SECONDS', 55)),

    // 敏感内容加解密秘钥
    'secretkey' => env('APP_SECRET', 'wdwfwfwcwfwvrgrhrhrh1545'),
    
    StdoutLoggerInterface::class => [
        'log_level' => [
            LogLevel::ALERT,
            LogLevel::CRITICAL,
            //LogLevel::DEBUG,
            LogLevel::EMERGENCY,
            LogLevel::ERROR,
            LogLevel::INFO,
            LogLevel::NOTICE,
            LogLevel::WARNING,
        ],
    ],
];
