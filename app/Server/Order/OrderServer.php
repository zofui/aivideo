<?php

declare(strict_types = 1);

namespace App\Server\Order;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Common\StatusCode;
use App\Common\Util;
use App\Model\Order\OrderAfter;
use App\Server\Settings\SettingServer;
use App\Server\Order\PayServer;
use App\Server\Pay\Wxpay;
use App\Server\Pay\Alipay;
use App\Server\Pay\Sxfpay;
use App\Server\Site\AppsServer;
use App\Server\Order\OrderParamsServer;
use App\Server\Order\OrderFundServer;

use App\Model\Order\Order;
use App\Model\Order\OrderLog;
use App\Model\Order\OrderRefundlog;
use App\Model\Order\OrderExpress;
use App\Model\Order\OrderInvoice;
use App\Model\Order\OrderQuetime;

use Hyperf\DbConnection\Db;
use Psr\Container\ContainerInterface;

class OrderServer
{

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected PayServer $payServer;

    #[Inject()]
    protected Wxpay $wxpay;

    #[Inject()]
    protected Alipay $alipay;

    #[Inject()]
    protected Sxfpay $sxfpay;

    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject()]
    protected OrderParamsServer $orderParams;

    #[Inject()]
    protected OrderFundServer $orderFundServer;


    #[Inject]
    protected ContainerInterface $container;
    


    /**
     * 订单列表数据
     */
    public function getList(int|string $uniacid,array $data,$fromtype='app') : array
    {
        
        $query = Order::orderBy('created_at', 'desc');   
        if(!empty($data['status']) && $data['status'] == 30){
            $query->where('unset', 1);
        }else{
            $query->where('unset', 0);
        }

        if(!empty($uniacid)){
            $query->where('uniacid',$uniacid);
        }

        if(!empty($data['title'])){
            $query->where('title','like', '%'.$data['title'].'%');
        }
        if(!empty($data['name'])){
            $query->where('name',$data['name']);
        }
        if(!empty($data['tel'])){
            $query->where('tel',$data['tel']);
        }
        if(!empty($data['orderid'])){
            $orderid = $data['orderid'];
            $query->where(function($que) use($orderid){
                $que->where('orderid', $orderid)->orWhere('tradeno',$orderid)->orWhere('uid',$orderid);
            });
        }
        if(!empty($data['type'])){
            if(is_array($data['type'])){
                $query->whereIn('type', $data['type']);
            }else{
                $query->where('type', $data['type']);
            }
        }
        if(!empty($data['status'])){
            if($data['status'] == 1){
                $query->where('status', $this->orderParams->order_waitpay);
            }
            if($data['status'] == 2){
                $query->where('status', $this->orderParams->order_payed);
            }
            if($data['status'] == 3){
                $query->where('status', $this->orderParams->order_comed);
            }
            if($data['status'] == 4){
                //$query->where('isback', 1);
                $query->where('status', $this->orderParams->order_refunded);
            }
            if($data['status'] == 5){
                $query->where('status', $this->orderParams->order_sended);
            }
            if($data['status'] == 12){
                $query->where('status', $this->orderParams->order_geted);
            }
            if($data['status'] == 22){
                $query->where('isback', 1);
            }
        }
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();  
        $list = [];
        if(!empty($rs['data'])){
            foreach ((array)$rs['data'] as $v) {
                $list[] = $this->showOrderItem($v,$fromtype);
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
        ['name' => 'type','key' =>1, 'rule' => 'required','message'=>'type不正确'],
    ])]
    public function dealOrder($uniacid,$type,$data){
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

        $query = Order::wherein('id',$data);
        if(!empty($uniacid)){
            $query = $query->where('uniacid',$uniacid);
        }
        $slist = $query->get()->toArray();
        if(empty($slist)){
            StatusCode::ERR('无数据处理');
        }

        $message = '';
        if($type == 'com'){
            foreach($slist as $v){
                $this->comOrder($uniacid,$v['id']);
            }
            $message = '已完成';
        }elseif($type == 'delete'){
            foreach($slist as $v){
                $this->deleteOrder($uniacid,$v['id']);
            }
            $message = '已删除';
        }
        return [
            'data' => [],
            'message' => $message,
        ];
    }
    

    public function dealOrderlog(string|int $uniacid,$id,$type)
    {   
        if($type == 'delerrlog'){
            OrderLog::where('uniacid',$uniacid)->where('id',$id)->delete();
            return '已删除';
        }elseif($type == 'delrefundlog'){
            OrderRefundlog::where('uniacid',$uniacid)->where('status',0)->where('id',$id)->delete();
            return '已删除';
        }
        StatusCode::ERR('数据类型不正确');
    }

    /**
     * 检查订单是否支付
     */
    public function checkIspay(int|string $uniacid, string|int $oid)
    {
        $order = Order::where('id',$oid)->where('uniacid',$uniacid)->first();
        if(empty($order['id'])){
            StatusCode::ERR('订单不存在');
        }
        $status = [
            $this->orderParams->order_payed,
            $this->orderParams->order_comed,
            $this->orderParams->order_geted,
        ];
        return [
            'ispayed' => in_array($order['status'],$status) ? 1 : 0,
        ];
    }


    /**
     * 删除订单
     */
    public function deleteOrder(string|int $uniacid, string|int $oid)
    {
        try{
            Db::transaction(function() use($uniacid,$oid){
                $order = Order::where('id',$oid)->lockforupdate()->first();
                if(empty($order['id'])){
                    StatusCode::ERR('订单不存在');
                }
                $order = $order->toArray();
                if(!empty($uniacid) && $order['uniacid'] != $uniacid){
                    StatusCode::ERR('无权限处理');
                }
                
                if(!empty($order['status'])){
                    StatusCode::ERR('订单状态不可删除');
                }
                if(strtotime($order['created_at']) >= time() - 300){
                    StatusCode::ERR('订单创建时间不足5分钟，不可删除');
                }
                if($order['unset'] == 1){
                    Order::where('id',$order['id'])->delete();
                    OrderQuetime::where('oid',$order['id'])->delete();
                    OrderAfter::where('oid',$order['id'])->delete();
                    OrderRefundlog::where('oid',$order['id'])->delete();
                    OrderInvoice::where('oid',$order['id'])->delete();
                    OrderLog::where('oid',$order['id'])->delete();
                }else{
                    Order::where('id',$order['id'])->update(['unset'=>1]);
                }
                
            });
        }catch(\Exception $e){
            StatusCode::ERR($e->getMessage());
        }
        
        return ['status'=>true,'res'=>'已删除'];
    }


    /**
     * 取消订单
     */
    public function cancelOrder(string|int $uniacid, string|int $oid)
    {
        try{
            Db::transaction(function() use($uniacid,$oid){
                $order = Order::where('id',$oid)->lockforupdate()->first();

                if($uniacid > 0 && $order['uniacid'] != $uniacid){
                    StatusCode::ERR('无权限处理');
                }
                if(empty($order['id'])){
                    StatusCode::ERR('订单不存在');
                }
                if(!empty($order['unset'])){
                    StatusCode::ERR('订单已经取消了');
                }
                if(!in_array($order['status'],[0])){
                    StatusCode::ERR('订单状态不可取消');
                }

                Order::where('uniacid',$uniacid)->where('id',$oid)->update(['unset'=>1]);
                OrderQuetime::where('oid',$oid)->update(['needcancel'=>3]);

                // 恢复积分

                // 恢复卡券

                // 发通知
            });
        }catch(\Exception $e){
            $this->addOrderlog($uniacid,$oid,'订单取消失败：'.$e->getMessage());
            StatusCode::ERR($e->getMessage());
        }
        return [
            'status'=>true,
            'res'=>'已取消'
        ];
    }
    
    /**
     * 完成订单
     */
    public function comOrder(string|int $uniacid, string|int $oid)
    {
        try{
            Db::transaction(function() use($uniacid,$oid){
                $order = Order::where('id',$oid)->first();
                if(empty($order['id'])){
                    StatusCode::ERR('订单不存在');
                }
                if(!in_array($order['status'],[$this->orderParams->order_payed,$this->orderParams->order_sended,$this->orderParams->order_geted])){
                    StatusCode::ERR('订单状态不可完成');
                }
                if($order['unset'] == 1){
                    //StatusCode::ERR('订单已经取消了');
                }
                if(!empty($uniacid) && $order['uniacid'] != $uniacid){
                    StatusCode::ERR('无权限处理此订单');
                }
                
                $isrefund = Orderrefundlog::where('id',$oid)->where('status',2)->first();
                if(!empty($isrefund['id'])){
                    StatusCode::ERR('此订单还有退款单未处理完，不可完成');
                }

                Order::where('uniacid',$uniacid)->where('id',$oid)->update(['status'=>$this->orderParams->order_comed]);
                
                // 处理其他事情

                // 发通知
            });
        }catch(\Exception $e){
            $this->addOrderlog($uniacid,$oid,'订单完成失败：'.$e->getMessage());
            StatusCode::ERR($e->getMessage());
        }

        return [
            'status' => true,
            'res' => '已完成'
        ];
    }


    /**
     * 订单退款
     */
    public function refundOrder(string|int $uniacid, string|int $oid, string|float $refundfee, string $reason='')
    {
        try{
            Db::transaction(function() use($uniacid,$oid,$refundfee,$reason){
                $order = Order::where('id',$oid)->lockforupdate()->first()->toArray();
                if(empty($order['id'])){
                    StatusCode::ERR('订单不存在');
                }
                if(!empty($uniacid) && $order['uniacid'] != $uniacid){
                    StatusCode::ERR('无权限处理');
                }
                if(!in_array($order['status'],$this->orderParams->canrefund)){
                    StatusCode::ERR('订单状态不可退款');
                }
                
                $isrefunding = OrderRefundlog::where('oid',$oid)->where('status',2)->first();
                if(!empty($isrefunding['id'])){
                    StatusCode::ERR('此订单有退款单还未处理完，请等待处理完再退款');
                }

                $refunded = OrderRefundlog::where('oid',$order['id'])->whereIn('status',[1,2])->sum('fee');
            
                $totalfee = $order['fee'];

                if($refundfee == 'all'){
                    $fee = floatval($totalfee - $refunded);
                }else{
                    $fee = floatval($refundfee);
                }
                if($fee <= 0){
                    StatusCode::ERR('退款金额不能小于0');
                }

                if($fee > floatval($totalfee - $refunded)){
                    StatusCode::ERR('订单可退款资金不足');

                // 已退完了
                }elseif($fee == floatval($totalfee - $refunded)){
                    // 返现，积分扣除，如果处理失败必须回滚报错
                    //$this->orderFundServer->refundOrderFunds($order['uniacid'],$oid);
                }

                $refundid = date('YmdHis',time()) . 'R' . $order['id'] . 'R' . rand(11,99);

                // 退回资金
                if($fee > 0){
                    $backfeers = $this->refundOrderfee($order['uniacid'],$order,$fee,$refundid);
                }else{
                    $backfeers = [
                        'status' => 1,
                    ];
                }

                $logdata = [
                    'uniacid' => $order['uniacid'],
                    'oid' => $oid,
                    'fee' => $fee,
                    'refundid' => $refundid,
                    'status' => 0,
                    'reason' => $reason ?? '',
                ];
                // 处理中 需要回调处理
                if($backfeers['status'] == 2){
                    $logdata['status'] = 2;

                // 退款成功
                }elseif($backfeers['status'] == 1){
                    $logdata['status'] = 1;

                }elseif(empty($backfeers['status'])){
                    StatusCode::ERR('接口方退款异常导致失败');
                }
                OrderRefundlog::insert($logdata);

                // 退款成功处理
                if($backfeers['status'] == 1){
                    // 防止抛出异常回滚
                    try{
                        $this->refundSuccess($order['uniacid'],$oid);
                    }catch(\Exception $e){

                    }
                }

                // 清理订单缓存

                // 处理其他事情


                // 发通知

            });
        }catch(\Exception $e){
            $this->addOrderlog($uniacid,$oid,'退款订单失败：'.$e->getMessage());
            StatusCode::ERR($e->getMessage());
        }
    }

    
    /**
     * 退订单资金
     * @return status 0失败 1成功 2处理中
     */
    public function refundOrderfee(string|int $uniacid, array $order, string|float $fee, string $refundid)
    {
        // 微信支付
        $resdata = [];
        $arr = [
            'fee' => $fee,
            'total' => $order['fee'],
            'orderid' => $order['orderid'],
            'tradeno' => $order['tradeno'],
            'mchid' => $order['mchid'],
            'refundid' => $refundid,
        ];
        
        if(in_array($order['apitype'],[2,4])){
            $siteset = $this->settingServer->getSettings(0,'payset');
            $arr['sxforgid'] = $siteset['sxfcid'];
            $rs = $this->sxfpay->refund($uniacid,$arr);
            $status = 0;
            if($rs['tranSts'] == 'REFUNDSUC'){
                $status = 1;
            }elseif($rs['tranSts'] == 'REFUNDFAIL'){
                $status = 0;
            }elseif($rs['tranSts'] == 'REFUNDING'){
                $status = 2;
            }
            $resdata = [
                'status' => $status,
            ];
        }elseif($order['paytype'] == $this->orderParams::WXPAY){
            
            if($order['apitype'] == 1){
                $rs = $this->wxpay->refund($uniacid,$arr);
                $status = 0;
                if($rs['status'] == 'SUCCESS'){
                    $status = 1;
                }elseif($rs['status'] == 'CLOSED'){
                    $status = 0;
                }elseif($rs['status'] == 'PROCESSING'){
                    $status = 2;
                }elseif($rs['status'] == 'ABNORMAL'){
                    $status = 0;
                }
                $resdata = [
                    'status' => $status,
                ];
            }else{
                StatusCode::ERR('支付接口类型正确');
            }

        // 支付宝支付
        }elseif($order['paytype'] == $this->orderParams::ALIPAY){
            if($order['apitype'] == 3){
                $siteset = $this->settingServer->getSettings(0,'payset');
                $arr['aliappid'] = $siteset['aliappid'];
                $arr['alipri'] = $siteset['alipri'];

                $rs = $this->alipay->refund($uniacid,$arr);
                $status = 1;
                $resdata = [
                    'status' => $status,
                ];
            }else{
                StatusCode::ERR('支付接口类型正确');
            }
        }
        return $resdata;
    }

    
    /**
     * 退款结果处理订单
     */
    public function dealRefundAnysc($uniacid,$refundid,$status)
    {
        $log = OrderRefundlog::where('uniacid',$uniacid)->where('refundid',$refundid)->first();   
        if(!empty($log['id'])){
            // 退款成功
            if($log['status'] == 2 && in_array($status,['success'])){
                OrderRefundlog::where('id',$log['id'])->update(['status'=>1]);
                $this->refundSuccess($uniacid,$log['oid']);

            // 退款失败
            }elseif($log['status'] == 2 && in_array($status,['fail'])){
                OrderRefundlog::where('id',$log['id'])->update(['status'=>0]);
                Order::where('uniacid',$uniacid)->where('id',$log['oid'])->update(['isback'=>0]);
            }
        }else{
            StatusCode::ERR('退款记录不存在');
        }
        return true;
    }


    /**
     * 退款成功处理订单
     */
    public function refundSuccess($uniacid,$oid){

        $order = Order::where('uniacid',$uniacid)->where('id',$oid)->first();
        if(empty($order)){
            StatusCode::ERR('订单数据不存在');
        }

        Order::where('uniacid',$uniacid)->where('id',$oid)->update(['isback'=>0]);

        $fee = OrderRefundlog::where('oid',$oid)->where('status',1)->sum('fee');
        if($fee >= $order['fee']){
            Order::where('uniacid',$uniacid)->where('id',$oid)->update(['status'=>$this->orderParams->order_refunded]);
        }
        return true;
    }

    
    /**
     * 记录订单异常
     */
    public function addOrderlog($uniacid,$oid,$message)
    {  
        if(mb_strlen($message) > 500){
            $message = mb_substr($message,0,500);
        }
        $indata = [
            'uniacid' => $uniacid,
            'oid' => $oid,
            'msg' => $message,
        ];
        OrderLog::insert($indata);
    }




    /**
     * 订单状态
     */
    public function getorderStatus($status,$order=[])
    {
        $statusstr = '';
        foreach ($this->orderParams->orderStatus as $v) {
            if($v['value'] == $status){
                $statusstr = $v['label'];
                break;
            }
        }
        if(!empty($order['unset'])){
            $statusstr = '已取消';
        }
        return $statusstr;
    }

    /**
     * 订单支付接口类型
     */
    public function getPayapi($type)
    {
        $typename = '';
        foreach ($this->orderParams->apitype as $v) {
            if($v['value'] == $type){
                $typename = $v['label'];
                break;
            }
        }
        return $typename;
    }
    
    

    /**
     * 展示订单
     */
    public function showOrderItem($item,$from)
    {
        $type = $this->orderParams->orderType($item['type']);
        $appname = '';
        $headimg = '';
        $appinfo = $this->appsServer->get($item['uniacid']);
        if(!empty($appinfo)){
            $appname = $appinfo['name'].'('.$item['uniacid'].')';
        }

        $statusstr = $this->getorderStatus($item['status'],$item);
        
        $paytypestr = $this->orderParams->getPaytype($item['paytype']);

        $statustips = '';
        $desctime = 0;

        $iscanpay = 0;
        $iscancel = 0;
        $iscanhx = 0;
        $iscanget = 0;
        $iscancom = 0;
        $iscanrefund = 0;
        $iscansend = 0;
        $isdelay = 0;
        $iscanafter = 0;
        $iscancomment = 0;


        $refunded = OrderRefundlog::where('oid',$item['id'])->where('status',1)->sum('fee');
        
        $remark = '';
        if(!empty($orderparams['remark'])){
            $remark = $orderparams['remark'];
        }

        /*$after = [
            'status' => 0,
        ];
        $nearlyafter = $this->getAfterServer()->getNearlyAfter($item['uniacid'],$item['id']);   
        if(!empty($nearlyafter['id'])){
            $after = [
                'status' => 1,
                'afterid' => $nearlyafter['afterid'],
                'statusstr' => $this->getAfterServer()->getStatus($nearlyafter['status']),
            ];
        }*/

        if($from == 'siteadmin'){
            if(in_array($item['status'],$this->orderParams->canrefund)){
                $iscanrefund = 1;
            }
        }

        $data = [
            'id' => $item['id'],
            'fee' => $item['fee'],
            'orderid' => $item['orderid'],
            'tradeno' => $item['tradeno'],
            'status' => $item['status'],
            'type' => $item['type'],
            'name' => $item['name'] ?? '',
            'tel' => $item['tel'] ?? '',
            'typestr' => !empty($type['value']['name']) ? $type['value']['name'] : '',
            'showtime' => $item['created_at'],
            'title' => $item['title'],
            'ucarddis' => $item['ucarddis'],
            'appname' => $appname,
            'statusstr' => $statusstr,
            'iscanpay' => $iscanpay,
            'iscancel' => $iscancel,
            'iscanrefund' => $iscanrefund,
            'iscanhx' => $iscanhx,
            'iscanget' => $iscanget,
            'iscancom' => $iscancom,
            'iscansend' => $iscansend,
            'isdelay' => $isdelay,
            'iscanafter' => $iscanafter,
            'iscancomment' => $iscancomment,
            'headimg' => $headimg,
            'paytypestr' => $paytypestr,
            'statustips' => $statustips,
            'desctime' => $desctime,
            'refunded' => !empty($refunded) && $refunded > 0 ? $refunded : 0,
        ];
        
        $data['tagcolor'] = 'info';
        if(in_array($item['status'],[$this->orderParams->order_payed,$this->orderParams->order_sended])){
            $data['tagcolor'] = 'primary';
        }
        if(in_array($item['status'],[$this->orderParams->order_comed])){
            $data['tagcolor'] = 'success';
        }
        if(in_array($item['status'],[$this->orderParams->order_refunded])){
            $data['tagcolor'] = 'danger';
        }
        if(in_array($item['status'],[$this->orderParams->order_waitpay])){
            $data['iscandel'] = 1;
        }
        
        return $data;
    }


    /**
     * 订单详情
     */
    public function getOrderinfo($uniacid,$id,$shopid=0,$from='web',$uid=0)
    {   
        $order = Order::where('uniacid',$uniacid)->where('id',$id)->first();
        if(empty($order['id'])){
            StatusCode::ERR('订单数据不存在');
        }
        if(!empty($shopid) && $order['shopid'] != $shopid){
            StatusCode::ERR('无权限查看此订单');
        }
        if(!empty($uid) && $order['uid'] != $uid){
            StatusCode::ERR('无权限查看此订单');
        }
        $order = $order->toArray();

        $item = $this->showOrderItem($order,$from);

        $totalrefund = 0;
        foreach($item['goodslist'] as $v){
            $totalrefund += $v['refunded'];
        }

        $datalist = [];
        $datalist[] = [
            'name' => '订单名称',
            'value' => $order['title'],
        ];
        $datalist[] = [
            'name' => '订单编号',
            'value' => $order['orderid'],
        ];
        if(!empty($order['tradeno'])){
            $datalist[] = [
                'name' => '第三方单号',
                'value' => $order['tradeno'],
            ];
        }
        $datalist[] = [
            'name' => '订单金额',
            'value' => '¥'.$order['fee'],
        ];
        if(!empty($order['expressfee'])){
            $datalist[] = [
                'name' => '配送费用',
                'value' => '¥'.$order['expressfee'],
            ];
        }
        if($totalrefund > 0){
            $datalist[] = [
                'name' => '退款金额',
                'value' => '¥'.$totalrefund,
            ];
        }
        if(!empty($item['remark'])){
            $datalist[] = [
                'name' => '下单留言',
                'value' => $item['remark'],
            ];
        }
        $datalist[] = [
            'name' => '订单状态',
            'value' => $item['statusstr'],
        ];
        $datalist[] = [
            'name' => '配送方式',
            'value' => $this->orderParams->getTaketype($order['taketype']),
        ];
        $datalist[] = [
            'name' => '下单时间',
            'value' => $order['created_at'],
        ];
        $datalist[] = [
            'name' => '下单平台',
            'value' => Util::getPlatefrom($order['platform']),
        ];
        $datalist[] = [
            'name' => '退款状态',
            'value' => $order['isback'] == 1 ? '申请中' : '无',
        ];
        $datalist[] = [
            'name' => '支付类型',
            'value' => $item['paytypestr'],
        ];
        $datalist[] = [
            'name' => '支付接口',
            'value' => $this->getPayapi($order['apitype']),
        ];
        $datalist[] = [
            'name' => '合作平台订单',
            'value' => $order['issever'] == 1 ? '是' : '否',
        ];
        if($order['ucarddis'] > 0){
            $datalist[] = [
                'name' => '会员优惠',
                'value' => '¥'.$order['ucarddis'],
            ];
        }
        if($order['carddis'] > 0){
            $datalist[] = [
                'name' => '卡券优惠',
                'value' => '¥'.$order['carddis'],
            ];
        }
        if(!empty($order['tradeno'])){
            $datalist[] = [
                'name' => '收款商户号',
                'value' => $order['mchid'],
            ];
        }


        $refundlog = [];
        $log = OrderRefundlog::where('oid',$item['id'])->get();
        if(!empty($log)){
            $log = $log->toArray();
            foreach ($log as $v) {
                $title = $order['title'];
                if(!empty($v['doid'])){
                    $dorder = OrderGoods::where('id',$v['doid'])->first();
                    $title = $dorder['title'] ?? '';
                }
                $statusstr = '失败';
                if($v['status'] == 1){
                    $statusstr = '成功';
                }elseif($v['status'] == 2){
                    $statusstr = '处理中';
                }
                $refundlog[] = [
                    'id' => $v['id'],
                    'showtime' => $v['created_at'],
                    'fee' => $v['fee'],
                    'status' => $v['status'],
                    'title' => $title,
                    'statusstr' => $statusstr,
                ];
            }
        }

        $errorlog = [];
        $log = OrderLog::where('oid',$item['id'])->orderby('id','asc')->get();
        if(!empty($log)){
            $log = $log->toArray();
            foreach ($log as $v) {
                $errorlog[] = [
                    'id' => $v['id'],
                    'showtime' => $v['created_at'],
                    'msg' => $v['msg'],
                ];
            }
        }

        $shopinfo = $this->shopServer->showShopInfo($uniacid,$order['shopid']);

        $addressinfo = [];
        if($order['taketype'] == $this->orderParams->express){
            $addressinfo = $item['address'];
        }else{
            $addressinfo = [
                'name' => $order['name'] ?? '',
                'tel' => $order['tel'] ?? '',
            ];
        }

        $custominfo = [];
        if($order['type'] == 9){
            $designinfo = CustomDesign::where('uniacid',$uniacid)->where('oid',$order['id'])->first();
            if(!empty($designinfo['id'])){
                $info = $this->customServer->get($uniacid,$designinfo['customid']);
                $custominfo = [
                    'id' => $designinfo['id'],
                    'name' => $info['name'] ?? '无',
                    'image' => !empty($designinfo['image']) ? Util::tomedia($uniacid,$designinfo['image']) : '',
                ];
            }
        }

        $info = [
            'id' => $order['id'],
            'orderid' => $order['orderid'],
            'status' => $order['status'],
            'user' => [
                'id' => $order['uid'],
                'nickname' => $item['usernick'],
                'headimg' => $item['headimg'],
            ],
            'info' => $item,
            'shopinfo' => $shopinfo,
            'goodslist' => $item['goodslist'],
            'hxcode' => $item['hxcode'],
            'express' => $item['express'],
            'after' => $item['after'],
            'address' => $addressinfo,
            'datalist' => $datalist,
            'refundlog' => $refundlog,
            'errorlog' => $errorlog,
            'custominfo' => $custominfo,
        ];

        return $info;
    }


    /**
     * 订单详情数据
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'orderid','key' =>1, 'rule' => 'required','message'=>'订单id不正确'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:orderbyorderid:#{orderid}",ttl:360000)]
    public function getByOrderid(string|int $uniacid, string|int $orderid)
    {
        $order = Order::where('uniacid',$uniacid)->where('orderid',$orderid)->first();
        if(empty($order['id'])){
            StatusCode::ERR('订单不存在');
        }
        return $order->toArray();
    }



    /**
     * 删除订单缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:orderbyorderid:#{orderid}")]
    public function deleteOrderidCache($uniacid,$orderid)
    {
    }

    /**
     * 订单详情数据
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'id','key' =>1, 'rule' => 'required','message'=>'订单id不正确'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:orderbyid:#{id}",ttl:360000)]
    public function getById(string|int $uniacid, string|int $id)
    {
        $order = Order::where('uniacid',$uniacid)->where('id',$id)->first();
        if(empty($order['id'])){
            StatusCode::ERR('订单不存在');
        }
        return $order->toArray();
    }


    /**
     * 删除订单缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:orderbyid:#{id}")]
    public function deleteidCache($uniacid,$id)
    {
    }


    /**
     * 删除订单缓存
     */
    public function deleteCache(string|int $uniacid, string|int $id)
    {
        $info = $this->getById($uniacid,$id);
        $this->deleteidCache($uniacid,$info['id']);
        $this->deleteOrderidCache($uniacid,$info['orderid']);
    }





}