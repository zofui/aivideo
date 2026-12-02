<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Annotation\Avalidate;
use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;
use App\Server\Aivideo\AssetLibraryServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Psr\Http\Message\ResponseInterface;

#[Middleware(UniacidAuth::class, 100)]
#[Middleware(AdminAuth::class, 90)]
#[Controller(prefix: '/admin/assets/')]
class AssetController extends AbstractController
{
    #[Inject]
    protected AssetLibraryServer $assetLibraryServer;


    #[RequestMapping(path: 'list', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'pagenum', 'rule' => 'integer|between:1,100', 'message' => '页码不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100', 'message' => '每页数量不正确'],
    ])]
    public function list(): array
    {
        $uniacid = $this->session->get('uniacid');
        $all = $this->request->all();
        $res = $this->assetLibraryServer->list($uniacid, $all);

        $workspace_options = [];
        $chat_options = [];
        $isinit = $all['isinit'] ?? 0;
        if($isinit == 1){
            $workspace_options = $this->assetLibraryServer->workspaceOptions($uniacid);
            $chat_options = $this->assetLibraryServer->chatOptions($uniacid);
        }
        
        $data = [
            'list' => $res['list'],
            'total' => $res['total'],
            'workspace_options' => $workspace_options,
            'chat_options' => $chat_options,
            'max_select_count' => (int) ($res['max_select_count'] ?? 0),
            'max_select_size' => (int) ($res['max_select_size'] ?? 0),
        ];

        return $this->Success($data, 'success');
    }


    #[RequestMapping(path: 'detail', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'source', 'rule' => 'required|in:file,text', 'message' => '资产类型不正确'],
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '资产编号不正确'],
    ])]
    public function detail(): array
    {
        $uniacid = $this->session->get('uniacid');
        $source = $this->request->input('source', '');
        $id = $this->request->input('id', 0);
        $data = $this->assetLibraryServer->detail($uniacid, $source, $id);
        return $this->Success($data, 'success');
    }

    #[RequestMapping(path: 'download', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'source', 'rule' => 'required|in:text', 'message' => '文本资产类型不正确'],
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '资产编号不正确'],
    ])]
    public function downloadAsset(): ResponseInterface
    {
        $uniacid = $this->session->get('uniacid');
        $source = $this->request->input('source', '');
        $id = $this->request->input('id', 0);
        $file = $this->assetLibraryServer->prepareDownload($uniacid, $source, $id);
        return $this->Download(
            $file['path'],
            $file['mime_type'],
            $file['filename']
        );
    }

    #[RequestMapping(path: 'download-link', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '文件资产编号不正确'],
    ])]
    public function downloadLink(): array
    {
        $uniacid = $this->session->get('uniacid');
        $id = $this->request->input('id', 0);
        $data = $this->assetLibraryServer->fileDownloadUrl($uniacid, $id);
        return $this->Success($data, 'success');
    }


    #[RequestMapping(path: 'archive', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'items', 'rule' => 'required|json', 'message' => '请选择要打包的资产'],
    ])]
    public function archive(): array
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $items = $this->request->input('items', '[]');
        $data = $this->assetLibraryServer->createArchive($uniacid, $admin['id'], $items);
        return $this->Success($data, '归档任务已创建');
    }



    #[RequestMapping(path: 'archive-status', methods: 'post')]
    #[Avalidate(rules: [
        ['name' => 'id', 'rule' => 'required|integer', 'message' => '归档任务编号不正确'],
    ])]
    public function archiveStatus(): array
    {
        $uniacid = $this->session->get('uniacid');
        $id = $this->request->input('id', 0);
        $admin = $this->session->get('admin', []);
        $data = $this->assetLibraryServer->archiveStatus($uniacid, $admin['id'], $id);
        return $this->Success($data, 'success');
    }

    #[RequestMapping(path: 'archive-list', methods: 'post')]
    public function archiveList(): array
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->assetLibraryServer->archiveList($uniacid, $admin['id'], 30);
        return $this->Success($data, 'success');
    }
}
