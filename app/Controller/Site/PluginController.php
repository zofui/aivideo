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

use App\Server\Site\PluginServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

use App\Server\Site\ModuleServer;

#[Middleware(SuperAdminAuth::class)]
#[Controller(prefix: '/siteadmin/plugin/')]
class PluginController extends AbstractController
{

    #[Inject()]
    protected PluginServer $pluginServer;

    #[Inject()]
    protected ModuleServer $moduleServer;

    /**
     * 列表
     */
    #[RequestMapping(path: "list", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer','message'=>'页数不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'数量不正确'],
    ])]
    public function list()
    {
        $data = $this->pluginServer->list($this->request->all());


        $data['modulelist'] = $this->moduleServer->getAll();

        return $this->Success($data);
    }


    #[RequestMapping(path: "uselist", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function uselist()
    {
        $indata = [
            'pagenum' => 1,
            'pagesize' => 500,
        ];
        $res = $this->pluginServer->list($indata);
        $list = [];
        if(!empty($res['list'])){
            foreach($res['list'] as $v){
                $list[] = [
                    'name' => $v['name'],
                    'key' => $v['key'],
                ];
            }
        }
        $data = [
            'list' => $list,
        ];
        return $this->Success($data,'');
    }


    /**
     * 批量处理
     */
    #[RequestMapping(path: "deal", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'批量处理模板应用',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,down,up,loadin','message'=>'类型不正确'],
    ])]
    public function deal()
    {
        $admin = $this->session->get('admin');
        $type = $this->request->input('type');
        $list = $this->request->input('list');
        if($type == 'loadin'){
            $data = $this->pluginServer->loadTemp($admin['id']);
        }else{
            $data = $this->pluginServer->deal($type,$list);
        }
        return $this->Success($data,'已处理');
    }

    /**
     * 
     */
    #[RequestMapping(path: "add", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'添加编辑模板应用',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function add()
    {
        $admin = $this->session->get('admin');
        $data = $this->pluginServer->add($admin['id'],$this->request->input('info'));
        return $this->Success($data,'已保存');
    }



}