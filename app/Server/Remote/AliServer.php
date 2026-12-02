<?php
declare(strict_types = 1);

namespace App\Server\Remote;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Context\ApplicationContext;
use AlibabaCloud\Oss\V2 as AliOss;
use App\Common\StatusCode;
use App\Server\Settings\SettingServer;

class AliServer {


    #[Inject()]
    protected SettingServer $settingServer;


    public static function upload($uniacid,$fileobj,$path){

        $settings = ApplicationContext::getContainer()->get(SettingServer::class);

        if($uniacid > 0){
            $config = $settings::getSet($uniacid,'appset') ?? [];
        }else{
            $config = $settings::getSet($uniacid,'siteset') ?? [];
        }

        $region = $config['oss']["aliregion"];
        $bucket = $config['oss']["alibucket"];
        $key = $path;
        
        // Loading credentials values from the environment variables
        $credentialsProvider = new AliOss\Credentials\StaticCredentialsProvider($config["oss"]['alikey'],$config["oss"]['alisecret']);

        // Using the SDK's default configuration
        $cfg = AliOss\Config::loadDefault();
        $cfg->setCredentialsProvider($credentialsProvider);
        $cfg->setRegion($region);
        
        $client = new AliOss\Client($cfg);
        
        // multi-part upload
        $uploader = $client->newUploader();

        // single part upload
        $result = $uploader->uploadFile(
            new AliOss\Models\PutObjectRequest(
                $bucket,
                $key
            ),
            $fileobj->getRealPath()
        );

        if($result->statusCode == 200 && $result->status == 'OK'){
            return true;
        }else{
            statusCode::ERR('上传云附件失败');
        }
    }

    public static function delete($uniacid,$path){

        $settings = ApplicationContext::getContainer()->get(SettingServer::class);
        if($uniacid > 0){
            $config = $settings::getSet($uniacid,'appset') ?? [];
        }else{
            $config = $settings::getSet($uniacid,'siteset') ?? [];
        }
        
        $region = $config['oss']["aliregion"];
        $bucket = $config['oss']["alibucket"];
        $key = trim($path,'/');
        
        // Loading credentials values from the environment variables
        $credentialsProvider = new AliOss\Credentials\StaticCredentialsProvider($config["oss"]['alikey'],$config["oss"]['alisecret']);

        // Using the SDK's default configuration
        $cfg = AliOss\Config::loadDefault();
        $cfg->setCredentialsProvider($credentialsProvider);
        $cfg->setRegion($region);
        

        $client = new AliOss\Client($cfg);

        $request = new AliOss\Models\DeleteObjectRequest($bucket, $key);
        $result = $client->deleteObject($request);
        if($result->statusCode == 204 && $result->status == 'No Content'){
            return true;
        }else{
            //statusCode::error('删除云附件失败');
            return false;
        }
    }
    
    
}