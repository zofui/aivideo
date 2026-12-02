<?php

declare(strict_types=1);

namespace App\Controller\Site;

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\SuperAdminAuth;
use App\Server\Aivideo\CaseServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;

/**
 * 站点后台案例管理。
 */
#[Middleware(SuperAdminAuth::class)]
#[Controller(prefix: '/siteadmin/case/')]
class CaseController extends AbstractController
{
    #[Inject()]
    protected CaseServer $caseServer;

    #[RequestMapping(path: 'list', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules: [
        ['name' => 'pagenum', 'rule' => 'integer|between:1,100', 'message' => '页码不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100', 'message' => '每页数量不正确'],
    ])]
    public function list(): array
    {
        $data = $this->caseServer->adminList($this->request->all());
        return $this->Success($data);
    }

    #[RequestMapping(path: 'save', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '添加编辑案例', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'json', 'message' => '案例数据格式不正确'],
    ])]
    public function save(): array
    {
        $data = $this->caseServer->save($this->request->input('info'));
        return $this->Success($data, '案例已保存');
    }

    #[RequestMapping(path: 'delete', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '删除案例', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'list', 'rule' => 'json', 'message' => '案例数据不正确'],
    ])]
    public function delete(): array
    {
        $count = $this->caseServer->delete($this->request->input('list', '[]'));
        return $this->Success(['count' => $count], '案例已删除');
    }

    #[RequestMapping(path: 'categorylist', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules: [
        ['name' => 'product_id', 'rule' => 'required|in:image,audio,speech,video', 'message' => '产品类型不正确'],
    ])]
    public function categoryList(): array
    {
        $data = $this->caseServer->categoryList($this->request->all());
        return $this->Success($data);
    }

    #[RequestMapping(path: 'categorysave', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '保存案例分类', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'json', 'message' => '分类数据格式不正确'],
    ])]
    public function categorySave(): array
    {
        $data = $this->caseServer->saveCategory($this->request->input('info'));
        return $this->Success($data, '案例分类已保存');
    }


    #[RequestMapping(path: 'categoryimport', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    public function categoryimport(): array
    {
        $data = $this->caseServer->categoryimport();
        return $this->Success($data,'已导入');
    }


    #[RequestMapping(path: 'categorydelete', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '删除案例分类', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '分类编号不正确'],
    ])]
    public function categoryDelete(): array
    {
        $this->caseServer->deleteCategory(intval($this->request->input('id', 0)));
        return $this->Success([], '案例分类已删除');
    }

    #[RequestMapping(path: 'import', methods: 'post')]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name: '导入案例', inapp: false)]
    public function import(): array
    {
        $data = $this->caseServer->import();
        return $this->Success($data, '案例导入完成');
    }
}
