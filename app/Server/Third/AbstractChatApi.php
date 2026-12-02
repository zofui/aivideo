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
 * OpenAI 兼容 Chat Completions API 抽象基类。
 */
abstract class AbstractChatApi
{
    protected const COMMON_CHAT_PARAMETERS = [
        'logprobs',
        'max_tokens',
        'reasoning_effort',
        'response_format',
        'stop',
        'stream',
        'stream_options',
        'temperature',
        'thinking',
        'tool_choice',
        'tools',
        'top_logprobs',
        'top_p',
    ];

    #[Inject]
    protected ClientFactory $clientFactory;

    /**
     * @return array<string, mixed>
     */
    public function chat(array $data): array
    {
        $options = !empty($data['options']) && is_array($data['options']) ? $data['options'] : [];
        $stream = $data['stream'] ?? $options['stream'] ?? false;
        if ($this->isEnabled($stream)) {
            return $this->chatStream($data);
        }

        $response = $this->request(
            $this->getApiKey($data),
            $this->buildPayload($data),
            false,
            $this->getApiUrl($data),
            $this->resolveTimeout($data['timeout'] ?? null, 300)
        );
        return $this->decodeResponse($response);
    }

    /**
     * @param callable(array<string, mixed>): void|null $onEvent
     * @return array<string, mixed>
     */
    public function chatStream(array $data, ?callable $onEvent = null): array
    {
        $data['stream'] = true;
        $response = $this->request(
            $this->getApiKey($data),
            $this->buildPayload($data),
            true,
            $this->getApiUrl($data),
            $this->resolveTimeout($data['timeout'] ?? null, 600)
        );
        try {
            return $this->consumeStream($response, $onEvent);
        } catch (GuzzleException $e) {
            StatusCode::ERR($this->getProviderName() . 'Chat流式读取失败：' . $e->getMessage());
        }
    }


    /**
     * @return array<string, mixed>
     */
    public function completion(array $data): array
    {
        return $this->chat($data);
    }

    /**
     * 通过模型列表接口验证 API Key 和上游连通性。
     *
     * @return array<string, mixed>
     */
    public function testConnection(array $data): array
    {
        $res = $this->chat($data);
        if(empty($res)){
            StatusCode::ERR($this->getProviderName() . '接口连接失败：返回内容为空');
        }
        return [
            'status' => true,
            'message' => '连接正常',
        ];
    }

    abstract protected function getProviderName(): string;

    abstract protected function getApiKeyEnvName(): string;

    abstract protected function getApiUrl(array $data): string;

    abstract protected function getModelsUrl(array $data): string;

