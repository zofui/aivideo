<?php

declare(strict_types=1);


namespace App\Exception\Handler;

use function Hyperf\Support\env;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Di\Annotation\Inject;
use Hyperf\ExceptionHandler\ExceptionHandler;
use Psr\Http\Message\ResponseInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as Iresponse;
use Throwable;

class AppExceptionHandler extends ExceptionHandler
{
    public function __construct(protected StdoutLoggerInterface $logger)
    {
    }

    #[Inject()]
    protected Iresponse $response;

    public function handle(Throwable $throwable, ResponseInterface  $response)
    {
        
        $data = [
            'status'    => 101,
            'message' => $throwable->getMessage(),
        ];

        // 调试模式下显示详细信息
        if (env('IS_DEBUG', 0) == 1)
        {
            $data['exception'] = [
                'message'   => $throwable->getMessage(),
                'code'      => $throwable->getCode(),
                'file'      => $throwable->getFile(),
                'line'      => $throwable->getLine(),
                'trace'     => explode(\PHP_EOL, $throwable->getTraceAsString()),
            ];
        }
        $this->logger->notice(sprintf('%s[%s] in %s', $throwable->getMessage(), $throwable->getLine(), $throwable->getFile()));
        return $this->response->json($data);

        //$this->logger->error(sprintf('%s[%s] in %s', $throwable->getMessage(), $throwable->getLine(), $throwable->getFile()));
        //$this->logger->error($throwable->getTraceAsString());
        //return $response->withHeader('Server', 'Hyperf')->withStatus(500)->withBody(new SwooleStream('Internal Server Error.'));
        
    }

    public function isValid(Throwable $throwable): bool
    {
        return true;
    }
}
