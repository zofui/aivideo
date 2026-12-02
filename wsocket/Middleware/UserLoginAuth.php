<?php

declare(strict_types=1);


namespace Ws\Middleware;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;

use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Hyperf\Contract\SessionInterface;

use App\Common\StatusCode;

class UserLoginAuth implements MiddlewareInterface
{
    
    protected $container;

    
    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {

        $session = $this->container->get(SessionInterface::class);
        $response = $this->container->get(HttpResponse::class);

        $userinfo = $session->get('userinfo');
        $uniacid = $session->get('uniacid');
        if(empty($userinfo['id']) || $uniacid != $userinfo['uniacid']){
            /*return $response->json(array(
                'status' => StatusCode::NO_LOGIN,
                'message' => '未登录',
                'data' => [],
            ));*/
        }

        return $handler->handle($request);

    }
}