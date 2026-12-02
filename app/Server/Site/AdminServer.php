<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Contract\SessionInterface;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use Psr\Container\ContainerInterface;

use App\Model\Admin\App;
use App\Model\Admin\AdminLoginlog;
use App\Model\Admin\Admin;
use App\Model\Admin\MessageLog;

use App\Server\Com\RouterServer;
use App\Server\Site\AppsServer;
use App\Server\Settings\SettingServer;

use App\Server\Message\EmailServer;

use App\Common\Captcha;
use App\Common\StatusCode;
use App\Common\Util;
use App\Annotation\Avalidate;

use Hyperf\Redis\Redis;

class AdminServer
{


    #[Inject]
    protected SessionInterface $session;
    
    #[Inject()]
    protected Captcha $captcha;
    
    #[Inject()]
    protected Util $Util;

    #[Inject()]
    protected RouterServer $routerServer;
    
    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected Redis $redis;

    #[Inject]
    protected EmailServer $emailServer;

    #[Inject]
    protected SettingServer $settingServer;

    public function getAppServer(){
        return $this->container->get(AppsServer::class);
    }

    /**
     * 管理员类型
     */
    public $admintype = [
        ['value'=>5,'label'=>'应用员工'],
        ['value'=>10,'label'=>'应用管理员'],
        //['value'=>20,'label'=>'代理合伙人'],
        ['value'=>30,'label'=>'站点管理员'],
    ];

    // 可管理全部应用
    public static $superAdmin = 30;

    // 管理他自己添加的
    public static $agentAdmin = 20;

    //管理对应的
    public static $appAdmin = 10;

