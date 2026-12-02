<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use App\Common\StatusCode;
use App\Common\Util;
use App\Server\Mpapp\WxplatServer;
use App\Server\Settings\SettingServer;

use App\Annotation\Avalidate;
use Hyperf\DbConnection\Db;

use App\Job\MpappJob;

use App\Model\Mp\MpTemp;
use App\Model\Mp\MpAutosubmit;

class MptempServer
{


    #[Inject()]
    protected WxplatServer $wxplatServer;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected MpappJob $mpappJob;

    /**
     * 列表
     * @param $data 
     */
    public function list($data) : array
    {
        $query = MpTemp::orderBy('id', 'desc');
        if (!empty($data['version'])){
            $query->where('version', $data['version']);
        }
        if(!empty($data['type'])){
            $query->where('type', $data['type']);
        }

        if(isset($data['status'])){
            if ($data['status'] == 1){
                $query->where('status', 1);
            }
            if ($data['status'] == 2){
                $query->where('status', 0);
            }
        }
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();

        $setting = $this->settingServer->getSettings(0,'mptemp');

        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {
                $sortstr = '';

                if(!empty($setting['templatetypes'])){
                    foreach($setting['templatetypes'] as $v1){
                        if($v['sortid'] == $v1['id']){
                            $sortstr = $v1['name'];
                            break;
                        }
                    }
                }

                $typestr = '';
                if($v['type'] == $this->wxplatServer->wxapp){
                    $typestr = '小程序';
                }elseif($v['type'] == $this->wxplatServer->douyin){
                    $typestr = '抖音';
                }elseif($v['type'] == $this->wxplatServer->aliapp){
                    $typestr = '支付宝';
                }

                $list[] = [
                    'id' => $v['id'],
                    'version' => $v['version'],
                    'desc' => $v['desc'],
                    'tempid' => $v['tempid'],
                    'createtime' => $v['createtime'],
                    'status' => $v['status'] ?? 0,
                    'sortid' => $v['sortid'],
                    'statusstr' => $v['status'] == 1 ? '下架' : '正常',
                    'typestr' => $typestr,
                    'sortstr' => $sortstr,
                    'updated_at' => $v['updated_at'],
                ];
            }
        }