    /**
     * @return array<int, string>
     */
    protected function getAdditionalChatParameters(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(array $data): array
    {
        $model = trim((string) ($data['model'] ?? ''));
        if ($model === '') {
            StatusCode::ERR($this->getProviderName() . 'Chat模型ID不能为空');
        }

        $payload = [];
        if (!empty($data['options']) && is_array($data['options'])) {
            $payload = $data['options'];
            unset(
                $payload['model'],
                $payload['messages'],
                $payload['prompt'],
                $payload['message'],
                $payload['system'],
                $payload['system_prompt'],
                $payload['apikey'],
                $payload['api_key']
            );
        }

        $parameters = array_merge(
            self::COMMON_CHAT_PARAMETERS,
            $this->getAdditionalChatParameters()
        );
        foreach ($parameters as $parameter) {
            if (array_key_exists($parameter, $data)) {
                $payload[$parameter] = $data[$parameter];
            }
        }
        foreach (['stream', 'logprobs', 'parallel_tool_calls'] as $booleanParameter) {
            if (array_key_exists($booleanParameter, $payload)) {
                $payload[$booleanParameter] = $this->isEnabled($payload[$booleanParameter]);
            }
        }

        $messages = $this->buildMessages($data, $payload);
        if ($messages === []) {
            StatusCode::ERR($this->getProviderName() . 'Chat消息列表不能为空');
        }
        if ($this->isEnabled($payload['stream'] ?? false)) {
            $payload['stream'] = true;
            if (empty($payload['stream_options']) || !is_array($payload['stream_options'])) {
                $payload['stream_options'] = ['include_usage' => true];
            }
        }

        $payload['model'] = $model;
        $payload['messages'] = $messages;
        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<int, array<string, mixed>>
     */
    private function buildMessages(array $data, array $payload): array
    {
        $options = !empty($data['options']) && is_array($data['options']) ? $data['options'] : [];
        $source = $data['messages'] ?? $options['messages'] ?? $payload['messages'] ?? null;
        if (is_array($source) && $source !== []) {
            return array_values($source);
        }

        $prompt = $data['prompt']
            ?? $data['message']
            ?? $options['prompt']
            ?? $options['message']
            ?? $payload['prompt']
            ?? null;
        if ($prompt === null || $prompt === '') {
            return [];
        }

        $messages = [];
        $system = $data['system']
            ?? $data['system_prompt']
            ?? $options['system']
            ?? $options['system_prompt']
            ?? $payload['system']
            ?? '';
        if (is_string($system) && trim($system) !== '') {
            $messages[] = [
                'role' => 'system',
                'content' => trim($system),
            ];
        }
        $messages[] = [
            'role' => 'user',
            'content' => $this->normalizeUserContent($prompt),
        ];
        return $messages;
    }

    /**
     * @return string|array<int, array<string, mixed>>
     */
    private function normalizeUserContent(mixed $content): string|array
    {
        if (is_string($content)) {
            return trim($content);
        }
        if (is_array($content)) {
            if (isset($content['type'])) {
                return [$content];
            }
            return array_values($content);
        }
        return (string) $content;
    }

    private function getApiKey(array $data): string
    {
        $apiKey = trim((string) ($data['apikey'] ?? $data['api_key'] ?? ''));
        if ($apiKey === '') {
            $apiKey = trim((string) (getenv($this->getApiKeyEnvName()) ?: ''));
        }
        if ($apiKey === '') {
            StatusCode::ERR($this->getProviderName() . 'API Key不能为空');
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
    private function request(
        string $apiKey,
        array $payload,
        bool $stream,
        string $apiUrl,
        int $timeout
    ): ResponseInterface {
        $options = [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
                'Accept' => $stream ? 'text/event-stream' : 'application/json',
            ],
            'json' => $payload,
            'connect_timeout' => 10,
            'timeout' => $timeout,
            'http_errors' => false,
            'stream' => $stream,
        ];

        try {
            $client = $this->clientFactory->create(['debug' => false]);
            return $client->request('POST', $apiUrl, $options);
        } catch (GuzzleException $e) {
            StatusCode::ERR($this->getProviderName() . 'Chat接口请求失败：' . $e->getMessage());
        }
    }

    private function resolveTimeout(mixed $value, int $default): int
    {
        if (!is_numeric($value)) {
            return $default;
        }
        return max(15, min(600, intval($value)));
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(ResponseInterface $response): array
    {
        $statusCode = $response->getStatusCode();
        $result = json_decode((string) $response->getBody(), true);

        if ($statusCode < 200 || $statusCode >= 300) {
            $message = $this->getErrorMessage(is_array($result) ? $result : []);
            throw $this->apiException(
                $this->getProviderName() . 'Chat接口请求失败：HTTP ' . $statusCode
                . ($message !== '' ? '，' . $message : ''),
                $statusCode,
                is_array($result) ? $result : []
            );
        }
        if (!is_array($result)) {
            StatusCode::ERR($this->getProviderName() . 'Chat接口返回内容格式不正确');
        }
        if (isset($result['error'])) {
            $message = $this->getErrorMessage($result);
            throw $this->apiException(
                $this->getProviderName() . 'Chat接口返回错误'
                . ($message !== '' ? '：' . $message : ''),
                $statusCode,
                $result
            );
        }
        if (!isset($result['choices']) || !is_array($result['choices'])) {
            StatusCode::ERR($this->getProviderName() . 'Chat接口未返回生成结果');
        }
        return $result;
    }

    /**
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
        $state = [
            'id' => '',
            'created' => time(),
            'model' => '',
            'service_tier' => '',
            'service_status' => [],
            'usage' => [],
            'choices' => [],
        ];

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
                $this->handleSseBlock($block, $state, $onEvent);
            }
        }
        if (trim($buffer) !== '') {
            $this->handleSseBlock($buffer, $state, $onEvent);
        }
        if ($state['choices'] === []) {
            StatusCode::ERR($this->getProviderName() . 'Chat流式接口未返回生成结果');
        }

        ksort($state['choices']);
        $choices = [];
        foreach ($state['choices'] as $choice) {
            $message = [
                'role' => $choice['role'] ?: 'assistant',
                'content' => $choice['content'],
            ];
            if ($choice['reasoning_content'] !== '') {
                $message['reasoning_content'] = $choice['reasoning_content'];
            }
            if ($choice['encrypted_content'] !== '') {
                $message['encrypted_content'] = $choice['encrypted_content'];
            }
            if ($choice['tool_calls'] !== []) {
                ksort($choice['tool_calls']);
                $toolCalls = array_values($choice['tool_calls']);
                foreach ($toolCalls as &$toolCall) {
                    unset($toolCall['index']);
                }
                unset($toolCall);
                $message['tool_calls'] = $toolCalls;
            }
            if ($choice['annotations'] !== []) {
                $message['annotations'] = $choice['annotations'];
            }

            $resultChoice = [
                'index' => $choice['index'],
                'message' => $message,
                'finish_reason' => $choice['finish_reason'],
                'logprobs' => $choice['logprobs'],
            ];
            if ($choice['moderation_hit_type'] !== '') {
                $resultChoice['moderation_hit_type'] = $choice['moderation_hit_type'];
            }
            $choices[] = $resultChoice;
        }

        return [
            'id' => $state['id'],
            'object' => 'chat.completion',
            'created' => $state['created'],
            'model' => $state['model'],
            'choices' => $choices,
            'usage' => $state['usage'],
            'service_tier' => $state['service_tier'],
            'service_status' => $state['service_status'],
        ];
    }

    /**
     * @param array<string, mixed> $state
     * @param callable(array<string, mixed>): void|null $onEvent
     */
    private function handleSseBlock(string $block, array &$state, ?callable $onEvent): void
    {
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

        $chunk = json_decode($payload, true);
        if (!is_array($chunk)) {
            StatusCode::ERR($this->getProviderName() . 'Chat流式响应格式不正确');
        }
        if (isset($chunk['error'])) {
            $message = $this->getErrorMessage($chunk);
            throw $this->apiException(
                $this->getProviderName() . 'Chat流式接口返回错误'
                . ($message !== '' ? '：' . $message : ''),
                200,
                $chunk
            );
        }
        if ($onEvent !== null) {
            $onEvent($chunk);
        }

        foreach (['id', 'model', 'service_tier'] as $field) {
            if (!empty($chunk[$field])) {
                $state[$field] = $chunk[$field];
            }
        }
        if (!empty($chunk['created'])) {
            $state['created'] = (int) $chunk['created'];
        }
        if (!empty($chunk['service_status']) && is_array($chunk['service_status'])) {
            $state['service_status'] = $chunk['service_status'];
        }
        if (!empty($chunk['usage']) && is_array($chunk['usage'])) {
            $state['usage'] = $chunk['usage'];
        }

        foreach ($chunk['choices'] ?? [] as $choiceChunk) {
            if (!is_array($choiceChunk)) {
                continue;
            }
            $index = (int) ($choiceChunk['index'] ?? 0);
            if (!isset($state['choices'][$index])) {
                $state['choices'][$index] = [
                    'index' => $index,
                    'role' => '',
                    'content' => '',
                    'reasoning_content' => '',
                    'encrypted_content' => '',
                    'tool_calls' => [],
                    'annotations' => [],
                    'finish_reason' => null,
                    'logprobs' => null,
                    'moderation_hit_type' => '',
                ];
            }

            $choice = &$state['choices'][$index];
            $delta = is_array($choiceChunk['delta'] ?? null) ? $choiceChunk['delta'] : [];
            if (!empty($delta['role'])) {
                $choice['role'] = (string) $delta['role'];
            }
            if (isset($delta['content']) && is_string($delta['content'])) {
                $choice['content'] .= $delta['content'];
            }
            if (isset($delta['reasoning_content']) && is_string($delta['reasoning_content'])) {
                $choice['reasoning_content'] .= $delta['reasoning_content'];
            }
            if (!empty($delta['encrypted_content']) && is_string($delta['encrypted_content'])) {
                $choice['encrypted_content'] = $delta['encrypted_content'];
            }
            if (!empty($delta['annotations']) && is_array($delta['annotations'])) {
                $choice['annotations'] = array_merge($choice['annotations'], $delta['annotations']);
            }
            if (!empty($delta['tool_calls']) && is_array($delta['tool_calls'])) {
                $this->mergeToolCalls($choice['tool_calls'], $delta['tool_calls']);
            }
            if (!empty($choiceChunk['finish_reason'])) {
                $choice['finish_reason'] = $choiceChunk['finish_reason'];
            }
            if (array_key_exists('logprobs', $choiceChunk) && $choiceChunk['logprobs'] !== null) {
                $choice['logprobs'] = $choiceChunk['logprobs'];
            }
            if (!empty($choiceChunk['moderation_hit_type'])) {
                $choice['moderation_hit_type'] = $choiceChunk['moderation_hit_type'];
            }
            unset($choice);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $toolCalls
     * @param array<int, mixed> $deltas
     */
    private function mergeToolCalls(array &$toolCalls, array $deltas): void
    {
        foreach ($deltas as $position => $delta) {
            if (!is_array($delta)) {
                continue;
            }
            $index = (int) ($delta['index'] ?? $position);
            if (!isset($toolCalls[$index])) {
                $toolCalls[$index] = [
                    'index' => $index,
                    'id' => '',
                    'type' => 'function',
                    'function' => [
                        'name' => '',
                        'arguments' => '',
                    ],
                ];
            }
            if (!empty($delta['id'])) {
                $toolCalls[$index]['id'] = $delta['id'];
            }
            if (!empty($delta['type'])) {
                $toolCalls[$index]['type'] = $delta['type'];
            }
            $function = is_array($delta['function'] ?? null) ? $delta['function'] : [];
            if (!empty($function['name'])) {
                $toolCalls[$index]['function']['name'] .= $function['name'];
            }
            if (isset($function['arguments']) && is_string($function['arguments'])) {
                $toolCalls[$index]['function']['arguments'] .= $function['arguments'];
            }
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
