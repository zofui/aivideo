<?php
declare(strict_types = 1);

namespace App\Server\Pay;

use Hyperf\Di\Annotation\Inject;
use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Settings\SettingServer;
use App\Server\Order\PaySuccessServer;

use Psr\Container\ContainerInterface;

class Alipay {


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected PaySuccessServer $paySuccessServer;

    #[Inject]
    protected ContainerInterface $container;



    /**
     * h5支付
     */
    public function build_wappay(int|string $uniacid,array $arr): array
    {

		$data = array();
		$data['app_id'] = $arr['aliappid'];
		$data['method'] = 'alipay.trade.wap.pay';
		$data['format'] = 'JSON';
		$data['charset'] = 'UTF-8';
		$data['sign_type'] = 'RSA2';

		$data['notify_url'] = $this->getNotify_url($uniacid);
		$data['timestamp'] = date('Y-m-d H:i:s',time());
		$data['version'] = '1.0';
        $data['return_url'] = $arr['return_url']; 
        $body = [
            'uniacid' => $uniacid,
        ];var_dump($data['notify_url']);
        $biz_content = [
            'body' => $body,
            'subject' => $arr['title'],
            'out_trade_no' => $arr['orderid'],
            'total_amount' => $arr['fee'],
            'quit_url' => $arr['return_url'],
            'product_code' => 'QUICK_WAP_PAY',
        ];
        $data['biz_content'] = json_encode($biz_content);
		$data['sign'] = self::generateSign( $data,$arr['alipri'] );
		if( empty($data['sign']) ){
            StatusCode::ERR('加密异常');
		}	
		$path = '';
		foreach ($data as $sysParamKey => $sysParamValue) {		
			$path .= "$sysParamKey=" . urlencode(self::characet($sysParamValue)) . "&";
		}
		$path = substr($path, 0, -1);	
		$requestUrl = "https://openapi.alipay.com/gateway.do?".$path;

		return [
			'url' => $requestUrl,
			'orderinfo' => $path,
            'restype' => 'url',
        ];
    }


    /**
     * 付款码支付
     */
    public function build_pcpay(int|string $uniacid,array $arr): array
    {

		$data = array();
		$data['app_id'] = $arr['aliappid'];
		$data['method'] = 'alipay.trade.precreate';
		$data['format'] = 'JSON';
		$data['charset'] = 'utf-8';
		$data['sign_type'] = 'RSA2';

		$data['notify_url'] = $this->getNotify_url($uniacid);
		$data['timestamp'] = date('Y-m-d H:i:s',time());
		$data['version'] = '1.0';
        
        $biz_content = [
            'out_trade_no' => $arr['orderid'],
            'total_amount' => $arr['fee'],
            'subject' => $arr['title'],
            'product_code' => 'QR_CODE_OFFLINE',
            'body' => $uniacid,
        ];
        $data['biz_content'] = json_encode($biz_content,JSON_UNESCAPED_UNICODE);
		$data['sign'] = self::generateSign( $data,$arr['alipri'] );
		if( empty($data['sign']) ){
            StatusCode::ERR('加密异常');
        }
		$path = '';
		foreach ($data as $sysParamKey => $sysParamValue) {		
			$path .= "$sysParamKey=" . urlencode(self::characet($sysParamValue)) . "&";
		}
		$path = substr($path, 0, -1);
		$requestUrl = "https://openapi.alipay.com/gateway.do?".$path;

        $res = $this->util->httpGet($requestUrl);
        if(empty($res['content'])){
            StatusCode::ERR('请求接口数据失败');
        }
        $content = json_decode($res['content'],true);
        $res = $content["alipay_trade_precreate_response"];

		if( empty($res['code']) || $res['code'] != '10000' ){
            StatusCode::ERR($res['sub_msg'].'，'.$res['msg']);
		}
        
        if(!empty($res['qr_code'])){
            $url = $res['qr_code'];
            return [
                'restype' => 'qrcode',
                'url' => $url,
                'aliappid' => $arr['aliappid'],
            ];
        }
		StatusCode::ERR('处理支付接口失败');
    }


    public function build_jsapipay($uniacid,$arr,$type): array
    {
        return [];
    }


