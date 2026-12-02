<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Model\Aivideo\AiworkChat;
use App\Model\Aivideo\AiworkTask;
use Hyperf\Di\Annotation\Inject;

use App\Server\Aivideo\AiworkServer;
use App\Server\Aivideo\TaskServer;
use App\Server\Aivideo\WorkspaceServer;
use App\Server\Aivideo\ChatServer;

/**
 * AI 工作台批量任务画布。
 *
 * 画布会话直接复用 aiwork_chat，batch_data 仅保存统一配置与视口。
 */
class BatchServer
{

    #[Inject]
    protected AiworkServer $aiworkServer;

    #[Inject]
    protected TaskServer $taskServer;

    #[Inject]
    protected ChatServer $chatServer;

    #[Inject]
    protected WorkspaceServer $workspaceServer;

    /**
     * 创建对话
     */
    public function create(int|string $uniacid, int|string $adminid, array $data = []): array
    {
        $workspaceId = intval($data['workspace_id'] ?? 0);
        if ($workspaceId <= 0) {
            StatusCode::ERR('请选择保存空间');
        }
        $this->workspaceServer->get($uniacid, $workspaceId);
        $name = mb_substr(trim((string)($data['name'] ?? '')), 0, 100);
        if ($name === '') {
            $name = '批量任务 ' . date('m-d H:i');
        }
        $id = $this->chatServer->createChat(
            $uniacid,
            $adminid,
            $workspaceId,
            VideoParams::PRODUCT_TYPE_BATCH,
            $name
        );
        return $this->load($uniacid, $id);
    }

    /**
     * 对话数据
     */
    public function list(int|string $uniacid, array $data = []): array
    {

        $workspaceId = intval($data['workspace_id'] ?? 0);
        $res = $this->chatServer->getChats($uniacid, $workspaceId, VideoParams::PRODUCT_TYPE_BATCH);

        $list = [];
        foreach ($res['list'] ?? [] as $row) {
            $list[] = $this->serializeChat($row, null, $uniacid);
        }

        return [
            'list' => $list,
            'total' => intval($res['total'] ?? 0),
            'limits' => $this->limits(),
        ];
    }

