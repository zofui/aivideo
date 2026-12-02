<?php

declare(strict_types = 1);

namespace App\Server\Order;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Contract\ContainerInterface;

use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Settings\SettingServer;
use App\Server\User\UcardServer;
use App\Server\Pay\Wxpay;
use App\Server\Pay\Alipay;
use App\Server\Pay\WxSeverpay;
use App\Server\Pay\Sxfpay;
use App\Server\Order\PaySuccessServer;

use App\Server\Order\OrderParamsServer;
use App\Server\Order\OrderServer;

use App\Model\Order\Order;
use App\Model\Order\OrderQuetime;
use Hyperf\DbConnection\Db;

class PayServer
{

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected Wxpay $wxpay;

    #[Inject()]
    protected Alipay $alipay;

    #[Inject()]
    protected WxSeverpay $wxSeverpay;

    #[Inject()]
    protected Sxfpay $sxfpay;

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected PaySuccessServer $paySuccessServer;

    #[Inject]
    protected ContainerInterface $container;

    #[Inject()]
    protected OrderParamsServer $orderParams;

    public function getOrderServer(){
        return $this->container->get(OrderServer::class);
    }

    /**
     * 获取支付参数
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用ID不正确'],
    ])]
    public function getPayrequest(string|int $uniacid, array $data): array
    {
        try{
            $rs = Db::transaction(function() use($uniacid,$data){

                $payset = $this->settingServer->getSettings(0,'payset');
                if(empty($payset['paytype'])){
                    StatusCode::ERR('支付功能暂时关闭中');
                }
              
                if($data['platform'] != 'pc' && empty($user['id']) && empty($user['openid'])){
                    StatusCode::ERR('无用户数据');
                }
                if(empty($data['platform'] || !in_array($data['platform'],['web','wxh5','h5','app','mp-weixin','mp-alipay','mp-toutiao','pc']))){
                    StatusCode::ERR('无平台数据');
                }
                if(empty($data['paytype']) || !in_array($data['paytype'],['wxpay','alipay','appleiap','umpay'])){
                    StatusCode::ERR('支付方式不正确');
                }
                if(empty($data['fee']) || $data['fee'] <= 0){
                    StatusCode::ERR('支付金额不正确');
                }
                if(empty($data['title'])){
                    StatusCode::ERR('订单名称不正确');
                }
                if(!empty($data['orderid'])){
                    $orderid = $data['orderid'];
                }else{
                    $orderid = $this->createOrderid($uniacid);
                }
                $title = $this->orderTitle($data['title']);
                
                $orderdata = [
                    'uniacid' => $uniacid,
                    'fee' => $data['fee'],
                    'title' => $title,
                    'orderid' => $orderid,
                    'type' => intval($data['ordertype']),
                    'params' => !empty($data['orderparams']) ? json_encode($data['orderparams']) : '',
                    'platform' => $data['platform'],
                ];
                if(!empty($data['name'])){
                    $orderdata['name'] = $data['name'];
                }
                if(!empty($data['tel'])){
                    if(!Util::checktel($data['tel'])){
                        StatusCode::ERR('电话号码格式不正确');
                    }
                    $orderdata['tel'] = $data['tel'];
                }
                if(!empty($data['ucarddis'])){
                    $orderdata['ucarddis'] = $data['ucarddis'];
                }
                if(!empty($data['carddis'])){
                    $orderdata['carddis'] = $data['carddis'];
                }
                if(!empty($data['expressfee'])){
                    $orderdata['expressfee'] = $data['expressfee'];
                }
                
                if(!empty($data['redirect_url'])){
                    $redirect_url = $data['redirect_url'];
                }else{
                    $redirect_url = $this->util->appH5Url($uniacid,'/pages/order/detail?id='.$orderid);
                }

                $payed = 0;
                $orderdata['apitype'] = 0;
                $orderdata['issever'] = 0;
                if(empty($orderdata['fee']) || $orderdata['fee'] <= 0){
                    $payed = 1;
                }elseif($data['paytype'] == 'wxpay'){
                    $orderdata['paytype'] = 0;
                    if($payset['iswxpay'] == 1){
                        StatusCode::ERR('微信支付功能已关闭');
                    }
                    // 官方接口
                    if($payset['paytype'] == 10){
                        $orderdata['apitype'] = 1;
                    // 随行付
                    }elseif($payset['paytype'] == 1){
                        $orderdata['apitype'] = 2;
                    }
                    
                }elseif($data['paytype'] == 'alipay'){
                    $orderdata['paytype'] = 1;
                    if($payset['isalipay'] == 1){
                        StatusCode::ERR('支付宝支付功能已关闭');
                    }

                    // 官方接口
                    if($payset['paytype'] == 10){
                        $orderdata['apitype'] = 3;
                    // 随行付
                    }elseif($payset['paytype'] == 1){
                        $orderdata['apitype'] = 4;
                    }
                }else{
                    StatusCode::ERR('支付方式不正确');
                }

                $rs = $this->requestPayApi($uniacid,$orderdata,$redirect_url);
                if(!empty($rs['mchid'])){
                    $orderdata['mchid'] = $rs['mchid'];
                }
                
                $id = Order::insertGetId($orderdata);
                if(!$id){
                    StatusCode::ERR('增加订单数据失败');
                }
                
                // 设置订单参数
                $siteset = $this->settingServer->getSettings(0,'siteset');
                $orderctime = !empty($siteset['orderctime']) ? $siteset['orderctime']*60 : 1800;
                $canceltime = date('Y-m-d H:i:s',time() + $orderctime);
                OrderQuetime::insert([
                    'uniacid' => $uniacid,
                    'oid' => $id,
                    'needcancel' => 1,
                    'canceltime' => $canceltime,
                ]);

                // 分销、返现等数据
                $fundslist = [];

            
                // 增加资金数据

                // 处理分销数据
        
                if($data['paytype'] == 'umpay' || $payed == 1){
                    if($payed == 1){
                        $rs = [];
                    }
                    $payparams = [
                        'orderid' => $orderdata['orderid'],
                        'fee' => $orderdata['fee'],
                        'trade_no' => '',
                    ];
                    $payres = $this->paySuccessServer->paySuccess($uniacid,$payparams);
                    if($payres['status']){
                        $rs['restype'] = 'payed';
                    }else{
                        StatusCode::ERR('支付失败');
                    }
                }

                return [
                    'data' => $rs,
                    'id' => $id,
                    'orderid' => $orderid,
                ];
            });
        }catch(\Exception $e){
            StatusCode::ERR($e->getMessage());
        }

        return [
            'oid' => $rs['id'],
            'orderid' => $rs['orderid'],
            'restype' => $rs['data']['restype'],
            'payparams' => $rs['data']['payparams'] ?? '',
            'url' => $rs['data']['url'] ?? '',
        ];
    }


    public function requestPayApi(int|string $uniacid,array $orderdata,string $redirect_url='')
    {
        if(!isset($orderdata['paytype'])){
            StatusCode::ERR('支付方式未设置');
        }
        if(!isset($orderdata['apitype'])){
            StatusCode::ERR('支付接口未设置');
        }
        if(empty($orderdata['platform'])){
            StatusCode::ERR('平台未设置');
        }
        if($orderdata['fee'] <= 0){
            StatusCode::ERR('支付金额不正确');
        }

        if(in_array($orderdata['apitype'],[1])){
            $rs = $this->getWxpayRequest($uniacid,$orderdata,$redirect_url);

        }elseif(in_array($orderdata['apitype'],[2,4])){
            $rs = $this->getSxfpayRequest($uniacid,$orderdata,$redirect_url);

        }elseif(in_array($orderdata['apitype'],[3])){
            $rs = $this->getAlipayRequest($uniacid,$orderdata,$redirect_url);
        }else{
            StatusCode::ERR('支付接口不正确');
        }
        return $rs;
    }

    /**
     * 处理普通微信支付
     */
    public function getWxpayRequest(int|string $uniacid,array $orderdata,string $redirect_url='')
    {
        $payset = $this->settingServer->getSettings(0,'payset');
        if($payset['iswxpay'] == 1){
            StatusCode::ERR('微信支付功能已关闭');
        }
        $platform = $orderdata['platform'];

        if($platform == 'mp-weixin'){
            
        }elseif($platform == 'wxh5'){
            
        }else{
            $appid = $payset['appid'];
        }

        if(empty($appid)){
            StatusCode::ERR('appid未设置');
        }
        if(empty($payset['mchid'])){
            StatusCode::ERR('商户号未设置');
        }
        $data = [
            'fee' => $orderdata['fee'],
            'title' => $orderdata['title'],
            'orderid' => $orderdata['orderid'],
            'appid' => $appid,
            'mchid' => $payset['mchid'],
            'redirect_url' => $redirect_url,
        ];
        if($platform == 'wxh5'){
            $data['openid'] = $user['gzhopenid'] ?? '';
            $rs = $this->wxpay->build_jsapipay($uniacid,$data);
            $rs['restype'] = 'jssdk';
        }elseif($platform == 'h5' || $platform == 'web'){
            $rs = $this->wxpay->build_wappay($uniacid,$data);
        }elseif($platform == 'pc'){
            $rs = $this->wxpay->build_pcpay($uniacid,$data);

        }elseif($platform == 'mp-weixin'){
            $data['openid'] = $user['wxopenid'] ?? '';
            $rs = $this->wxpay->build_jsapipay($uniacid,$data);
        }else{
            StatusCode::ERR('支付平台不正确');
        }
        return $rs;
    }



