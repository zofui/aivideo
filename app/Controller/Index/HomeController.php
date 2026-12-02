<?php

declare(strict_types=1);


namespace App\Controller\Index;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use App\Controller\AbstractController;

#[Controller(prefix: '/')]
class HomeController extends AbstractController
{

    // path 以 / 开头时 Hyperf 会当作绝对路径，不会再拼 Controller 的 prefix
    #[RequestMapping(path: "", methods: "get,post")]
    public function index()
    {
        return $this->homeTemplate('index');
    }
    
    #[RequestMapping(path: "about", methods: "get,post")]
    public function about()
    {
        return $this->homeTemplate('about');
    }
    
    #[RequestMapping(path: "case", methods: "get,post")]
    public function case()
    {
        return $this->homeTemplate('case');
    }

    #[RequestMapping(path: "price", methods: "get,post")]
    public function price()
    {
        return $this->homeTemplate('price');
    }


    
}
