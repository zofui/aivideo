<?php

declare(strict_types=1);

use Hyperf\Server\Event;
use Hyperf\Server\Server;
use Swoole\Constant;
use function Hyperf\Support\env;

$serverWorkerNum = (int) env('SERVER_WORKER_NUM', 0);
$socketBufferSize = max(1, (int) env('SERVER_SOCKET_BUFFER_MB', 2)) * 1024 * 1024;
$bufferOutputSize = max(1, (int) env('SERVER_BUFFER_OUTPUT_MB', 2)) * 1024 * 1024;

return [
    'mode' => SWOOLE_PROCESS,
    'servers' => [
        [
            'name' => 'http',
            'type' => Server::SERVER_HTTP,
            'host' => (string) env('SERVER_HOST', '0.0.0.0'),
            'port' => max(1, (int) env('SERVER_HTTP_PORT', 9511)),
            'sock_type' => SWOOLE_SOCK_TCP,
            'callbacks' => [
                Event::ON_REQUEST => [Hyperf\HttpServer\Server::class, 'onRequest'],
            ],
            'options' => [
                // Whether to enable request lifecycle event
                'enable_request_lifecycle' => false,
            ],
        ],
        [
            'name' => 'ws',
            'type' => Server::SERVER_WEBSOCKET,
            'host' => (string) env('SERVER_HOST', '0.0.0.0'),
            'port' => max(1, (int) env('SERVER_WS_PORT', 9512)),
            'sock_type' => SWOOLE_SOCK_TCP,
            'callbacks' => [
                Event::ON_HAND_SHAKE => [Hyperf\WebSocketServer\Server::class, 'onHandShake'],
                Event::ON_MESSAGE => [Hyperf\WebSocketServer\Server::class, 'onMessage'],
                Event::ON_CLOSE => [Hyperf\WebSocketServer\Server::class, 'onClose'],
            ],
        ],
    ],
    'settings' => [
        Constant::OPTION_ENABLE_COROUTINE => true,
        Constant::OPTION_WORKER_NUM => $serverWorkerNum > 0 ? $serverWorkerNum : swoole_cpu_num(),
        Constant::OPTION_PID_FILE => BASE_PATH . '/runtime/hyperf.pid',
        Constant::OPTION_OPEN_TCP_NODELAY => true,
        Constant::OPTION_MAX_COROUTINE => max(1, (int) env('SERVER_MAX_COROUTINE', 100000)),
        Constant::OPTION_OPEN_HTTP2_PROTOCOL => true,
        Constant::OPTION_MAX_REQUEST => max(1, (int) env('SERVER_MAX_REQUEST', 100000)),
        Constant::OPTION_SOCKET_BUFFER_SIZE => $socketBufferSize,
        Constant::OPTION_BUFFER_OUTPUT_SIZE => $bufferOutputSize,
        Constant::OPTION_UPLOAD_MAX_FILESIZE => max(20, (int) env('UPLOAD_MAX_MB', 512)) * 1024 * 1024,
    ],
    'callbacks' => [
        Event::ON_WORKER_START => [Hyperf\Framework\Bootstrap\WorkerStartCallback::class, 'onWorkerStart'],
        Event::ON_PIPE_MESSAGE => [Hyperf\Framework\Bootstrap\PipeMessageCallback::class, 'onPipeMessage'],
        Event::ON_WORKER_EXIT => [Hyperf\Framework\Bootstrap\WorkerExitCallback::class, 'onWorkerExit'],
    ],
];
