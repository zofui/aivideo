<?php

declare(strict_types=1);

namespace App\Server\Sms;

use Hyperf\Di\Annotation\Inject;
use App\Common\Util;
use App\Common\StatusCode;

use App\Server\Settings\SettingServer;


class TenSms
{

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;


    /**
     * 发送腾讯云短信
     * 官方接口文档：https://cloud.tencent.com/document/api/382/55981
     * 
     * 需要在环境变量中配置：
     */
    public function send($uniacid,array $data): bool
    {
        $settings = $this->settingServer->getSettings($uniacid,'message');

        // 验证必要参数
        if (empty($settings['tenappid']) || empty($settings['tensecret'])) {
            StatusCode::ERR('未设置腾讯云密钥');
        }
        if (empty($settings['tensdkappid'])) {
            StatusCode::ERR('未设置短信应用ID');
        }
        if (empty($data['tel'])) {
            StatusCode::ERR('未设置手机号');
        }
        if (empty($data['tempid'])) {
            StatusCode::ERR('未设置模板ID');
        }
        
        // 处理手机号（统一为数组格式，并加上+86前缀）
        $phones = is_array($data['tel']) ? $data['tel'] : [$data['tel']];
        
        // 构建请求参数
        $requestParams = [
            'PhoneNumberSet' => $phones,
            'SmsSdkAppId' => $settings['tensdkappid'],
            'TemplateId' => $data['tempid'],
        ];
        if(!empty($data['params'])){
            $tempparams = [];
            foreach($data['params'] as $value){
                $tempparams[] = $value;
            }
            $requestParams['TemplateParamSet'] = $tempparams;
        }
        
        // 移除空值参数
        $requestParams = array_filter($requestParams, function($value) {
            return $value !== null && $value !== '';
        });
        
        // 构建请求体（JSON格式）
        $payload = json_encode($requestParams, JSON_UNESCAPED_UNICODE);
        $api = 'https://sms.tencentcloudapi.com/';
        $params = [
            'host' => 'sms.tencentcloudapi.com',
            'service' => 'sms',
            'action' => 'SendSms',
            'version' => '2021-01-11',
            'key' => $settings['tenappid'],
            'secret' => $settings['tensecret'],
            'region' => 'ap-guangzhou',
            'data' => $requestParams,
            'payload' => $payload,
        ];
        $res = $this->tenRequest($api,$params);
        if(!empty($res['data']['SendStatusSet'][0]) && $res['data']['SendStatusSet'][0]['Code'] == 'Ok'){
            return true;
        }else{
            StatusCode::ERR('腾讯云接口错误: ' . ($res['data']['SendStatusSet'][0]['Message'] ?? '未知错误'));
        }
    }


    public function tenRequest($api,$params)
    {
        if(empty($params['host'])){
            StatusCode::ERR('未设置腾讯云Host');
        }
        if(empty($params['data'])){
            StatusCode::ERR('未设置请求体');
        }
        if(empty($params['service'])){
            StatusCode::ERR('未设置服务');
        }

        // 生成时间戳
        $timestamp = time();
        $date = gmdate('Y-m-d', $timestamp);
        
        // 1. 拼接规范请求串
        $httpRequestMethod = 'POST';
        $canonicalUri = '/';
        $canonicalQueryString = '';
        $canonicalHeaders = "content-type:application/json\nhost:{$params['host']}\n";
        $signedHeaders = 'content-type;host';
        $hashedRequestPayload = hash('SHA256', $params['payload']);
        
        $canonicalRequest = implode("\n", [
            $httpRequestMethod,
            $canonicalUri,
            $canonicalQueryString,
            $canonicalHeaders,
            $signedHeaders,
            $hashedRequestPayload
        ]);
        
        // 2. 拼接待签名字符串
        $algorithm = 'TC3-HMAC-SHA256';
        $credentialScope = "{$date}/{$params['service']}/tc3_request";
        $hashedCanonicalRequest = hash('SHA256', $canonicalRequest);
        
        $stringToSign = implode("\n", [
            $algorithm,
            $timestamp,
            $credentialScope,
            $hashedCanonicalRequest
        ]);
        
        // 3. 计算签名
        $secretDate = hash_hmac('SHA256', $date, "TC3{$params['secret']}", true);
        $secretService = hash_hmac('SHA256', $params['service'], $secretDate, true);
        $secretSigning = hash_hmac('SHA256', 'tc3_request', $secretService, true);
        $signature = hash_hmac('SHA256', $stringToSign, $secretSigning);
        
        // 4. 构建 Authorization
        $authorization = "{$algorithm} Credential={$params['key']}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";
        
        // 5. 构建请求头
        $headers = [
            'Authorization' => $authorization,
            'Content-Type' => 'application/json',
            'Host' => $params['host'],
            'X-TC-Action' => $params['action'],
            'X-TC-Region' => $params['region'],
            'X-TC-Timestamp' => (string)$timestamp,
            'X-TC-Version' => $params['version'],
        ];
        // 如果有地域参数，可以添加（短信 API 不需要 Region，注释掉）
        // $headers['X-TC-Region'] = 'ap-guangzhou';
        
        $result = $this->util->httpPost($api,['json'=>$params['data']],$headers);
        if (empty($result['content'])) {
            StatusCode::ERR('请求腾讯云网关失败');
        }
  
        $resdata = json_decode($result['content'], true);
        if(empty($resdata['Response'])){
            StatusCode::ERR('腾讯云接口错误: ' . ($resdata['Message'] ?? '未知错误'));
        }
        $resdata = $resdata['Response'];
        if(!empty($resdata['Error'])){
            StatusCode::ERR('腾讯云接口错误: ' . ($resdata['Error']['Message'] ?? '未知错误'));
        }
        return [
            'status' => true,
            'data' => $resdata,
        ];
    }

}
