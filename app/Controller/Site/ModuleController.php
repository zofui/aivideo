<?php

declare(strict_types=1);


namespace App\Controller\Site;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\SuperAdminAuth;

use App\Server\Site\ModuleServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Middleware(SuperAdminAuth::class)]
#[Controller(prefix: '/siteadmin/module/')]
class ModuleController extends AbstractController
{

    #[Inject()]
    protected ModuleServer $moduleServer;


    /**
     * 列表
     */
    #[RequestMapping(path: "list", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer','message'=>'页数不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'数量不正确'],
    ])]
    public function list()
    {
        $data = $this->moduleServer->list($this->request->all(),'siteadmin');
        return $this->Success($data);
    }



    /**
     * 批量处理
     */
    #[RequestMapping(path: "deal", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'批量处理模块产品',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,down,up,loadin','message'=>'类型不正确'],
    ])]
    public function deal()
    {
        $admin = $this->session->get('admin');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->moduleServer->deal($type,$list);
        return $this->Success($data,'已处理');
    }

    /**
     * 
     */
    #[RequestMapping(path: "save", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'添加编辑模块产品',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function save()
    {
        $data = $this->moduleServer->add($this->request->input('info'));
        return $this->Success([],'已保存');
    }



}