	public function refund(int|string $uniacid,array $arr): array
	{
		$data = array();
		$data['app_id']    = $arr['aliappid'];
		$data['method']    = 'alipay.trade.refund';
		$data['format']    = 'JSON';
		$data['charset']   = 'utf-8';
		$data['sign_type'] = 'RSA2';
	
		$data['timestamp']  = date('Y-m-d H:i:s', time());
		$data['version']    = '1.0';
	
		$biz_content = [
			'out_trade_no' => $arr['orderid'],
			'refund_amount' => $arr['fee'],
		];
		// 可选：部分退款时带上退款请求号
		if (!empty($arr['refundid'])) {
			$biz_content['out_request_no'] = $arr['refundid'];
		}
	
		$data['biz_content'] = json_encode($biz_content, JSON_UNESCAPED_UNICODE);
		$data['sign'] = self::generateSign($data, $arr['alipri']);
		if (empty($data['sign'])) {
			StatusCode::ERR('加密异常');
		}
	
		// 拼装请求 URL（与 build_pcpay 完全一致）
		$path = '';
		foreach ($data as $sysParamKey => $sysParamValue) {
			$path .= "$sysParamKey=" . urlencode(self::characet($sysParamValue)) . "&";
		}
		$path = substr($path, 0, -1);
		$requestUrl = "https://openapi.alipay.com/gateway.do?" . $path;
	
		$res = $this->util->httpGet($requestUrl);
		if (empty($res['content'])) {
			StatusCode::ERR('请求接口数据失败');
		}
	
		$content = json_decode($res['content'], true);
		// 退款接口返回的节点名不同
		$res = $content['alipay_trade_refund_response'] ?? [];
	
		if (empty($res['code']) || $res['code'] != '10000') {
			StatusCode::ERR(($res['sub_msg'] ?? '') . '，' . ($res['msg'] ?? '退款失败'));
		}
	
		// 退款成功：code=10000 且 fund_change=Y 表示资金确实发生变动
		// fund_change=N 表示退款请求受理成功但资金未变动（如已退过/金额为0）
		if (($res['fund_change'] ?? '') !== 'Y') {
			// 视业务决定是否当失败处理；这里给出提示
			// StatusCode::ERR('退款未实际发生：' . ($res['msg'] ?? ''));
		}
	
		return [
			'restype'     => 'refund',
			'trade_no'    => $res['trade_no'] ?? '',        // 支付宝交易号
			'out_trade_no'=> $res['out_trade_no'] ?? $arr['orderid'],
			'refund_fee'  => $res['refund_fee'] ?? $arr['fee'],
			'fund_change' => $res['fund_change'] ?? 'N',
			'buyer_logon_id' => $res['buyer_logon_id'] ?? '',
			'gmt_refund_pay' => $res['gmt_refund_pay'] ?? '',
		];
	}


    /**
     * 处理回调
     */
    public function notify($uniacid,array $data)
    {
        
        if(empty($data['sign'])){
            StatusCode::ERR('sign格式不正确');
        }
        if(empty($data['out_trade_no'])){
            StatusCode::ERR('out_trade_no格式不正确');
        }

		// 退款的直接返回
		$isrefund = 0;
		if(!empty($data['refund_fee']) && !empty($data['gmt_refund'])){
			$isrefund = 1;
			return true;
		}
        
        $payset = $this->settingServer->getSettings(0,'payset');

        $signdata = $data;
        unset($signdata['sign'],$signdata['sign_type']);

        $sign = self::checkSign($signdata,$data['sign'],$payset['alipub']);
        if($sign !== 1){
            StatusCode::ERR('签名验证不正确');
        }
		
        if($data['trade_status'] == 'TRADE_SUCCESS'){
            $indata = [
                'orderid' => $data['out_trade_no'],
                'trade_no' => $data['trade_no'],
                'fee' => $data['buyer_pay_amount'],
                'status' => 'success',
                'body' => $data['body'],
            ];
            $this->paySuccessServer->paySuccess($uniacid,$indata);
        }
        return true;
    }


	public static function checkSign($data,$sign,$pubkey){
		$newdata = array();
		foreach ($data as $k => $v) {
			$newdata[$k] = urldecode($v);
		}
		$res = self::pre_sign($newdata,$sign,$pubkey);
		return $res;
	}


	static function pre_sign($data,$sign,$pubkey) {
		$key = "-----BEGIN PUBLIC KEY-----\n" .
			wordwrap($pubkey, 64, "\n", true) .
			"\n-----END PUBLIC KEY-----";
		if(!$key){
			return false;
		}
		$str = self::getSignContent($data);	
		$rs = openssl_verify($str,base64_decode($sign), $key,OPENSSL_ALGO_SHA256);
		return $rs;
	}

	static function generateSign($params,$prikey)
    {	
		return self::sign(self::getSignContent($params),$prikey);
	}

	static function characet($data, $targetCharset='utf-8')
    {
		if (!empty($data)) {
			$fileType = 'utf-8';
			if (strcasecmp($fileType, $targetCharset) != 0) {
				$data = mb_convert_encoding($data, $targetCharset, $fileType);
			}
		}
		return $data;
	}


	static function sign($data,$prikey)
    {
		$res = "-----BEGIN RSA PRIVATE KEY-----\n" .
			wordwrap($prikey, 64, "\n", true) .
			"\n-----END RSA PRIVATE KEY-----";
		if(!$res){
			return false;
		}
		openssl_sign($data, $sign, $res,OPENSSL_ALGO_SHA256);
		$sign = base64_encode($sign);
		return $sign;
	}


	static function getSignContent($params)
    {
		ksort($params);

		$stringToBeSigned = "";
		$i = 0;
		foreach ($params as $k => $v) {
			if (false === self::checkEmpty($v) && "@" != substr($v, 0, 1)) {
				if ($i == 0) {
					$stringToBeSigned .= "$k" . "=" . "$v";
				} else {
					$stringToBeSigned .= "&" . $k . "=" . "$v";
				}
				$i++;
			}
		}
		unset ($k, $v);	
		return $stringToBeSigned;
	}

	static function checkEmpty($value)
    {
		if (!isset($value))
			return true;
		if ($value === null)
			return true;
		if (trim($value) === "")
			return true;
		return false;
	}

    public function getNotify_url(int|string $uniacid)
    {
        return $this->util->appApiUrl('/notify/alipay/pay/'.$uniacid);
    }

    public function refundNotify_url(int|string $uniacid)
    {
        return $this->util->appApiUrl('/notify/alipay/refund/'.$uniacid);
    }

}