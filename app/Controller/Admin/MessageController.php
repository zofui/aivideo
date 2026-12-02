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

use App\Server\Data\MsgAdminServer;
use App\Server\Message\MessageServer;
use App\Server\Data\NoticeServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;


#[Controller(prefix: '/admin/message/')]
class MessageController extends AbstractController
{

    #[Inject()]
    protected MsgAdminServer $msgAdminServer;

    #[Inject()]
    protected MessageServer $messageServer;

    #[Inject()]
    protected NoticeServer $noticeServer;

    /**
     * 应用接收到的消息
     */
    #[RequestMapping(path: "log", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function log()
    {
        $uniacid = $this->session->get('uniacid');
        $type = $this->request->input('type','all');
        $isinit = $this->request->input('isinit',0);
        

        $notice = ['list'=>[]];
        if(in_array($type,['notice'])){
            $data = $this->noticeServer->List($uniacid,$this->request->all());
        }

        if(!in_array($type,['notice'])){
            $data = $this->msgAdminServer->List($uniacid,$this->request->all());
        }
        if(in_array($type,['all','unread']) || empty($type)){
            $notice = $this->noticeServer->getUnreadNotice($uniacid);
        }

        $tabs = [];
        if($isinit == 1){
            $tabs = $this->msgAdminServer->getTabs($uniacid);
        }

        $data= [
            'list' => $data['list'],
            'total' => $data['total'],
            'tabs' => $tabs,
            'notice' => $notice['list'],
        ];

        return $this->Success($data);
    }


    /**
     * 批量处理
     */
    #[RequestMapping(path: "deallog", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[OperationLog(name:'批量处理消息记录',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,read','message'=>'类型不正确'],
        ['name' => 'list', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function deallog()
    {
        $uniacid = $this->session->get('uniacid');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->msgAdminServer->deal($uniacid,$type,$list);
        return $this->Success($data,'已处理');
    }


    #[RequestMapping(path: "delete", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[OperationLog(name:'删除消息通知',inapp:false)]
    public function delete()
    {
        $uniacid = $this->session->get('uniacid');
        $id = $this->request->input('id');
        $data = $this->msgAdminServer->deal($uniacid,'delete',[$id]);
        return $this->Success($data,'已删除');
    }


    #[RequestMapping(path: "read", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[OperationLog(name:'标记消息已读',inapp:false)]
    public function read()
    {
        $uniacid = $this->session->get('uniacid');
        $list = $this->request->input('list');
        $type = $this->request->input('type','');
        if($type == 'notice'){
            $data = $this->noticeServer->deal($uniacid,'read',$list);
        }else{
            $data = $this->msgAdminServer->deal($uniacid,'read',$list);
        }
        return $this->Success($data,'已标记');
    }

    
    #[RequestMapping(path: "readall", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[OperationLog(name:'标记所有消息已读',inapp:false)]
    public function readall()
    {
        $uniacid = $this->session->get('uniacid');
        
        $this->msgAdminServer->readall($uniacid);
        $this->noticeServer->readall($uniacid);
        
        return $this->Success([],'已标记');
    }


    #[RequestMapping(path: "clearread", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[OperationLog(name:'清理所有已读消息',inapp:false)]
    public function clearread()
    {
        $uniacid = $this->session->get('uniacid');
        
        $this->msgAdminServer->clearread($uniacid);
        
        return $this->Success([],'已标记');
    }

    /**
     * 应用接收到的消息
     */
    #[RequestMapping(path: "sendlog", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function sendlog()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->messageServer->Log($uniacid,$this->request->all());
        return $this->Success($data);
    }


    /**
     * 批量处理
     */
    #[RequestMapping(path: "dealsendlog", methods: "post")]
    #[Middleware(UniacidAuth::class,100)]
    #[Middleware(AdminAuth::class,90)]
    #[OperationLog(name:'批量处理消息记录',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,read','message'=>'类型不正确'],
        ['name' => 'list', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function dealsendlog()
    {
        $uniacid = $this->session->get('uniacid');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        $data = $this->messageServer->deal($uniacid,$type,$list);
        return $this->Success($data,'已处理');
    }


}