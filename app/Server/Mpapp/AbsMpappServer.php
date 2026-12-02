<?php
declare(strict_types = 1);

namespace App\Server\Mpapp;

use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Cache\Annotation\Cacheable;
use Psr\Container\ContainerInterface;

use App\Server\Site\AppsServer;
use App\Server\Site\PluginServer;
use App\Server\Settings\SettingServer;
use App\Server\Mpapp\AliUtil;

use App\Common\Encoder;
use App\Common\Util;
use App\Common\StatusCode;

use App\Job\MpappJob;

use App\Model\Site\Version;
use App\Model\Mp\MpApp;
use App\Model\Mp\MpCommit;
use App\Model\Mp\MpSet;
use App\Model\Mp\MpTemp;
use App\Model\Mp\MpAutosubmit;

class AbsMpappServer {


    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected PluginServer $pluginServer;

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected AliUtil $aliUtil;

    #[Inject()]
    protected Encoder $encoder;


    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected MpappJob $mpappJob;


    /**
     * 微信公众号
     */
    public int $gzhapp = 1;

    /**
     * 微信小程序
     */
    public int $wxapp = 2;

    /**
     * 支付宝小程序
     */
    public int $aliapp = 8;
    public int $alipay = 8;
    
    /**
     * 抖音小程序
     */
    public int $douyin = 10;


    /**
     * 获取小程序详情
     * @param $uniacid
     * @param $type 1微信公众号 2微信小程序 5其他 8支付宝小程序
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'type','key' =>1, 'rule' => 'in:1,2,8','message'=>'应用类型不正确'],
    ])]
	public function getAppinfo($uniacid,$type){
        $info = $this->get($uniacid,$type);

        $appid = $this->encoder->encode($uniacid);
        $h5url = $this->util->appApiUrl('/app/'.$appid);

        if(empty($info['id'])){
            return [
                'id' => 0,
                'status' => 0,
                'type' => $type,
                'h5url' => $h5url,
                'autosubmit' => 0,
            ];
        }else{

            $autosubmit = MpAutosubmit::where('uniacid',$uniacid)->where('type',$type)->first();

            return [
                'id' => $info['id'],
                'name' => $info['name'],
                'headimg' => $info['headimg'],
                'qrcode' => $info['qrcode'],
                'status' => $info['status'],
                'type' => $info['type'],
                'appid' => $info['appid'],
                'refreshtoken' => $info['refreshtoken'],
                'autosubmit' => !empty($autosubmit['status']) ? 1 : 0,
                'autosubsortid' => !empty($autosubmit['sortid']) ? $autosubmit['sortid'] : 0,
                'h5url' => $h5url,
            ];
        }
    }


    /**
     * 小程序设置自动提交
     */
    public function setAutoSubmit($uniacid,$type,$sortid,$status){
        $info = MpAutosubmit::where('uniacid',$uniacid)->where('type',$type)->first();
        $data = [
            'uniacid' => $uniacid,
            'type' => $type,
            'sortid' => !empty($sortid) ? $sortid : '',
            'status' => !empty($status) ? 1 : 0,
        ];
        if(empty($info['id'])){
            MpAutosubmit::insert($data);
        }else{
            MpAutosubmit::where('id',$info['id'])->update($data);
        }
        return true;
    }

    /**
     * 查询
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:mpappinfo:#{type}",ttl:864000)]
	public function get($uniacid,$type){
        $info = Mpapp::where('uniacid',$uniacid)->where('type',$type)->first();
        if(!empty($info['id'])){
            return $info->toArray();
        }else{
            return [];
        }
    }


    /**
     * 获取版本模板
     */
    public function getMpTemplate($uniacid,$type)
    {
        $templist = MpTemp::where('type',$type)->where('status',0)->orderBy('createtime','desc')->get()->toArray();

        $canuUseSortid = [];
        $canuUseSort = $this->getMpCanuseTempSort($uniacid);
        if(!empty($canuUseSort)){
            $canuUseSortid = array_column($canuUseSort,'id');
        }

        $list = [];
        $sortlist = [];
        if(!empty($templist)){
            foreach($templist as $v){
                if(empty($v['sortid'])){
                    continue;
                }
                // 同一个类的版本最多显示前3个
                if(!empty($sortlist[$v['sortid']]) && $sortlist[$v['sortid']] > 2){
                    continue;
                }
                if(in_array($v['sortid'],$canuUseSortid)){
                    if(empty($sortlist[$v['sortid']])){
                        $sortlist[$v['sortid']] = 1;
                    }else{
                        $sortlist[$v['sortid']] ++;
                    }
                    $list[] = [
                        'id' => $v['tempid'],
                        'version' => $v['version'],
                        'showtime' => $v['createtime'],
                        'desc' => $v['desc'],
                        'sortid' => $v['sortid'],
                    ];
                }
            }
        }

        return [
            'list' => $list,
        ];
    }

