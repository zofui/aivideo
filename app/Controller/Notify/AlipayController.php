<?php

declare(strict_types=1);
namespace App\Controller\Notify;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;

use App\Server\Order\OrderServer;
use App\Server\Pay\Alipay;
use App\Server\Site\RunlogServer;

use App\Annotation\Avalidate;

#[Controller(prefix: '/notify/alipay/')]
class AlipayController extends AbstractController
{

    #[Inject()]
    protected OrderServer $orderServer;

    #[Inject()]
    protected RunlogServer $runlogServer;

    #[Inject()]
    protected Alipay $alipay;

    /**
     * 支付宝支付回调
     */
    #[RequestMapping(path: "pay/{uniacid}", methods: "post,get")]
    public function alipay($uniacid)
    {
        $data = $this->request->all();
        try{

            //file_put_contents(BASE_PATH."/runtime/alipay.log", var_export($data, true).PHP_EOL, FILE_APPEND);
            /*$data = [
                'gmt_create' => '2026-10-29 11:08:15',
                'charset' => 'UTF-8',
                'seller_email' => 'zofui@qq.com',
                'subject' => '充值余额',
                'sign' => 'DTZJUy5tyeT6sDhWYcLs3TIGzXnBLyLEBcXK/qQjXhBqJ2V8jjCUtV6dWPRp4Q7qCU3+VN3qZkr23HwVoqnhomN8+/aAEg+zvC7qa/BlZr1QWEbE/lG5Jt0DWtTpfyiW/qfqoZJkopQYhAs1xgeSOPkaSjFVazImqvIJR8qGNRAgcdvcO0v5qh9QbwvKcT9tQfvImZMnTe9xu8kOiszytHS91d2UWor/XQvLTHZejGCVApSKP+URfQpgPEiEaBJw7DR2R1ZTwGrLpppdYXu/Npyfw2yGYn0Tw5h76Rrg2ecaKWky9Nz63M10Sa0YBzf5l6IcTDwg5C+8R05FauoZnA==',
                'body' => '{"uniacid":36}',
                'buyer_open_id' => '016hpJa3NNuo-BB6lQRukhW_8iCnMu_Xe1d7fATsPfJ7OA6',
                'invoice_amount' => '0.01',
                'notify_id' => '2026102901222110816049161488634105',
                'fund_bill_list' => '[{"amount":"0.09","fundChannel":"COUPON"},{"amount":"0.01","fundChannel":"ALIPAYACCOUNT"}]',
                'notify_type' => 'trade_status_sync',
                'trade_status' => 'TRADE_SUCCESS',
                'receipt_amount' => '0.10',
                'buyer_pay_amount' => '0.10',
                'app_id' => '2017112600176791',
                'sign_type' => 'RSA2',
                'seller_id' => '2088122437141447',
                'gmt_payment' => '2026-10-29 11:08:15',
                'notify_time' => '2026-10-29 11:08:16',
                'merchant_app_id' => '2017112600176791',
                'version' => '1.0',
                'out_trade_no' => '261029110732W36W56',
                'total_amount' => '0.10',
                'trade_no' => '2026102922001449161438896795',
                'auth_app_id' => '2017112600176791',
                'buyer_logon_id' => 'xio***@163.com',
                'point_amount' => '0.00',
            ];*/

            $rs = $this->alipay->notify($uniacid,$data);
            return $this->Content('success');
            
        }catch(\Exception $e){
            $this->runlogServer->addLog(3,
                [
                    'name' => '支付宝支付回调',
                    'msg' => $e->getMessage(),
                    'content' => $data,
                ]
            );
            return $this->Content('fail');
        }
    }

}