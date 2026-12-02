<?php
declare(strict_types = 1);

namespace App\Server\Com;

use Hyperf\Config\Annotation\Value;
use Hyperf\Di\Annotation\Inject;

use App\Server\Settings\SettingServer;
use App\Common\Util;
use App\Common\Qrcode;

use App\Annotation\Avalidate;
use App\Common\StatusCode;

class PosterServer {


    #[Inject]
    protected Util $util;

    #[Inject]
    protected Qrcode $qrcode;

    #[Inject]
    protected SettingServer $settingServer;
    

    #[Avalidate(rules:[
        ['name' => 'uniacid','key' =>0, 'rule' => 'integer','message'=>'应用id不正确'],
        ['name' => 'type','key' =>1, 'rule' => 'in:user,page','message'=>'类型不正确'],
    ])]
    public function createParams($uniacid,$type,$uid,$platform)
    {
        if($type == 'user'){
            return $this->userPoster($uniacid,$type,$uid,$platform);
        }
    }

    public function userPoster($uniacid,$type,$uid,$platform)
    {
        $list = [];
        $list[] = [
            'type'=>'background',
            'url' => 'https://dd-static.jd.com/ddimgp/jfs/t20270119/376299/12/12275/44228/694006ebF982fbd5c/09362d05003f8747.jpg',
            'x' => 0,
            'y' => 0,
            'zIndex' => 0,
        ];

        $setting = $this->settingServer->getSettings($uniacid,'appset');
        if(!empty($setting['appname'])){
            $list[] = [
                'type'=>'text',
                'text' => $setting['appname'],
                'x' => 0,
                'y' => 50,
                'width' => 420,
                'align' => 'center',
                'color' => '#222',
                'fontSize' => 20,
                'lines' => 2,
                'maxWidth' => 270,
                'zIndex' => 1,
            ];
        }

        if(!empty($setting['applogo_url'])){
            $list[] = [
                'type'=>'image',
                'url' => $setting['applogo_url'],
                'x' => 0,
                'y' => 100,
                'boxWidth' => 420,
                'boxHeight' => 80,
                'width' => 80,
                'height' => 80,
                'shape' => 'circle',
                'zIndex' => 2,
            ];
        }

        $qrcode = $this->qrcode->base64('asd');

        $list[] = [
            'type'=>'qrcode',
            'x' => 0,
            'y' => 620,
            'width' => 150,
            'height' => 150,
            'boxWidth' => 420,
            'boxHeight' => 150,
            'rarius' => 0,
            'zIndex' => 3,
            'data' => $qrcode,
        ];
        return $list;
    }

}