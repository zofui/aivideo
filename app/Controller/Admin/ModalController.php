<?php

declare(strict_types=1);


namespace App\Controller\Admin;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;
use App\Middleware\StandaloneDeny;

use App\Server\Aivideo\ModalServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;
use App\Common\StatusCode;

/**
 * AI模型管理（应用）
 * uniacid 取自会话，只能管理应用自己添加的模型，平台模型只在选项里只读可选
 */
#[Middleware(UniacidAuth::class,100)]
#[Middleware(AdminAuth::class,90)]
#[Controller(prefix: '/admin/modal/')]
class ModalController extends AbstractController
{

    #[Inject()]
    protected ModalServer $modalServer;


    /**
     * 客户端：模型配置与运营设置页全部数据
     * POST /admin/modal/get { type: "model" }
     */
    #[RequestMapping(path: "get", methods: "post")]
    #[Middleware(StandaloneDeny::class)]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'required|in:model','message'=>'类型不正确'],
    ])]
    public function get()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->modalServer->getConfig($uniacid);
        return $this->Success($data,'');
    }



    /**
     * 按模型类型设置首选模型版本
     */
    #[RequestMapping(path: "preferred", methods: "post")]
    #[Middleware(StandaloneDeny::class)]
    #[OperationLog(name:'设置AI模型首选')]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'required|in:chat,image,audio,speech,video','message'=>'模型类型不正确'],
        ['name' => 'mid', 'rule' => 'required|integer','message'=>'模型编号不正确'],
        ['name' => 'vid', 'rule' => 'required|integer','message'=>'版本编号不正确'],
    ])]
    public function preferred()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->modalServer->setPreferred(
            $uniacid,
            (string)$this->request->input('type'),
            intval($this->request->input('mid')),
            intval($this->request->input('vid'))
        );
        return $this->Success($data,'首选模型版本已设置');
    }

    /**
     * 测试连接
     */
    #[RequestMapping(path: "action", methods: "post")]
    #[Middleware(StandaloneDeny::class)]
    #[Avalidate(rules:[
        ['name' => 'action', 'rule' => 'in:test','message'=>'处理类型不正确'],
    ])]
    public function action()
    {
        $uniacid = $this->session->get('uniacid');
        $action = $this->request->input('action','');
        if($action == 'test'){
            $id = intval($this->request->input('id'));
            $res = $this->modalServer->testConnect($uniacid,$id);
            $message = $res['message'] ?? '连通正常';
        }

        return $this->Success($res ?? [],$message);
    }
    


    /**
     * 版本列表
     */
    #[RequestMapping(path: "versionlist", methods: "post")]
    #[Middleware(StandaloneDeny::class)]
    #[Avalidate(rules:[
        ['name' => 'mid', 'rule' => 'required|integer','message'=>'模型编号不正确'],
    ])]
    public function versionlist()
    {
        $uniacid = $this->session->get('uniacid');
        $mid = intval($this->request->input('mid'));
        $data = $this->modalServer->versionList($mid);
        return $this->Success(['list' => $data]);
    }



    /**
     * 测试连通性
     */
    #[RequestMapping(path: "test", methods: "post")]
    #[Middleware(StandaloneDeny::class)]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'required|integer','message'=>'编号不正确'],
    ])]
    public function test()
    {
        $uniacid = $this->session->get('uniacid');
        $id = intval($this->request->input('id'));
        $data = $this->modalServer->testConnect($uniacid,$id);
        return $this->Success($data,'连通正常');
    }


    /**
     * 按固定规格组合查询当前版本价格
     */
    #[RequestMapping(path: "getprice", methods: "post")]
    #[Avalidate(rules:[
        ['name' => 'mid', 'rule' => 'required|integer','message'=>'模型编号不正确'],
        ['name' => 'vid', 'rule' => 'required|integer','message'=>'版本编号不正确'],
        ['name' => 'type', 'rule' => 'in:video,image,audio,speech','message'=>'价格类型不正确'],
    ])]
    public function getprice()
    {
        $uniacid = $this->session->get('uniacid');
        $params = $this->request->input('params', $this->request->input('ruleid', ''));
        if ($params === null || $params === '') {
            $params = $this->request->all();
            unset($params['mid'], $params['vid'], $params['type']);
        }
        if (!is_array($params)) {
            $params = (string)$params;
        }

        $data = $this->modalServer->getPrice(
            $uniacid,
            intval($this->request->input('mid')),
            intval($this->request->input('vid')),
            $params
        );
        return $this->Success($data);
    }





}
