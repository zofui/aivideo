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
use App\Common\Edition;

use App\Middleware\AdminAuth;
use App\Middleware\SuperAdminAuth;
use App\Middleware\UniacidAuth;
use App\Middleware\StandaloneDeny;

use App\Annotation\OperationLog;

#[Controller(prefix: '/admin/common/')]
class CommonController extends AbstractController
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
     * 查询路由已登录的才能查询路由
     */
    #[RequestMapping(path: "getrouters", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function getrouters()
    {
        $admin = $this->session->get('admin');
        $uniacid = $this->session->get('uniacid');
        $data = $this->adminServer->getRouters($uniacid ?? 0,$admin['id']);

        $res = $this->appsServer->getUseAppinfo($admin['id']);
        $data['appinfo'] = $res;

        $user = $this->adminServer->showAdminInfo($admin['id']);
        $data['userinfo'] = $user;

        $moduleinfo = $this->moduleServer->getAppUseModule($uniacid ?? 0);
        $data['moduleinfo'] = $moduleinfo;

        return $this->Success($data);
    }



    /**
     * 获取验证码
     */
    #[RequestMapping(path: "getcaptcha", methods: "post,get")]
    public function getcaptcha()
    {
        $rs = $this->adminServer->getCaptcha();
        return $this->Success($rs);
    }




    /**
     * 站点信息
     */
    #[RequestMapping(path: "siteinfo", methods: "post")]
    public function siteinfo()
    {
        $set = $this->settingServer->getSettings(0,'siteset');
        $url = $this->util->requestUrl();
        $siteset = [
            'sitename' => $set['sitename'] ?? '',
            'loginbg' => !empty($set['loginbg_url']) ? $set['loginbg_url'] : '', 
            'logosq' => !empty($set['logosq_url']) ? $set['logosq_url'] : '',
            'appuseday' => !empty($set['appuseday']) ? intval($set['appuseday']) : '',
            'isregister' => !empty($set['isregister']) ? intval($set['isregister']) : 0,
            'homeurl' => $url['uri'],
            'footer_adtext' => trim((string)($set['footer_adtext'] ?? '')),
        ];
        $data['siteset'] = $siteset;

        $admin = $this->session->get('admin');
        $uniacid = $this->session->get('uniacid');
        if(!empty($admin) && !empty($uniacid)){
            $data['config'] = $this->adminConfig->getConfig($uniacid,$admin['id']);
        }else{
            $data['config'] = [];
        }
        return $this->Success($data);
    }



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
    #[Middleware(StandaloneDeny::class)]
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
    #[Middleware(SuperAdminAuth::class)]
    #[RequestMapping(path: "switchrouter", methods: "post")]
    public function switchrouter()
    {
        $admin = $this->session->get('admin');
        $rs = $this->adminServer->changeRoutertype($admin['id']);
        return $this->Success([],'已更换');
    }
    
    /**
     * 清理缓存
     */
    #[RequestMapping(path: "clearcache", methods: "post,get")]
    #[OperationLog(name:'清理缓存')]
    #[Middleware(AdminAuth::class)]
    #[Middleware(UniacidAuth::class)]
    public function clearcache()
    {
        $admin = $this->session->get('admin');
        $uniacid = $this->session->get('uniacid');
        $this->cacheServer->delCache($uniacid,'allbyid');
        return $this->Success([],'已清理');
    }

    /**
     * 初始化应用
     */
    #[RequestMapping(path: "addapp", methods: "post,get")]
    #[OperationLog(name:'添加应用')]
    #[Middleware(AdminAuth::class)]
    #[Middleware(StandaloneDeny::class)]
    public function addapp()
    {
        $admin = $this->session->get('admin');
        $data = [
            'name' => $this->request->input('name',''),
            'tel' => $this->request->input('tel',''),
        ];
        $id = $this->appsServer->adminAddApp($admin['id'],$data);
        $this->session->set('uniacid',$id);
        return $this->Success([],'已添加应用');
    }

}
