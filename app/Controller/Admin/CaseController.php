<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Annotation\Avalidate;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;
use App\Server\Aivideo\CaseServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;

/**
 * 客户后台案例库。
 */
#[Middleware(UniacidAuth::class, 100)]
#[Middleware(AdminAuth::class, 90)]
#[Controller(prefix: '/admin/case/')]
class CaseController extends AbstractController
{
    #[Inject()]
    protected CaseServer $caseServer;

    #[RequestMapping(path: 'list', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'product_id', 'rule' => 'required|in:image,audio,speech,video', 'message' => '产品类型不正确'],
        ['name' => 'pagenum', 'rule' => 'integer|between:1,100', 'message' => '页码不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100', 'message' => '每页数量不正确'],
    ])]
    public function list(): array
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->caseServer->list(
            $uniacid,
            intval($admin['id'] ?? 0),
            $this->request->all()
        );
        return $this->Success($data);
    }

    #[RequestMapping(path: 'favorite', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'case_id', 'rule' => 'required|integer', 'message' => '案例编号不正确'],
    ])]
    public function favorite(): array
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->caseServer->toggleFavorite(
            $uniacid,
            intval($admin['id'] ?? 0),
            intval($this->request->input('case_id', 0))
        );
        return $this->Success(
            $data,
            !empty($data['is_favorite']) ? '已收藏案例' : '已取消收藏'
        );
    }
}
