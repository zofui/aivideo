<?php

declare(strict_types = 1);

namespace App\Server\Order;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use Psr\Container\ContainerInterface;

use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Settings\SettingServer;

use App\Model\Shard\Model\Order\Order;
use App\Model\Shard\Model\Order\OrderFund;
use Hyperf\DbConnection\Db;
use Hyperf\Redis\Redis;

class OrderFundServer
{

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject]
    protected ContainerInterface $container;

    #[Inject()]
    protected Redis $redis;

    

    /**
     * 订单完成的时候处理订单积分等
     * @uniacid
     * @oid 订单id
     * @doid 子订单id
     */
    public function giveOrderFunds(int|string $uniacid,int|string $oid,int|string $doid=0){

        $rkey = sprintf('dealorderfund:%d', $oid);
        $redislock = $this->redis->set($rkey, 1, ['NX', 'EX' => 30]);
        if(!$redislock){
            StatusCode::ERR('系统繁忙');
        }

        try{
            Db::transaction(function() use($uniacid,$oid,$doid){
                $order = Order::where('id',$oid)->where('uniacid',$uniacid)->first();
                if(empty($order['id'])){
                    StatusCode::ERR('订单不存在');
                }
                $log = OrderFund::where('oid',$oid)->where('doid',$doid)->first();
                // 处理积分
                if(!empty($log) && $log['givejf'] > 0 && $log['givejfed'] <= $log['givejf']){

                    $logarr = [
                        'tarid' => $order['id'],
                    ];
                    $datarr = [
                        'fee' => $log['givejf'],
                        'type' => 7,
                        'shopid' => $order['shopid'],
                        'logarr' => $logarr,
                    ];
                    if($order['inshop'] == 1){
                        $this->jifenServer->addShopJifen($uniacid,$order['shopid'],$order['uid'],$datarr);
                    }else{
                        $this->jifenServer->addJifen($uniacid,$order['uid'],$datarr);
                    }
                    OrderFund::where('id',$log['id'])->increment('givejfed',$log['givejf']);
                }

                // 处理分销
                $this->fenxiaoServer->payFxFunds($uniacid,$oid,$doid);

            });
            

        }catch(\Exception $e){
            $this->redis->del($rkey, 1);
            StatusCode::ERR($e->getMessage());
        }

        $this->redis->del($rkey, 1);
        return [
            'status' => true,
            'res' => '已处理'
        ];
    }

    /**
     * 订单退款需要扣除对应的积分，分销资金
     */
    public function refundOrderFunds(int|string $uniacid,int|string $oid,int|string $doid=0){
        $rkey = sprintf('dealorderfund:%d', $oid);
        $redislock = $this->redis->set($rkey, 1, ['NX', 'EX' => 30]);
        if(!$redislock){
            StatusCode::ERR('系统繁忙');
        }

        try{
            Db::transaction(function() use($uniacid,$oid,$doid){
                $order = Order::where('id',$oid)->where('uniacid',$uniacid)->first();
                if(empty($order['id'])){
                    StatusCode::ERR('订单不存在');
                }
                $log = OrderFund::where('oid',$oid)->where('doid',$doid)->first();
                // 处理积分
                if(!empty($log) && $log['givejfed'] > 0){

                    $needback = floatval($log['givejfed'] - $log['givejfback']);
                    if($needback > 0){
                        $logarr = [
                            'tarid' => $order['id'],
                        ];
                        $datarr = [
                            'fee' => -$needback,
                            'type' => 7,
                            'shopid' => $order['shopid'],
                            'logarr' => $logarr,
                        ];
                        if($order['inshop'] == 1){
                            $this->jifenServer->addShopJifen($uniacid,$order['shopid'],$order['uid'],$datarr);
                        }else{
                            $this->jifenServer->addJifen($uniacid,$order['uid'],$datarr);
                        }
                        OrderFund::where('id',$log['id'])->increment('givejfback',$needback);
                    }
                }

                // 处理分销
                $this->fenxiaoServer->refundFxFunds($uniacid,$oid,$doid);

            });

        }catch(\Exception $e){
            $this->redis->del($rkey, 1);
            StatusCode::ERR($e->getMessage());
        }

        $this->redis->del($rkey, 1);
        return [
            'status' => true,
            'res' => '已处理'
        ];
    }


}