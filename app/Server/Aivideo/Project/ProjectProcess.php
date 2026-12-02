<?php

namespace App\Server\Aivideo\Project;

use App\Common\StatusCode;
use Hyperf\DbConnection\Db;
use Hyperf\Di\Annotation\Inject;
use App\Server\Com\LogServer;
use App\Server\Aivideo\Project\ProjectServer;
use App\Server\Aivideo\Project\ProjectArtifactServer;

use App\Job\AiworkProjectJob;

use App\Model\Aivideo\AiworkTask;
use App\Model\Aivideo\AiworkProject;
use App\Model\Aivideo\AiworkAsset;
use App\Model\Aivideo\AiworkProjectEvent;
use App\Model\Aivideo\AiworkProjectDispatchTask;
use App\Model\Aivideo\AiworkProjectAgent;


class ProjectProcess
{
    #[Inject]
    protected ProjectServer $projectServer;

    #[Inject]
    protected ProjectArtifactServer $artifactServer;

    #[Inject]
    protected AiworkProjectJob $projectJob;

    /**
     * 批量处理待同步的媒体任务
     *
     * - 定时轮询（aiworkTaskId=0 且 projectId=0）：只捞超时未更新的 syncing，兜底过期任务
     * - 主动触发（指定 aiworkTaskId 或 projectId）：不限制时间，允许重新处理 syncing
     */
    public function pollMediaTasks(
        int $limit = 10,
        int $aiworkTaskId = 0,
        int $projectId = 0
    ): int {
        $staleSyncingAt = ($aiworkTaskId <= 0 && $projectId <= 0) ? date('Y-m-d H:i:s', time() - 10) : '';

        $tasks = $this->queryPendingMediaTasks($staleSyncingAt, $limit, $aiworkTaskId, $projectId);
        
        /*LogServer::write(json_encode([
            'event' => 'pollMediaTasks',
            'tasks' => $tasks,
            'aiworkTaskId' => $aiworkTaskId,
            'projectId' => $projectId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');*/

        $processed = 0;
        foreach ($tasks as $taskRow) {
            try{
                if ($this->processMediaTask((array)$taskRow, $staleSyncingAt)) {
                    $processed++;
                }
            }catch(\Throwable $e){
                LogServer::write(json_encode([
                    'event' => 'pollMediaTasks',
                    'error' => $e->getMessage(),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
                StatusCode::ERR('任务处理失败'.$e->getMessage());
            }
        }
        return $processed;
    }

    /**
     * 处理指定 aiworkTaskId 的待同步数据（主动触发，不限制时间）
     */
    public function processMediaTaskByAiworkTaskId(int $aiworkTaskId, int $limit = 10): int
    {
        if ($aiworkTaskId <= 0) {
            return 0;
        }
        return $this->pollMediaTasks($limit, $aiworkTaskId, 0);
    }

    /**
     * 处理指定 projectId 的待同步数据（主动触发，不限制时间）
     */
    public function processMediaTaskByProjectId(int $projectId, int $limit = 10): int
    {
        if ($projectId <= 0) {
            return 0;
        }
        return $this->pollMediaTasks($limit, 0, $projectId);
    }

    /**
     * 单表查询待同步的 dispatch_task，再批量补 aiwork_task 状态
     *
     * @param string $staleSyncingAt 仅定时轮询时使用；主动触发时传空字符串
     */
    protected function queryPendingMediaTasks(
        string $staleSyncingAt,
        int $limit = 10,
        int $aiworkTaskId = 0,
        int $projectId = 0
    ): array {

        // 1. 只查 dispatch_task 单表
        $dispatchQuery = AiworkProjectDispatchTask::query();

        if (!empty($staleSyncingAt)) {
            // 定时轮询兜底：waiting_media / running，或超时的 syncing
            $dispatchQuery->where(function ($query) use ($staleSyncingAt): void {
                $query->whereIn('status', ['waiting_media', 'running'])
                    ->orWhere(function ($query) use ($staleSyncingAt): void {
                        $query->where('status', 'syncing')
                            ->where('updated_at', '<=', $staleSyncingAt);
                    });
            });
        } else {
            // 主动触发：只排除已终态任务，syncing 也允许重新处理
            $dispatchQuery->whereIn('status', ['waiting_media', 'running', 'syncing']);
        }
        if ($aiworkTaskId > 0) {
            $dispatchQuery->where('aiwork_task_id', $aiworkTaskId);
        }
        if ($projectId > 0) {
            $dispatchQuery->where('project_id', $projectId);
        }

        $dispatchQuery->orderBy('id')->limit($limit);
        $dispatchTasks = $dispatchQuery->get()->toArray();

        /*LogServer::write(json_encode([
            'event' => 'queryPendingMediaTasks',
            'dispatchTasks' => $dispatchTasks,
            'aiworkTaskId' => $aiworkTaskId,
            'projectId' => $projectId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');*/

        if ($dispatchTasks === []) {
            return [];
        }

        // 2. 收集 aiwork_task_id，单表批量查 aiwork_task
        $aiworkTaskIds = array_values(array_unique(array_map(
            static fn($row): int => intval($row['aiwork_task_id']),
            $dispatchTasks
        )));

        $aiworkTasks = AiworkTask::whereIn('id', $aiworkTaskIds)
            ->whereIn('status', ['done', 'failed'])
            ->get()
            ->keyBy('id')
            ->toArray();

        if ($aiworkTasks === []) {
            return [];
        }

        // 3. 合并数据，过滤掉 aiwork_task 状态不满足的 dispatch_task
        $result = [];
        foreach ($dispatchTasks as $row) {
            $taskId = intval($row['aiwork_task_id']);
            if (!isset($aiworkTasks[$taskId])) {
                continue;
            }
            $aiworkTask = (array)$aiworkTasks[$taskId];
            $row = (array)$row;
            $row['aiwork_status'] = (string)($aiworkTask['status'] ?? '');
            $row['aiwork_error'] = $aiworkTask['error'] ?? null;
            $row['aiwork_finished_at'] = $aiworkTask['finished_at'] ?? null;
            $result[] = $row;
        }

        return $result;
    }

    /**
     * 处理单条媒体同步任务（原 foreach 循环体内的逻辑）
     *
     * @param array  $task           查询结果中的单行任务
     * @param string $staleSyncingAt 定时轮询的超时基准；主动触发时为空字符串
     * @return bool 是否成功抢占并进入处理流程
     */
    public function processMediaTask(array $task, string $staleSyncingAt): bool
    {
        $uniacid = intval($task['uniacid']);
        $projectId = intval($task['project_id']);
        $status = (string)($task['aiwork_status'] ?? '');
        $adjustment = $this->projectServer->adjustmentMetadata($task);
        $isAdjustment = $adjustment !== [];
        if (!in_array($status, ['done', 'failed'], true)) {
            StatusCode::ERR('任务状态不在可处理范围内');
        }

        $claimed = AiworkProjectDispatchTask::where('id', intval($task['id']))
            ->where(function ($query) use ($staleSyncingAt): void {
                $query->whereIn('status', ['waiting_media', 'running']);
                // 主动触发（staleSyncingAt 为空）时，允许抢占 syncing 任务
                if ($staleSyncingAt === '') {
                    $query->orWhere('status', 'syncing');
                } else {
                    $query->orWhere(function ($query) use ($staleSyncingAt): void {
                        $query->where('status', 'syncing')
                            ->where('updated_at', '<=', $staleSyncingAt);
                    });
                }
            })->update(['status' => 'syncing']);
        if ($claimed <= 0) {
            StatusCode::ERR('任务更新状态失败');
        }

        try {
            $agent = AiworkProjectAgent::where('id', intval($task['agent_id']))->first();
            if (empty($agent['id'])) {
                $this->projectServer->failMediaDispatchTask(
                    $uniacid,
                    $projectId,
                    $task,
                    '执行角色已停用'
                );
                StatusCode::ERR('执行角色已停用');
            }
            $agentRow = RoleCatalog::decorateAgent($agent->toArray());

            if ($status === 'failed') {
                $this->handleMediaTaskFailed($task, $uniacid, $projectId, $agentRow, $isAdjustment);
                StatusCode::ERR('Ai任务已失败');
            }

            $this->handleMediaTaskDone($task, $uniacid, $projectId, $agentRow, $isAdjustment, $adjustment);
            return true;
        } catch (\Throwable $e) {
            $message = mb_substr($e->getMessage(), 0, 500);
            AiworkProjectDispatchTask::where('id', intval($task['id']))
                ->where('status', 'syncing')
                ->update([
                    'status' => 'waiting_media',
                    'error' => $message,
                ]);
            LogServer::write(json_encode([
                'event' => 'project_media_sync_failed',
                'project_id' => $projectId,
                'dispatch_task_id' => intval($task['id']),
                'aiwork_task_id' => intval($task['aiwork_task_id']),
                'error' => $message,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
            StatusCode::ERR('任务处理失败'.$message);
        }
    }

    /**
     * 处理媒体任务失败
     */
    protected function handleMediaTaskFailed(
        array $task,
        int $uniacid,
        int $projectId,
        array $agentRow,
        bool $isAdjustment
    ): void {
        $error = mb_substr((string)($task['aiwork_error'] ?: '媒体生成失败'), 0, 500);
        AiworkProjectDispatchTask::where('id', intval($task['id']))->update([
            'status' => 'failed',
            'error' => $error,
            'finished_at' => date('Y-m-d H:i:s'),
        ]);
        if (!$isAdjustment) {
            AiworkProject::where('id', $projectId)->update([
                'status' => ProjectParams::STATUS_FAILED,
                'error' => $error,
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
        }
        if (intval($task['event_id']) > 0) {
            $event = AiworkProjectEvent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('id', intval($task['event_id']))
                ->first();
            $eventPayload = $event
                ? $this->projectServer->decodeObject($event['payload'] ?? '')
                : [];
            $this->projectServer->updateEvent($uniacid, $projectId, intval($task['event_id']), [
                'title' => $agentRow['name']
                    . ($isAdjustment ? '调整失败' : '生成失败'),
                'content' => $error,
                'status' => ProjectParams::EVENT_FAILED,
                'payload' => array_merge(
                    $eventPayload,
                    [
                        'phase' => $isAdjustment
                            ? 'adjustment_failed'
                            : 'failed',
                        'error' => $error,
                    ],
                    $isAdjustment
                        ? ['adjustment_status' => 'failed']
                        : []
                ),
            ]);
        }
        $this->projectServer->broadcastProjectUpdated(
            $uniacid,
            $this->projectServer->serializeProject($this->projectServer->findProject($uniacid, $projectId))
        );
    }

    /**
     * 处理媒体任务成功
     */
    protected function handleMediaTaskDone(
        array $task,
        int $uniacid,
        int $projectId,
        array $agentRow,
        bool $isAdjustment,
        array $adjustment
    ): void {
        $assets = AiworkAsset::where('uniacid', $uniacid)
            ->where('taskid', intval($task['aiwork_task_id']))
            ->where('status', 1)
            ->orderBy('id')
            ->get()
            ->toArray();

        if ($assets === []) {
            $this->handleMediaTaskNoAssets($task, $uniacid, $projectId, $agentRow, $isAdjustment);
            StatusCode::ERR('任务结果资产还未生成');
        }

        $resultArtifactId = 0;
        $sourcePrompt = $this->projectServer->executionSourcePrompt(
            intval($uniacid),
            $projectId,
            $task
        );
        $resultAssets = [];
        $resultAssetIds = [];
        $resultArtifactIds = [];
        foreach ($assets as $assetIndex => $asset) {
            $assetPayload = $this->projectServer->serializeGeneratedAssetPayload($uniacid, $asset);
            $artifact = $this->artifactServer->createRevision(
                $projectId,
                $uniacid,
                $agentRow,
                'generated_media',
                (string)($asset['name'] ?: ($agentRow['name'] . '生成产品')),
                $isAdjustment ? '调整任务已完成。' : '媒体生成任务已完成。',
                intval($task['event_id']),
                intval($task['id']),
                [
                    'task_type' => (string)($task['task_type'] ?? ''),
                    'aiwork_task_id' => intval($task['aiwork_task_id']),
                    'source_artifact_id' => intval($task['source_artifact_id'] ?? 0),
                    'source_item_index' => intval($task['source_item_index'] ?? 0),
                    'product_index' => intval($task['product_index'] ?? 0),
                    'asset' => $assetPayload,
                    'adjustment' => $isAdjustment,
                ],
                [intval($asset['id'])],
                'media'
            );
            if ($resultArtifactId === 0) {
                $resultArtifactId = intval($artifact['id']);
            }
            $resultAssets[] = $assetPayload;
            $resultAssetIds[] = intval($asset['id']);
            $resultArtifactIds[] = intval($artifact['id']);
            $payload = [
                'phase' => $isAdjustment ? 'adjustment_completed' : 'completed',
                'task_type' => (string)($task['task_type'] ?? ''),
                'dispatch_task_id' => intval($task['id']),
                'aiwork_task_id' => intval($task['aiwork_task_id']),
                'artifact_id' => intval($artifact['id']),
                'source_artifact_id' => intval($task['source_artifact_id'] ?? 0),
                'source_item_index' => intval($task['source_item_index'] ?? 0),
                'product_index' => intval($task['product_index'] ?? 0),
                'asset_ids' => [intval($asset['id'])],
                'assets' => [$assetPayload],
                'source_prompt' => $sourcePrompt,
            ];

            if (
                !$isAdjustment
                && $assetIndex === 0
                && intval($task['event_id']) > 0
            ) {
                $this->projectServer->updateEvent($uniacid, $projectId, intval($task['event_id']), [
                    'title' => $agentRow['name'] . '已生成产品',
                    'content' => "媒体生成任务已完成。",
                    'status' => ProjectParams::EVENT_DONE,
                    'payload' => $payload,
                ]);
            } elseif (!$isAdjustment) {
                $this->projectServer->appendEvent($uniacid, $projectId, [
                    'kind' => ProjectParams::EVENT_GENERATED_PRODUCT,
                    'role_id' => intval($agentRow['id']),
                    'role_key' => (string)$agentRow['role_key'],
                    'role_name' => (string)$agentRow['name'],
                    'title' => $agentRow['name'] . '已生成产品',
                    'content' => "媒体生成任务已完成。",
                    'status' => ProjectParams::EVENT_DONE,
                    'payload' => $payload,
                ]);
            }
        }

        if ($isAdjustment && intval($task['event_id']) > 0) {
            $event = AiworkProjectEvent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('id', intval($task['event_id']))
                ->first();
            $eventPayload = $event
                ? $this->projectServer->decodeObject($event['payload'] ?? '')
                : [];
            $this->projectServer->updateEvent($uniacid, $projectId, intval($task['event_id']), [
                'title' => $agentRow['name'] . '已完成调整',
                'content' => '已根据调整要求更新当前生成结果。',
                'status' => ProjectParams::EVENT_DONE,
                'payload' => array_merge($eventPayload, [
                    'phase' => 'adjustment_completed',
                    'adjustment_status' => 'completed',
                    'adjustment_completed_at' => date('Y-m-d H:i:s'),
                    'dispatch_task_id' => intval($task['id']),
                    'aiwork_task_id' => intval($task['aiwork_task_id']),
                    'artifact_id' => intval($resultArtifactIds[0] ?? 0),
                    'artifact_ids' => $resultArtifactIds,
                    'asset_ids' => $resultAssetIds,
                    'assets' => $resultAssets,
                    'effective_prompt' => (string)(
                        $adjustment['adjustment_prompt']
                        ?? $adjustment['instruction']
                        ?? ''
                    ),
                    'source_prompt' => $sourcePrompt,
                ]),
            ]);
        }

        $result = AiworkProjectDispatchTask::where('id', intval($task['id']))->update([
            'status' => 'done',
            'result_artifact_id' => $resultArtifactId,
            'finished_at' => date('Y-m-d H:i:s'),
        ]);
        LogServer::write(json_encode([
            'event' => 'handleMediaTaskDone',
            'result' => $result,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');


        $this->projectServer->broadcastProjectUpdated(
            $uniacid,
            $this->projectServer->serializeProject($this->projectServer->findProject($uniacid, $projectId))
        );
        if (!$isAdjustment) {
            $this->projectJob->runNext($uniacid, $projectId);
        }
    }

    /**
     * 处理媒体任务完成但无可用资产
     */
    protected function handleMediaTaskNoAssets(
        array $task,
        int $uniacid,
        int $projectId,
        array $agentRow,
        bool $isAdjustment
    ): void {
        $pendingAssetCount = AiworkAsset::where('uniacid', $uniacid)
            ->where('taskid', intval($task['aiwork_task_id']))
            ->where('status', '<>', 1)
            ->count();
        $finishedAt = strtotime((string)($task['aiwork_finished_at'] ?? ''));
        if (
            $pendingAssetCount > 0
            || ($finishedAt > 0 && time() - $finishedAt < 60)
        ) {
            if (intval($task['event_id']) > 0) {
                $event = AiworkProjectEvent::where('uniacid', $uniacid)
                    ->where('project_id', $projectId)
                    ->where('id', intval($task['event_id']))
                    ->first();
                $pendingPayload = array_merge(
                    $event ? $this->projectServer->decodeObject($event['payload'] ?? '') : [],
                    [
                        'phase' => $isAdjustment
                            ? 'adjustment_syncing'
                            : 'asset_syncing',
                        'task_type' => (string)($task['task_type'] ?? ''),
                        'dispatch_task_id' => intval($task['id']),
                        'aiwork_task_id' => intval($task['aiwork_task_id']),
                        'pending_asset_count' => $pendingAssetCount,
                    ],
                    $isAdjustment
                        ? ['adjustment_status' => 'syncing']
                        : []
                );
                $this->projectServer->updateEvent($uniacid, $projectId, intval($task['event_id']), [
                    'title' => $agentRow['name']
                        . ($isAdjustment ? '正在同步调整结果' : '已生成产品'),
                    'content' => $isAdjustment
                        ? 'AI 调整已完成，正在同步新的结果素材。'
                        : '媒体生成任务已完成，资产正在转存。',
                    'status' => ProjectParams::EVENT_DONE,
                    'payload' => $pendingPayload,
                ]);
            }
            AiworkProjectDispatchTask::where('id', intval($task['id']))
                ->where('status', 'syncing')
                ->update(['status' => 'syncing']);
            return;
        }

        $message = '媒体任务已完成，但没有返回可用资产';
        AiworkProjectDispatchTask::where('id', intval($task['id']))->update([
            'status' => 'failed',
            'error' => $message,
            'finished_at' => date('Y-m-d H:i:s'),
        ]);
        if (!$isAdjustment) {
            AiworkProject::where('id', $projectId)->update([
                'status' => ProjectParams::STATUS_FAILED,
                'error' => $message,
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
        }
        if (intval($task['event_id']) > 0) {
            $event = AiworkProjectEvent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('id', intval($task['event_id']))
                ->first();
            $this->projectServer->updateEvent($uniacid, $projectId, intval($task['event_id']), [
                'title' => $agentRow['name']
                    . ($isAdjustment ? '调整未返回结果' : '未返回产品'),
                'content' => $message,
                'status' => ProjectParams::EVENT_FAILED,
                'payload' => array_merge(
                    $event ? $this->projectServer->decodeObject($event['payload'] ?? '') : [],
                    [
                        'phase' => $isAdjustment
                            ? 'adjustment_failed'
                            : 'failed',
                        'error' => $message,
                    ],
                    $isAdjustment
                        ? ['adjustment_status' => 'failed']
                        : []
                ),
            ]);
        }
        $this->projectServer->broadcastProjectUpdated(
            $uniacid,
            $this->projectServer->serializeProject($this->projectServer->findProject($uniacid, $projectId))
        );
    }
}