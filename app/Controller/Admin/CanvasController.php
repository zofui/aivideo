<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;
use App\Server\Aivideo\AssetServer;
use App\Server\Aivideo\AiworkServer;
use App\Server\Aivideo\CanvasServer;
use App\Server\Aivideo\TaskServer;
use App\Server\Aivideo\VideoParams;
use App\Server\Aivideo\VoiceServer;


use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;
use App\Annotation\Avalidate;

/**
 * AI 工作台
 */
#[Middleware(UniacidAuth::class, 100)]
#[Middleware(AdminAuth::class, 90)]
#[Controller(prefix: '/admin/canvas/')]
class CanvasController extends AbstractController
{
    #[Inject()]
    protected AiworkServer $aiworkServer;

    #[Inject()]
    protected TaskServer $taskServer;

    #[Inject()]
    protected AssetServer $assetServer;

    #[Inject()]
    protected VoiceServer $voiceServer;

    #[Inject()]
    protected CanvasServer $canvasServer;

    /**
     * 获取当前工作空间下的画布列表。
     */
    #[RequestMapping(path: 'list', methods: 'post')]
    public function canvasList()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        return $this->Success(
            $this->canvasServer->list(
                $uniacid,
                intval($admin['id'] ?? 0),
                [
                    'workspace_id' => $this->request->input('workspace_id', 0),
                ]
            ),
            'success'
        );
    }

    /**
     * 新建空白画布。
     */
    #[RequestMapping(path: 'create', methods: 'post')]
    public function canvasCreate()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $workspaceId = $this->request->input('workspace_id', 0);
        $name = $this->request->input('name', '');
        return $this->Success(
            $this->canvasServer->create(
                $uniacid,
                intval($admin['id'] ?? 0),
                [
                    'workspace_id' => $workspaceId,
                    'name' => $name,
                ]
            ),
            '画布已创建'
        );
    }

    /**
     * 加载当前管理员的无限画布。
     */
    #[RequestMapping(path: 'load', methods: 'post')]
    public function canvasLoad()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $canvasId = $this->request->input('canvas_id', 0);
        $workspaceId = $this->request->input('workspace_id', 0);
        $data = $this->canvasServer->load(
            $uniacid,
            intval($admin['id'] ?? 0),
            [
                'canvas_id' => $canvasId,
                'workspace_id' => $workspaceId,
            ]
        );
        return $this->Success($data, 'success');
    }

    /**
     * 保存画布、节点位置/内容及节点任务执行记录。
     */
    #[RequestMapping(path: 'save', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'type', 'rule' => 'required|in:full,node,edge,viewport,meta', 'message' => '画布保存类型不正确'],
        ['name' => 'info', 'rule' => 'json', 'message' => '画布数据不正确'],
    ])]
    public function canvasSave()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $info = json_decode((string) $this->request->input('info', '{}'), true);
        if (!is_array($info)) {
            $info = [];
        }
        $info['type'] = strtolower(trim((string) $this->request->input('type', 'full')));
        $data = $this->canvasServer->save(
            $uniacid,
            intval($admin['id'] ?? 0),
            $info
        );
        return $this->Success($data, '画布已保存');
    }

}
