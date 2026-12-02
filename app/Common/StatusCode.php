<?php

declare(strict_types = 1);

namespace App\Common;

class StatusCode
{
    /**
     * ("成功")
     */
    public const SUCCESS = 200;

    /**
     * ("禁止访问")
     */
    public const FORBIDDEN = 403;

    /**
     * ("接口不存在")
     */
    public const NOT_FOUND = 404;

    /**
     * ("未知错误")
     */
    public const ERROR = 101;

    /**
     * ("小程序端需先获取openid")
     */
    public const NO_OPENID = 888;

    /**
     * ("用户未登录")
     */
    public const NO_LOGIN = 999;

    /**
     * ("前端店铺未登录")
     */
    public const SHOP_NO_LOGIN = 998;
    
    /**
     * ("用户未绑定店铺")
     */
    public const NO_BINDSHOP = 997;

    /**
     * ("后台未登录")
     */
    public const ADMIN_LOGIN = 999;

    /**
     * ("错误")
     */
    public const VCODE_ERROR = 500;

    /**
     * ("接口限流")
     */
    public const API_RATE_LIMIT = 40005;

    /**
     * ("用户限流")
     */
    public const MEMBER_RATE_LIMIT = 40006;
    

    public static function ERR($message){
        throw new \RuntimeException($message,self::ERROR);
    }

    public static function NOLOGIN($message){
        throw new \RuntimeException($message,self::NO_LOGIN);
    }
}