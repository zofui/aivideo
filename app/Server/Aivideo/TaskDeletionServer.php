<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Model\Aivideo\AiworkAsset;
use App\Model\Aivideo\AiworkCanvas;
use App\Model\Aivideo\AiworkCanvasNode;
use App\Model\Aivideo\AiworkChat;
use App\Model\Aivideo\AiworkChatResult;
use App\Model\Aivideo\AiworkImageStyle;
use App\Model\Aivideo\AiworkProject;
use App\Model\Aivideo\AiworkProjectArtifact;
use App\Model\Aivideo\AiworkProjectDispatchTask;
use App\Model\Aivideo\AiworkProjectEvent;
use App\Model\Aivideo\AiworkTask;
use App\Server\Aivideo\Storage\AssetStorageFactory;
use App\Server\Com\StorageUsageServer;
use Hyperf\DbConnection\Db;
use Hyperf\Di\Annotation\Inject;

/**
 * 回收站任务的彻底删除及关联数据清理。
 */
class TaskDeletionServer
{
    #[Inject]
    protected AssetStorageFactory $storageFactory;

    #[Inject]
    protected StorageUsageServer $storageUsageServer;


    public function purgeTasks(int|string $uniacid, array|string $payload): array
    {
        $uniacid = intval($uniacid);
        $ids = $this->taskIds($payload);
        if ($ids === []) {
            StatusCode::ERR('请选择要彻底删除的任务');
        }

        return $this->purge($uniacid, $ids);
    }


    /**
     * 清理回收站中的过期任务
     */
    public function cleanupExpired(int $days = 30, int $limit = 500): int
    {
        $deadline = date('Y-m-d H:i:s', strtotime('-'.max(1, $days).' days'));
        $rows = AiworkTask::where('unset', 1)
            ->where('updated_at', '<=', $deadline)
            ->orderBy('id')
            ->limit(max(1, min($limit, 1000)))
            ->get(['id', 'uniacid'])
            ->toArray();
        if ($rows === []) {
            return 0;
        }

        $groups = [];
        foreach ($rows as $row) {
            $uniacid = intval($row['uniacid'] ?? 0);
            $taskId = intval($row['id'] ?? 0);
            if ($taskId > 0) {
                $groups[$uniacid][] = $taskId;
            }
        }

        $deleted = 0;
        foreach ($groups as $uniacid => $ids) {
            $result = $this->purge(intval($uniacid), $ids);
            $deleted += intval($result['count'] ?? 0);
        }
        return $deleted;
    }

    /**
     * 彻底删除任务
     */
    private function purge(int $uniacid, array $ids): array
    {
        $taskRows = [];
        $assets = [];
        $chatIds = [];
        $assetIds = [];
        $deletedChatCount = 0;

        Db::transaction(function () use (
            $uniacid,
            $ids,
            &$taskRows,
            &$assets,
            &$chatIds,
            &$assetIds,
            &$deletedChatCount
        ): void {
            $tasks = AiworkTask::where('uniacid', $uniacid)
                ->whereIn('id', $ids)
                ->where('unset', 1)
                ->lockForUpdate()
                ->get()
                ->toArray();
            if ($tasks === []) {
                StatusCode::ERR('所选任务不在回收站或已被删除');
            }

            $taskRows = $tasks;
            $taskIds = array_values(array_unique(array_filter(array_map(
                static fn (array $task): int => intval($task['id'] ?? 0),
                $tasks
            ))));
            $chatIds = array_values(array_unique(array_filter(array_map(
                static fn (array $task): int => intval($task['chatid'] ?? 0),
                $tasks
            ))));
            $projectIds = array_values(array_unique(array_filter(array_map(
                static fn (array $task): int => intval($task['project_id'] ?? 0),
                $tasks
            ))));
            $canvasIds = array_values(array_unique(array_filter(array_map(
                static fn (array $task): int => intval($task['canvas_id'] ?? 0),
                $tasks
            ))));

            $assets = AiworkAsset::where('uniacid', $uniacid)
                ->whereIn('taskid', $taskIds)
                ->get()
                ->toArray();
            $assetIds = array_values(array_unique(array_filter(array_map(
                static fn (array $asset): int => intval($asset['id'] ?? 0),
                $assets
            ))));

            // 将图片风格里储存的图片路径清空，不是删除数据
            $styleIds = [];
            foreach ($tasks as $task) {
                $params = $this->decodeJson($task['params'] ?? '');
                if (empty($params['image_style_preview'])) {
                    continue;
                }
                $styleId = intval($params['image_style_id'] ?? 0);
                if ($styleId > 0) {
                    $styleIds[] = $styleId;
                }
            }
            $this->clearImageStyleReferences($styleIds, $assets);

            // 将项目中储存的资产ID清空，不是删除数据
            $this->clearArtifactAssetReferences($uniacid, $projectIds, $assetIds);

            // 将项目事件中储存的资产ID清空，不是删除数据
            $this->clearProjectEventReferences(
                $uniacid,
                $projectIds,
                $taskIds,
                $assetIds
            );
            // 将画布中储存的任务ID清空，不是删除数据
            $this->clearCanvasTaskReferences($uniacid, $canvasIds, $taskIds);

            AiworkProjectDispatchTask::where('uniacid', $uniacid)
                ->whereIn('aiwork_task_id', $taskIds)
                ->update(['aiwork_task_id' => 0]);
            AiworkChatResult::where('uniacid', $uniacid)
                ->whereIn('taskid', $taskIds)
                ->delete();
            AiworkAsset::where('uniacid', $uniacid)
                ->whereIn('taskid', $taskIds)
                ->delete();
            AiworkTask::where('uniacid', $uniacid)
                ->whereIn('id', $taskIds)
                ->where('unset', 1)
                ->delete();

            foreach ($chatIds as $chatId) {
                $hasTasks = AiworkTask::where('uniacid', $uniacid)
                    ->where('chatid', $chatId)
                    ->exists();
                if ($hasTasks) {
                    continue;
                }

                AiworkProject::where('uniacid', $uniacid)
                    ->where('chat_id', $chatId)
                    ->update(['chat_id' => 0]);
                AiworkCanvas::where('uniacid', $uniacid)
                    ->where('chat_id', $chatId)
                    ->update(['chat_id' => 0]);
                AiworkChatResult::where('uniacid', $uniacid)
                    ->where('chatid', $chatId)
                    ->delete();
                $deletedChatCount += AiworkChat::where('uniacid', $uniacid)
                    ->where('id', $chatId)
                    ->delete();
            }
        }, 3);

        $fileResult = $this->deleteStoredAssets($assets);
        $usageWarnings = [];
        if ($uniacid > 0 && $assets !== []) {
            try {
                $this->storageUsageServer->recalculate($uniacid);
            } catch (\Throwable $e) {
                $usageWarnings[] = '存储用量重算失败：'.$e->getMessage();
            }
        }

        return [
            'count' => count($taskRows),
            'chat_count' => $deletedChatCount,
            'asset_count' => count($assetIds),
            'file_count' => $fileResult['deleted'],
            'file_failures' => $fileResult['failures'],
            'usage_warnings' => $usageWarnings,
        ];
    }

