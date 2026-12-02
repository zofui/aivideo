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

use App\Server\Site\RunlogServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Middleware(SuperAdminAuth::class)]
#[Controller(prefix: '/siteadmin/runlog/')]
class RunlogController extends AbstractController
{

    #[Inject()]
    protected RunlogServer $runlogServer;


    /**
     * 列表
     */
    #[RequestMapping(path: "list", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function list()
    {
        $rs = $this->runlogServer->list($this->request->all());
        $typelist = [
            ['name'=>'异步日志','id'=>1],
            ['name'=>'任务日志','id'=>2],
            ['name'=>'支付日志','id'=>3],
        ];
        $data = [
            'list' => $rs['list'],
            'total' => $rs['total'],
            'typelist' => $typelist,
        ];
        return $this->Success($data);
    }


    /**
     * 清零所有运行日志
     */
    #[RequestMapping(path: "clear", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'清零运行记录',inapp:false)]
    public function clear()
    {
        $count = $this->runlogServer->clear();
        return $this->Success(['count'=>$count],'日志已清零');
    }


    /**
     * 批量处理
     */
    #[RequestMapping(path: "deal", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'批量处理运行记录',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,down,up','message'=>'类型不正确'],
    ])]
    public function deal()
    {
        $admin = $this->session->get('admin');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->runlogServer->deal($admin['id'],$type,$list);
        return $this->Success($data,'已处理');
    }


    #[RequestMapping(path: "crontab", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function crontab()
    {
        $rs = $this->runlogServer->getCranbtabLog();
        $data = [
            'list' => $rs,
        ];
        return $this->Success($data);
    }

    #[RequestMapping(path: "dealcrontab", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'批量处理定时任务',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:run','message'=>'类型不正确'],
    ])]
    public function dealcrontab()
    {
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->runlogServer->dealCranbtab($type,$list);
        return $this->Success($data,'已处理');
    }

}
