<?php
declare(strict_types = 1);

namespace App\Server\Pay;

use Hyperf\Di\Annotation\Inject;
use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Settings\SettingServer;
use App\Server\Order\PayServer;
use App\Server\Order\PaySuccessServer;
use App\Server\Order\OrderServer;

//use App\Model\App\Sxfapply;

use Psr\Container\ContainerInterface;

class Sxfpay {


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected PaySuccessServer $paySuccess;

    #[Inject]
    protected ContainerInterface $container;

    public function getPayServer(){
        return $this->container->get(PayServer::class);
    }
    public function getOrderServer(){
        return $this->container->get(OrderServer::class);
    }

    /**
     * 支付回调
     */
    public function notify($uniacid,$body): array
    {
        if(empty($body)){
            StatusCode::ERR('主体参数不正确');
        }
        $data = json_decode($body,true);
        if(empty($data) || !is_array($data)){
            StatusCode::ERR('主体参数不正确');
        }

        // 验签
        $this->signatureVerification($data);

        if($data['bizCode'] != '0000'){
            StatusCode::ERR('交易失败，失败码'.$data['bizMsg']);
        }
        $successdata = [
            'orderid' => $data['ordNo'],
            'trade_no' => $data['transactionId'],
            'fee' => $data['amt'],
            'status' => 'success',
            'body' => $data,
        ];
        $rs = $this->paySuccess->paySuccess($uniacid,$successdata);
        return [
            'status'=>true
        ];
    }

    /**
     * 退款回调
     */
    public function refundNotify($uniacid,$body): array
    {
        if(empty($body)){
            StatusCode::ERR('主体参数不正确');
        }
        $data = json_decode($body,true);
        if(empty($data) || !is_array($data)){
            StatusCode::ERR('主体参数不正确');
        }

        // 验签
        $this->signatureVerification($data);

        if($data['bizCode'] != '0000'){
            StatusCode::ERR('交易失败，失败码'.$data['bizMsg']);
        }
        if(empty($data['origOrdNo'])){
            StatusCode::ERR('订单数据不正确');
        }

        if(in_array($data['refund_status'],['SUCCESS','CLOSED','ABNORMAL'])){
            $status = in_array($data['refund_status'],['SUCCESS']) ? 'success' : 'fail';
            $this->getOrderServer()->dealRefundAnysc($uniacid,$data['origOrdNo'],$status);
        }

        return [
            'status'=>true
        ];
    }
    
    
    public function build_jsapipay($uniacid,$arr,$platform) : array
    {
		$api = 'https://openapi.tianquetech.com/order/jsapiScan';
        $payType = 'WECHAT';
        $payWay = '02';
        if($platform == 'mp-weixin'){
            $payType = 'WECHAT';
            $payWay = '03';
        }
        if($platform == 'mp-alipay'){
            $payType = 'ALIPAY';
            $payWay = '02';
        }
        $paypak = array(
            'mno' => $arr['mchid'],
            'amt' => $arr['fee'],
            'ordNo' => $arr['orderid'],
            'payType' => $payType,
            'payWay' => $payWay,
            'subject' => $arr['title'],
            'trmIp' => $this->util->getIp(),
            'subAppid' => $arr['appid'],
            'notifyUrl' => $this->getNotify_url($uniacid),
        );
        if(!empty($arr['openid'])){
            $paypak['userId'] = $arr['openid'];
        }
        $rs = $this->request($uniacid,$api,$paypak);
        if($platform == 'mp-alipay'){
            $restype = '';
            $params = [];
        }else{
            $restype = 'jsapi';
            $params = [
                'timeStamp' => $rs['payTimeStamp'],
                'nonceStr' => $rs['paynonceStr'],
                'package' => $rs['payPackage'],
                'signType' => $rs['paySignType'],
                'paySign' => $rs['paySign'],
                'appId' => $rs['payAppId'],
            ];
        }

        return [
            'restype' => $restype,
            'payparams' => $params,
            'mchid' => $arr['mchid'],
        ];
    }


    public function build_wappay($uniacid,$arr) : array
    {
		$api = 'https://openapi.tianquetech.com/order/jsapiScan';
        $paypak = array(
            'mno' => $arr['mchid'],
            'amt' => $arr['fee'],
            'ordNo' => $arr['orderid'],
            'payType' => 'YZF',
            'payWay' => '02',
            'subject' => $arr['title'],
            'trmIp' => $this->util->getIp(),
            'subAppid' => $arr['appid'],
            'notifyUrl' => $this->getNotify_url($uniacid),
        );
        if(!empty($arr['openid'])){
            $paypak['userId'] = $arr['openid'];
        }
        if(!empty($arr['return_url'])){
            $paypak['outFrontUrl'] = $arr['return_url'];
            $paypak['outFrontUrl'] = $arr['return_url'];
        }
        $rs = $this->request($uniacid,$api,$paypak);
        return [
            'restype' => 'url',
            'url' => $rs['redirectUrl'],
            'mchid' => $arr['mchid'],
        ];
    }


