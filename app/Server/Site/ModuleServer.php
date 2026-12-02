<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Config\Annotation\Value;
use Psr\Container\ContainerInterface;

use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Site\AppsServer;
use App\Server\Settings\SettingServer;

use App\Annotation\Avalidate;
use App\Model\Site\Module;
use App\Model\Site\AppsModule;

use Hyperf\DbConnection\Db;
use App\Model\Site\AppsTryModule;

class ModuleServer
{


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected ContainerInterface $container;

    public function getAppsServer(){
        return $this->container->get(AppsServer::class);
    }



    /**
     * 列表
     * @param $data[pagenum,pagesize,name]
     */
    public function list(array $data,$client='siteadmin') : array
    {
        $query = Module::select();
        if(empty($data['ordby'])){
            $query->orderBy('number', 'desc');
        }
        if(!empty($data['adminid'])){
            $query->where('adminid', $data['adminid']);
        }
        if(!empty($data['id'])){
            $query->where('id', $data['id']);
        }
        if(!empty($data['name'])){
            $query->where('name', $data['name']);
        }
        if(!empty($data['ishide'])){
            if($data['ishide'] == 1){
                $query->where('ishide', 0);
            }
            if($data['ishide'] == 2){
                $query->where('ishide', 1);
            }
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
                $list[] = $this->structItem($v,$client);
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }


    /**
     * 模块价格
     */
    public function modulePrice(string|int $uniacid,string $module_key,$adminid=0){

        if(!empty($uniacid)){
            $appinfo = $this->getAppsServer()->get($uniacid);
            if(empty($appinfo['id'])){
                StatusCode::ERR('应用不存在');
            }
        }
        $module = $this->get($module_key);
        if(empty($module['id'])){
            StatusCode::ERR('模块不存在');
        }

        $setting = $this->settingServer->getSettings(0,'siteset');
        $cutact = 0;
        if($setting['appcut'] > 0 && $setting['appcut'] < 1){
            $cutact = $setting['appcut']*10;
        }
        if(!empty($setting['appcuttime'][0])){
            $start = strtotime($setting['appcuttime'][0]);
            $end = strtotime($setting['appcuttime'][1]);            
            if(time() < $start || time() > $end){
                $cutact = 0;
            }
        }

        $price = !empty($module['price']) ? $module['price'] : 0;
        $oldprice = 0;
        if($cutact > 0){
            $oldprice = $price;
            $price = sprintf('%.2f',$price*$cutact/10);
        }

        $nextprice = !empty($module['nextprice']) ? $module['nextprice'] : 0;
        $oldnextprice = 0;
        if($cutact > 0){
            $oldnextprice = $nextprice;    
            $nextprice = sprintf('%.2f',$nextprice*$cutact/10);
        }

        return [
            'price' => $price,
            'pricestr' => $price > 0 ? ($price*100/100) .'/年' : '￥0',
            'oldprice' => $oldprice*100/100,
            'oldpricestr' => $oldprice > 0 ? '￥'. ($oldprice*100/100) : '',

            'nextprice' => $nextprice,
            'nextpricestr' => $nextprice > 0 ? ($nextprice*100/100) .'/年' : '￥0',
            'oldnextprice' => $oldnextprice,
            'oldnextpricestr' => $oldnextprice > 0 ? ($oldnextprice*100/100) .'/年' : '￥0',

            'cutact' => $cutact,
            'cutstr' => $cutact > 0 ? '限时'.$cutact.'折优惠' : '',
            'module' => $module,
        ];
    }

    /**
     * 查询应用使用的模块列表
     */
    public function getAppModuleList(int|string $uniacid)
    {
        $list = $this->getAppModuleCache($uniacid);
        if(empty($list)){
            return [];
        }
        $newlist = [];
        foreach($list as $v){
            $item = $this->get($v['module']);
            if(empty($item)){
                continue;
            }
            $newlist[] = [
                'thumb_url' => !empty($item['thumb']) ?  $this->util->tomedia(0,$item['thumb']) : '',
                'key' => $item['key'],
                'name' => $item['name'],
                'desc' => $item['desc'],
            ];
        }
        return $newlist;
    }

    /**
     * 检查模块使用权限
     * @param $uniacid 应用id
     * @param $module_key 模块key
     * @return array ['status'=>true,'message'=>''],['status'=>false,'message'=>'']
     */
    public function checkModuleAuth(int|string $uniacid,string $module_key){
        $module = $this->get($module_key);
        if(empty($module['id'])){
            return ['status'=>false,'message'=>'模块不存在'];
        }
        if($module['status'] == 1){
            return ['status'=>false,'message'=>'模块未启用'];
        }

        $list = $this->getAppModuleCache($uniacid);
        if(empty($list)){
            return ['status'=>false,'message'=>'应用未使用模块'];
        }
        $isin = false;
        foreach($list as $v){
            if($v['module'] == $module_key){
                $isin = true;
                if(!empty($v['endtime']) && strtotime($v['endtime']) <= time()){
                    return ['status'=>false,'message'=>'模块使用权限已过期'];
                }
            }
        }
        if(empty($isin)){
            return ['status'=>false,'message'=>'无模块使用权限'];
        }
        return ['status'=>true,'message'=>''];
    }

    
    /**
     * 按缓存查询应用使用的模块列表
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "appmodulelist:#{uniacid}",ttl:864000)]
    public function getAppModuleCache(int|string $uniacid)
    {
        $list = AppsModule::where('uniacid',$uniacid)->get()->toArray();
        if(empty($list)){
            return [];
        }
        return $list;
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "appmodulelist:#{uniacid}")]
    public function deleteAppModuleCache(int|string $uniacid){}


    /**
     * 应用切换模块
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'required','message'=>'应用id不正确'],
        ['name' => 'module_key','key' =>1, 'rule' => 'required','message'=>'模块key不正确'],
    ])]
    public function switchModule(int|string $uniacid,string $module_key)
    {

        $app = $this->getAppsServer()->get($uniacid);
        if(empty($app['id'])){
            statusCode::ERR('应用不存在');
        }
        $module = $this->get($module_key);
        if(empty($module['id'])){
            statusCode::ERR('模块不存在');
        }

        AppsModule::where('uniacid',$uniacid)->update(['isdefault'=>0]);
        AppsModule::where('uniacid',$uniacid)->where('module',$module_key)->update(['isdefault'=>1]);

        $this->deleteAppModuleCache($uniacid);
        return true;
    }


    #[Avalidate(rules:[
        ['name' => 'key','key' =>0, 'rule' => 'required','message'=>'KEY不正确'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "moduleinfo:#{key}",ttl:864000)]
    public function get(string $key){
        $info = Module::where('key',$key)->first();
        if(empty($info['id'])){
            return false;
        }
        return $info->toArray();
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "moduleinfo:#{key}")]
    public function deleteCache(string $key){}


    /**
     * 获取所有模块，功选择使用
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "allmodule",ttl:864000)]
    public function getAll(){
        $list = Module::get()->toArray();
        if(empty($list)){
            return [];
        }
        $newlist = [];
        foreach($list as $v){
            $newlist[] = [
                'key' => $v['key'],
                'name' => $v['name'],
            ];
        }
        $this->deleteAllCache();
        return $newlist;
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "allmodule")]
    public function deleteAllCache(){}


    /**
     * 查询应用使用的模块
     */
    public function getAppUseModule(string|int $uniacid,$countprice=true){

        if(!empty($uniacid)){
            $list = $this->getAppModuleCache($uniacid);
            if(count($list) == 1){
                $useinfo = $list[0];
            }elseif(!empty($list)){
                foreach($list as $v){
                    if($v['isdefault'] == 1){
                        $useinfo = $v;
                        break;
                    }
                }
                if(empty($useinfo)){
                    $useinfo = $list[0];
                }
            }
        }
        if(empty($useinfo)){
            $useinfo = [];
            $module = [];
        }else{
            $module = $this->get($useinfo['module']);
        }
        
        if($countprice && !empty($module['key'])){
            $priceinfo = $this->modulePrice($uniacid,$module['key']);

            // 如果已经买过了，则按续期价
            $isbuyed = AppsTryModule::where('uniacid',$uniacid)->where('module_key',$module['key'])->where('status',1)->first();
            if(!empty($isbuyed['id'])){
                $pricestr = $priceinfo['nextpricestr'];
                $oldpricestr = $priceinfo['oldnextpricestr'];
            }else{
                $pricestr = $priceinfo['pricestr'];
                $oldpricestr = $priceinfo['oldpricestr'];
            }
            $cutstr = $priceinfo['cutstr'];
        }else{
            $pricestr = '';
            $oldpricestr = '';
            $cutstr = '';
        }

        return [
            'module_key' => !empty($useinfo['module']) ? $useinfo['module'] : '',
            'module_name' => !empty($module['name']) ? $module['name'] : '',
            'endtime' => !empty($useinfo['endtime']) ? date('Y-m-d',strtotime($useinfo['endtime'])) : '',
            'isend' => empty($useinfo['endtime']) || strtotime($useinfo['endtime']) < time() ? 1 : 0,
            'pricestr' => $pricestr,
            'oldpricestr' => $oldpricestr,
            'cutstr' => $cutstr,
        ];
    }



    /**
     * 给应用添加试用模块
     */
    public function tryModule(int|string $uniacid,string $module_key){
        $module = Module::where('key',$module_key)->first();
        if(empty($module['id'])){
            statusCode::ERR('模块不存在');
        }
        if(!empty($module['status'])){
            statusCode::ERR('模块未启用');
        }
        if(empty($module['useday']) || $module['useday'] <= 0){
            statusCode::ERR('此模块不可试用');
        }

        $isuse = AppsTryModule::where('uniacid',$uniacid)->where('module_key',$module_key)->first();
        if(!empty($isuse['id'])){
            statusCode::ERR('已试用过此模块，不能多次试用');
        }

        $endtime = date('Y-m-d H:i:s',time() + $module['useday']*3600*24);
        $this->updateModuleToApp($uniacid,$module_key,$endtime);

        $logdata = [
            'uniacid' => $uniacid,
            'module_key' => $module_key,
            'useday' => $module['useday'],
        ];
        AppsTryModule::insert($logdata);

        return true;
    }


    /**
     * 给应用添加或更新模块
     */
    public function updateModuleToApp(string|int $uniacid,string $module,string $endtime){
        if(empty($uniacid)){
            statusCode::ERR('应用id不正确');
        }
        $app = $this->getAppsServer()->get($uniacid);
        if(empty($app['id'])){
            statusCode::ERR('应用不存在');
        }
        if(empty($module)){
            statusCode::ERR('模块不正确');
        }
        $isset = AppsModule::where(['module'=>$module,'uniacid'=>$uniacid])->first();
        $endtime = !empty($endtime) ? date('Y-m-d H:i:s',strtotime($endtime)) : date('Y-m-d H:i:s',time());

        $indatalist = [
            'uniacid' => $uniacid,
            'module' => $module,
            'endtime' => $endtime,
        ];
        if(!empty($isset['id'])){
            $id = $isset['id'];
            AppsModule::where('id',$isset['id'])->update($indatalist);
        }else{
            $id = AppsModule::insertGetId($indatalist);
        }

        $this->deleteAppModuleCache($uniacid);

        return $id;
    }


    /**
     * 批量处理设备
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
        $list = Module::whereIn('id',$data)->get();
        if(empty($list)){
            statusCode::ERR('无数据处理');
        }
        $slist = $list->toArray();
        if(empty($slist)){
            statusCode::ERR('无数据处理');
        }

        if($type == 'delete'){

            Module::whereIn('id',$data)->delete();

        }elseif($type == 'down'){
            Module::whereIn('id',$data)->update(['status'=>1]);
        }elseif($type == 'up'){
            Module::whereIn('id',$data)->update(['status'=>0]);
        }

        foreach($slist as $v){
            $this->deleteCache($v['key']);
        }
        $this->deleteAllCache();

        return [
            'message' => '已处理',
            'data' => [],
        ];
    }



    /**
     * 添加编辑应用
     * @param $jsondata 编辑的数据
     */
    public function add(string|array $jsondata){

        if(is_string($jsondata)){
            $data = json_decode($jsondata,true);
        }else{
            $data = $jsondata;
        }
        if(empty($data) || !is_array($data)){
            statusCode::ERR('数据错误');
        }

        if(empty($data['name'])){
            statusCode::ERR('未设置名称');
        }
        if(empty($data['key'])){
            statusCode::ERR('未设置模块标识');
        }
        if(mb_strlen($data['key']) > 32){
            statusCode::ERR('模块标识长度不能超过32个字符');
        }
        if(mb_strlen($data['desc']) > 120){
            statusCode::ERR('模块描述长度不能超过120个字符');
        }
        if(mb_strlen($data['features']) > 125){
            statusCode::ERR('模块功能长度不能超过125个字符');
        }
        if(!empty($data['tag']) && mb_strlen($data['tag']) > 32){
            statusCode::ERR('模块标签长度不能超过32个字符');
        }

        $id = isset($data['id']) ? intval($data['id']) : 0;
        if($id > 0){
            $info = Module::where('id',$id)->first();
            if(empty($info['id'])){
                statusCode::ERR('数据不存在');
            }
        }else{
            $isset = Module::where('key',$data['key'])->first();
            if(!empty($isset['id'])){
                statusCode::ERR('模块标识已存在');
            }
        }
        
        $indata = [
            'name' => !empty($data['name']) ? $data['name'] : '',
            'key' => !empty($data['key']) ? $data['key'] : '',
            'desc' => !empty($data['desc']) ? $data['desc'] : '',
            'status' => $data['status'] ?? 0,
            'price' => $data['price'] ?? 0,
            'oldprice' => $data['oldprice'] ?? 0,
            'nextprice' => $data['nextprice'] ?? 0,
            'useday' => $data['useday'] ?? 0,
            'unit' => !empty($data['unit']) ? $data['unit'] : '',
            'thumb' => $data['thumb'] ?? '',
            'qrcode' => $data['qrcode'] ?? '',
            'ishide' => $data['ishide'] ?? 0,
            'features' => $data['features'] ?? '',
            'tag' => $data['tag'] ?? '',
            'number' => $data['number'] ?? 0,
            'istop' => $data['istop'] ?? '',
        ];
        
        if($id > 0){
            unset($indata['key']);
            $rs = Module::where('id',$info['id'])->update($indata);
        }else{
            $id = Module::insertGetId($indata);
            $rs = $id;
        }
        if(!$rs){
            statusCode::ERR('数据更新失败');
        }

        $this->deleteCache($data['key']);
        $this->deleteAllCache();
        
        return $id;
    }



    public function structItem(array $v,$client=''){
        if($client == 'siteadmin'){
            $data = $v;
            $data['unit'] = $v['unit'] ?? '/年';
        }else{
            $features = !empty($v['features']) ? explode(' ',$v['features']) : [];
            $data = [
                'key' => $v['key'],
                'name' => $v['name'],
                'desc' => $v['desc'],
                'useday' => $v['useday'] ?? 0,
                'unit' => $v['unit'] ?? '/年',
                'tag' => $v['tag'] ?? '',
                'features' => $features,
                'oldprice' => $v['oldprice'] ?? 0,
            ];
            $priceinfo = $this->modulePrice(0,$v['key']);
            $data['price'] = $priceinfo['price'];
            $data['nextprice'] = $priceinfo['nextprice'];
            $data['oldnextprice'] = $priceinfo['oldnextprice'];

            $data['cutstr'] = $priceinfo['cutstr'];
        }

        $data['thumb_url'] = !empty($v['thumb']) ?  $this->util->tomedia(0,$v['thumb']) : '';
        $data['qrcode_url'] = !empty($v['qrcode']) ? $this->util->tomedia(0,$v['qrcode']) : '';

        return $data;
    }


}