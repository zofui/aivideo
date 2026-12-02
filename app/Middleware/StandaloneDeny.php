<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Common\Edition;
use App\Common\StatusCode;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Hyperf\Di\Annotation\Inject;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class StandaloneDeny implements MiddlewareInterface
{
    #[Inject]
    protected HttpResponse $response;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!Edition::isStandalone()) {
            return $handler->handle($request);
        }

        return $this->response->json([
            'status' => StatusCode::NOT_FOUND,
            'message' => '接口不存在',
            'data' => [],
        ])->withStatus(StatusCode::NOT_FOUND);
    }
}
