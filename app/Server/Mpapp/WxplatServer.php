<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;
use Psr\Container\ContainerInterface;

use App\Server\Mpapp\WxappServer;
use App\Common\Util;
use App\Common\StatusCode;

use App\Model\Mp\MpApp;
use App\Model\Mp\MpSet;
use App\Model\Mp\MpCommit;

class WxplatServer extends AbsMpappServer{

    #[Inject]
    protected ContainerInterface $container;


    public function getWxappserver(){
        return $this->container->get(WxappServer::class);
    }




    /**
     * 构建授权链接
     * type 2小程序 1公众号 5视频号
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
	public function createAuthUrl($uniacid,$type=2){
        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }
        $appid = $set['wxappappid'];
        $code = $this->createPreauthcode();

        $this->setAuthcode($uniacid,$code,$type);

        $redirect = $this->util->webUrl('/authsuccess');
        $url = 'https://mp.weixin.qq.com/cgi-bin/componentloginpage?component_appid='
        .$appid.'&pre_auth_code='.$code.'&redirect_uri='. urlencode($redirect) .'&auth_type='.$type;
        return $url;
    }

    

	public function setAuthcode($uniacid,$code,$type){
        $key = md5($code);
        $cache = [
            'uniacid' => $uniacid,
            'code' => $code,
            'type' => $type,
        ];
        $this->util->setCache(0,$key,$cache,600);
        return true;
    }


	public function getAuthcode($key){
        $cache = $this->util->getCache(0,$key);
        return !empty($cache) ? $cache : [];
    }


    /**
     * 获取预授权码
     */
	public function createPreauthcode(){
		$token = self::getcomponenttoken();
		
		$api = 'https://api.weixin.qq.com/cgi-bin/component/api_create_preauthcode?component_access_token='.$token['token'];
        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }
		$data = array(
			'component_appid' => $set['wxappappid'],
		);
		$res = $this->util->httpPost($api,['json'=>1,'data'=>$data]);

        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode']) ) {
            statusCode::ERR($response['errmsg']);
        }

        $codelist = explode('@@@', $response['pre_auth_code']);
        if(empty($codelist[1])){
            statusCode::ERR('code获取失败');
        }
        return $codelist[1];

	}

    /**
     * 获取小程序模板库内模板
     */
    public function getTemplatelist(){
        $token = $this->getcomponenttoken();
		$api = 'https://api.weixin.qq.com/wxa/gettemplatelist?access_token='.$token['token'];
        $data = [
            'template_type' => 0,
        ];
		$res = $this->util->httpGet($api,['isjson'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }
        return !empty($response['template_list']) ? $response['template_list'] : [];
    }


    /**
     * 获取小程序草稿箱列表
     */
    public function getTemplatedRaft(){
        $token = $this->getcomponenttoken();
		$api = 'https://api.weixin.qq.com/wxa/gettemplatedraftlist?access_token='.$token['token'];
        $data = [];
		$res = $this->util->httpGet($api,['isjson'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }
        return !empty($response['draft_list']) ? $response['draft_list'] : [];
    }


    /**
     * 将草稿箱添加到模板库
     */
    public function addToTemplate($id){
        $token = $this->getcomponenttoken();
		$api = 'https://api.weixin.qq.com/wxa/addtotemplate?access_token='.$token['token'];
        $data = [
            'draft_id' => $id,
            'template_type' => 0,
        ];
		$res = $this->util->httpPost($api,['isjson'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }
        return true;
    }

    /**
     * 应用token，type1公众号，2小程序
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:mpapptoken:#{type}",ttl:7100)]
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'type','key' =>1, 'rule' => 'in:1,2,5','message'=>'类型不正确'],
    ])]
	public function getauthorizer_token($uniacid,$type){
		$token = self::getcomponenttoken();

        $set = $this->settingServer->getSettings(0,'siteplat');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }
        $info = $this->getAppinfo($uniacid,$type);
        if(empty($info['refreshtoken']) || empty($info['status'])){
            statusCode::ERR('小程序未授权');
        }
		$retoken = $info['refreshtoken'];

		$api = 'https://api.weixin.qq.com/cgi-bin/component/api_authorizer_token?component_access_token='.$token['token'];
		$data = array(
			'component_appid' => $set['wxappappid'],
			'authorizer_appid' => $info['appid'],
			'authorizer_refresh_token' => $retoken,
		);

        $res = $this->util->httpPost($api,['data'=>$data,'isjson'=>1]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }

        $this->delMpapptoken($uniacid,$type);

        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode']) ) {
            statusCode::ERR($response['errmsg']);
        }else{
            $authorizer_refresh_token = explode('@@@', $response['authorizer_refresh_token']);
            Mpapp::where('id',$info['id'])->update(['refreshtoken'=>$authorizer_refresh_token[1]]);
            return $response['authorizer_access_token'];
        }
	}


    /**
     * 清理token缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:wxapptoken:#{type}")]
    public function delMpapptoken($uniacid,$type){
    }


    /**
     * 获取第三方平台token
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "wxplatetoken",ttl:7100)]
	public function getcomponenttoken(){

        $api = 'https://api.weixin.qq.com/cgi-bin/component/api_component_token';

        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }
        if(empty($set['wxappsecret'])){
            statusCode::ERR('未设置第三方secret');
        }
        $ticket = $this->settingServer->getSet(0,'wxopenticket');
        if(empty($ticket['wxticket'])){
            statusCode::ERR('无ticket');
        }
        $data = array(
            'component_appid' => $set['wxappappid'],
            'component_appsecret' => $set['wxappsecret'],
            'component_verify_ticket' => $ticket['wxticket'],
        );
        
        $res = $this->util->httpPost($api,['data'=>$data,'isjson'=>1]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode']) ) {
            statusCode::ERR($response['errmsg']);
        }
		return [
            'token'=>$response['component_access_token'],
        ];
	}

    
    /**
     * 获取应用信息
     */
	public function getMpappinfo($appid){
		$token = $this->getcomponenttoken();
		
        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }
		$api = 'https://api.weixin.qq.com/cgi-bin/component/api_get_authorizer_info?access_token='.$token['token'];
		$data = [
			'component_appid' => $set['wxappappid'],
			'authorizer_appid' => $appid,
        ];
		$res = $this->util->httpPost($api,['json'=>1,'data'=>$data]);

        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode']) ) {
            statusCode::ERR($response['errmsg']);
        }
		return $response;
	}

    
    /**
     * 应用授权信息
     */
	public function getMpAuthinfo($code){
		$token = $this->getcomponenttoken();
		
        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxappappid'])){
            statusCode::ERR('未设置第三方appid');
        }
		$api = 'https://api.weixin.qq.com/cgi-bin/component/api_query_auth?component_access_token='.$token['token'];
		$data = [
			'component_appid' => $set['wxappappid'],
			'authorization_code' => $code,
        ];
		$res = $this->util->httpPost($api,['json'=>1,'data'=>$data]);

        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode']) ) {
            statusCode::ERR($response['errmsg']);
        }

		return str_replace('refreshtoken@@@','',$response['authorization_info']['authorizer_refresh_token']);
	}


    /**
     * 更新授权状态
     */
    public function updateAuth($arr){
        if(empty($arr['PreAuthCode'])){
            statusCode::ERR('precode错误');
        }
        $key = md5($arr['PreAuthCode']);
		$cache = $this->getAuthcode($key);
        if(empty($cache['uniacid'])){
            statusCode::ERR('未查询到应用参数');
        }
        $type = $cache['type'];

		$wxinfo = $this->getMpappinfo($arr['AuthorizerAppid']);

        $authorizer_refresh_token = $this->getMpAuthinfo(str_replace('queryauthcode@@@','',$arr['AuthorizationCode']));
      
        $indata = [
            'appid' => $arr['AuthorizerAppid'],
            'name' => $wxinfo['authorizer_info']['nick_name'],
            'headimg' => $wxinfo['authorizer_info']['head_img'],
            'qrcode' => $wxinfo['authorizer_info']['qrcode_url'],
            'refreshtoken' => $authorizer_refresh_token ?? '',
            'status' => 1,
        ];
        $isset = Mpapp::where('uniacid',$cache['uniacid'])->where('type',$type)->first();
        if(empty($isset)){
            $indata['uniacid'] = $cache['uniacid'];
            $indata['type'] = $type;
            Mpapp::insert($indata);
        }else{
            Mpapp::where('id',$isset['id'])->update($indata);
        }
        // 清理小程序token缓存
        $this->delMpapptoken($cache['uniacid'],$type);
        $this->delcache($cache['uniacid'],$type);
        if($type == 2){
            $this->getWxappserver()->delLastauditCache($cache['uniacid']);
        }
        return true;
    }

    


    /**
     * 保存开放平台ticket
     */
    public function saveOpenticket($ticket){
        if(empty($ticket)){
            statusCode::ERR('ticket错误');
        }
		$ComponentVerifyTicket = explode('@@@', $ticket);
		$data = array(
			'wxticket' => $ComponentVerifyTicket[1] ? $ComponentVerifyTicket[1] : '',
		);
		$this->settingServer->saveSet(0,$data, 'wxopenticket');
        
        return 'Success';
    }





    public function checkSign($msgsign,$encrypt,$timestamp,$nonce){

        if(empty($msgsign) || empty($encrypt) || empty($timestamp) || empty($nonce)){
            statusCode::ERR('签名不正确');
        }

        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxapptoken'])){
            statusCode::ERR('token不正确');
        }

        $params = [$set['wxapptoken'], $timestamp,$nonce,$encrypt];
        sort($params, SORT_STRING);
        $str = implode('', $params);
        $sign = sha1($str);
        if($sign != $msgsign){
            statusCode::ERR('签名不正确');
        }
        return true;
    }


	public function decryptMsg($Encrypt) {
        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxapptoken'])){
            statusCode::ERR('token不正确');
        }

		$encodingaeskey = $set['wxappkey'];
		$appid = $set['wxappappid'];
		$key = base64_decode($encodingaeskey . '=');

		if(strlen($encodingaeskey) != 43) {
			return array('status'=>false,'res'=>'解密key错误');
		}
		//$packet = Util::xml2array($postData);	
		
		$ded = base64_decode($Encrypt);
		$iv = substr($key, 0, 16);
		$decrypted = openssl_decrypt($ded, 'AES-256-CBC', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);
		
		$pad = ord(substr($decrypted, -1));
		if ($pad < 1 || $pad > 32) {
			$pad = 0;
		}
		$result = substr($decrypted, 0, (strlen($decrypted) - $pad));
		if (strlen($result) < 16) {
            statusCode::ERR('数据异常');
		}
		$content = substr($result, 16, strlen($result));
		$len_list = unpack("N", substr($content, 0, 4));
		$xml_len = $len_list[1];
		$xml_content = substr($content, 4, $xml_len);
		$from_appid = substr($content, $xml_len + 4);
		if ($from_appid != $appid) {
            statusCode::ERR('appid不匹配');
		}
		$data = Util::xml2array($xml_content);
        return $data;
	}

}