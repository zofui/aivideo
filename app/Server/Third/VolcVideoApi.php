<?php

declare(strict_types = 1);

namespace App\Server\Third;

use App\Common\StatusCode;
use GuzzleHttp\Exception\GuzzleException;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Guzzle\ClientFactory;
use Psr\Http\Message\ResponseInterface;

/**
 * 火山方舟视频生成 API。
 *
 * 创建任务和查询任务都是异步流程：
 * 1. createTask() 返回任务 ID；1
 * 2. getTask() 查询状态，status=succeeded 后从 content.video_url 获取视频地址。
 */
class VolcVideoApi
{

    private const API_BASE = 'https://ark.cn-beijing.volces.com/api/v3';
    private const CREATE_TASK_PATH = '/contents/generations/tasks';

    private const API_BASE_PLAN = 'https://ark.cn-beijing.volces.com/api/plan/v3';

    /**
     * 与官方文档一致、允许直接传入的顶层生成参数。
     */
    private const CREATE_PARAMETERS = [
        'resolution',
        'ratio',
        'duration',
        'frames',
        'generate_audio',
        'watermark',
        'output_format',
        'seed',
        'camera_fixed',
        'return_last_frame',
        'draft',
        'service_tier',
        'priority',
        'safety_identifier',
        'callback_url',
        'execution_expires_after',
        'tools',
        'omni_reference_task_type',
    ];

    #[Inject]
    protected ClientFactory $clientFactory;

    /**
     * 创建视频生成任务。
     *
     * 推荐直接使用官方 content 结构：
     * [
     *     'apikey' => 'ARK API Key',
     *     'model' => 'doubao-seedance-1-0-pro-250528',
     *     'content' => [
     *         ['type' => 'text', 'text' => '小猫对着镜头打哈欠'],
     *         [
     *             'type' => 'image_url',
     *             'image_url' => ['url' => 'https://example.com/first.png'],
     *             'role' => 'first_frame',
     *         ],
     *     ],
     *     'ratio' => '16:9',
     *     'duration' => 5,
     *     'watermark' => true,
     * ]
     *
     * 也可以使用 prompt、images、videos、audios、first_frame、last_frame、
     * draft_task_id 等便捷字段，由本服务组装 content。
     *
     * @return array{id: string}
     */
    public function createTask(array $data): array
    {
        $apiKey = $this->getApiKey($data);
        $model = trim((string) ($data['model'] ?? ''));
        if ($model === '') {
            StatusCode::ERR('火山方舟模型ID不能为空');
        }

        $content = $this->buildContent($data);
        /*if ($content === []) {
            StatusCode::ERR('视频生成内容不能为空');
        }*/

        $payload = [
            'model' => $model,
            'content' => $content,
        ];
        foreach (self::CREATE_PARAMETERS as $parameter) {
            if (array_key_exists($parameter, $data)) {
                $payload[$parameter] = $data[$parameter];
            }
        }
        if (!empty($data['options']) && is_array($data['options'])) {
            $options = $data['options'];
            unset($options['model'], $options['content']);
            $payload = array_replace($payload, $options);
        }

        $apiUrl = ($data['acctype'] ?? 'normal') === 'plan' ? self::API_BASE_PLAN : self::API_BASE;

        $result = $this->request(
            'POST',
            $apiUrl . self::CREATE_TASK_PATH,
            $apiKey,
            ['json' => $payload]
        );
        file_put_contents(BASE_PATH."/runtime/volcvideo.log", var_export($result, true).PHP_EOL, FILE_APPEND);
        if (empty($result['id']) || !is_string($result['id'])) {
            StatusCode::ERR('火山方舟视频生成任务创建失败：未返回任务ID');
        }

        return $result;
    }

    /**
     * 查询视频生成任务。
     *
     * taskid 和 task_id 均为兼容字段，官方字段名为 id。
     *
     * @return array<string, mixed>
     */
    public function getTask(array $data): array
    {
        $apiKey = $this->getApiKey($data);
        $taskId = trim((string) ($data['taskid'] ?? $data['task_id'] ?? $data['id'] ?? ''));
        if ($taskId === '') {
            StatusCode::ERR('火山方舟视频生成任务ID不能为空');
        }

        $apiUrl = ($data['acctype'] ?? 'normal') === 'plan' ? self::API_BASE_PLAN : self::API_BASE;

        $result = $this->request(
            'GET',
            $apiUrl . self::CREATE_TASK_PATH . '/' . rawurlencode($taskId),
            $apiKey
        );
        if (empty($result['status'])) {
            StatusCode::ERR('火山方舟视频生成任务查询失败：未返回任务状态');
        }

        return $result;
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
                'duration' => '5',
                'prompt' => '', //故意留空等待返回MissingParameter表示接通1
            ];
            $this->createTask($request);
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
     * 兼容项目内第三方服务常用的 getStatus 方法名。
     *
     * @return array<string, mixed>
     */
    public function getStatus(array $data): array
    {
        return $this->getTask($data);
    }

