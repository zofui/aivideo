<?php

declare(strict_types=1);

return [
    Hyperf\AsyncQueue\Process\ConsumerProcess::class,
    Hyperf\Crontab\Process\CrontabDispatcherProcess::class,
    App\Process\AiworkConsumerProcess::class,
    App\Process\AssetConsumerProcess::class,
    App\Process\AiworkProjectConsumerProcess::class,
    App\Process\AiworkProjectExecutionConsumerProcess::class
];
