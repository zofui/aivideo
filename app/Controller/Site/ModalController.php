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

use App\Server\Aivideo\ModalServer;
use App\Server\Aivideo\VideoParams;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

/**
 * AI模型管理（平台）
 * 平台添加的模型 uniacid 固定为 0，应用可以只读使用
 */
#[Middleware(SuperAdminAuth::class)]
#[Controller(prefix: '/siteadmin/modal/')]
class ModalController extends AbstractController
{

    #[Inject()]
    protected ModalServer $modalServer;

    #[Inject()]
    protected VideoParams $videoParams;

    /**
     * 列表
     */
    #[RequestMapping(path: "list", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function list()
    {
        $rs = $this->modalServer->List(0,$this->request->all(),'superadmin');

        $data = [
            'list' => $rs['list'],
            'total' => $rs['total'],
            'version_status' => $this->modalServer->version_status,
            'channel_options' => $this->modalServer->channel_options,
            'price_options' => [
                'video' => $this->modalServer->getPriceTmp($this->videoParams::PRODUCT_TYPE_VIDEO),
                'image' => $this->modalServer->getPriceTmp($this->videoParams::PRODUCT_TYPE_IMAGE),
                'chat' => $this->modalServer->getPriceTmp($this->videoParams::PRODUCT_TYPE_CHAT),
                'audio' => $this->modalServer->getPriceTmp($this->videoParams::PRODUCT_TYPE_AUDIO),
                'speech' => $this->modalServer->getPriceTmp($this->videoParams::PRODUCT_TYPE_SPEECH),
            ],
            'modal_type_options' => $this->modalServer->type_options,
            'apitype_options' => $this->modalServer->api_options,
            'acctype_options' => $this->modalServer->acctype_options,
            'pricetype_options' => $this->modalServer->pricetype_options,
        ];

        return $this->Success($data);
    }




    #[RequestMapping(path: "importmodel", methods: "post")]
    #[Middleware(AdminAuth::class)]
    public function importmodel()
    {
        $data = $this->modalServer->importmodel(0);
        return $this->Success([],'已导入');
    }

    
    /**
     * 详情
     */
    #[RequestMapping(path: "info", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'required|integer','message'=>'编号不正确'],
    ])]
    public function info()
    {
        $id = intval($this->request->input('id'));
        $data = $this->modalServer->get(0,$id);
        return $this->Success(['info' => $data]);
    }


    /**
     * API Key 状态列表
     */
    #[RequestMapping(path: "apikeylist", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'mid', 'rule' => 'required|integer','message'=>'模型编号不正确'],
    ])]
    public function apikeylist()
    {
        $mid = intval($this->request->input('mid'));
        $data = $this->modalServer->getApiKeyItems(0, $mid);
        return $this->Success(['list' => $data]);
    }


    /**
     * 保存模型
     */
    #[RequestMapping(path: "save", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'保存AI模型',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function save()
    {
        $data = $this->modalServer->save(0,$this->request->input('info','{}'));
        return $this->Success($data,'已保存');
    }


    /**
     * 批量处理 delete删除 up启用 down停用
     */
    #[RequestMapping(path: "deal", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'处理AI模型',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:delete,up,down','message'=>'类型不正确'],
        ['name' => 'list', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function deal()
    {
        $type = $this->request->input('type','');
        $data = $this->modalServer->deal(0,$type,$this->request->input('list','[]'));
        return $this->Success($data,'已处理');
    }


    /**
     * 版本列表
     */
    #[RequestMapping(path: "versionlist", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'mid', 'rule' => 'required|integer','message'=>'模型编号不正确'],
    ])]
    public function versionlist()
    {
        $mid = intval($this->request->input('mid'));
        $data = $this->modalServer->versionList(0,$mid);
        return $this->Success(['list' => $data]);
    }


    /**
     * 保存版本
     */
    #[RequestMapping(path: "versionsave", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'保存AI模型版本',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function versionsave()
    {
        $data = $this->modalServer->saveVersion(0,$this->request->input('info','{}'));
        return $this->Success($data,'已保存');
    }


    /**
     * 删除版本
     */
    #[RequestMapping(path: "versiondel", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'删除AI模型版本',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'list', 'rule' => 'json','message'=>'数据不正确'],
    ])]
    public function versiondel()
    {
        $data = $this->modalServer->delVersion(0,$this->request->input('list','[]'));
        return $this->Success($data,'已删除');
    }


    /**
     * 设为当前版本
     */
    #[RequestMapping(path: "versioncurrent", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'切换AI模型当前版本',inapp:false)]
    #[Avalidate(rules:[
        ['name' => 'mid', 'rule' => 'required|integer','message'=>'模型编号不正确'],
        ['name' => 'vid', 'rule' => 'required|integer','message'=>'版本编号不正确'],
    ])]
    public function versioncurrent()
    {
        $mid = intval($this->request->input('mid'));
        $vid = intval($this->request->input('vid'));
        $data = $this->modalServer->setCurrentVersion(0,$mid,$vid);
        return $this->Success($data,'已切换');
    }


    /**
     * 测试连通性
     */
    #[RequestMapping(path: "test", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'required|integer','message'=>'编号不正确'],
    ])]
    public function test()
    {
        $id = intval($this->request->input('id'));
        $data = $this->modalServer->testConnect(0,$id);
        return $this->Success($data,'连通正常');
    }


    /**
     * 按固定规格组合查询当前版本价格
     */
    #[RequestMapping(path: "getprice", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'mid', 'rule' => 'required|integer','message'=>'模型编号不正确'],
        ['name' => 'vid', 'rule' => 'required|integer','message'=>'版本编号不正确'],
        ['name' => 'type', 'rule' => 'in:video,image,audio,speech','message'=>'价格类型不正确'],
    ])]
    public function getprice()
    {
        $params = $this->request->input('params', $this->request->input('ruleid', ''));
        if ($params === null || $params === '') {
            $params = $this->request->all();
            unset($params['mid'], $params['vid'], $params['type']);
        }
        if (!is_array($params)) {
            $params = (string)$params;
        }

        $data = $this->modalServer->getPrice(
            0,
            intval($this->request->input('mid')),
            intval($this->request->input('vid')),
            $params,
            (string)$this->request->input('type', 'video')
        );
        return $this->Success($data);
    }

}
