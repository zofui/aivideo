<?php
declare(strict_types = 1);

namespace App\Server\Third;

use Hyperf\Di\Annotation\Inject;
use App\Common\StatusCode;
use App\Common\Util;
use App\Annotation\Avalidate;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

use App\Server\Settings\SettingServer;

use Psr\Container\ContainerInterface;
use Hyperf\Guzzle\ClientFactory;

class CozeApi {


    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected ClientFactory $clientFactory;

    public $api = 'https://api.coze.cn/v1/';


    public function getStatus($arr)
    {
        $cozekid = $arr['cozekid'] ?? '';
        $cozeappid = $arr['cozeappid'] ?? '';
        $cozeprikey = $arr['cozeprikey'] ?? '';
        if(empty($cozekid) || empty($cozeappid) || empty($cozeprikey)){
            StatusCode::ERR('Coze参数不完整');
        }

        $api = 'https://api.coze.cn/v3/chat/retrieve';
        $data = [
            'conversation_id' => $arr['converid'],
            'chat_id' => $arr['chatid'],
        ];
        $token = $this->getToken($cozekid,$cozeappid,$cozeprikey);

        $header = [
            'Authorization' => 'Bearer '.$token,
            'Content-Type' => 'application/json',
        ];
		$res = $this->util->httpGet($api,['data'=>$data],$header);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $data = json_decode($res['content'],true);
        if(empty($data)){
            StatusCode::ERR('获取会话详情数据失败');
        }
        if(!empty($data['code'])){
            StatusCode::ERR('获取会话详情数据错误：'.$data['msg']);
        }
        return $data['data'];
    }


    public function getSession($arr)
    {

        $cozekid = $arr['cozekid'] ?? '';
        $cozeappid = $arr['cozeappid'] ?? '';
        $cozeprikey = $arr['cozeprikey'] ?? '';
        if(empty($cozekid) || empty($cozeappid) || empty($cozeprikey)){
            StatusCode::ERR('Coze参数不完整');
        }

        $api = 'https://api.coze.cn/v3/chat/message/list';
        $data = [
            'conversation_id' => $arr['converid'],
            'chat_id' => $arr['chatid'],
        ];
        $token = $this->getToken($cozekid,$cozeappid,$cozeprikey);

        $header = [
            'Authorization' => 'Bearer '.$token,
            'Content-Type' => 'application/json',
        ];
		$res = $this->util->httpGet($api,['data'=>$data],$header);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $data = json_decode($res['content'],true);
        if(empty($data)){
            StatusCode::ERR('获取会话详情数据失败');
        }
        if(!empty($data['code'])){
            StatusCode::ERR('获取会话详情数据错误：'.$data['msg']);
        }
        return $data['data'];
    }


    public function createSession($data)
    {
        $cozekid = $data['cozekid'] ?? '';
        $cozeappid = $data['cozeappid'] ?? '';
        $cozeprikey = $data['cozeprikey'] ?? '';
        $cozebotid = $data['cozebotid'] ?? '';
        $user_id = $data['user_id'] ?? '999';
        $stream = $data['stream'] ?? true;
        $issave = $data['issave'] ?? false;
        $question = $data['question'] ?? '';
        if(empty($cozekid) || empty($cozeappid) || empty($cozeprikey) || empty($cozebotid)){
            StatusCode::ERR('Coze参数不完整');
        }
        if(empty($question)){
            StatusCode::ERR('必须有提问内容');
        }

        $token = $this->getToken($cozekid,$cozeappid,$cozeprikey);
        $api = 'https://api.coze.cn/v3/chat';

        if(empty($question)){
            StatusCode::ERR('问题不能为空');
        }
        if(empty($cozebotid)){
            StatusCode::ERR('智能体ID未设置');
        }
        $user_id = '999';
        $data = [
            'bot_id' => strval($cozebotid),
            'user_id' => $user_id,
            'stream' => $stream,
            'auto_save_history' => $issave,
            'additional_messages' => [
                [
                    'role' => 'user',
                    'content' => $question,
                    'content_type' => 'text',
                ],
            ],
        ];
        // stream=true: 服务端按SSE聚合后返回完整文本
        return $this->requestCozeStreamAndAggregate($api, $data, $token);
    }


