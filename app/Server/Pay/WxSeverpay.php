<?php
declare(strict_types = 1);

namespace App\Server\Pay;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

use App\Common\StatusCode;
use App\Server\Settings\SettingServer;
use App\Common\Util;
use App\Server\Order\PayServer;
use App\Server\Order\OrderServer;
use App\Server\Order\PaySuccessServer;
use App\Server\Pay\Wxutil;

use App\Model\App\Paycert;

class WxSeverpay {


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected PaySuccessServer $paySuccessServer;

    #[Inject()]
    protected Wxutil $wxutil;

    #[Inject]
    protected ContainerInterface $container;

    public function getPayServer(){
        return $this->container->get(PayServer::class);
    }

    public function getOrderServer(){
        return $this->container->get(OrderServer::class);
    }

    /**
     * @uniacid
     * @arr
     */
    public function build_wappay($uniacid,$arr) : array
    {
        if(empty($arr['sp_appid'])){
            StatusCode::ERR('无sp_appid参数');
        }
        if(empty($arr['sp_mchid'])){
            StatusCode::ERR('无sp_mchid参数');
        }
        if(empty($arr['mchid'])){
            StatusCode::ERR('无mchid参数');
        }
        if(empty($arr['serial'])){
            StatusCode::ERR('无serial参数');
        }
        if(empty($arr['privary'])){
            StatusCode::ERR('无privary证书参数');
        }

		$url ="https://api.mch.weixin.qq.com/v3/pay/partner/transactions/h5";
		$data = [];
		$data['sp_appid'] = $arr['sp_appid'];
        $data['sp_mchid'] = $arr['sp_mchid'];
        $data['sub_mchid'] = $arr['mchid'];
        $data['description'] = $arr['title'];
        $data['out_trade_no'] = $arr['orderid'];
        $data['attach'] = strval($uniacid);
		$data['notify_url'] = $this->getNotify_url($uniacid);
        $data['amount'] = [
            'total' => $arr['fee']*100,
            'currency' => 'CNY',
        ];
		$data['scene_info'] = [
            'payer_client_ip' => $this->util->getIp(),
            'h5_info' => [
                'type' => 'Wap',
            ],  
        ];
        $rs = $this->wxutil->request(
            $url,
            $arr['sp_mchid'],
            $arr['serial'],
            $arr['privary'],
            $data,
            'post'
        );
        if(!empty($rs['h5_url'])){
            $url = $rs['h5_url'];
            if(!empty($arr['redirect_url'])){
                $url .= '&redirect_url='. urlencode($arr['redirect_url']);
            }
            return [
                'url' => $url,
                'restype' => 'url',
                'mchid' => $arr['mchid'],
            ];
        }
		StatusCode::ERR('处理支付接口失败');
    }


    public function build_jsapipay($uniacid,$arr): array
    {
        if(empty($arr['sp_appid'])){
            StatusCode::ERR('无sp_appid参数');
        }
        if(empty($arr['sp_mchid'])){
            StatusCode::ERR('无sp_mchid参数');
        }
        if(empty($arr['mchid'])){
            StatusCode::ERR('无mchid参数');
        }
        if(empty($arr['serial'])){
            StatusCode::ERR('无serial参数');
        }
        if(empty($arr['privary'])){
            StatusCode::ERR('无privary证书参数');
        }
		$url ="https://api.mch.weixin.qq.com/v3/pay/partner/transactions/jsapi";
		$data = [];
		$data['sp_appid'] = $arr['sp_appid'];
        $data['sp_mchid'] = $arr['sp_mchid'];
        $data['sub_mchid'] = $arr['mchid'];
        $data['sub_appid'] =  $arr['appid'];

        $data['description'] = $arr['title'];
        $data['out_trade_no'] = $arr['orderid'];
        $data['attach'] = strval($uniacid);
		$data['notify_url'] = $this->getNotify_url($uniacid);
        $data['amount'] = [
            'total' => $arr['fee']*100,
            'currency' => 'CNY',
        ];
        if(empty($arr['openid'])){
            StatusCode::ERR('无openid参数');
        }
        $data['payer'] = ['sub_openid'=>$arr['openid']];

		$data['scene_info'] = [
            'payer_client_ip' => $this->util->getIp(),
        ];
        $rs = $this->wxutil->request(
            $url,
            $arr['sp_mchid'],
            $arr['serial'],
            $arr['privary'],
            $data,
            'post'
        );
        if(!empty($rs['prepay_id'])){
            $params = [
                'timeStamp' => strval(time()),
                'nonceStr' => $this->util->generateRandomString(32),
                'package' => 'prepay_id='.$rs['prepay_id'],
                'signType' => 'RSA',
                'appId' => $arr['appid'],
            ];  
            $params['paySign'] = $this->wxutil->createPaysign(
                $arr['appid'],
                $params['timeStamp'],
                $params['nonceStr'],
                $params['package'],
                $arr['privary']
            );
            return [
                'restype' => 'jsapi',
                'payparams' => $params,
                'mchid' => $arr['mchid'],
            ];
        }
		StatusCode::ERR('处理支付接口失败');
    }
    