    /**
     * 处理支付宝支付
     */
    public function getAlipayRequest(int|string $uniacid,array $orderdata,string $redirect_url='')
    {
        $payset = $this->settingServer->getSettings(0,'payset');
        if($payset['isalipay'] == 1){
            StatusCode::ERR('支付宝支付功能已关闭');
        }
        if(empty($payset['aliappid'])){
            StatusCode::ERR('支付宝appid未设置');
        }
        if(empty($payset['alipri'])){
            StatusCode::ERR('支付宝私钥未设置');
        }
        if(empty($payset['alipub'])){
            StatusCode::ERR('支付宝公钥未设置');
        }
        $platform = $orderdata['platform'];
        
        $data = [
            'fee' => $orderdata['fee'],
            'title' => $orderdata['title'],
            'orderid' => $orderdata['orderid'],
            'aliappid' => $payset['aliappid'],
            'aliopneid' => $user['aliopneid'] ?? '',
            'alipri' => $payset['alipri'],
            'alipub' => $payset['alipub'],
            'return_url' => $redirect_url,
        ];
        if(in_array($platform,['h5','web'])){
            $rs = $this->alipay->build_wappay($uniacid,$data);
        }elseif($platform == 'pc'){
            if($payset['alipaytype'] == 1){
                $rs = $this->alipay->build_pcpay($uniacid,$data);
            }else{
                $rs = $this->alipay->build_wappay($uniacid,$data);
            }
        }elseif($platform == 'mp-alipay'){
            $rs = $this->alipay->build_jsapipay($uniacid,$data,'mp');
        }else{
            StatusCode::ERR('支付平台不正确');
        }
        return $rs;
    }
    
    

    
    /**
     * 随行付支付
     */
    public function getSxfpayRequest($uniacid,$orderdata,$redirect_url='')
    {
        $payset = $this->settingServer->getSettings(0,'payset');
        $platform = $orderdata['platform'];

        $appid = '';
        if($platform == 'mp-weixin'){
            /*$app = $this->wxappServer->getAppinfo($uniacid,$this->wxappServer->wxapp);
            if(empty($app['appid'])){
                StatusCode::ERR('小程序还未授权');
            }
            $appid = $app['appid'];*/
        }elseif($platform == 'wxh5'){
           /* $app = $this->wxgzhServer->getAppinfo($uniacid,$this->wxappServer->gzhapp);
            if(empty($app['appid'])){
                StatusCode::ERR('公众号还未授权');
            }
            $appid = $app['appid'];*/
        }

        $mchid = $payset['sxfmchid'] ?? '';
        if(empty($mchid)){
            StatusCode::ERR('还未设置随行付商户号');
        }

        $data = [
            'fee' => $orderdata['fee'],
            'title' => $orderdata['title'],
            'orderid' => $orderdata['orderid'],
            'mchid' => $mchid,
            'appid' => $appid,
            'paytype' => empty($orderdata['paytype']) || $orderdata['paytype'] == 'wxpay' ? 'WECHAT' : 'ALIPAY',
            'return_url' => $redirect_url,
        ];
        if($platform == 'wxh5'){
            $data['openid'] = $user['gzhopenid'] ?? '';
            $rs = $this->sxfpay->build_jsapipay($uniacid,$data,'wxh5');
            $rs['restype'] = 'jssdk';
            
        }elseif($platform == 'h5' || $platform == 'web'){
            if(!empty($orderdata['istest'])){
                $rs = $this->sxfpay->build_wappay($uniacid,$data);
            }else{
                StatusCode::ERR('网页端不可使用此支付方式');
            }
        }elseif($platform == 'mp-weixin'){
            $data['openid'] = $user['wxopenid'] ?? '';
            $rs = $this->sxfpay->build_jsapipay($uniacid,$data,'mp-weixin');
        }elseif($platform == 'mp-weixin'){
            $data['openid'] = $user['aliuserid'] ?? '';
            $rs = $this->sxfpay->build_jsapipay($uniacid,$data,'mp-alipay');
        }elseif($platform == 'pc'){
            $rs = $this->sxfpay->build_pcpay($uniacid,$data);
        }else{
            StatusCode::ERR('支付平台不正确');
        }
        return $rs;
    }


