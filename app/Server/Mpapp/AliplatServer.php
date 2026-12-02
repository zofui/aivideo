<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;
use Psr\Container\ContainerInterface;

use App\Server\Mpapp\AbsMpappServer;
use App\Server\Site\AppsServer;
use App\Server\Settings\SettingServer;
use App\Server\Mpapp\AliappServer;
use App\Server\Mpapp\AliUtil;

use App\Common\Encoder;
use App\Common\Util;
use App\Common\StatusCode;

use App\Job\MpappJob;

use App\Model\Mpapp\Mpapp;
use App\Model\Site\Version;
use App\Model\Mpapp\Mpappcommit;

class AliplatServer extends AbsMpappServer{


    #[Inject()]
    protected MpappJob $mpappJob;

    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject]
    protected ContainerInterface $container;


    public function getAliappserver(){
        return $this->container->get(AliappServer::class);
    }




    /**
     * 构建授权链接
     * type 8支付宝小程序
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
	public function createAuthUrl($uniacid,$type=8){
        $set = $this->settingServer->getSettings(0,'siteplat');
        if(empty($set['aliappid'])){
            statusCode::ERR('未设置第三方appid');
        }
        $appid = $set['aliappid'];
        $redirect = $this->util->webUrl('/notify/aliauth/authed');

        $data = [
            'platformCode' => 'O',
            'taskType' => 'INTERFACE_AUTH',
            'agentOpParam' => [
                'isvAppId' => $appid,
                'appTypes' => ['TINYAPP'],
                'redirectUri' => $redirect,
                'state' => base64_encode(strval($uniacid)),
            ],
        ];

        $query = urlencode(json_encode($data));
        $url = 'https://b.alipay.com/page/message/tasksDetail?bizData='.$query;
        return $url;
    }

    
    /**
     * 授权完成
     * @param $uniacid
     * @param $appid
     * @param $authcode 
     */
	public function checkAuthed($uniacid,$appid,$authcode)
    {
        $app = $this->appsServer->getApps($uniacid);
        if(empty($app)){
            statusCode::ERR('应用不存在');
        }
        $data = [
            'grant_type' => 'authorization_code',
            'code' => $authcode,
        ];
        $rs = $this->aliUtil->request('alipay.open.auth.token.app',$data);

        if( empty($rs['alipay_open_auth_token_app_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_auth_token_app_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }

        $indata = [
            'appid' => $response['auth_app_id'],
            'qrcode' => 'alipays://platformapi/startapp?appId='.$response['auth_app_id'],
            'refreshtoken' => $response['app_refresh_token'] ?? '',
            'status' => 1,
            'type' => 8,
        ];
        $isset = Mpapp::where('uniacid',$uniacid)->where('type',8)->first();
        if(empty($isset['id'])){
            $indata['uniacid'] = $uniacid;
            $id = Mpapp::insertGetid($indata);
        }else{
            Mpapp::where('id',$isset['id'])->update($indata);
            $id = $isset['id'];
        }

        $info = $this->getAliappinfo($uniacid);
        $update = [
            'name' => $info['app_name'],
            'headimg' => $info['app_logo'],
        ];
        Mpapp::where('id',$id)->update($update);

        $this->delcache($uniacid,$this->aliapp);

        // 清理小程序token缓存
        $this->delAuthtoken($uniacid);

        return true;
    }



    /**
     * 清理token缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:aliauthtoken")]
    public function delAuthtoken($uniacid){
    }


    /**
     * 获取第三方平台token
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:aliauthtoken",ttl:72000)]
	public function getAuthtoken($uniacid){

        $info = $this->getAppinfo($uniacid,$this->aliapp);
        if(empty($info['id'])){
            statusCode::ERR('应用还未授权');
        }
        $data = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $info['refreshtoken'],
        ];
        $rs = $this->aliUtil->request('alipay.open.auth.token.app',$data);
        if( empty($rs['alipay_open_auth_token_app_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_auth_token_app_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }
        if( empty($response['app_refresh_token']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $updata = [
            'refreshtoken' => $response['app_refresh_token'],
        ];
        Mpapp::where('uniacid',$uniacid)->where('type',$this->aliapp)->update($updata);
		$this->delcache($uniacid,$this->aliapp);

        return $response['app_auth_token'];
	}

    
    /**
     * 获取小程序信息
     */
	public function getAliappinfo($uniacid){
		$token = $this->getAuthtoken($uniacid);

        $data = [];
        $rs = $this->aliUtil->request('alipay.open.mini.baseinfo.query',$data,$token);
        if( empty($rs['alipay_open_mini_baseinfo_query_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_baseinfo_query_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }
        return $response;
	}



}