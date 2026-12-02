<?php

declare(strict_types=1);


namespace App\Controller\Index;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use App\Controller\AbstractController;

#[Controller(prefix: '/site/')]
class SiteController extends AbstractController
{

    // path 以 / 开头时 Hyperf 会当作绝对路径，不会再拼 Controller 的 prefix
    #[RequestMapping(path: "/{prefix:case|image-style|voice|apps|order|account|update|siteset|notice|sitelog}/{subpath:.*}", methods: "get")]
    public function mixed()
    {
        return $this->webTemplate();
    }


}