    /**
     * 支持官方 content 数组，也支持常用字段的便捷组装。
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildContent(array $data): array
    {
        $rawContent = $data['content'] ?? null;
        if (is_string($rawContent) && trim($rawContent) !== '') {
            return [['type' => 'text', 'text' => trim($rawContent)]];
        }
        if (is_array($rawContent) && $rawContent !== []) {
            return array_values($rawContent);
        }

        $content = [];
        $prompt = trim((string) ($data['prompt'] ?? $data['text'] ?? ''));
        if ($prompt !== '') {
            $content[] = [
                'type' => 'text',
                'text' => $prompt,
            ];
        }

        $this->appendMedia($content, 'image_url', $data['images'] ?? $data['image'] ?? []);
        $this->appendMedia($content, 'video_url', $data['videos'] ?? $data['video'] ?? []);
        $this->appendMedia($content, 'audio_url', $data['audios'] ?? $data['audio'] ?? []);

        $this->appendMediaItem($content, 'image_url', $data['first_frame'] ?? null, 'first_frame');
        $this->appendMediaItem($content, 'image_url', $data['last_frame'] ?? null, 'last_frame');

        $draftTaskId = trim((string) ($data['draft_task_id'] ?? ''));
        if ($draftTaskId !== '') {
            $content[] = [
                'type' => 'draft_task',
                'draft_task' => ['id' => $draftTaskId],
            ];
        }

        return $content;
    }

    /**
     * @param array<int, array<string, mixed>> $content
     * @param mixed $items
     */
    private function appendMedia(array &$content, string $type, mixed $items): void
    {
        if (!is_array($items)) {
            $items = [$items];
        } elseif ($this->isMediaItem($items)) {
            $items = [$items];
        }

        foreach ($items as $role => $item) {
            if (is_string($role) && !is_numeric($role)) {
                $this->appendMediaItem($content, $type, $item, $this->normalizeRole($type, $role));
                continue;
            }
            $this->appendMediaItem($content, $type, $item);
        }
    }

    /**
     * @param array<string, mixed> $item
     */
    private function isMediaItem(array $item): bool
    {
        return isset($item['url'])
            || isset($item['type'])
            || isset($item['image_url'])
            || isset($item['video_url'])
            || isset($item['audio_url']);
    }

    /**
     * @param array<int, array<string, mixed>> $content
     * @param mixed $item
     */
    private function appendMediaItem(
        array &$content,
        string $type,
        mixed $item,
        string $defaultRole = ''
    ): void {
        if ($item === null || $item === '') {
            return;
        }
        if (is_string($item)) {
            $item = ['url' => trim($item)];
        }
        if (!is_array($item) || $item === []) {
            return;
        }

        if (isset($item['type'])) {
            $content[] = $item;
            return;
        }

        $objectKey = $type;
        if (isset($item[$objectKey]) && is_array($item[$objectKey])) {
            $media = $item[$objectKey];
        } else {
            $media = $item;
        }

        $url = trim((string) ($media['url'] ?? $item['url'] ?? ''));
        if ($url === '') {
            return;
        }

        $contentItem = [
            'type' => $type,
            $objectKey => ['url' => $url],
        ];
        $role = trim((string) ($item['role'] ?? $defaultRole));
        if ($role !== '') {
            $contentItem['role'] = $this->normalizeRole($type, $role);
        }
        $content[] = $contentItem;
    }

    private function normalizeRole(string $type, string $role): string
    {
        return match ($type) {
            'video_url' => $role === 'video' ? 'reference_video' : $role,
            'audio_url' => $role === 'audio' ? 'reference_audio' : $role,
            'image_url' => $role === 'image' ? 'reference_image' : $role,
            default => $role,
        };
    }

    private function getApiKey(array $data): string
    {
        $apiKey = trim((string) ($data['apikey'] ?? $data['api_key'] ?? getenv('ARK_API_KEY') ?: ''));
        if ($apiKey === '') {
            StatusCode::ERR('火山方舟API Key不能为空');
        }
        return $apiKey;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function request(string $method, string $url, string $apiKey, array $options = []): array
    {
        $options['headers'] = [
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        $options['connect_timeout'] = 10;
        $options['timeout'] = $method === 'POST' ? 120 : 60;
        $options['http_errors'] = false;

        try {
            $client = $this->clientFactory->create(['debug' => false]);
            $response = $client->request($method, $url, $options);
        } catch (GuzzleException $e) {
            StatusCode::ERR('火山方舟视频接口请求失败：' . $e->getMessage());
        }

        return $this->decodeResponse($response);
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
            StatusCode::ERR(
                '火山方舟视频接口请求失败：HTTP ' . $statusCode
                . ($message !== '' ? '，' . $message : '')
            );
        }
        if (!is_array($result)) {
            StatusCode::ERR('火山方舟视频接口返回内容格式不正确');
        }
        if (isset($result['error'])) {
            $message = $this->getErrorMessage($result);
            StatusCode::ERR('火山方舟视频接口返回错误' . ($message !== '' ? '：' . $message : ''));
        }

        return $result;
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
}
