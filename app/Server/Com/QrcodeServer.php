<?php

declare(strict_types = 1);

namespace App\Server\Com;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Annotation\Avalidate;

use App\Server\SettingServer;
use App\Server\UserServer;

use App\Common\StatusCode;
use App\Common\Util;


class QrcodeServer
{


    // 核销码代码
    public static $codelist = [
        'signin' => '[sign]' ,
        'umcard' => '[umcard]' ,
        'deductjifen' => '[jifen]',
        'deductumoney' => '[umoney]',
        'jifenorder' => '[jifenorder]',
        'card' => '[card]',
    ];


    /**
     * 解析二维码内容
     */
    public function structCode($code)
    {
        $res = [
            'type' => '',
            'code' => $code,
        ];
        if(empty($code)){
            StatusCode::ERR('无二维码内容');
        }
        foreach (self::$codelist as $k => $v) {
            if (str_starts_with($code, $v)) {
                $res['type'] = $k;
                $res['code'] = substr($code, strlen($v));
                break;
            }
        }
        return $res;
    }

}