    /**
     * 支付方式列表
     */
    public function getPayment($uniacid,$platform,$uid=0,$type='',$id=0)
    {
        $payset = $this->settingServer->getSettings($uniacid,'payset');
        $list = [];
        if(empty($payset['iswxpay'])){
            $wxpay = [
                'id' => 'wxpay',
                'name' => '微信支付',
                'description' => '使用微信账户余额支付',
                'icon' => 'weixin-circle-fill',
                'available' => true,
                'bgclass' => 'pri-bg-success',
            ];
        }
        if(empty($payset['isalipay'])){
            $alipay = [
                'id' => 'alipay',
                'name' => '支付宝',
                'description' => '使用支付宝账户支付',
                'icon' => 'zhifubao-circle-fill',
                'available' => true,
                'bgclass' => 'pri-bg-error',
            ];
        }

        if(!in_array($platform,['mp-alipay'])){
            $list[] = $wxpay;
        }
        if(!in_array($platform,['mp-weixin','wxh5'])){
            $list[] = $alipay;
        }
        if(empty($list)){
            StatusCode::ERR('无有效的支付方式');
        }
        return $list;
    }



    /**
     * 生成订单编号
     */
    public function createOrderid(string|int $uniacid)
    {
		$time = date('ymdHis',time());
		$oid = $time.'W'.$uniacid.'W'.rand(11,99);

		$isset = Order::where('orderid',$oid)->first();
		if(empty($isset['id'])){
			return $oid;
		}else{
			return $this->createOrderId($uniacid);
		}
    }

    /**
     * 处理订单标题
     */
	public function orderTitle(string $otitle)
    {
		$title = mb_substr($otitle, 0, 40, 'UTF-8');
		$title = str_replace(['/','=','-','·','~','#',',','，','。','[',']','【','】',' ','"','“','”',"\r\n", "\r", "\n"], "", $title);	
		return $title;
	}
    



}