    public function build_pcpay($uniacid,$arr) : array
    {
		$api = 'https://openapi.tianquetech.com/order/activePlusScan';
        $paypak = array(
            'mno' => $arr['mchid'],
            'amt' => $arr['fee'],
            'ordNo' => $arr['orderid'],
            'payType' => $arr['paytype'],
            'subject' => $arr['title'],
            'trmIp' => $this->util->getIp(),
            'notifyUrl' => $this->getNotify_url($uniacid),
        );
        $rs = $this->request($uniacid,$api,$paypak);
        return [
            'restype' => 'qrcode',
            'url' => $rs['payUrl'],
            'mchid' => $arr['mchid'],
        ];
    }




    /**
     * 退款
     */
    public function refund($uniacid,$arr) : array
    {
		$api = 'https://openapi.tianquetech.com/order/refund';
        $paypak = array(
            'mno' => $arr['mchid'],
			'ordNo' => $arr['refundid'],
			'origOrderNo' => $arr['orderid'],
			'amt' => $arr['fee'],
            'notifyUrl' => $this->getNotify_refundurl($uniacid),
        );
        $sxforgid = $arr['sxforgid'] ?? '';
        $rs = $this->request($uniacid,$api,$paypak,$sxforgid);
        return $rs;
    }
    

    public function setconfig($uniacid,$mno='') : array
    {
		$api = 'https://openapi.tianquetech.com/merchant/weChatPaySet/addConf';

        $paypak = array(
            'mno' => $mno,
            'subMchId' => $subMchId,
            'type' => '03',
            'jsapiPath' => $v,
        );
        $this->request($uniacid,$api,$paypak);

        return [
            'message' => '已配置',
        ];
    }


    public function getConfig($uniacid,$mno='') : array
    {
		$api = 'https://openapi.tianquetech.com/merchant/weChatPaySet/queryConf';
        $info = $this->getInfo($uniacid,$mno);
        $subMchId = '';
        foreach ($info['repoInfo'] as $k => $v) {
            if($v['childNoType'] == 'WX'){
                $subMchId = $v['childNo'];
            }
        }
        $paypak = array(
            'mno' => $mno,
            'subMchId' => $subMchId,
        );
        $rs = $this->request($uniacid,$api,$paypak);
        $url = [];
        $appid = [];
        if(!empty($rs['jsapiPathList'])){
            foreach($rs['jsapiPathList'] as $v){
                $url[] = $v;
            }
        }
        if(!empty($rs['appConfigList'])){
            foreach($rs['appConfigList'] as $v){
                $appid[] = $v['subAppid'];
            }
        }
        if(empty($url) && empty($appid)){
            StatusCode::ERR('还未绑定任何数据');
        }
        return [
            'url' => $url,
            'appid' => $appid,
            'message' => '',
        ];
    }


    public function getInfo($uniacid,$mno='') : array
    {
		$api = 'https://openapi.tianquetech.com/merchant/merchantInfoQuery';
        $paypak = array(
            'mno' => $mno,
        );
        $rs = $this->request($uniacid,$api,$paypak);
        return $rs;
    }


