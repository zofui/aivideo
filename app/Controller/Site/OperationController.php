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
use App\Middleware\AgentAdminAuth;

use App\Server\Site\OperationServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;


#[Controller(prefix: '/siteadmin/operation/')]
class OperationController extends AbstractController
{

    #[Inject()]
    protected OperationServer $operationServer;


    /**
     * 列表
     */
    #[RequestMapping(path: "list", methods: "post")]
    #[Middleware(AdminAuth::class,100)]
    #[Middleware(AgentAdminAuth::class,90)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function list()
    {
        $admin = $this->session->get('admin');
        $all = $this->request->all();
        $all['adminid'] = $admin['id'];

        $rs = $this->operationServer->list($all);
        $data = [
            'list' => $rs['list'],
            'total' => $rs['total'],
        ];
        return $this->Success($data);
    }


    /**
     * 批量处理
     */
    #[RequestMapping(path: "deal", methods: "post")]
    #[Middleware(AdminAuth::class,100)]
    #[Middleware(SuperAdminAuth::class,90)]
    #[OperationLog(name:'批量处理操作记录',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,down,up,clearall','message'=>'类型不正确'],
    ])]
    public function deal()
    {
        $admin = $this->session->get('admin');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->operationServer->deal($admin['id'],$type,$list);
        return $this->Success($data,'已处理');
    }



}