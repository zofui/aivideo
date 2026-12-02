<?php

declare(strict_types = 1);

namespace App\Server\Third;

use App\Common\StatusCode;
use GuzzleHttp\Exception\GuzzleException;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Guzzle\ClientFactory;
use Psr\Http\Message\ResponseInterface;

/**
 * 豆包语音音频生成 HTTP 接口。
 *
 * 普通接口使用豆包语音地址，Plan 接口使用火山方舟 Plan 地址。
 */
class VolcAudioApi
{

    private const API_URL = 'https://openspeech.bytedance.com/api/v3/tts/create';
    private const API_PLAN_URL = 'https://ark.cn-beijing.volces.com/api/plan/v3/tts/create';

    private const REFERENCE_FIELDS = [
        'speaker',
        'audio_data',
        'audio_url',
        'image_data',
        'image_url',
    ];

    private const WATERMARK_FIELDS = [
        'aigc_watermark',
        'aigc_metadata',
        'content_producer',
        'produce_id',
        'content_propagator',
        'propagate_id',
    ];

    private const AUDIO_SAMPLE_RATES = [
        'wav' => [8000, 16000, 24000, 32000, 40000, 44100, 48000],
        'pcm' => [8000, 16000, 24000, 32000, 40000, 44100, 48000],
        'mp3' => [8000, 16000, 24000, 32000, 44100, 48000],
        'ogg_opus' => [48000],
    ];

    #[Inject]
    protected ClientFactory $clientFactory;

    /**
     * @return array<string, mixed>
     */
    public function generate(array $data): array
    {
        $apiKey = $this->getApiKey($data);
        $apiUrl = $this->getApiUrl($data);
        $payload = $this->buildPayload($data);
        $requestId = trim((string)($data['request_id'] ?? ''));
        if($requestId === ''){
            $requestId = 'aiwork-'.bin2hex(random_bytes(16));
        }
        $response = $this->request(
            $apiKey,
            $requestId,
            $payload,
            $apiUrl,
            $this->isPlan($data)
        );
        return $this->decodeResponse($response);
    }


    public function testConnection(array $data): array
    {
        $status = false;
        $message = '连接正常';
        try{
            $request = [
                'api_key' => $data['api_key'],
                'acctype' => $data['acctype'],
                'model' => $data['model'],
                'response_format' => 'url',
                'prompt' => '1', //故意留空等待返回MissingParameter表示接通
            ];
            $this->generate($request);
        }catch(\Throwable $e){
            $message = $e->getMessage();
            StatusCode::ERR($message);
        }
        return [
            'status' => $status,
            'message' => $message,
        ];
    }


