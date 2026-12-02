<?php

declare(strict_types=1);

namespace App\Middleware\Plugin;

use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Hyperf\Contract\SessionInterface;
use App\Common\StatusCode;
use App\Server\Site\PluginServer;


abstract class AbstructPlugin implements MiddlewareInterface
{

    
    #[Inject]
    protected RequestInterface $request;

    #[Inject]
    protected HttpResponse $response;

    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected PluginServer $pluginServer;

    // 定义抽象方法，由子类实现
    abstract protected function getPluginKey(): string;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $uniacid = $this->session->get('uniacid');
        $platform = $this->session->get('platform');
        if(empty($uniacid)){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => '还未使用应用',
                'data' => [],
            ));
        }
        $auth = $this->pluginServer->appUsePluginAuth($uniacid,$this->getPluginKey());
        if(empty($auth)){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => '无功能使用权限',
                'data' => [],
            ));
        }

        return $handler->handle($request);

    }
    
}
