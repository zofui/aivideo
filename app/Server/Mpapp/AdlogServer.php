<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;

use App\Server\User\UserServer;
use App\Server\Settings\SettingServer;
use App\Common\Util;
use App\Common\StatusCode;

use App\Model\App\MpAdlog;

class AdlogServer {


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected UserServer $userServer;
    
    

    /**
     * 列表
     */
    public function list(int $uniacid,array $data) : array
    {
        $query = MpAdlog::where('uniacid',$uniacid);
        if(empty($data['ordby'])){
            $query->orderBy('id', 'desc');
        }
        if(!empty($data['uid'])){
            $query->where('uid', $data['uid']);
        }
        
        if(!empty($data['type'])){
            if($data['type'] == 'luck'){
                $query->where('type', 'luck');
            }
            if($data['type'] == 'win'){
                $query->where('type', 'win');
            }
            if($data['type'] == 'out'){
                $query->where('type', 'out');
            }
            if($data['type'] == 'majiang'){
                $query->whereIn('type', ['luck','win','out']);
            }
        }

        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {

                $username = '';
                if(!empty($v['uid'])){
                    $user = $this->userServer->get($uniacid,$v['uid']);
                    if(!empty($user)){
                        $username = $user['nickname'].'('.$v['uid'].')';
                    }
                }

                $typestr = '运势';
                if($v['type'] == 'win'){
                    $typestr = '胡牌';
                }elseif($v['type'] == 'out'){
                    $typestr = '拆搭';
                }

                $list[] = [
                    'id' => $v['id'],
                    'username' => $username,
                    'type' => $v['type'],
                    'adid' => $v['adid'] ?? '',
                    'typestr' => $typestr,
                    'created_at' => $v['created_at'],
                ];
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }

    
    /**
     * 批量处理
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'type','key' =>2, 'rule' => 'required','message'=>'type不正确'],
    ])]
    public function deal($uniacid,$type,$data){
        
        if(is_array($data)){
            $datalist = $data;
        }else{
            $datalist = json_decode($data,true);
        }

        if(empty($datalist) || !is_array($datalist)){
            StatusCode::ERR('无数据处理');
        }
        $data = [];
        foreach ($datalist as $v) {
            $data[] = intval($v);
        }
        $query = MpAdlog::where('uniacid',$uniacid)->wherein('id',$data);
        $slist = $query->get()->toArray();
        if(empty($slist)){
            StatusCode::ERR('无数据处理');
        }

        if($type == 'delete'){
            $query->delete();
        }
        return [
            'data' => [],
        ];
    }

}