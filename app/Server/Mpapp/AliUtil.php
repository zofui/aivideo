<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;

use App\Common\Util;
use App\Common\StatusCode;

use App\Server\Settings\SettingServer;

class AliUtil {


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;

    /**
     * 请求支付宝接口
     */
	public function request($api,$data,$authtoken='',$multipart=false)
    {
        $set = $this->settingServer->getSettings(0,'siteplat');
        if(empty($set['aliappid'])){
            statusCode::ERR('未设置第三方appid');
        }
        $postdata = [
            'app_id' => $set['aliappid'],
            'method' => $api,
            'format' => 'JSON',
            'charset' => 'utf-8',
            'sign_type' => 'RSA2',
            'timestamp' => date('Y-m-d H:i:s',time()),
            'version' => '1.0',
            'format' => 'JSON',
        ];
        if($authtoken){
            $postdata['app_auth_token'] = $authtoken;
        }

        if($multipart){
            $signdata = $postdata;
            $odata = [];
            foreach($data as $k => $v){
                $signdata[$k] = $v;
                $odata[] = [
                    'name' => $k,
                    'contents' => $v,
                ];
            }
            $postdata['sign'] = $this->Sign($signdata);
            $url = 'https://openapi.alipay.com/gateway.do?' .http_build_query($postdata);

            $res = $this->util->httpPost($url,['ismuit'=>1,'data'=>$odata]);
        }else{
            if(!empty($data)){
                $postdata['biz_content'] = json_encode($data,JSON_UNESCAPED_UNICODE); 
            }
            $postdata['sign'] = $this->Sign($postdata);
            $url = 'https://openapi.alipay.com/gateway.do?' .http_build_query($postdata);  
            $res = $this->util->httpGet($url);
        }
		
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);      
        if(empty($response) || empty($response['sign']) ) {
            statusCode::ERR('请求支付宝接口异常');
        }
        return $response;
	}


    /**
     * 验签
     */
    public function checkSign($data){
        // 检查参数有效性
        if (empty($data) || empty($data['sign']) ){
            statusCode::ERR('待验签sign错误');
        }

		$newdata = [];
		foreach ($data as $k => $v) {
            if(in_array($k,['sign','sign_type'])){
                continue;
            }
			$newdata[$k] = urldecode($v);
		}

        // 对签名进行 Base64 解码
        $decodedSignature = base64_decode($data['sign']);
        if ($decodedSignature === false) {
            statusCode::ERR('待验签sign错误');
        }

        $set = $this->settingServer->getSettings(0,'siteplat'); 
        if(empty($set['certlist']['alipaypt']['public'])){
            statusCode::ERR('未设置公钥证书');
        }

		$key = "-----BEGIN PUBLIC KEY-----\n" .
			wordwrap($set['certlist']['alipaypt']['public'], 64, "\n", true) .
			"\n-----END PUBLIC KEY-----";

        // 加载公钥
        $pubKeyResource = openssl_pkey_get_public($key);
        if ($pubKeyResource === false) {
            statusCode::ERR('公钥证书无效');
        }
        $str = $this->getSignContent($newdata);	

        // 执行验签（使用 SHA256 哈希算法）
        $verifyResult = openssl_verify(
            $str,
            $decodedSignature,
            $pubKeyResource,
            OPENSSL_ALGO_SHA256 // 指定 RSA2 对应的哈希算法
        );

        if($verifyResult !== 1){
            statusCode::ERR('验签失败');
        }
        return true;
    }

	public function Sign($data)
    {
        $set = $this->settingServer->getSettings(0,'siteplat'); 
        if(empty($set['certlist']['alipaypt']['privary'])){
            statusCode::ERR('未设置私钥证书');
        }
        $string = $this->getSignContent($data);
		$res = "-----BEGIN RSA PRIVATE KEY-----\n" .
			wordwrap($set['certlist']['alipaypt']['privary'], 64, "\n", true) .
			"\n-----END RSA PRIVATE KEY-----";

		openssl_sign($string, $sign, $res,OPENSSL_ALGO_SHA256);
		if(!$sign){
			statusCode::ERR('签名失败');
		}
		$sign = base64_encode($sign);
		return $sign;
	}


	public function getSignContent($params) {
		ksort($params);
		$stringToBeSigned = "";
		$i = 0;
		foreach ($params as $k => $v) {
			if (false === $this->checkEmpty($v) && "@" != substr($v, 0, 1)) {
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

	protected function checkEmpty($value) {
		if (!isset($value))
			return true;
		if ($value === null)
			return true;
		if (trim($value) === "")
			return true;
		return false;
	}

    
    function checkVersion($version) {
        // 使用正则表达式匹配 x.y.z 格式
        // 其中 x、y、z 为一个或多个数字（0-9）
        $pattern = '/^\d+\.\d+\.\d+$/';
        // 执行匹配并返回结果
        return preg_match($pattern, $version) === 1;
    }

}