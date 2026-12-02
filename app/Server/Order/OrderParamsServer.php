<?php

declare(strict_types = 1);

namespace App\Server\Order;

use Hyperf\Di\Annotation\Inject;
use App\Annotation\Avalidate;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Common\StatusCode;
use App\Common\Util;

use App\Server\Settings\SettingServer;

class OrderParamsServer
{

    #[Inject()]
    protected SettingServer $settingServer;

    const ORDER_WAITPAY = 0;
    const ORDER_PAYED = 1;
    const ORDER_SENDED = 5;
    const ORDER_GETED = 7;
    const ORDER_COMED = 10;
    const ORDER_REFUNDED = 15;

    public $orderStatus = [
        ['value'=>self::ORDER_WAITPAY,'label'=>'未支付'],
        ['value'=>self::ORDER_PAYED,'label'=>'已支付'],
        ['value'=>self::ORDER_SENDED,'label'=>'已发货'],
        ['value'=>self::ORDER_GETED,'label'=>'已收货'],
        ['value'=>self::ORDER_COMED,'label'=>'已完成'],
        ['value'=>self::ORDER_REFUNDED,'label'=>'已退款'],
    ];

    public $taketype = [
        ['value'=>1,'label'=>'到店自提'],
        ['value'=>2,'label'=>'快递配送'],
        ['value'=>3,'label'=>'配送到家'],
        ['value'=>4,'label'=>'自动发货'],
    ];
    
    public $toshop = 1;
    public $express = 2;
    public $deliverhome = 3;
    public $autosend = 4;

    public $payedstatus = [
        self::ORDER_PAYED,
        self::ORDER_SENDED,
        self::ORDER_GETED,
        self::ORDER_COMED,
        self::ORDER_REFUNDED,
    ];
    

    public $apitype = [
        ['value'=>0,'label'=>'无'],
        ['value'=>1,'label'=>'微信支付普通商户'],
        ['value'=>2,'label'=>'随行付微信'],
        ['value'=>3,'label'=>'支付宝普通商户'],
        ['value'=>4,'label'=>'随行付支付宝'],
    ];


    public int $order_waitpay = self::ORDER_WAITPAY;
    public int $order_payed = self::ORDER_PAYED;
    public int $order_sended = self::ORDER_SENDED;
    public int $order_geted = self::ORDER_GETED;
    public int $order_comed = self::ORDER_COMED;
    public int $order_refunded = self::ORDER_REFUNDED;

    // 需处理库存的订单
    public $deStockOrder = [1];

    // 支付即完成订单
    public $autoCompleteOrder = [1];

    public $canrefund = [
        self::ORDER_PAYED,
        self::ORDER_SENDED,
        self::ORDER_GETED,
        self::ORDER_COMED,
    ];

    /**
     * 订单类型
     */
    public function orderType($type=0)
    {   
        $list = [
            ['id'=>1,'name'=>'充值余额订单'],
        ];
        $value = [];
        if($type > 0){
            foreach ($list as $v) {
                if($v['id'] == $type){
                    $value = $v;
                    break;
                }
            }
        }
        return [
            'list' => $list,
            'value' => $value,
        ];
    }


    public const WXPAY = 0;
    public const ALIPAY = 1;
    public const BALANCE = 2;

    /**
     * 支付类型
     */
    public function getPaytype($type)
    {   
        $str = '微信支付';
        if($type == self::ALIPAY){
            $str = '支付宝支付';
        }elseif($type == self::BALANCE){
            $str = '余额支付';
        }
        return $str;
    }

    /**
     * 取货方式
     * @param int $type
     * @return string
     */
    public function getTaketype($type)
    {
        foreach($this->taketype as $v){
            if($v['value'] == $type){
                return $v['label'];
            }
        }
        return '无';
    }

    public $afterstatus_backall = 1;
    public $afterstatus_backfee = 2;
    
    public $aftertype = [
        ['value'=>1,'label'=>'退货退款'],
        ['value'=>2,'label'=>'仅退款'],
    ];

    public $afterreason = [
        ['value'=>1,'label'=>'不想要了'],   
        ['value'=>2,'label'=>'质量问题'],
        ['value'=>3,'label'=>'发错货了'],
        ['value'=>4,'label'=>'尺寸不合适'],
        ['value'=>5,'label'=>'其他原因'],
    ];

}
