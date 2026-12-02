<?php

declare(strict_types=1);
namespace App\Controller\Notify;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;

use App\Server\Order\OrderServer;
use App\Server\Pay\Wxpay;
use App\Server\Pay\WxSeverpay;
use App\Server\Site\RunlogServer;

use App\Common\StatusCode;

#[Controller(prefix: '/notify/wxpay/')]
class WxpayController extends AbstractController
{


    #[Inject()]
    protected OrderServer $orderServer;
    
    #[Inject()]
    protected Wxpay $wxpay;

    #[Inject()]
    protected WxSeverpay $wxSeverpay;

    #[Inject()]
    protected RunlogServer $runlogServer;

    /**
     * 微信支付普通支付回调
     */
    #[RequestMapping(path: "pay/{uniacid}", methods: "post,get")]
    public function wxpay($uniacid)
    {
        $uniacid = intval($uniacid);
        $body = $this->request->getBody()->getContents();
        $Timestamp = $this->request->getHeader('Wechatpay-Timestamp');
        $Nonce = $this->request->getHeader('Wechatpay-Nonce');
        $Signature = $this->request->getHeader('Wechatpay-Signature');
        $Serial = $this->request->getHeader('Wechatpay-Serial');
        try{

            //var_dump($Timestamp,$Nonce,$Signature,$body,$Serial);
            /*$Timestamp = ['1793191706'];
            $Nonce = ['SCTfZF3pYTbCwiMTDESbDJSNQbHrFrce'];
            $Signature = ['DA+Hq1H2M3LwkO5X3Lc+Hb/KRZAZRUdXWbxZIv2+nVEVJI5/C9lT4Jh2/94REYp3y0woffFH3gUMmoTpg+6idFrSs45NM9b46nQdEJ/vRhC8XP6Io6nbpdlb+sL0ffftu+8FHrXgI2Q5ZFHtHJLNassX/LsUazl/lZ5hdY9jX2D1oCa08jfQcYB9r0PG9t6BzOAK1zDoaajlw0tDtEmWgTDva75NNVF3n+vFmWk2HChtUoWoH2ULqq+H+3Cwiq57t2coJYoeBSQGgkb668psJv4oZouoQ76Pmh8bnPmCvv7UC1FbAMm7BMcxPNHzLw8rS5OFyWkvg5dnzvI7HNoUrw=='];
            $body = '{"id":"4a844f9f-4df1-5eec-a015-8dee7c1311ad","create_time":"2026-10-28T20:48:26+08:00","resource_type":"encrypt-resource","event_type":"TRANSACTION.SUCCESS","summary":"支付成功","resource":{"original_type":"transaction","algorithm":"AEAD_AES_256_GCM","ciphertext":"Bsr/kITHcEROzV6hfTO+Q2J6stfJbOugNY9iQuI5cttgG7mnZ+UmJlHjkjG7ngY+Xlh0/exThiiH/nYZ5L6Lw+/4fzkTSn7jaHe8haFXfrSwQLHfhZ5gYxouzCnQQrHer0fn8KdYTLhuZilhYnC0UtbHL7PTXn/COZrg6b67yYgR1Kgx9BcpYbthndH2pGYjAQc0u16mwTtubonFOWwC+7JCjaAHWYz0XIU2EauqoK9A7EGzw26nWTjj+Hdrq+/DzN7HO9sZNV19ivQQsrF4TBQVCJUkDuIVN29jB9cYYveGpCxXj3hrC3hbl/qwSIPNJYNBJAJnifHDP6jLAtyaE3d2hvh7xqehB/q8wxSyL0LtiMFvtRTBzzO3bAZn7VP5Fts1U5SJYI1j+UKhEiqcAT+2V4dMFvJvsVtQnNSQYO8xsBc109PK7HuKP34eUGpzHq999bP5AG/o+hR5Uf+oYOVPLyZr7UTWl7N0WVBGgcb6ie18yNSb5bulp0cPlyGDsDn5d/5uhAyy4ZuQ14eEy1sEa5cfH1xWNctHDcvIShtIQNpXo5f+YdBEM26RivPbcgfZF6fYnRmhsokJJ8AHwTEqR/s/2AtS4r2QKE6ADIaFwQrFwBWMiN2O988m90A=","associated_data":"transaction","nonce":"t3U3XxCcbkfq"}}';
            $Serial = ['PUB_KEY_ID_0112949280012025101600192052000002'];*/

            //file_put_contents(BASE_PATH."/runtime/wxpay.log", var_export([$Timestamp,$Nonce,$Signature,$body,$Serial], true).PHP_EOL, FILE_APPEND);	

            $headers = [
                'Timestamp' => $Timestamp[0] ?? '',
                'Nonce' => $Nonce[0] ?? '',
                'Signature' => $Signature[0] ?? '',
                'Serial' => $Serial[0] ?? '',
            ];
            $rs = $this->wxpay->notify($uniacid,$body,$headers);
            if($rs['status']){
                return $this->Success([],'success');
            }else{
                StatusCode::ERR($rs['message'] ?? 'fail');
            }
        }catch(\Exception $e){
            $err = $e->getMessage();
            $this->runlogServer->addLog(3,
                [
                    'uniacid' => $uniacid,
                    'name' => '微信支付回调',
                    'msg' => $err,
                    'content' => [
                        'body' => $body,
                        'Timestamp' => $Timestamp,
                        'Nonce' => $Nonce,
                        'Signature' => $Signature,
                        'Serial' => $Serial,
                    ],
                ]
            );
            return $this->Error('fail');
        }
    }