    /**
     * 清理缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:mpappinfo:#{type}")]
	public function delcache($uniacid,$type){}


    /**
     * 获取小程序可以使用的模板分类
     */
    public function getMpCanuseTempSort($uniacid){
        
        $mptempset = $this->settingServer->getSettings(0,'mptemp');
        $pluginauth = $this->pluginServer->getAppUsePluginList($uniacid);
        // 统计出应用拥有的插件权限列表
        $pluginauthlist = [];
        if(!empty($pluginauth)){
            foreach($pluginauth as $v){
                if($v['status'] == 1){
                    $pluginauthlist[] = $v['key'];
                }
            }
        }

        $canuUseSort = [];

        // 统计出应用可以使用的模板分类
        if(!empty($mptempset['templatetypes']) && is_array($mptempset['templatetypes'])){
            foreach($mptempset['templatetypes'] as $v){
                foreach($pluginauthlist as $v1){
                    if(in_array($v1,$v['plugin']) || in_array('all',$v['plugin'])){
                        $canuUseSort[] = $v;
                        break;
                    }
                }
            }
        }

        return $canuUseSort;
    }


    /**
     * 取消授权
     * @param $appid 
     * @param $status 0未授权 1已授权
     */
	public function updateAuthStatus($appid,$status){
        if(empty($appid)){
            return false;
        }
        $update = [
            'status' => $status,
        ];
        MpApp::where('appid',$appid)->update($update);
        
        $list = MpApp::where('appid',$appid)->get();
        if(!empty($list)){
            $list = $list->toArray();
            foreach($list as $v){
                $this->delcache($v['uniacid'],$v['type']);
            }
        }
        return true;
    }

    /**
     * 设置配置
     */
	public function saveMpappSet($uniacid,$appid,$name,$status,$keyname='',$content=''){
        $isset = MpSet::where('uniacid',$uniacid)->where('appid',$appid)->where('name',$name)->first();
        
        $data = [
            'uniacid' => $uniacid,
            'appid' => $appid,
            'name' => $name,
            'keyname' => $keyname ?? '',
            'params' => $content ?? '',
            'status' => $status,
        ];
        if(empty($isset)){
            MpSet::insert($data);
        }else{
            MpSet::where('id',$isset['id'])->update($data);
        }
        return true;
    }


    /**
    * 小程序设置信息
    */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
	public function getMpappset($uniacid,$type){
        $appinfo = $this->getAppinfo($uniacid,$type);
        if(!empty($appinfo['id'])){
            $priinfo = MpSet::where('name','privacy')->where('appid',$appinfo['appid'])->where('uniacid',$uniacid)->first();
            $request = MpSet::where('name','request')->where('appid',$appinfo['appid'])->where('uniacid',$uniacid)->first();
            $yewu = MpSet::where('name','yewu')->where('appid',$appinfo['appid'])->where('uniacid',$uniacid)->first();
            $path = MpSet::where('name','path')->where('appid',$appinfo['appid'])->where('uniacid',$uniacid)->first();
            $loction = MpSet::whereIn('name',['wx.chooseAddress','wx.chooseLocation','wx.choosePoi','wx.getFuzzyLocation'])->where('appid',$appinfo['appid'])->where('uniacid',$uniacid)->get();
            $authfile = MpSet::where('name','authfile')->where('appid',$appinfo['appid'])->where('uniacid',$uniacid)->first();
        }
        
        $locstatus = 0;
        $locdesc = '未设置';
        $loctips = '';
        if(!empty($loction)){
            $loctionlist = $loction->toArray();
            $setednum = 0;
            foreach($loctionlist as $v){
                if($v['status'] == 3){
                    $setednum ++;
                }
                $itemstatus = $this->getSetstatus($v['status'] ?? 0);
                $loctips .= $v['name'].'接口：'. ($v['params'] ? $itemstatus.'，' : $itemstatus) . $v['params']  .'；';
            }
            if($setednum >= 4){
                $locstatus = 3;
                $locdesc = '已设置';
            }
        }


        $filecontent = '';
        if(!empty($authfile['id'])){
            $filecontent = $authfile['keyname'].'：'.$authfile['params'];
        }

        return [
            'privacy' => [
                'status' => !empty($priinfo['status']) ? $priinfo['status'] : 0,
                'desc' => $this->getSetstatus($priinfo['status'] ?? 0),
            ],
            'request' => [
                'status' => !empty($request['status']) ? $request['status'] : 0,
                'desc' => $this->getSetstatus($request['status'] ?? 0),
            ],
            'yewu' => [
                'status' => !empty($yewu['status']) ? $yewu['status'] : 0,
                'desc' => $this->getSetstatus($yewu['status'] ?? 0),
            ],
            'path' => [
                'status' => !empty($path['status']) ? $path['status'] : 0,
                'desc' => $this->getSetstatus($path['status'] ?? 0),
                'tips' => $path['params'] ?? '',
            ],
            'loction' => [
                'status' => $locstatus,
                'desc' => $locdesc,
                'tips' => $loctips,
            ],
            'authfile' => [
                'status' => !empty($authfile['params']) ? 3 : 0,
                'desc' => !empty($authfile['params']) ? '已设置' : '未设置',
                'tips' => $filecontent,
            ],
        ];
    }

        
    public function getSetstatus($status){
        $str = '未设置';
        if($status == 1){
            $str = '待审核';
        }
        if($status == 2){
            $str = '未通过';
        }
        if($status == 3){
            $str = '已设置';
        }
        return $str;
    }


}