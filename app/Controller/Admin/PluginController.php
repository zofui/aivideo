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
use App\Server\Site\AdminServer;
use App\Server\Site\PluginServer;
use App\Server\Order\OrderServer;
use App\Server\Order\OrderParamsServer;

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Controller(prefix: '/admin/plugin/')]
class PluginController extends AbstractController
{

    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject()]
    protected AdminServer $adminServer;

    #[Inject()]
    protected PluginServer $pluginServer; 

    #[Inject()]
    protected OrderServer $orderServer; 

    #[Inject()]
    protected OrderParamsServer $orderParamsServer; 

    /**
     * 功能列表
     * 
     */
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[RequestMapping(path: "index", methods: "post")]
    public function index()
    {
        $uniacid = $this->session->get('uniacid');
        $rs = $this->pluginServer->getAppUsePluginList($uniacid,'show');
        $list = [];
        $dotopen = [];
        foreach($rs as $v){
            if($v['status'] == 1){
                $list[] = $v;
            }else{
                $dotopen[] = $v;
            }
        }

        $data = [
           'list' => $list,
           'dotopen' => $dotopen,
        ];
        return $this->Success($data,'');
    }

    /**
     * 设置导航
     * 
     */
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[RequestMapping(path: "setmenu", methods: "post")]
    #[OperationLog(name:'设置后台导航栏功能')]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'required','message'=>'类型不正确'],
    ])]
    public function setmenu()
    {
        $uniacid = $this->session->get('uniacid');
        $id = $this->request->input('id');
        $rs = $this->pluginServer->setMenu($uniacid,$id);
        return $this->Success([],$rs['message']);
    }


    /**
     * 详情
     * 
     */
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[RequestMapping(path: "getinfo", methods: "post")]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'required','message'=>'类型不正确'],
    ])]
    public function getinfo()
    {
        $id = $this->request->input('id','');
        $rs = $this->pluginServer->get($id);
        $info = $this->pluginServer->structItem($rs);
        
        $data = [
            'info' => [
                'key' => $info['key'],
                'name' => $info['name'],
                'images_url' => $info['images_url'],
                'desc' => $info['desc'],
                'isauth' => $info['isauth'],
                'useday' => $info['useday'],
                'price' => $info['price'],
            ],
        ];
        return $this->Success($data);
    }



}
