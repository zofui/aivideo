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

use App\Server\Mpapp\AdlogServer;

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;


#[Middleware(UniacidAuth::class,100)]
#[Middleware(AdminAuth::class,90)]
#[Controller(prefix: '/admin/adlog/')]
class AdlogController extends AbstractController
{

    #[Inject()]
    protected AdlogServer $adlogServer;
    
    
    /**
     * 列表
     */
    #[RequestMapping(path: "list", methods: "post")]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function list()
    {
        $uniacid = $this->session->get('uniacid');
        $rs = $this->adlogServer->list($uniacid,$this->request->all());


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
    #[OperationLog(name:'批量处理广告记录')]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,down,up','message'=>'类型不正确'],
        ['name' => 'list', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function deal()
    {
        $uniacid = $this->session->get('uniacid');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->adlogServer->deal($uniacid,$type,$list);
        
        return $this->Success($data,'已处理');
    }


}