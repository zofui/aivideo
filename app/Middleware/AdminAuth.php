<?php

declare(strict_types=1);

namespace App\Middleware;

use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Hyperf\Contract\SessionInterface;

use App\Server\Site\AdminServer;
use App\Common\StatusCode;


class AdminAuth implements MiddlewareInterface
{

    
    #[Inject]
    protected RequestInterface $request;

    #[Inject]
    protected HttpResponse $response;

    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected AdminServer $adminServer;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $admin = $this->session->get('admin');
        if(!empty($admin['id'])){
            $admin = $this->adminServer->getAdmin($admin['id']);
        }

        if(empty($admin['id'])){
            return $this->response->json(array(
                'status' => StatusCode::NO_LOGIN,
                'message' => '请先登录',
                'data' => [],
            ));
        }

        return $handler->handle($request);
    }
}
