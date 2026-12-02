<?php

declare(strict_types=1);

namespace App\Server\Sms;

use Hyperf\Di\Annotation\Inject;

use App\Common\Util;
use App\Common\StatusCode;

use App\Server\Settings\SettingServer;


class AliSms
{


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;


    public $api = 'https://dysmsapi.aliyuncs.com/';


    public function send($uniacid, array $data): array
    {
        $settings = $this->settingServer->getSettings($uniacid, 'message');
        if (empty($settings['alikey'])) {
            StatusCode::ERR('未设置阿里云短信Key');
        }
        if (empty($settings['alisecret'])) {
            StatusCode::ERR('未设置阿里云短信Secret');
        }
        if (empty($data['tel'])) {
            StatusCode::ERR('未设置手机号');
        }
    
        $tel = is_array($data['tel']) ? implode(',', $data['tel']) : $data['tel'];
    
        // 构建请求参数
        $apiParams = [];
        $apiParams['PhoneNumbers'] = $tel;
        $apiParams['SignName'] = $settings['alisign'];
        $apiParams['TemplateCode'] = $data['tempid'];
        if (!empty($data['params'])) {
            $apiParams['TemplateParam'] = json_encode($data['params'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    
        $res = $this->aliRequest([
            'host' => 'dysmsapi.aliyuncs.com',
            'action' => 'SendSms',
            'version' => '2017-05-25',
            'key' => $settings['alikey'],
            'secret' => $settings['alisecret'],
            'data' => $apiParams,
        ]);
        return $res;
    }
    

    public function aliRequest($params)
    {
        if (empty($params['key'])) {
            StatusCode::ERR('未设置阿里云短信Key');
        }
        if (empty($params['secret'])) {
            StatusCode::ERR('未设置阿里云短信Secret');
        }
    
        // 处理数组参数（如 PhoneNumbers 如果是数组需要特殊处理）
        $apiParams = $this->processObject($params['data']);
        
        // 构建 body (application/x-www-form-urlencoded 格式)
        $body = http_build_query($apiParams);
        
        // 生成必要的请求头
        $nonce = bin2hex(random_bytes(16)); // 使用更安全的随机数生成方式
        $xAcsDate = gmdate('Y-m-d\TH:i:s\Z');
        $hashedRequestPayload = hash('sha256', $body);
        
        // 构建请求头（注意：content-type 必须是 application/x-www-form-urlencoded）
        $headers = [
            'host' => $params['host'],
            'x-acs-action' => $params['action'],
            'x-acs-version' => $params['version'],
            'x-acs-date' => $xAcsDate,
            'x-acs-signature-nonce' => $nonce,
            'x-acs-content-sha256' => $hashedRequestPayload,
            'content-type' => 'application/x-www-form-urlencoded',
        ];
        
        // 添加 security token（如果有）
        if (!empty($settings['security_token'])) {
            $headers['x-acs-security-token'] = $settings['security_token'];
        }
        
        // 构建 CanonicalHeaders
        $canonicalHeaders = $this->buildCanonicalHeaders($headers);
        
        // 构建 SignedHeaders
        $signedHeaders = $this->buildSignedHeaders($headers);
        
        // 构建 CanonicalRequest
        $canonicalRequest = implode("\n", [
            'POST',              // HTTPMethod
            '/',                 // CanonicalURI (RPC风格使用/)
            '',                  // CanonicalQueryString (无查询参数)
            $canonicalHeaders,   // CanonicalHeaders
            $signedHeaders,      // SignedHeaders
            $hashedRequestPayload // HashedRequestPayload
        ]);
        
        // 构建 StringToSign
        $hashedCanonicalRequest = hash('sha256', $canonicalRequest);
        $stringToSign = "ACS3-HMAC-SHA256\n" . $hashedCanonicalRequest;
        
        // 计算签名
        $signature = strtolower(bin2hex(hash_hmac('sha256', $stringToSign, $params['secret'], true)));
        
        // 构建 Authorization
        $authorization = "ACS3-HMAC-SHA256 Credential={$params['key']},SignedHeaders={$signedHeaders},Signature={$signature}";
        
        // 添加到请求头
        $headers['Authorization'] = $authorization;
        
        $result = $this->util->httpPost($this->api, ['body' => $body], $headers);
        if (empty($result['content'])) {
            StatusCode::ERR('请求阿里云网关失败');
        }
  
        $resdata = json_decode($result['content'], true);
        if ($resdata['Code'] == 'OK' && $resdata['Message'] == 'OK') {
            return [
                'status' => true,
                'res' => $resdata,
            ];
        } else {
            StatusCode::ERR('阿里云接口错误: ' . ($resdata['Message'] ?? '未知错误'));
        }
    }


    // 添加辅助方法（参考官方示例）
    private function processObject($value)
    {
        if ($value === null) {
            return null;
        }
        $tmp = [];
        foreach ($value as $k => $v) {
            if (0 !== strpos($k, '_')) {
                $tmp[$k] = $v;
            }
        }
        return $this->flatten($tmp);
    }
    
    private function flatten($items = [], $delimiter = '.', $prepend = '')
    {
        $flatten = [];
        foreach ($items as $key => $value) {
            $pos = is_int($key) ? $key + 1 : $key;
            
            if (is_object($value)) {
                $value = get_object_vars($value);
            }
            
            if (is_array($value) && !empty($value)) {
                $flatten = array_merge(
                    $flatten,
                    $this->flatten($value, $delimiter, $prepend . $pos . $delimiter)
                );
            } else {
                if (is_bool($value)) {
                    $value = $value ? 'true' : 'false';
                }
                $flatten["$prepend$pos"] = $value;
            }
        }
        return $flatten;
    }
    
    private function buildCanonicalHeaders($headers)
    {
        uksort($headers, 'strcasecmp');
        $canonicalHeaders = '';
        foreach ($headers as $key => $value) {
            $canonicalHeaders .= strtolower($key) . ':' . trim($value) . "\n";
        }
        return $canonicalHeaders;
    }
    
    private function buildSignedHeaders($headers)
    {
        $signedHeaders = array_keys($headers);
        sort($signedHeaders, SORT_STRING | SORT_FLAG_CASE);
        return implode(';', array_map('strtolower', $signedHeaders));
    }
    
    private function convertHeadersToArray($headers)
    {
        $headerArray = [];
        foreach ($headers as $key => $value) {
            $headerArray[] = "$key: $value";
        }
        return $headerArray;
    }
}
