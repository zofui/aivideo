<?php

declare(strict_types=1);
namespace App\Controller\Index;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;


#[Controller(prefix: '/index/')]
class AppController extends AbstractController
{



    #[RequestMapping(path: "{platid}", methods: "get")]
    public function index($platid)
    {
        if(empty($platid)){
            return $this->Error('Platid Error');
        }
        // 校验文件
        $rs = $this->CheckFile($platid);
        if($rs){
            return $rs;
        }
        // 解码平台编号
        $uniacid = $this->wxgzhServer->checkPlatid($platid);

        // 返回主页
        return $this->h5Index($uniacid);
        
    }

    

}