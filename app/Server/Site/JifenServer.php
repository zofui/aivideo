<?php
declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Server\Settings\SettingServer;
use App\Server\Site\AppsServer;
use App\Server\Com\WsServer;

use Psr\Container\ContainerInterface;
use App\Model\Site\JifenLog;
use App\Model\Site\App;
use Hyperf\DbConnection\Db;

use App\Common\StatusCode;
use App\Common\Util;

class JifenServer {


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject()]
    protected WsServer $wsServer;

    #[Inject]
    protected ContainerInterface $container;

    
    /**
     * 积分记录
     */
    public function getLog(int $uniacid,array $data) : array
    {
        $query = JifenLog::where('uniacid',$uniacid)->orderBy('id','desc');
        if(!empty($data['orderid'])){
            $query->where('orderid', $data['orderid']);
        }
        if(!empty($data['type'])){
            $query->where('type', $data['type']);
        }

        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;

        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {

                $type = $this->moneyType($v['type']);
                $appname = '';
                $appinfo = $this->appsServer->get($v['uniacid']);
                if(!empty($appinfo)){
                    $appname = $appinfo['name'].'('.$v['uniacid'].')';
                }

                $list[] = [
                    'id' => $v['id'],
                    'fee' => $v['fee']*100/100,
                    'type' => $v['type'],
                    'mark' => $v['mark'],
                    'name' => $appname,
                    'lastfee' => $v['lastfee'],
                    'typestr' => $type['value']['name'],
                    'showtime' => $v['created_at'],
                ];
            }
        }
        
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }

    /**
     * 用户余额
     */
    public function getJifen(string|int $uniacid): float
    {
        $appinfo = $this->appsServer->get($uniacid);
        if(empty($appinfo)){
            return 0;
        }else{
            return floatval($appinfo['jifen']);
        }
    }



    /**
     * 增减积分
     */
    public function addJifen(string|int $uniacid,array $data)
    {
        if(empty($data['type'])){
            StatusCode::ERR('类型不正确');
        }
        if(empty($data['fee'])){
            StatusCode::ERR('金额不正确');
        }
        $type = $data['type'];
        $fee = $data['fee'];

        $appinfo = $this->appsServer->get($uniacid);
        if(empty($appinfo)){
            StatusCode::ERR('应用不存在');
        }
        $fee = floatval($fee);
        if(empty($fee) || $fee == 0 || !$this->is_number($fee)){
            StatusCode::ERR('金额不正确');
        }
        try{
            Db::transaction(function() use ($uniacid,$type,$fee,$data) {
                $now = App::where('id',$uniacid)->lockForUpdate()->first();
                if($now['jifen'] + $fee >= 99999999 || $now['jifen'] + $fee <= -99999999){
                    StatusCode::ERR('金额超出范围');
                }
                if($fee < 0){
                    App::where('id',$uniacid)->decrement('jifen', abs($fee));
                }else{
                    App::where('id',$uniacid)->increment('jifen', $fee);
                }

                $login = [
                    'uniacid' => $uniacid,
                    'fee' => $fee,
                    'type' => $type,
                    'lastfee' => $now['jifen'] + $fee,
                ];
                if(!empty($data['mark'])){
                    $login['mark'] = $data['mark'];
                }
                if(!empty($data['tarid'])){
                    $login['tarid'] = $data['tarid'];
                }
                if(!empty($data['orderid'])){
                    $login['orderid'] = $data['orderid'];
                }
                $this->addJifenLog($uniacid,$login);

                $this->appsServer->deleteCache($uniacid);

            });
            return ['status'=>true,'res'=>''];

        }catch(\Exception $e){
            StatusCode::ERR($e->getMessage());
        }
    }

    
    public function addJifenLog(string|int $uniacid,array $data)
    {
        $indata = [
            'uniacid' => $uniacid,
            'fee' => $data['fee'],
            'type' => $data['type'],
            'mark' => $data['mark'] ?? '',
            'lastfee' => $data['lastfee'] ?? 0
        ];
        if(!empty($data['orderid'])){
            $indata['orderid'] = $data['orderid'];
        }
        if(!empty($data['tarid'])){
            $indata['tarid'] = $data['tarid'];
        }

        JifenLog::insert($indata);
    }


    /**
     * 余额类型
     */
    public function moneyType($type=0)
    {
        $list = [
            ['id'=>1,'name'=>'系统赠送','isfil'=>1],
            ['id'=>2,'name'=>'任务消费扣除','isfil'=>1],
            ['id'=>3,'name'=>'管理员处理','isfil'=>1],
            ['id'=>4,'name'=>'任务失败退款','isfil'=>1],
        ];

        $value = ['id'=>'','name'=>'无'];
        if($type > 0){
            foreach ($list as $v) {
                if($v['id'] == $type){
                    $value = $v;
                    break;
                }
            }
        }
        return [
            'list' => $list,
            'value' => $value,
        ];
    }

    public function getFilType(){
        $rs = $this->moneyType();
        $list = [];
        foreach($rs['list'] as $v){
            if($v['isfil'] != 1){
                continue;
            }
            $list[] = $v;
        }
        return $list;
    }


    /**
     * 删除记录
     */
    function deleteLog(string|int $uniacid,string $list)
    {
        $datalist = explode(',',$list);
        if(empty($datalist) || !is_array($datalist)){
            StatusCode::ERR('无数据处理');
        }
        JifenLog::where('uniacid',$uniacid)->whereIn('id',$datalist)->delete();
    }



    function is_number($value): bool
    {
        return is_int($value) || is_float($value);
    }

}