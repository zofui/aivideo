<?php

declare(strict_types=1);


namespace App\Controller\Index;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\Context\Context;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Psr\Http\Message\ResponseInterface;

use App\Controller\AbstractController;


#[Controller(prefix: '/admin/')]
class AdminController extends AbstractController
{

    // path 以 / 开头时 Hyperf 会当作绝对路径，不会再拼 Controller 的 prefix
    #[RequestMapping(path: "/admin", methods: "get")]
    public function admin()
    {
        return $this->webTemplate();
    }
    
    
    #[RequestMapping(path: "/admin/", methods: "get")]
    public function adminb()
    {
        return $this->webTemplate();
    }

    
    #[RequestMapping(path: "/{prefix:login|setup|register|panel}", methods: "get")]
    public function dmixed()
    {
        return $this->webTemplate();
    }

    #[RequestMapping(path: "/{prefix:panel|login|aiwork|setup|money|task|workspace|setting|message|aiworkf|aiworkb|aiworkp|assets}/{subpath:.*}", methods: "get")]
    public function mixed()
    {
        return $this->webTemplate();
    }

    #[RequestMapping(path: "authsuccess", methods: "get,post")]
    public function authsuccess()
    {
        $htmlPath = BASE_PATH.'/template/html/authsuccess.html';
        if (file_exists($htmlPath)) {
            $result = file_get_contents($htmlPath);

            return Context::get(ResponseInterface::class)
            ->withStatus(200)
            ->withAddedHeader('content-type', 'text/html; charset=utf-8')
            ->withBody(new SwooleStream($result));
        }
        return Context::get(ResponseInterface::class)->withStatus(404);
    }

}
