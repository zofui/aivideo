<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Annotation\Avalidate;
use App\Common\StatusCode;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;
use App\Server\Aivideo\BatchServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;

/**
 * AI 工作台批量任务画布。
 */
#[Middleware(UniacidAuth::class, 100)]
#[Middleware(AdminAuth::class, 90)]
#[Controller(prefix: '/admin/batch/')]
class BatchController extends AbstractController
{
    #[Inject]
    protected BatchServer $batchServer;

    #[RequestMapping(path: 'chat/create', methods: 'post')]
    public function chatCreate()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->batchServer->create(
            $uniacid,
            intval($admin['id'] ?? 0),
            $this->request->all()
        );
        return $this->Success($data, '新对话已创建');
    }

    #[RequestMapping(path: 'chat/list', methods: 'post')]
    public function chatList()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->batchServer->list(
            $uniacid,
            $this->request->all()
        );
        return $this->Success($data, 'success');
    }

    #[RequestMapping(path: 'chat/load', methods: 'post')]
    public function chatLoad()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->batchServer->load(
            $uniacid,
            intval($this->request->input('id', 0))
        );
        return $this->Success($data, 'success');
    }

    #[RequestMapping(path: 'chat/save', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'required|json', 'message' => '批量画布数据格式不正确'],
    ])]
    public function chatSave()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $info = json_decode((string)$this->request->input('info', ''), true);
        if (!is_array($info)) {
            StatusCode::ERR('批量画布数据格式不正确');
        }
        $data = $this->batchServer->save(
            $uniacid,
            intval($admin['id'] ?? 0),
            $info
        );
        return $this->Success($data, '批量画布已保存');
    }

    #[RequestMapping(path: 'chat/submit', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '对话编号不正确'],
        ['name' => 'items', 'rule' => 'required|json', 'message' => '任务数据格式不正确'],
        ['name' => 'base_config', 'rule' => 'required|json', 'message' => '公共配置格式不正确'],
    ])]
    public function chatSubmit()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->batchServer->submit(
            $uniacid,
            intval($admin['id'] ?? 0),
            intval($this->request->input('id', 0)),
            (string)$this->request->input('items', ''),
            (string)$this->request->input('base_config', ''),
            (string)$this->request->input('idempotency_key', '')
        );
        return $this->Success($data, '批量任务已提交');
    }

    #[RequestMapping(path: 'chat/retry', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '对话编号不正确'],
    ])]
    public function chatRetry()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $taskIds = $this->request->input('task_ids', []);
        $data = $this->batchServer->retry(
            $uniacid,
            intval($admin['id'] ?? 0),
            intval($this->request->input('id', 0)),
            is_array($taskIds) ? $taskIds : []
        );
        return $this->Success($data, '失败任务已重新提交');
    }
}
