<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\HttpServer\Contract\RequestInterface;

use App\Server\Mpapp\AbsMpappServer;
use App\Server\Settings\SettingServer;
use App\Server\Mpapp\WxplatServer;
use App\Common\Encoder;
use App\Common\Util;
use App\Common\StatusCode;

class WxgzhServer extends AbsMpappServer{

    #[Inject()]
    protected WxplatServer $wxplatServer;

    #[Inject]
    protected RequestInterface $request;



    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
	public function getTemplate($uniacid){
        $info = $this->getAppinfo($uniacid,$this->gzhapp);
        if(empty($info['id'])){
            statusCode::ERR('应用不存在');
        }
        $htmlPath = BASE_PATH.'/template/mobile/index.html';
        if (file_exists($htmlPath)) {
            $result = file_get_contents($htmlPath);
            return $result;
        }else{
            statusCode::ERR('TEMPLATE ERROR');
        }
    }
    

    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
	public function getJSConfig($uniacid){
        $info = $this->getAppinfo($uniacid,$this->gzhapp);
        if(empty($info['id'])){
            statusCode::ERR('应用不存在');
        }
        
		$jsapiTicket = $this->getJsApiTicket($uniacid);

		$nonceStr = $this->util->generateRandomString(16);
		$timestamp = time();
		$url = $this->util->appH5Url($uniacid);
		$string1 = "jsapi_ticket={$jsapiTicket}&noncestr={$nonceStr}&timestamp={$timestamp}&url={$url}";   
		$signature = sha1($string1);
		$config = [
			"appId"		=> $info['appid'],
			"nonceStr"	=> $nonceStr,
			"timestamp" => $timestamp,
			"signature" => $signature,
            'isdebug' => false,
        ];
		return $config;

    }



    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "jssdticket",ttl:7000)]
	public function getJsApiTicket($uniacid){
		
        $set = $this->settingServer->getSet(0,'siteset');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }
        $token = $this->wxplatServer->getauthorizer_token($uniacid,1);
        $api = "https://api.weixin.qq.com/cgi-bin/ticket/getticket?access_token={$token}&type=jsapi";
        
        $res = $this->util->httpGet($api);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode']) ) {
            statusCode::ERR($response['errmsg']);
        }  
        if(!empty($response['ticket'])){
            return $response['ticket'];
        }
        statusCode::ERR('获取ticket错误');
        
	}


    /**
     * 解码平台id
     */
    #[Avalidate(rules:[
        ['name' => 'platid','key' =>0, 'rule' => 'required','message'=>'平台编号不正确'],
    ])]
	public function checkPlatid($platid){
        
        $uniacid = $this->encoder->decode(strval($platid));
        if(empty($uniacid)){
            statusCode::ERR('应用id错误');
        }

        $info = $this->getAppinfo($uniacid,$this->gzhapp);
        if(empty($info['id'])){
            statusCode::ERR('应用不存在');
        }
        return $uniacid;
    }
    
    
    /**
     * 获取网页openid
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'code','key' =>1, 'rule' => 'required','message'=>'code不正确'],
        ['name' => 'appid','key' =>2, 'rule' => 'required','message'=>'appid不正确'],
    ])]
    public function getOpenid($uniacid,$code,$appid) {
        $info = $this->getAppinfo($uniacid,$this->gzhapp);
        if(empty($info['id'])){
            statusCode::ERR('应用不存在');
        }
        if($info['appid'] != $appid){
            statusCode::ERR('应用不匹配');
        }
        $set = $this->settingServer->getSet(0,'siteset');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }
        $component_access_token = $this->wxplatServer->getcomponenttoken();

        $api = 'https://api.weixin.qq.com/sns/oauth2/component/access_token?appid='.$appid.
            '&code='.$code.'&grant_type=authorization_code&component_appid='.$set['wxappappid'].
            '&component_access_token='.$component_access_token['token'];
        
        $res = $this->util->httpPost($api,['json'=>1,'data'=>[]]);

        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode']) ) {
            statusCode::ERR($response['errmsg']);
        }
        if(empty($response['openid'])){
            statusCode::ERR('获取openid失败');
        }
        return $response['openid'];
	}


    /**
     * 创建授权url
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function getAuthurl($uniacid) {
        $info = $this->getAppinfo($uniacid,$this->gzhapp);
        if(empty($info['id'])){
            statusCode::ERR('应用不存在');
        }
        $backurl = urlencode($this->util->appApiUrl('/appauth/gzhopenid'));

        $set = $this->settingServer->getSet(0,'siteset');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }

		return "https://open.weixin.qq.com/connect/oauth2/authorize?appid={$info['appid']}".
            "&redirect_uri={$backurl}&response_type=code&scope=snsapi_base".
            "&state={$uniacid}&component_appid={$set['wxappappid']}#wechat_redirect";
	}




}