    public function load(int|string $uniacid, int|string $id): array
    {
        if (intval($id) <= 0) {
            $recent = AiworkChat::where('uniacid', intval($uniacid))
                ->where('product_type', VideoParams::PRODUCT_TYPE_BATCH)
                ->orderBy('updated_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();
            if (empty($recent['id'])) {
                StatusCode::ERR('暂无可用对话');
            }
            $id = intval($recent['id']);
        }
        $chat = $this->getChat($uniacid, $id);
        $data = $this->decodeData($chat['batch_data'] ?? '');

        return [
            'chat' => $this->serializeChat($chat, $data, $uniacid),
            'limits' => $this->limits(),
        ];
    }

    /**
     * 改变参数和尺寸时候保存对话数据
     */
    public function save(int|string $uniacid, int|string $adminid, array $input): array
    {
        $workspaceId = intval($input['workspace_id'] ?? 0);
        if ($workspaceId <= 0) {
            StatusCode::ERR('请选择保存空间');
        }
        $this->workspaceServer->get($uniacid, $workspaceId);
        $id = intval($input['id'] ?? 0);
        if ($id > 0) {
            $chat = $this->getChat($uniacid, $id);
        } else {
            $chat = AiworkChat::where('uniacid', intval($uniacid))
                ->where('workspace_id', $workspaceId)
                ->where('product_type', VideoParams::PRODUCT_TYPE_BATCH)
                ->orderBy('updated_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();
            $chat = !empty($chat['id']) ? $chat->toArray() : [];
        }
        $previousData = !empty($chat['batch_data']) ? $this->decodeData($chat['batch_data']) : ['submit_token' => ''];
        if (!empty($chat['id']) && intval($chat['workspace_id']) !== $workspaceId) {
            $hasTasks = AiworkTask::where('uniacid', intval($uniacid))
                ->where('chatid', intval($chat['id']))
                ->exists();
            if ($hasTasks) {
                StatusCode::ERR('已有任务的对话不能切换保存空间');
            }
        }

        $name = mb_substr(trim((string)($input['name'] ?? '')), 0, 100);
        if ($name === '') {
            $name = trim((string)($chat['title'] ?? ''));
        }
        if ($name === '') {
            $name = '批量任务 ' . date('m-d H:i');
        }

        $data = [
            'version' => VideoParams::BATCH_DATA_VERSION,
            'common_config' => is_array($input['common_config'] ?? null) ? $input['common_config'] : [],
            'viewport' => is_array($input['viewport'] ?? null) ? $input['viewport'] : [],
            'submit_token' => (string)($input['submit_token'] ?: ($previousData['submit_token'] ?? '')),
        ];

        if (empty($chat['id'])) {
            $id = $this->chatServer->createChat(
                $uniacid,
                $adminid,
                $workspaceId,
                VideoParams::PRODUCT_TYPE_BATCH,
                $name
            );
            AiworkChat::where('id', $id)->where('uniacid', intval($uniacid))->update([
                'batch_data' => $this->encodeJson($data),
            ]);
        } else {
            $id = intval($chat['id']);
            AiworkChat::where('id', $id)->where('uniacid', intval($uniacid))->update([
                'workspace_id' => $workspaceId,
                'title' => $name,
                'batch_data' => $this->encodeJson($data),
            ]);
            $this->chatServer->touchChat($uniacid, $id);
        }
        return $this->load($uniacid, $id);
    }


    public function submit(
        int|string $uniacid,
        int|string $adminid,
        int|string $id,
        string $itemsJson,
        string $baseConfigJson,
        string $idempotencyKey
    ): array {
        $chat = $this->getChat($uniacid, $id);
        $data = $this->decodeData($chat['batch_data'] ?? '');
        $idempotencyKey = mb_substr(trim($idempotencyKey), 0, 64);
        if ($idempotencyKey !== '' && (string)($data['submit_token'] ?? '') === $idempotencyKey) {
            return $this->load($uniacid, $id);
        }

        $items = $this->decodeItemList($itemsJson);
        $baseConfig = $this->decodeItemConfig($baseConfigJson, '公共配置格式不正确');
        $targets = array_values(array_filter(
            $items,
            fn(array $item): bool =>
                (string)($item['client_id'] ?? '') !== ''
                && intval($item['taskid'] ?? 0) === 0
        ));
        if ($targets === []) {
            StatusCode::ERR('没有可提交的任务');
        }
        if (count($targets) > VideoParams::MAX_PENDING_TASKS) {
            StatusCode::ERR('单次最多提交' . VideoParams::MAX_PENDING_TASKS . '个任务');
        }

        $accepted = [];
        $skipped = [];
        foreach ($targets as $item) {
            $form = $this->buildTaskForm(
                $chat,
                $item,
                $baseConfig,
                is_array($data['common_config'] ?? null) ? $data['common_config'] : []
            );
            try {
                $this->aiworkServer->checkParams(
                    $uniacid,
                    $form,
                    intval($adminid),
                    true
                );
                $accepted[] = ['item' => $item, 'form' => $form];
            } catch (\Throwable $throwable) {
                $error = mb_substr($throwable->getMessage(), 0, 500);
                $skipped[] = ['client_id' => (string)$item['client_id'], 'error' => $error];
            }
        }

        if ($accepted === []) {
            $errors = array_values(array_unique(array_column($skipped, 'error')));
            StatusCode::ERR(count($errors) === 1 ? $errors[0] : '所选任务均未通过参数校验');
        }

        $created = [];
        foreach ($accepted as $row) {
            $item = $row['item'];
            $form = $row['form'];
            $form['chatid'] = intval($chat['id']);
            try {
                $task = $this->aiworkServer->create(
                    $uniacid,
                    $adminid,
                    $form,
                    'batch',
                    true
                );
                $taskId = intval($task['id'] ?? 0);
                $created[] = $taskId;
            } catch (\Throwable $throwable) {
                $error = mb_substr($throwable->getMessage(), 0, 500);
                $skipped[] = ['client_id' => (string)$item['client_id'], 'error' => $error];
            }
        }

        $data['submit_token'] = $idempotencyKey;
        $this->saveData($uniacid, intval($chat['id']), $data);
        $result = $this->load($uniacid, $id);
        $result['created_task_ids'] = $created;
        $result['skipped'] = $skipped;
        return $result;
    }

    public function retry(
        int|string $uniacid,
        int|string $adminid,
        int|string $id,
        array $taskIds
    ): array {
        $chat = $this->getChat($uniacid, $id);
        $requestedTaskIds = array_values(array_unique(array_filter(array_map(
            fn(mixed $taskId): int => is_scalar($taskId) ? intval($taskId) : 0,
            $taskIds
        ), fn(int $taskId): bool => $taskId > 0)));
        if ($requestedTaskIds === []) {
            StatusCode::ERR('没有可重试的任务');
        }

        $retried = [];
        $skipped = [];
        foreach ($requestedTaskIds as $taskId) {
            $clientId = 'task-' . $taskId;
            $taskRow = AiworkTask::where('uniacid', intval($uniacid))->where('id', $taskId)->first();
            if (empty($taskRow['id'])) {
                $skipped[] = ['client_id' => $clientId, 'error' => '任务不存在'];
                continue;
            }
            if (intval($taskRow['chatid'] ?? 0) !== intval($chat['id'])) {
                $skipped[] = ['client_id' => $clientId, 'error' => '任务不属于当前批量对话'];
                continue;
            }
            if ((string)$taskRow['status'] !== 'failed') {
                $skipped[] = ['client_id' => $clientId, 'error' => '仅失败任务可以重试'];
                continue;
            }
            try {
                $this->aiworkServer->retryTask(
                    $uniacid,
                    $adminid,
                    $taskId
                );
                $retried[] = $taskId;
            } catch (\Throwable $throwable) {
                $skipped[] = [
                    'client_id' => $clientId,
                    'error' => mb_substr($throwable->getMessage(), 0, 500),
                ];
            }
        }

        $this->chatServer->touchChat($uniacid, intval($chat['id']));
        $result = $this->load($uniacid, $id);
        $result['retried_task_ids'] = $retried;
        $result['skipped'] = $skipped;
        return $result;
    }

    private function getChat(int|string $uniacid, int|string $id): array
    {
        $chat = AiworkChat::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->first();
        if (empty($chat['id'])) {
            StatusCode::ERR('对话不存在');
        }
        if ((string)($chat['product_type'] ?? '') !== VideoParams::PRODUCT_TYPE_BATCH) {
            StatusCode::ERR('该对话不是批量任务对话');
        }
        return $chat->toArray();
    }

    private function serializeChat(
        array $chat,
        ?array $data = null,
        int|string|null $uniacid = null
    ): array
    {
        $data = $data ?: $this->decodeData($chat['batch_data'] ?? '');
        [$counts, $status] = $this->taskStats(
            intval($uniacid ?? $chat['uniacid'] ?? 0),
            intval($chat['id'] ?? 0)
        );

        return [
            'id' => intval($chat['id'] ?? 0),
            'workspace_id' => intval($chat['workspace_id'] ?? 0),
            'chatid' => intval($chat['id'] ?? 0),
            'product_id' => (string)($chat['product_type'] ?? 'chat'),
            'name' => (string)($chat['title'] ?? '批量任务'),
            'status' => $status,
            'common_config' => is_array($data['common_config'] ?? null) ? $data['common_config'] : [],
            'viewport' => is_array($data['viewport'] ?? null) ? $data['viewport'] : [],
            'task_count' => $counts['total'],
            'counts' => $counts,
            'submitted_at' => (string)($chat['updated_at'] ?? ''),
            'created_at' => (string)($chat['created_at'] ?? ''),
            'updated_at' => (string)($chat['updated_at'] ?? ''),
        ];
    }

    private function buildTaskForm(
        array $chat,
        array $item,
        array $baseConfig,
        array $commonConfig
    ): array
    {
        $itemConfig = is_array($item['config'] ?? null)
            ? $item['config']
            : (is_array($item['effective_config'] ?? null) ? $item['effective_config'] : []);
        $config = array_replace($baseConfig, $itemConfig);
        $config['workspace_id'] = intval($chat['workspace_id']);
        $config['chatid'] = intval($chat['id']);
        if (empty($config['product_id']) && isset($commonConfig['product_id'])) {
            $config['product_id'] = (string)$commonConfig['product_id'];
        }
        if (array_key_exists('prompt', $item)) {
            $config['prompt'] = (string)$item['prompt'];
        }
        $config['assets'] = is_array($item['assets'] ?? null) ? $item['assets'] : [];
        return $config;
    }

    private function taskStats(int|string $uniacid, int $chatId): array
    {
        $counts = [
            'total' => 0,
            'selected' => 0,
            'valid' => 0,
            'done' => 0,
            'running' => 0,
            'failed' => 0,
        ];
        if ($chatId <= 0) {
            return [$counts, 'draft'];
        }

        $rows = AiworkTask::where('uniacid', intval($uniacid))
            ->where('chatid', $chatId)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->get();
        foreach ($rows as $row) {
            $count = intval($row['aggregate'] ?? 0);
            $status = strtolower((string)($row['status'] ?? ''));
            $counts['total'] += $count;
            if (in_array($status, ['done', 'success', 'succeeded', 'completed'], true)) {
                $counts['done'] += $count;
            } elseif (in_array($status, ['queued', 'running', 'processing', 'in_progress'], true)) {
                $counts['running'] += $count;
            } elseif (in_array($status, ['failed', 'failure', 'error', 'invalid'], true)) {
                $counts['failed'] += $count;
            }
        }
        $counts['valid'] = $counts['total'];

        if ($counts['total'] === 0) {
            return [$counts, 'draft'];
        }
        if ($counts['running'] > 0) {
            return [$counts, 'processing'];
        }
        if ($counts['failed'] === 0) {
            return [$counts, 'completed'];
        }
        if ($counts['done'] === 0) {
            return [$counts, 'failed'];
        }
        return [$counts, 'partial_failed'];
    }

    private function saveData(int|string $uniacid, int $chatId, array $data): void
    {
        unset($data['items']);
        AiworkChat::where('id', $chatId)->where('uniacid', intval($uniacid))->update([
            'batch_data' => $this->encodeJson($data),
        ]);
        $this->chatServer->touchChat($uniacid, $chatId);
    }

    private function limits(): array
    {
        return [
            'max_cards' => VideoParams::MAX_CARDS,
            'max_pending' => VideoParams::MAX_PENDING_TASKS,
        ];
    }

    private function decodeData(mixed $value): array
    {
        $data = $this->decodeJson($value);
        return [
            'version' => intval($data['version'] ?? VideoParams::BATCH_DATA_VERSION),
            'common_config' => is_array($data['common_config'] ?? null) ? $data['common_config'] : [],
            'viewport' => is_array($data['viewport'] ?? null) ? $data['viewport'] : [],
            'submit_token' => (string)($data['submit_token'] ?? ''),
        ];
    }

    private function decodeItemList(string $value): array
    {
        $items = json_decode($value, true);
        if (!is_array($items) || !array_is_list($items)) {
            StatusCode::ERR('任务数据格式不正确');
        }
        foreach ($items as $item) {
            if (!is_array($item)) {
                StatusCode::ERR('任务数据格式不正确');
            }
        }
        return array_values($items);
    }

    private function decodeItemConfig(string $value, string $message): array
    {
        $config = json_decode($value, true);
        if (!is_array($config) || (array_is_list($config) && $config !== [])) {
            StatusCode::ERR($message);
        }
        return $config;
    }

    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function encodeJson(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }
}
