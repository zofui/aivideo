<?php

declare(strict_types = 1);

namespace App\Server\Order;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Contract\ContainerInterface;

use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Order\OrderServer;
use App\Server\Order\OrderParamsServer;
use App\Server\Site\MoneyServer;

use App\Job\MessageJob;
use App\Job\OrderJob;

use App\Model\Order\Order;
use App\Model\Order\OrderQuetime;
use Hyperf\Redis\Redis;

class PaySuccessServer
{

    #[Inject()]
    protected MessageJob $messageJob;

    #[Inject()]
    protected OrderJob $orderJob;

    #[Inject()]
    protected MoneyServer $moneyServer;

    #[Inject()]
    protected OrderParamsServer $orderparamsServer;

    #[Inject]
    protected ContainerInterface $container;


    public function getOrderServer(){
        return $this->container->get(OrderServer::class);
    }
    public function getRedis(){
        return $this->container->get(Redis::class);
    }

    /**
     * 支付成功处理订单
     */
    public function paySuccess(int|string $uniacid,array $params)
    {
        $order = Order::where('uniacid',$uniacid)->where('orderid',$params['orderid'])->first();
        if(empty($order['id'])){
            StatusCode::ERR('订单不存在');
        }

        // 防并发redis 锁
        $rkey = sprintf('paysuccess:%d', $order['id']);
        $redislock = $this->getRedis()->set($rkey, 1, ['NX', 'EX' => 30]);
        if(!$redislock){
            StatusCode::ERR('系统繁忙');
        }

        if(!empty($order['status'])){
            $this->getRedis()->del($rkey, 1);
            StatusCode::ERR('订单已处理，不可重复处理');
        }
        if($params['fee'] != $order['fee']){
            $this->getRedis()->del($rkey, 1);
            StatusCode::ERR('订单金额不正确');
        }

        $uparr = [
            'status' => 1,
            'unset' => 0,
            'tradeno' => $params['trade_no'] ?? '',
        ];
        Order::where('id',$order['id'])->update($uparr);
        $orderparams = !empty($order['params']) ? json_decode($order['params'],true) : [];

        // 处理逻辑，若失败则自动退款
        try{
            
            // 充值余额
            if($order['type'] == 1){
                $fee = $orderparams['fee']*1;
                $dataarr = [
                    'fee' => $fee,
                    'type' => 1,
                    'orderid' => $order['orderid'],
                    'mark' => '充值余额收入',
                ];
                $this->moneyServer->addMoney($uniacid,$dataarr);
            }
            
        }catch(\Exception $e){
            $this->getOrderServer()->addOrderlog($order['uniacid'],$order['id'],'处理失败自动退款：'.$e->getMessage());
            // 处理失败的自动退款
            $this->getOrderServer()->refundOrder($uniacid,$order['id'],$order['fee']);
            
            $this->getRedis()->del($rkey, 1);
            
            // 抛出异常拦截后续处理
            StatusCode::ERR($e->getMessage());
        }

        $this->getRedis()->del($rkey, 1);

        // 已支付的设置不需要取消
        OrderQuetime::where('oid',$order['id'])->update(['needcancel'=>2]);

        // 支付成功通知
        // 发消息 需要使用异步任务投递
        /*$messdata = [
            'uniacid' => $uniacid,
            'uid' => $order['uid'],
            'oid' => $order['id'],
            'type' => 'ucardupgrade'
        ];*/
        //$this->messageJob->Ucardmess($messdata);

        
        // 自动完成订单
        if(in_array($order['type'],$this->orderparamsServer->autoCompleteOrder)){
            $this->orderJob->ComOrder($uniacid,$order['id']);
        }

        return ['status'=>true,'res'=>'处理成功'];
    }
}