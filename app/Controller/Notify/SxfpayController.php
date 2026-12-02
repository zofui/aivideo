<?php

declare(strict_types=1);
namespace App\Controller\Notify;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;

use App\Server\Order\OrderServer;
use App\Server\Pay\Sxfpay;
use App\Server\Site\RunlogServer;

use App\Annotation\Avalidate;

#[Controller(prefix: '/notify/sxfpay/')]
class SxfpayController extends AbstractController
{

    #[Inject()]
    protected OrderServer $orderServer;

    #[Inject()]
    protected RunlogServer $runlogServer;

    #[Inject()]
    protected Sxfpay $sxfpay;


    /**
     * 进件回调
     */
    #[RequestMapping(path: "incom/{uniacid}", methods: "post,get")]
    public function incom($uniacid): string
    {
        $data = $this->request->all();
        var_dump($data);
        
        return 'success';
    }

    /**
     * 支付回调
     */
    #[RequestMapping(path: "pay/{uniacid}", methods: "post,get")]
    public function pay($uniacid)
    {
        $uniacid = intval($uniacid);
        $body = $this->request->getBody()->getContents();
        try{

            //file_put_contents(BASE_PATH."/runtime/sxfpay.log", var_export($body, true).PHP_EOL, FILE_APPEND);
            //$body = 'aaa';
            $rs = $this->sxfpay->notify($uniacid,$body);
            if($rs['status']){
                return [
                    'code' => 'success',
                    'msg' => '成功',
                ];
            }else{
                return $this->Fail('fail');
            }
        }catch(\Exception $e){
            $this->runlogServer->addLog(3,
                [
                    'name' => '随行付支付回调',
                    'msg' => $e->getMessage(),
                    'content' => $body,
                ]
            );
            return $this->Fail($e->getMessage());
        }
    }

    /**
     * 退款回调
     */
    #[RequestMapping(path: "refund/{uniacid}", methods: "post,get")]
    public function refund($uniacid)
    {
        $uniacid = intval($uniacid);
        $body = $this->request->getBody()->getContents();
        try{
            file_put_contents(BASE_PATH."/runtime/sxfpay.log", var_export($body, true).PHP_EOL, FILE_APPEND);
            //var_dump($body);
            $rs = $this->sxfpay->refundNotify($uniacid,$body);
            if($rs['status']){
                return [
                    'code' => 'success',
                    'msg' => '成功',
                ];
            }else{
                return $this->Fail('fail');
            }
        }catch(\Exception $e){
            $this->runlogServer->addLog(3,
                [
                    'name' => '随行付退款回调',
                    'msg' => $e->getMessage(),
                    'content' => $body,
                ]
            );
            return $this->Fail($e->getMessage());
        }
    }
    

}