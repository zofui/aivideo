<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use Hyperf\Contract\SessionInterface;
use Psr\Container\ContainerInterface;

use App\Server\Site\AdminServer;
use App\Server\Site\PluginServer;
use App\Server\Data\MsgAdminServer;
use App\Server\Settings\SettingServer;
use App\Server\Com\StorageUsageServer;

use App\Common\StatusCode;
use App\Common\Util;

use App\Annotation\Avalidate;

use App\Model\Site\App as Apps;
use App\Model\Site\AppsAccount;
use App\Model\Site\AppsPlugin;
use App\Model\Admin\Admin;
use App\Model\Site\AppsAddlog;
use App\Model\Site\AppsModule;
use App\Model\Site\Module;

use Hyperf\DbConnection\Db;

class AppsServer
{

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected PluginServer $pluginServer;
    
    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected MsgAdminServer $msgAdminServer;

    #[Inject]
    protected StorageUsageServer $storageUsageServer;

    /**
     * 使用管理员sever
     * 不使用注入是防止循环注入
     */
    public function getAdminServer(){
        return $this->container->get(AdminServer::class);
    }

    /**
     * 列表
     * @param $adminid 添加应用的管理员id
     * @param $data[pagenum,pagesize,name]
     */
    public function getList(int $adminid,array $data) : array
    {
        $adminServer = $this->getAdminServer();
        $admin = $adminServer->getAdmin($adminid);
        if($admin['type'] == $adminServer::$agentAdmin){
            $data['adminid'] = $admin['id'];
        }
        $query = Apps::orderBy('id', 'desc');

        if(!empty($data['status'])){
            if($data['status'] == 1){
                $query->where('status',0);
            }elseif($data['status'] == 2){
                $query->where('status',1);
            }elseif($data['status'] == 3){
                $query->where('unset',1);
            }
        }else{
            $query->where('unset',0);
        }

        if (!empty($data['adminid'])){
            $query->where('adminid', $data['adminid']);
        }
        if (!empty($data['username'])){
            $query->where('username', $data['username']);
        }
        if (!empty($data['name'])){
            $query->where('name', $data['name']);
        }
        if (!empty($data['tel'])){
            $query->where('tel', $data['tel']);
        }
        if (!empty($data['endstatus']) && $data['endstatus'] == 1){
            $query->where(function($queryin){
                $queryin->where('endtime', '>', time())->orWhere('endtime',0);
            });
        }
        if (!empty($data['endstatus']) && $data['endstatus'] == 2){
            $query->where(function($queryin){
                $queryin->where('endtime', '<', time())->where('endtime','>',0);
            });
        }
        if (!empty($data['auth'])){
            $inlist = AppsPlugin::where('plugin',$data['auth'])->get()->toArray();
            $idlist = [-1];
            if(!empty($inlist)){
                $idlist = array_column($inlist,'uniacid');
            }
            $query->whereIn('id',$idlist);
        }

        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        $usageMap = $this->storageUsageServer->usageMap(array_column($rs['data'] ?? [], 'id'));

        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $k => $v) {
                $list[] = $this->filerAppslist($v, $usageMap[(int) $v['id']] ?? []);
            }
        }
        return [
            'total' => $rs['total'],
            'list' => $list,
        ];
    }

    public function recalcStorage(int $adminid, int|string $uniacid): array
    {
        $app = $this->getApps($uniacid);
        if (empty($app['id'])) {
            statusCode::ERR('应用数据不存在');
        }
        if (!$this->checkAppsAuthToAdmin($adminid, $uniacid)) {
            statusCode::ERR('无权限处理');
        }

        return $this->storageUsageServer->recalculate((int) $uniacid);
    }

    public function recalcAllStorage(int $adminid): array
    {
        $adminServer = $this->getAdminServer();
        $admin = $adminServer->getAdmin($adminid);
        $query = Apps::where('unset', 0);
        if ($admin['type'] == $adminServer::$agentAdmin) {
            $query->where('adminid', $adminid);
        }

        $ids = $query->pluck('id')->toArray();
        $updated = 0;
        $failed = 0;
        foreach ($ids as $id) {
            try {
                $this->storageUsageServer->recalculate((int) $id);
                ++$updated;
            } catch (\Throwable $e) {
                ++$failed;
            }
        }

        return [
            'updated' => $updated,
            'failed' => $failed,
        ];
    }



    /**
     * 批量处理设备
     * @param $type 类型
     * @param $data 数据
     */
    #[Avalidate(rules:[
        ['name'=>'type','key' =>1,'rule'=>'in:delete,down,up,reset,edit','message'=>'处理类型不正确'],
    ])]
    public function dealApps(string|int $adminid,string $type,string|array $data)
    {
        $data = json_decode($data,true);
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据处理');
        }
        $list = Apps::whereIn('id',$data)->get();
        if(empty($list)){
            statusCode::ERR('无数据处理');
        }
        $slist = $list->toArray();
        foreach ($slist as $v) {
            $rs = $this->checkAppsAuthToAdmin($adminid,$v['id']);
            if(!$rs){
                statusCode::ERR('无权限处理');
            }
        }
        if($type == 'delete'){
            foreach ($slist as $v) {
                $this->delete($adminid,$v['id']);
            }
        }elseif($type == 'down'){
            Apps::whereIn('id',$data)->update(['status'=>1]);
        }elseif($type == 'up'){
            Apps::whereIn('id',$data)->update(['status'=>0]);
        }elseif($type == 'reset'){
            Apps::whereIn('id',$data)->update(['unset'=>0]);
        }
        foreach ($slist as $v) {
            $this->deleteCache($v['id']);
        }
        return [
            'message' => '已处理',
            'data' => [],
        ];
    }


    /**
     * 编辑应用
     */
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'name','key' =>1, 'rule' => 'required','message'=>'名称不正确'],
        ['name' => 'headimg','key' =>2, 'rule' => 'required','message'=>'头像不正确'],
    ])]
    public function editBasicInfo($uniacid,$name,$headimg){
        $update = [
            'name' => $name,
            'headimg' => $headimg,
        ];
        Apps::where('id',$uniacid)->update($update);
        $this->deleteCache($uniacid);
        return true;
    }




    /**
     * 删除应用
     * @param $adminid 管理员id
     * @param $id 应用id
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "0:apps:#{id}")]
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
        ['name' => 'id','key' =>1, 'rule' => 'integer','message'=>'设备id不正确'],
    ])]
    public function delete($adminid,$id){
        $app = $this->getApps($id);
        $bindadminlist = $this->getAdminByApp($id);
        if(empty($app['id'])){
            statusCode::ERR('数据不存在');
        }
        
        $adminServer = $this->getAdminServer();
        $admin = $adminServer->getAdmin($adminid);

        // 非超级管理员不可删除应用
        if($admin['type'] != $adminServer::$superAdmin){
            statusCode::ERR('无权限删除');
        }

        if($app['unset'] == 1){
            if($admin['type'] != $adminServer::$superAdmin && strtotime($app['created_at']) <= time()-3600*24*30 ){
                statusCode::ERR('创建超过30天的应用不可彻底删除');
            }
            Apps::where('id',$app['id'])->delete();
            AppsAccount::where('uniacid',$id)->delete();
            AppsPlugin::where('uniacid',$id)->delete();

            // 删除缓存
            $this->deleteCache_getAdminByApp($id);
            $this->deleteCache_auth($id);

            // 删除账户绑定的缓存
            if(!empty($bindadminlist)){
                foreach ($bindadminlist as $v) {
                    $this->deleteCache_getAppbyAdmin($v['adminid']);
                }
            }
        }else{
            Apps::where('id',$app['id'])->update(['unset'=>1]);
        }
 
        return [
            'message' => '已删除',
        ];
    }
    
    /**
     * 恢复
     * @param $adminid 管理员id
     * @param $id 设备id
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "0:apps:#{id}")]
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'adminid不正确'],
        ['name' => 'id','key' =>1, 'rule' => 'integer','message'=>'设备id不正确'],
    ])]
    public function reset($adminid,$id){
        $app = $this->getApps($id);
        if(empty($app['id'])){
            statusCode::ERR('数据不存在');
        }

        $rs = $this->checkAppsAuthToAdmin($adminid,$id);
        if(!$rs){
            statusCode::ERR('无权限处理');
        }

        Apps::where('id',$app['id'])->update(['unset'=>0]);
        return [
            'message' => '已恢复',
        ];
    }

    /**
     * 应用管理员初始化添加应用
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员数据不正确'],
    ])]
    public function adminAddApp(int|string $adminid,array $data)
    {
        $indata = [
            'name' => !empty($data['name']) ? $data['name'] : '',
            'tel' => !empty($data['tel']) ? $data['tel'] : '',
            'adminid' => $adminid,
            'account' => [$adminid],
        ];
        if(empty($indata['name'])){
            statusCode::ERR('未设置名称');
        }
        $admin = $this->getAdminServer()->getAdmin($adminid);
        if(empty($admin)){
            statusCode::ERR('管理员数据不正确');
        }
        if(!in_array($admin['type'],[AdminServer::$appAdmin,AdminServer::$agentAdmin,AdminServer::$superAdmin])){
            statusCode::ERR('无添加权限');
        }

        $isadded = Apps::where('adminid',$adminid)->first();
        if(!empty($isadded['id'])){
            statusCode::ERR('你已经添加过应用了，不可再添加');
        }

        $siteset = $this->settingServer->getSettings(0,'siteset');
        $day = !empty($siteset['appuseday']) && $siteset['appuseday'] > 0 ? $siteset['appuseday'] : 7;
        if($day > 0){
            $indata['endtime'] = time() + $day*3600*24;
        }
        $id = $this->addAppData(0,$indata);

        // 删除缓存
        $this->pluginServer->deleteUseappCache($id);

        $this->deleteCache($id);
        $this->deleteCache_getAdminByApp($id);
        $this->deleteCache_auth($id);

        return $id;
    }


    /**
     * 站点管理员和代理添加编辑应用
     * @param $adminid 管理员id
     * @param $jsondata 编辑的数据
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员数据不正确'],
    ])]
    public function addApp($adminid,$jsondata)
    {
        try{
            $res = Db::transaction(function() use ($adminid,$jsondata) {
                $adminServer = $this->getAdminServer();
                $admin = Admin::where('id',$adminid)->lockforupdate()->first();
                if(empty($admin['id'])){
                    statusCode::ERR('无管理员数据');
                }
                if(!in_array($admin['type'],[$adminServer::$agentAdmin,$adminServer::$superAdmin])){
                    statusCode::ERR('无处理权限');
                }
                
                if(is_array($jsondata)){
                    $data = $jsondata;
                }else{
                    $data = json_decode($jsondata,true);
                }
                if(empty($data) || !is_array($data)){
                    statusCode::ERR('数据错误');
                }
                $id = isset($data['id']) ? intval($data['id']) : 0;
                if($id > 0){
                    $appinfo = $this->getApps($data['id']);
                    if(!$appinfo['id']){
                        statusCode::ERR('应用数据不存在');
                    }
        
                    $rs = $this->checkAppsAuthToAdmin($adminid,$id);
                    if(!$rs){
                        statusCode::ERR('无权限处理');
                    }
                }else{
                    // 判断可添加的权限
                    if(in_array($admin['type'],[$adminServer::$agentAdmin])){
                        $appnum = isset($admin['appnum']) && $admin['appnum'] > 0 ? $admin['appnum'] : 0;
                        if($appnum <= 0){
                            statusCode::ERR('应用数量已用完');
                        }
                    }
                }
                
                $indata = [
                    'name' => !empty($data['name']) ? $data['name'] : '',
                    'tel' => !empty($data['tel']) ? $data['tel'] : '',
                    'remark' => !empty($data['remark']) ? $data['remark'] : '',
                    'headimg' => !empty($data['headimg']) ? $data['headimg'] : '',
                    'status' => $data['status'],
                    'adminid' => $admin['id'],
                    'account' => $data['account'] ?? [],
                ];
                if($admin['type'] == $adminServer::$superAdmin){
                    //$indata['endtime'] = !empty($data['endtime']) ? strtotime($data['endtime']) : 0;
                }
                // 代理添加
                if($admin['type'] == $adminServer::$agentAdmin && empty($id)){
                    //$indata['endtime'] = strtotime('+1 year', time());
                }

                $this->addAppData($id,$indata);

                // 代理添加
                if($admin['type'] == $adminServer::$agentAdmin && empty($id)){
                    Admin::where('id',$admin['id'])->decrement('appnum');
                    $logarr = [
                        'uniacid' => $id,
                        'adminid' => $admin['id'],
                    ];
                    AppsAddlog::insert($logarr);
                }
                
                // 站点管理员才能给他处理插件
                if(in_array($admin['type'],[$adminServer::$superAdmin])){

                    // 额外使用的插件
                    $idlist = [];
                    if(!empty($data['pluginid']) && is_array($data['pluginid'])){
                        foreach ($data['pluginid'] as $v) {
                            $isset = AppsPlugin::where(['plugin'=>$v,'uniacid'=>$id])->first();
                            if(!empty($isset['id'])){
                                AppsPlugin::where('id',$isset['id'])->update(['status'=>1]);
                                $inid = $isset['id'];
                            }else{
                                $indatalist = [
                                    'uniacid' => $id,
                                    'plugin' => $v,
                                    'status' => 1,
                                ];
                                $inid = AppsPlugin::insertGetId($indatalist);
                            }
                            $idlist[] = $inid;
                        }
                    }
                    AppsPlugin::where('uniacid',$id)->whereNotIn('id',$idlist)->update(['status'=>0]);

                }
        
                // 删除缓存
                $this->pluginServer->deleteUseappCache($id);
        
                $this->deleteCache($id);
                $this->deleteCache_getAdminByApp($id);
                $this->deleteCache_auth($id);

                return $id;
            });
            return [
                'id' => $res,
            ];
        }catch(\Exception $e){
            statusCode::ERR($e->getMessage());
        }
    }
    

    public function addAppData($id,$data){
        $indata = [
            'name' => !empty($data['name']) ? $data['name'] : '',
            'tel' => !empty($data['tel']) ? $data['tel'] : '',
            'remark' => !empty($data['remark']) ? $data['remark'] : '',
            'headimg' => !empty($data['headimg']) ? $data['headimg'] : '',
            'status' => $data['status'] ?? 0,
        ];
        if(empty($indata['name'])){
            statusCode::ERR('未设置名称');
        }
        if(empty($data['adminid'])){
            statusCode::ERR('管理员账户不正确');
        }
        $motheradminid = 0;
        
        if($id > 0){
            $isset = Apps::where(['name'=>$indata['name']])
            ->where('id','!=',$id)
            ->first();
            if(!empty($isset['id'])){
                statusCode::ERR('名称已被占用，请换一个');
            }
            $rs = Apps::where('id',$id)->update($indata);
            $appinfo = $this->getApps($id);
            $motheradminid = $appinfo['adminid'];
        }else{
            $isset = Apps::where(['name'=>$indata['name']])->first();
            if(!empty($isset['id'])){
                statusCode::ERR('名称已被占用，请换一个');
            }
            $indata['adminid'] = $data['adminid'];
            $motheradminid = $indata['adminid'];

            $id = Apps::insertGetId($indata);
            $rs =$id;
        }
        if(!$rs){
            statusCode::ERR('数据更新失败');
        }
        
        $idlist = [];
        $indatalist = [];
        if(!empty($data['account']) && is_array($data['account'])){
            foreach ($data['account'] as $v) {
                $idlist[] = $v;
                $isset = AppsAccount::where(['adminid'=>$v,'uniacid'=>$id])->first();
                if(!empty($isset['id'])){
                    continue;
                }
                $indatalist[] = [
                    'uniacid' => $id,
                    'adminid' => $v,
                ];
            }
            AppsAccount::insert($indatalist);

            // 删除缓存
            foreach ($data['account'] as $v) {
                $this->deleteCache_getAppbyAdmin($v);
            }
        }
        AppsAccount::where('uniacid',$id)->whereNotIn('adminid',$idlist)->delete();
        return $id;
    }




    /**
     * 查询应用
     * @param $id 应用id
     * @return array
     */
    #[Avalidate(rules:[
        ['name'=>'id','key'=>0,'rule'=>'integer','message'=>'应用id不正确'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "apps:#{id}",ttl:864000)]
    public function getApps(string|int $id){
        $dev = Apps::find($id);
        if(empty($dev['id'])){
            statusCode::ERR('应用数据不存在');
        }
        $this->deleteCache($id);
        return $dev->toArray();
    }

    public function get(string|int $id){
        return $this->getApps($id);
    }

    /**
     * 删除缓存
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "apps:#{id}")]
    #[Avalidate(rules:[
        ['name' => 'id','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function deleteCache($id){
        return $id;
    }


    /**
     * 验证管理员权限
     * @param $adminid 管理员id
     * @param $id 应用id
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
        ['name' => 'id','key' =>1, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function checkAppsAuthToAdmin($adminid,$id): bool
    {
        $server = $this->getAdminServer();
        $admin = $server->getAdmin($adminid);
        if($admin['type'] == $server::$superAdmin){
            return true;
        }
        $app = $this->getApps($id);
        if($app['adminid'] == $adminid){
            return true;
        }
        return false;
    }


    
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "0:adminbyapp:#{uniacid}")]
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function deleteCache_getAdminByApp($uniacid){
        return $uniacid;
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "0:appbyadmin:#{adminid}")]
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
    ])]
    public function deleteCache_getAppbyAdmin($adminid){
        return $adminid;
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "0:appsauth:#{uniacid}")]
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function deleteCache_auth($uniacid){
        return $uniacid;
    }

    /**
     * 查询应用账户
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "0:adminbyapp:#{uniacid}",ttl:864000)]
    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function getAdminByApp($uniacid){
        $list = AppsAccount::where('uniacid',$uniacid)->get();
        if(empty($list)){
            return [];
        }
        return $list->toArray();
    }
    

    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "0:appbyadmin:#{adminid}",ttl:864000)]
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
    ])]
    public function getAppbyAdmin(string|int $adminid): array
    {
        $list = AppsAccount::where('adminid',$adminid)->get();
        if(empty($list)){
            return [];
        }
        return $list->toArray();
    }
    



    /**
     * 管理员可使用的应用
     * @param $adminid 管理员id
     * @return array
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0,'rule' => 'integer','message'=>'管理员id不正确'],
    ])]
    public function getUseAppinfo(string|int $adminid) : array
    {
        $appinfo = [
            'id' => 0,
            'name' => '选择应用',
            'headimg' => '',
            'applist' => [],
            'hasmsg' => 0,
            'endstr' => '无',
        ];
        $res = $this->getAppbyAdmin($adminid);
        if(empty($res)){
            return $appinfo;
        }
        foreach ($res as $v) {
            $app = $this->getApps($v['uniacid']);
            $typename = '';
            $endtime = $app['endtime'] > 0 ? date('Y-m-d H:i',$app['endtime']) .'到期' : '无期限';

            $unreadmsg = $this->msgAdminServer->getUnreadMsg($v['uniacid']);

            $item = [
                'id' => $app['id'],
                'name' => $app['name'],
                'headimg' => Util::tomedia(0,$app['headimg']),
                'typename' => $typename,
                'endstr' => $endtime,
                'unreadmsg' => $unreadmsg,
            ];
            if(empty($uniacid) || $v['isact'] == 1){
                $uniacid = $v['uniacid'];
                $appinfo = $item;
            }
            $appinfo['applist'][] = $item;
        }
        return $appinfo;
    }

    /**
     * 切换应用
     * @param $adminid 管理员id
     * @param $uniacid 应用id
     * @return void
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
        ['name' => 'uniacid','key' =>1, 'rule' => 'integer','message'=>'应用id不正确'],
    ])]
    public function changeApp(string|int $adminid,string|int $uniacid)
    {
        $app = $this->getApps($uniacid);
        if(empty($app)){
            statusCode::ERR('应用不存在');
        }

        $adminServer = $this->getAdminServer();
        $admin = $adminServer->getAdmin($adminid);
        if(empty($admin)){
            statusCode::ERR('管理员不存在');
        }

        if( in_array($admin['type'],[$adminServer::$superAdmin,$adminServer::$agentAdmin])){
            $applist[] = $uniacid;

            $query = Apps::where('id',$uniacid);
            if($admin['type'] != $adminServer::$superAdmin){
                $query->where('adminid',$adminid);
            }
            $res = $query->first();
            if(empty($res['id'])){
                statusCode::ERR('未找到应用');
            }

            $isset = AppsAccount::where('adminid',$admin['id'])->where('uniacid',$uniacid)->first();
            if(empty($isset['id'])){
                AppsAccount::insert([
                    'uniacid' => $uniacid,
                    'adminid' => $admin['id'],
                ]);
                $this->deleteCache_getAdminByApp($uniacid);
            }
        }else{
            $res = $this->getUseAppinfo($admin['id']);
            if(empty($res['applist'])){
                statusCode::ERR('无可使用的应用');
            }
            $applist = array_column($res['applist'],'id');
        }
        if(in_array($uniacid,$applist)){
            $this->session->set('uniacid',$uniacid);
        }else{
            statusCode::ERR('无可使用的应用');
        }

        AppsAccount::where('adminid',$admin['id'])->where('isact',1)->update(['isact'=>0]);
        AppsAccount::where('adminid',$admin['id'])->where('uniacid',$uniacid)->update(['isact'=>1]);
        $this->deleteCache_getAppbyAdmin($admin['id']);
    }
    
    /**
     * 检索可使用应用列表
     * @param $adminid 管理员id
     * @param $name 名称
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0,'rule' => 'integer','message'=>'管理员id不正确'],
    ])]
    public function getMyApplist(string|int $adminid,string $name='')
    {
        $adminServer = $this->getAdminServer();
        $admin = $adminServer->getAdmin($adminid);
        if(empty($admin)){
            statusCode::ERR('管理员不存在');
        }
        
        $list = [];
        $idlist = [];
        if( in_array($admin['type'],[$adminServer::$superAdmin,$adminServer::$agentAdmin])){
            $query = Apps::where('unset',0)->orderBy('id','desc')->limit(20);
            if(!empty($name)){
                $query->where('name','like','%'.$name.'%');
            }
            if(in_array($admin['type'],[$adminServer::$agentAdmin])){
                $query->where('adminid',$adminid);
            }
            $res = $query->get()->toArray();
            if(!empty($res)){
                foreach($res as $v){
                    $list[] = [
                        'id' => $v['id'],
                        'name' => $v['name'],
                        'headimg' => Util::tomedia(0,$v['headimg']),
                    ];
                    $idlist[] = $v['id'];
                }
            }
        }

        $bindres = $this->getUseAppinfo($admin['id']);
        if(!empty($bindres['applist'])){
            foreach($bindres['applist'] as $v){
                if(
                    !in_array($v['id'],$idlist) && 
                    ((!empty($name) && strpos($v['name'],$name) !== false) || empty($name))
                ){
                    $list[] = $v;
                }
            }
        }

        if(empty($list)){
            statusCode::ERR('未找到应用');
        }
        
        return [
            'list' => $list,
        ];
    }



    public function filerAppslist(array $item, array $storageUsage = []): array
    {
        $statusstr = '正常';
        $usestatus = 1;
        $isend = 0;
        if($item['status'] == 1){
            $statusstr = '已禁用';
            $usestatus = 0;
        }
        if($item['unset'] == 1){
            $statusstr = '已删除';
            $usestatus = 0;
        }
        $account = $accountlist = [];
        $pluginid = $pluginlist = [];

        $rs = $this->getAdminByApp($item['id']);
        if(!empty($rs)){
            $account = array_column($rs,'adminid');
            foreach ($account as $v) {
                $adminServer = $this->getAdminServer();
                $itemin = $adminServer->getAdmin($v);
                $accountlist[] = $itemin['username'] ?? 'id:'.$v;
            }
        }

        $plugins = $this->pluginServer->getAppUsePluginList($item['id']);
        if(!empty($plugins)){
            foreach ($plugins as $v) {
                if($v['status'] == 1){
                    $pluginid[] = $v['key'];
                    $pluginlist[] = $v['name'];
                }
            }
        }

        $adminname = '无';
        if($item['adminid'] > 0){
            $adder = $this->getAdminServer()->getAdmin($item['adminid']);
            if(!empty($adder)) {
                $adminname = $adder['name'].'('.$adder['username'].')';
            }
        }

        $modulelist = [];
        $modules = AppsModule::where('uniacid',$item['id'])->get()->toArray();
        if(!empty($modules)){
            foreach($modules as $v){
                $moduleinfo = Module::where('key',$v['module'])->first();
                if(!empty($moduleinfo['id'])){
                    $modulelist[] = [
                        'key' => $v['module'],
                        'name' => $moduleinfo['name'],
                        'endtime' => !empty($v['endtime']) ? $v['endtime'] : '',
                        'isend' => empty($v['endtime']) || strtotime($v['endtime']) < time() ? 1 : 0,
                    ];
                }
            }
        }

        return [
            'id'  => $item['id'],
            'name'  => $item['name'],
            'status'  => $item['status'],
            'remark'  => $item['remark'],
            'money'  => round((float)$item['money'],2),
            'tel'  => $item['tel'],
            'statusstr' => $statusstr,
            'usestatus' => $usestatus,
            'unset' => $item['unset'] == 1 ? 1 : 0,
            'headimg' => $item['headimg'] ?? '',
            'headimg_url' => !empty($item['headimg']) ? Util::tomedia(0,$item['headimg']) : '',
            'account' => $account,
            'accountlist' => $accountlist,

            'pluginid' => $pluginid,
            'pluginlist' => $pluginlist,
            'modulelist' => $modulelist,
            'adminname' => $adminname,
            'isend' => $isend,
            'storage_used_bytes' => (int) ($storageUsage['platform_used_bytes'] ?? 0),
            'storage_limit_bytes' => (int) ($storageUsage['storage_limit_bytes'] ?? 0),
            'storage_is_full' => !empty($storageUsage['storage_is_full']),
        ];
    }

}
