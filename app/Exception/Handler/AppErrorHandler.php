<?php

declare(strict_types=1);


namespace App\Exception\Handler;


use ErrorException;
use Hyperf\Event\Contract\ListenerInterface;
use Hyperf\Framework\Event\BootApplication;

use function Hyperf\Support\env;

class AppErrorHandler implements ListenerInterface
{
    public function listen(): array
    {
        return [
            BootApplication::class,
        ];
    }

    public function process(object $event): void
    {
        set_error_handler(static function ($level, $message, $file = '', $line = 0): bool {
            
            if (error_reporting() & $level && (env('IS_DEBUG', 0) == 1 || in_array($level,[E_ERROR])) ) {
                throw new ErrorException($message, 0, $level, $file, $line);
            }
            return true;
        });
    }
}