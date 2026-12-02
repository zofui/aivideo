<?php
declare(strict_types=1);

namespace App\Server\Com;

class LogServer
{
    

    public static function write(mixed $message):void
    {
        file_put_contents(BASE_PATH."/runtime/log.log", var_export($message, true).PHP_EOL, FILE_APPEND);
    }
}