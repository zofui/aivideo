<?php

declare(strict_types=1);


namespace App\Controller\Site;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;
use App\Controller\AbstractController;

use App\Middleware\SuperAdminAuth;
use App\Middleware\AdminAuth;
use App\Annotation\OperationLog;
use App\Annotation\Avalidate;

use App\Server\Site\CacheServer;

#[Controller(prefix: '/admin/cache/')]
#[Middleware(SuperAdminAuth::class)]
class CacheController extends AbstractController
{

    #[Inject()]
    protected CacheServer $cacheServer;

    

    /**
     * 列表
     */
    #[RequestMapping(path: "list", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function list()
    {
        $data = $this->cacheServer->list($this->request->all());
        return $this->Success($data);
    }


    /**
     * 批量处理
     */
    #[RequestMapping(path: "delete", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'删除缓存',inapp:false)]
    public function delete()
    {
        $admin = $this->session->get('admin');
        $type = $this->request->input('type','');
        $key = $this->request->input('key','');
        $uniacid = $this->request->input('uniacid');

        $data = $this->cacheServer->delCache($uniacid,$type,$key);

        return $this->Success($data,'已清理');
    }


}