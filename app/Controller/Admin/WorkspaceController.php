<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;

use App\Server\Aivideo\WorkspaceServer;
use App\Server\Aivideo\VideoParams;
use App\Server\Aivideo\ModalServer;

use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;

/**
 * AI 视频工作空间管理
 */
#[Middleware(UniacidAuth::class, 100)]
#[Middleware(AdminAuth::class, 90)]
#[Controller(prefix: '/admin/workspace/')]
class WorkspaceController extends AbstractController
{
    #[Inject()]
    protected WorkspaceServer $workspaceServer;

    #[Inject()]
    protected VideoParams $videoParams;

    #[Inject()]
    protected ModalServer $modalServer;

    /**
     * 列表
     */
    #[RequestMapping(path: 'list', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50', 'message' => '页码不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100', 'message' => '每页数量不正确'],
    ])]
    public function list()
    {
        $uniacid = $this->session->get('uniacid');
        $isinit = $this->request->input('isinit', 0);
        $res = $this->workspaceServer->list($uniacid, $this->request->all());

        if($isinit == 1){
            $voice_options = $this->videoParams::VOICE;
            $format_options = $this->videoParams::FORMAT;
            $duration_options = $this->videoParams::DURATION;
            $aspect_options = $this->videoParams::RATIO;
            $resolution_options = $this->videoParams::RESOLUTION;
            $modals = $this->modalServer->getModalLevel($uniacid);
        }

        $data = [
            'list' => $res['list'],
            'total' => $res['total'],
            'duration_options' => $duration_options ?? [],
            'format_options' => $format_options ?? [],
            'voice_options' => $voice_options ?? [],
            'aspect_options' => $aspect_options ?? [],
            'resolution_options' => $resolution_options ?? [],
            'modals' => $modals ?? [],
        ];

        return $this->Success($data);
    }

    /**
     * 详情
     */
    #[RequestMapping(path: 'info', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '工作空间编号不正确'],
    ])]
    public function info()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->workspaceServer->get($uniacid, intval($this->request->input('id')));
        return $this->Success(['info' => $data]);
    }

    /**
     * 新增或编辑
     */
    #[RequestMapping(path: 'save', methods: 'post')]
    #[OperationLog(name: '保存工作空间')]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'required|json', 'message' => '数据格式不正确'],
    ])]
    public function save()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->workspaceServer->save($uniacid, $this->request->input('info', '{}'));
        return $this->Success($data, '已保存');
    }

    /**
     * 删除
     */
    #[RequestMapping(path: 'delete', methods: 'post')]
    #[OperationLog(name: '删除工作空间')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '工作空间编号不正确'],
    ])]
    public function delete()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->workspaceServer->delete($uniacid, intval($this->request->input('id')));
        return $this->Success($data, '已删除');
    }

    /**
     * 设置默认工作空间
     */
    #[RequestMapping(path: 'switchdefault', methods: 'post')]
    #[OperationLog(name: '设置默认工作空间')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '工作空间编号不正确'],
    ])]
    public function switchdefault()
    {
        $uniacid = $this->session->get('uniacid');
        $this->workspaceServer->switchDefault($uniacid, intval($this->request->input('id')));
        return $this->Success([], '已设为默认工作空间');
    }

    /**
     * 批量处理 delete删除 up启用 down停用 default设为默认
     */
    #[RequestMapping(path: 'deal', methods: 'post')]
    #[OperationLog(name: '处理工作空间')]
    #[Avalidate(rules: [
        ['name' => 'type', 'rule' => 'required|in:delete,up,down,default', 'message' => '处理类型不正确'],
        ['name' => 'list', 'rule' => 'required|json', 'message' => '数据格式不正确'],
    ])]
    public function deal()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->workspaceServer->deal(
            $uniacid,
            (string) $this->request->input('type', ''),
            $this->request->input('list', '[]')
        );
        return $this->Success($data, '已处理');
    }
}
