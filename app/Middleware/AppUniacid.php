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
use App\Server\Site\ModuleServer;

use App\Context\ShopIdContext;

class AppUniacid implements MiddlewareInterface
{

    
    #[Inject]
    protected RequestInterface $request;

    #[Inject]
    protected HttpResponse $response;

    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected AppsServer $appsServer;


    #[Inject]
    protected ModuleServer $moduleServer;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {

        $uniacid = intval($request->getHeaderLine('Appid'));
        $platform = $request->getHeaderLine('Appplatform');
        $modulename = $request->getHeaderLine('Modulename');
        
        if(empty($uniacid)){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => '应用不存在',
                'data' => [],
            ));
        }
        if(empty($modulename)){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => '模块不存在',
                'data' => [],
            ));
        }

        $moduleAuth = $this->moduleServer->checkModuleAuth($uniacid,$modulename);
        if(!$moduleAuth['status']){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => $moduleAuth['message'],
                'data' => [],
            ));
        }
        
        $app = $this->appsServer->getApps($uniacid);
        
        $isHas = 1;
        if(empty($app) || $app['unset'] == 1){
            $isHas = 0;
            $message = '应用不存在';
        }
        if($app['status'] == 1){
            $isHas = 0;
            $message = '应用已下架';
        }
        if($app['endtime'] > 0 && $app['endtime'] < time()){
            $isHas = 0;
            $message = '应用已过期';
        }
        if(empty($isHas)){
            return $this->response->json(array(
                'status' => StatusCode::ERROR,
                'message' => $message,
                'data' => [],
            ));
        }

        $this->session->set('uniacid',$uniacid);
        $this->session->set('platform',$platform);
        $this->session->set('modulename',$modulename);
        // 绑定分销
        $zfid = $this->request->input('zfid',0);
        if(!empty($zfid)){
            $this->session->set('zfid',$zfid);
        }

        if(empty($zfid)){
            $zfid = $this->session->get('zfid',0);
        }
        $userinfo = $this->session->get('userinfo');
        if(!empty($zfid) && !empty($userinfo['id'])){
            try{
                $shopid = ShopIdContext::get();
                //$this->fenxiaoServer->bindParent($uniacid,$shopid,$userinfo['id'],$zfid);
            }catch(\Exception $e){
                var_dump($e->getMessage());
            }
            if(!empty($this->session->has('zfid'))){
                $this->session->remove('zfid');
            }
        }

        return $handler->handle($request);
    }
}
