<?php

declare(strict_types=1);


namespace App\Controller\Admin;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use App\Annotation\Avalidate;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Middleware;

use App\Server\Site\AdminServer;
use App\Server\Site\AppsServer;
use App\Server\Site\ModuleServer;
use App\Server\Site\CacheServer;
use App\Server\Settings\AdminConfig;
use App\Controller\AbstractController;

use App\Middleware\AdminAuth;
use App\Middleware\SuperAdminAuth;
use App\Middleware\UniacidAuth;

use App\Annotation\OperationLog;
use App\Middleware\AgentAdminAuth;

#[Controller(prefix: '/admin/account/')]
class AccountController extends AbstractController
{

    #[Inject()]
    protected AdminServer $adminServer;

    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject()]
    protected ModuleServer $moduleServer;

    #[Inject()]
    protected CacheServer $cacheServer;

    #[Inject()]
    protected AdminConfig $adminConfig;



    /**
     * 登录
     */
    #[RequestMapping(path: "loginin", methods: "post")]
    #[Avalidate(rules:[
        ['name' => 'username', 'rule' => 'string|between:6,32','message'=>'账户格式不正确，长度在6-32个字符'],
        ['name' => 'password', 'rule' => 'string|between:6,100','message'=>'密码格式不正确'],
        ['name' => 'verify', 'rule' => 'string|between:4,10','message'=>'验证码格式不正确'],
    ])]
    public function loginin()
    {
        $data = $this->request->all();
        $rs = $this->adminServer->loginin($data['username'],$data['password'],$data['verify']);
        return $this->Success($rs,'登录成功');
    }

    /**
     * 退出登录
     */
    #[RequestMapping(path: "loginout", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function loginout()
    {
        $rs = $this->adminServer->loginOut();
        return $this->Success($rs,'已退出登录');
    }


    /**
     * 修改密码
     */
    #[RequestMapping(path: "editpassword", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'修改密码')]
    #[Avalidate(rules:[
        ['name' => 'password', 'rule' => 'string|between:6,100','message'=>'密码格式不正确'],
    ])]
    public function editpassword()
    {
        $admin = $this->session->get('admin');
        $this->adminServer->editPassword($admin['id'],$this->request->input('password'));
        return $this->Success([],'已修改');
    }




    /**
     * 查验应用
     */
    #[Middleware(AdminAuth::class)]
    #[RequestMapping(path: "getmyapp", methods: "post")]
    public function getmyapp()
    {
        $admin = $this->session->get('admin');
        $name = $this->request->input('name','');
        $data = $this->appsServer->getMyApplist($admin['id'],$name);
        $data['name'] = $name;
        return $this->Success($data,'');
    }
    

    /**
     * 切换应用
     */
    #[Middleware(AdminAuth::class)]
    #[RequestMapping(path: "switchapp", methods: "post")]
    #[OperationLog(name:'切换应用')]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'required','message'=>'应用id不正确'],
    ])]
    public function switchapp()
    {
        $admin = $this->session->get('admin');
        $id = $this->request->input('id');
        $this->appsServer->changeApp($admin['id'],$id);
        $data['appinfo'] = $this->appsServer->getUseAppinfo($admin['id']);

        return $this->Success($data,'已更换');
    }

    /**
     * 切换路由
     */
    #[Middleware(AdminAuth::class)]
    #[RequestMapping(path: "switchrouter", methods: "post")]
    public function switchrouter()
    {
        $admin = $this->session->get('admin');
        $rs = $this->adminServer->changeRoutertype($admin['id']);
        return $this->Success([],'已更换');
    }
    

    /**
     * 找回密码发送邮件验证码
     */
    #[RequestMapping(path: "getpasswordcode", methods: "post,get")]
    #[OperationLog(name:'找回密码发送邮件验证码')]
    #[Avalidate(rules:[
        ['name' => 'username', 'rule' => 'required','message'=>'登录账户不正确'],
        ['name' => 'email', 'rule' => 'required','message'=>'邮箱不正确'],
    ])]
    public function getpasswordcode()
    {

        $username = $this->request->input('username','');
        $email = $this->request->input('email','');
        $id = $this->adminServer->getPasswordCode($username,$email);
        return $this->Success([],'验证码已发送到账户邮箱');
    }

    
    /**
     * 按邮箱验证码重置密码
     */
    #[RequestMapping(path: "getbackpassword", methods: "post,get")]
    #[OperationLog(name:'按邮箱验证码重置密码')]
    #[Avalidate(rules:[
        ['name' => 'username', 'rule' => 'required','message'=>'登录账户不正确'],
        ['name' => 'code', 'rule' => 'required','message'=>'验证码不正确'],
        ['name' => 'password', 'rule' => 'required','message'=>'密码不正确'],
        ['name' => 'check_password', 'rule' => 'required','message'=>'确认密码不正确'],
    ])]
    public function getbackpassword()
    {
        $username = $this->request->input('username','');
        $code = $this->request->input('code','');
        $password = $this->request->input('password','');
        $check_password = $this->request->input('check_password','');
        $id = $this->adminServer->setPasswordByEmail($username,$code,$password,$check_password);
        return $this->Success([],'已重置密码，请重新登录');
    }

    /**
     * 注册发送邮件验证码
     */
    #[RequestMapping(path: "getregistercode", methods: "post")]
    #[OperationLog(name:'注册发送邮件验证码')]
    #[Avalidate(rules:[
        ['name' => 'username', 'rule' => 'required','message'=>'登录账户不正确'],
        ['name' => 'email', 'rule' => 'required','message'=>'邮箱不正确'],
    ])]
    public function getregistercode()
    {
        $username = $this->request->input('username','');
        $email = $this->request->input('email','');
        $this->adminServer->getRegisterCode($username,$email);
        return $this->Success([],'验证码已发送到邮箱');
    }

    
    #[RequestMapping(path: "register", methods: "post")]
    #[OperationLog(name:'注册账户')]
    #[Avalidate(rules:[
        ['name' => 'username', 'rule' => 'required','message'=>'登录账户不正确'],
        ['name' => 'email', 'rule' => 'required','message'=>'邮箱不正确'],
        ['name' => 'code', 'rule' => 'required','message'=>'验证码不正确'],
        ['name' => 'password', 'rule' => 'required','message'=>'密码不正确'],
        ['name' => 'password1', 'rule' => 'required','message'=>'确认密码不正确'],
    ])]
    public function register()
    {
        $username = $this->request->input('username','');
        $email = $this->request->input('email','');
        $code = $this->request->input('code','');
        $password = $this->request->input('password','');
        $password1 = $this->request->input('password1','');
        $id = $this->adminServer->registerAdmin([
            'username' => $username,
            'email' => $email,
            'code' => $code,
            'password' => $password,
            'password1' => $password1,
        ]);
        if(empty($id)){
            return $this->Error('注册失败');
        }
        return $this->Success([],'已注册，请登录账户');
    }

}
