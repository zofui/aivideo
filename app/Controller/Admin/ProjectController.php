<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Annotation\Avalidate;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;
use App\Server\Aivideo\Project\ProjectServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;

#[Middleware(UniacidAuth::class, 100)]
#[Middleware(AdminAuth::class, 90)]
#[Controller(prefix: '/admin/project/')]
class ProjectController extends AbstractController
{
    #[Inject]
    protected ProjectServer $projectServer;


    #[RequestMapping(path: 'bootstrap', methods: 'post')]
    public function bootstrap()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->projectServer->bootstrap($uniacid);
        return $this->Success($data, 'success');
    }


    #[RequestMapping(path: 'list', methods: 'post')]
    public function list()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->projectServer->list($uniacid, $this->request->all());
        return $this->Success($data, 'success');
    }


    #[RequestMapping(path: 'create', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'json', 'message' => '项目参数格式不正确'],
    ])]
    public function create()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->projectServer->create(
            $uniacid,
            intval($admin['id'] ?? 0),
            $this->request->input('info', '')
        );
        return $this->Success($data, '项目组已创建');
    }


    #[RequestMapping(path: 'info', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
    ])]
    public function info()
    {
        $uniacid = $this->session->get('uniacid');
        $id = intval($this->request->input('id', 0));
        $includeSystem = in_array(
            $this->request->input('include_system', false),
            [true, 1, '1', 'true'],
            true
        );
        $info = $this->projectServer->info($uniacid, $id, $includeSystem);
        return $this->Success($info, 'success');
    }
    

    #[RequestMapping(path: 'save', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
        ['name' => 'info', 'rule' => 'json', 'message' => '项目参数格式不正确'],
    ])]
    public function save()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        return $this->Success(
            $this->projectServer->save($uniacid, intval($admin['id'] ?? 0), [
                'id' => intval($this->request->input('id', 0)),
                'info' => $this->request->input('info', ''),
            ]),
            '项目参数已保存'
        );
    }



    #[RequestMapping(path: 'start', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
    ])]
    public function start()
    {
        $uniacid = $this->session->get('uniacid');
        return $this->Success(
            $this->projectServer->start($uniacid, intval($this->request->input('id', 0))),
            '项目已开始运行'
        );
    }

    #[RequestMapping(path: 'pause', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
    ])]
    public function pause()
    {
        $uniacid = $this->session->get('uniacid');
        return $this->Success(
            $this->projectServer->pause($uniacid, intval($this->request->input('id', 0))),
            '项目已暂停'
        );
    }

    #[RequestMapping(path: 'retry', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
        ['name' => 'event_id', 'rule' => 'required|integer', 'message' => '节点编号不正确'],
    ])]
    public function retry()
    {
        $uniacid = $this->session->get('uniacid');
        return $this->Success(
            $this->projectServer->retryEvent(
                $uniacid,
                intval($this->request->input('id', 0)),
                intval($this->request->input('event_id', 0))
            ),
            '失败节点已重新执行'
        );
    }


    #[RequestMapping(path: 'regenerate', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
        ['name' => 'event_id', 'rule' => 'required|integer', 'message' => '节点编号不正确'],
        ['name' => 'instruction', 'rule' => 'required|max:2000', 'message' => '请输入调整要求'],
        ['name' => 'form', 'rule' => 'json', 'message' => '调整参数格式不正确'],
    ])]
    public function adjustGenerated()
    {
        $uniacid = $this->session->get('uniacid');
        $id = intval($this->request->input('id', 0));
        $event_id = intval($this->request->input('event_id', 0));
        $instruction = (string)$this->request->input('instruction', '');
        $form = (string)$this->request->input('form', '{}');
        $result = $this->projectServer->adjustGeneratedResult($uniacid, $id, $event_id, $instruction, $form);

        return $this->Success($result,'调整任务已发布');
    }


    #[RequestMapping(path: 'message', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
        ['name' => 'content', 'rule' => 'required', 'message' => '请输入项目消息'],
    ])]
    public function message()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        return $this->Success(
            $this->projectServer->message($uniacid, intval($admin['id'] ?? 0), [
                'id' => intval($this->request->input('id', 0)),
                'content' => $this->request->input('content', ''),
                'mention_role_id' => intval($this->request->input('mention_role_id', 0)),
                'start' => $this->request->input('start', false),
                'assets' => $this->request->input('assets', '[]'),
            ]),
            '消息已发送'
        );
    }

    #[RequestMapping(path: 'answer', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
        ['name' => 'event_id', 'rule' => 'required|integer', 'message' => '问题编号不正确'],
        ['name' => 'answers', 'rule' => 'required|json', 'message' => '请选择项目材料'],
    ])]
    public function answer()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        return $this->Success(
            $this->projectServer->answer($uniacid, intval($admin['id'] ?? 0), [
                'id' => intval($this->request->input('id', 0)),
                'event_id' => intval($this->request->input('event_id', 0)),
                'answers' => $this->request->input('answers', '{}'),
                'assets' => $this->request->input('assets', '[]'),
            ]),
            '项目材料已确认，团队继续执行'
        );
    }


    #[RequestMapping(path: 'delete', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '项目组编号不正确'],
    ])]
    public function delete()
    {
        $uniacid = $this->session->get('uniacid');
        return $this->Success(
            $this->projectServer->delete($uniacid, intval($this->request->input('id', 0))),
            '项目组已删除'
        );
    }
}
