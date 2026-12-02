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
use App\Middleware\AgentAdminAuth;

use App\Server\Site\AppsServer;
use App\Server\Site\AdminServer;
use App\Server\Module\ModuleServer;
use App\Common\Util;
use App\Annotation\Avalidate;


#[Controller(prefix: '/sitedwqdwq/')]
class SiteController extends AbstractController
{

    #[Inject()]
    protected AppsServer $appsServer;

    #[Inject()]
    protected AdminServer $adminServer;

    #[Inject()]
    protected ModuleServer $moduleServer;


    #[Inject()]
    protected Util $util; 

    /**
     * 应用列表
     */
    #[RequestMapping(path: "appslist", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Middleware(AgentAdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,30','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function appslist()
    {
        $post = $this->request->all();
        $admin = $this->session->get('admin');
        $data = $this->appsServer->getList($admin['id'],$post);
        if($post['isinit'] == 1){
            $data['modulelist'] = $this->moduleServer->getAppUseM(0);
            $data['adminlist'] = $this->adminServer->useAdminlist($admin['id']);
            $data['appnum'] = 0;
            $data['isshowadmin'] = 1;
        }
        return $this->Success($data);
    }


    /**
     * 编辑添加
     */
    #[RequestMapping(path: "saveapp", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Middleware(AgentAdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'数据格式不正确'],
    ])]
    public function saveapp()
    {
        $admin = $this->session->get('admin');
        $this->appsServer->addApp($admin['id'],$this->request->input('info'));
        return $this->Success([],'已保存');
    }



    /**
     * 批量处理
     */
    #[RequestMapping(path: "dealapps", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Middleware(AgentAdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,down,up','message'=>'数据类型不正确'],
        ['name' => 'list', 'rule' => 'json','message'=>'数据格式不正确'],
    ])]
    public function dealapps()
    {
        $admin = $this->session->get('admin');
        $this->appsServer->dealApps($admin['id'],$this->request->input('type'),$this->request->input('list'));
        return $this->Success([],'已处理');
    }

    


    /**
     * 删除登录记录
     */
    #[RequestMapping(path: "deleteloginlog", methods: "post")]
    #[Middleware(SuperAdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'integer','message'=>'id不正确'],
    ])]
    public function deleteloginlog()
    {
        $id = $this->request->input('id');
        $data = $this->adminServer->deleteLoginlog($id);
        return $this->Success([],'已删除');
    }

    /**
     * 删除登录记录
     */
    #[RequestMapping(path: "dealloginlog", methods: "post")]
    #[Middleware(SuperAdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'list', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function dealloginlog()
    {
        $json = $this->request->input('list');
        $data = json_decode($json,true);
        if(!empty($data)){
            foreach ($data as $v) {
                $this->adminServer->deleteLoginlog($v);
            }
        }
        return $this->Success([],'已删除');
    }

    /**
     * 保存站点设置
     */
    #[Middleware(AdminAuth::class)]
    #[Middleware(SuperAdminAuth::class)]
    #[RequestMapping(path: "saveset", methods: "post")]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'数据格式不正确'],
    ])]
    public function saveset()
    {
        $this->settingServer->saveSet(0,$this->request->input('info','{}'),'siteset');
        return $this->Success([],'已保存');
    }

    /**
     * 获取站点设置
     * 
     */
    #[Middleware(AdminAuth::class)]
    #[Middleware(SuperAdminAuth::class)]
    #[RequestMapping(path: "getsetdata", methods: "post")]
    public function getsetdata()
    {
        $rs = $this->settingServer->getSettings(0,'siteset');

        $data = [
            'info' => $rs,
        ];
        $data['wxappapi'] = $this->util->appApiUrl('/notify/wxplat/apimess');
        $data['wxappauthapi'] = $this->util->appApiUrl('/notify/wxplat/authmess');

        $data['aliapi'] = $this->util->appApiUrl('/notify/aliplat/apimess');
        $data['aliauthapi'] = $this->util->appApiUrl('/notify/aliplat/authmess');

        return $this->Success($data);
    }

    
}
