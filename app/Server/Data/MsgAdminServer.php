<?php

declare(strict_types = 1);

namespace App\Server\Data;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Annotation\Avalidate;

use App\Server\Data\NoticeServer;
use App\Server\Settings\SettingServer;
use App\Server\Com\WsServer;

use App\Common\StatusCode;
use App\Common\Util;

use App\Model\Data\MessageAdmin;
use App\Model\Site\AppsAccount;
use App\Model\Data\Notice;

class MsgAdminServer
{

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected WsServer $wsServer;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected NoticeServer $noticeServer;

    public $typelist = [
        ['id'=>'','name'=>'管理员消息'],
        ['id'=>'system','name'=>'系统消息'],
        ['id'=>'order','name'=>'订单消息'],
        ['id'=>'notice','name'=>'公告消息'],
    ];

    
    /**
     * 列表
     */
    public function List(string|int $uniacid,array $data) : array
    {
        $query = MessageAdmin::where('uniacid',$uniacid)->orderBy('id', 'desc');

        if(!empty($data['title'])){
            $query->where('title', $data['title']);
        }
        if(!empty($data['status'])){
            if($data['status'] == 1){
                $query->where('isread', 0);
            }
            if($data['status'] == 2){
                $query->where('isread', 1);
            }
        }
        if(!empty($data['type'])){
            if($data['type'] == 'unread'){
                $query->where('isread', 0);
            }elseif($data['type'] == 'task'){
                $query->where('type', 'task');
            }elseif($data['type'] == 'system'){
                $query->where('type', 'system');
            }
        }

        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {
                $list[] = $this->structItem($v);
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }
    

    
    /**
     * 批量处理
     * @param $type 类型
     * @param $data 数据
     */
    #[Avalidate(rules:[
        ['name'=>'type','key' =>1,'rule'=>'in:delete,read','message'=>'处理类型不正确'],
    ])]
    public function deal(string|int $uniacid,string $type,array|string|null $data)
    {
        if(is_string($data)){
            $data = json_decode($data,true);
        }
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据');
        }

        $list = MessageAdmin::where('uniacid',$uniacid)->whereIn('id',$data)->get()->toArray();
        if(empty($list)){
            statusCode::ERR('无数据处理');
        }

        if($type == 'delete'){
            MessageAdmin::whereIn('id',$data)->where('uniacid',$uniacid)->delete();
        }elseif($type == 'read'){
            MessageAdmin::whereIn('id',$data)->where('uniacid',$uniacid)->update(['isread'=>1]);
        }

        $hasmsg = MessageAdmin::where('uniacid',$uniacid)->where('isread',0)->first();
        $ishasmsg = !empty($hasmsg['id']) ? 1 : 0;

        return [
            'message' => '已处理',
            'hasmsg' => $ishasmsg,
        ];
    }


    public function readall(string|int $uniacid)
    {
        MessageAdmin::where('uniacid',$uniacid)->update(['isread'=>1]);
    }


    public function clearread(string|int $uniacid)
    {
        MessageAdmin::where('uniacid',$uniacid)->where('isread',1)->delete();
    }


    /**
     * 发送消息
     * @param $uniacid 接收的应用id
     * @param $data数据
     */
    public function send(string|int $uniacid,array $data)
    {
        if(empty($data) || !is_array($data)){
            statusCode::ERR('数据错误');
        }
        $indata = [
            'uniacid' => $uniacid,
            'title' => !empty($data['title']) ? $data['title'] : '',
            'type' => !empty($data['type']) ? $data['type'] : '',
            'path' => !empty($data['path']) ? $data['path'] : '',
            'content' => !empty($data['content']) ? $data['content'] : '',
        ];
        if(empty($indata['content'])){
            statusCode::ERR('无消息内容');
        }
        $id = MessageAdmin::insertGetId($indata);

        $this->sendWs($uniacid,$indata['type'] ?? 'message',[
            'path' => $indata['path'],
            'title' => $indata['title'],
            'content' => $indata['content'],
        ]);

        return [
            'id' => $id,
        ];
    }


    public function getTabs(string|int $uniacid): array
    {

        $totalnotice = Notice::where('uniacid',0)->count();

        $tabs = [
            ['key'=>'all','name'=>'全部消息','count'=>''],
            ['key'=>'unread','name'=>'未读消息','count'=>$this->getUnreadMsg($uniacid)],
            ['key'=>'task','name'=>'任务消息','count'=>$this->getMessageCount($uniacid,'task')],
            ['key'=>'system','name'=>'系统消息','count'=>$this->getMessageCount($uniacid,'system')],
            ['key'=>'notice','name'=>'系统公告','count'=>$totalnotice],
        ];
        return $tabs;
    }

    public function getMessageCount(string|int $uniacid,string $type): int
    {
        $num = MessageAdmin::where('uniacid',$uniacid)->where('type',$type)->count();
        return $num ?? 0;
    }

    /**
     * 未读消息数量
     */
    public function getUnreadMsg(string|int $uniacid): int
    {
        $msg = MessageAdmin::where('uniacid',$uniacid)->where('isread',0)->count();
        $notice = $this->noticeServer->getUnreadNotice($uniacid);

        return intval($msg + $notice['total']);
    }


    public function sendWs(string|int $uniacid,string $msgid,array $data){
        $admin = AppsAccount::where('uniacid',$uniacid)->get()->toArray();
        if(!empty($admin)){
            foreach($admin as $v){
                // ws
                $fd = $this->wsServer->getFd(intval($uniacid),'admin',$v['adminid']);
                if(!empty($fd)){
                    $this->wsServer->send($fd,$msgid,$data);
                }
            }
        }
    }

    public function structItem(array $v): array
    {
        $item = [
            'id' => $v['id'],
            'title' => $v['title'],
            'type' => $v['type'],
            'typestr' => $this->getTypeStr($v['type']),
            'isread' => $v['isread'],
            'path' => $v['path'],
            'content' => $v['content'],
            'created_at' => $v['created_at'],
            'statusstr' => $v['isread'] == 1 ? '已读' : '未读',
            'time' => $this->util->formatTime($v['created_at']),
        ];
        return $item;
    }

    public function getTypeStr(string $type): string
    {
        $typeStr = '管理员消息';
        foreach($this->typelist as $v){
            if($v['id'] == $type){
                $typeStr = $v['name'];
                break;
            }
        }
        return $typeStr;
    }

}