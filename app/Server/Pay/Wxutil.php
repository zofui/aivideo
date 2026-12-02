<?php
declare(strict_types = 1);

namespace App\Server\Pay;

use Hyperf\Di\Annotation\Inject;

use App\Common\StatusCode;
use App\Common\Util;

class Wxutil {


    #[Inject()]
    protected Util $util;


    public function request($api,$mchid,$serial,$privary,$data,$ispost='post'): array
    {
		$time = time();
		$noncestr = $this->util->generateRandomString(32);
		$urlarr = parse_url($api);

		$sign = $this->getSign($data,$urlarr['path'],$noncestr,$time,$privary,$ispost == 'post' ? 'POST' : 'GET');
		$token = sprintf('mchid="%s",serial_no="%s",nonce_str="%s",timestamp="%d",signature="%s"',$mchid,$serial,$noncestr,$time,$sign);		 
        $header = [
			'Content-Type' => 'application/json',
			'Accept' => 'application/json',
			'User-Agent' => '*/*',
			'Authorization' => 'WECHATPAY2-SHA256-RSA2048 '.$token,
        ];
		$postdata = [
            'isjson' => true,
            'data' => $data,
        ];
        if($ispost == 'post'){
            $res = $this->util->httpPost($api,$postdata,$header);
        }else{
            $res = $this->util->httpGet($api,[],$header);
        }
        if(empty($res['content'])){
            StatusCode::ERR('请求接口数据失败');
        }
        $content = json_decode($res['content'],true);
		if( !empty($content['code']) || empty($res['status']) ){
            StatusCode::ERR($content['message']);
		}
        return $content;
    }
    

    
    /**
     * 前端调起支付签名
     */
	public static function createPaysign($appid,$timestamp,$noncestr,$prepayid,$privarycert){
        $signStr = sprintf(
            "%s\n%s\n%s\n%s\n",
            $appid,
            $timestamp,
            $noncestr,
            $prepayid
        );
        $privateKey = openssl_pkey_get_private($privarycert);
        if (!$privateKey) {
            StatusCode::ERR('私钥格式错误，请检查私钥内容');
        }
        openssl_sign($signStr, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
	}

    /**
     * api接口签名
     */
	public static function getSign($data,$url,$randstr,$time,$key,$post='POST'){
		$data = $data && !empty($data) ? json_encode($data) : '';
	    $str = $post."\n".$url."\n".$time."\n".$randstr."\n";
		$str .= $data."\n";
	    $key_c = openssl_get_privatekey($key);
	    $str = self::getSha256WithRSA($str,$key_c);
	    return $str;
	}

    /**
     * 回调验签
     */
	public static function checkSign($body,$Signature,$Nonce,$Timestamp,$pubkey){
		$signStr = $Timestamp . "\n" . $Nonce . "\n" . $body . "\n";
        $decodedSignature = base64_decode($Signature);
        if ($decodedSignature === false) {
            StatusCode::ERR('签名Base64解码失败');
        }
        $publicKey = openssl_pkey_get_public($pubkey);
        $verifyResult = openssl_verify(
            $signStr,
            $decodedSignature,
            $publicKey,
            OPENSSL_ALGO_SHA256 //使用 SHA256 with RSA
        );
	    if($verifyResult === 1){
            return true;
        }else{
            StatusCode::ERR('验签未通过');
        }
	}
    
    
	public function decryptToString($associatedData, $nonceStr, $ciphertext,$apikeyv3){
        $ciphertext = \base64_decode($ciphertext);
        if (strlen($ciphertext) <= 16) {
            StatusCode::ERR('解密数据长度不正确');
        }
        // ext-sodium (default installed on >= PHP 7.2)
        if (function_exists('\sodium_crypto_aead_aes256gcm_is_available') && \sodium_crypto_aead_aes256gcm_is_available()) {
            $data = \sodium_crypto_aead_aes256gcm_decrypt($ciphertext, $associatedData, $nonceStr, $apikeyv3);
            
        }
        // openssl (PHP >= 7.1 support AEAD)
        if (in_array('aes-256-gcm', \openssl_get_cipher_methods())) {
            $ctext = substr($ciphertext, 0, -16);
            $authTag = substr($ciphertext, -16);
            $data = \openssl_decrypt(
                $ctext, 'aes-256-gcm', 
                $apikeyv3,
                \OPENSSL_RAW_DATA, $nonceStr,
                $authTag, $associatedData
            );
        }
        if(empty($data)){
            StatusCode::ERR('数据解密失败');
        }
        return $data;
	}


	public static function getSha256WithRSA($content,$privateKey){
	    $binary_signature = "";
	    $algo = "sha256WithRSAEncryption";
	    openssl_sign($content, $binary_signature, $privateKey, $algo);
	    $sign = base64_encode($binary_signature);
	    return $sign;
	}

}