    /**
     * 退款
     */
    public function refund($uniacid,$arr): array
    {
        if(empty($arr['sp_mchid'])){
            StatusCode::ERR('无sp_mchid参数');
        }
        if(empty($arr['mchid'])){
            StatusCode::ERR('无mchid参数');
        }
        if(empty($arr['serial'])){
            StatusCode::ERR('无serial参数');
        }
        if(empty($arr['privary'])){
            StatusCode::ERR('无privary证书参数');
        }
		$url ="https://api.mch.weixin.qq.com/v3/refund/domestic/refunds";
		$data = [];
        $data['sub_mchid'] = $arr['mchid'];
		$data['transaction_id'] = $arr['tradeno'];
        $data['out_trade_no'] = $arr['orderid'];
        $data['out_refund_no'] = $arr['refundid'];
        $data['amount'] = [
            'refund' => $arr['fee']*100,
            'total' => $arr['total']*100,
            'currency' => 'CNY',
        ];
		$data['notify_url'] = $this->refundNotify_url($uniacid);

        $rs = $this->wxutil->request(
            $url,
            $arr['sp_mchid'],
            $arr['serial'],
            $arr['privary'],
            $data,
            'post'
        );
        if(!empty($rs['refund_id'])){
            return $rs;
        }
		StatusCode::ERR('处理支付接口失败');
    }


    /**
     * 支付回调
     */
    public function notify($uniacid,$body,$headers): array
    {
        if(empty($body)){
            StatusCode::ERR('主体参数不正确');
        }
        if(empty($headers['Timestamp'])){
            StatusCode::ERR('Timestamp参数不正确');
        }
        if(empty($headers['Nonce'])){
            StatusCode::ERR('Nonce参数不正确');
        }
        if(empty($headers['Signature'])){
            StatusCode::ERR('Signature参数不正确');
        }
        if(empty($headers['Serial'])){
            StatusCode::ERR('Serial参数不正确');
        }
        $cert = Paycert::where('uniacid',$uniacid)->where('serial',$headers['Serial'])->first();
        if(empty($cert['public'])){
            StatusCode::ERR('还未设置验签证书');
        }
        if(empty($cert['aeskey'])){
            StatusCode::ERR('还未设置v3秘钥');
        }

        // 验签
        $this->wxutil->checkSign(
            $body,
            $headers['Signature'],
            $headers['Nonce'],
            $headers['Timestamp'],
            $cert['public']
        );

        // 解密数据
        $indata = json_decode($body,true);
        $bodydata = $this->wxutil->decryptToString(
            $indata['resource']['associated_data'],
            $indata['resource']['nonce'],
            $indata['resource']['ciphertext'],
            $cert['aeskey']
        );
        $bodydata = json_decode($bodydata,true);
        if(!is_array($bodydata) || empty($bodydata['out_trade_no'])){
            StatusCode::ERR('解密后的数据格式不正确');
        }

        if($bodydata['trade_state'] == 'SUCCESS'){
            $successdata = [
                'orderid' => $bodydata['out_trade_no'],
                'trade_no' => $bodydata['transaction_id'],
                'fee' => $bodydata['amount']['total']/100,
                'status' => 'success',
                'body' => $bodydata,
            ];
            $rs = $this->paySuccessServer->paySuccess($uniacid,$successdata);
        }
        return [
            'status'=>true
        ];
    }


    /**
     * 退款回调
     */
    public function notifyRefund($uniacid,$body,$headers): array
    {
        if(empty($body)){
            StatusCode::ERR('主体参数不正确');
        }
        if(empty($headers['Timestamp'])){
            StatusCode::ERR('Timestamp参数不正确');
        }
        if(empty($headers['Nonce'])){
            StatusCode::ERR('Nonce参数不正确');
        }
        if(empty($headers['Signature'])){
            StatusCode::ERR('Signature参数不正确');
        }
        if(empty($headers['Serial'])){
            StatusCode::ERR('Serial参数不正确');
        }
        $cert = Paycert::where('uniacid',$uniacid)->where('serial',$headers['Serial'])->first();
        if(empty($cert['public'])){
            StatusCode::ERR('还未设置验签证书');
        }
        if(empty($cert['aeskey'])){
            StatusCode::ERR('还未设置v3秘钥');
        }

        // 验签
        $this->wxutil->checkSign(
            $body,
            $headers['Signature'],
            $headers['Nonce'],
            $headers['Timestamp'],
            $cert['public']
        );

        // 解密数据
        $indata = json_decode($body,true);
        $bodydata = $this->wxutil->decryptToString(
            $indata['resource']['associated_data'],
            $indata['resource']['nonce'],
            $indata['resource']['ciphertext'],
            $cert['aeskey']
        );
        $bodydata = json_decode($bodydata,true);
        if(!is_array($bodydata) || empty($bodydata['out_refund_no'])){
            StatusCode::ERR('解密后的数据格式不正确');
        }
        
        if(in_array($bodydata['refund_status'],['SUCCESS','CLOSED','ABNORMAL'])){
            $status = in_array($bodydata['refund_status'],['SUCCESS']) ? 'success' : 'fail';
            $this->getOrderServer()->dealRefundAnysc($uniacid,$bodydata['out_refund_no'],$status);
        }
        
        return [
            'status'=>true
        ];
    }
    

    public function getNotify_url($uniacid)
    {
        return $this->util->appApiUrl('/notify/wxsppay/'.$uniacid);
    }

    public function refundNotify_url($uniacid)
    {
        return $this->util->appApiUrl('/notify/wxsprefund/'.$uniacid);
    }

}