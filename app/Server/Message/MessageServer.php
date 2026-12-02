<?php

declare(strict_types = 1);

namespace App\Server\Message;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Annotation\Avalidate;

use App\Server\Settings\SettingServer;

use App\Common\StatusCode;
use App\Common\Util;

use App\Model\Site\MessageLog;

/**
 * 
 */
class MessageServer
{

    #[Inject()]
    protected Util $util;
    

    
    /**
     * 列表
     */
    public function Log(int $uniacid,array $data) : array
    {
        if(!empty($uniacid)){
            $query = MessageLog::where('uniacid',$uniacid)->orderBy('id', 'desc');
        }else{
            $query = MessageLog::where('uniacid',0)->orderBy('id', 'desc');
        }

        if(!empty($data['account'])){
            $query->where('account', $data['account']);
        }
        if(!empty($data['type'])){
            if($data['type'] == 1){
                $query->where('type', 1);
            }
            if($data['type'] == 2){
                $query->where('type', 2);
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
        ['name'=>'type','key' =>1,'rule'=>'in:delete','message'=>'处理类型不正确'],
    ])]
    public function deal($uniacid,$type,$data)
    {
        $data = json_decode($data,true);
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据处理');
        }
        $list = MessageLog::where('uniacid',$uniacid)->whereIn('id',$data)->get()->toArray();
        if(empty($list)){
            statusCode::ERR('无数据处理');
        }

        if($type == 'delete'){
            MessageLog::whereIn('id',$data)->where('uniacid',$uniacid)->delete();
        }

        return [
            'message' => '已处理',
            'data' => [],
        ];
    }



    public function structItem($v){

        $type = '短信';
        if($v['type'] == 2){
            $type = '邮件';
        }

        $nickname = '';
        if(!empty($v['uid'])){
            $user = $this->userServer->get($v['uniacid'],$v['uid']);
            if(!empty($user)){
                $nickname = $user['nickname'] . '(' . $user['id'] . ')';
            }
        }

        $item = [
            'id' => $v['id'],
            'account' => $v['account'],
            'ip' => $v['ip'],
            'content' => $v['content'],
            'user' => $nickname,
            'uid' => $v['uid'],
            'created_at' => $v['created_at'],
            'typestr' => $type,
        ];
        return $item;
    }

}