    /**
     * @return array<string, mixed>
     */
    private function buildPayload(array $data): array
    {
        $options = !empty($data['options']) && is_array($data['options'])
            ? $data['options']
            : [];

        $model = trim((string)($data['model'] ?? $options['model'] ?? 'seed-audio-1.0'));
        $textPrompt = trim((string)(
            $data['text_prompt']
            ?? $data['prompt']
            ?? $options['text_prompt']
            ?? $options['prompt']
            ?? ''
        ));
        if($model === ''){
            StatusCode::ERR('音频模型ID不能为空');
        }
        if($textPrompt === ''){
            StatusCode::ERR('音频生成提示词不能为空');
        }
        if(mb_strlen($textPrompt) > 3000){
            StatusCode::ERR('音频生成提示词不能超过3000个字符');
        }

        $references = $this->normalizeReferences(
            $this->value($data, $options, 'references')
        );
        foreach(self::REFERENCE_FIELDS as $field){
            $value = $this->value($data, $options, $field);
            if($value === null || $value === ''){
                continue;
            }
            $references[] = $this->normalizeReferenceItem([$field => $value]);
        }
        $references = $this->validateReferences($references);

        $payload = [
            'model' => $model,
            'text_prompt' => $textPrompt,
        ];
        if($references !== []){
            $payload['references'] = $references;
        }

        $audioConfig = $this->value($data, $options, 'audio_config');
        if($audioConfig !== null && $audioConfig !== []){
            $payload['audio_config'] = $this->normalizeAudioConfig($audioConfig);
        }

        $enableSubtitle = $this->value($data, $options, 'enable_subtitle');
        if($enableSubtitle !== null){
            $payload['enable_subtitle'] = $this->isEnabled($enableSubtitle);
        }

        $watermark = $this->value($data, $options, 'watermark');
        if($watermark !== null && $watermark !== []){
            $payload['watermark'] = $this->normalizeWatermark($watermark);
        }

        return $payload;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function normalizeReferences(mixed $references): array
    {
        if($references === null || $references === '' || $references === []){
            return [];
        }
        if(is_string($references)){
            $decoded = json_decode($references, true);
            if(is_array($decoded)){
                $references = $decoded;
            }
        }
        if(is_string($references)){
            $references = [$references];
        }
        if(!is_array($references)){
            StatusCode::ERR('音频参考资源格式不正确');
        }
        $singleReference = false;
        foreach(self::REFERENCE_FIELDS as $field){
            if(isset($references[$field])){
                $singleReference = true;
                break;
            }
        }
        if($singleReference){
            $references = [$references];
        }

        $result = [];
        foreach($references as $reference){
            if(is_string($reference)){
                $reference = ['audio_url' => $reference];
            }
            if(!is_array($reference)){
                StatusCode::ERR('音频参考资源格式不正确');
            }
            $result[] = $this->normalizeReferenceItem($reference);
        }
        return $result;
    }

    /**
     * @return array<string, string>
     */
    private function normalizeReferenceItem(array $reference): array
    {
        $result = [];
        foreach(self::REFERENCE_FIELDS as $field){
            if(!array_key_exists($field, $reference)){
                continue;
            }
            $value = trim((string)$reference[$field]);
            if($value !== ''){
                $result[$field] = $value;
            }
        }
        if(count($result) !== 1){
            StatusCode::ERR(
                '每条参考资源只能设置 speaker、audio_data、audio_url、image_data、image_url 中的一个'
            );
        }
        return $result;
    }

    /**
     * @param array<int, array<string, string>> $references
     * @return array<int, array<string, string>>
     */
    private function validateReferences(array $references): array
    {
        $audioCount = 0;
        $imageCount = 0;
        $speakerCount = 0;
        $audioReferenceTypes = [];
        foreach($references as $reference){
            if(isset($reference['image_data']) || isset($reference['image_url'])){
                $imageCount++;
            }else{
                $audioCount++;
                foreach(['speaker', 'audio_data', 'audio_url'] as $field){
                    if(isset($reference[$field])){
                        $audioReferenceTypes[$field] = true;
                        if($field === 'speaker'){
                            $speakerCount++;
                        }
                    }
                }
            }
        }
        if($audioCount > 3){
            StatusCode::ERR('最多只能上传3条参考音频');
        }
        if($speakerCount > 1){
            StatusCode::ERR('音色ID只能配置一个');
        }
        if($imageCount > 1){
            StatusCode::ERR('最多只能上传1张参考图片');
        }
        if($audioCount > 0 && $imageCount > 0){
            StatusCode::ERR('图片参考不能与音频参考混用');
        }
        if(count($audioReferenceTypes) > 1){
            StatusCode::ERR('speaker、audio_data、audio_url 不能同时使用');
        }
        return array_values($references);
    }

    /**
     * @return array<string, int|string>
     */
    private function normalizeAudioConfig(mixed $audioConfig): array
    {
        if(!is_array($audioConfig)){
            StatusCode::ERR('输出音频配置格式不正确');
        }

        $result = [];
        $format = strtolower(trim((string)($audioConfig['format'] ?? '')));
        if($format !== ''){
            if(!isset(self::AUDIO_SAMPLE_RATES[$format])){
                StatusCode::ERR('音频格式仅支持 wav、mp3、pcm、ogg_opus');
            }
            $result['format'] = $format;
        }

        if(isset($audioConfig['sample_rate']) && $audioConfig['sample_rate'] !== ''){
            $sampleRate = $this->toInt($audioConfig['sample_rate'], '音频采样率');
            if($format === ''){
                $allowed = array_merge(...array_values(self::AUDIO_SAMPLE_RATES));
                $allowed = array_values(array_unique($allowed));
            }else{
                $allowed = self::AUDIO_SAMPLE_RATES[$format];
            }
            if(!in_array($sampleRate, $allowed, true)){
                StatusCode::ERR('当前音频格式不支持该采样率');
            }
            $result['sample_rate'] = $sampleRate;
        }

        $ranges = [
            'speech_rate' => [-50, 100],
            'loudness_rate' => [-50, 100],
            'pitch_rate' => [-12, 12],
        ];
        foreach($ranges as $field => [$min, $max]){
            if(!isset($audioConfig[$field]) || $audioConfig[$field] === ''){
                continue;
            }
            $value = $this->toInt($audioConfig[$field], $field);
            if($value < $min || $value > $max){
                StatusCode::ERR($field.'超出允许范围');
            }
            $result[$field] = $value;
        }
        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeWatermark(mixed $watermark): array
    {
        if(!is_array($watermark)){
            StatusCode::ERR('水印配置格式不正确');
        }

        $result = [];
        foreach(self::WATERMARK_FIELDS as $field){
            if(!array_key_exists($field, $watermark)){
                continue;
            }
            $value = $watermark[$field];
            if($field === 'aigc_watermark'){
                $result[$field] = $this->isEnabled($value);
            }elseif($field === 'aigc_metadata'){
                if(!is_array($value)){
                    StatusCode::ERR('隐式水印配置格式不正确');
                }
                $result[$field] = [
                    'enable' => $this->isEnabled($value['enable'] ?? false),
                ];
            }elseif(is_scalar($value) && trim((string)$value) !== ''){
                $result[$field] = trim((string)$value);
            }
        }
        return $result;
    }

    private function value(array $data, array $options, string $field): mixed
    {
        if(array_key_exists($field, $data)){
            return $data[$field];
        }
        return $options[$field] ?? null;
    }

    private function toInt(mixed $value, string $label): int
    {
        if(!is_numeric($value)){
            StatusCode::ERR($label.'必须是数字');
        }
        return intval($value);
    }

    private function isEnabled(mixed $value): bool
    {
        if(is_bool($value)){
            return $value;
        }
        return in_array($value, [1, '1', 'true', 'on'], true);
    }

    private function getApiKey(array $data): string
    {
        $apiKey = trim((string)($data['apikey'] ?? $data['api_key'] ?? ''));
        if($apiKey === ''){
            StatusCode::ERR('豆包语音API Key不能为空');
        }
        return $apiKey;
    }

    private function isPlan(array $data): bool
    {
        return ($data['acctype'] ?? 'normal') === 'plan';
    }

    private function getApiUrl(array $data): string
    {
        return $this->isPlan($data) ? self::API_PLAN_URL : self::API_URL;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function request(
        string $apiKey,
        string $requestId,
        array $payload,
        string $apiUrl,
        bool $plan
    ): ResponseInterface {
        $headers = [
            'X-Api-Request-Id' => $requestId,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        if($plan){
            $headers['Authorization'] = 'Bearer '.$apiKey;
        }else{
            $headers['X-Api-Key'] = $apiKey;
        }

        try{
            $client = $this->clientFactory->create(['debug' => false]);
            $res = $client->request('POST',$apiUrl,[
                'headers' => $headers,
                'json' => $payload,
                'connect_timeout' => 10,
                'timeout' => 300,
                'http_errors' => false,
            ]);
            return $res;
        }catch(GuzzleException $e){
            $channel = $plan ? 'Plan接口' : '普通接口';
            StatusCode::ERR('豆包语音音频生成'.$channel.'请求失败：'.$e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(ResponseInterface $response): array
    {
        $statusCode = $response->getStatusCode();
        $result = json_decode((string)$response->getBody(), true);
        if($statusCode < 200 || $statusCode >= 300){
            $message = $this->getErrorMessage($result);
            StatusCode::ERR(
                '豆包语音音频生成接口请求失败：HTTP '.$statusCode
                .($message !== '' ? '，'.$message : '')
            );
        }
        if(!is_array($result)){
            StatusCode::ERR('豆包语音音频生成接口返回格式不正确');
        }
        if(isset($result['error'])){
            $message = $this->getErrorMessage($result);
            StatusCode::ERR(
                '豆包语音音频生成失败'
                .($message !== '' ? '：'.$message : '')
            );
        }

        $code = intval($result['code'] ?? 0);
        if($code !== 0){
            $message = trim((string)($result['message'] ?? '音频生成失败'));
            StatusCode::ERR('豆包语音音频生成失败：'.$message);
        }
        if(is_array($result['data'] ?? null)){
            $result = array_merge($result, $result['data']);
        }
        if(empty($result['url']) && empty($result['audio'])){
            StatusCode::ERR('豆包语音音频生成未返回音频数据');
        }
        return $result;
    }

    private function getErrorMessage(mixed $result): string
    {
        if(!is_array($result)){
            return '';
        }
        if(is_array($result['error'] ?? null)){
            return trim((string)($result['error']['message'] ?? ''));
        }
        return trim((string)($result['message'] ?? $result['msg'] ?? ''));
    }
}
