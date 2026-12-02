<?php

declare(strict_types=1);

namespace App\Controller\Site;

use App\Annotation\Avalidate;
use App\Annotation\OperationLog;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\SuperAdminAuth;
use App\Server\Aivideo\ImageStyleServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;

#[Middleware(SuperAdminAuth::class)]
#[Middleware(AdminAuth::class)]
#[Controller(prefix: '/siteadmin/image-style/')]
class ImageStyleController extends AbstractController
{

    #[Inject]
    protected ImageStyleServer $imageStyleServer;



    #[RequestMapping(path: 'list', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'pagenum', 'rule' => 'integer|between:1,100', 'message' => '页码不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100', 'message' => '每页数量不正确'],
    ])]
    public function list(): array
    {
        $all = $this->request->all();
        $isinit = $this->request->input('isinit', 0);
        $res = $this->imageStyleServer->adminList($all);
        if($isinit == 1){
            $categories = $this->imageStyleServer->categories(false);
        }
        
        $data = [
            'list' => $res['list'],
            'total' => $res['total'],
            'categories' => $categories ?? [],
        ];

        return $this->Success($data);
    }


    #[RequestMapping(path: 'categorylist', methods: 'post')]
    public function categoryList(): array
    {
        $all = $this->request->all();
        $data = $this->imageStyleServer->categoryList($all);
        return $this->Success($data);
    }



    #[RequestMapping(path: 'save', methods: 'post')]
    #[OperationLog(name: '保存图片风格', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'json', 'message' => '图片风格数据格式不正确'],
    ])]
    public function save(): array
    {
        $info = $this->request->input('info');
        $admin = $this->session->get('admin', []);
        $data = $this->imageStyleServer->save(intval($admin['id'] ?? 0), $info);
        return $this->Success($data, '已保存');
    }

    #[RequestMapping(path: 'delete', methods: 'post')]
    #[OperationLog(name: '删除图片风格', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'list', 'rule' => 'json', 'message' => '图片风格数据不正确'],
    ])]
    public function delete(): array
    {
        $list = $this->request->input('list', '[]');
        $res = $this->imageStyleServer->delete($list);
        $data = ['count' => $res];
        return $this->Success($data, '已删除');
    }


    #[RequestMapping(path: 'categorysave', methods: 'post')]
    #[OperationLog(name: '保存图片风格分类', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'info', 'rule' => 'json', 'message' => '分类数据格式不正确'],
    ])]
    public function categorySave(): array
    {
        $info = $this->request->input('info');
        $data = $this->imageStyleServer->saveCategory($info);
        return $this->Success($data, '已保存');
    }


    #[RequestMapping(path: 'categorydelete', methods: 'post')]
    #[OperationLog(name: '删除图片风格分类', inapp: false)]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '分类编号不正确'],
    ])]
    public function categoryDelete(): array
    {
        $id = $this->request->input('id', 0);
        $res = $this->imageStyleServer->deleteCategory($id);
        $data = ['count' => $res];
        return $this->Success($data, '已删除');
    }


    #[RequestMapping(path: 'categoryimport', methods: 'post')]
    #[OperationLog(name: '导入图片风格分类', inapp: false)]
    public function categoryImport(): array
    {
        $result = $this->imageStyleServer->importCategories();
        $data = [
            'inserted' => $result['inserted'],
            'skipped' => $result['skipped'],
        ];
        return $this->Success($data, '分类导入完成');
    }


    #[RequestMapping(path: 'import', methods: 'post')]
    #[OperationLog(name: '导入图片风格', inapp: false)]
    public function import(): array
    {
        $uniacid = intval($this->session->get('uniacid', 0));
        $admin = $this->session->get('admin', []);
        $result = $this->imageStyleServer->import($uniacid, intval($admin['id'] ?? 0));
        return $this->Success(
            $result,
            sprintf(
                '导入完成：新增分类 %d 个，新增风格 %d 个，已提交生成风格图 %d 个，失败 %d 个',
                $result['inserted_categories'],
                $result['inserted_styles'],
                $result['queued_previews'],
                $result['failed_previews']
            )
        );
    }
}