    //管理对应的
    public static $basicAdmin = 5;

    
    #[Avalidate(rules:[
        ['name' => 'type','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
    ])]
    public function changeRoutertype(int|string $adminid)
    {
        $admin = $this->getAdmin($adminid);
        if(!in_array($admin['type'],[self::$agentAdmin,self::$superAdmin])){
            statusCode::ERR('无权限');
        }
        $usetype = !empty($admin['usetype']) ? 0 : 1;

        Admin::where('id',$admin['id'])->update(['usetype'=>$usetype]);
        $this->deleteCache($admin['id']);
        
        return [
            'usetype' => $usetype,
        ];
    }
    
    /**
     * 获取可管理的管理员类型
     * @param $type 管理员类型
     * @return array
     */
    #[Avalidate(rules:[
        ['name' => 'type','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
    ])]
    public function getadmintype($adminid) : array
    {
        $admin = $this->getAdmin($adminid);
        if(empty($admin)){
            return [];
        }
        $list = [];
        if($admin['type'] == self::$superAdmin){
            $list = $this->admintype;
        }elseif($admin['type'] == self::$agentAdmin){
            $list[] = $this->admintype[0];
            $list[] = $this->admintype[1];
        }elseif($admin['type'] == self::$appAdmin){
            $list[] = $this->admintype[0];
        }
        return $list;
    }
    

    public function getAdminList(int $adminid,array $data) : array
    {
        $admin = $this->getAdmin($adminid);
        if($admin['type'] != self::$superAdmin){
            $data['adminid'] = $adminid;
        }

        $query = Admin::orderBy('id', 'desc');
        if (!empty($data['adminid'])){
            $query->where('adminid', $data['adminid']);
        }
        if (!empty($data['username'])){
            $query->where('username', '=', $data['username']);
        }
        if (!empty($data['name'])){
            $query->where('name', '=', $data['name']);
        }
        if (!empty($data['type'])){
            $query->where('type', '=', $data['type']);
        }
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();

        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $k => $v) {
                $list[] = $this->filerAdminlist($v);
            }
        }
        return [
            'total' => $rs['total'],
            'list' => $list,
        ];
    }

    /**
     * 选择管理员用列表
     */
    public function useAdminlist($adminid) : array
    {   
        $admin = $this->getAdmin($adminid);
        $query = Admin::where('status',0);
        if($admin['type'] != self::$superAdmin){
            $query->where('adminid',$adminid);
        }

        $list = $query->select('id as value','username as label','name')->get();
        return !empty($list) ? $list->toArray() : [];
    }



    /**
     * 登录
     * @param $username 账户
     * @param $password 密码
     * @param $verify 验证码
     */
    #[Avalidate(rules:[
        ['name' => 'username','key' =>0, 'rule' => 'required','message'=>'未输入账户'],
        ['name' => 'password','key' =>1, 'rule' => 'required','message'=>'未输入密码'],
        ['name' => 'verify','key' =>2, 'rule' => 'required','message'=>'未输入验证码'],
    ])]
    public function loginin($username,$password,$verify) : Array
    {
        $this->checkLoginLog($username);
        $logid = $this->loginLog(0,$username,0);

        if(empty($verify)){
            StatusCode::ERR('无验证码数据');
        }
        $rs = $this->captcha->check($verify);
        if(!$rs){
            statusCode::ERR('验证码不正确');
        }

        $admin = Admin::where(['username'=>$username])->first();
        if(empty($admin['id'])){
            statusCode::ERR('账户错误');
        }
        if(!password_verify($password, $admin['password'])){
            statusCode::ERR('密码不正确');
        }
        $admin = $admin->toArray();

        // 更新adminid
        AdminLoginlog::where('id',$logid)->update(['adminid'=>$admin['id']]);

        if($admin['type'] != self::$superAdmin && $admin['status'] == 1){
            statusCode::ERR('账户已被禁用');
        }
        if($admin['type'] != self::$superAdmin && !empty($admin['endtime']) && strtotime($admin['endtime']) <= time()){
            statusCode::ERR('账户已过期');
        }

        // 自动使用应用
        $uniacid = 0;
        $appinfo = $this->getAppServer()->getUseAppinfo($admin['id']);
        if(!empty($appinfo['id'])){
            $this->session->set('uniacid',$appinfo['id']);
            $uniacid = $appinfo['id'];
        }
        
        $route = $this->routerServer->getRouter($uniacid,$admin['id']);
        $adminsess = [
            'id' => $admin['id'],
            'username' => $admin['username'],
            'status' => $admin['status'],
            'type' => $admin['type'],
            'name' => $admin['name'],
            'tel' => $admin['tel'],
            'usetype' => $admin['usetype'],
        ];
        $this->session->set('admin',$adminsess);

        // 更新登录状态
        AdminLoginlog::where('id',$logid)->update(['status'=>1]);

        $showinfo = $this->showAdminInfo($admin['id']);

        return [
            'userinfo' => $showinfo,
            'appinfo' => $appinfo,
            'routers' => $route,
        ];
        
    }

    /**
     * 登录记录
     * @param $adminid 管理员id
     * @return array
     */
    public function showAdminInfo(int|string $adminid) : array
    {
        $admin = $this->getAdmin($adminid);
        return [
            'username' => $admin['username'],
            'name' => $admin['name'] ? $admin['name'] : '',
            'issiteadmin' => in_array($admin['type'],[self::$superAdmin]) ? 1 : 0,
            'isagentadmin' => in_array($admin['type'],[self::$agentAdmin]) ? 1 : 0,
            'routertype' => !empty($admin['usetype']) ? 1 : 0,
            'adminlevel' => !empty($admin['type']) ? $admin['type'] : 0,
        ];
    }

    /**
     * 登录记录
     * @param $adminid 登录账户id
     * @param $username 登录账户
     * @param $status 登录状态 0登录失败 1登录成功
     * @return int
     */
    public function loginLog($adminid,$username,$status) : int
    {
        $log = [
            'ip' => $this->Util->getIp(),
            'status' => $status,
            'username' => $username,
            'adminid' => $adminid,
        ];
        return AdminLoginlog::insertGetId($log);
    }


    /**
     * 删除登录记录
     * @param $id 登录记录的id
     * @return void
     */
    #[Avalidate(rules:[
        ['name' => 'id','key' =>0, 'rule' => 'required','message'=>'登录记录id不正确'],
    ])]
    public function deleteLoginlog($id) : void
    {
        AdminLoginlog::where('id',$id)->delete();
    }
    

    /**
     * 查询登录记录
     * @param $adminid 管理员id
     * @param $data
     * @return array
     */
    public function getLoginlog($adminid,$data) : array
    {
        
        $query = AdminLoginlog::orderBy('id', 'desc');

        $admin = $this->getAdmin($adminid);
        if($admin['type'] != self::$superAdmin){
            $idlist[] = $adminid;

            $inlist = Admin::where('adminid',$adminid)->select('id')->get();
            if(!empty($inlist)){
                $inlist = $inlist->toArray();
                foreach($inlist as $v){
                    $idlist[] = $v['id'];
                }
            }

            $query->whereIn('adminid',$idlist);
        }

        if (!empty($data['username'])){
            $query->where('username', '=', $data['username']);
        }
        if (!empty($data['date'])){
            $date = date('Y-m-d',strtotime($data['date']));
            $query->whereRaw("DATE(created_at) = ?", $date);
        }
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;

        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();

        $list = [];
        if(!empty($rs['data'])){
            foreach($rs['data'] as $k => $v){
                $list[] = [
                    'id' => $v['id'],
                    'username' => $v['username'],
                    'ip' => $v['ip'],
                    'time' => $v['created_at'],
                    'status' => $v['status'],
                    'statusstr' => $v['status'] == 1 ? '登录成功' : '登录失败',
                ];
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }
    

    /**
     * 验证登录记录
     * @param $username 登录账户
     * @return false|true
     */
    #[Avalidate(rules:[
        ['name' => 'username','key' =>0, 'rule' => 'required','message'=>'未输入账户'],
    ])]
    public function checkLoginLog($username){
        $ip = $this->Util->getIp();

        $minutpre = date('Y-m-d H:i:s',time()-60*2);

        $hourpre = date('Y-m-d H:i:s',time()-3600);

        $times = AdminLoginlog::where('ip',$ip)->where('created_at','>',$minutpre)->count();
        if($times > 10){
            statusCode::ERR('登录次数过多，请2分钟后再试');
        }
        $times = AdminLoginlog::where('ip',$ip)->where('created_at','>',$hourpre)->count();
        if($times > 50){
            statusCode::ERR('登录次数过多，请1小时后再试');
        }

        $times = AdminLoginlog::where('username',$username)->where('created_at','>',$minutpre)->count();
        if($times > 10){
            statusCode::ERR('登录次数过多，2分钟后再试');
        }
        $times = AdminLoginlog::where('username',$username)->where('created_at','>',$hourpre)->count();
        if($times > 50){
            statusCode::ERR('登录次数过多，请1小时后再试');
        }
        
        return true;
    }




    /**
     * 验证码
     */
    public function getCaptcha(){
        $code = $this->captcha->build(100,50);
        return [
            'code' => $code['content'],
        ];
    }

    /**
     * 修改密码
     * @param $adminid 管理员id
     * @param $newpassword 新的密码
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer|gte:1','message'=>'账户数据不正确'],
        ['name' => 'newpassword','key' =>1, 'rule' => 'string|between:6,32','message'=>'密码格式不正确'],
    ])]
    public function editPassword($adminid,$newpassword){
        
        $admin = $this->getAdmin($adminid);
        if(empty($admin['id'])){
            statusCode::ERR('账户不存在');
        }
        $password = password_hash($newpassword, \PASSWORD_BCRYPT);
        Admin::where('id',$admin['id'])->update(['password'=>$password]);
        return [];
    }


    public function loginout(){
        $this->session->remove('admin');
        $this->session->remove('uniacid');
        return [];
    }

    /**
     * 提取路由
     * @param $adminid 管理员id
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>1, 'rule' => 'integer','message'=>'管理员id不正确'],
    ])]
    public function getrouters($uniacid,$adminid){
        $admin = $this->getAdmin($adminid);
        if(empty($admin['id'])){
            statusCode::ERR('管理员数据不存在');
        }
        $routers = $this->routerServer->getRouter($uniacid,$adminid);
        return $routers;
    }

    /**
     * 批量处理数据
     * @param $type 处理类型
     * @param $data 数据id,json数组
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
        ['name' => 'type','key' =>1, 'rule' => 'in:delete,down,up','message'=>'处理类型不正确'],
    ])]
    public function dealAllAdmin($adminid,$type,$data)
    {

        $data = json_decode($data,true);
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据处理');
        }

        $list = Admin::whereIn('id',$data)->get();
        if(empty($list)){
            statusCode::ERR('无数据处理');
        }
        $slist = $list->toArray();
        foreach ($slist as $v) {
            $rs = $this->isHasAuth($adminid,$v['id']);
            if(!$rs){
                statusCode::ERR('无处理权限');
            }
        }

        if($type == 'delete'){
            foreach ($slist as $v) {
                $this->deleteAdmin($adminid,$v['id']);
            }
        }elseif($type == 'down'){
            Admin::whereIn('id',$data)->update(['status'=>1]);
        }elseif($type == 'up'){
            Admin::whereIn('id',$data)->update(['status'=>0]);
        }
        
        foreach ($slist as $v) {
            $this->deleteCache($v['id']);
        }

        return [
            'status'  => statusCode::SUCCESS,
            'message' => '已处理',
            'data' => [],
        ];
    }

    /**
     * 删除管理员
     * @param $adminid 处理人id
     * @param $id 被删除的管理员id
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "0:admin:#{id}")]
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'adminid不正确'],
        ['name' => 'id','key' =>1, 'rule' => 'integer','message'=>'ID不正确'],
    ])]
    public function deleteAdmin($adminid,$id){
        $admin = $this->getAdmin($id);
        if(empty($admin['id'])){
            statusCode::ERR('数据不存在');
        }
        if($admin['type'] == self::$superAdmin && empty($admin['adminid'])){
            statusCode::ERR('系统定义的管理员账户不能删除');
        }
        if($admin['type'] == self::$agentAdmin){
            statusCode::ERR('代理账户不能删除');
        }
        $rs = $this->isHasAuth($adminid,$id);
        if(!$rs){
            statusCode::ERR('无处理权限');
        }
        if($admin['id'] == $adminid){
            statusCode::ERR('不能删除自己');
        }
        Admin::where('id',$admin['id'])->delete();
        return [
            'status'  => statusCode::SUCCESS,
            'message' => '已删除',
        ];
    }
    
    /**
     * 判定管理管理员账户的权限
     * @param $adminid 操作的管理员id
     * @param #tarid 被管理的管理员id
     * @return bool
     */
    public function isHasAuth($adminid,$tarid):bool
    {
        $admin = $this->getAdmin($adminid);
        if($admin['type'] == self::$superAdmin){
            return true;
        }
        $taradmin = $this->getAdmin($tarid);
        if($taradmin['adminid'] == $adminid){
            return true;
        }
        return false;
    }


    /**
     * 添加编辑管理员
     * @param $adminid 管理员id
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
    ])]
    public function addAdmin(int|string $adminid,string $jsondata){

        $admin = $this->getAdmin($adminid);
        if(empty($admin)){
            statusCode::ERR('管理员账户不存在');
        }
        if(!in_array($admin['type'],[self::$agentAdmin,self::$superAdmin])){
            statusCode::ERR('账户权限不足');
        }

        $data = json_decode($jsondata,true);
        if(empty($data) || !is_array($data)){
            statusCode::ERR('数据错误');
        }
        $id = isset($data['id']) ? intval($data['id']) : 0;
        if($id > 0){
            $taradmin = $this->getAdmin($id);
            if(empty($taradmin['id'])){
                statusCode::ERR('管理员数据不存在');
            }

            $rs = $this->isHasAuth($adminid,$id);
            if(!$rs){
                statusCode::ERR('无处理权限');
            }
        }

        // 验证权限
        $admintype = $this->getadmintype($admin['id']);
        $typelist = array_column($admintype,'value');
        if(!in_array($data['type'],$typelist)){
            statusCode::ERR('管理员类型不正确');
        }
        if(!in_array($admin['type'],[self::$superAdmin]) && in_array($data['type'],[self::$agentAdmin,self::$superAdmin])){
            statusCode::ERR('账户权限不足');
        }

        $indata = [
            'username' => $data['username'],
            'name' => !empty($data['name']) ? $data['name'] : '',
            'tel' => !empty($data['tel']) ? $data['tel'] : '',
            'email' => !empty($data['email']) ? $data['email'] : '',
            'type' => $data['type'],
            'endtime' => !empty($data['endtime']) ? $data['endtime'] : null,
            'remark' => !empty($data['remark']) ? $data['remark'] : '',
            'password' => !empty($data['password']) ? $data['password'] : '',
            'status' => $data['status'],
        ];
        if($data['type'] == self::$agentAdmin){
            $appnum = intval($data['appnum']);
            if($appnum < 0 || $appnum > 99999){
                statusCode::ERR('应用数量在0-99999之间');
            }
            $indata['appnum'] = $appnum;
        }
        if(empty($id) && in_array($indata['type'],[self::$agentAdmin,self::$superAdmin])){
            $indata['usetype'] = 1;
        }

        $id = $this->add($indata,$id);

        return [
            'status'  => statusCode::SUCCESS,
            'message' => '已更新数据',
            'data' => [
                'id' => $id,
            ],
        ];
    }
    
    /**
     * 添加管理员数据
     */
    public function add(array $data,$id=0)
    {
        if(empty($data['username'])){
            statusCode::ERR('登录账户不能为空');
        }
        if(!preg_match('/^[a-zA-Z0-9]+$/', $data['username'])){
            statusCode::ERR('登录账户仅能包含英文和数字');
        }
        if(strlen($data['username']) < 6 || strlen($data['username']) > 32){
            statusCode::ERR('登录账户最少6个字符，最多32个字符');
        }
        if(empty($data['email'])){
            statusCode::ERR('邮箱不能为空');
        }
        if(empty($data['type'])){
            statusCode::ERR('管理员类型不能为空');
        }
        $indata = [
            'username' => $data['username'],
            'name' => !empty($data['name']) ? $data['name'] : '',
            'tel' => !empty($data['tel']) ? $data['tel'] : '',
            'email' => !empty($data['email']) ? $data['email'] : '',
            'type' => $data['type'],
            'endtime' => !empty($data['endtime']) ? $data['endtime'] : null,
            'remark' => !empty($data['remark']) ? $data['remark'] : '',
            'status' => !empty($data['status']) ? intval($data['status']) : 0,
        ];
        if(!empty($data['appnum'])){
            if($data['appnum'] < 0 || $data['appnum'] > 99999){
                statusCode::ERR('应用数量在0-99999之间');
            }
            $indata['appnum'] = intval($data['appnum']);
        }
        if(mb_strlen($indata['username']) < 6){
            statusCode::ERR('账户最少6个字符');
        }
        if($id <= 0 && empty($data['password'])){
            statusCode::ERR('未设置密码');
        }
        if(!empty($data['password']) && strlen($data['password']) < 6){
            statusCode::ERR('密码最少6个字符');
        }
        if(!empty($data['password'])){
            $indata['password'] = password_hash($data['password'], \PASSWORD_BCRYPT);
        }

        if($id > 0){
            $isset = Admin::where(['username'=>$indata['username']])
            ->where('id','!=',$id)
            ->first();
            if(!empty($isset['id'])){
                statusCode::ERR('账户已被占用，请换一个');
            }
            $rs = Admin::where('id',$id)->update($indata);
        }else{
            $isset = Admin::where(['username'=>$indata['username']])->first();
            if(!empty($isset['id'])){
                statusCode::ERR('账户已被占用，请换一个');
            }
            if(!empty($data['adminid'])){
                $indata['adminid'] = intval($data['adminid']);
            }
            if(!empty($data['usetype'])){
                $indata['usetype'] = intval($data['usetype']);
            }
            $id = Admin::insertGetId($indata);
            $rs = $id;
        }
        if(!$rs){
            statusCode::ERR('数据更新失败');
        }

        // 删除缓存
        $this->deleteCache($id);

        return $id;
    }

    /**
     * 查询管理员
     * @param $id 管理员id
     * @return array
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "0:admin:#{id}",ttl:864000)]
    #[Avalidate(rules:[
        ['name' => 'id','key' =>0, 'rule' => 'integer','message'=>'管理员ID不正确'],
    ])]
    public function getAdmin(int|string $id){
        $admin = Admin::find($id);
        if(empty($admin['id'])){
            return false;
        }
        $this->deleteCache($id);
        return $admin->toArray();
    }

    /**
     * 删除缓存
     * @param $id 管理员id
     * @return $id
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "0:admin:#{id}")]
    #[Avalidate(rules:[
        ['name' => 'id','key' =>0, 'rule' => 'integer','message'=>'管理员ID不正确'],
    ])]
    public function deleteCache(int|string $id){
        return $id;
    }


    /**
     * 找回密码发送邮件验证码
     * @param $username 登录账户
     * @return string
     */
    public function getPasswordCode($username,$email){

        if(empty($username)){
            statusCode::ERR('登录账户不能为空');
        }
        if(empty($email)){
            statusCode::ERR('邮箱不能为空');
        }

        $ip = $this->Util->getIp();

        $onecount = MessageLog::where('type',2)->where('ip',$ip)->where('created_at','>',date('Y-m-d H:i:s',strtotime('-1 minute')))->count();
        if($onecount >= 2){
            statusCode::ERR('验证码发送过于频繁，请稍后再试');
        }
        $sixtycount = MessageLog::where('type',2)->where('ip',$ip)->where('created_at','>',date('Y-m-d H:i:s',strtotime('-60 minute')))->count();
        if($sixtycount >= 10){
            statusCode::ERR('验证码发送过于频繁，请稍后再试');
        }

        $admin = Admin::where('username',$username)->first();
        if(empty($admin['id'])){
            statusCode::ERR('无账户数据或账户格式不对');
        }
        if($admin['email'] != $email){
            statusCode::ERR('邮箱不正确');
        }
        if(empty($admin['email'])){
            statusCode::ERR('账户未绑定邮箱，无法找回密码');
        }

        $usercount = MessageLog::where('type',2)->where('account',$admin['email'])->where('created_at','>',date('Y-m-d H:i:s',strtotime('-5 minute')))->count();
        if($usercount >= 5){
            statusCode::ERR('账户验证码发送过于频繁，请稍后再试');
        }

        $redisKey = 'password_code:'.$username;
        $existCode = $this->redis->get($redisKey);
        if(!empty($existCode)){
            statusCode::ERR('验证码已发送，请稍后再试');
        }

        $code = rand(100000,999999);

        // 60秒内禁止重复发送
        $this->redis->setex($redisKey,60,$code);

        $data = [
            'email' => $admin['email'],
            'subject' => '找回密码验证码',
            'content' => '<h3>您的验证码是：' . $code . '</h3>',
        ];
        $this->emailServer->send(0, $data);

        return [
            'code' => $code,
        ];
    }

    public function setPasswordByEmail($username,$code,$password,$check_password){
        if(empty($username)){
            statusCode::ERR('登录账户不能为空');
        }
        if(empty($code)){
            statusCode::ERR('验证码不能为空');
        }
        $redisKey = 'password_code:'.$username;
        $cacheCode = $this->redis->get($redisKey);
        if(empty($cacheCode)){
            statusCode::ERR('验证码已失效，请重新获取');
        }
        if((string)$cacheCode !== (string)$code){
            statusCode::ERR('验证码不正确');
        }

        if(empty($password)){
            statusCode::ERR('密码不能为空');
        }
        if(empty($check_password)){
            statusCode::ERR('确认密码不能为空');
        }
        if($password !== $check_password){
            statusCode::ERR('两次输入的密码不一致');
        }
        if(strlen($password) < 6 || strlen($password) > 32){
            statusCode::ERR('密码格式不正确');
        }

        $admin = Admin::where('username',$username)->first();
        if(empty($admin['id'])){
            statusCode::ERR('账户不存在');
        }
        if(empty($admin['email'])){
            statusCode::ERR('账户未绑定邮箱');
        }

        $passwordHash = password_hash($password, \PASSWORD_BCRYPT);
        Admin::where('id',$admin['id'])->update(['password'=>$passwordHash]);
        
        $this->redis->del($redisKey);

        return [];
    }
    
    /**
     * 注册账户验证码
     * @param $username 登录账户
     * @param $email 邮箱
     * @return array
     */
    public function getRegisterCode(string $username,string $email){
        if(empty($username)){
            statusCode::ERR('登录账户不能为空');
        }
        if(empty($email)){
            statusCode::ERR('邮箱不能为空');
        }

        $numcount = Admin::where('email',$email)->count();
        if($numcount >= 3){
            statusCode::ERR('邮箱已被多次占用，请换一个邮箱');
        }

        $redisKey = 'register_code:'.$username.$email;
        $existCode = $this->redis->get($redisKey);
        if(!empty($existCode)){
            statusCode::ERR('验证码已发送，请稍后再试');
        }

        $code = rand(100000,999999);

        // 60秒内禁止重复发送
        $this->redis->setex($redisKey,60,$code);

        $data = [
            'email' => $email,
            'subject' => '注册账户验证码',
            'content' => '<h3>您的验证码是：' . $code . '</h3>',
        ];
        $this->emailServer->send(0, $data);

        return [
            'code' => $code,
        ];
    }


    public function registerAdmin(array $data)
    {

        $settings = $this->settingServer->getSettings(0,'siteset');
        if($settings['isregister'] == 1){
            statusCode::ERR('已关闭注册');
        }

        if(empty($settings['register_enabled'])){
            statusCode::ERR('注册功能已关闭');
        }
        if(empty($settings['register_code_enabled'])){
            statusCode::ERR('注册验证码功能已关闭');
        }
        if(empty($settings['register_code_enabled'])){
            statusCode::ERR('注册验证码功能已关闭');
        }

        if(empty($data['username'])){
            statusCode::ERR('登录账户不能为空');
        }
        if(empty($data['email'])){
            statusCode::ERR('邮箱不能为空');
        }
        if(empty($data['password'])){
            statusCode::ERR('密码不能为空');
        }
        if(empty($data['password1'])){
            statusCode::ERR('确认密码不能为空');
        }
        if($data['password'] !== $data['password1']){
            statusCode::ERR('两次输入的密码不一致');
        }
        if(empty($data['code'])){
            statusCode::ERR('验证码不能为空');
        }
        $code = $this->redis->get('register_code:'.$data['username'].$data['email']);
        if(empty($code)){
            statusCode::ERR('验证码已失效，请重新获取');
        }
        if($code != $data['code']){
            statusCode::ERR('验证码不正确');
        }

        $indata = [
            'username' => $data['username'],
            'email' => $data['email'],
            'type' => self::$appAdmin,
            'password' => $data['password'],
        ];

        $id = $this->add($indata,0);

        $this->redis->del('register_code:'.$data['username'].$data['email']);

        return $id;
    }

    /**
     * 格式化列表数据
     * @param $item 数据库中数据
     */
    public function filerAdminlist($item){
        $statusstr = '正常';
        $userstatus = 1;
        if($item['status'] == 1){
            $statusstr = '已禁用';
            $userstatus = 0;
        }
        if(!empty($item['endtime']) && strtotime($item['endtime']) < time()){
            $statusstr = '已过期';
            $userstatus = 0;
        }

        $typestr = '普通管理员';
        foreach ($this->admintype as $v) {
            if($item['type'] == $v['value']){
                $typestr = $v['label'];
            }
        }

        $adminname = '';
        if($item['adminid'] > 0){
            $adder = $this->getAdmin($item['adminid']);
            if(!empty($adder)) {
                $adminname = $adder['name'].'('.$adder['username'].')';
            }
        }

        return [
            'id'  => $item['id'],
            'username'  => $item['username'],
            'email'  => $item['email'] ?? '',
            'status'  => $item['status'],
            'lastip'  => $item['lastip'],
            'remark'  => $item['remark'],
            'endtime'  =>  !empty($item['endtime']) ? $item['endtime'] : '',
            'type'  => $item['type'],
            'name'  => $item['name'],
            'tel'  => $item['tel'],
            'usetype' => $item['usetype'] == 1 ? 1 : 0,
            'statusstr' => $statusstr,
            'typestr' => $typestr,
            'userstatus' => $userstatus,
            'adminname' => $adminname,
        ];
    }

}