        return [
            'total' => $rs['total'],
            'list' => $list,
        ];
    }

    /**
     * 批量处理
     * @param $type 类型
     * @param $data id数据
     */
    #[Avalidate(rules:[
        ['name' => 'type','key' =>0, 'rule' => 'in:delete,down,up,update','message'=>'类型不正确'],
        ['name' => 'data','key' =>1, 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function deal($type,$data){

        $datalist = json_decode($data,true);
        if(empty($datalist) || !is_array($datalist)){
            StatusCode::ERR('无数据处理');
        }
        $data = [];
        foreach ($datalist as $v) {
            $data[] = intval($v);
        }

        $list = MpTemp::wherein('id',$data)->get()->toArray();
        if(empty($list)){
            StatusCode::ERR('无数据处理');
        }

        if($type == 'delete'){
            foreach($list as $v){
                $this->delete($v['id']);
            }
        }elseif($type == 'down'){
            MpTemp::whereIn('id',$data)->update(['status'=>1]);
        }elseif($type == 'up'){
            MpTemp::whereIn('id',$data)->update(['status'=>0]);
        }
        return [
            'data' => [],
        ];
    }


    /**
     * 删除设备
     * @param $id 设备id
     */
    #[Avalidate(rules:[
        ['name' => 'id','key' =>0, 'rule' => 'integer','message'=>'模板id不正确'],
    ])]
    public function delete($id){
        $temp = MpTemp::find($id);
        if(empty($temp)){
            StatusCode::ERR('数据不存在');
        }
        $temp->delete();
        return true;
    }
    
    /**
     * 将草稿箱转模板
     */
    public function raftToTemplate()
    {
        $list = $this->wxplatServer->getTemplatedRaft();

        $templist = $this->wxplatServer->getTemplatelist();
        if(!empty($list)){
            foreach($list as $v){
                $isin = 0;
                if(!empty($templist)){
                    foreach($templist as $v1){
                        if($v1['user_version'] == $v['user_version'] && $v1['source_miniprogram_appid'] == $v['source_miniprogram_appid']){
                            $isin = 1;
                            break;
                        }
                    }
                }

                $isset = MpTemp::where('tempid',$v['user_version'])->where('createtime',date('Y-m-d H:i:s',$v['create_time']))->where('type',$this->wxplatServer->wxapp)->first();
                if(!empty($isset)){
                    continue;
                }

                if(empty($isin)){
                    $this->wxplatServer->addToTemplate($v['draft_id']);
                }
            }
        }
    }

    public function syncAll()
    {
        $this->syncTemp('wxapp');
        $this->syncTemp('alipay');
        $this->syncTemp('douyin');
    }

    /**
     * 同步模板
     */
    public function syncTemp($type){

        $setting = $this->settingServer->getSettings(0,'mptemp');

        if($type == 'wxapp'){
            $typekey = $this->wxplatServer->wxapp;
            $list = $this->wxplatServer->getTemplatelist();

            $usedlist = [];
            if(!empty($list)){
                foreach($list as $v){
                    $isset = MpTemp::where('tempid',$v['template_id'])->where('type',$this->wxplatServer->wxapp)->first();
                    $indata = [
                        'tempid' => $v['template_id'],
                        'version' => $v['user_version'],
                        'desc' => $v['user_desc'],
                        'type' => $this->wxplatServer->wxapp,
                        'status' => 0,
                        'createtime' => date('Y-m-d H:i:s',$v['create_time']),
                        'sortid' => '',
                    ];
                    if(!empty($setting['templatetypes'])){
                        foreach($setting['templatetypes'] as $v1){
                            if(empty($v1['keywords'])){
                                continue;
                            }
                            $keywords = explode(' ',$v1['keywords']);
                            foreach($keywords as $v2){
                                if(empty($v2)){
                                    continue;
                                }
                                if(strpos($v['user_desc'],$v2) !== false || strpos($v['source_miniprogram'],$v2) !== false){
                                    $indata['sortid'] = $v1['id'];
                                    break;
                                }
                            }
                        }
                    }
                    if(!empty($isset['id'])){
                        MpTemp::where('id',$isset['id'])->update($indata);
                        $tid = $isset['id'];
                    }else{
                        $tid = MpTemp::insertGetId($indata);

                        // 只有新增的时候才触发自动更新小程序
                        $sortid = !empty($indata['sortid']) ? $indata['sortid'] : 'auto';
                        if(empty($usedlist[$sortid])){
                            $usedlist[$sortid] = [];
                        }
                        $usedlist[$sortid][] = [
                            'id' => $tid,
                            'sortid' => $indata['sortid'],
                            'version' => $indata['version'],
                        ];
                    }
                }
            }
        }elseif($type == 'douyin'){
            $typekey = $this->wxplatServer->douyin;
        }elseif($type == 'alipay'){
            $typekey = $this->wxplatServer->aliapp;
        }else{
            StatusCode::ERR('类型不正确');
        }

        // 取出最大版本号的
        if (!empty($usedlist)) {
            
            foreach ($usedlist as $item) {
                $maxItem = $item[0];

                foreach($item as $v){
                    if (version_compare((string) ($v['version'] ?? '0'), (string) ($maxItem['version'] ?? '0'), '>')) {
                        $maxItem = $v;
                    }
                }

                if(!empty($maxItem)){
                    $list = MpAutosubmit::where('type',$typekey)->where('sortid',$maxItem['sortid'])->where('status',1)->get()->toArray();
                    if(!empty($list)){
                        foreach($list as $v){
                            $this->mpappJob->autoUseTemplate($v['uniacid'],$typekey,$maxItem['id']);
                        }
                    }
                }
            }
        }

        return true;
    }
    


}