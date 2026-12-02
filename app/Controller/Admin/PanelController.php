<?php

declare(strict_types=1);


namespace App\Controller\Admin;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;

use App\Server\Site\AppsServer;
use App\Server\Data\PanelServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Controller(prefix: '/admin/panel/')]
class PanelController extends AbstractController
{

    #[Inject()]
    protected PanelServer $panelServer;

    #[Inject()]
    protected AppsServer $appsServer;


    #[RequestMapping(path: "index", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    public function index()
    {
        $uniacid = $this->session->get('uniacid');
        $range = (string)$this->request->input('range','7d');
        $data = $this->panelServer->dashboardData($uniacid,$range);
        return $this->Success($data);
    }
    

    #[RequestMapping(path: "editapp", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[OperationLog(name:'修改应用名称和头像',inapp:false)]
    public function editapp()
    {
        $uniacid = $this->session->get('uniacid');
        $name = $this->request->input('name','');
        $headimg = $this->request->input('headimg','');
        $this->appsServer->editBasicInfo($uniacid,$name,$headimg);
        return $this->Success([],'已修改');
    }


    #[RequestMapping(path: "clearusecache", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[OperationLog(name:'清理看板缓存',inapp:false)]
    public function clearusecache()
    {
        $uniacid = $this->session->get('uniacid');
        $this->panelServer->clearUsecache($uniacid);
        return $this->Success([],'已修改');
    }
    

}
