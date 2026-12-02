<?php

declare(strict_types = 1);

namespace App\Server\Third;

use App\Common\StatusCode;
use App\Exception\UpstreamApiException;
use GuzzleHttp\Exception\GuzzleException;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Guzzle\ClientFactory;
use Psr\Http\Message\ResponseInterface;

/**
 * 火山方舟图片生成 API。
 *
 * 默认非流式调用，返回完整 data 数组。
 * 设置 stream=true 时，generate() 会汇总 SSE 事件；
 * 也可调用 generateStream() 逐事件处理生成结果。
 */
class VolcImageApi
{

    private const API_URL = 'https://ark.cn-beijing.volces.com/api/v3/images/generations';
    private const API_PLAN_URL = 'https://ark.cn-beijing.volces.com/api/plan/v3/images/generations';

    /**
     * 官方文档中的生成参数。
     */
    private const CREATE_PARAMETERS = [
        'image',
        'layer_decomposition',
        'size',
        'optimize_prompt_options',
        'output_format',
        'background',
        'response_format',
        'sequential_image_generation',
        'sequential_image_generation_options',
        'stream',
        'tools',
        'watermark',
    ];

    #[Inject]
    protected ClientFactory $clientFactory;

    /**
     * 
     
    [
        'model' => 'doubao-seedream-5-0-flash-260915',
        'created' => 1793960024,
        'data' => [
            [
                'size' => '2816x1584',
                'output_format' => 'jpeg',
                'background' => 'opaque',
            ],
        ],
        'usage' => [
            'input_images' => 1,
            'generated_images' => 1,
            'output_tokens' => 17424,
            'total_tokens' => 17424,
        ],
    ]
     
     * 
     */

