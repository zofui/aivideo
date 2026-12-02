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
use App\Server\Site\AppsServer;


class UniacidAuth implements MiddlewareInterface
{

    
    #[Inject]
    protected RequestInterface $request;

    #[Inject]
    protected HttpResponse $response;

    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected AppsServer $appsServer;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        
        $admin = $this->session->get('admin');
        $uniacid = $this->session->get('uniacid');
        //$userinfo = $this->session->get('userinfo');
        $appid = $request->getHeaderLine('Appid');
        
        $zfid = $this->request->input('zfid',0);
        if(!empty($zfid)){
            $this->session->set('zfid',$zfid);
        }

        // 校验appid
        if(!empty($appid) && $uniacid != $appid){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => '应用ID不一致，请在左下角切换应用',
                'data' => [],
            ));
        }

        $message = '还未绑定应用，请先添加应用';
        $issetApps = false;
    
        if(!empty($uniacid)){
            $message = '使用的应用已不存在，请重新选择应用';
           
            // 应用是否存在
            $app = $this->appsServer->getApps($uniacid);
            
            // 管理员是否绑定到应用上，管理员权限
            $isinlist = $this->appsServer->getAdminByApp($uniacid);
            $inlist = [];
            if(!empty($isinlist)){
                $inlist = array_column($isinlist,'adminid');
            }  
            $issetApps = 
            !empty($app) 
            && $app['unset'] == 0
            && $app['status'] == 0
            && in_array($admin['id'],$inlist)
            ? true : false;

            if($app['unset'] == 1){
                $message = '应用已删除';
            }
            if($app['status'] == 1){
                $message = '应用已下架';
            }
            if(empty($inlist)){
                $message = '你无可使用的应用';
            }
            if(!in_array($admin['id'],$inlist)){
                $message = '无使用应用权限';
            }
        }
        
        if(empty($uniacid) || !$issetApps){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => $message,
                'data' => [],
            ));
        }

        return $handler->handle($request);
    }
}
