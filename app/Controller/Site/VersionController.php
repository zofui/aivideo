<?php

declare(strict_types=1);


namespace App\Controller\Site;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\SuperAdminAuth;

use App\Server\Site\VersionServer;
use App\Server\Settings\SettingServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Middleware(SuperAdminAuth::class)]
#[Controller(prefix: '/siteadmin/version/')]
class VersionController extends AbstractController
{

    #[Inject()]
    protected VersionServer $versionServer;

    #[Inject()]
    protected SettingServer $settingServer;


    /**
     * 更新中心授权与版本状态
     */
    #[RequestMapping(path: "status", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function status()
    {
        $domain = $this->util->requestUrl()['host'] ?? '';
        $data = $this->versionServer->getUpdateStatus($domain);
        return $this->Success($data);
    }

    /**
     * 获取官网账户中心自动登录地址
     */
    #[RequestMapping(path: "accountlogin", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function accountlogin()
    {
        $data = $this->versionServer->getAccountLoginUrl();
        return $this->Success($data, '登录地址已生成');
    }


    /**
     * 更新数据库
     */
    #[RequestMapping(path: "updatedb", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function updatedb()
    {
        $this->versionServer->updateDatabase();
        return $this->Success([],'已更新');
    }


    /**
     * 设置更新授权密钥
     */
    #[RequestMapping(path: "saveauth", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'license_key', 'rule' => 'string|between:8,256','message'=>'授权密钥格式不正确'],
    ])]
    public function saveauth()
    {
        $key = $this->request->input('license_key');
        $this->settingServer->saveLicenseKeyValue($key);
        return $this->Success([],'授权密钥已验证并保存');
    }


    /**
     * 下载并应用最新版本
     */
    #[RequestMapping(path: "applyupdate", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'应用系统更新',inapp:false)]
    public function applyupdate()
    {
        $data = $this->versionServer->applyUpdate();
        return $this->Success($data, (string) ($data['message'] ?? '更新完成'));
    }


    /**
     * 重启服务
     */
    #[RequestMapping(path: "restart", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function restart()
    {
        $dir = BASE_PATH . '/restart/';
        if (!file_exists($dir)) {
            mkdir($dir,0755,true);
        }
        $file = $dir . 'restart.txt';
        if (!file_exists($file)) {
            file_put_contents($file, time());
        }
        return $this->Success([],'已提交重启命令，请等10秒钟后刷新页面。');
    }






}
