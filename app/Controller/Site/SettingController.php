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

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Middleware(SuperAdminAuth::class)]
#[Controller(prefix: '/siteadmin/set/')]
class SettingController extends AbstractController
{

    /**
     * 保存站点设置
     */
    #[Middleware(AdminAuth::class)]
    #[RequestMapping(path: "save", methods: "post")]
    #[OperationLog(name:'保存站点的设置',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'数据格式不正确'],
    ])]
    public function save()
    {
        $type = $this->request->input('type','');
        $this->settingServer->saveSet(0,$this->request->input('info','{}'),$type);
        return $this->Success([],'已保存');
    }

    /**
     * 获取站点设置
     * 
     */
    #[Middleware(AdminAuth::class)]
    #[RequestMapping(path: "get", methods: "post")]
    public function get()
    {
        $type = $this->request->input('type','');
        $rs = $this->settingServer->getSettings(0,$type);
        
        $data = [
            'info' => $rs,
        ];
        //$data['wxappapi'] = $this->util->appApiUrl('/notify/wxplat/apimess');
        //$data['wxappauthapi'] = $this->util->appApiUrl('/notify/wxplat/authmess');

        //$data['aliapi'] = $this->util->appApiUrl('/notify/aliplat/apimess');
        //$data['aliauthapi'] = $this->util->appApiUrl('/notify/aliplat/authmess');

        return $this->Success($data);
    }

    
}