    private function deleteStoredAssets(array $assets): array
    {
        $deleted = 0;
        $failures = [];
        $visited = [];

        foreach ($assets as $asset) {
            $path = trim((string) ($asset['path'] ?? ''));
            if ($path === '') {
                continue;
            }

            $assetid = intval($asset['id'] ?? 0);
            $uniacid = intval($asset['uniacid'] ?? 0);
            $usetype = intval($asset['usetype'] ?? 0);
            $storage = trim((string) ($asset['storage'] ?? ''));
            $visitKey = implode('|', [$uniacid, $usetype, $storage, $path]);
            if (isset($visited[$visitKey])) {
                continue;
            }
            $visited[$visitKey] = true;

            try {
                $resolved = $this->storageFactory->resolveStored(
                    $uniacid,
                    $usetype,
                    $storage
                );
                $success = $resolved['storage']->deleteObject(
                    intval($resolved['config_uniacid']),
                    $path
                );
                if (!$success) {
                    StatusCode::ERR('存储服务返回删除失败');
                }
                ++$deleted;
            } catch (\Throwable $e) {
                $failures[] = '资产 #'.$assetid.'：'.$e->getMessage();
            }
        }

        return [
            'deleted' => $deleted,
            'failures' => $failures,
        ];
    }

    /**
     * 将图片风格里储存的图片路径清空，不是删除数据
     */
    private function clearImageStyleReferences(array $styleIds, array $assets): void
    {
        $styleIds = array_values(array_unique(array_filter(array_map(
            'intval',
            $styleIds
        ))));
        $locations = array_values(array_unique(array_filter(array_map(
            static fn (array $asset): string => trim((string) (
                ($asset['path'] ?? '') !== ''
                    ? $asset['path']
                    : ($asset['url'] ?? '')
            )),
            $assets
        ))));
        if ($styleIds === [] || $locations === []) {
            return;
        }

        AiworkImageStyle::whereIn('id', $styleIds)
            ->whereIn('image_path', $locations)
            ->update(['image_path' => '']);
    }

    private function clearArtifactAssetReferences(
        int $uniacid,
        array $projectIds,
        array $assetIds
    ): void {
        if ($projectIds === [] || $assetIds === []) {
            return;
        }

        $deletedAssetIds = array_fill_keys(array_map('intval', $assetIds), true);
        $rows = AiworkProjectArtifact::where('uniacid', $uniacid)
            ->whereIn('project_id', $projectIds)
            ->whereNotNull('asset_ids')
            ->get(['id', 'asset_ids'])
            ->toArray();
        foreach ($rows as $row) {
            $ids = $this->decodeJson($row['asset_ids'] ?? '');
            $filtered = array_values(array_filter(
                $ids,
                static fn (mixed $id): bool => !isset($deletedAssetIds[intval($id)])
            ));
            if (count($filtered) === count($ids)) {
                continue;
            }

            AiworkProjectArtifact::where('id', intval($row['id']))
                ->update([
                    'asset_ids' => json_encode(
                        $filtered,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ) ?: '[]',
                ]);
        }
    }

