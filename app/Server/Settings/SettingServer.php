<?php

declare(strict_types = 1);

namespace App\Server\Settings;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\CacheManager;
use App\Annotation\Avalidate;

use App\Common\StatusCode;
use App\Common\Util;

use App\Model\Setting\Setting as Settings;
use App\Model\Setting\Paycert;
use function Hyperf\Config\config; 

use App\Server\Site\PluginServer;

class SettingServer
{

    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected CacheManager $cache;

    public function getPluginServer(){
        return $this->container->get(PluginServer::class);
    }

    /**
     * 前端获取配置
     * @uniacid
     * @datatype siteset,appset,signset,jifenset,shopset,payset,cardset,
     * ucardset,umcardset,wxopenticket,orderset,muchpay,user
     */
    #[Avalidate(rules:[
        ['name' => 'type','key' =>1, 'rule' => 'string|between:1,30','message'=>'数据类型不正确'],
    ])]
    public function getSettings(int|string $uniacid,string $datatype){
        $rs = self::getSet($uniacid,$datatype);
        $data = $this->structData($uniacid,$datatype,$rs,'get');
        return $data;
    }

    /**
     * 获取数据
    */
    #[Avalidate(rules:[
        ['name' => 'type','key' =>1, 'rule' => 'string|between:1,30','message'=>'数据类型不正确'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:settings:#{type}",ttl:864000)]
    public static function getSet(int|string $uniacid,string $type){
        $dbdata = Settings::where('type',$type)->where('uniacid',$uniacid)->first();
            
        if(!empty($dbdata['params'])){
            $params = json_decode(base64_decode($dbdata['params']),true);
            $params = $params ?? [];
        }else{
            $params = [];
        }
        
        return $params;
    }


    /**
     * 保存数据
     * $type siteset 站点参数 appset应用参数
     */
    #[Avalidate(rules:[
        ['name' => 'type','key' =>2, 'rule' => 'string|between:1,30','message'=>'数据类型不正确'],
    ])]
    #[CacheEvict(prefix:CACHE_PREFIX_KEY,value: "#{uniacid}:settings:#{type}")]
    public function saveSet(int|string $uniacid,array|string $infobyjson,string $type){

        if(is_array($infobyjson)){
            $data = $infobyjson;
        }else{
            $data = json_decode($infobyjson,true);
        }
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据处理');
        }

        $res = $this->structData($uniacid,$type,$data,'set');
           
        $indata = [
            'uniacid' => $uniacid,
            'type' => $type,
            'params' => base64_encode( json_encode($res) ),
        ];
        $dbdata = Settings::where('type',$type)->where('uniacid',$uniacid)->first();

        if(empty($dbdata['id'])){
            Settings::insert($indata);
        }else{
            Settings::where('id',$dbdata['id'])->update($indata);
        }

        // 注解在方法体执行前清缓存，写库后必须再清一次，避免 tomedia() 回填旧值。
        $this->clearSetCache($uniacid);

        return [];
    }

    /**
     * 清理设置缓存
     * 必须在写库成功之后调用：structData() 里的 Util::tomedia() 会回调 getSet()，
     * 用注解在方法执行前清除，会在写库前被旧数据重新回填，导致后续一直读到旧值
     */
    protected function clearSetCache(int|string $uniacid) : void
    {
        $driver = $this->cache->getDriver();
        $uniacid = intval($uniacid);
        $driver->clearPrefix(CACHE_PREFIX . $uniacid . ':settings:');
        // tomedia() 在应用未启用oss时会兜底读取站点(0)的配置，一并清掉避免串数据
        if($uniacid !== 0){
            $driver->clearPrefix(CACHE_PREFIX . '0:settings:');
        }
    }
    
    /**
     * 参数设置的数据结构
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        [
            'name' => 'type',
            'key' =>1, 
            'rule' => 'in:payset,siteset,appset',
            'message'=>'参数类型不正确'
        ],
    ])]
    public function structData(int|string $uniacid,string $type,array $indata,string $dealtype='get'){
        
        $data = [];
        if($type == 'siteset'){
            $loginbg_url = '';
            if($dealtype == 'get' && !empty($indata['loginbg'])){
                $loginbg_url = Util::tomedia($uniacid,$indata['loginbg']);
            };
            $logosq_url = '';
            if($dealtype == 'get' && !empty($indata['logosq'])){
                $logosq_url = Util::tomedia($uniacid,$indata['logosq']);
            };
            $data = [
                'sitename' => $indata['sitename'] ?? '',
                'sitestatus' => !empty($indata['sitestatus']) ? intval($indata['sitestatus']) : 0,
                'logincode' => !empty($indata['logincode']) ? intval($indata['logincode']) : 0,
                'isregister' => !empty($indata['isregister']) ? intval($indata['isregister']) : 0,
                'loginbg' => $indata['loginbg'] ?? '',
                'logosq' => $indata['logosq'] ?? '',
                'loginbg_url' => $loginbg_url,
                'logosq_url' => $logosq_url,
                'beian' => $indata['beian'] ?? '',
                'beiantext' => $indata['beiantext'] ?? '',
                'footer_adtext' => trim((string)($indata['footer_adtext'] ?? '')),

                'maxappimg' => $indata['maxappimg'] ?? 0,

                'emailhost' => $indata['emailhost'] ?? '',
                'emailport' => $indata['emailport'] ?? '',
                'emailuser' => $indata['emailuser'] ?? '',
                'emailpass' => $indata['emailpass'] ?? '',
                'emailname' => $indata['emailname'] ?? '',

                'appaddmodal' => $indata['appaddmodal'] ?? 0,
                'paystatus' => $indata['paystatus'] ?? 0,
                'orderctime' => $indata['orderctime'] ?? 0,
                'autodel' => $indata['autodel'] ?? 0,

                'provideo' => $indata['provideo'] ?? 0,
                'proimage' => $indata['proimage'] ?? 0,
                'prochat' => $indata['prochat'] ?? 0,
                'proaudio' => $indata['proaudio'] ?? 0,
            ];
            if(!empty($indata['appcuttime']) && is_array($indata['appcuttime'])){
                $data['appcuttime'] = $indata['appcuttime'];
            }else{
                $data['appcuttime'] = [];
            }
            if(!empty($indata['plugintime']) && is_array($indata['plugintime'])){
                $data['plugintime'] = $indata['plugintime'];
            }else{
                $data['plugintime'] = [];
            }
        }elseif($type == 'appset'){

            $data = [
                
            ];
            
        }elseif($type == 'wxopenticket'){
            $data = [
                'wxticket' => $indata['wxticket'] ?? '',
            ];

        }elseif($type == 'orderset'){
            $data = [
                'status' => $indata['status'] ?? 0,
                'orderctime' => $indata['orderctime'] ?? 0,
                'autodel' => $indata['autodel'] ?? 0,
            ];
        }elseif($type == 'payset'){    
            $data = [
                'paytype' => $indata['paytype'] ?? 0,
                'iswxpay' => $indata['iswxpay'] ?? 0,
                'isalipay' => $indata['isalipay'] ?? 0,

                'aeskey' => $indata['aeskey'] ?? '',
                'appid' => $indata['appid'] ?? '',
                'mchid' => $indata['mchid'] ?? '',
                'serial' => $indata['serial'] ?? '',
                'privary' => $indata['privary'] ?? '',
                'yqserial' => $indata['yqserial'] ?? '',
                'yqpub' => $indata['yqpub'] ?? '',

                'aliappid' => $indata['aliappid'] ?? '',
                'alipri' => $indata['alipri'] ?? '',
                'alipub' => $indata['alipub'] ?? '',
                'alipaytype' => $indata['alipaytype'] ?? 0,

                'sxfcid' => $indata['sxfcid'] ?? '',
                'sxfmchid' => $indata['sxfmchid'] ?? '',
            ];

        }

        if(in_array($type,['siteset','appset'])){
            $ossdata = !empty($indata['oss']) && is_array($indata['oss'])  ? $indata['oss'] : [];
            $oss = [
                'uri' => $ossdata['uri'] ?? '',
                'images_maxsize' => $ossdata['images_maxsize'] ?? 0,
                'isupimg' => $ossdata['isupimg'] ?? 0,
                'isupvideo' => $ossdata['isupvideo'] ?? 0,
                'video_maxsize' => $ossdata['video_maxsize'] ?? 0,
                'audio_maxsize' => $ossdata['audio_maxsize'] ?? 0,
                'upothers' => $ossdata['upothers'] ?? '',
                'status' => !empty($ossdata['status']) ? intval($ossdata['status']) : 0,
                'alikey' => $ossdata['alikey'] ?? '',
                'alisecret' => $ossdata['alisecret'] ?? '',
                'alinet' => !empty($ossdata['alinet']) ? intval($ossdata['alinet']) : 0,
                'aliregion' => $ossdata['aliregion'] ?? '',
                'alibucket' => $ossdata['alibucket'] ?? '',
                'aliurl' => $ossdata['aliurl'] ?? '',
                'aliext' => $ossdata['aliext'] ?? '',
    
                'qiliukey' => $ossdata['qiliukey'] ?? '',
                'qiniusecret' => $ossdata['qiniusecret'] ?? '',
                'qiniubucket' => $ossdata['qiniubucket'] ?? '',
                'qiniuurl' => $ossdata['qiniuurl'] ?? '',
                'qiniuext' => $ossdata['qiniuext'] ?? '',
    
                'tenappid' => $ossdata['tenappid'] ?? '',
                'tenid' => $ossdata['tenid'] ?? '',
                'tensecret' => $ossdata['tensecret'] ?? '',
                'tenbucket' => $ossdata['tenbucket'] ?? '',
                'tenarea' => $ossdata['tenarea'] ?? '',
                'tenurl' => $ossdata['tenurl'] ?? '',
                'tenext' => $ossdata['tenext'] ?? '',
            ];
            $data['oss'] = $oss;
        }
        return $data;
    }


    public function getAppUseSet($uniacid,$platform='') : array
    {   
        $shopset = $this->getSettings($uniacid,'shopset');
        $appset = $this->getSettings($uniacid,'appset');
        $userset = $this->getSettings($uniacid,'user');

        $mpquick = 0;
        if(empty($userset['mpquick']) && in_array($platform,['mp-weixin','mp-alipay'])){
            $mpquick = 1;
        }

        return [
            'basic' => [
                'appname' => $appset['appname'],
                'loadimg' => $appset['loadimg_url'],
                'applogo' => $appset['applogo_url'],
                'applogosq' => $appset['applogosq_url'],
                'ischangeshop' => !empty($shopset['ischangeshop']) ? 1 : 0,
                'mpquick' => $mpquick,
                'passlogin' => $userset['passlogin'],
                'smslogin' => $userset['smslogin'],
            ],
            'sharedata' => [
                'sharetitle' => $appset['sharetitle'] ?? '分享标题',
                'sharedesc' => $appset['sharedesc'] ?? '分享描述',
                'shareimg' => $appset['shareimg_url'] ?? '',
            ],
        ];
    }
    



    public function mptempSettings($indata) : array
    {

        $templatetypes = [];
        if(!empty($indata['templatetypes'])){
            foreach($indata['templatetypes'] as $v){
                if(empty($v['name'])){
                    StatusCode::ERR('模板名称不能为空');
                }
                $templatetypes[] = [
                    'id' => $v['id'],
                    'name' => $v['name'],
                    'keywords' => $v['keywords'] ?? '',
                    'plugin' => !empty($v['plugin']) && is_array($v['plugin']) ? $v['plugin'] : [],
                ];
            }
        }

        $data = [
            'updatewxapp' => $indata['updatewxapp'] ?? 0,
            'drafttowxapp' => $indata['drafttowxapp'] ?? 0,
            'templatetypes' => $templatetypes,
        ];
        return $data;
    }



    public function getSavedLicenseKey(): string
    {
        $row = Settings::where('uniacid', 0)->where('type', 'versionset')->first();
        if (empty($row['params'])) {
            return '';
        }
        $params = json_decode(base64_decode((string) $row['params']), true);
        $encrypted = is_array($params) ? (string) ($params['license_key'] ?? '') : '';
        if ($encrypted === '') {
            return '';
        }
        return $this->decryptSecret($encrypted);
    }

    
    public function saveLicenseKeyValue(string $licenseKey): void
    {
        $row = Settings::where('uniacid', 0)->where('type', 'versionset')->first();
        $params = [];
        if (!empty($row['params'])) {
            $decoded = json_decode(base64_decode((string) $row['params']), true);
            $params = is_array($decoded) ? $decoded : [];
        }
        $params['license_key'] = $this->encryptSecret($licenseKey);
        $payload = [
            'uniacid' => 0,
            'type' => 'versionset',
            'params' => base64_encode(json_encode($params, JSON_UNESCAPED_UNICODE)),
        ];
        if (empty($row['id'])) {
            Settings::insert($payload);
            return;
        }
        Settings::where('id', $row['id'])->update($payload);
    }

    private function encryptSecret(string $plain): string
    {
        $key = hash('sha256', (string) config('secretkey', ''), true);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            StatusCode::ERR('授权密钥加密失败');
        }
        return base64_encode(json_encode([
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'data' => base64_encode($cipher),
        ]));
    }

    private function decryptSecret(string $encrypted): string
    {
        $payload = json_decode(base64_decode($encrypted), true);
        if (!is_array($payload)) {
            return '';
        }
        $iv = base64_decode((string) ($payload['iv'] ?? ''));
        $tag = base64_decode((string) ($payload['tag'] ?? ''));
        $cipher = base64_decode((string) ($payload['data'] ?? ''));
        if ($iv === '' || $tag === '' || $cipher === '') {
            return '';
        }
        $key = hash('sha256', (string) config('secretkey', ''), true);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }

}
