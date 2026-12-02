<?php

declare(strict_types=1);

use function Hyperf\Support\env;

$logStream = trim((string) env('LOG_STREAM', 'runtime/logs/hyperf.log'));
if ($logStream === '') {
    $logStream = 'runtime/logs/hyperf.log';
}
$isAbsoluteLogPath = str_starts_with($logStream, '/')
    || (strlen($logStream) > 2 && ctype_alpha($logStream[0]) && $logStream[1] === ':');
if (!$isAbsoluteLogPath) {
    $logStream = BASE_PATH . '/' . ltrim($logStream, '/\\');
}

return [
    'default' => [
        'handler' => [
            'class' => Monolog\Handler\StreamHandler::class,
            'constructor' => [
                'stream' => $logStream,
                'level' => Monolog\Logger::DEBUG,
            ],
        ],
        'formatter' => [
            'class' => Monolog\Formatter\LineFormatter::class,
            'constructor' => [
                'format' => null,
                'dateFormat' => 'Y-m-d H:i:s',
                'allowInlineLineBreaks' => true,
            ],
        ],
    ]

];
