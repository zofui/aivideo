<?php

declare(strict_types=1);

namespace App\Controller\Site;

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\SuperAdminAuth;
use App\Server\Aivideo\VoiceServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;

/**
 * 站点后台音色管理。
 */
#[Middleware(SuperAdminAuth::class)]
#[Controller(prefix: '/siteadmin/voice/')]
class VoiceController extends AbstractController
{
    #[Inject()]
    protected VoiceServer $voiceServer;

    #[RequestMapping(path: 'list', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules: [
        ['name' => 'pagenum', 'rule' => 'integer|between:1,100', 'message' => '页码不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100', 'message' => '每页数量不正确'],
    ])]
    public function list(): array
    {
        return $this->Success($this->voiceServer->adminList($this->request->all()));
    }

    #[RequestMapping(path: 'categorylist', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    public function categoryList(): array
    {
        return $this->Success($this->voiceServer->categoryList());
    }

    #[RequestMapping(path: 'categorysave', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '保存音色分类', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'json', 'message' => '分类数据格式不正确'],
    ])]
    public function categorySave(): array
    {
        $data = $this->voiceServer->saveCategory($this->request->input('info'));
        return $this->Success($data, '音色分类已保存');
    }

    #[RequestMapping(path: 'categorydelete', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '删除音色分类', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '分类编号不正确'],
    ])]
    public function categoryDelete(): array
    {
        $this->voiceServer->deleteCategory(intval($this->request->input('id', 0)));
        return $this->Success([], '音色分类已删除');
    }


    #[RequestMapping(path: 'categoryimport', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '导入音色分类', inapp: false)]
    public function categoryImport(): array
    {
        $this->voiceServer->categoryImport();
        return $this->Success([], '音色分类导入完成');
    }



    #[RequestMapping(path: 'save', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '保存音色', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'json', 'message' => '音色数据格式不正确'],
    ])]
    public function save(): array
    {
        $admin = $this->session->get('admin');
        $data = $this->voiceServer->save(0, $admin['id'], $this->request->input('info'));
        return $this->Success($data, '音色已保存');
    }


    #[RequestMapping(path: 'import', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '导入音色模板', inapp: false)]
    public function import(): array
    {
        $admin = $this->session->get('admin');
        $this->voiceServer->import($admin['id']);
        return $this->Success([], '音色导入完成');
    }


    #[RequestMapping(path: 'deal', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '处理音色', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'type', 'rule' => 'in:delete,up,down', 'message' => '处理类型不正确'],
        ['name' => 'list', 'rule' => 'json', 'message' => '音色数据不正确'],
    ])]
    public function deal(): array
    {
        $data = $this->voiceServer->deal(
            $this->request->input('list', '[]'),
            (string)$this->request->input('type', '')
        );
        return $this->Success($data, '音色已处理');
    }

    #[RequestMapping(path: 'reversesort', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '倒转音色排序', inapp: false)]
    public function reverseSort(): array
    {
        return $this->Success(
            $this->voiceServer->reverseSort(),
            '音色排序已倒转'
        );
    }
}
