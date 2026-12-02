<?php

declare(strict_types=1);


namespace App\Controller\Site;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;
use App\Middleware\SuperAdminAuth;

use App\Server\Site\MptempServer;

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Controller(prefix: '/siteadmin/mptemp')]
#[Middleware(SuperAdminAuth::class)]
class MptempController extends AbstractController
{

    
    #[Inject()]
    protected MptempServer $mptempServer;
    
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
        $data = $this->mptempServer->list($this->request->all());
        return $this->Success($data);
    }

    /**
     * 删除设备
     */
    #[RequestMapping(path: "delete", methods: "post")]
    #[OperationLog(name:'删除小程序模板',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'integer','message'=>'数据不正确'],
    ])]
    public function delete()
    {
        $id = $this->request->input('id');
        $data = $this->mptempServer->delete($id);
        return $this->Success([],'已删除');
    }


    /**
     * 批量处理
     */
    #[RequestMapping(path: "deal", methods: "post")]
    #[OperationLog(name:'批量处理小程序模板',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,down,up,update','message'=>'类型不正确'],
        ['name' => 'list', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function deal()
    {
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->mptempServer->deal($type,$list);
        return $this->Success($data,'已处理');
    }

    /**
     * 同步模板
     */
    #[RequestMapping(path: "sync", methods: "post")]
    #[OperationLog(name:'同步小程序模板',inapp:false)]
    public function sync()
    {
        $this->mptempServer->syncAll();
        return $this->Success([],'已同步');
    }

}