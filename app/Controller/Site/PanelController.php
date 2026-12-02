<?php

declare(strict_types=1);


namespace App\Controller\Site;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\SuperAdminAuth;

use App\Server\Site\AppsServer;
use App\Server\Data\PanelServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Controller(prefix: '/siteadmin/panel/')]
class PanelController extends AbstractController
{

    #[Inject()]
    protected PanelServer $panelServer;

    #[Inject()]
    protected AppsServer $appsServer;


    #[RequestMapping(path: "index", methods: "post")]
    #[Middleware(SuperAdminAuth::class,90)]
    public function index()
    {
        $range = (string)$this->request->input('range','7d');
        $data = $this->panelServer->siteDashboardData($range);
        return $this->Success($data);
    }
    

    

}