    private function clearCanvasTaskReferences(
        int $uniacid,
        array $canvasIds,
        array $taskIds
    ): void {
        if ($canvasIds === [] || $taskIds === []) {
            return;
        }

        $deletedTaskIds = array_fill_keys(array_map('strval', $taskIds), true);
        $changedCanvasIds = [];
        $rows = AiworkCanvasNode::where('uniacid', $uniacid)
            ->whereIn('canvas_id', $canvasIds)
            ->get()
            ->toArray();
        foreach ($rows as $row) {
            $data = $this->decodeJson($row['node_data'] ?? '');
            if (!$this->removeCanvasTaskReference($data, $deletedTaskIds)) {
                continue;
            }

            AiworkCanvasNode::where('id', intval($row['id']))
                ->update([
                    'node_data' => json_encode(
                        $data,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ) ?: '{}',
                    'status' => (string) ($data['status'] ?? 'idle'),
                ]);
            $changedCanvasIds[] = intval($row['canvas_id'] ?? 0);
        }

        $changedCanvasIds = array_values(array_unique(array_filter($changedCanvasIds)));
        if ($changedCanvasIds !== []) {
            AiworkCanvas::where('uniacid', $uniacid)
                ->whereIn('id', $changedCanvasIds)
                ->increment('version');
        }
    }

    private function clearProjectEventReferences(
        int $uniacid,
        array $projectIds,
        array $taskIds,
        array $assetIds
    ): void {
        if ($projectIds === []) {
            return;
        }

        $deletedTaskIds = array_fill_keys(array_map('strval', $taskIds), true);
        $deletedAssetIds = array_fill_keys(array_map('intval', $assetIds), true);
        $rows = AiworkProjectEvent::where('uniacid', $uniacid)
            ->whereIn('project_id', $projectIds)
            ->get()
            ->toArray();
        foreach ($rows as $row) {
            $payload = $this->decodeJson($row['payload'] ?? '');
            if (!$this->removeProjectEventReferences(
                $payload,
                $deletedTaskIds,
                $deletedAssetIds
            )) {
                continue;
            }

            AiworkProjectEvent::where('id', intval($row['id']))
                ->update([
                    'payload' => json_encode(
                        $payload,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ) ?: '{}',
                ]);
        }
    }

    private function removeProjectEventReferences(
        array &$payload,
        array $deletedTaskIds,
        array $deletedAssetIds
    ): bool {
        $changed = false;
        $taskId = trim((string) ($payload['aiwork_task_id'] ?? ''));
        if ($taskId !== '' && isset($deletedTaskIds[$taskId])) {
            unset($payload['aiwork_task_id']);
            $changed = true;
        }

        if (is_array($payload['asset_ids'] ?? null)) {
            $filtered = array_values(array_filter(
                $payload['asset_ids'],
                static fn (mixed $id): bool => !isset($deletedAssetIds[intval($id)])
            ));
            if (count($filtered) !== count($payload['asset_ids'])) {
                if ($filtered === []) {
                    unset($payload['asset_ids']);
                } else {
                    $payload['asset_ids'] = $filtered;
                }
                $changed = true;
            }
        }

        if (is_array($payload['assets'] ?? null)) {
            $filtered = array_values(array_filter(
                $payload['assets'],
                static fn (mixed $asset): bool => !is_array($asset)
                    || !isset($deletedAssetIds[intval($asset['id'] ?? 0)])
            ));
            if (count($filtered) !== count($payload['assets'])) {
                if ($filtered === []) {
                    unset($payload['assets']);
                } else {
                    $payload['assets'] = $filtered;
                }
                $changed = true;
            }
        }

        return $changed;
    }

    private function removeCanvasTaskReference(array &$data, array $deletedTaskIds): bool
    {
        $changed = false;
        $taskId = trim((string) ($data['taskId'] ?? ''));
        if ($taskId !== '' && isset($deletedTaskIds[$taskId])) {
            unset($data['taskId']);
            $changed = true;
        }

        $output = is_array($data['output'] ?? null) ? $data['output'] : [];
        $outputTaskId = trim((string) ($output['taskId'] ?? ''));
        if ($outputTaskId !== '' && isset($deletedTaskIds[$outputTaskId])) {
            $data['output'] = null;
            $data['status'] = 'idle';
            unset($data['error']);
            $changed = true;
        }

        return $changed;
    }

    private function taskIds(array|string $payload): array
    {
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        if (!is_array($payload)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map(
            'intval',
            $payload
        ))));
    }

    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }
}
