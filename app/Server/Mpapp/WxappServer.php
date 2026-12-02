<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;

use App\Server\Mpapp\AbsMpappServer;
use App\Server\Settings\SettingServer;
use App\Server\Mpapp\WxplatServer;
use App\Common\Util;
use App\Common\StatusCode;

use App\Model\Mp\MpApp;
use App\Model\Mp\MpSet;
use App\Model\Mp\MpCommit;
use App\Model\Mp\MpTemp;

use App\Job\MpappJob;
use App\Model\Site\Version;

class WxappServer extends AbsMpappServer{

    #[Inject()]
    protected WxplatServer $wxplatServer;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected MpappJob $mpappJob;

    /**
     * 小程序授权流程：
     * 1.后端生成授权链接（createAuthUrl内缓存对应的uniacid和code）
     * 2.用户点击链接扫码授权
     * 3.授权完成会有authorized通知，在通知内使用PreAuthCode查询uniacid，更新信息
    */
    

    /**
     * 生成小程序链接
     * data格式
     * path
     * query
     * expire_interval 失效天数最长30
     */
    public function generateUrlLink($uniacid,$data){

        if(empty($data['path'])){
            statusCode::ERR('path不能为空');
        }
        if(empty($data['expire_interval']) || $data['expire_interval'] > 30 || $data['expire_interval'] < 1){
            statusCode::ERR('链接失效时间不正确');
        }

        $postdata = [
            'path' => $data['path'],
            'query' => $data['query'] ?? '',
            'expire_type' => 1,
            'expire_interval' => $data['expire_interval'],
        ];

        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/generate_urllink?access_token='.$token;
		$res = $this->util->httpPost($api,['isjson'=>1,'json'=>$postdata]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response)) {
            statusCode::ERR('接口数据异常');
        }elseif(!empty($response['errcode'])){
            statusCode::ERR($response['errmsg']);
        }
        if(empty($response['url_link'])){
            statusCode::ERR('生成链接失败');
        }
        return $response['url_link'];
    }


    /**
     * 解密手机号
     */
	public function decodeMobile($encrypt_data,$iv,$session_key){
        if(empty($encrypt_data)){
            statusCode::ERR('加密数据不正确');
        }
        if(empty($iv)){
            statusCode::ERR('iv数据不正确');
        }
        if(empty($session_key)){
            statusCode::ERR('session_key数据不正确');
        } 
        $aesKey = base64_decode( $session_key );
        $aesIV = base64_decode($iv);
        $aesCipher = base64_decode($encrypt_data);
        $result = openssl_decrypt( $aesCipher, "AES-128-CBC", $aesKey, 1, $aesIV);
        if( empty( $result ) ) {
            statusCode::ERR('解密失败');
        }
        $dataObj = json_decode( $result,true );
        if( empty( $dataObj ) || empty($dataObj['phoneNumber']) ) {
            statusCode::ERR('获取手机失败');
        }
        return $dataObj['phoneNumber'];
    }



    /**
     * 获取openid
     */
	public function getOpenid($uniacid,$code){
		if (empty($code)) {
			statusCode::ERR('code错误');
		}
		$token = $this->wxplatServer->getcomponenttoken();

		$account = $this->getAppinfo($uniacid,$this->wxapp);
        if(empty($account['appid'])){
            statusCode::ERR('小程序还未授权');
        }
        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxappappid'])){
            statusCode::ERR('开放平台appid未设置');
        }
		$api = "https://api.weixin.qq.com/sns/component/jscode2session?appid={$account['appid']}&component_access_token={$token['token']}&js_code={$code}&grant_type=authorization_code&component_appid=".$set['wxappappid'];
		
		$res = $this->util->httpGet($api);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response)) {
            statusCode::ERR('接口数据异常');
        }elseif(!empty($response['errcode'])){
            statusCode::ERR($response['errmsg']);
        }elseif(empty($response['session_key'])){
            statusCode::ERR('session_key 错误');
        }
        return $response;
    }



    /**
     * 发布上线
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function subToonline($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/release?access_token='.$token;
        $data = [];
		$res = $this->util->httpPost($api,['isbody'=>1,'body'=>'{}']);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response)) {
            statusCode::ERR('接口数据异常');
        }elseif(!empty($response['errcode'])){
            statusCode::ERR($response['errmsg']);
        }
        return true;
    }

    /**
     * 体验二维码
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function getViewqrcode($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/get_qrcode?access_token='.$token;
        $data = [];
		$res = $this->util->httpGet($api,['isjson'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(!empty($response) && is_array($response)){
            statusCode::ERR($response['errmsg']);
        }elseif(!empty($res['content'])){
            return 'data:png;base64,'. base64_encode($res['content']);
        }else{
            statusCode::ERR('无体验码数据');
        }
    }



    /**
     * 撤销审核
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function cancelVerify($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/undocodeaudit?access_token='.$token;
        
		$res = $this->util->httpGet($api,['isjson'=>1,'data'=>'']);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response)) {
            statusCode::ERR('接口数据异常');
        }elseif(!empty($response['errcode'])){
            statusCode::ERR($response['errmsg']);
        }
        $this->delLastauditCache($uniacid);
        return true;
    }
     

    /**
     * 清理最新审核版缓存
     */
    #[Avalidate(rules:[
        ['name' => 'appid','key' =>0, 'rule' => 'required','message'=>'appid不正确'],
    ])]
    public function auditSuccess($appid){
        $all = MpApp::where('appid',$appid)->get();
        if(!empty($all)){
            $list = $all->toArray();
            foreach($list as $v){
                $this->delLastauditCache($v['uniacid']);
            }
        }
        // 发通知给管理员
    }


    /**
     * 检查是否可提交审核
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function checkPrivacy($uniacid){
        $appinfo = $this->getAppinfo($uniacid,$this->wxapp);
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/security/get_code_privacy_info?access_token='.$token;
        
		$res = $this->util->httpGet($api,['isjson'=>1,'data'=>'']);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response)) {
            statusCode::ERR('接口数据异常');
        }elseif(!empty($response['errcode'])){
            statusCode::ERR($response['errmsg']);
        }
        $reason = '';
        $status = 1;
        if(!empty($response['without_auth_list'])){
            $without_auth_list = implode(',',$response['without_auth_list']);
            $reason .= '没权限的隐私接口：'.$without_auth_list.'；';
            $status = 2;
        }
        if(!empty($response['without_conf_list'])){
            $without_conf_list = implode(',',$response['without_conf_list']);
            $reason .= '没配置的隐私接口：'.$without_conf_list.'；';
            $status = 2;
        }

        $indata = [
            'status' => $status,
            'reason' => $reason,
        ];
        MpCommit::where('uniacid',$uniacid)->where('appid',$appinfo['appid'])
            ->where('type',$this->wxapp)->update($indata);
        return true;
    }


    /**
     * 使用模板
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function commitTemplate($uniacid,$info){
        if(!is_array($info)){
            $info = json_decode($info,true);
        }
        if(!isset($info['id'])){
            statusCode::ERR('模板id不正确');
        }
        if(empty($info['version'])){
            statusCode::ERR('未填写版本号');
        }
        if(empty($info['desc'])){
            statusCode::ERR('未填写备注内容');
        }
        $set = $this->settingServer->getSet(0,'siteplat');
        if(empty($set['wxappsite'])){
            statusCode::ERR('未设置接口域名');
        }

        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/commit?access_token='.$token;
        $appinfo = $this->getAppinfo($uniacid,$this->wxapp);
        $ext_json = [
            'extEnable' => true,
            'extAppid' => $appinfo['appid'],
            /*'requiredPrivateInfos' => [
                'onLocationChange'
            ],*/
            'ext' => [
                'appId' => $appinfo['appid'],
                'uniacid' => $uniacid,
                'httpapi' => $set['wxappsite'],
                'wsapi' => $set['wxappsite'],
                'version' => $info['version'],
            ]
        ];
        $data = [
            'template_id' => $info['id'],
            'user_version' => $info['version'],
            'user_desc' => $info['desc'],
            'ext_json' => json_encode($ext_json),
        ];
        $jsondata = json_encode($data,JSON_UNESCAPED_UNICODE);
		$res = $this->util->httpPost($api,['isbody'=>1,'body'=>$jsondata]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }

        $indata = [
            'uniacid' => $uniacid,
            'appid' => $appinfo['appid'],
            'version' => $info['version'],
            'desc' => $info['desc'],
            'status' => 0,
            'reason' => '',
            'subtime' => date('Y-m-d H:i:s',time()),
            'type' => $this->wxapp,
        ];
        $isset = MpCommit::where('uniacid',$uniacid)->where('appid',$appinfo['appid'])
            ->where('type',$this->wxapp)->first();
        if(empty($isset['id'])){
            MpCommit::insert($indata);
        }else{
            MpCommit::where('id',$isset['id'])->update($indata);
        }

        // 异步120秒后执行检测
        $this->mpappJob->checkSubwxapp($uniacid);

        return true;
    }


    public function clearCommit($uniacid){
        MpCommit::where('uniacid',$uniacid)->where('type',$this->wxapp)->delete();
    }


    /**
     * 提交代码审核
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function commitVersion($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/submit_audit?access_token='.$token;
		$res = $this->util->httpPost($api,['isbody'=>1,'body'=>'{}']);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            $errmsg = $response['errmsg'];
            if($response['errcode'] == 85008){
                $errmsg = '当前小程序没有已经审核通过的类目，请添加类目成功后重试';
            }elseif($response['errcode'] == 85009){
                $errmsg = '已经有正在审核的版本';
            }elseif($response['errcode'] == 86002){
                $errmsg = '小程序还未设置昵称、头像、简介。请先设置完后再重新提交';
            }elseif($response['errcode'] == 85085){
                $errmsg = '小程序提审数量已达本月上限';
            }elseif($response['errcode'] == 85086){
                $errmsg = '提交代码审核之前需提前上传代码';
            }elseif($response['errcode'] == 9402202){
                $errmsg = '请勿频繁提交，待上一次操作完成后再提交';
            }
            statusCode::ERR($errmsg);
        }
        $this->delLastauditCache($uniacid);

        return true;
    }


    /**
     * 线上版本
     */
    public function getOnlineVersion($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/getversioninfo?access_token='.$token;
		$res = $this->util->httpPost($api,['isbody'=>1,'body'=>'{}']);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }
        $online = [];
        if(!empty($response['release_info'])){
            $online = [
                'version' => $response['release_info']['release_version'],
                'desc' => $response['release_info']['release_desc'],
                'showtime' => date('Y-m-d H:i:s',$response['release_info']['release_time']),
                'statusstr' => '已上线',
                'iscanback' => 1,
            ];
        }

        $expinfo = [];
        if(!empty($response['exp_info'])){
            $expinfo = [
                'version' => $response['exp_info']['exp_version'],
                'desc' => $response['exp_info']['exp_desc'],
                'showtime' => date('Y-m-d H:i:s',$response['exp_info']['exp_time']),
            ];
        }
        $info = [
            'online' => $online,
            'expinfo' => $expinfo,
        ];
        return $info;
    }



    /**
     * 获取版本列表
     */
    //#[Cacheable(prefix: CACHE_PREFIX_KEY,value: "wxappversion",ttl:30)]
    public function getVersionlist($uniacid){
        $appinfo = $this->getAppinfo($uniacid,$this->wxapp);
        $list = [];
        $rs = $this->getOnlineVersion($uniacid);

        if(!empty($rs['online'])){
            $list[] = $rs['online'];
        }
        $verify = $this->getLatestAudit($uniacid);

        if(!empty($verify)){
            $list[] = $verify;
        }
        // 开发版
        $version = MpCommit::where('uniacid',$uniacid)->where('appid',$appinfo['appid'])
            ->where('type',$this->wxapp)->first();
        if(!empty($version)){
            $statusstr = '检测中';
            $iscanv = 0;
            if($version['status'] == 1){
                $statusstr = '可使用';
                $iscanv = 1;
            }
            if($version['status'] == 2){
                $statusstr = '不可使用';
            }

            $list[] = [
                'version' => $version['version'],
                'desc' => $version['desc'],
                'showtime' => $version['subtime'],
                'statusstr' => $statusstr,
                'iscanv' => $iscanv,
                'iscandel' => 1,
                'reason' => $version['reason'],
            ];
        }
        return $list;
    }

    /**
     * 清理缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "wxappversion")]
    public function delVersionlistCache(){}



    /**
     * 接口的最新的审核的版本状态
     * 上线版、审核版、开发板、体验版、
     */
    public function getLatestAudit($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/get_latest_auditstatus?access_token='.$token;
        $data = [];
		$res = $this->util->httpGet($api,['isjson'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        
        if(!empty($response['user_version'])){
            $iscanpub = 0;
            $iscancel = 0;
            $isqrcode = 1;
            $statusstr = '审核通过';
            if($response['status'] == 1){
                $statusstr = '审核被拒绝';
            }
            if($response['status'] == 2){
                $statusstr = '审核中';
                $iscancel = 1;
            }
            if($response['status'] == 3){
                $statusstr = '已撤回';
            }
            if($response['status'] == 4){
                $statusstr = '审核延后';
            }
            if(empty($response['status'])){
                $iscanpub = 1;
            }
            
            $info = [
                'status' => $response['status'] ?? 0,
                'statusstr' => $statusstr,
                'reason' => $response['reason'] ?? '',
                'version' => $response['user_version'] ?? '',
                'desc' => $response['user_desc'] ?? '',
                'iscanpub' => $iscanpub,
                'iscancel' => $iscancel,
                'isqrcode' => $isqrcode,
                'isqr' => $isqrcode,
                'showtime' => !empty($response['submit_audit_time']) ? date('Y-m-d H:i:s',$response['submit_audit_time']) : '',
            ];
        }else{
            $info = [];
        }
        return $info;
    }


    /**
     * 清理缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "wxapplastaudit:#{uniacid}")]
    public function delLastauditCache($uniacid){}





    /**
     * 获取服务器域名
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function getDomain($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/get_effective_domain?access_token='.$token;
		$res = $this->util->httpPost($api,['isbody'=>1,'body'=>'{}']);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }

        $siteset = $this->settingServer->getSet(0,'siteplat');

        if(!empty($response['third_domain']['requestdomain'])){
            $list = $response['third_domain']['requestdomain'];
        }else{
            $list = [];
        }
        $needlist = [];
        if(!empty($siteset['wxappsite'])){
            $listin = explode(';',$siteset['wxappsite']);
            foreach ($listin as $v) {
                if(empty($v)){
                    continue;
                }
                $needlist[] = $v;
            }
        }
        if(!empty($siteset['oss']['aliurl'])){
            $needlist[] = $siteset['oss']['aliurl'];
        }
        if(!empty($siteset['oss']['qiniuurl'])){
            $needlist[] = $siteset['oss']['qiniuurl'];
        }
        if(!empty($siteset['oss']['tenurl'])){
            $needlist[] = $siteset['oss']['tenurl'];
        }

        return [
            'list' => $list,
            'needlist' => $needlist,
        ];
    }

    /**
     * 设置服务器域名
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function setDomain($uniacid,$list){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/modify_domain?access_token='.$token;

        $requestdomain = [];
        $wsrequestdomain = [];
        if(!empty($list)){
            $slist = explode(';',$list);
            foreach($slist as $v){
                if(empty($v)){
                    continue;
                }
                $item = str_replace('https://','',$v);
                $requestdomain[] = $v;
                $wsrequestdomain[] = 'wss://'.$item;
            }
        }
        if(empty($requestdomain)){
            statusCode::ERR('还未设置域名');
        }

        $data = [
            'action' => 'set',
            'requestdomain' => $requestdomain,
            'wsrequestdomain' => $wsrequestdomain,
            'uploaddomain' => $requestdomain,
            'downloaddomain' => $requestdomain,
        ];
		$res = $this->util->httpPost($api,['isjson'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            $errmsg = $response['errmsg'];
            if($response['errcode'] == 85301){
               $errmsg = '存在 “不符合域名规则的域名”导致无修改';
            }elseif($response['errcode'] == 85301){
                $errmsg = '请确认小程序已经添加了域名或该域名是否没有在第三方平台添加';
            }
            statusCode::ERR($errmsg);
        }
        $info = $this->getAppinfo($uniacid,$this->wxapp);

        if($response['errmsg'] == 'ok'){
            $this->saveMpappSet($uniacid,$info['appid'],'request',3);
        }
        return true;
    }
    
    
    /**
     * 获取业务域名
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function getWebDomain($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/get_effective_webviewdomain?access_token='.$token;
		$res = $this->util->httpPost($api,['isbody'=>1,'body'=>'{}']);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }
        if(!empty($response['third_webviewdomain'])){
            $list = $response['third_webviewdomain'];
        }else{
            $list = [];
        }

        $siteset = $this->settingServer->getSet(0,'siteplat');

        $needlist = [];
        if(!empty($siteset['wxappsite'])){
            $listin = explode(';',$siteset['wxappsite']);
            foreach ($listin as $v) {
                if(empty($v)){
                    continue;
                }
                $needlist[] = $v;
            }
        }

        return [
            'list' => $list,
            'needlist' => $needlist,
        ];
    }

    /**
     * 设置业务域名
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function setWebDomain($uniacid,$list){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/setwebviewdomain?access_token='.$token;

        $requestdomain = [];
        if(!empty($list)){
            $slist = explode(';',$list);
            foreach($slist as $v){
                if(empty($v)){
                    continue;
                }
                $requestdomain[] = $v;
            }
        }
        if(empty($requestdomain)){
            statusCode::ERR('还未设置域名');
        }
        $data = [
            'action' => 'set',
            'webviewdomain' => $requestdomain,
        ];
		$res = $this->util->httpPost($api,['isjson'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            $errmsg = $response['errmsg'];
            if($response['errcode'] == 89019){
                $errmsg = '业务域名无更改，无需重复设置';
            }elseif($response['errcode'] == 89020){
                $errmsg = '存在不可设置的业务域名，需联系客服配置';
            }elseif($response['errcode'] == 89021){
                $errmsg = '域名不在可使用业务域名或子域名中';    
            }
            statusCode::ERR($errmsg);
        }
        $info = $this->getAppinfo($uniacid,$this->wxapp);

        if($response['errmsg'] == 'ok'){
            $this->saveMpappSet($uniacid,$info['appid'],'yewu',3);
        }
        return true;
    }
    

	public function setPath($uniacid){
        $token = $this->wxplatServer->getcomponenttoken();
		$api = 'https://api.weixin.qq.com/wxa/security/applysetorderpathinfo?component_access_token='.$token['token'];
        
        $info = $this->getAppinfo($uniacid,$this->wxapp);
        $data = [
            'batch_req' => [
                'appid_list' => [$info['appid']],
                'path' => '/pages/order/orderlist',
            ],
        ];
		$res = $this->util->httpPost($api,['json'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }
        
        if($response['errmsg'] == 'ok'){
            $this->saveMpappSet($uniacid,$info['appid'],'path',1);
        }
        return true;
    }

    
	public function updatePathstatus($data){
        $update = [
            'status' => $data['status'] == 4 ? 3 : 2,
            'params' => $data['status'] == 4 ? '' : $data['reason'],
        ];
        MpSet::where('appid',$data['appid'])->update($update);
        return true;
    }

    
	public function setLoction($uniacid){
        //$this->applyLoction($uniacid,'wx.onLocationChange','快速选择收件地址');
        $this->applyLoction($uniacid,'wx.chooseAddress','快速选择收件地址');
        $this->applyLoction($uniacid,'wx.chooseLocation','查看当前位置');
        $this->applyLoction($uniacid,'wx.choosePoi','选择目的地');
        $this->applyLoction($uniacid,'wx.getFuzzyLocation','计算当前位置与目标位置的距离');
        return true;
    }

    /**
     * name : wx.chooseAddress,wx.chooseLocation,wx.choosePoi,wx.getFuzzyLocation
     */
	public function applyLoction($uniacid,$name,$desc){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
		$api = 'https://api.weixin.qq.com/wxa/security/apply_privacy_interface?access_token='.$token;
        
        $info = $this->getAppinfo($uniacid,$this->wxapp);
        $data = [
            'api_name' => $name,
            'content' => $desc,
            'pic_list' => [
                'https://www.uvui.cn/common/logo.png'
            ],
        ];
        $jsondata = json_encode($data,JSON_UNESCAPED_UNICODE);
		$res = $this->util->httpPost($api,['isbody'=>1,'body'=>$jsondata]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if((empty($response) || !empty($response['errcode'])) && !in_array($response['errcode'],[61035])) {
            statusCode::ERR($response['errmsg']);
        }
        if($response['errmsg'] == 'ok' || in_array($response['errcode'],[61035])){
            $status = 1;
            if(in_array($response['errcode'],[61035])){
                $status = 3;
            }

            $this->saveMpappSet($uniacid,$info['appid'],$name,$status);
        }
        return true;
    }

    /**
     * 设置隐私信息
     */
	public function setPrivacy($uniacid){
        $token = $this->wxplatServer->getauthorizer_token($uniacid,$this->wxapp);
        $info = $this->getAppinfo($uniacid,$this->wxapp);

		$api = 'https://api.weixin.qq.com/cgi-bin/component/setprivacysetting?access_token='.$token;
		$data = [
			'privacy_ver' => 2,
            'setting_list' => [
                [
                    'privacy_key' => 'UserInfo',
                    'privacy_text' => '展示用户头像',
                ],
                [
                    'privacy_key' => 'Location',
                    'privacy_text' => '计算与店铺之间距离',
                ],
                [
                    'privacy_key' => 'Address',
                    'privacy_text' => '快速填写收件信息',
                ],
                [
                    'privacy_key' => 'Record',
                    'privacy_text' => '录音',
                ],
                [
                    'privacy_key' => 'Album',
                    'privacy_text' => '设置头像和上传图片',
                ],
                [
                    'privacy_key' => 'Camera',
                    'privacy_text' => '拍照上传',
                ],
                [
                    'privacy_key' => 'PhoneNumber',
                    'privacy_text' => '快速登录',
                ],
                [
                    'privacy_key' => 'DeviceInfo',
                    'privacy_text' => '匹配适合的数据',
                ],
                [
                    'privacy_key' => 'AlbumWriteOnly',
                    'privacy_text' => '保存图片',
                ],
                [
                    'privacy_key' => 'BlueTooth',
                    'privacy_text' => '连接蓝牙',
                ],
                [
                    'privacy_key' => 'ChooseLocation',
                    'privacy_text' => '查询当前位置',
                ],
                [
                    'privacy_key' => 'Clipboard',
                    'privacy_text' => '复制粘贴',
                ],
            ],
            'owner_setting' => [
                'contact_email' => 'zofuiab@qq.com',
                'notice_method' => '公告',
            ],
        ];
		$res = $this->util->httpPost($api,['json'=>1,'data'=>$data]);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $response = json_decode($res['content'],true);
        if(empty($response) || !empty($response['errcode'])) {
            statusCode::ERR($response['errmsg']);
        }
        
        if($response['errmsg'] == 'ok'){
            $this->saveMpappSet($uniacid,$info['appid'],'privacy',3);
        }
        return true;
    }




}