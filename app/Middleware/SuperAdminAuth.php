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
use App\Common\StatusCode;

use App\Server\Site\AdminServer;

class SuperAdminAuth implements MiddlewareInterface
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
        $session = $this->session->get('admin');
        if(!empty($session)){
            $admin = $this->adminServer->getAdmin($session['id']);
        }
        if(empty($session) || empty($admin['id']) || $admin['type'] !== 30){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => '权限不足',
                'data' => [],
            ));
        }

        return $handler->handle($request);
    }
}
