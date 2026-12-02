<?php

declare(strict_types=1);


namespace App\Controller\Admin;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;

use App\Server\Site\VersionServer;
use App\Annotation\Avalidate;

#[Controller(prefix: '/admin/version/')]
class VersionController extends AbstractController
{

    #[Inject()]
    protected VersionServer $versionServer;


    /**
     * 列表1
     */
    #[RequestMapping(path: "log", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,50','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
    ])]
    public function log()
    {
        $data = $this->versionServer->list($this->request->all(),'admin');
        return $this->Success($data);
    }

}