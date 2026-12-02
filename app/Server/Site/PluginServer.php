<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use Psr\Container\ContainerInterface;

use App\Server\Settings\SettingServer;
use App\Server\Order\PayServer;
use App\Server\Site\AdminServer;

use App\Common\StatusCode;
use App\Common\Util;

use App\Annotation\Avalidate;

use App\Model\Site\Plugin;
use App\Model\Site\AppsPlugin;
use App\Model\Site\PluginModule;
use App\Model\Site\Module;

class PluginServer
{

    #[Inject]
    protected Util $util;

    #[Inject]
    protected AdminServer $adminServer;


    #[Inject]
    protected SettingServer $settingServer;

    #[Inject]
    protected ContainerInterface $container;
    

    public $plugin_aivideo = 'plugin_aivideo';



    /**
     * 列表
     * @param $data[pagenum,pagesize,name]
     */
    public function list(array $data) : array
    {
        $query = Plugin::select();
        if(empty($data['ordby'])){
            $query->orderBy('number', 'desc');
        }

        if(!empty($data['key'])){
            $query->where('key', $data['key']);
        }
        if(!empty($data['id'])){
            $query->where('id', $data['id']);
        }
        if(!empty($data['status'])){
            if($data['status'] == 1){
                $query->where('status', 0);
            }
            if($data['status'] == 2){
                $query->where('status', 1);
            }
        }
        if (!empty($data['name'])){
            $query->where('name','like', '%'.$data['name'].'%');
        }
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {
                $list[] = $this->structItem($v);
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }

    /**
     * 提交开通插件功能
     */
    public function openPlugin_pre(int|string $uniacid,string $id){
        $info = $this->get($id);
        // 需支付后开通
        if($info['isauth'] == 1 && $info['price'] > 0){
            $arr = [
                'platform' => 'pc',
                'fee' => $info['price'],
                'key' => $info['key'],
                'paytype' => 'wxpay',
            ];
            $rs = $this->apporderServer->getPluginPay($uniacid,$arr);
            return [
                'needpay' => 1,
                'message' => '请支付',
                'desc' => '使用微信扫码支付',
                'oid' => $rs['oid'],
                'restype' => $rs['restype'],
                'url' => $rs['url'],
            ];
        }else{
            StatusCode::ERR('不可开通此插件');
            /*$this->openPlugin($uniacid,$id);
            return [
                'needpay' => 0,
                'success' => 1,
                'message' => '已开通',
            ];*/
        }
    }
    
    /**
     * 开通插件功能
     */
    public function openPlugin(int|string $uniacid,string $id){
        $info = $this->get($id);
        if($info['commonauth'] == 1){
            StatusCode::ERR('公共插件不需开通');
        }

        $isset = AppsPlugin::where('uniacid',$uniacid)->where('plugin',$id)->first();
        if(empty($isset['id'])){
            $indata = [
                'uniacid' => $uniacid,
                'plugin' => $info['key'],
                'ismenu' => 0,
                'status' => 1,
            ];
            $id = AppsPlugin::insertGetId($indata);
        }else{
            $id = $isset['id'];
            AppsPlugin::where('id',$isset['id'])->update(['status'=>1]);
        }
        $this->deleteUseappCache($uniacid);

        return [
            'id' => $id,
        ];
    }


    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "allplugin",ttl:864000)]
    public function listData(){
        $list = Plugin::where('status',0)->orderBy('number','desc')->get();
        $list = $list->toArray();
        $this->deleteListCache();
        return $list;
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "allplugin")]
    public function deleteListCache(){}

    /**
     * 插件列表，在权限校验时使用，查询出所有插件
     */
    public function listBycache(){
        $list = $this->listData();

        $plugins = [];
        foreach($list as $v){
            $item = $this->structItem($v);
            $plugins[] = [
                'name' => $item['name'],
                'desc' => $item['desc'],
                'key' => $item['key'],
                'path' => $item['path'],
                'thumb' => $item['thumb'],
                'isauth' => $item['isauth'],
                'ishide' => $item['ishide'],
                'price' => $item['price']*1,
            ];
        }
        return $plugins;
    }


    /**
     * 单个插件详情
     * @param $key 插件的key
     */
    #[Avalidate(rules:[
        ['name' => 'key','key' =>0, 'rule' => 'required','message'=>'key不正确'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "plugin:#{key}",ttl:864000)]
    public function get(string $key){
        $info = Plugin::where('key',$key)->first();
        if(empty($info['id'])){
            return false;
        }
        $info = $info->toArray();

        $this->deleteCache($key);
        return $info;
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "plugin:#{key}")]
    public function deleteCache(string $key){}


    /**
     * 查询单个插件在应用中的使用情况
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:appuseplugin")]
    public function appUsePluginStatus(int|string $uniacid,string $key){
        $isset = AppsPlugin::where('uniacid',$uniacid)->where('plugin',$key)->first();
        if(empty($isset['id'])){
            return [
                'plugin' => $key,
                'ismenu' => 0,
                'status' => 0,
            ];
        }
        return $isset->toArray();
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:appuseplugin")]
    public function deleteAppPluginCache(int|string $uniacid,string $key){}


    /**
     * 查询应用使用的插件，隐藏和下架的不展示
     * 
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function getAppUsePluginList(int|string $uniacid,string $type='auth'){
        $plugins = $this->listData();

        $list = [];
        $haslist = [];
        foreach($plugins as $v){
            if(empty($v['commonauth'])){
                $hasauth = $this->appUsePluginAuth($uniacid,$v['key']);
                if(!$hasauth || empty($hasauth)){
                    continue;
                }
            }

            $item = [
                'key' => $v['key'],
                'name' => $v['name'],
                'desc' => $v['desc'],
                'path' => $v['path'],
                'thumb' => $v['thumb'],
            ];
            $ismenu = 0;
            $isset = $this->appUsePluginStatus($uniacid,$v['key']);
            if(!empty($isset['id'])){
                $ismenu = $isset['ismenu'];
            }
            
            $item['status'] = 1;
            $item['ismenu'] = $ismenu;
            $list[] = $item;
            $haslist[] = $v['key'];
        }
        return $list;
    }


    public function deleteUseappCache(int|string $uniacid){
        $list = AppsPlugin::where('uniacid',$uniacid)->get()->toArray();
        foreach($list as $v){
            $this->deleteAppPluginCache($uniacid,$v['plugin']);
        }
    }

    

    /**
     * 查询应用使用某个插件的权限
     */
    public function appUsePluginAuth(int|string $uniacid,string $plugin_key)
    {

        $plugin = $this->get($plugin_key);
        if(empty($plugin)){
            return false;
        }
        if($plugin['commonauth'] == 1){
            return true;
        }     
        
        // 单独的权限
        $isset = $this->appUsePluginStatus($uniacid,$plugin_key);
        if(!empty($isset['status']) && $isset['status'] == 1){
            return true;
        }

        return false;
    }


    /**
     * 查询所有功能的权限
     * @return [ismuchshop,issign,iscard,isucard,isjifen,ismuchpay,isdeduct,ismall,isumcard]
     */
    public function getAllPluginAuth(int|string $uniacid)
    {

        $ismuchshop = $this->appUsePluginAuth($uniacid,$this->plugin_aivideo);

        return [
            'isaivideo' => !empty($isaivideo) ? 1 : 0,
        ];
    }

    /**
     * 设置导航功能
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:appuseplugin")]
    public function setMenu(int|string $uniacid,string $id)
    {
        $menu = $this->listBycache();
        $item = [];
        foreach ($menu as $v) {
            if($v['key'] == $id){
                $item = $v;
                break;
            }
        }
        if(empty($item)){
            statusCode::ERR('功能不存在');
        }
        
        $isauth = $this->appUsePluginAuth($uniacid,$item['key']);
        if(empty($isauth)){
            statusCode::ERR('功能还未开通');
        }
        $isset = AppsPlugin::where('uniacid',$uniacid)->where('plugin',$item['key'])->first();
        if(empty($isset)){
            $indata = [
                'uniacid' => $uniacid,
                'plugin' => $item['key'],
                'ismenu' => 0,
                'status' => 0,
            ];
            $id = AppsPlugin::insertGetId($indata);
            $ismenu = 1;
        }else{
            $id = $isset['id'];
            $ismenu = $isset['ismenu'] == 1 ? 0 : 1;
        }

        AppsPlugin::where('id',$id)->update(['ismenu'=>$ismenu]);
        $message = $ismenu == 1 ? '已设置到左侧导航' : '已取消左侧导航';

        $this->deleteUseappCache($uniacid);

        return [
            'message' => $message,
        ];
    }

    /**
     * 批量处理
     * @param $type 类型
     * @param $data 数据
     */
    #[Avalidate(rules:[
        ['name'=>'type','key' =>0,'rule'=>'in:delete,down,up,reset','message'=>'处理类型不正确'],
    ])]
    public function deal(string $type,string|array $data)
    {
        $data = json_decode($data,true);
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据处理');
        }
        $list = Plugin::whereIn('id',$data)->get();
        $list = $list->toArray();
        if(empty($list)){
            statusCode::ERR('无数据处理');
        }

        if($type == 'delete'){
            Plugin::whereIn('id',$data)->delete();
        }elseif($type == 'down'){
            Plugin::whereIn('id',$data)->update(['status'=>1]);
        }elseif($type == 'up'){
            Plugin::whereIn('id',$data)->update(['status'=>0]);
        }
        foreach($list as $v){
            $this->deleteCache($v['key']);
        }

        $this->deleteListCache();
        $this->util->clearCache('*:appuseplugin');

        return [
            'message' => '已处理',
            'data' => [],
        ];
    }



    /**
     * 添加编辑应用
     * @param $adminid 管理员id
     * @param $jsondata 编辑的数据
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员数据不正确'],
    ])]
    public function add(int|string $adminid,string|array $jsondata){
        $admin = $this->adminServer->getAdmin($adminid);
        if(empty($admin)){
            statusCode::ERR('无管理员数据');
        }

        if(is_string($jsondata)){
            $data = json_decode($jsondata,true);
        }else{
            $data = $jsondata;
        }
        if(empty($data) || !is_array($data)){
            statusCode::ERR('数据错误');
        }

        if(empty($data['name'])){
            statusCode::ERR('请填写名称');
        }
        $key = !empty($data['key']) ? $data['key'] : '';
        if(empty($key)){
            statusCode::ERR('请填写标识');
        }

        if(!empty($data['id'])){
            $info = Plugin::find($data['id']);
            if(empty($info['id'])){
                statusCode::ERR('数据不存在');
            }
            if($info['key'] != $data['key']){
                statusCode::ERR('标识不可修改');
            }
        }else{
            $info = Plugin::where('key',$key)->first();
            if(!empty($info['id'])){
                statusCode::ERR('标识已经被占用了，请换一个');
            }
        }
        
        $images = '';
        if(!empty($data['images'] && is_array($data['images']))){
            $images = json_encode($data['images'],JSON_UNESCAPED_UNICODE);
        }

        $indata = [
            'name' => $data['name'],
            'key' => $data['key'],
            'status' => $data['status'] ?? 0,
            'adminid' => $admin['id'],
            'detail' => !empty($data['detail']) ? base64_encode($data['detail']) : '',
            //'isauth' => $data['isauth'] ?? 0,
            //'useday' => $data['useday'] ?? 0,
            'price' => $data['price'] ?? 0,
            'number' => $data['number'] ?? 0,
            'commonauth' => $data['commonauth'] ?? 0,
            'ishide' => $data['ishide'] ?? 0,
            'desc' => $data['desc'] ?? '',
            'path' => $data['path'] ?? '',
            'thumb' => $data['thumb'] ?? '',
            'images' => $images,
        ];

        if(!empty($info['id'])){
            $rs = Plugin::where('id',$info['id'])->update($indata);
            $id = $info['id'];
        }else{
            $id = Plugin::insertGetId($indata);
            $rs = $id;
        }
        if(!$rs){
            statusCode::ERR('数据更新失败');
        }

        $this->deleteCache($data['key']);
        $this->deleteListCache();
        $this->util->clearCache('*:appuseplugin');

        return [
            'id' => $id,
        ];
    }
    


    
    /**
     * 导入默认数据
     * isauth 是否需要授权 0不需要所有应用可以使用，1需要对应用授权
     * status 状态 
     * number 数量
     * path 路径
     * shopauth 是否店铺插件。0是，1不是，0才在店铺内显示
     * ishide 是否隐藏 0否 1是 隐藏后在功能栏内不可见，用于定制的功能
     * desc 描述
     * icon 图标
     */
    public function loadTemp(string|int $adminid)
    {
        $list = $this->getTempPlugins();

        foreach($list as $v){
            $isset = Plugin::where('key',$v['id'])->first();
            if(empty($isset['id'])){
                $indata = [
                    'adminid' => $adminid,
                    'name' => $v['name'],
                    'desc' => $v['desc'],
                    'key' => $v['id'],
                    'thumb' => $v['icon'] ?? '',
                    'number' => !empty($v['number']) ? $v['number'] : 0,
                    'path' => $v['path'] ?? '',
                    'detail' => !empty($v['desc']) ? base64_encode($v['desc']) : '',
                    'ishide' => $v['ishide'] ?? 0,
                    'status' => $v['status'] ?? 0,
                    'isauth' => $v['isauth'] ?? 0,
                ];
                Plugin::insert($indata);
            }
            $this->deleteCache($v['id']);
        }

        $this->deleteListCache();
        $this->util->clearCache('*:appuseplugin');

        return [
            'message' => '已导入'
        ];
    }

    public function getTempPlugins(): array
    {
        return [
            [
                'id' => 'plugin_aivideo',
                'name' => 'AI视频',
                'desc' => 'AI视频',
                'icon' => 'mdi:application-brackets-outline',
                'isauth' => 1,
                'status' => 0,
                'number' => 9999,
                'path' => '/aivideo/index',
            ],
        ];
    }


    public function structItem(array $v){
        $thumb = '';
        if(!empty($v['thumb'])){
            $thumb = Util::tomedia(0,$v['thumb']);
        }

        $images = [];
        if(!empty($v['images'])){
            $images = json_decode($v['images'],true);
        }
        $images_url = [];
        if(!empty($images)){
            foreach($images as $vv){
                $images_url[] = Util::tomedia(0,$vv);
            }
        }

        $detail = '';
        if(!empty($v['detail'])){
            $detail = base64_decode($v['detail']);
        }

        
        $item = [
            'id' => $v['id'],
            'name' => $v['name'],
            'key' => $v['key'],
            'price' => $v['price'],
            'status' => $v['status'],
            'useday' => $v['useday'],
            'desc' => $v['desc'],
            'path' => $v['path'],
            'isauth' => $v['isauth'],
            'commonauth' => !empty($v['commonauth']) ? 1 : 0,
            'authstr' => $v['isauth'] == 1 ? '需授权' : '无需授权',
            'thumb_url' => $thumb,
            'thumb' => $v['thumb'],
            'number' => $v['number'],
            'detail' => $detail,
            'created_at' => $v['created_at'],
            'statusstr' => $v['status'] == 1 ? '已下架' : '正常',
            'ishide' => $v['ishide'],
            'images' => $images,
            'images_url' => $images_url,
        ];
        return $item;
    }


}
