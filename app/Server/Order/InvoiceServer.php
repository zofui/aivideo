<?php

declare(strict_types = 1);

namespace App\Server\Order;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Settings\SettingServer;
use App\Server\Order\OrderParamsServer;

use App\Model\Order\Order;
use App\Model\Order\Invoiceinfo;
use App\Model\Order\OrderInvoice;
use Hyperf\DbConnection\Db;

class InvoiceServer
{

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected OrderParamsServer $orderParamsServer;
    
    /**
     * 列表
     */
    public function List(int|string $uniacid,array $data) : array
    {
        $query = OrderInvoice::orderBy('id', 'desc');
        if(!empty($uniacid)){
            $query->where('uniacid', $uniacid);
        }else{
            $query->where('uniacid', 0);
        }
        if(!empty($data['shopid'])){
            $query->where('shopid', $data['shopid']);
        }
        if(!empty($data['uid'])){
            $query->where('uid', $data['uid']);
        }
        if(!empty($data['orderid'])){
            $order = Order::where('uniacid',$uniacid)->where('id',$data['orderid'])->select('id')->get();
            $idlist = [];
            if(!empty($order)){
                $orderlist = $order->toArray();
                foreach($orderlist as $v){
                    $idlist[] = $v['id'];
                }
            }
            $query->whereIn('id', $idlist);
        }
        if(!empty($data['status'])){
            if($data['status'] == 1){
                $query->where('status', 0);
            }
            if($data['status'] == 3){
                $query->where('status', 2);
            }
            if($data['status'] == 5){
                $query->where('status', 3);
            }
        }
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {
                $order = Order::where('id',$v['oid'])->first();

                $statusstr = '待开票';
                if($v['status'] == 1){
                    $statusstr = '已开票';
                }
                if($v['status'] == 2){
                    $statusstr = '已失败';
                }
                $url = '';
                if(!empty($v['url'])){
                    $url = $this->util->tomedia($v['uniacid'],$v['url']);
                }

                $list[] = [
                    'id' => $v['id'],
                    'name' => $v['name'],
                    'tel' => $v['tel'],
                    'no' => $v['no'],
                    'address' => $v['address'],
                    'wx' => $v['wx'],
                    'email' => $v['email'],
                    'bankname' => $v['bankname'],
                    'bankno' => $v['bankno'],
                    'status' => $v['status'],
                    'statusstr' => $statusstr,
                    'reason' => $v['reason'],
                    'url' => $url,
                    'orderid' => $order['orderid'] ?? '',
                    'fee' => $order['fee'] ?? '',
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
     * 当前应用已支付、可查看开票状态的充值订单
     */
    public function rechargeOrders(int|string $uniacid, array $data): array
    {
        $query = Order::where('uniacid', $uniacid)
            ->where('type', 1)
            ->where('unset', 0)
            ->whereIn('status', [
                $this->orderParamsServer->order_payed,
                $this->orderParamsServer->order_sended,
                $this->orderParamsServer->order_geted,
                $this->orderParamsServer->order_comed,
            ])
            ->orderByDesc('id');

        $keyword = trim((string)($data['orderid'] ?? ''));
        if($keyword !== ''){
            $query->where(function($subQuery) use($keyword): void {
                $subQuery->where('orderid', 'like', '%' . $keyword . '%')
                    ->orWhere('tradeno', 'like', '%' . $keyword . '%');
            });
        }

        $pagenum = max(1, intval($data['pagenum'] ?? 1));
        $pagesize = min(100, max(1, intval($data['pagesize'] ?? 10)));
        $rs = $query->paginate($pagesize, ['*'], 'page', $pagenum)->toArray();
        $orders = (array)($rs['data'] ?? []);
        $orderIds = array_map(
            static fn(array $order): int => intval($order['id']),
            $orders
        );
        $invoiceMap = [];
        if($orderIds !== []){
            $invoices = OrderInvoice::whereIn('oid', $orderIds)
                ->orderByDesc('id')
                ->get()
                ->toArray();
            foreach($invoices as $invoice){
                $oid = intval($invoice['oid'] ?? 0);
                if($oid > 0 && !isset($invoiceMap[$oid])){
                    $invoiceMap[$oid] = $invoice;
                }
            }
        }

        $list = [];
        foreach($orders as $order){
            $oid = intval($order['id']);
            $invoice = $invoiceMap[$oid] ?? null;
            $invoiceStatus = $invoice === null ? null : intval($invoice['status'] ?? 0);
            $invoiceStatusText = match ($invoiceStatus) {
                0 => '待开票',
                1 => '已开票',
                2 => '申请失败',
                default => '未申请',
            };
            $list[] = [
                'id' => $oid,
                'orderid' => (string)($order['orderid'] ?? ''),
                'fee' => (float)($order['fee'] ?? 0),
                'title' => (string)($order['title'] ?? '充值余额'),
                'paytypestr' => $this->orderParamsServer->getPaytype(
                    intval($order['paytype'] ?? 0)
                ),
                'showtime' => (string)($order['created_at'] ?? ''),
                'statusstr' => intval($order['status']) === $this->orderParamsServer->order_comed
                    ? '已完成'
                    : '已支付',
                'invoice_status' => $invoiceStatus,
                'invoice_statusstr' => $invoiceStatusText,
                'can_invoice' => $invoiceStatus === null || $invoiceStatus === 2 ? 1 : 0,
                'invoice_url' => !empty($invoice['url'])
                    ? $this->util->tomedia(intval($invoice['uniacid'] ?? 0), $invoice['url'])
                    : '',
                'invoice_reason' => (string)($invoice['reason'] ?? ''),
            ];
        }

        return [
            'list' => $list,
            'total' => intval($rs['total'] ?? 0),
        ];
    }

    
    #[Avalidate(rules:[
        ['name' => 'type','key' =>1, 'rule' => 'in:delete,down,up,update','message'=>'类型不正确'],
        ['name' => 'data','key' =>2, 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function deal($uniacid,$type,$data){

        $datalist = json_decode($data,true);
        if(empty($datalist) || !is_array($datalist)){
            StatusCode::ERR('无数据处理');
        }
        $data = [];
        foreach ($datalist as $v) {
            $data[] = intval($v);
        }

        $list = OrderInvoice::wherein('id',$data)->get()->toArray();
        if(empty($list)){
            StatusCode::ERR('无数据处理');
        }
        if($type == 'delete'){
            OrderInvoice::where('uniacid',$uniacid)->whereIn('id',$data)->delete();
        }
        return [
            'data' => [],
        ];
    }


    /**
     * 使用的开票信息
     */
    public function getInfo(string|int $uniacid, int $adminid, int|string $oid = 0, array|string $oids = [])
    {
        $oidList = $this->normalizeIds($oids);
        $fee = 0.0;
        $orderQuery = Order::where('uniacid', $uniacid);
        if($oidList !== []){
            $fee = (float)$orderQuery->whereIn('id', $oidList)->sum('fee');
        }elseif(intval($oid) > 0){
            $order = $orderQuery->where('id', intval($oid))->first();
            $fee = $order === null ? 0.0 : (float)$order['fee'];
        }

        $info = Invoiceinfo::where('adminid', $adminid)->first();
        if(!empty($info['id'])){
            return [
                'fee' => number_format($fee, 2, '.', ''),
                'name' => $info['name'],
                'no' => $info['no'],
                'tel' => $info['tel'],
                'address' => $info['address'],
                'wx' => $info['wx'],
                'email' => $info['email'],
                'bankname' => $info['bankname'],
                'bankno' => $info['bankno'],
            ];
        }else{
            return [
                'fee' => number_format($fee, 2, '.', ''),
                'name' => '',
                'no' => '',
                'tel' => '',
                'address' => '',
                'wx' => '',
                'email' => '',
                'bankname' => '',
                'bankno' => '',
            ];
        }
    }


    
    public function apply(
        string|int $uniacid,
        string|int $adminid,
        string|int $uid,
        string|int $oid,
        array|string $info,
        int $operatorAdminId = 0
    )
    {
        $info = $this->normalizeInvoiceInfo($info);
        $order = Order::where('id',$oid)->first();
        if(empty($order)){
            StatusCode::ERR('订单不存在');
        }
        if($order['status'] == $this->orderParamsServer->order_refunded){
            StatusCode::ERR('订单已退款，不可申请发票');
        }
        if($order['status'] == $this->orderParamsServer->order_waitpay){
            StatusCode::ERR('订单未支付，不可申请发票');
        }

        $isset = OrderInvoice::where('oid',$oid)->whereIn('status',[0,1])->first();
        if(!empty($isset['id'])){
            StatusCode::ERR('此订单已申请过发票了');
        }

        if(!empty($uniacid) && $order['uniacid'] != $uniacid){
            StatusCode::ERR('订单所属应用和当前使用的不匹配');
        }
        if(!empty($adminid) && $order['payaid'] != $adminid){
            StatusCode::ERR('你不可申请此订单');
        }
        if(!empty($uid) && $order['uid'] != $uid){
            StatusCode::ERR('你不可申请此订单');
        }
        if(empty($info['name'])){
            StatusCode::ERR('未填写公司名称');
        }
        if(empty($info['no'])){
            StatusCode::ERR('未填写纳税识别号');
        }
        if(empty($info['email'])){
            StatusCode::ERR('未填写邮箱');
        }

        $isset = OrderInvoice::where('oid',$oid)->first();

        $indata = [
            'uniacid' => $uniacid,
            'name' => $info['name'] ?? '',
            'no' => $info['no'] ?? '',
            'tel' => $info['tel'] ?? '',
            'address' => $info['address'] ?? '',
            'wx' => $info['wx'] ?? '',
            'email' => $info['email'] ?? '',
            'bankname' => $info['bankname'] ?? '',
            'bankno' => $info['bankno'] ?? '',
            'oid' => $oid,
            'status' => 0,
            'reason' => '',
        ];
        Db::transaction(function() use($isset, $indata, $operatorAdminId, $info): void {
            if(empty($isset['id'])){
                OrderInvoice::insert($indata);
            }else{
                OrderInvoice::where('id',$isset['id'])->update($indata);
            }
            $this->saveInvoiceInfo($operatorAdminId, $info);
        });

        return true;
    }

    /**
     * 批量申请充值订单发票
     */
    public function batchApply(
        string|int $uniacid,
        int $operatorAdminId,
        array|string $info,
        array|string $oids
    ): array
    {
        $oidList = $this->normalizeIds($oids);
        if($oidList === []){
            StatusCode::ERR('请选择要开票的充值订单');
        }
        $info = $this->normalizeInvoiceInfo($info);
        if(empty($info['name'])){
            StatusCode::ERR('未填写公司名称');
        }
        if(empty($info['no'])){
            StatusCode::ERR('未填写纳税识别号');
        }
        if(empty($info['email'])){
            StatusCode::ERR('未填写邮箱');
        }

        $orders = Order::where('uniacid', $uniacid)
            ->where('type', 1)
            ->where('unset', 0)
            ->whereIn('id', $oidList)
            ->whereIn('status', [
                $this->orderParamsServer->order_payed,
                $this->orderParamsServer->order_sended,
                $this->orderParamsServer->order_geted,
                $this->orderParamsServer->order_comed,
            ])
            ->get()
            ->keyBy('id');
        if($orders->isEmpty()){
            StatusCode::ERR('选中的订单不可申请发票');
        }

        $invoices = OrderInvoice::whereIn('oid', $oidList)
            ->get()
            ->keyBy('oid');
        $appliedCount = 0;
        $skippedCount = 0;
        $totalFee = 0.0;

        Db::transaction(function() use(
            $orders,
            $invoices,
            $uniacid,
            $info,
            $operatorAdminId,
            &$appliedCount,
            &$skippedCount,
            &$totalFee
        ): void {
            foreach($orders as $oid => $order){
                $invoice = $invoices->get($oid);
                $invoiceStatus = $invoice === null ? null : intval($invoice['status'] ?? 0);
                if(in_array($invoiceStatus, [0, 1], true)){
                    $skippedCount++;
                    continue;
                }
                $indata = [
                    'uniacid' => $uniacid,
                    'name' => $info['name'] ?? '',
                    'no' => $info['no'] ?? '',
                    'tel' => $info['tel'] ?? '',
                    'address' => $info['address'] ?? '',
                    'wx' => $info['wx'] ?? '',
                    'email' => $info['email'] ?? '',
                    'bankname' => $info['bankname'] ?? '',
                    'bankno' => $info['bankno'] ?? '',
                    'oid' => intval($oid),
                    'status' => 0,
                    'reason' => '',
                ];
                if($invoice === null){
                    OrderInvoice::insert($indata);
                }else{
                    OrderInvoice::where('id', $invoice['id'])->update($indata);
                }
                $appliedCount++;
                $totalFee += (float)($order['fee'] ?? 0);
            }
            $this->saveInvoiceInfo($operatorAdminId, $info);
        });

        if($appliedCount === 0){
            StatusCode::ERR('选中的订单均已申请发票');
        }

        return [
            'applied_count' => $appliedCount,
            'skipped_count' => $skippedCount,
            'total_fee' => round($totalFee, 2),
        ];
    }

    private function normalizeInvoiceInfo(array|string|null $info): array
    {
        if(is_string($info)){
            $info = json_decode($info, true);
        }
        return is_array($info) ? $info : [];
    }

    private function normalizeIds(array|string $ids): array
    {
        if(is_string($ids)){
            $ids = json_decode($ids, true);
        }
        if(!is_array($ids)){
            return [];
        }
        return array_values(array_unique(array_filter(array_map(
            static fn(mixed $id): int => intval($id),
            $ids
        ), static fn(int $id): bool => $id > 0)));
    }

    private function saveInvoiceInfo(int $adminid, array $info): void
    {
        if($adminid <= 0){
            return;
        }
        $indata = [
            'adminid' => $adminid,
            'name' => $info['name'] ?? '',
            'no' => $info['no'] ?? '',
            'tel' => $info['tel'] ?? '',
            'address' => $info['address'] ?? '',
            'wx' => $info['wx'] ?? '',
            'email' => $info['email'] ?? '',
            'bankname' => $info['bankname'] ?? '',
            'bankno' => $info['bankno'] ?? '',
        ];
        $isset = Invoiceinfo::where('adminid', $adminid)->first();
        if(empty($isset['id'])){
            Invoiceinfo::insert($indata);
        }else{
            Invoiceinfo::where('id', $isset['id'])->update($indata);
        }
    }


    public function back($uniacid,$adminid,$id,$reason)
    {
        $isset = OrderInvoice::where('id',$id)->first();
        if(empty($isset['id'])){
            StatusCode::ERR('数据不存在');
        }
        if(!empty($uniacid) && $isset['uniacid'] != $uniacid){
            StatusCode::ERR('你不可处理此订单');
        }
        OrderInvoice::where('id',$isset['id'])->update(['status'=>2,'reason'=>$reason]);
    }

    
    public function uploadinv($uniacid,$id,$url)
    {
        $isset = OrderInvoice::where('id',$id)->first();
        if(empty($isset['id'])){
            StatusCode::ERR('数据不存在');
        }
        if(!empty($uniacid) && $isset['uniacid'] != $uniacid){
            StatusCode::ERR('你不可处理此订单');
        }
        OrderInvoice::where('id',$isset['id'])->update(['status'=>1,'url'=>$url]);
    }

}
