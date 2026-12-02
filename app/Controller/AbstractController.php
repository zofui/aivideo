<?php

declare(strict_types=1);


namespace App\Controller;

use Hyperf\Context\Context;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as Response;
use Psr\Http\Message\ResponseInterface;

use Psr\Container\ContainerInterface;
use Hyperf\HttpMessage\Stream\SwooleFileStream;
use Hyperf\HttpMessage\Stream\SwooleStream;

use Hyperf\Contract\SessionInterface;
use App\Common\StatusCode;
use App\Common\Util;
use App\Server\Settings\SettingServer;
use App\Server\Mpapp\WxgzhServer;

use App\Model\Mpapp\Mpappset;

abstract class AbstractController
{
    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected RequestInterface $request;

    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected SettingServer $settingServer;

    #[Inject]
    protected Util $util;

    #[Inject()]
    protected Response $response;

    #[Inject()]
    protected WxgzhServer $wxgzhServer;

    public function Download($file,$filetype,$outname){
        if($file instanceof SwooleFileStream){
            $filedata = $file;
        }else{
            if (!file_exists($file)) {
                $this->Fail('文件不存在');
            }
            $filedata = new SwooleFileStream($file);
        }
        
        $response = Context::get(ResponseInterface::class);
        $encodedFileName = rawurlencode($outname);

        // 使用内存中的内容创建响应
        return $response
            ->withHeader('Content-Type', $filetype)
            ->withHeader('Content-Disposition', 'attachment; filename="' . $encodedFileName . '"')
            ->withHeader('Content-Disposition', 'attachment; filename*=UTF-8\'\'' . $encodedFileName)
            //->withHeader('Content-Length', strlen($fileContent))
            ->withBody($filedata);
    }


    /**
     * 500错误
     */
    public function Error($message='error'){
        $response = Context::get(ResponseInterface::class);
        return $response->withStatus(500)
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withBody(new SwooleStream($message));
    }


    public function Fail($message='error'){
        return [
            'status' => StatusCode::ERROR,
            'message' => $message,
        ];
    }

    public function Success(array $data,$message='success'){

        // 设置小程序端需要获取openid
        $platform = $this->session->get('platform');
        if(in_array($platform,['mp-weixin','mp-alipay'])){
            $openid = $this->session->get('openid');
            if(empty($openid)){
                $data['needopneid'] = 1;
            }
        }

        return [
            'status' => StatusCode::SUCCESS,
            'message' => $message,
            'data' => $data,
        ];
    }


    public function Content($content='success'){
        $response = Context::get(ResponseInterface::class);
        return $response->withStatus(200)
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withBody(new SwooleStream($content));
    }


    public function Html($content='success'){
        $response = Context::get(ResponseInterface::class);
        return $response->withStatus(200)
            ->withHeader('content-type', 'text/html; charset=utf-8')
            ->withBody(new SwooleStream($content));
    }

    
    public function Imaged($content){
        $response = Context::get(ResponseInterface::class);
        return $response->withStatus(200)
            ->withHeader('Content-Type', 'image/png')
            ->withHeader('Cache-Control', 'no-cache, no-store')
            ->withHeader('Pragma', 'no-cache')
            ->withBody(new SwooleStream($content));
    }

    // 校验鉴权文件
    public function CheckFile($path){
        if(strpos($path,'.txt') !== false || strpos($path,'.html') !== false){
            $proname = str_replace(['.txt','.html'],'',$path);  
            $content = Mpappset::where('keyname',$path)->orWhere('keyname', $proname)->first();
            if(!empty($content['id'])){
                return $this->Content($content['params']);
            }
        }
        return false;
    }


    /**
     * h5主页
     */
    public function h5Index($uniacid)
    {
        // 获取openid
        $query = $this->request->input('query');
        $openid = $this->session->get('openid','');
        $headers = $this->request->getHeader('user-agent');

        if(!empty($headers[0]) && stripos($headers[0], 'MicroMessenger') !== false && empty($openid)){
            $pathinfo = '';
            if(!empty($query)){
                $pathinfo = base64_decode($query);
            }
            $oldurl = $this->util->appH5Url($uniacid,$pathinfo);
            $this->session->set('redirect_uri',$oldurl);

            $url = $this->wxgzhServer->getAuthurl($uniacid);
            return $this->response->redirect($url);

        // 如果携带query参数，重定向至使用hash路由的
        }else{
            $pathinfo = '';
            if(!empty($query)){
                $pathinfo = base64_decode($query);
            }
            if(!empty($pathinfo)){
                $url = $this->util->appH5Url($uniacid,$pathinfo);
                return $this->response->redirect($url);
            }
        }

        try{
            $content = $this->wxgzhServer->getTemplate($uniacid);
            return $this->Html($content);
        }catch(\Exception $e){
            return $this->Error($e->getMessage());
        }
    }
    
    // 管理后台模板
    public function webTemplate()
    {

        $htmlPath = BASE_PATH.'/template/web/index.html';
        if (file_exists($htmlPath)) {
            $result = file_get_contents($htmlPath);

            return Context::get(ResponseInterface::class)
            ->withStatus(200)
            ->withAddedHeader('content-type', 'text/html; charset=utf-8')
            ->withBody(new SwooleStream($result));
        }
        return Context::get(ResponseInterface::class)->withStatus(404);
    }


    // home模板
    public function homeTemplate(string $path)
    {

        $htmlPath = BASE_PATH.'/template/home/'.$path.'.html';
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