    /**
     * 申请单列表
     */
    public function getApply(int $uniacid,array $data) : array
    {
        $query = Sxfapply::where('uniacid',$uniacid);
        if(!empty($data['shopid'])){
            $query->where('shopid', $data['shopid']);
        }
        if(isset($data['shopid']) && $data['shopid'] === 0){
            $query->where('shopid', 0);
        }
        if(!empty($data['id'])){
            $query->where('id', $data['id']);
        }
        
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {
                $shopname = '平台';
                $statusstr = '未提交';
                if($v['shopid'] > 0){
                    $shop = $this->getShopServer()->get($uniacid,$v['shopid']);
                    $shopname = $shop['name'] ?? '无';
                }
                $list[] = [
                    'id' => $v['id'],
                    'applyid' => $v['applyid'],
                    'msg' => $v['msg'],
                    'created_at' => $v['created_at'],
                    'shopname' => $shopname,
                    'statusstr' => $statusstr,
                    'url' => 'https://tech-csp.tianquetech.com/IncomeLinkPage?incomeId='.$v['applyid'],
                ];
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }

    
    public function dealApply(int $uniacid,$id,$shopid=0)
    {
        $info = Sxfapply::where('id',$id)->where('uniacid',$uniacid)->first();
        if($shopid > 0 && $info['shopid'] != $shopid){
            StatusCode::ERR('无权限处理');
        }

        Sxfapply::where('id',$id)->delete();
        return [
            'message' => '已删除',
        ];
    }

    /**
     * 审核单详情
     */
    public function getApplyinfo(int $uniacid,$id,$shopid=0) : array
    {
		$api = 'https://openapi.tianquetech.com/merchant/queryPageMerchantInfo';
        $info = Sxfapply::where('uniacid',$uniacid)->where('id',$id)->first();
        if(!empty($shopid) && $info['shopid'] != $shopid){
            StatusCode::ERR('无权限');
        }
		$paypak = array(
			'pageApplyId' => $info['applyid'],
		);
        $rs = $this->request($uniacid,$api,$paypak);
        if(empty($rs['pageApplyId'])){
            StatusCode::ERR($rs['bizMsg']);
        }
        $status = '入驻审核中';
        if($rs['taskStatus'] == 1){
            $status = '通过';
        }elseif($rs['taskStatus'] == 2){
            $status = '入驻驳回';
        }elseif($rs['taskStatus'] == 4){
            $status = '商户修改审核中';
        }elseif($rs['taskStatus'] == 5){
            $status = '商户修改通过';
        }elseif($rs['taskStatus'] == 6){
            $status = '商户修改驳回';
        }

        return [
            'msg' => $rs['suggestion'],
            'status' => $status,
            'message' => $status . '；'.$rs['suggestion'],
        ];
    }

    /**
     * 创建进件单
     */
    public function createApply(int $uniacid) : array
    {
		$api = 'https://openapi.tianquetech.com/merchant/createUrl';
		$paypak = array(
			'pageType' => '01',
			'incomeMode' => '03',
            //'incomeCallbackUrl' => $this->getNotify_incomurl($uniacid),
		);
        $rs = $this->request($uniacid,$api,$paypak);
        if(empty($rs['pageApplyId'])){
            StatusCode::ERR($rs['bizMsg']);
        }
        /*$indata = [
            'uniacid' => $uniacid,
            'applyid' => $rs['pageApplyId'],
            'shopid' => $shopid,
        ];
        Sxfapply::insert($indata);*/

        return [
            'qrcode' => $rs['incomeUrl'],
            'id' => $rs['pageApplyId'],
        ];
    }


    public function request(string|int $uniacid,string $api,array $data,string $orgid='')
    {
        if(empty($orgid)){
            $orgid = $this->getCid($uniacid);
        }
		if(empty($orgid)){
            StatusCode::ERR('未填写随行付机构编号');
		}
		$paydata = array(
			'timestamp' => date("Ymdhis"),
			'signType' => 'RSA',
			'version' => '1.0',
			'reqData' => $data,
			'reqId' => $this->util->generateRandomString(20),
			'orgId' => $orgid,
		);
		$paydata['sign'] = $this->getsign($paydata);
		$this_header = array(
            "Content-Type"=>"application/json",
		);
		$postdata = [
            'isjson' => true,
            'data' => $paydata,
        ];
        $res = $this->util->httpPost($api,$postdata,$this_header);var_dump($api,$postdata);
        if(empty($res['content'])){
            StatusCode::ERR('请求接口数据失败');
        }
        $content = json_decode($res['content'],true);
		if($content['code'] == '0000'){	
			if(empty($content['respData'])){
                StatusCode::ERR('处理失败，支付平台返回参数错误');
			}
            if($content['respData']['bizCode'] != '0000'){
                StatusCode::ERR($content['respData']['bizMsg']);
			}
			return $content['respData'];
		}else{
            StatusCode::ERR($content['msg']);
		}
    }


    /**
     * 机构编号
     */
    public function getCid($uniacid)
    {
        $siteset = $this->settingServer->getSettings(0,'payset');
        $sxforgid = $siteset['sxfcid'];
        return $sxforgid;
    }


    public function getsign($data)
    {
		$str = $this->getSignContent($data);	
     	$key = 'MIICdgIBADANBgkqhkiG9w0BAQEFAASCAmAwggJcAgEAAoGBALk+7Xvd0YbFaCOF
J5rQfEBOe2CR2aI/pQKhOGclrd8GgtJ0mnorbMlSBZTAhP5ewb1+qECWXOnbaOn2
fj4zuIqj+U3QtdokoC5hAG3WWxmuJ9Y2Q09KbJd9JOjL1hiN+QQU/10kJY5wdUGF
WI0eWcgk73JbCDpbk8MnSdMmmvU3AgMBAAECgYBYSLrCsSz1x2gBoaiF2j2VIjIf
jHMFpcJc9fvdALKUG1TGuwaSGdb/PUVmprfbSMqZpl7GZULDuysNccmpmFmmfD5U
t2zCf/KL0t8zt1eCls3p6tWblt72D8+BVQJFslUhU0f0Tzsj9/zOLpz0ZXL9uIyu
g/+u7oIbHUEk4khzAQJBAPV9/YKZxSJpZngfPSOY23updCAPxdYiBTHpJ2GLiz/o
FOy8BgWxlwyGrvFF9LtqzySL8JIuVA+1BxRaS/gEgwECQQDBLMfper8E706DuXY/
c3K4iEUsEaRCseUZYf+YtdPyv4kB1hx39yrdyNO8XE4Ekv345ebdQzLJen0MqMSd
MtA3AkEAzrYYETCJ3kACGIO1Z5P+vFIjhhvB6l0bIrvAfVKTHmy9sdlg+Mpg9hsy
k9bkDCwT4CI1n+GCxvcXzvt5nI2wAQJAGUN9Baj68G9HqmyH7XZwy3du7HuGKv7P
AonRfqxRAs9P4MCayom1vnm0T08XGPwMYQ/YKJnQO49caVptFE3/8wJAdj17AD7H
1JGEi4OYiIC6y0+wgculQPjAHcxi9E7uN95IwQAEFlY1K2w0xVa3OGS6KzLu8d9U
EzTvxrYmLkFZrA==';

        $key = "-----BEGIN RSA PRIVATE KEY-----\n" .
            wordwrap($key, 64, "\n", true) .
            "\n-----END RSA PRIVATE KEY-----";
       	openssl_sign($str, $sign, $key);
        $sign = base64_encode($sign);
        return $sign;
    }
    
    
    public function getSignContent($params)
    {
        ksort($params);
        $stringToBeSigned = "";
        foreach ($params as $k => $v) {
            $isarray = is_array($v);
            if ($isarray) {
                $stringToBeSigned .= "$k" . "=" . json_encode($v, 320) . "&";
            } else {
                $stringToBeSigned .= "$k" . "=" . "$v" . "&";
            }
        }
        unset ($k, $v);
        $stringToBeSigned = substr($stringToBeSigned, 0, strlen($stringToBeSigned) - 1);
        return $stringToBeSigned;
    }

    
    public function signatureVerification($data)
    {
        $newdata = $data;
        unset($newdata['sign']);      	
        $paramStr = self::getSignContent($newdata);

        $key = 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAjo1+KBcvwDSIo+nMYLeOJ19Ju4ii0xH66ZxFd869EWFWk/EJa3xIA2+4qGf/Ic7m7zi/NHuCnfUtUDmUdP0JfaZiYwn+1Ek7tYAOc1+1GxhzcexSJLyJlR2JLMfEM+rZooW4Ei7q3a8jdTWUNoak/bVPXnLEVLrbIguXABERQ0Ze0X9Fs0y/zkQFg8UjxUN88g2CRfMC6LldHm7UBo+d+WlpOYH7u0OTzoLLiP/04N1cfTgjjtqTBI7qkOGxYs6aBZHG1DJ6WdP+5w+ho91sBTVajsCxAaMoExWQM2ipf/1qGdsWmkZScPflBqg7m0olOD87ymAVP/3Tcbvi34bDfwIDAQAB';
        $res = self::format_secret_key($key, 'pub');
        $res = openssl_get_publickey($res);
        if(empty($res)){
            StatusCode::ERR('public证书不正确');
        }

        $signBase64 = base64_decode($data['sign']);
        $result = (bool)openssl_verify($paramStr, $signBase64, $res);
        if(empty($result)){
            StatusCode::ERR('验签失败');
        }
    }

    static function format_secret_key($secret_key, $type='pub'){
        $key = (wordwrap($secret_key, 64, "\n", true)) . "\n";
        // 添加pem格式头和尾
        if ($type == 'pub') {
            $pem_key = "-----BEGIN PUBLIC KEY-----\n" . $key . "-----END PUBLIC KEY-----\n";
        } else if ($type == 'pri') {
            $pem_key = "-----BEGIN RSA PRIVATE KEY-----\n" . $key . "-----END RSA PRIVATE KEY-----\n";
        }
        return $pem_key;
    }

    public function getNotify_incomurl($uniacid)
    {
        return $this->util->appApiUrl('/notify/sxfpay/incom/'.$uniacid);
    }
    
    public function getNotify_refundurl($uniacid)
    {
        return $this->util->appApiUrl('/notify/sxfpay/refund/'.$uniacid);
    }

    public function getNotify_url($uniacid)
    {
        return $this->util->appApiUrl('/notify/sxfpay/pay/'.$uniacid);
    }

}