    /**
     * 微信支付退款回调
     */
    #[RequestMapping(path: "refund/{uniacid}", methods: "post,get")]
    public function wxrefund(string|int $uniacid)
    {
        $uniacid = intval($uniacid);
        $body = $this->request->getBody()->getContents();
        $Timestamp = $this->request->getHeader('Wechatpay-Timestamp');
        $Nonce = $this->request->getHeader('Wechatpay-Nonce');
        $Signature = $this->request->getHeader('Wechatpay-Signature');
        $Serial = $this->request->getHeader('Wechatpay-Serial');
        try{
            /*
            var_dump($Timestamp,$Nonce,$Signature,$body);
            $Timestamp = ['1760669643'];
            $Nonce = ['EttcgXzxybW58my4BPTnpC0522zSXGux'];
            $Signature = ['NU25fHGZ1GphyAKxz/ZK8cTsmIGE5hgtMhV8tB/JJDjmgLyU3Ia8leHbYpRAh78lbw0ChS5Id8LulpGIj0pcrbR/HVAPGQav2emiPP7N72g8Q2I/rZjCZ1EmS33yTX010qexQOTjl8smpqhQsiGT7mk/4lZ0WuIPkiMb462ial4rYqZK6CHFwQwctp4nguh2T45dOL4nT860anLuftVSdjJ6kjYUhEeQoxH8cLGzc0gTjMEzLurWO3eWfF4d+CrokGmuxGd4ybx6MR45xIUQJvT8YfkOSw2S0rDg8uulYo53acSpn97m85wTJWGp+JODDOXduXJut1MIUO/XLXPMrA=='];
            $body = '{"id":"8e3570b4-ea21-58eb-9acc-f90f871485f2","create_time":"2025-10-17T10:50:48+08:00","resource_type":"encrypt-resource","event_type":"REFUND.SUCCESS","summary":"退款成功","resource":{"original_type":"refund","algorithm":"AEAD_AES_256_GCM","ciphertext":"e0X+hzUkYqV++G4uu/IW8TixYzYdo8kx2aaH+PX9YYQ8fJobsfyzI4wlvnOo/X6A/uKlmgCkfRherdzdYY5lpYLaoC+LPDsP0Qr/f9x7RASM2eJPeZMN30gZFR+jb9rMcA8ERZRXfwPZ1yRgjWrVZ3322vVxZmnJP4tl0MPnEv8RDATC89wHR5/yUOxvQSd03Yb0Zj3FdbMuEQq0eommAU9tlmjIk3RJyzE+3OlXtBHX6VawYuGpsBQ9LRPPnEZoZHsxR2hIjcRfinhJLczXHCv5PoM3oLZIr0akH/GnsU7ceGhD9gKR2naFBJXEM6RD5gLxtPAJ5PJ7sYFstLvQiDkkiK1P0z/pZU2bfiaHzwT8BnBypJKkKndHAFh9DH0B8XOmDjAg73zeTMtAuKGQoaCbFeXFSDkBq328VLbaBv1ZawTkw4uvlnAoaXP69hlsTXPuy7komQfn9vcermClVf1xQ3OWLhvZTXOm0gytLrRIwSlS5+BqMsCgzLQJZksM","associated_data":"refund","nonce":"lBxFfp1WrYRz"}}';
            */

            $headers = [
                'Timestamp' => $Timestamp[0] ?? '',
                'Nonce' => $Nonce[0] ?? '',
                'Signature' => $Signature[0] ?? '',
                'Serial' => $Serial[0] ?? '',
            ];
            $rs = $this->wxpay->notifyRefund($uniacid,$body,$headers);
            if($rs['status']){
                return $this->Success([],'success');
            }else{
                StatusCode::ERR($rs['message'] ?? 'fail');
            }
        }catch(\Exception $e){
            $err = $e->getMessage();
            $this->runlogServer->addLog(3,
                [
                    'uniacid' => $uniacid,
                    'name' => '微信退款回调',
                    'msg' => $err,
                    'content' => [
                        'body' => $body,
                        'Timestamp' => $Timestamp,
                        'Nonce' => $Nonce,
                        'Signature' => $Signature,
                        'Serial' => $Serial,
                    ],
                ]
            );
            return $this->Error($err);
        }
    }
    

}