    #[Avalidate(rules:[
        ['name' => 'cozekid','key'=>0, 'rule' => 'required','message'=>'公钥指纹不能为空'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "cozetoken:#{cozekid}",ttl:86000)]
    public function getToken($cozekid,$cozeappid,$cozeprikey)
    {
        $api = 'https://api.coze.cn/api/permission/oauth2/token';
        $data = [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'duration_seconds' => 86000,
        ];
        $header = [
            'Authorization' => 'Bearer '.$this->generateJWT($cozekid,$cozeappid,$cozeprikey),
            'Content-Type' => 'application/json',
        ];
		$res = $this->util->httpPost($api,['isjson'=>1,'data'=>$data],$header);
        if(!$res['status']){
            statusCode::ERR($res['content']);
        }
        $data = json_decode($res['content'],true);
        if(empty($data['access_token'])){
            StatusCode::ERR('获取token失败');
        }
        $this->deleteTokenCache($cozekid);

        return $data['access_token'];
    }


    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "cozetoken:#{cozekid}")]
    public function deleteTokenCache($cozekid)
    {
    }

    private function generateJWT($cozekid,$cozeappid,$cozeprikey)
    {

        if(empty($cozekid)){
            StatusCode::ERR('公钥指纹未设置');
        }
        if(empty($cozeappid)){
            StatusCode::ERR('应用ID未设置');
        }
        if(empty($cozeprikey)){
            StatusCode::ERR('应用私钥未设置');
        }

        // 1. 构建 JWT Header
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
            'kid' => $cozekid // 公钥 ID
        ];
        
        // 2. 构建 JWT Payload
        $now = time();
        $payload = [
            'iss' => $cozeappid, // 客户端 ID
            'aud' => 'api.coze.cn', // 受众
            'iat' => $now, // 签发时间
            'exp' => $now + 86000, // 过期时间（最大24小时）
            'jti' => $this->util->generateRandomString(32,2),
        ];
        
        // 3. 编码 Header 和 Payload
        $encodedHeader = $this->base64UrlEncode(json_encode($header));
        $encodedPayload = $this->base64UrlEncode(json_encode($payload));
        
        // 4. 签名
        $signature = '';
        $data = $encodedHeader . '.' . $encodedPayload;
        openssl_sign($data, $signature, $cozeprikey, OPENSSL_ALGO_SHA256);
        $encodedSignature = $this->base64UrlEncode($signature);
        
        // 5. 拼接 JWT
        return $data . '.' . $encodedSignature;
    }


    private function base64UrlEncode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * 以SSE流式方式请求Coze，并在服务端聚合完整文本返回（Guzzle）
     */
    private function requestCozeStreamAndAggregate(string $api, array $data, string $token): array
    {
        $client = $this->clientFactory->create([
            'debug' => false,
        ]);

        $response = $client->request('POST', $api, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
                'Accept' => $data['stream'] ? 'text/event-stream' : 'application/json',
            ],
            'json' => $data,
            'stream' => $data['stream'] ? true : false,
            'timeout' => 120,
            'connect_timeout' => 10,
            'verify' => false,
            //'force_ip_resolve' => 'v4', // 关键：强制IPv4
            'proxy' => '', 
        ]);

        $httpCode = $response->getStatusCode();
        if ($httpCode < 200 || $httpCode >= 300) {
            StatusCode::ERR('Coze接口异常，HTTP状态码：' . $httpCode);
        }

        $body = $response->getBody();
        $buffer = '';
        $fullText = '';

        if($data['stream']){
            while (!$body->eof()) {
                $chunk = $body->read(4096);
                if ($chunk === '') {
                    continue;
                }
                // 若返回的是错误提示
                if($this->isJsonString($chunk)){
                    $json = json_decode($chunk, true);
                    if(!empty($json['code'])){
                        StatusCode::ERR($json['msg']);
                    }
                }
    
                $buffer .= $chunk;
                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $pos));
                    $buffer = substr($buffer, $pos + 1);
                    if ($line === '') {
                        continue;
                    }
    
                    if (strpos($line, 'event:conversation.message.completed') !== false) {
                        continue;
                    }
    
                    if (!str_starts_with($line, 'data:')){
                        continue;
                    }
                    $payload = trim(substr($line, 5));
                    if ($payload === '' || $payload === '[DONE]'){
                        continue;
                    }
        
                    $json = json_decode($payload, true);
                    if (!is_array($json)){
                        continue;
                    }
        
                    if (isset($json['type']) && $json['type'] === 'answer' && isset($json['content'])) {
                        $fullText = $json['content'];
                    }
    
                    /*if($line == 'event:conversation.message.completed'){
                        $isCompleted = true;
                        break;
                    }
                    if (str_starts_with($line, 'event:')) {
                        continue;
                    }
                    if (!str_starts_with($line, 'data:')) {
                        continue;
                    }
    
                    $payloadLine = trim(substr($line, 5));
                    if ($payloadLine === '' || $payloadLine === '[DONE]') {
                        continue;
                    }
                    $json = json_decode($payloadLine, true);
                    if (!is_array($json)) {
                        continue;
                    }
                    if (isset($json['type']) && $json['type'] == 'answer' && isset($json['content']) && !empty($json['content'])) {
                        $fullText .= $json['content'];
                        continue;
                    }*/
    
                }
            }
            if (empty($fullText)) {
                StatusCode::ERR('智能体未回复任何内容');
            }

        }else{
            $res = $body->getContents();
            if(empty($res)){
                StatusCode::ERR('智能体未回复任何内容');
            }
            $data = json_decode($res,true);
            if(!is_array($data)){
                StatusCode::ERR('智能体未回复内容格式不正确');
            }

            if(empty($data['data']) || !empty($data['code'])){
                StatusCode::ERR('智能体接口错误：'.$data['msg']);
            }

            $fullText = [
                'id' => $data['data']['id'],
                'conversation_id' => $data['data']['conversation_id'],
                'bot_id' => $data['data']['bot_id'],
                'status' => $data['data']['status'],
                'last_error' => $data['data']['last_error'],
                'created_at' => $data['data']['created_at'],
            ];
        }

        return [
            'content'=>$fullText,
        ];
    }


    public function isJsonString($string)
    {
        return is_string($string) && is_array(json_decode($string, true)) && (json_last_error() === JSON_ERROR_NONE);
    }

}