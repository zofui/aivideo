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


class Wxpay {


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

    public function build_wappay($uniacid,$arr) : array
    {
		$url ="https://api.mch.weixin.qq.com/v3/pay/transactions/h5";
		$data = [];
		$data['appid'] = $arr['appid'];
        $data['mchid'] = $arr['mchid'];
        $data['description'] = $arr['title'];
        $data['out_trade_no'] = $arr['orderid'];
        $data['attach'] = strval($uniacid);
		$data['notify_url'] = $this->getNotify_url($uniacid);
        $data['amount'] = [
            'total' => intval(bcmul((string)$arr['fee'], '100', 0)),
            'currency' => 'CNY',
        ];
		$data['scene_info'] = [
            'payer_client_ip' => $this->util->getIp(),
            'h5_info' => [
                'type' => 'Wap',
            ],  
        ];
        $cert = $this->getpayCert($uniacid);
        $rs = $this->wxutil->request(
            $url,
            $arr['mchid'],
            $cert['serial'],
            $cert['privary'],
            $data,
            'post'
        );
        if(!empty($rs['h5_url'])){
            $url = $rs['h5_url'];
            if(!empty($arr['redirect_url'])){
                $url .= '&redirect_url='. urlencode($arr['redirect_url']);
            }
            return [
                'restype' => 'url',
                'url' => $url,
                'mchid' => $arr['mchid'],
            ];
        }
		StatusCode::ERR('处理支付接口失败');
    }

    

    public function build_jsapipay($uniacid,$arr): array
    {
		$url ="https://api.mch.weixin.qq.com/v3/pay/transactions/jsapi";
		$data = [];
		$data['appid'] = $arr['appid'];
        $data['mchid'] = $arr['mchid'];
        $data['description'] = $arr['title'];
        $data['out_trade_no'] = $arr['orderid'];
        $data['attach'] = strval($uniacid);
		$data['notify_url'] = $this->getNotify_url($uniacid);
        $data['amount'] = [
            'total' => intval(bcmul((string)$arr['fee'], '100', 0)),
            'currency' => 'CNY',
        ];
        if(empty($arr['openid'])){
            StatusCode::ERR('无openid参数');
        }
        $data['payer'] = ['openid'=>$arr['openid']];

		$data['scene_info'] = [
            'payer_client_ip' => $this->util->getIp(),
        ];
        
        $cert = $this->getpayCert($uniacid);
        $rs = $this->wxutil->request(
            $url,
            $arr['mchid'],
            $cert['serial'],
            $cert['privary'],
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
                $cert['privary']
            );
            return [
                'restype' => 'jsapi',
                'payparams' => $params,
                'mchid' => $arr['mchid'],
            ];
        }
		StatusCode::ERR('处理支付接口失败');
    }
    
    
    public function build_pcpay($uniacid,$arr) : array
    {
		$url ="https://api.mch.weixin.qq.com/v3/pay/transactions/native";
		$data = [];
		$data['appid'] = $arr['appid'];
        $data['mchid'] = $arr['mchid'];
        $data['description'] = $arr['title'];
        $data['out_trade_no'] = $arr['orderid'];
        $data['attach'] = strval($uniacid);
		$data['notify_url'] = $this->getNotify_url($uniacid);
        $data['amount'] = [
            'total' => intval(bcmul((string)$arr['fee'], '100', 0)),
            'currency' => 'CNY',
        ];
		$data['scene_info'] = [
            'payer_client_ip' => $this->util->getIp(),
            'store_info' => [
                'id' => '0001',
            ],  
        ];
        
        $cert = $this->getpayCert($uniacid);
        $rs = $this->wxutil->request(
            $url,
            $arr['mchid'],
            $cert['serial'],
            $cert['privary'],
            $data,
            'post'
        );
        if(!empty($rs['code_url'])){
            $url = $rs['code_url'];
            return [
                'restype' => 'qrcode',
                'url' => $url,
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
		$url ="https://api.mch.weixin.qq.com/v3/refund/domestic/refunds";
		$data = [];
		$data['transaction_id'] = $arr['tradeno'];
        $data['out_trade_no'] = $arr['orderid'];
        $data['out_refund_no'] = $arr['refundid'];
        $data['amount'] = [
            'refund' => intval(bcmul((string)$arr['fee'], '100', 0)),
            'total' => intval(bcmul((string)$arr['total'], '100', 0)),
            'currency' => 'CNY',
        ];
		$data['notify_url'] = $this->refundNotify_url($uniacid);

        $cert = $this->getpayCert($uniacid);
        $rs = $this->wxutil->request(
            $url,
            $arr['mchid'],
            $cert['serial'],
            $cert['privary'],
            $data,
            'post'
        );
        if(!empty($rs['refund_id'])){
            return $rs;
        }
		StatusCode::ERR('处理支付接口失败');
    }

    
    /**
     * 下载平台证书
     */
    public function getCert($uniacid): array
    {
		$url ="https://api.mch.weixin.qq.com/v3/certificates";
        $payset = $this->settingServer->getSettings(0,'payset');
        if(empty($payset['mchid'])){
            StatusCode::ERR('还未设置微信普通商户号');
        }

        $cert = $this->getpayCert($uniacid);
        $rs = $this->wxutil->request(
            $url,
            $payset['mchid'],
            $cert['serial'],
            $cert['privary'],
            [],
            'get'
        );

        if(!empty($rs['data'])){
            $list = [];
            foreach($rs['data'] as $v){
                if(strtotime($v['expire_time']) < time()){
                    continue;
                }
                $rs = $this->wxutil->decryptToString(
                    $v['encrypt_certificate']['associated_data'],
                    $v['encrypt_certificate']['nonce'],
                    $v['encrypt_certificate']['ciphertext'],
                    $cert['aeskey']
                );
                $list[] = [
                    'serial' => $v['serial_no'],
                    'content' => $rs,
                ];
            }
            if(empty($list)){
                StatusCode::ERR('无可使用的平台证书');
            }
            return $list;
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
        $cert = $this->getpayCert($uniacid);

        // 验签
        $this->wxutil->checkSign(
            $body,
            $headers['Signature'],
            $headers['Nonce'],
            $headers['Timestamp'],
            $cert['yqpub'],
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
        $cert = $this->getpayCert($uniacid);
        // 验签
        $this->wxutil->checkSign(
            $body,
            $headers['Signature'],
            $headers['Nonce'],
            $headers['Timestamp'],
            $cert['public_n']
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


    public function getpayCert(int|string $uniacid){
        $payset = $this->settingServer->getSettings(0,'payset');
        if(empty($payset['serial']) || empty($payset['privary'])){
            StatusCode::ERR('还未设置微信普通商户号商户证书参数');
        }
        return [
            'aeskey' => $payset['aeskey'],
            'serial' => $payset['serial'],
            'privary' => $payset['privary'],
            'yqserial' => $payset['yqserial'],
            'yqpub' => $payset['yqpub'],
        ];
    }

    public function getNotify_url(int|string $uniacid)
    {
        return $this->util->appApiUrl('/notify/wxpay/pay/'.$uniacid);
    }

    public function refundNotify_url(int|string $uniacid)
    {
        return $this->util->appApiUrl('/notify/wxpay/refund/'.$uniacid);
    }

}