<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;

use App\Server\Settings\SettingServer;
use App\Server\Mpapp\AliplatServer;
use App\Server\Site\VersionServer;
use App\Server\Mpapp\AliUtil;
use App\Common\Util;
use App\Common\StatusCode;

use App\Server\Mpapp\AbsMpappServer;
use App\Model\Mp\MpSet;
use App\Model\Mp\MpCommit;
use App\Model\Site\Version;

use App\Job\MpappJob;


class AliappServer extends AbsMpappServer{

    #[Inject()]
    protected AliplatServer $aliplatServer;

    #[Inject()]
    protected VersionServer $versionServer;

    #[Inject()]
    protected MpappJob $mpappJob;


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
		$token = $this->aliplatServer->getcomponenttoken();

		$account = $this->getAppinfo($uniacid,$this->aliapp);
        if(empty($account['appid'])){
            statusCode::ERR('小程序还未授权');
        }
        $set = $this->settingServer->getSet(0,'siteset');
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
    public function subToonline($uniacid,$version){
        $appinfo = $this->getAppinfo($uniacid,$this->aliapp);
        if(empty($version)){
            statusCode::ERR('版本号错误');
        }
		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'app_version' => $version,
            'permit_registration_limit_release' => true,
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.version.online',$data,$token);
        if( empty($rs['alipay_open_mini_version_online_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_version_online_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }

        MpCommit::where('uniacid',$uniacid)->where('appid',$appinfo['appid'])
            ->where('version',$version)->where('type',$this->aliapp)->update(['reason'=>'']);

        return true;
    }


    /**
     * 回滚版本
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function backVersion($uniacid,$version){
        $appinfo = $this->getAppinfo($uniacid,$this->aliapp);
        if(empty($version)){
            statusCode::ERR('版本号错误');
        }
		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'app_version' => $version,
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.version.rollback',$data,$token);
        if( empty($rs['alipay_open_mini_version_rollback_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_version_rollback_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }

        MpCommit::where('uniacid',$uniacid)->where('appid',$appinfo['appid'])
            ->where('version',$version)->where('type',$this->aliapp)->update(['reason'=>'']);

        return true;
    }


    /**
     * 小程序审核通过
     */
    #[Avalidate(rules:[
        ['name' => 'appid','key' =>0, 'rule' => 'required','message'=>'appid不正确'],
    ])]
    public function auditSuccess($appid,$version){
        $all = MpCommit::where('appid',$appid)->where('version',$version)->get();
        if(!empty($all)){
            $list = $all->toArray();
            foreach($list as $v){
                MpCommit::where('id',$v['id'])->update(['reason'=>'']);
            }
        }
        // 发通知给管理员

    }

    
    /**
     * 小程序审核未通过
     */
    #[Avalidate(rules:[
        ['name' => 'appid','key' =>0, 'rule' => 'required','message'=>'appid不正确'],
    ])]
    public function auditFail($appid,$version,$reason=''){
        $all = MpCommit::where('appid',$appid)->where('version',$version)->get();
        if(!empty($all)){
            $list = $all->toArray();
            foreach($list as $v){
                MpCommit::where('id',$v['id'])->update(['reason'=>$reason]);
            }
        }
        // 发通知给管理员

    }


    /**
     * 使用模板
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function useTemplate($uniacid,$info){
        if(!is_array($info)){
            $info = json_decode($info,true);
        }
        if(!isset($info['id'])){
            statusCode::ERR('模板id不正确');
        }
        if(empty($info['version'])){
            statusCode::ERR('未填写版本号');
        }
        if(!$this->aliUtil->checkVersion($info['version'])){
            statusCode::ERR('版本号不正确，必须是x.x.x格式的');
        }
        if(empty($info['desc'])){
            statusCode::ERR('未填写备注内容');
        }
        $appinfo = $this->getAppinfo($uniacid,$this->aliapp);

        $version = Version::where('id',$info['id'])->where('mpali',1)->first();
        if(empty($version['id'])){
            statusCode::ERR('模板小程序不存在');
        }
        
        $set = $this->settingServer->getSettings(0,'siteplat');
        if(empty($set['alitempid'])){
            statusCode::ERR('未设置小程序模板id');
        }
        if(empty($set['aliappsite'])){
            statusCode::ERR('未设置接口域名');
        }

		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'template_id' => $set['alitempid'],
            'app_version' => $info['version'],
            'template_version' => $version['aliversion'],
            'ext' => [
                'extEnable' => true,
                'extAppid' => $appinfo['appid'],
                'ext' => [
                    'uniacid' => $uniacid,
                    'appsite' => $set['aliappsite'],
                    'version' => $version['aliversion'],
                ]
            ]
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.version.upload',$data,$token);
        if( empty($rs['alipay_open_mini_version_upload_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_version_upload_response'];
        if($response['code'] == '40004'){
            statusCode::ERR('版本号太小了，必须大于最近提交过的版本号');
        }
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }
        
        $status = 0;
        $indata = [
            'uniacid' => $uniacid,
            'appid' => $appinfo['appid'],
            'version' => $info['version'],
            'desc' => $info['desc'],
            'status' => $status,
            'reason' => '',
            'subtime' => date('Y-m-d H:i:s',time()),
            'type' => $this->aliapp,
        ];
        $isset = MpCommit::where('uniacid',$uniacid)->where('appid',$appinfo['appid'])
                ->where('version',$info['version'])->where('type',$this->wxapp)->first();
        if(empty($isset['id'])){
            MpCommit::insert($indata);
        }else{
            MpCommit::where('id',$isset['id'])->update($indata);
        }
        // 异步5秒后执行检测
        $this->mpappJob->createViewQr($uniacid,$info['version']);
        
        return true;
    }




    /**
     * 体验二维码
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function getViewqrcode($uniacid,$version){
        if(empty($version)){
            statusCode::ERR('版本号不正确');
        }
        
		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'app_version' => $version,
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.experience.query',$data,$token);
        if( empty($rs['alipay_open_mini_experience_query_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_experience_query_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }
        if($response['status'] == 'notExpVersion'){
            $this->createViewQr($uniacid,$version);
            statusCode::ERR('还未生成体验版，已提交生成，请重试');
        }
        return $response['exp_qr_code_url'];
    }
    
    
    /**
     * 版本列表
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function getVersionlist($uniacid)
    {
        $appinfo = $this->getAppinfo($uniacid,$this->aliapp);
		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'bundle_id' => 'com.alipay.alipaywallet',
            'version_status' => 'INIT,AUDITING,AUDIT_REJECT,WAIT_RELEASE,BASE_AUDIT_PASS,GRAY,RELEASE,OFFLINE,AUDIT_OFFLINE',
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.version.list.query',$data,$token);
        if( empty($rs['alipay_open_mini_version_list_query_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_version_list_query_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }
        
        $list = [];
        if(!empty($response['app_version_infos'])){
            foreach($response['app_version_infos'] as $k => $v){
                if($k > 20){
                    break;
                }
                $iscanpub = 0;
                $iscancel = 0;
                $iscanv = 0;
                $isqr = 0;
                $iscandel = 0;
                $iscanback = 0;
                $statusstr = '开发中';
                if($v['version_status'] == 'AUDITING'){
                    $statusstr = '审核中';
                    $iscancel = 1;
                    $isqr = 1;
                }elseif($v['version_status'] == 'AUDIT_REJECT'){
                    $statusstr = '审核驳回';
                }elseif($v['version_status'] == 'WAIT_RELEASE'){
                    $statusstr = '待上架';
                    $iscanpub = 1;
                    $isqr = 1;
                }elseif($v['version_status'] == 'BASE_AUDIT_PASS'){
                    $statusstr = '准入不可营销';
                    $isqr = 1;
                }elseif($v['version_status'] == 'GRAY'){
                    $statusstr = '灰度中';
                    $isqr = 1;
                }elseif($v['version_status'] == 'RELEASE'){
                    $statusstr = '已上架';
                    $iscanback = 1;
                }elseif($v['version_status'] == 'OFFLINE'){
                    $statusstr = '已下架';
                }elseif($v['version_status'] == 'AUDIT_OFFLINE'){
                    $statusstr = '已下架';
                }elseif($v['version_status'] == 'INIT'){
                    $iscanv = 1;
                    $isqr = 1;
                    $iscandel = 1;
                }

                $info = MpCommit::where('uniacid',$uniacid)->where('appid',$appinfo['appid'])
                        ->where('version',$v['app_version'])->first();

                $list[] = [
                    'showtime' => $v['create_time'],
                    'version' => $v['app_version'],
                    'desc' => $info['desc'] ?? '',
                    'statusstr' => $statusstr,
                    'iscanpub' => $iscanpub,
                    'iscancel' => $iscancel,
                    'iscanv' => $iscanv,
                    'iscandel' => $iscandel,
                    'iscanback' => $iscanback,
                    'isqr' => $isqr,
                    'reason' => $info['reason'] ?? '',
                ];
            }
        }

        return $list;
    }

    /**
     * 生成体验版
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function createViewQr($uniacid,$version)
    {
        if( empty($version) ){
            statusCode::ERR('版本号不正确');
        }
		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'app_version' => $version,
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.experience.create',$data,$token);
        if( empty($rs['alipay_open_mini_experience_create_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_experience_create_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }

        return true;
    }



    /**
     * 删除版本
     */
    public function delVersion($uniacid,$version){
        $appinfo = $this->getAppinfo($uniacid,$this->aliapp);
        if(empty($version)){
            statusCode::ERR('版本号错误');
        }
		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'app_version' => $version,
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.version.delete',$data,$token);
        if( empty($rs['alipay_open_mini_version_delete_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_version_delete_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }
        MpCommit::where('uniacid',$uniacid)->where('appid',$appinfo['appid'])
            ->where('version',$version)->where('type',$this->aliapp)->delete();
        return true;
    }



    /**
     * 提交代码审核
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function commitVersion($uniacid,$json){
        $appinfo = $this->getAppinfo($uniacid,$this->aliapp);
        
        $jsondata = json_decode($json,true);
        if(empty($jsondata['version'])){
            statusCode::ERR('版本编号不正确');
        }

        $commit = MpCommit::where('uniacid',$uniacid)->
                where('appid',$appinfo['appid'])->where('version',$jsondata['version'])
                ->where('type',$this->aliapp)->first();

        if(empty($commit['id'])){
            statusCode::ERR('模板数据未找到');
        }
        
		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'app_version' => $jsondata['version'],
            'version_desc' => $jsondata['desc'] ?? '',
            'service_phone' => $jsondata['tel'] ?? '',
            'audit_rule' => !empty($jsondata['promote']) ? 'BASE_PROMOTE' : 'NONE',
            'auto_online' => !empty($jsondata['auto']) ? 'true' : 'false',
            'speed_up' => !empty($jsondata['speed']) ? 'true' : 'false',
            'region_type' => 'GLOBAL',
        ];
        if(!empty($jsondata['account'])){
            $data['test_account'] = $jsondata['account'];
        }
        if(!empty($jsondata['pass'])){
            $data['test_password'] = $jsondata['pass'];
        }

        $rs = $this->aliUtil->request('alipay.open.mini.version.audit.apply',$data,$token,true);
        if( empty($rs['alipay_open_mini_version_audit_apply_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_version_audit_apply_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }
        
        return true;
    }

    /**
     * 撤销审核
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function cancelVerify($uniacid,$version)
    {
        $appinfo = $this->getAppinfo($uniacid,$this->aliapp);
        if(empty($version)){
            statusCode::ERR('版本号不正确');
        }

		$token = $this->aliplatServer->getAuthtoken($uniacid);
        $data = [
            'app_version' => $version,
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.version.audit.cancel',$data,$token);
        if( empty($rs['alipay_open_mini_version_audit_cancel_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_version_audit_cancel_response'];
        if($response['code'] != '10000'){
            statusCode::ERR($response['sub_msg']);
        }

        return true;
    }



    /**
     * 清理缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "wxapplastaudit:#{uniacid}")]
    public function delVersioninfoCache($uniacid){}





    /**
     * 获取版本模板
     * 支付宝没有模板详情接口，只能使用更新记录里的
     */
    public function getTemplatelist(){
        
        $data = [
            'mpali' => 1,
            'pagenum' => 1,
            'pagesize' => 3,
        ];
        $rs = $this->versionServer->list($data);

        $list = [];
        if(!empty($rs['list'])){
            foreach($rs['list'] as $v){
                $list[] = [
                    'id' => $v['id'],
                    'version' => $v['aliversion'] ?? $v['version'],
                    'showtime' => $v['update'],
                    'desc' => $v['desc'],
                ];
            }
        }
        return [
            'list' => $list,
        ];
    }


    /**
     * 清理缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "wxapptemp")]
    public function delTemplateCache(){}


    /**
     * 设置服务器域名
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function setDomain($uniacid)
    {
        $appinfo = $this->getAppinfo($uniacid,$this->aliapp);
		$token = $this->aliplatServer->getAuthtoken($uniacid);

        $set = $this->settingServer->getSettings(0,'siteplat');
        if(empty($set['aliappsite'])){
            statusCode::ERR('未设置接口域名');
        }
        $data = [
            'safe_domain' => str_replace(['https://','http://'],'',$set['aliappsite']),
        ];
        $rs = $this->aliUtil->request('alipay.open.mini.safedomain.create',$data,$token);
        if( empty($rs['alipay_open_mini_safedomain_create_response']) ){
            statusCode::ERR('支付宝接口返回数据错误');
        }
        $response = $rs['alipay_open_mini_safedomain_create_response'];
        if($response['code'] != '10000'){
            if($response['sub_code'] != 'SAFEDOMAIN_EXSIT'){
                statusCode::ERR($response['sub_msg']);
            }
        }

        $this->saveMpappSet($uniacid,$appinfo['appid'],'request',3);
        return true;
    }
    
    


}