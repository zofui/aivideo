<?php
declare(strict_types = 1);

namespace App\Server\Remote;

use Hyperf\Di\Annotation\Inject;
use Qcloud\Cos\Client;
use App\Common\StatusCode;
use App\Server\Settings\SettingServer;
use Hyperf\Context\ApplicationContext;

class TenServer {


    #[Inject()]
    protected SettingServer $settingServer;

    static function upload($uniacid,$fileobj,$path){

        if($uniacid > 0){
            $config = SettingServer::getSet($uniacid,'appset') ?? [];
        }else{
            $config = SettingServer::getSet($uniacid,'siteset') ?? [];
        }

        $region = $config['oss']["tenarea"];
        $bucket = $config['oss']["tenbucket"];
        $key = $path;
        
        $srcPath = $fileobj->getRealPath();//本地文件绝对路径
        $file = fopen($srcPath, "rb");
        
        $cosClient = new Client([
            'region' => $region,
            'credentials' => [
                'secretId' => $config['oss']['tenid'],
                'secretKey' => $config['oss']['tensecret'],
            ]
        ]);
        $cosClient->putObject(
            array(
                'Bucket' => $bucket,
                'Key' => $key,
                'Body' => $file
            )
        );
    }

    static function delete($uniacid,$path){

        $settings = ApplicationContext::getContainer()->get(SettingServer::class);
        if($uniacid > 0){
            $config = $settings::getSet($uniacid,'appset') ?? [];
        }else{
            $config = $settings::getSet($uniacid,'siteset') ?? [];
        }

        $region = $config['oss']["tenarea"];
        $bucket = $config['oss']["tenbucket"];
        //$key = trim($path,'/');
        
        $cosClient = new Client([
            'region' => $region,
            'credentials' => [
                'secretId' => $config['oss']['tenid'],
                'secretKey' => $config['oss']['tensecret'],
            ]
        ]);
        $rs = $cosClient->deleteObject([
            'Bucket' => $bucket,
            'Key' => $path,
            //'VersionId' => 'string'
        ]);
    }
    
    
}