    /**
     * 生成图片。
     *
     * 文生图示例：
     * [
     *     'apikey' => 'ARK API Key',
     *     'model' => 'doubao-seedream-5-0-pro-260628',
     *     'prompt' => '一只在草地奔跑的柴犬，电影感光线',
     *     'size' => '2K',
     *     'response_format' => 'url',
     *     'watermark' => true,
     * ]
     *
     * 图生图时传入 image 或 images，支持单张或多张参考图。
     * stream=true 时内部汇总流式事件，最终返回结构与普通响应一致。
     *
     * @return array<string, mixed>
     */
    public function generate(array $data): array
    {
        $options = !empty($data['options']) && is_array($data['options']) ? $data['options'] : [];
        $stream = $data['stream'] ?? $options['stream'] ?? false;
        if ($this->isEnabled($stream)) {
            return $this->generateStream($data);
        }

        $apiKey = $this->getApiKey($data);
        $payload = $this->buildPayload($data);

        $apiUrl = ($data['acctype'] ?? 'normal') === 'plan' ? self::API_PLAN_URL : self::API_URL;
        $response = $this->request($apiKey, $payload, false, $apiUrl);
        $data = $this->decodeResponse($response);
        //file_put_contents(BASE_PATH."/runtime/volcimage.log", var_export($data, true).PHP_EOL, FILE_APPEND);
        return $data ?? [];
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
                'size' => '1K',
                'response_format' => 'url',
                'watermark' => true,
                'prompt' => '', //故意留空等待返回MissingParameter表示接通
            ];
            $this->generate($request);
        }catch(\Throwable $e){
            $message = $e->getMessage();
            if(str_contains($message, 'MissingParameter')){
                $status = true;
                $message = '连接正常';
            }
        }
        return [
            'status' => $status,
            'message' => $message,
        ];
    }


    /**
     * 流式生成图片。
     *
     * $onEvent 会在收到每个 SSE 事件时调用，参数为解析后的官方事件数组。
     * 返回值会汇总 partial_succeeded、partial_failed 和 completed 事件，
     * 方便不关心实时推送的调用方直接使用。
     *
     * @param callable(array<string, mixed>): void|null $onEvent
     * @return array<string, mixed>
     */
    public function generateStream(array $data, ?callable $onEvent = null): array
    {
        $data['stream'] = true;
        $apiKey = $this->getApiKey($data);
        $payload = $this->buildPayload($data);
        $apiUrl = ($data['acctype'] ?? 'normal') === 'plan' ? self::API_PLAN_URL : self::API_URL;
        $response = $this->request($apiKey, $payload, true, $apiUrl);

        try {
            return $this->consumeStream($response, $onEvent);
        } catch (GuzzleException $e) {
            StatusCode::ERR('火山方舟图片生成流式读取失败：' . $e->getMessage());
        }
    }

    /**
     * 构建官方请求体，并支持 prompt、images 等常用别名。
     *
     * @return array<string, mixed>
     */
    private function buildPayload(array $data): array
    {
        $model = trim((string) ($data['model'] ?? ''));
        if ($model === '') {
            StatusCode::ERR('火山方舟图片生成模型ID不能为空');
        }

        $payload = [];
        if (!empty($data['options']) && is_array($data['options'])) {
            $payload = $data['options'];
            unset($payload['model']);
        }

        $prompt = trim((string) ($payload['prompt'] ?? ''));
        if (array_key_exists('prompt', $data)) {
            $prompt = trim((string) $data['prompt']);
        }
        if ($prompt !== '') {
            $payload['prompt'] = $prompt;
        }

        foreach (self::CREATE_PARAMETERS as $parameter) {
            if (array_key_exists($parameter, $data)) {
                $payload[$parameter] = $data[$parameter];
            }
        }
        foreach (['stream', 'layer_decomposition', 'watermark'] as $booleanParameter) {
            if (array_key_exists($booleanParameter, $payload)) {
                $payload[$booleanParameter] = $this->isEnabled($payload[$booleanParameter]);
            }
        }

        $image = $data['image'] ?? $data['images'] ?? $payload['image'] ?? null;
        $image = $this->normalizeImages($image);
        if ($image !== null) {
            $payload['image'] = $image;
        }

        $layerDecomposition = $this->isEnabled($payload['layer_decomposition'] ?? false);
        /*if ($prompt === '' && !$layerDecomposition) {
            StatusCode::ERR('火山方舟图片生成提示词不能为空');
        }*/
        if ($layerDecomposition) {
            if ($image === null) {
                StatusCode::ERR('图层拆分必须传入一张图片');
            }
            if (is_array($image) && count($image) !== 1) {
                StatusCode::ERR('图层拆分仅支持传入一张图片');
            }
        }

        $payload['model'] = $model;
        return $payload;
    }

    /**
     * 将官方 image 字段规范为字符串或字符串数组。
     *
     * @return string|array<int, string>|null
     */
    private function normalizeImages(mixed $images): string|array|null
    {
        if ($images === null || $images === '') {
            return null;
        }
        if (is_string($images)) {
            $url = trim($images);
            return $url !== '' ? $url : null;
        }
        if (!is_array($images)) {
            return null;
        }
        if (isset($images['url']) || isset($images['image_url'])) {
            $images = [$images];
        }

        $result = [];
        foreach ($images as $image) {
            if (is_array($image)) {
                if (isset($image['image_url']) && is_array($image['image_url'])) {
                    $image = $image['image_url']['url'] ?? '';
                } else {
                    $image = $image['url'] ?? '';
                }
            }
            if (!is_string($image)) {
                continue;
            }
            $image = trim($image);
            if ($image !== '') {
                $result[] = $image;
            }
        }
        if ($result === []) {
            return null;
        }

        return count($result) === 1 ? $result[0] : array_values(array_unique($result));
    }

    private function getApiKey(array $data): string
    {
        $apiKey = trim((string) ($data['apikey'] ?? $data['api_key'] ?? getenv('ARK_API_KEY') ?: ''));
        if ($apiKey === '') {
            StatusCode::ERR('火山方舟API Key不能为空');
        }
        return $apiKey;
    }

    private function isEnabled(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return in_array($value, [1, '1', 'true', 'on'], true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function request(string $apiKey, array $payload, bool $stream,string $apiUrl): ResponseInterface
    {
        $options = [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
                'Accept' => $stream ? 'text/event-stream' : 'application/json',
            ],
            'json' => $payload,
            'connect_timeout' => 10,
            'timeout' => $stream ? 600 : 300,
            'http_errors' => false,
            'stream' => $stream,
        ];
        try {
            $client = $this->clientFactory->create(['debug' => false]);
            return $client->request('POST', $apiUrl, $options);
        } catch (GuzzleException $e) {
            StatusCode::ERR('请求失败：' . $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(ResponseInterface $response): array
    {
        $statusCode = $response->getStatusCode();
        $body = (string) $response->getBody();
        $result = json_decode($body, true);

        if ($statusCode < 200 || $statusCode >= 300) {
            $message = $this->getErrorMessage(is_array($result) ? $result : []);
            throw $this->apiException(
                '请求失败：HTTP ' . $statusCode
                . ($message !== '' ? '，' . $message : ''),
                $statusCode,
                is_array($result) ? $result : []
            );
        }
        if (!is_array($result)) {
            StatusCode::ERR('接口返回内容格式不正确');
        }
        if (isset($result['error'])) {
            $message = $this->getErrorMessage($result);
            throw $this->apiException(
                '接口返回错误' . ($message !== '' ? '：' . $message : ''),
                $statusCode,
                $result
            );
        }
        if (!isset($result['data']) || !is_array($result['data'])) {
            StatusCode::ERR('接口未返回图片数据');
        }
        if ($result['data'] === []) {
            StatusCode::ERR('生成失败：未生成任何图片');
        }

        return $result;
    }

    /**
     * 读取并解析 SSE 流。
     *
     * @param callable(array<string, mixed>): void|null $onEvent
     * @return array<string, mixed>
     */
    private function consumeStream(ResponseInterface $response, ?callable $onEvent): array
    {
        $statusCode = $response->getStatusCode();
        if ($statusCode < 200 || $statusCode >= 300) {
            return $this->decodeResponse($response);
        }

        $body = $response->getBody();
        $buffer = '';
        $images = [];
        $failed = [];
        $completed = [];

        while (!$body->eof()) {
            $chunk = $body->read(8192);
            if ($chunk === '') {
                continue;
            }
            $buffer .= $chunk;
            $buffer = str_replace(["\r\n", "\r"], "\n", $buffer);

            while (($end = strpos($buffer, "\n\n")) !== false) {
                $block = substr($buffer, 0, $end);
                $buffer = substr($buffer, $end + 2);
                $this->handleSseBlock($block, $images, $failed, $completed, $onEvent);
            }
        }
        if (trim($buffer) !== '') {
            $this->handleSseBlock($buffer, $images, $failed, $completed, $onEvent);
        }

        if ($images === [] && $failed === []) {
            StatusCode::ERR('火山方舟图片生成失败：流式接口未返回任何图片');
        }
        if ($images === []) {
            $failedItem = $failed[array_key_first($failed)];
            $message = $this->getErrorMessage($failedItem);
            throw $this->apiException(
                '火山方舟图片生成失败' . ($message !== '' ? '：' . $message : ''),
                200,
                $failedItem
            );
        }

        $data = array_merge(array_values($images), array_values($failed));
        usort($data, static fn (array $left, array $right): int =>
            ((int) ($left['image_index'] ?? 0)) <=> ((int) ($right['image_index'] ?? 0))
        );

        return [
            'model' => $completed['model'] ?? '',
            'created' => $completed['created'] ?? time(),
            'data' => $data,
            'usage' => $completed['usage'] ?? [],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $images
     * @param array<int, array<string, mixed>> $failed
     * @param array<string, mixed> $completed
     * @param callable(array<string, mixed>): void|null $onEvent
     */
    private function handleSseBlock(
        string $block,
        array &$images,
        array &$failed,
        array &$completed,
        ?callable $onEvent
    ): void {
        $dataLines = [];
        foreach (explode("\n", $block) as $line) {
            if (str_starts_with($line, 'data:')) {
                $dataLines[] = ltrim(substr($line, 5));
            }
        }
        if ($dataLines === []) {
            return;
        }

        $payload = trim(implode("\n", $dataLines));
        if ($payload === '' || $payload === '[DONE]') {
            return;
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            StatusCode::ERR('火山方舟图片生成流式响应格式不正确');
        }
        if (isset($event['error']) && (empty($event['type']) || $event['type'] === 'error')) {
            $message = $this->getErrorMessage($event);
            throw $this->apiException(
                '火山方舟图片生成流式接口返回错误' . ($message !== '' ? '：' . $message : ''),
                200,
                $event
            );
        }
        if ($onEvent !== null) {
            $onEvent($event);
        }

        $index = (int) ($event['image_index'] ?? count($images) + count($failed));
        $type = (string) ($event['type'] ?? '');
        if ($type === 'image_generation.partial_succeeded') {
            $images[$index] = [
                'image_index' => $index,
                'url' => $event['url'] ?? '',
                'b64_json' => $event['b64_json'] ?? '',
                'size' => $event['size'] ?? '',
                'output_format' => $event['output_format'] ?? '',
            ];
            $images[$index] = array_filter(
                $images[$index],
                static fn (mixed $value): bool => $value !== ''
            );
        } elseif ($type === 'image_generation.partial_failed') {
            $failed[$index] = [
                'image_index' => $index,
                'error' => is_array($event['error'] ?? null) ? $event['error'] : [],
            ];
        } elseif ($type === 'image_generation.completed') {
            $completed = $event;
        }
    }

    /**
     * @param array<string, mixed> $result
     */
    private function getErrorMessage(array $result): string
    {
        if (!empty($result['error']) && is_array($result['error'])) {
            return trim((string) ($result['error']['message'] ?? ''));
        }
        return trim((string) ($result['message'] ?? $result['msg'] ?? ''));
    }

    /**
     * @param array<string, mixed> $result
     */
    private function apiException(
        string $message,
        int $httpStatus,
        array $result
    ): UpstreamApiException {
        $error = is_array($result['error'] ?? null) ? $result['error'] : [];
        $code = trim((string) ($error['code'] ?? $error['type'] ?? $result['code'] ?? $result['type'] ?? ''));
        $resetTime = $error['reset_time'] ?? $result['reset_time'] ?? '';
        if ($code !== '' && !str_contains($message, $code)) {
            $message .= '（' . $code . '）';
        }
        return new UpstreamApiException($message, $httpStatus, $code, (string) $resetTime);
    }
}
