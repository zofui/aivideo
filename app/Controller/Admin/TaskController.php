<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Annotation\Avalidate;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;
use App\Server\Aivideo\TaskServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;

/**
 * AI 任务管理
 */
#[Middleware(UniacidAuth::class, 100)]
#[Middleware(AdminAuth::class, 90)]
#[Controller(prefix: '/admin/task/')]
class TaskController extends AbstractController
{
    #[Inject()]
    protected TaskServer $taskServer;

    /**
     * 任务列表
     */
    #[RequestMapping(path: 'list', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'pagenum', 'rule' => 'integer|between:1,10000', 'message' => '页码不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100', 'message' => '每页数量不正确'],
    ])]
    public function list(): array
    {
        $uniacid = $this->session->get('uniacid');
        $keyword = $this->request->input('keyword', '');
        $product_id = $this->request->input('product_id', '');
        $status = $this->request->input('status', '');
        $filer = [
            'keyword' => $keyword,
            'product_id' => $product_id,
            'status' => $status,
            'unset' => $this->request->input('unset', 0),
            'start_date' => $this->request->input('start_date', ''),
            'end_date' => $this->request->input('end_date', ''),
            'pagenum' => $this->request->input('pagenum', 1),
            'pagesize' => $this->request->input('pagesize', 10),
        ];
        $data = $this->taskServer->getTasks($uniacid, $filer);
        $data['summary'] = $this->taskServer->getTaskSummary(
            $uniacid,
            $product_id,
            (string)$this->request->input('start_date', ''),
            (string)$this->request->input('end_date', '')
        );

        return $this->Success($data);
    }

    #[RequestMapping(path: 'delete', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'list', 'rule' => 'required|json', 'message' => '请选择要删除的任务'],
    ])]
    public function delete(): array
    {
        $uniacid = $this->session->get('uniacid');
        $list = $this->request->input('list', '');
        $count = $this->taskServer->moveTasksToRecycle(
            $uniacid,
            $list
        );

        return $this->Success(['count' => $count], '已移入回收站');
    }

    /**
     * 彻底删除回收站任务及关联数据
     */
    #[RequestMapping(path: 'purge', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'list', 'rule' => 'required|json', 'message' => '请选择要彻底删除的任务'],
    ])]
    public function purge(): array
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->taskServer->purgeTasks(
            $uniacid,
            (string)$this->request->input('list', '[]')
        );

        return $this->Success($data, '任务及关联数据已彻底删除');
    }

    /**
     * 恢复任务
     */
    #[RequestMapping(path: 'restore', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '任务编号不正确'],
    ])]
    public function restore(): array
    {
        $uniacid = $this->session->get('uniacid');
        $count = $this->taskServer->restoreTasks(
            $uniacid,
            [intval($this->request->input('id', 0))]
        );

        return $this->Success(['count' => $count], '任务已恢复');
    }
}
