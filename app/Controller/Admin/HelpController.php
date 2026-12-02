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

use App\Server\Module\HelpServer;
use App\Server\Com\SortServer;

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;


#[Middleware(UniacidAuth::class,100)]
#[Middleware(AdminAuth::class,90)]
#[Controller(prefix: '/admin/help/')]
class HelpController extends AbstractController
{

    #[Inject()]
    protected SortServer $sortServer;
    
    #[Inject()]
    protected HelpServer $helpServer;
    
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
        $isinit = $this->request->input('isinit',0);
        $rs = $this->helpServer->list($uniacid,$this->request->all());

        if($isinit == 1){
            $sortlist = $this->sortServer->getAllsort($uniacid,$this->sortServer->help);
        }else{
            $sortlist = [];
        }

        $data = [
            'list' => $rs['list'],
            'total' => $rs['total'],
            'sortlist' => $sortlist,
        ];
        return $this->Success($data);
    }

    

    /**
     * 添加/编辑
     */
    #[RequestMapping(path: "addinfo", methods: "post")]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'integer','message'=>'id不正确'],
    ])]
    public function addinfo()
    {
        $uniacid = $this->session->get('uniacid');
        $id = $this->request->input('id');
        $info = $this->helpServer->addinfo($uniacid,$id);

        $allsort = $this->sortServer->getAllsort($uniacid,$this->sortServer->help);

        $data = [
            'info' => $info,
            'allsort' => $allsort,
        ];
        return $this->Success($data,'');
    }

    /**
     * 添加/编辑
     */
    #[RequestMapping(path: "add", methods: "post")]
    #[OperationLog(name:'添加编辑自助中心')]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function add()
    {
        $admin = $this->session->get('admin');
        $uniacid = $this->session->get('uniacid');
        $data = $this->helpServer->add($uniacid,$this->request->input('info'));
        return $this->Success($data,'已保存');
    }

    
    /**
     * 批量处理
     */
    #[RequestMapping(path: "deal", methods: "post")]
    #[OperationLog(name:'批量处理自助中心')]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,down,up,update,reset','message'=>'类型不正确'],
        ['name' => 'list', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function deal()
    {
        $uniacid = $this->session->get('uniacid');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->helpServer->deal($uniacid,0,$type,$list);

        return $this->Success([],'已处理');
    }



    /**
     * 对话记录
     */
    #[RequestMapping(path: "log", methods: "post")]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function log()
    {
        $uniacid = $this->session->get('uniacid');
        $isinit = $this->request->input('isinit',0);
        $rs = $this->helpServer->Log($uniacid,$this->request->all());

        $data = [
            'list' => $rs['list'],
            'total' => $rs['total'],
        ];
        return $this->Success($data);
    }

    
    /**
     * 批量处理
     */
    #[RequestMapping(path: "deallog", methods: "post")]
    #[OperationLog(name:'批量处理对话记录')]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,delete1year','message'=>'类型不正确'],
        ['name' => 'list', 'rule' => 'json','message'=>'数据id不正确'],
    ])]
    public function deallog()
    {
        $uniacid = $this->session->get('uniacid');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        if($type == 'delete1year'){
            $this->helpServer->deleteAgoLog($uniacid);
        }else{
            $data = $this->helpServer->deallog($uniacid,$type,$list);
        }
        return $this->Success([],'已处理');
    }

}