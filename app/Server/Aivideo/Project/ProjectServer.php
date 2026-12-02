<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

use Psr\Container\ContainerInterface;
use App\Common\StatusCode;
use App\Job\AiworkProjectJob;
use App\Job\AiworkProjectExecutionJob;
use App\Model\Aivideo\AiworkAsset;
use App\Model\Aivideo\AiworkChat;
use App\Model\Aivideo\AiworkProject;
use App\Model\Aivideo\AiworkProjectAgent;
use App\Model\Aivideo\AiworkProjectArtifact;
use App\Model\Aivideo\AiworkProjectDispatchRequest;
use App\Model\Aivideo\AiworkProjectDispatchTask;
use App\Model\Aivideo\AiworkProjectEvent;
use App\Model\Aivideo\AiworkProjectGenerationApproval;
use App\Model\Aivideo\AiworkProjectQualityState;
use App\Model\Site\AppsAccount;

use App\Server\Aivideo\ModalServer;
use App\Server\Aivideo\ChatServer;
use App\Server\Aivideo\VideoParams;
use App\Server\Aivideo\WorkspaceServer;
use App\Server\Com\LogServer;
use App\Server\Com\WsServer;
use Hyperf\Coroutine\Parallel;
use Hyperf\DbConnection\Db;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Redis\Redis;

use App\Common\Util;
use App\Server\Aivideo\ImageStyleServer;

final class ProjectServer
{
    private const CREATIVE_PREFLIGHT_RETRY_MARKER = '【生成前校验重试】';

    #[Inject]
    protected WorkspaceServer $workspaceServer;

    #[Inject]
    protected ChatServer $chatServer;

    #[Inject]
    protected ModalServer $modalServer;

    #[Inject]
    protected WsServer $wsServer;

    #[Inject]
    protected AiworkProjectJob $projectJob;

    #[Inject]
    protected AiworkProjectExecutionJob $projectExecutionJob;

    #[Inject]
    protected ProjectArtifactServer $artifactServer;

    #[Inject]
    protected ProjectExecutionPlanServer $executionPlanServer;

    #[Inject]
    protected AgentTaskExecutor $agentTaskExecutor;

    #[Inject]
    protected ImageStyleServer $imageStyleServer;

    #[Inject]
    protected Redis $redis;

    #[Inject]
    protected Util $util;

    #[Inject]
    protected ContainerInterface $container;


    public function bootstrap(int|string $uniacid): array
    {
        $workspaces = $this->workspaceServer->list($uniacid, [
            'status' => WorkspaceServer::STATUS_ENABLED,
            'pagenum' => 1,
            'pagesize' => 100,
        ]);
        $imageStyleConfig = $this->imageStyleServer->publicConfig();

        return [
            'schema_version' => ProjectParams::SCHEMA_VERSION,
            'workspaces' => $workspaces['list'] ?? [],
            'model_options' => [
                VideoParams::PRODUCT_TYPE_CHAT => $this->modelOptions($uniacid,VideoParams::PRODUCT_TYPE_CHAT),
                VideoParams::PRODUCT_TYPE_IMAGE => $this->modelOptions($uniacid,VideoParams::PRODUCT_TYPE_IMAGE),
                VideoParams::PRODUCT_TYPE_VIDEO => $this->modelOptions($uniacid,VideoParams::PRODUCT_TYPE_VIDEO),
                VideoParams::PRODUCT_TYPE_AUDIO => $this->modelOptions($uniacid,VideoParams::PRODUCT_TYPE_AUDIO),
                VideoParams::PRODUCT_TYPE_SPEECH => $this->modelOptions($uniacid,VideoParams::PRODUCT_TYPE_SPEECH),
            ],
            'default_agents' => ProjectParams::defaultAgents(),
            'role_catalog' => array_values(RoleCatalog::definitions()),
            'project_modes' => array_values(ProjectModeCatalog::definitions()),
            'allowed_tools' => ProjectParams::ALLOWED_TOOLS,
            'role_types' => ProjectParams::ROLE_TYPES,
            'style_groups' => $imageStyleConfig['style_groups'],
            'default_style' => $imageStyleConfig['default_style'],
            'aspect_ratios' => ProjectParams::ASPECT_RATIOS,
            'status_options' => [
                ProjectParams::STATUS_DRAFT,
                ProjectParams::STATUS_RUNNING,
                ProjectParams::STATUS_WAITING_APPROVAL,
                ProjectParams::STATUS_PAUSED,
                ProjectParams::STATUS_COMPLETED,
                ProjectParams::STATUS_FAILED,
                ProjectParams::STATUS_STOPPED,
            ],
        ];
    }


    public function list(int|string $uniacid, array $data = []): array
    {
        $query = AiworkProject::where('uniacid', intval($uniacid));
        $workspaceId = intval($data['workspace_id'] ?? 0);
        if ($workspaceId > 0) {
            $query->where('workspace_id', $workspaceId);
        }
        $status = trim((string)($data['status'] ?? ''));
        if ($status !== '') {
            $query->where('status', $status);
        }
        $keyword = trim((string)($data['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where('name', 'like', '%' . $keyword . '%');
        }

        $pagenum = max(1, intval($data['pagenum'] ?? 1));
        $pagesize = min(50, max(1, intval($data['pagesize'] ?? 20)));
        $result = $query->orderByDesc('id')
            ->paginate($pagesize, ['*'], 'page', $pagenum)
            ->toArray();

        return [
            'list' => array_map(
                fn(array $row): array => $this->serializeProject($row),
                $result['data'] ?? []
            ),
            'total' => intval($result['total'] ?? 0),
        ];
    }


    public function create(int|string $uniacid, int|string $adminid, mixed $payload): array
    {
        $params = ProjectParams::normalizeProject($payload);
        $this->workspaceServer->get($uniacid, $params['workspace_id']);
        $this->validateGenerationModels(
            $uniacid,
            $params['project_mode'],
            $params['generation_models']
        );

        $projectId = Db::transaction(function () use ($uniacid, $adminid, $params): int {
            $id = AiworkProject::insertGetId([
                'schema_version' => ProjectParams::SCHEMA_VERSION,
                'uniacid' => intval($uniacid),
                'adminid' => intval($adminid),
                'workspace_id' => intval($params['workspace_id']),
                'project_mode' => (string)$params['project_mode'],
                'name' => $params['name'],
                'brief' => $this->encode($params['brief']),
                'output_spec' => $this->encode($params['output']),
                'run_policy' => $this->encode($params['run_policy']),
                'approval_config' => $this->encode($params['approval']),
                'generation_models' => $this->encode($params['generation_models']),
                'status' => ProjectParams::STATUS_DRAFT,
                'progress' => 0,
                'current_role_sort' => 0,
                'requirements_ready' => 0,
                'event_seq' => 0,
                'total_tokens' => 0,
                'spent_yuan' => 0,
                'dynamic_scheduling' => 1,
            ]);
            if (intval($id) <= 0) {
                StatusCode::ERR('创建项目组失败');
            }

            $chatId = $this->chatServer->createChat(
                $uniacid,
                $adminid,
                $params['workspace_id'],
                VideoParams::PRODUCT_TYPE_PROJECT,
                (string)$params['name']
            );
            AiworkProject::where('id', intval($id))->update([
                'chat_id' => intval($chatId),
            ]);

            $roles = ProjectModeCatalog::definitions()[$params['project_mode']]['roles'];
            $this->replaceAgents(intval($id), intval($uniacid), $roles,$params['generation_models']['chat']);
            return intval($id);
        });

        $this->appendEvent(intval($uniacid), $projectId, [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'title' => '项目组已创建',
            'content' => '项目等待启动。发送消息或点击开始后，各角色会按项目组配置依次执行。',
            'status' => ProjectParams::EVENT_DONE,
        ]);

        return $this->info($uniacid, $projectId);
    }

    /**
     * 获取项目固定对话；旧项目首次执行时自动创建并回填。
     */
    public function ensureProjectChat(int|string $uniacid, int|string $projectId): int
    {
        $project = $this->findProject($uniacid, $projectId);
        $chatId = intval($project['chat_id'] ?? 0);
        if ($chatId > 0) {
            $exists = AiworkChat::where('uniacid', intval($uniacid))
                ->where('id', $chatId)
                ->exists();
            if ($exists) {
                return $chatId;
            }
        }

        $lockKey = 'aiwork:project:chat:' . intval($projectId);
        $lockToken = bin2hex(random_bytes(12));
        $locked = $this->redis->set($lockKey, $lockToken, ['NX', 'EX' => 30]);
        if (!$locked) {
            for ($attempt = 0; $attempt < 20; $attempt++) {
                usleep(100000);
                $project = $this->findProject($uniacid, $projectId);
                $chatId = intval($project['chat_id'] ?? 0);
                if ($chatId > 0) {
                    return $chatId;
                }
            }
            StatusCode::ERR('项目对话正在初始化，请稍后重试');
        }

        try {
            return Db::transaction(function () use ($uniacid, $projectId): int {
                $project = AiworkProject::where('uniacid', intval($uniacid))
                    ->where('id', intval($projectId))
                    ->lockForUpdate()
                    ->first();
                if (empty($project['id'])) {
                    StatusCode::ERR('项目组不存在');
                }
                $chatId = intval($project['chat_id'] ?? 0);
                if ($chatId > 0) {
                    $exists = AiworkChat::where('uniacid', intval($uniacid))
                        ->where('id', $chatId)
                        ->exists();
                    if ($exists) {
                        return $chatId;
                    }
                }
                $chatId = $this->chatServer->createChat(
                    $uniacid,
                    intval($project['adminid'] ?? 0),
                    intval($project['workspace_id'] ?? 0),
                    VideoParams::PRODUCT_TYPE_PROJECT,
                    (string)($project['name'] ?? 'AI 项目组')
                );
                AiworkProject::where('id', intval($projectId))->update([
                    'chat_id' => intval($chatId),
                ]);
                return intval($chatId);
            }, 3);
        } finally {
            if (hash_equals((string)$this->redis->get($lockKey), $lockToken)) {
                $this->redis->del($lockKey);
            }
        }
    }


    public function info(
        int|string $uniacid,
        int|string $id,
        bool $includeSystem = false
    ): array
    {
        $this->migrateLegacyQualityState(intval($id));
        $project = $this->findProject($uniacid, $id);
        $this->reconcileFinishedMediaEvents(intval($uniacid), intval($id));
        $agents = array_map(
            fn(array $agent): array => $this->enrichAgent($agent),
            $this->getAgents(intval($uniacid), intval($id))
        );
        $workspace = $this->workspaceServer->get($uniacid, intval($project['workspace_id']));
        $eventQuery = AiworkProjectEvent::where('uniacid', intval($uniacid))
            ->where('project_id', intval($id));
        if (!$includeSystem) {
            $eventQuery->where('kind', '!=', ProjectParams::EVENT_SYSTEM);
        }
        $events = $eventQuery
            ->orderByDesc('seq')
            ->limit(100)
            ->get()
            ->toArray();
        $events = array_reverse(array_map(
            fn(array $event): array => $this->serializeEvent($event),
            $events
        ));
        $events = array_map(
            fn(array $event): array => $this->hydrateEventAssets($event),
            $events
        );

        return [
            'schema_version' => ProjectParams::SCHEMA_VERSION,
            'project' => array_merge($this->serializeProject($project), [
                'workspace_name' => (string)($workspace['name'] ?? ''),
            ]),
            'agents' => $agents,
            'events' => $events,
            'artifacts' => $this->artifactServer->latest(intval($id)),
        ];
    }

    /**
     * 更新项目数据
     */
    public function save(int|string $uniacid, int|string $adminid, array $data): array
    {
        $id = intval($data['id'] ?? 0);
        $this->migrateLegacyQualityState($id);
        $project = $this->findProject($uniacid, $id);

        $current = $this->serializeProject($project);
        $currentAgents = $this->getAgents(intval($uniacid), $id);
        $incoming = ProjectParams::decodeObject($data['info'] ?? $data, '项目参数');
        $candidate = array_merge($current, $incoming);
        foreach (['brief', 'output', 'run_policy', 'approval'] as $field) {
            if (isset($incoming[$field]) && is_array($incoming[$field])) {
                $candidate[$field] = array_replace(
                    is_array($current[$field] ?? null) ? $current[$field] : [],
                    $incoming[$field]
                );
            }
        }
        $candidate['agents'] = array_key_exists('agents', $incoming)
            ? $incoming['agents']
            : $currentAgents;
        unset($candidate['id'], $candidate['workspace_name']);
        $params = ProjectParams::normalizeProject($candidate);
        $this->workspaceServer->get($uniacid, $params['workspace_id']);
        $this->validateGenerationModels(
            $uniacid,
            $params['project_mode'],
            $params['generation_models']
        );

        Db::transaction(function () use ($uniacid, $id, $params): void {
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', $id)
                ->update([
                    'workspace_id' => $params['workspace_id'],
                    'project_mode' => (string)$params['project_mode'],
                    'name' => $params['name'],
                    'brief' => $this->encode($params['brief']),
                    'output_spec' => $this->encode($params['output']),
                    'run_policy' => $this->encode($params['run_policy']),
                    'approval_config' => $this->encode($params['approval']),
                    'generation_models' => $this->encode($params['generation_models']),
                ]);
        });

        $updated = $this->info($uniacid, $id);
        $this->broadcastProjectUpdated($uniacid, $updated['project']);
        return $updated;
    }

    
    /**
     * 启动项目
     */
    public function start(int|string $uniacid, int|string $id): array
    {
        $project = $this->findProject($uniacid, $id);
        if (in_array((string)$project['status'], [
            ProjectParams::STATUS_RUNNING,
            ProjectParams::STATUS_COMPLETED,
        ], true)) {
            StatusCode::ERR('项目当前状态不能启动');
        }
        $this->clearProjectRuntimeLocks(intval($id));

        $agents = $this->getAgents(intval($uniacid), intval($id));
        ProjectParams::validateForAgents($agents,intval($project['dynamic_scheduling'] ?? 0) === 1);

        $resume = (string)$project['status'] === ProjectParams::STATUS_PAUSED;
        $retry = in_array((string)$project['status'], [
            ProjectParams::STATUS_FAILED,
            ProjectParams::STATUS_STOPPED,
        ], true);

        // 回退到上次停止的前一个角色
        $restartSort = intval($project['current_role_sort']);
        if ($retry) {
            foreach ($agents as $agent) {
                if (intval($agent['sort']) >= intval($project['current_role_sort'])) {
                    break;
                }
                $restartSort = intval($agent['sort']);
            }
        }

        AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->update([
                'status' => ProjectParams::STATUS_RUNNING,
                'progress' => ($resume || $retry) ? intval($project['progress']) : 0,
                'current_role_sort' => ($resume || $retry) ? $restartSort : 0,
                'final_review_done' => 0,
                'error' => '',
                'started_at' => $project['started_at'] ?: date('Y-m-d H:i:s'),
                'finished_at' => null,
            ]);
        if ($retry) {
            AiworkProjectDispatchTask::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('status', 'failed')
                ->update([
                    'status' => 'queued',
                    'error' => '',
                    'aiwork_task_id' => 0,
                    'event_id' => 0,
                    'finished_at' => null,
                ]);
        }

        $this->appendEvent(intval($uniacid), intval($id), [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'title' => '项目组开始运行',
            'content' => '各角色开始按照当前项目模式协作。',
            'status' => ProjectParams::EVENT_DONE,
        ]);
        $this->projectJob->runNext(intval($uniacid), intval($id));
        return $this->info($uniacid, $id);
    }

    
    private function clearProjectRuntimeLocks(int $projectId): void
    {
        $lockKeys = [
            'aiwork:project:run:' . $projectId,
            'aiwork:project:chat:' . $projectId,
        ];
        $cleared = [];
        foreach ($lockKeys as $lockKey) {
            if ($this->redis->exists($lockKey)) {
                $cleared[] = $lockKey;
            }
            $this->redis->del($lockKey);
        }
        if ($cleared !== []) {
            LogServer::write(json_encode([
                'event' => 'project_restart_locks_cleared',
                'project_id' => $projectId,
                'lock_keys' => $cleared,
                'pid' => getmypid(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }
    }


    /**
     * 暂停
     */
    public function pause(int|string $uniacid, int|string $id): array
    {
        $project = $this->findProject($uniacid, $id);
        if ((string)$project['status'] !== ProjectParams::STATUS_RUNNING) {
            StatusCode::ERR('只有运行中的项目可以暂停');
        }
        AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->update(['status' => ProjectParams::STATUS_PAUSED]);

        $this->appendEvent(intval($uniacid), intval($id), [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'title' => '项目已暂停',
            'content' => '当前角色步骤结束后不会继续调度。',
            'status' => ProjectParams::EVENT_DONE,
        ]);
        return $this->info($uniacid, $id);
    }

    public function retryEvent(int|string $uniacid, int|string $id, int $eventId): array
    {
        $this->findProject($uniacid, $id);
        $event = AiworkProjectEvent::where('uniacid', intval($uniacid))
            ->where('project_id', intval($id))
            ->where('id', $eventId)
            ->first();
        if (empty($event['id'])) {
            StatusCode::ERR('需要重试的节点不存在');
        }
        if ((string)$event['status'] !== ProjectParams::EVENT_FAILED) {
            StatusCode::ERR('只有失败节点可以重新执行');
        }
        $task = AiworkProjectDispatchTask::where('uniacid', intval($uniacid))
            ->where('project_id', intval($id))
            ->where('event_id', $eventId)
            ->orderByDesc('id')
            ->first();
        $taskRow = $task ? $task->toArray() : [];
        if ($taskRow === []) {
            $agent = null;
            $roleId = intval($event['role_id'] ?? 0);
            if ($roleId > 0) {
                $agent = AiworkProjectAgent::where('uniacid', intval($uniacid))
                    ->where('project_id', intval($id))
                    ->where('id', $roleId)
                    ->where('status', 0)
                    ->first();
            }
            $roleKey = (string)($event['role_key'] ?? '');
            if (empty($agent['id']) && $roleKey !== '') {
                $agent = AiworkProjectAgent::where('uniacid', intval($uniacid))
                    ->where('project_id', intval($id))
                    ->where('role_key', $roleKey)
                    ->where('status', 0)
                    ->first();
            }
            if (empty($agent['id'])) {
                $agent = AiworkProjectAgent::where('uniacid', intval($uniacid))
                    ->where('project_id', intval($id))
                    ->where('role_type', RoleCatalog::PROJECT_MANAGER)
                    ->where('status', 0)
                    ->first();
            }
            if (empty($agent['id'])) {
                StatusCode::ERR('失败节点对应角色已停用，无法重新执行');
            }
            $agentRow = RoleCatalog::decorateAgent($agent->toArray());
            $taskRow = $this->createDispatchTask(
                intval($uniacid),
                intval($id),
                0,
                $agentRow,
                "重试失败节点《" . (string)($event['title'] ?? '项目节点') . "》。\n"
                    . '原节点内容：' . mb_substr((string)($event['content'] ?? ''), 0, 4000),
                $eventId,
                AgentTaskCatalog::roleSort((string)$agentRow['role_type']) * 100
            );
        }
        AiworkProjectDispatchTask::where('id', intval($taskRow['id']))->update([
            'status' => 'queued',
            'error' => '',
            'aiwork_task_id' => 0,
            'result_artifact_id' => 0,
            'finished_at' => null,
        ]);
        $payload = $this->decodeObject($event['payload'] ?? '');
        $payload['phase'] = 'retry_requested';
        $payload['retried_at'] = date('Y-m-d H:i:s');
        $payload['previous_error'] = (string)($payload['error'] ?? '');
        unset($payload['error'], $payload['failed_at']);
        $this->updateEvent(intval($uniacid), intval($id), $eventId, [
            'title' => (string)$event['role_name'] . '已提交重试',
            'content' => '失败节点已重新加入项目任务队列，新的执行节点将在队列中生成。',
            'status' => ProjectParams::EVENT_DONE,
            'payload' => $payload,
        ]);
        AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->update([
                'status' => ProjectParams::STATUS_RUNNING,
                'next_role_id' => 0,
                'final_review_done' => 0,
                'error' => '',
                'finished_at' => null,
            ]);
        $this->broadcastProjectUpdated(
            $uniacid,
            $this->serializeProject($this->findProject($uniacid, $id))
        );
        $this->projectJob->runNext(intval($uniacid), intval($id));
        return [
            'project' => $this->serializeProject($this->findProject($uniacid, $id)),
            'event_id' => $eventId,
            'dispatch_task_id' => intval($taskRow['id']),
        ];
    }


    /**
     * 基于已完成的结果节点创建定向调整任务。
     * 调整任务复用原生成参数和当前结果素材，完成后回写同一个节点。
     */
    public function adjustGeneratedResult(
        int|string $uniacid,
        int|string $id,
        int $eventId,
        string $instruction,
        string $formJson = '{}'
    ): array {
        $project = $this->findProject($uniacid, $id);
        $instruction = trim($instruction);
        if ($instruction === '') {
            StatusCode::ERR('请输入调整要求');
        }
        if (mb_strlen($instruction) > 2000) {
            StatusCode::ERR('调整要求不能超过 2000 个字符');
        }
        $formParams = $this->decodeObject($formJson);

        $lockKey = 'aiwork:project:adjust:' . intval($id) . ':' . $eventId;
        $lockToken = bin2hex(random_bytes(12));
        if (!$this->redis->set($lockKey, $lockToken, ['NX', 'EX' => 60])) {
            StatusCode::ERR('该节点正在处理，请稍后再试');
        }

        try {
            $eventModel = AiworkProjectEvent::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('id', $eventId)
                ->first();
            if (empty($eventModel['id'])) {
                StatusCode::ERR('需要调整的结果节点不存在');
            }
            $event = $eventModel->toArray();
            if ((string)$event['kind'] !== ProjectParams::EVENT_GENERATED_PRODUCT) {
                StatusCode::ERR('只有生成结果节点可以调整');
            }
            if ((string)$event['status'] !== ProjectParams::EVENT_DONE) {
                StatusCode::ERR('该结果节点当前不能调整');
            }
            $payload = $this->decodeObject($event['payload'] ?? '');
            $activeTask = AiworkProjectDispatchTask::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('event_id', $eventId)
                ->whereIn('status', [
                    ProjectParams::DISPATCH_TASK_QUEUED,
                    ProjectParams::DISPATCH_TASK_DISPATCHING,
                    ProjectParams::DISPATCH_TASK_RUNNING,
                    ProjectParams::DISPATCH_TASK_WAITING_MEDIA,
                    ProjectParams::DISPATCH_TASK_SYNCING,
                ])
                ->first();
            if (!empty($activeTask['id'])) {
                StatusCode::ERR('该节点正在处理，请等待完成后再调整');
            }

            // 优先复用最近一次成功结果的任务参数，连续调整时仍保持当前参数上下文。
            $sourceDispatchTaskId = intval($payload['dispatch_task_id'] ?? 0);
            $sourceTask = $sourceDispatchTaskId > 0
                ? AiworkProjectDispatchTask::where('uniacid', intval($uniacid))
                    ->where('project_id', intval($id))
                    ->where('id', $sourceDispatchTaskId)
                    ->where('task_mode', AgentTaskCatalog::MODE_EXECUTE)
                    ->where('status', ProjectParams::DISPATCH_TASK_DONE)
                    ->first()
                : null;
            if (empty($sourceTask['id'])) {
                $sourceTask = AiworkProjectDispatchTask::where('uniacid', intval($uniacid))
                    ->where('project_id', intval($id))
                    ->where('event_id', $eventId)
                    ->where('task_mode', AgentTaskCatalog::MODE_EXECUTE)
                    ->where('status', ProjectParams::DISPATCH_TASK_DONE)
                    ->orderByDesc('id')
                    ->first();
            }
            if (empty($sourceTask['id'])) {
                StatusCode::ERR('该节点没有可复用的生成任务参数');
            }
            $sourceTask = $sourceTask->toArray();
            $taskType = (string)($sourceTask['task_type'] ?? '');
            AgentTaskCatalog::validateTaskType($taskType);
            $sourceArtifactId = intval($sourceTask['source_artifact_id'] ?? 0);
            if ($sourceArtifactId <= 0) {
                StatusCode::ERR('该节点缺少原始生成参数');
            }
            $artifact = AiworkProjectArtifact::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('id', $sourceArtifactId)
                ->first();
            if (empty($artifact['id'])) {
                StatusCode::ERR('原始生成参数产物不存在');
            }
            $plan = $this->decodeObject($artifact['content_json'] ?? '');
            $items = is_array($plan['items'] ?? null) ? $plan['items'] : [];
            $item = $items[intval($sourceTask['source_item_index'] ?? 0)] ?? null;
            $sourceParams = is_array($item['execution_params'] ?? null) ? $item['execution_params'] : [];

            $agent = AiworkProjectAgent::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('id', intval($sourceTask['agent_id'] ?? 0))
                ->first();
            if (empty($agent['id'])) {
                StatusCode::ERR('负责该结果的执行角色已停用');
            }

            // 原始 prompt 必须来自最初执行计划，不能读取上一次生成的 effective_prompt，
            // 否则连续调整会把历史调整说明再次拼进创作内容。
            $originalPrompt = trim((string)(
                $sourceParams['prompt']
                ?? $payload['original_prompt']
                ?? $payload['source_prompt']
                ?? ''
            ));
            $originalContent = trim((string)(
                $payload['original_content']
                ?? $payload['source_content']
                ?? $event['content']
                ?? ''
            ));
            
            $sourceAssets = $this->generatedResultAssets(
                $uniacid,
                $payload,
                intval($sourceTask['aiwork_task_id'] ?? 0)
            );
            $adjustmentPrompt = $this->buildGeneratedAdjustmentPrompt(
                $instruction,
                $originalPrompt,
                $originalContent,
                $sourceAssets
            );
            
            $adjustmentMeta = [
                'type' => 'generated_result_adjustment',
                'source_event_id' => $eventId,
                'instruction' => $instruction,
                'adjustment_prompt' => $adjustmentPrompt,
                'source_prompt' => $originalPrompt,
                'source_content' => $originalContent,
                'source_assets' => $sourceAssets,
                'form_params' => $formParams,
            ];

            $dispatchTaskId = AiworkProjectDispatchTask::insertGetId([
                'project_id' => intval($id),
                'uniacid' => intval($uniacid),
                'dispatch_request_id' => 0,
                'agent_id' => intval($agent['id']),
                'event_id' => $eventId,
                'role_key' => (string)$agent['role_key'],
                'objective' => '调整生成结果：' . mb_substr($instruction, 0, 300),
                'depends_on' => $this->encode($adjustmentMeta),
                'sort' => min(65000, intval($sourceTask['sort'] ?? 0) + 1),
                'status' => ProjectParams::DISPATCH_TASK_DISPATCHING,
                'task_mode' => AgentTaskCatalog::MODE_EXECUTE,
                'task_type' => $taskType,
                'source_artifact_id' => $sourceArtifactId,
                'source_item_index' => intval($sourceTask['source_item_index'] ?? 0),
                'product_index' => intval($sourceTask['product_index'] ?? 0),
                'requires_paid_generation' => 1,
                'estimated_yuan' => 0,
            ]);

            $adjustmentPayload = array_merge($payload, [
                'phase' => 'adjustment_dispatching',
                'adjustment_status' => 'running',
                'adjustment_instruction' => $instruction,
                'adjustment_prompt' => $adjustmentPrompt,
                'adjustment_dispatch_task_id' => intval($dispatchTaskId),
                'adjustment_started_at' => date('Y-m-d H:i:s'),
                'original_prompt' => $originalPrompt,
                'source_prompt' => $originalPrompt,
                'original_content' => $originalContent,
                'source_content' => $originalContent,
                'effective_prompt' => $adjustmentPrompt,
                'previous_assets' => $sourceAssets,
            ]);
            $updatedEvent = $this->updateEvent(intval($uniacid), intval($id), $eventId, [
                'title' => (string)$event['role_name'] . '正在调整生成结果',
                'content' => '正在根据调整要求重做当前结果。',
                'status' => ProjectParams::EVENT_RUNNING,
                'payload' => $adjustmentPayload,
            ]);
            $project = $this->findProject($uniacid, $id);
            $this->broadcastProjectUpdated(
                $uniacid,
                $this->serializeProject($project)
            );

            try {
                $this->projectExecutionJob->execute(
                    intval($uniacid),
                    intval($id),
                    intval($dispatchTaskId)
                );
            } catch (\Throwable $e) {
                $this->failMediaDispatchTaskById(
                    intval($uniacid),
                    intval($id),
                    intval($dispatchTaskId),
                    '调整任务提交失败：' . mb_substr($e->getMessage(), 0, 400)
                );
                throw $e;
            }

            return [
                'project' => $this->serializeProject($project),
                'event' => $updatedEvent,
                'dispatch_task_id' => intval($dispatchTaskId),
            ];
        } finally {
            if (hash_equals((string)$this->redis->get($lockKey), $lockToken)) {
                $this->redis->del($lockKey);
            }
        }
    }

    /**
     * 发消息给项目组
     */
    public function message(int|string $uniacid, int|string $adminid, array $data): array
    {
        $id = intval($data['id'] ?? 0);
        $content = mb_substr(trim((string)($data['content'] ?? '')), 0, 4000);
        if ($content === '') {
            StatusCode::ERR('请输入项目消息');
        }

        $project = $this->findProject($uniacid, $id);
        $mentionId = intval($data['mention_role_id'] ?? 0);
        $mention = null;
        if ($mentionId > 0) {
            $mention = AiworkProjectAgent::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('id', $mentionId)
                ->first();
            if (empty($mention['id'])) {
                StatusCode::ERR('指定角色不存在');
            }
            $mention = $mention->toArray();
        }

        $event = $this->appendEvent(intval($uniacid), intval($id), [
            'kind' => ProjectParams::EVENT_USER_MESSAGE,
            'role_id' => intval($mention['id'] ?? 0),
            'role_key' => (string)($mention['role_key'] ?? ''),
            'role_name' => $mention ? '你 @' . $mention['name'] : '你',
            'title' => $mention ? '发送给 ' . $mention['name'] : '项目消息',
            'content' => $content,
            'status' => ProjectParams::EVENT_DONE,
            'payload' => [
                'admin_id' => intval($adminid),
                'mention_role_id' => intval($mention['id'] ?? 0),
                'assets' => $this->normalizeMessageAssets($data['assets'] ?? []),
            ],
        ]);

        $dispatcher = $this->findEnabledAgent(intval($uniacid), intval($id), RoleCatalog::DISPATCHER);
        $dynamic = intval($project['dynamic_scheduling'] ?? 0) === 1 && !empty($dispatcher['id']);
        $manager = $this->findEnabledAgent(
            intval($uniacid),
            intval($id),
            RoleCatalog::PROJECT_MANAGER
        );
        $managerGate = $dynamic
            && intval($project['requirements_ready'] ?? 0) !== 1
            && !empty($manager['id']);
        $targetRole = $mention;
        if ($dynamic && empty($targetRole['id'])) {
            if ($managerGate) {
                $targetRole = $manager;
                AiworkProject::where('uniacid', intval($uniacid))
                    ->where('id', intval($id))
                    ->update([
                        'next_role_id' => intval($manager['id']),
                    ]);
            } else {
                $requestId = AiworkProjectDispatchRequest::insertGetId([
                    'project_id' => intval($id),
                    'uniacid' => intval($uniacid),
                    'source_event_id' => intval($event['id']),
                    'dispatcher_agent_id' => intval($dispatcher['id']),
                    'intent' => '',
                    'summary' => '',
                    'status' => 'queued',
                    'plan_json' => null,
                ]);
                $targetRole = $dispatcher;
                AiworkProject::where('uniacid', intval($uniacid))
                    ->where('id', intval($id))
                    ->update([
                        'next_role_id' => intval($dispatcher['id']),
                    ]);
                $event['payload']['dispatch_request_id'] = intval($requestId);
            }
        } elseif (
            $dynamic
            && !empty($targetRole['id'])
            && AgentTaskCatalog::isExecutionOnlyRole((string)($targetRole['role_type'] ?? ''))
        ) {
            $tasks = $this->materializeLatestExecutionPlan(
                intval($uniacid),
                intval($id),
                (string)$targetRole['role_type']
            );
            if ($tasks === []) {
                StatusCode::ERR('尚无可执行的媒体参数，请先让规划角色生成执行计划');
            }
            $targetRole = [];
        } elseif ($dynamic && !empty($targetRole['id'])) {
            $task = $this->createDispatchTask(
                intval($uniacid),
                intval($id),
                0,
                $targetRole,
                '根据用户显式指定修改：' . $content,
                intval($event['id']),
                10
            );
            $targetRole = [];
        }

        $reopen = in_array((string)$project['status'], [
            ProjectParams::STATUS_COMPLETED,
            ProjectParams::STATUS_STOPPED,
            ProjectParams::STATUS_FAILED,
        ], true);
        if (
            (string)$project['status'] === ProjectParams::STATUS_DRAFT
            && ProjectParams::toBoolCompat($data['start'] ?? false)
        ) {
            $this->start($uniacid, $id);
            if (!empty($targetRole['id'])) {
                AiworkProject::where('id', intval($id))->update([
                    'next_role_id' => intval($targetRole['id']),
                ]);
            }
        } elseif ($reopen) {
            $reopenSort = 0;
            if ($dynamic) {
                $manager = $this->findEnabledAgent(
                    intval($uniacid),
                    intval($id),
                    RoleCatalog::PROJECT_MANAGER
                );
                $reopenSort = intval($manager['sort'] ?? 0);
            }
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($id))
                ->update([
                    'status' => ProjectParams::STATUS_RUNNING,
                    'progress' => 0,
                    'current_role_sort' => $reopenSort,
                    'next_role_id' => intval($targetRole['id'] ?? 0),
                    'final_review_done' => 0,
                    'error' => '',
                    'finished_at' => null,
                ]);
            $current = $this->serializeProject($this->findProject($uniacid, $id));
            $this->broadcastProjectUpdated($uniacid, $current);
            $this->projectJob->runNext(intval($uniacid), intval($id));
        } elseif (!empty($targetRole['id'])) {
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($id))
                ->update([
                    'status' => ProjectParams::STATUS_RUNNING,
                    'next_role_id' => intval($targetRole['id']),
                    'final_review_done' => 0,
                    'error' => '',
                    'finished_at' => null,
                ]);
            $this->projectJob->runNext(intval($uniacid), intval($id));
        } elseif ($dynamic && !$reopen) {
            $this->projectJob->runNext(intval($uniacid), intval($id));
        }

        return ['event' => $event];
    }


    public function answer(int|string $uniacid, int|string $adminid, array $data): array
    {
        $id = intval($data['id'] ?? 0);
        $eventId = intval($data['event_id'] ?? 0);
        $project = $this->findProject($uniacid, $id);
        if ((string)$project['status'] !== ProjectParams::STATUS_WAITING_APPROVAL) {
            StatusCode::ERR('项目当前不在等待选择状态');
        }

        $questionEvent = AiworkProjectEvent::where('uniacid', intval($uniacid))
            ->where('project_id', intval($id))
            ->where('id', $eventId)
            ->where('kind', ProjectParams::EVENT_QUESTION)
            ->first();
        if (empty($questionEvent['id'])) {
            StatusCode::ERR('项目经理问题不存在');
        }
        $questionEventData = $questionEvent->toArray();
        $payload = $this->decodeObject($questionEventData['payload'] ?? '');
        $questions = is_array($payload['questions'] ?? null) ? $payload['questions'] : [];
        if ($questions === []) {
            StatusCode::ERR('问题数据不完整');
        }

        $answers = $this->normalizeAnswers(
            $data['answers'] ?? [],
            $questions
        );
        if ($answers === []) {
            StatusCode::ERR('请选择至少一项');
        }

        $lines = [];
        $answerLabels = [];
        $resolvedQuestions = [];
        foreach ($questions as $question) {
            $questionId = (string)($question['id'] ?? '');
            if (!isset($answers[$questionId])) {
                StatusCode::ERR('请完成全部问题选择');
            }
            $selected = $answers[$questionId];
            $optionMap = [];
            foreach ($question['options'] ?? [] as $option) {
                $optionMap[(string)$option['value']] = (string)$option['label'];
            }
            $selectedLabels = [];
            foreach ($selected as $value) {
                if (str_starts_with($value, 'custom:')) {
                    if (empty($question['allow_custom'])) {
                        StatusCode::ERR('当前问题不支持自由填写');
                    }
                    $customText = mb_substr(trim(substr($value, 7)), 0, 500);
                    if ($customText !== '') {
                        $selectedLabels[] = $customText;
                    }
                    continue;
                }
                if (!isset($optionMap[$value])) {
                    StatusCode::ERR('选择项不属于当前问题');
                }
                $selectedLabels[] = $optionMap[$value];
            }
            if ($selectedLabels === []) {
                StatusCode::ERR('请填写或选择至少一项内容');
            }
            $selectedLabels = array_values(array_unique($selectedLabels));
            if (empty($question['multiple']) && count($selectedLabels) > 1) {
                StatusCode::ERR('单选题只能选择一项');
            }
            $answerLabels[$questionId] = $selectedLabels;
            $resolvedQuestions[] = [
                'question_id' => $questionId,
                'category' => (string)($question['category'] ?? '其他'),
                'question' => (string)$question['question'],
                'answers' => $selectedLabels,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            $lines[] = (string)$question['question'] . '：' . implode('、', $selectedLabels);
        }

        $material = "上级确认材料：\n" . implode("\n", $lines);
        $assets = $this->normalizeMessageAssets($data['assets'] ?? []);
        if ($assets !== []) {
            $material .= "\n附件图片：" . implode('、', array_map(
                static fn(array $asset): string => (string)$asset['name'],
                $assets
            ));
        }
        $event = $this->appendEvent(intval($uniacid), intval($id), [
            'kind' => ProjectParams::EVENT_USER_MESSAGE,
            'role_name' => '你（材料确认）',
            'title' => '已补充项目材料',
            'content' => $material,
            'status' => ProjectParams::EVENT_DONE,
            'payload' => [
                'admin_id' => intval($adminid),
                'question_event_id' => $eventId,
                'answers' => $answerLabels,
                'is_material' => true,
                'assets' => $assets,
                'resolved_questions' => $resolvedQuestions,
            ],
        ]);

        $this->appendBriefMaterials(intval($uniacid), intval($id), $resolvedQuestions);
        $parentEventId = intval($payload['parent_event_id'] ?? 0);
        if ($parentEventId > 0) {
            $parentEvent = AiworkProjectEvent::where('id', $parentEventId)->first();
            if (!empty($parentEvent['id'])) {
                $parentPayload = $this->decodeObject($parentEvent['payload'] ?? '');
                $parentPayload['requested_user_input'] = false;
                $parentPayload['questions_resolved'] = true;
                $this->updateEvent(intval($uniacid), intval($id), $parentEventId, [
                    'title' => (string)$parentEvent['title'],
                    'content' => (string)$parentEvent['content'],
                    'status' => ProjectParams::EVENT_DONE,
                    'payload' => $parentPayload,
                ]);
            }
        }

        $payload['answers'] = $answerLabels;
        $payload['answered'] = true;
        $payload['answered_by'] = intval($adminid);
        $payload['answered_at'] = date('Y-m-d H:i:s');
        $this->updateEvent(intval($uniacid), intval($id), $eventId, [
            'title' => $questionEventData['title'],
            'content' => $questionEventData['content'],
            'status' => ProjectParams::EVENT_DONE,
            'payload' => $payload,
        ]);

        $questionRequestId = intval($payload['dispatch_request_id'] ?? 0);
        if ($questionRequestId > 0) {
            AiworkProjectDispatchRequest::where('id', $questionRequestId)
                ->where('project_id', intval($id))
                ->update(['status' => 'queued']);
        }

        $questionRole = AiworkProjectAgent::where('uniacid', intval($uniacid))
            ->where('project_id', intval($id))
            ->where('id', intval($questionEventData['role_id'] ?? 0))
            ->where('status', 0)
            ->first();
        $questionRoleType = (string)($questionRole['role_type'] ?? '');
        $targetRole = in_array($questionRoleType, [
            RoleCatalog::DISPATCHER,
            RoleCatalog::PROJECT_MANAGER,
        ], true)
            ? $questionRole
            : AiworkProjectAgent::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('role_type', RoleCatalog::PROJECT_MANAGER)
                ->where('status', 0)
                ->orderBy('sort')
                ->first();
        if (empty($targetRole['id'])) {
            StatusCode::ERR('项目组缺少项目经理');
        }
        AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->update([
                'status' => ProjectParams::STATUS_RUNNING,
                'next_role_id' => intval($targetRole['id']),
                'error' => '',
            ]);
        $current = $this->serializeProject($this->findProject($uniacid, $id));
        $this->broadcastProjectUpdated($uniacid, $current);
        $this->projectJob->runNext(intval($uniacid), intval($id));

        return [
            'event' => $event,
            'project' => $current,
        ];
    }

    public function approveGeneration(
        int|string $uniacid,
        int|string $adminid,
        array $data
    ): array {
        $projectId = intval($data['id'] ?? 0);
        $approvalId = intval($data['approval_id'] ?? 0);
        $decision = (string)($data['decision'] ?? '');
        if (!in_array($decision, ['approve', 'reject'], true)) {
            StatusCode::ERR('生成确认操作不正确');
        }
        $project = $this->findProject($uniacid, $projectId);
        if ((string)$project['status'] !== ProjectParams::STATUS_WAITING_APPROVAL) {
            StatusCode::ERR('项目当前不在等待生成确认状态');
        }
        $approval = AiworkProjectGenerationApproval::where('uniacid', intval($uniacid))
            ->where('project_id', $projectId)
            ->where('id', $approvalId)
            ->where('status', 'pending')
            ->first();
        if (empty($approval['id'])) {
            StatusCode::ERR('生成确认记录不存在');
        }
        $approvalRow = $approval->toArray();
        $items = $this->decodeObject($approvalRow['items_json'] ?? '');
        $taskIds = array_values(array_filter(array_map(
            static fn(array $item): int => intval($item['task_id'] ?? 0),
            $items
        )));

        Db::transaction(function () use (
            $uniacid,
            $projectId,
            $approvalId,
            $adminid,
            $decision,
            $taskIds
        ): void {
            AiworkProjectGenerationApproval::where('id', $approvalId)
                ->update([
                    'status' => $decision === 'approve' ? 'approved' : 'rejected',
                    'adminid' => intval($adminid),
                    'decided_at' => date('Y-m-d H:i:s'),
                ]);
            if ($taskIds !== []) {
                AiworkProjectDispatchTask::where('project_id', $projectId)
                    ->whereIn('id', $taskIds)
                    ->where('status', 'waiting_approval')
                    ->update([
                        'status' => $decision === 'approve' ? 'queued' : 'cancelled',
                    ]);
            }
            AiworkProject::where('id', $projectId)
                ->update([
                    'status' => $decision === 'approve'
                        ? ProjectParams::STATUS_RUNNING
                        : ProjectParams::STATUS_STOPPED,
                    'error' => '',
                    'finished_at' => $decision === 'approve' ? null : date('Y-m-d H:i:s'),
                ]);
        });
        $approvalEvent = AiworkProjectEvent::where('uniacid', intval($uniacid))
            ->where('project_id', $projectId)
            ->where('kind', ProjectParams::EVENT_GENERATION_APPROVAL)
            ->orderByDesc('id')
            ->first();
        if (!empty($approvalEvent['id'])) {
            $approvalPayload = $this->decodeObject($approvalEvent['payload'] ?? '');
            if (intval($approvalPayload['approval_id'] ?? 0) === $approvalId) {
                $approvalPayload['approved'] = $decision === 'approve';
                $approvalPayload['rejected'] = $decision === 'reject';
                $approvalPayload['decided_at'] = date('Y-m-d H:i:s');
                $this->updateEvent(
                    intval($uniacid),
                    intval($projectId),
                    intval($approvalEvent['id']),
                    [
                        'title' => $decision === 'approve' ? '付费生成任务已确认' : '付费生成任务已拒绝',
                        'content' => $decision === 'approve'
                            ? '执行参数与媒体任务已进入队列。'
                            : '本轮媒体执行任务已取消。',
                        'status' => ProjectParams::EVENT_DONE,
                        'payload' => $approvalPayload,
                    ]
                );
            }
        }
        $this->appendEvent(intval($uniacid), $projectId, [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'title' => $decision === 'approve' ? '已确认付费生成任务' : '已拒绝付费生成任务',
            'content' => $decision === 'approve'
                ? '生成任务已进入队列。'
                : '本轮生成任务已取消，项目停止等待新的指令。',
            'status' => ProjectParams::EVENT_DONE,
        ]);
        $current = $this->serializeProject($this->findProject($uniacid, $projectId));
        $this->broadcastProjectUpdated($uniacid, $current);
        if ($decision === 'approve') {
            $this->projectJob->runNext(intval($uniacid), $projectId);
        }
        return ['project' => $current];
    }

    private function queueDispatcherAfterRequirements(
        int $uniacid,
        int $projectId,
        array $manager
    ): void {
        $dispatcher = $this->findEnabledAgent(
            $uniacid,
            $projectId,
            RoleCatalog::DISPATCHER
        );
        if (empty($dispatcher['id'])) {
            StatusCode::ERR('项目组缺少启用的调度员');
        }
        $latestUserEvent = AiworkProjectEvent::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('kind', ProjectParams::EVENT_USER_MESSAGE)
            ->orderByDesc('id')
            ->first();
        $requestId = AiworkProjectDispatchRequest::insertGetId([
            'project_id' => $projectId,
            'uniacid' => $uniacid,
            'source_event_id' => intval($latestUserEvent['id'] ?? 0),
            'dispatcher_agent_id' => intval($dispatcher['id']),
            'intent' => '',
            'summary' => '',
            'status' => 'queued',
            'plan_json' => null,
        ]);
        AiworkProject::where('uniacid', $uniacid)
            ->where('id', $projectId)
            ->update([
                'requirements_ready' => 1,
                'next_role_id' => intval($dispatcher['id']),
                'final_review_done' => 0,
                'status' => ProjectParams::STATUS_RUNNING,
                'error' => '',
            ]);
        $this->appendEvent($uniacid, $projectId, [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'role_id' => intval($manager['id'] ?? 0),
            'role_key' => (string)($manager['role_key'] ?? ''),
            'role_name' => (string)($manager['name'] ?? '项目经理'),
            'title' => '项目经理资料确认完成',
            'content' => '关键资料和项目目标已经确认，调度员开始按依赖关系安排岗位。',
            'status' => ProjectParams::EVENT_DONE,
            'payload' => [
                'dispatch_request_id' => intval($requestId),
                'requirements_ready' => true,
            ],
        ]);
        $this->broadcastProjectUpdated(
            $uniacid,
            $this->serializeProject($this->findProject($uniacid, $projectId))
        );
    }

    private function finishDispatcherTurn(
        int|string $uniacid,
        int|string $projectId,
        array $agent,
        array $event,
        array $result
    ): void {
        $decision = $this->parseDispatcherResponse($result['content']);
        $project = $this->findProject($uniacid, $projectId);
        if ($this->updateMediaRequirements($projectId, $decision)) {
            $project = $this->findProject($uniacid, $projectId);
        }
        $decision['questions'] = $this->filterResolvedQuestions(
            $decision['questions'],
            $project
        );
        $decision['questions'] = $this->limitQuestionRounds(
            $decision['questions'],
            intval($uniacid),
            intval($projectId)
        );
        $request = AiworkProjectDispatchRequest::where('uniacid', intval($uniacid))
            ->where('project_id', intval($projectId))
            ->whereIn('status', ['queued', 'running'])
            ->orderByDesc('id')
            ->first();
        $requestId = intval($request['id'] ?? 0);
        $sourceEventId = intval($request['source_event_id'] ?? 0);
        if ($requestId > 0) {
            AiworkProjectDispatchRequest::where('id', $requestId)->update([
                'intent' => (string)$decision['intent'],
                'summary' => (string)$decision['summary'],
                'status' => $decision['questions'] === []
                    ? 'planning'
                    : 'waiting_approval',
                'plan_json' => $this->encode($decision),
            ]);
        }

        $this->updateEvent(intval($uniacid), intval($projectId), intval($event['id']), [
            'title' => '调度员已完成判断',
            'content' => (string)$decision['summary'],
            'status' => ProjectParams::EVENT_DONE,
            'payload' => [
                'usage' => $result['usage'],
                'model' => $result['model'],
                'intent' => $decision['intent'],
                'targets' => $decision['targets'],
                'dispatch_request_id' => $requestId,
            ],
        ]);
        AiworkProject::where('id', intval($projectId))->update([
            'total_tokens' => Db::raw(
                'total_tokens + ' . intval($result['usage']['total_tokens'] ?? 0)
            ),
            'spent_yuan' => Db::raw('spent_yuan + ' . $this->estimateCost(
                intval($uniacid),
                intval($agent['modal_id']),
                intval($agent['version_id']),
                $result['usage']
            )),
        ]);

        if ($decision['questions'] !== []) {
            $this->appendEvent(intval($uniacid), intval($projectId), [
                'kind' => ProjectParams::EVENT_QUESTION,
                'role_id' => intval($agent['id']),
                'role_key' => (string)$agent['role_key'],
                'role_name' => (string)$agent['name'],
                'title' => '调度员需要确认消息归属',
                'content' => '当前消息无法唯一确定目标岗位或素材类型，请选择后继续。',
                'status' => ProjectParams::EVENT_DONE,
                'payload' => [
                    'questions' => $decision['questions'],
                    'answered' => false,
                    'dispatch_request_id' => $requestId,
                    'parent_event_id' => intval($event['id']),
                ],
            ]);
            AiworkProject::where('id', intval($projectId))->update([
                'status' => ProjectParams::STATUS_WAITING_APPROVAL,
            ]);
            $this->broadcastProjectUpdated(
                $uniacid,
                $this->serializeProject($this->findProject($uniacid, $projectId))
            );
            return;
        }

        $tasks = $this->createTasksFromTargets(
            intval($uniacid),
            intval($projectId),
            $requestId,
            $decision['targets'],
            $sourceEventId
        );
        if ($tasks === []) {
            $manager = $this->findEnabledAgent(
                intval($uniacid),
                intval($projectId),
                RoleCatalog::PROJECT_MANAGER
            );
            if (!empty($manager['id'])) {
                $tasks[] = $this->createDispatchTask(
                    intval($uniacid),
                    intval($projectId),
                    $requestId,
                    $manager,
                    '请处理用户消息：' . (string)$decision['summary'],
                    $sourceEventId,
                    10
                );
            }
        }
        if ($requestId > 0) {
            AiworkProjectDispatchRequest::where('id', $requestId)->update([
                'status' => 'completed',
            ]);
        }
        AiworkProject::where('id', intval($projectId))->update([
            'next_role_id' => 0,
            'final_review_done' => 0,
            'error' => '',
        ]);
        $this->broadcastProjectUpdated(
            $uniacid,
            $this->serializeProject($this->findProject($uniacid, $projectId))
        );
    }




    private function reconcileFinishedMediaEvents(int $uniacid, int $projectId): void
    {
        $events = AiworkProjectEvent::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->whereIn('kind', [
                ProjectParams::EVENT_AGENT_TASK,
                ProjectParams::EVENT_GENERATED_PRODUCT,
            ])
            ->where('status', ProjectParams::EVENT_RUNNING)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->toArray();
        foreach ($events as $event) {
            $payload = $this->decodeObject($event['payload'] ?? '');
            $dispatchTask = AiworkProjectDispatchTask::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('event_id', intval($event['id']))
                ->orderByDesc('id')
                ->first();
            if (empty($dispatchTask['id'])) {
                continue;
            }
            $dispatchTask = $dispatchTask->toArray();
            $adjustment = $this->adjustmentMetadata($dispatchTask);
            $isAdjustment = $adjustment !== [];
            $aiworkTaskId = intval($dispatchTask['aiwork_task_id'] ?? 0);
            if ($aiworkTaskId <= 0) {
                continue;
            }
            $task = \App\Model\Aivideo\AiworkTask::where('uniacid', $uniacid)
                ->where('id', $aiworkTaskId)
                ->first();
            if (empty($task['id'])) {
                continue;
            }
            if (!in_array((string)$dispatchTask['status'], ['done', 'failed'], true)) {
                continue;
            }
            $failed = (string)$task['status'] === 'failed';
            $this->updateEvent($uniacid, $projectId, intval($event['id']), [
                'title' => (string)$event['role_name']
                    . (
                        $isAdjustment
                            ? ($failed ? '调整失败' : '已完成 AI 调整')
                            : ($failed ? '生成失败' : '已生成产品')
                    ),
                'content' => $failed
                    ? (string)($task['error'] ?: '媒体生成失败')
                    : ($isAdjustment
                        ? '已根据调整要求更新当前生成结果。'
                        : '媒体生成任务已完成。'),
                'status' => $failed
                    ? ProjectParams::EVENT_FAILED
                    : ProjectParams::EVENT_DONE,
                'payload' => array_merge(
                    $payload,
                    [
                        'phase' => $isAdjustment
                            ? ($failed ? 'adjustment_failed' : 'adjustment_completed')
                            : ($failed ? 'failed' : 'completed'),
                        'aiwork_task_id' => $aiworkTaskId,
                        'reconciled' => true,
                    ],
                    $isAdjustment
                        ? [
                            'adjustment_status' => $failed
                                ? 'failed'
                                : 'completed',
                        ]
                        : []
                ),
            ]);
        }
    }

    public function markStalledProjectTasks(int $timeoutSeconds = 1800, int $limit = 20): int
    {
        $threshold = date('Y-m-d H:i:s', time() - max(60, $timeoutSeconds));
        $events = AiworkProjectEvent::whereIn('kind', [
            ProjectParams::EVENT_AGENT_TASK,
            ProjectParams::EVENT_GENERATED_PRODUCT,
        ])
            ->where('status', ProjectParams::EVENT_RUNNING)
            ->where('updated_at', '<=', $threshold)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->toArray();
        $count = 0;
        foreach ($events as $event) {
            $project = AiworkProject::where('id', intval($event['project_id']))->first();
            $payload = $this->decodeObject($event['payload'] ?? '');
            $isAdjustment = (string)($payload['adjustment_status'] ?? '') === 'running';
            if (
                empty($project['id'])
                || (
                    (string)$project['status'] !== ProjectParams::STATUS_RUNNING
                    && !$isAdjustment
                )
            ) {
                continue;
            }
            $count++;
            $message = (
                $isAdjustment ? 'AI 调整任务' : '岗位任务'
            ) . '超过 ' . intval($timeoutSeconds / 60) . ' 分钟未完成，请重试';
            AiworkProjectEvent::where('id', intval($event['id']))->update([
                'title' => (string)$event['role_name']
                    . ($isAdjustment ? '调整超时' : '执行超时'),
                'content' => $message,
                'status' => ProjectParams::EVENT_FAILED,
                'payload' => $this->encode(array_merge(
                    $payload,
                    [
                        'phase' => $isAdjustment ? 'adjustment_failed' : 'failed',
                        'error' => $message,
                    ],
                    $isAdjustment ? ['adjustment_status' => 'failed'] : []
                )),
            ]);
            AiworkProjectDispatchTask::where('project_id', intval($event['project_id']))
                ->where('event_id', intval($event['id']))
                ->whereIn('status', [
                    'queued',
                    'dispatching',
                    'running',
                    'waiting_media',
                    'syncing',
                ])
                ->update([
                    'status' => 'failed',
                    'error' => $message,
                    'finished_at' => date('Y-m-d H:i:s'),
                ]);
            $isMediaTask = (string)$event['kind'] === ProjectParams::EVENT_GENERATED_PRODUCT;
            if (!$isAdjustment) {
                if ($isMediaTask) {
                    AiworkProject::where('id', intval($event['project_id']))->update([
                        'error' => $message,
                    ]);
                } else {
                    AiworkProject::where('id', intval($event['project_id']))->update([
                        'status' => ProjectParams::STATUS_FAILED,
                        'error' => $message,
                        'finished_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
            $this->broadcastEvent(
                intval($event['uniacid']),
                intval($event['project_id']),
                $this->serializeEvent(
                    AiworkProjectEvent::where('id', intval($event['id']))->firstOrFail()->toArray()
                )
            );
            $this->broadcastProjectUpdated(
                intval($event['uniacid']),
                $this->serializeProject(
                    $this->findProject(intval($event['uniacid']), intval($event['project_id']))
                )
            );
            if ($isMediaTask && !$isAdjustment) {
                $this->projectJob->runNext(
                    intval($event['uniacid']),
                    intval($event['project_id'])
                );
            }
        }
        return $count;
    }

    public function delete(int|string $uniacid, int|string $id): array
    {
        $this->findProject($uniacid, $id);
        Db::transaction(function () use ($uniacid, $id): void {
            AiworkProjectEvent::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->delete();
            AiworkProjectAgent::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->delete();
            AiworkProjectQualityState::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->delete();
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($id))
                ->delete();
        });
        return ['id' => intval($id)];
    }

    /**
     * 队列任务调用：执行下一个启用角色。
     */
    public function runNext(int|string $uniacid, int|string $id): void
    {
        $lockKey = 'aiwork:project:run:' . intval($id);
        $lockToken = bin2hex(random_bytes(12));
        $locked = $this->redis->set($lockKey, $lockToken, [
            'NX',
            'EX' => 660,
        ]);
        if (!$locked) {
            $lockTtl = max(0, (int)$this->redis->ttl($lockKey));
            $message = '项目上一轮任务仍在执行，暂未获取到执行锁，请稍后重试';
        
            LogServer::write(json_encode([
                'event' => 'project_run_lock_busy',
                'project_id' => intval($id),
                'lock_key' => $lockKey,
                'lock_ttl' => $lockTtl,
                'pid' => getmypid(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        
            // 给项目事件流和前端一个明确提示
            $this->appendEvent(intval($uniacid), intval($id), [
                'kind' => ProjectParams::EVENT_SYSTEM,
                'title' => '项目任务仍在执行',
                'content' => $message,
                'status' => ProjectParams::EVENT_DONE,
                'payload' => [
                    'phase' => 'lock_busy',
                    'lock_ttl' => $lockTtl,
                ],
            ]);
            return;
        }
        
        try {
            $this->runNextUnlocked($uniacid, $id);
        } finally {
            if (hash_equals((string)$this->redis->get($lockKey), $lockToken)) {
                $this->redis->del($lockKey);
            }
        }
        $current = AiworkProject::where('id', intval($id))->first();
        if (
            !empty($current['id'])
            && (string)$current['status'] === ProjectParams::STATUS_RUNNING
            && !AiworkProjectDispatchTask::where('project_id', intval($id))
                ->whereIn('status', ['dispatching', 'running', 'waiting_media', 'syncing'])
                ->exists()
        ) {
            $this->projectJob->runNext(intval($uniacid), intval($id));
        }
    }
    

    /**
     * 启动执行具体的生成队列
     */
    private function launchQueuedExecutionTasks(
        int $uniacid,
        int $projectId
    ): bool {
        $project = $this->findProject($uniacid, $projectId);
        $needsVideo = $this->projectNeedsVideo($project);
        $query = AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('task_mode', AgentTaskCatalog::MODE_EXECUTE)
            ->where('status', 'queued');
        if (!$needsVideo) {
            $query->whereNotIn('task_type', [
                AgentTaskCatalog::VIDEO,
                AgentTaskCatalog::AUDIO,
                AgentTaskCatalog::SPEECH,
            ]);
        }
        $imageTasks = (clone $query)
            ->where('task_type', AgentTaskCatalog::IMAGE)
            ->orderBy('sort')
            ->orderBy('id')
            ->limit(60)
            ->get()
            ->toArray();
        $tasks = $imageTasks !== []
            ? $imageTasks
            : $query
                ->orderBy('sort')
                ->orderBy('id')
                ->limit(60)
                ->get()
                ->toArray();
        if ($tasks === []) {
            return false;
        }

        $launchTaskIds = [];
        foreach ($tasks as $task) {
            $agent = AiworkProjectAgent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('id', intval($task['agent_id']))
                ->where('status', 0)
                ->first();
            if (empty($agent['id'])) {
                AiworkProjectDispatchTask::where('id', intval($task['id']))->update([
                    'status' => 'failed',
                    'error' => '执行角色已停用',
                    'finished_at' => date('Y-m-d H:i:s'),
                ]);
                continue;
            }
            $agentRow = RoleCatalog::decorateAgent($agent->toArray());
            $taskType = (string)($task['task_type'] ?? '');
            AiworkProjectDispatchTask::where('id', intval($task['id']))->update([
                'status' => 'dispatching',
                'error' => '',
                'finished_at' => null,
            ]);
            $payload = [
                'phase' => 'created',
                'task_type' => $taskType,
                'dispatch_task_id' => intval($task['id']),
                'source_artifact_id' => intval($task['source_artifact_id'] ?? 0),
                'source_item_index' => intval($task['source_item_index'] ?? 0),
                'product_index' => intval($task['product_index'] ?? 0),
                'started_at' => date('Y-m-d H:i:s'),
            ];
            $eventId = intval($task['event_id'] ?? 0);
            $event = $eventId > 0
                ? AiworkProjectEvent::where('uniacid', $uniacid)
                    ->where('project_id', $projectId)
                    ->where('id', $eventId)
                    ->first()
                : null;
            if (!empty($event['id'])) {
                $this->updateEvent($uniacid, $projectId, intval($event['id']), [
                    'title' => $agentRow['name'] . '正在提交' . AgentTaskCatalog::label($taskType),
                    'content' => '任务已进入队列，正在准备生成参数。',
                    'status' => ProjectParams::EVENT_RUNNING,
                    'payload' => $payload,
                ]);
            } else {
                $event = $this->appendEvent($uniacid, $projectId, [
                    'kind' => ProjectParams::EVENT_GENERATED_PRODUCT,
                    'role_id' => intval($agentRow['id']),
                    'role_key' => (string)$agentRow['role_key'],
                    'role_name' => (string)$agentRow['name'],
                    'title' => $agentRow['name'] . '正在提交' . AgentTaskCatalog::label($taskType),
                    'content' => '任务已进入队列，正在准备生成参数。',
                    'status' => ProjectParams::EVENT_RUNNING,
                    'payload' => $payload,
                ]);
                $eventId = intval($event['id']);
                AiworkProjectDispatchTask::where('id', intval($task['id']))->update(['event_id' => $eventId]);
            }
            $launchTaskIds[] = intval($task['id']);
        }

        $this->broadcastProjectUpdated(
            $uniacid,
            $this->serializeProject($this->findProject($uniacid, $projectId))
        );

        try {
            $this->projectExecutionJob->executeBatch(
                $uniacid,
                $projectId,
                $launchTaskIds
            );
        } catch (\Throwable $e) {
            $message = mb_substr($e->getMessage(), 0, 500);
            foreach ($launchTaskIds as $dispatchTaskId) {
                $this->failMediaDispatchTaskById(
                    $uniacid,
                    $projectId,
                    $dispatchTaskId,
                    '任务投递失败：' . $message
                );
            }
            LogServer::write(json_encode([
                'event' => 'project_media_dispatch_batch_enqueue_failed',
                'project_id' => $projectId,
                'dispatch_task_ids' => $launchTaskIds,
                'error' => $message,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }
        return true;
    }


    public function executeMediaDispatchTask(
        int $uniacid,
        int $projectId,
        int $dispatchTaskId
    ): void {
        $lockKey = 'aiwork:project:execute:' . $dispatchTaskId;
        $lockToken = bin2hex(random_bytes(12));
        $locked = $this->redis->set($lockKey, $lockToken, [
            'NX',
            'EX' => 600,
        ]);
        if (!$locked) {
            return;
        }
        
        try {
            $task = AiworkProjectDispatchTask::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('id', $dispatchTaskId)
                ->where('status', 'dispatching')
                ->first();
            if (empty($task['id'])) {
                return;
            }
            $claimed = AiworkProjectDispatchTask::where('id', $dispatchTaskId)
                ->where('status', 'dispatching')
                ->update([
                    'status' => 'running',
                    'error' => '',
                    'finished_at' => null,
                ]);
            if ($claimed <= 0) {
                return;
            }

            $task = $task->toArray();
            $adjustment = $this->adjustmentMetadata($task);
            $isAdjustment = $adjustment !== [];
            $project = $this->findProject($uniacid, $projectId);
            $project['chat_id'] = $this->ensureProjectChat($uniacid, $projectId);
            if (
                !$isAdjustment
                && (string)$project['status'] !== ProjectParams::STATUS_RUNNING
            ) {
                AiworkProjectDispatchTask::where('id', $dispatchTaskId)
                    ->where('status', 'running')
                    ->update([
                        'status' => 'queued',
                        'finished_at' => null,
                    ]);
                $eventId = intval($task['event_id'] ?? 0);
                if ($eventId > 0) {
                    $this->updateEvent($uniacid, $projectId, $eventId, [
                        'title' => '等待项目恢复',
                        'content' => '项目已暂停，恢复后会继续提交媒体任务。',
                        'status' => ProjectParams::EVENT_QUEUED,
                    ]);
                }
                $this->broadcastProjectUpdated(
                    $uniacid,
                    $this->serializeProject($project)
                );
                return;
            }
            $agent = AiworkProjectAgent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('id', intval($task['agent_id']))
                ->where('status', 0)
                ->first();
            $eventId = intval($task['event_id'] ?? 0);
            $taskType = (string)($task['task_type'] ?? '');
            if (empty($agent['id'])) {
                $this->failMediaDispatchTask(
                    $uniacid,
                    $projectId,
                    $task,
                    '执行角色已停用'
                );
                if (!$isAdjustment) {
                    $this->projectJob->runNext($uniacid, $projectId);
                }
                return;
            }

            $agentRow = RoleCatalog::decorateAgent($agent->toArray());
            $existingEvent = $eventId > 0
                ? AiworkProjectEvent::where('uniacid', $uniacid)
                    ->where('project_id', $projectId)
                    ->where('id', $eventId)
                    ->first()
                : null;
            $existingPayload = $existingEvent
                ? $this->decodeObject($existingEvent['payload'] ?? '')
                : [];
            $payload = array_merge(
                $existingPayload,
                [
                    'phase' => 'dispatching',
                    'task_type' => $taskType,
                    'dispatch_task_id' => $dispatchTaskId,
                    'source_artifact_id' => intval($task['source_artifact_id'] ?? 0),
                    'source_item_index' => intval($task['source_item_index'] ?? 0),
                    'product_index' => intval($task['product_index'] ?? 0),
                    'started_at' => date('Y-m-d H:i:s'),
                ],
                $isAdjustment ? ['adjustment_status' => 'running'] : []
            );
            if ($eventId > 0) {
                $this->updateEvent($uniacid, $projectId, $eventId, [
                    'title' => $agentRow['name']
                        . (
                            $isAdjustment
                                ? '正在提交调整'
                                : '正在提交' . AgentTaskCatalog::label($taskType)
                        ),
                    'content' => $isAdjustment
                        ? '正在根据调整要求重新生成当前结果。'
                        : (string)($task['objective'] ?? '正在提交媒体任务。'),
                    'status' => ProjectParams::EVENT_RUNNING,
                    'payload' => $payload,
                ]);
            }

            try {
                $created = $this->agentTaskExecutor->execute(
                    $uniacid,
                    $project,
                    $agentRow,
                    array_replace($task, ['event_id' => $eventId])
                );
                $aiworkTaskId = intval($created['id'] ?? 0);
                if ($aiworkTaskId <= 0) {
                    StatusCode::ERR(AgentTaskCatalog::label($taskType) . '任务提交失败');
                }

                // 生成任务可能已经完成并被同步流程改为 done，避免覆盖终态。
                // 这里是将任务改成正在执行中，图片、对话是同步的，所以如果没有更新为waiting_media下面的更新状态可以不需要
                // 否则导致覆盖掉已完成的状态
                $statusUpdated = AiworkProjectDispatchTask::where('id', $dispatchTaskId)
                    ->where('status', 'running')
                    ->update([
                        'status' => 'waiting_media',
                        'aiwork_task_id' => $aiworkTaskId,
                        'event_id' => $eventId,
                    ]);
                if ($statusUpdated) {
                    $payload['phase'] = $isAdjustment ? 'adjustment_submitted' : 'media_submitted';
                    $payload['aiwork_task_id'] = $aiworkTaskId;
                    if ($eventId > 0) {
                        $this->updateEvent($uniacid, $projectId, $eventId, [
                            'title' => $agentRow['name']
                                . (
                                    $isAdjustment
                                        ? '正在执行调整'
                                        : '已提交' . AgentTaskCatalog::label($taskType)
                                ),
                            'content' => $isAdjustment
                                ? '调整任务已提交，完成后会自动更新当前节点。'
                                : '结果正在生成中。',
                            'status' => ProjectParams::EVENT_RUNNING,
                            'payload' => $payload,
                        ]);
                    }
                    $this->broadcastProjectUpdated(
                        $uniacid,
                        $this->serializeProject($this->findProject($uniacid, $projectId))
                    );
                }
            } catch (\Throwable $e) {
                $message = mb_substr($e->getMessage(), 0, 500);
                $this->failMediaDispatchTask(
                    $uniacid,
                    $projectId,
                    array_replace($task, ['event_id' => $eventId]),
                    $message
                );
                if (!$isAdjustment) {
                    $this->projectJob->runNext($uniacid, $projectId);
                }
            }
        } finally {
            if (hash_equals((string)$this->redis->get($lockKey), $lockToken)) {
                $this->redis->del($lockKey);
            }
        }
    }

    public function failMediaDispatchTaskById(
        int $uniacid,
        int $projectId,
        int $dispatchTaskId,
        string $message
    ): void {
        $task = AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('id', $dispatchTaskId)
            ->whereIn('status', ['dispatching', 'running'])
            ->first();
        if (empty($task['id'])) {
            return;
        }
        $this->failMediaDispatchTask(
            $uniacid,
            $projectId,
            $task->toArray(),
            $message
        );
        $project = AiworkProject::where('uniacid', $uniacid)
            ->where('id', $projectId)
            ->first();
        if (
            !empty($project['id'])
            && (string)$project['status'] === ProjectParams::STATUS_RUNNING
        ) {
            $this->projectJob->runNext($uniacid, $projectId);
        }
    }

    public function failMediaDispatchTask(
        int $uniacid,
        int $projectId,
        array $task,
        string $message
    ): void {
        $message = mb_substr($message, 0, 500);
        $isAdjustment = $this->adjustmentMetadata($task) !== [];
        AiworkProjectDispatchTask::where('id', intval($task['id']))->update([
            'status' => 'failed',
            'error' => $message,
            'finished_at' => date('Y-m-d H:i:s'),
        ]);
        $eventId = intval($task['event_id'] ?? 0);
        if ($eventId > 0) {
            $event = AiworkProjectEvent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('id', $eventId)
                ->first();
            $payload = $event ? $this->decodeObject($event['payload'] ?? '') : [];
            $this->updateEvent($uniacid, $projectId, $eventId, [
                'title' => ((string)($event['role_name'] ?? '执行角色')) . '执行失败',
                'content' => $message,
                'status' => ProjectParams::EVENT_FAILED,
                'payload' => array_merge(
                    $payload,
                    [
                        'phase' => $isAdjustment
                            ? 'adjustment_failed'
                            : 'failed',
                        'error' => $message,
                        'failed_at' => date('Y-m-d H:i:s'),
                    ],
                    $isAdjustment ? ['adjustment_status' => 'failed'] : []
                ),
            ]);
        }
        $this->broadcastProjectUpdated(
            $uniacid,
            $this->serializeProject($this->findProject($uniacid, $projectId))
        );
        LogServer::write(json_encode([
            'event' => 'project_media_dispatch_failed',
            'project_id' => $projectId,
            'dispatch_task_id' => intval($task['id']),
            'error' => $message,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
    }


    /**
     * 判断当前项目是否必须先由项目经理收集/确认资料，暂不进入生产任务。
     */
    public function shouldRunRequirementsGate(array $project): bool
    {
        return intval($project['dynamic_scheduling'] ?? 0) === 1
            && intval($project['requirements_ready'] ?? 0) !== 1
            && intval($project['final_review_done'] ?? 0) === 0;
    }

    /**
     * 判断项目是否已有正在执行的岗位或媒体任务，防止重复启动下一节点。
     */
    private function hasActiveProjectTasks(int $uniacid, int $projectId): bool
    {
        return AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->whereIn('status', ['dispatching', 'running', 'waiting_media', 'syncing'])
            ->exists();
    }

    /**
     * 选择本轮要执行的岗位或调度任务。
     *
     * 优先级依次为：
     * 1. 资料确认阶段的项目经理
     * 2. 显式指定的 next_role_id
     * 3. 排队中的 dispatch task
     * 4. 动态排班结束后的项目经理终审
     * 5. 非动态排班下按 sort 顺序执行下一个岗位
     *
     * @return array{
     *     agent: array<string, mixed>,
     *     dispatch_task: array<string, mixed>|null,
     *     objective: string|null,
     *     is_final_review: bool,
     *     is_targeted_reply: bool
     * }|null
     */
    private function prepareNextRunStep(
        int|string $uniacid,
        int|string $id,
        array $project,
        bool $requirementsGate
    ): ?array {
        $dispatchTask = null;
        $runObjective = null;
        $isFinalReview = false;

        if ($requirementsGate) {
            // 资料确认阶段只允许项目经理执行；旧的生产任务在此阶段全部取消。
            AiworkProjectDispatchTask::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->whereIn('status', ['queued', 'dispatching', 'running', 'syncing'])
                ->update([
                    'status' => 'cancelled',
                    'error' => '资料未确认，等待项目经理完成前置检查',
                    'finished_at' => date('Y-m-d H:i:s'),
                ]);
            AiworkProjectDispatchRequest::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('status', 'queued')
                ->update(['status' => 'cancelled']);
            $agent = AiworkProjectAgent::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('status', 0)
                ->where('role_type', RoleCatalog::PROJECT_MANAGER)
                ->orderBy('sort')
                ->orderBy('id')
                ->first();
            if (empty($agent['id'])) {
                StatusCode::ERR('项目组缺少启用的项目经理，无法收集项目资料');
            }
            $isTargetedReply = true;
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($id))
                ->update(['next_role_id' => intval($agent['id'])]);
        } else {
            // 用户 @ 指定角色或消息处理逻辑显式设置的 next_role_id 优先级最高。
            $nextRoleId = intval($project['next_role_id'] ?? 0);
            $isTargetedReply = $nextRoleId > 0;
            if ($isTargetedReply) {
                $agent = AiworkProjectAgent::where('uniacid', intval($uniacid))
                    ->where('project_id', intval($id))
                    ->where('status', 0)
                    ->where('id', $nextRoleId)
                    ->whereIn('role_type', ProjectParams::ROLE_TYPES)
                    ->first();
                if (empty($agent['id'])) {
                    AiworkProject::where('uniacid', intval($uniacid))
                        ->where('id', intval($id))
                        ->update(['next_role_id' => 0]);
                    $isTargetedReply = false;
                }
            }

            // 其次选择调度器生成的 queued 任务，并将其标记为 running。
            if (!$isTargetedReply) {
                $dispatchTask = AiworkProjectDispatchTask::where('uniacid', intval($uniacid))
                    ->where('project_id', intval($id))
                    ->where('status', 'queued')
                    ->orderBy('sort')
                    ->orderBy('id')
                    ->first();
                if (!empty($dispatchTask['id'])) {
                    $dispatchTask = $dispatchTask->toArray();
                    $agent = AiworkProjectAgent::where('uniacid', intval($uniacid))
                        ->where('project_id', intval($id))
                        ->where('id', intval($dispatchTask['agent_id']))
                        ->where('status', 0)
                        ->whereIn('role_type', ProjectParams::ROLE_TYPES)
                        ->first();
                    if (!empty($agent['id'])) {
                        $isTargetedReply = true;
                        $runObjective = (string)($dispatchTask['objective'] ?? '');
                        AiworkProjectDispatchTask::where('id', intval($dispatchTask['id']))
                            ->update(['status' => 'running']);
                    } else {
                        AiworkProjectDispatchTask::where('id', intval($dispatchTask['id']))
                            ->update(['status' => 'failed', 'error' => '目标岗位已停用']);
                        $dispatchTask = null;
                    }
                }
            }

            // 没有显式任务时，动态排班不再自动跑完整角色链，而是进入终审。
            if (!$isTargetedReply) {
                $managerSort = intval(AiworkProjectAgent::where('uniacid', intval($uniacid))
                    ->where('project_id', intval($id))
                    ->where('role_type', RoleCatalog::PROJECT_MANAGER)
                    ->value('sort'));
                if (
                    intval($project['dynamic_scheduling'] ?? 0) === 1
                    && $managerSort > 0
                ) {
                    $agent = null;
                } else {
                    $agent = AiworkProjectAgent::where('uniacid', intval($uniacid))
                        ->where('project_id', intval($id))
                        ->where('status', 0)
                        ->where('role_type', '<>', RoleCatalog::DISPATCHER)
                        ->whereNotIn('role_type', [
                            'reviewer',
                            'brand_compliance',
                        ])
                        ->where('sort', '>', intval($project['current_role_sort']))
                        ->orderBy('sort')
                        ->orderBy('id')
                        ->first();
                }
            }
        }

        // 没有可执行的下一岗位时，启动一次项目经理终审；终审完成后关闭项目。
        if (empty($agent['id'])) {
            if (intval($project['final_review_done'] ?? 0) !== 0) {
                $this->completeProject($uniacid, $id);
                return null;
            }
            $manager = AiworkProjectAgent::where('uniacid', intval($uniacid))
                ->where('project_id', intval($id))
                ->where('role_type', RoleCatalog::PROJECT_MANAGER)
                ->where('status', 0)
                ->orderBy('sort')
                ->first();
            if (empty($manager['id'])) {
                $this->completeProject($uniacid, $id);
                return null;
            }
            $agent = $manager;
            $isFinalReview = true;
            $runObjective = '终审：检查本轮已生成产物是否完整、合规并满足交付要求。'
                . '只输出审核结论，不得重新排班、追加材料问题或创建新的生成任务。';
            $isTargetedReply = true;
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($id))
                ->update([
                    'next_role_id' => 0,
                    'final_review_done' => 1,
                ]);
            $this->appendEvent(intval($uniacid), intval($id), [
                'kind' => ProjectParams::EVENT_SYSTEM,
                'title' => '进入项目经理终审',
                'content' => '生产产物已全部生成，项目经理正在检查完整性、阻塞项和交付条件。',
                'status' => ProjectParams::EVENT_DONE,
            ]);
        }

        return [
            'agent' => RoleCatalog::decorateAgent($agent->toArray()),
            'dispatch_task' => $dispatchTask,
            'objective' => $runObjective,
            'is_final_review' => $isFinalReview,
            'is_targeted_reply' => $isTargetedReply,
        ];
    }

    /**
     * 根据当前执行角色更新项目进度和下一步状态。
     */
    private function updateRunProgress(
        int|string $uniacid,
        int|string $id,
        array $agent,
        bool $isTargetedReply
    ): void {
        $agents = $this->getAgents(intval($uniacid), intval($id));
        $position = 0;
        foreach ($agents as $index => $item) {
            if (intval($item['id']) === intval($agent['id'])) {
                $position = $index;
                break;
            }
        }
        $progress = min(
            95,
            intval(round((($position + 0.2) / max(1, count($agents))) * 100))
        );

        AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->update(
                $isTargetedReply
                    ? ['next_role_id' => 0, 'error' => '']
                    : [
                        'current_role_sort' => intval($agent['sort']),
                        'progress' => $progress,
                        'error' => '',
                    ]
            );
    }

    /**
     * 创建本轮角色执行事件，供画布立即显示“正在处理”节点。
     */
    private function createRoleRunEvent(
        int|string $uniacid,
        int|string $id,
        array $agent,
        ?array $dispatchTask,
        bool $isFinalReview
    ): array {
        $catalogConfig = RoleCatalog::agentConfig((string)($agent['role_type'] ?? ''));
        return $this->appendEvent(intval($uniacid), intval($id), [
            'kind' => (string)($dispatchTask['task_mode'] ?? '') === AgentTaskCatalog::MODE_EXECUTE
                ? ProjectParams::EVENT_GENERATED_PRODUCT
                : (
                    ($agent['role_type'] ?? '') === RoleCatalog::DISPATCHER
                        ? ProjectParams::EVENT_DISPATCHER_MESSAGE
                        : ProjectParams::EVENT_AGENT_TASK
                ),
            'role_id' => intval($agent['id']),
            'role_key' => (string)$agent['role_key'],
            'role_name' => (string)$agent['name'],
            'title' => $isFinalReview
                ? $agent['name'] . '正在终审'
                : $agent['name'] . '正在处理',
            'content' => $isFinalReview
                ? '生产产物已生成完成，正在检查阻塞项、合规要求和交付完整性。'
                : (string)($catalogConfig['description'] ?: '正在根据项目上下文执行任务…'),
            'status' => ProjectParams::EVENT_RUNNING,
            'payload' => [
                'phase' => 'created',
                'started_at' => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    /**
     * 媒体执行任务只负责提交给媒体队列，不调用角色对话模型。
     */
    private function executeMediaStepIfNeeded(
        int|string $uniacid,
        int|string $id,
        ?array $dispatchTask
    ): bool {
        if ((string)($dispatchTask['task_mode'] ?? '') !== AgentTaskCatalog::MODE_EXECUTE) {
            return false;
        }
        AiworkProjectDispatchTask::where('id', intval($dispatchTask['id']))
            ->update([
                'status' => 'dispatching',
                'error' => '',
                'finished_at' => null,
            ]);
        $this->projectExecutionJob->execute(
            intval($uniacid),
            intval($id),
            intval($dispatchTask['id'])
        );
        return true;
    }

    /**
     * 处理角色模型返回结果：
     * 调度员单独处理；其他角色负责执行计划、问题、产物和后续任务。
     */
    private function handleAgentTurnResult(
        int|string $uniacid,
        int|string $id,
        array $project,
        array $agent,
        array $event,
        array $result,
        ?array $dispatchTask,
        bool $isFinalReview
    ): void {
        if (($agent['role_type'] ?? '') === RoleCatalog::DISPATCHER) {
            $this->finishDispatcherTurn($uniacid, $id, $agent, $event, $result);
            return;
        }

        // 规划角色负责输出可执行的媒体参数；项目经理输出派单或问题。
        $planningTaskTypes = $this->configuredPlanningTaskTypes(
            $project,
            AgentTaskCatalog::planningTaskTypes(
                (string)($agent['role_type'] ?? ''),
                (string)($project['project_mode'] ?? '')
            )
        );
        $executionPlan = $planningTaskTypes === []
            ? null
            : $this->executionPlanServer->decodeResponse(
                (string)$result['content'],
                $planningTaskTypes,
                $result['input_assets'] ?? []
            );
        $managerProject = $this->findProject($uniacid, $id);
        $requirementsPhase = ($agent['role_type'] ?? '') === RoleCatalog::PROJECT_MANAGER
            && intval($managerProject['dynamic_scheduling'] ?? 0) === 1
            && intval($managerProject['requirements_ready'] ?? 0) !== 1
            && intval($managerProject['final_review_done'] ?? 0) === 0;
        $managerResult = ($agent['role_type'] ?? '') === RoleCatalog::PROJECT_MANAGER
            ? $this->parseManagerResponse($result['content'], 20)
            : [
                'summary' => $result['content'],
                'questions' => [],
                'decision' => 'continue',
                'targets' => [],
                'creative_type' => '',
            ];
        if ($isFinalReview) {
            $managerResult['decision'] = 'finish';
            $managerResult['questions'] = [];
            $managerResult['targets'] = [];
        }
        if (
            ($agent['role_type'] ?? '') === RoleCatalog::PROJECT_MANAGER
            && !$isFinalReview
            && $this->updateMediaRequirements(intval($id), $managerResult)
        ) {
            $managerProject = $this->findProject($uniacid, $id);
        }

        // 过滤已确认问题、限制确认轮次，并确定本轮真正需要展示的交付内容。
        $questions = ($agent['role_type'] ?? '') === RoleCatalog::PROJECT_MANAGER
            ? $managerResult['questions']
            : [];
        $questions = $this->filterResolvedQuestions($questions, $managerProject);
        if ($requirementsPhase) {
            $managerResult = $this->ensureCreativeTypeSelection(
                $managerProject,
                $managerResult
            );
            $questions = $managerResult['questions'];
            [$questions, $result] = $this->ensureRequirementQuestionCoverage(
                $uniacid,
                $id,
                $agent,
                $event,
                $managerProject,
                $questions,
                $result
            );
        }
        $questions = $this->limitQuestionRounds(
            $questions,
            intval($uniacid),
            intval($id),
            $requirementsPhase ? 20 : 5
        );
        $displayContent = $executionPlan['summary'] ?? $managerResult['summary'];
        $qualityReport = null;
        if (
            $questions === []
            && CreativeQualityCatalog::isQualityRole((string)($agent['role_type'] ?? ''))
        ) {
            $qualityReport = CreativeQualityCatalog::parseReport(
                (string)$result['content'],
                (string)$agent['role_type']
            );
            $evaluatedArtifact = $this->qualityEvaluatedArtifact(
                intval($id),
                (string)$agent['role_type']
            );
            $qualityReport['evaluated_artifact_id'] = intval($evaluatedArtifact['id'] ?? 0);
            $qualityReport['evaluated_artifact_version'] = intval(
                $evaluatedArtifact['version'] ?? 0
            );
            $displayContent = $this->qualityReportMarkdown($qualityReport);
        }

        // 只有本轮不需要继续提问时才保存角色产物，避免未确认内容被当成最终交付。
        $artifact = null;
        $artifactType = '';
        $preflightFailure = null;
        if ($questions === []) {
            $roleCatalog = RoleCatalog::get((string)$agent['role_type']) ?? [];
            $artifactType = (string)($roleCatalog['artifact_types'][0] ?? '');
            if ($artifactType !== '') {
                $preflightProject = $this->findProject($uniacid, $id);
                $preflight = $qualityReport === null
                    && $executionPlan === null
                    && $this->shouldPreflightCreativeArtifact(
                        (string)$agent['role_type']
                    )
                    ? CreativeArtifactPreflight::validate(
                        $preflightProject,
                        (string)$agent['role_type'],
                        $artifactType,
                        $displayContent,
                        is_array($result['input_assets'] ?? null)
                            ? $result['input_assets']
                            : [],
                        $this->creativePreflightContext(intval($id))
                    )
                    : ['passed' => true, 'errors' => []];
                if (!$preflight['passed']) {
                    $preflightFailure = $preflight['errors'];
                } else {
                    $artifact = $this->artifactServer->createRevision(
                        intval($id),
                        intval($uniacid),
                        $agent,
                        $artifactType,
                        $agent['name'] . '交付',
                        $displayContent,
                        intval($event['id']),
                        intval($dispatchTask['id'] ?? 0),
                        $qualityReport ?? $executionPlan ?? [],
                        [],
                        $qualityReport !== null || $executionPlan !== null
                            ? 'json'
                            : 'markdown'
                    );
                }
            }
        }
        $preflightFailed = $preflightFailure !== null;
        if ($preflightFailed) {
            $displayContent = $this->creativePreflightFailureMarkdown(
                $preflightFailure,
                $this->isCreativePreflightRetry($dispatchTask)
            );
        }

        $payloadProject = $this->findProject($uniacid, $id);
        $payloadQualityState = $this->creativeQualityState(intval($id));

        // 落库角色结果、dispatch task 状态和模型用量。
        $this->updateEvent(intval($uniacid), intval($id), intval($event['id']), [
            'title' => $preflightFailed
                ? '生成前校验未通过'
                : (
                    $qualityReport !== null
                        ? (
                            (string)($qualityReport['result'] ?? '') === 'pass'
                                ? '创意策划质检通过'
                                : '创意策划质检需要优化'
                        )
                        : $agent['name'] . '已完成'
                ),
            'content' => $displayContent,
            'status' => $preflightFailed
                ? ProjectParams::EVENT_FAILED
                : ProjectParams::EVENT_DONE,
            'payload' => [
                'phase' => $preflightFailed ? 'preflight_failed' : 'completed',
                'usage' => $result['usage'],
                'model' => $result['model'],
                'requested_user_input' => $questions !== [],
                'artifact_id' => intval($artifact['id'] ?? 0),
                'artifact_type' => (string)($artifact['artifact_type'] ?? $artifactType),
                'artifact_version' => intval($artifact['version'] ?? 0),
                'dispatch_task_id' => intval($dispatchTask['id'] ?? 0),
                'creative_type' => (string)$this->projectCreativeType($payloadProject),
                'qa_report' => $qualityReport,
                'qa_material_recovery' =>
                    intval($payloadQualityState['recovery_artifact_id'] ?? 0) > 0,
                'preflight_errors' => $preflightFailure ?? [],
            ],
        ]);
        if (!empty($dispatchTask['id'])) {
            AiworkProjectDispatchTask::where('id', intval($dispatchTask['id']))
                ->update([
                    'status' => $preflightFailed ? 'failed' : 'done',
                    'error' => $preflightFailed
                        ? $this->creativePreflightErrorText($preflightFailure)
                        : '',
                    'result_artifact_id' => intval($artifact['id'] ?? 0),
                    'finished_at' => date('Y-m-d H:i:s'),
                ]);
        }
        AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->update([
                'total_tokens' => Db::raw(
                    'total_tokens + ' . intval($result['usage']['total_tokens'] ?? 0)
                ),
                'spent_yuan' => Db::raw('spent_yuan + ' . $this->estimateCost(
                    intval($uniacid),
                    intval($agent['modal_id']),
                    intval($agent['version_id']),
                    $result['usage']
                )),
            ]);

        if ($preflightFailed) {
            $this->handleCreativePreflightFailure(
                intval($uniacid),
                intval($id),
                $agent,
                $event,
                $dispatchTask,
                $preflightFailure
            );
            return;
        }

        if ($qualityReport !== null) {
            $this->finishCreativeQualityGate(
                intval($uniacid),
                intval($id),
                $agent,
                $event,
                $dispatchTask,
                $qualityReport,
                $artifact
            );
            return;
        }

        if (
            ($agent['role_type'] ?? '') === RoleCatalog::PROJECT_MANAGER
            && $questions === []
            && !$isFinalReview
            && $this->continueCreativeRevisionAfterMaterialRecovery(
                intval($uniacid),
                intval($id),
                intval($event['id'] ?? 0)
            )
        ) {
            return;
        }

        if ($artifact !== null && $questions === []) {
            $this->scheduleCreativeQualityGateAfterRole(
                intval($uniacid),
                intval($id),
                $agent,
                intval($event['id'])
            );
        }

        // 规划结果会展开为多个媒体任务，并立即批量提交。
        if ($executionPlan !== null) {
            $executionTasks = $this->executionPlanServer->materialize(
                intval($uniacid),
                intval($id),
                intval($artifact['id'] ?? 0)
            );
            if ($executionTasks === []) {
                StatusCode::ERR('媒体执行计划没有生成执行任务');
            }
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($id))
                ->update([
                    'next_role_id' => 0,
                    'final_review_done' => 0,
                ]);
            $this->launchQueuedExecutionTasks(intval($uniacid), intval($id));
        }

        // 需要用户补充时暂停项目，等待回答后重新唤醒调度。
        if ($questions !== []) {
            $this->appendEvent(intval($uniacid), intval($id), [
                'kind' => ProjectParams::EVENT_QUESTION,
                'role_id' => intval($agent['id']),
                'role_key' => (string)$agent['role_key'],
                'role_name' => (string)$agent['name'],
                'title' => '项目经理需要你确认材料',
                'content' => '项目关键信息缺失，请选择后继续。你的选择会作为正式项目材料写入后续上下文。',
                'status' => ProjectParams::EVENT_DONE,
                'payload' => [
                    'questions' => $questions,
                    'answered' => false,
                    'parent_event_id' => intval($event['id']),
                ],
            ]);
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($id))
                ->update(['status' => ProjectParams::STATUS_WAITING_APPROVAL]);
            $this->broadcastProjectUpdated(
                $uniacid,
                $this->serializeProject($this->findProject($uniacid, $id))
            );
            return;
        }

        // 首次资料确认完成后，优先采用经理给出的岗位；没有岗位时交给调度员继续分派。
        if ($requirementsPhase) {
            AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($id))
                ->update([
                    'requirements_ready' => 1,
                    'status' => ProjectParams::STATUS_RUNNING,
                    'next_role_id' => 0,
                    'error' => '',
                ]);
            if (empty($managerResult['targets'])) {
                $this->queueDispatcherAfterRequirements(
                    intval($uniacid),
                    intval($id),
                    $agent
                );
                return;
            }
        }
        if (
            ($agent['role_type'] ?? '') === RoleCatalog::PROJECT_MANAGER
            && !empty($managerResult['targets'])
        ) {
            if ($requirementsPhase) {
                $creativeType = $this->projectCreativeType(
                    $this->findProject($uniacid, $id)
                );
                $targetRoles = [];
                foreach ($managerResult['targets'] as $target) {
                    $targetRoles[(string)($target['role_key'] ?? '')] = true;
                }
                $requiredTargets = [
                    [
                        'role_key' => RoleCatalog::CASTING_CHARACTER,
                        'role_name' => '选角与角色设定',
                        'objective' => '在创意策划前完成角色、人物、服装与一致性视觉设定。',
                    ],
                    [
                        'role_key' => RoleCatalog::PRODUCTION_DESIGN,
                        'role_name' => '场景美术与道具',
                        'objective' => '在创意策划前完成场景、陈设、产品摆放与连续性视觉设定。',
                    ],
                ];
                if ($creativeType !== '') {
                    $requiredTargets[] = [
                        'role_key' => RoleCatalog::CREATIVE_PLANNER,
                        'role_name' => '创意策划',
                        'objective' => '融合选角、场景美术和已确认资料，输出可供质检的首版创意策划。',
                    ];
                }
                $prependTargets = [];
                foreach ($requiredTargets as $requiredTarget) {
                    if (!isset($targetRoles[(string)$requiredTarget['role_key']])) {
                        $prependTargets[] = $requiredTarget;
                    }
                }
                $managerResult['targets'] = array_merge(
                    $prependTargets,
                    $managerResult['targets']
                );
            }
            $tasks = $this->createTasksFromTargets(
                intval($uniacid),
                intval($id),
                0,
                $managerResult['targets'],
                intval($event['id'])
            );
            if ($tasks === [] && $requirementsPhase) {
                $this->queueDispatcherAfterRequirements(
                    intval($uniacid),
                    intval($id),
                    $agent
                );
                return;
            }
            if ($tasks !== []) {
                AiworkProject::where('id', intval($id))->update([
                    'next_role_id' => 0,
                    'final_review_done' => 0,
                ]);
            }
        }
    }

    /**
     * 首次资料收集至少保留 15 个问题；模型返回不足时由同一角色补题。
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>}
     */
    private function ensureRequirementQuestionCoverage(
        int|string $uniacid,
        int|string $id,
        array $agent,
        array $event,
        array $project,
        array $questions,
        array $result
    ): array {
        if (
            count($questions) >= 15
            || $this->questionRoundCount(intval($uniacid), intval($id)) > 0
        ) {
            return [$questions, $result];
        }

        $covered = implode('；', array_map(
            static fn(array $question): string => (string)($question['question'] ?? ''),
            $questions
        ));
        $objective = '首次资料收集的问题不足 15 个。请根据项目目的和生成类型，'
            . '补充尚未覆盖且会影响执行的必要问题，保持选择题优先；'
            . '已覆盖问题：' . ($covered !== '' ? $covered : '暂无') . '。';
        try {
            $agentServer = $this->container->get(AgentServer::class);
            $supplementResult = $agentServer->callAgent(
                $uniacid,
                $id,
                $agent,
                $objective,
                intval($event['id']),
                false
            );
            $supplement = $this->parseManagerResponse(
                (string)$supplementResult['content'],
                20
            );
            $supplementQuestions = $this->filterResolvedQuestions(
                $supplement['questions'],
                $project
            );
            $signatures = [];
            foreach ($questions as $question) {
                $signature = $this->questionSignature((string)($question['question'] ?? ''));
                if ($signature !== '') {
                    $signatures[$signature] = true;
                }
            }
            foreach ($supplementQuestions as $question) {
                $signature = $this->questionSignature((string)($question['question'] ?? ''));
                if ($signature === '' || isset($signatures[$signature])) {
                    continue;
                }
                $questions[] = $question;
                $signatures[$signature] = true;
                if (count($questions) >= 20) {
                    break;
                }
            }
            foreach (['prompt_tokens', 'completion_tokens', 'total_tokens'] as $usageKey) {
                $result['usage'][$usageKey] = intval($result['usage'][$usageKey] ?? 0)
                    + intval($supplementResult['usage'][$usageKey] ?? 0);
            }
        } catch (\Throwable $e) {
            LogServer::write(json_encode([
                'event' => 'project_requirements_question_supplement_failed',
                'project_id' => intval($id),
                'error' => mb_substr($e->getMessage(), 0, 500),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }
        return [$questions, $result];
    }

    /**
     * 在创意策划开始前确定质检类型；无法可靠区分时补一个用户确认问题。
     *
     * @param array<string, mixed> $project
     * @param array<string, mixed> $managerResult
     * @return array<string, mixed>
     */
    private function ensureCreativeTypeSelection(
        array $project,
        array $managerResult
    ): array {
        $projectMode = (string)($project['project_mode'] ?? '');
        $projectId = intval($project['id'] ?? 0);
        if ($projectMode === ProjectModeCatalog::SCRIPT) {
            $this->updateCreativeType(
                $projectId,
                CreativeQualityCatalog::SCRIPT_STORYBOARD
            );
            $managerResult['creative_type'] = CreativeQualityCatalog::SCRIPT_STORYBOARD;
            return $managerResult;
        }

        $creativeType = $this->projectCreativeType($project);
        if ($creativeType === '') {
            $creativeType = CreativeQualityCatalog::normalizeType(
                $managerResult['creative_type'] ?? '',
                $projectMode
            );
        }
        if ($creativeType !== '') {
            $this->updateCreativeType($projectId, $creativeType);
            $managerResult['creative_type'] = $creativeType;
            return $managerResult;
        }

        $questions = is_array($managerResult['questions'] ?? null)
            ? $managerResult['questions']
            : [];
        $hasTypeQuestion = false;
        foreach ($questions as $question) {
            if ((string)($question['id'] ?? '') === 'creative_type') {
                $hasTypeQuestion = true;
                break;
            }
        }
        if (!$hasTypeQuestion) {
            $questions = $this->normalizeQuestionItems(array_merge([
                [
                    'id' => 'creative_type',
                    'category' => '项目目标',
                    'question' => '本次创意策划主要交付哪一种内容？',
                    'multiple' => false,
                    'input_only' => false,
                    'allow_custom' => false,
                    'options' => [
                        [
                            'value' => CreativeQualityCatalog::PRODUCT_VISUAL,
                            'label' => '商品图/视频',
                        ],
                        [
                            'value' => CreativeQualityCatalog::PROMO_POSTER_VIDEO,
                            'label' => '宣传海报/视频',
                        ],
                        [
                            'value' => CreativeQualityCatalog::PRODUCT_EXPLAINER,
                            'label' => '产品介绍图/视频',
                        ],
                        [
                            'value' => CreativeQualityCatalog::SPATIAL_DESIGN,
                            'label' => '空间设计效果图/漫游',
                        ],
                        [
                            'value' => CreativeQualityCatalog::GENERAL_CREATIVE,
                            'label' => '通用创意图/视频',
                        ],
                    ],
                ],
            ], $questions), 20);
        }
        $managerResult['questions'] = $questions;
        $managerResult['decision'] = 'ask_user';
        return $managerResult;
    }

    private function updateCreativeType(int $projectId, string $creativeType): void
    {
        if ($projectId <= 0) {
            return;
        }
        $this->migrateLegacyQualityState($projectId);
        $project = AiworkProject::where('id', $projectId)->first();
        if (empty($project['id'])) {
            return;
        }
        $projectRow = $project->toArray();
        $output = ProjectParams::compactOutput(
            $this->decodeObject($projectRow['output_spec'] ?? '')
        );
        if ((string)($output['creative_type'] ?? '') !== $creativeType) {
            $output['creative_type'] = $creativeType;
            AiworkProject::where('id', $projectId)->update([
                'output_spec' => $this->encode($output),
            ]);
        }
        $state = $this->creativeQualityState($projectId);
        if ((string)($state['creative_type'] ?? '') !== $creativeType) {
            $state = $this->defaultQualityState();
            $state['creative_type'] = $creativeType;
            $this->saveQualityState($projectRow, $state);
        }
        $this->syncCreativeQualityAgent($projectRow, $creativeType);
    }

    /**
     * 一个项目只启用与已识别创意类型匹配的一个质检角色。
     *
     * @param array<string, mixed> $project
     */
    private function syncCreativeQualityAgent(array $project, string $creativeType): void
    {
        $projectId = intval($project['id'] ?? 0);
        $selectedRole = CreativeQualityCatalog::roleForType($creativeType);
        $qualityRoles = CreativeQualityCatalog::qualityRoles();
        if ($projectId <= 0 || $selectedRole === '' || $qualityRoles === []) {
            return;
        }

        AiworkProjectAgent::where('project_id', $projectId)
            ->whereIn('role_type', $qualityRoles)
            ->update(['status' => 1]);
        $selected = AiworkProjectAgent::where('project_id', $projectId)
            ->where('role_type', $selectedRole)
            ->first();
        if (!empty($selected['id'])) {
            AiworkProjectAgent::where('id', intval($selected['id']))
                ->update(['status' => 0]);
            return;
        }

        $definition = RoleCatalog::get($selectedRole);
        if ($definition === null) {
            return;
        }
        $models = $this->decodeObject($project['generation_models'] ?? '');
        $chat = is_array($models[VideoParams::PRODUCT_TYPE_CHAT] ?? null)
            ? $models[VideoParams::PRODUCT_TYPE_CHAT]
            : [];
        AiworkProjectAgent::insert([
            'project_id' => $projectId,
            'uniacid' => intval($project['uniacid'] ?? 0),
            'role_key' => (string)$definition['role_key'],
            'role_type' => (string)$definition['role_type'],
            'name' => (string)$definition['name'],
            'modal_id' => intval($chat['modal_id'] ?? 0),
            'version_id' => intval($chat['version_id'] ?? 0),
            'sort' => intval($definition['sort']),
            'status' => 0,
        ]);
    }

    /**
     * @param array<string, mixed> $project
     */
    private function projectCreativeType(array $project): string
    {
        $output = $this->decodeObject($project['output_spec'] ?? '');
        $creativeType = CreativeQualityCatalog::normalizeType(
            $output['creative_type'] ?? '',
            (string)($project['project_mode'] ?? '')
        );
        if ($creativeType !== '') {
            return $creativeType;
        }
        $brief = $this->decodeObject($project['brief'] ?? '');
        return CreativeQualityCatalog::typeFromLabel(
            (string)($brief['objective'] ?? '')
        );
    }

    /**
     * @param array<string, mixed> $patch
     */
    private function updateCreativeQualityState(int $projectId, array $patch): void
    {
        $project = AiworkProject::where('id', $projectId)->first();
        if (empty($project['id'])) {
            return;
        }
        $state = $this->creativeQualityState($projectId);
        foreach ($patch as $key => $value) {
            $state[$key] = $value;
        }
        $this->saveQualityState($project->toArray(), $state);
    }

    /**
     * 将旧项目 output_spec 中的质检运行状态迁移到独立状态表。
     */
    private function migrateLegacyQualityState(int $projectId): void
    {
        if ($projectId > 0) {
            $this->creativeQualityState($projectId);
        }
    }

    /**
     * @return array{creative_type: string, revision_count: int, pending_recheck: string, best_score: int, best_artifact_id: int, best_artifact_version: int, best_qa_event_id: int, recovery_artifact_id: int}
     */
    private function creativeQualityState(int $projectId): array
    {
        if ($projectId <= 0) {
            return $this->defaultQualityState();
        }
        $row = AiworkProjectQualityState::where('project_id', $projectId)->first();
        if (!empty($row['id'])) {
            return $this->normalizeQualityState($row->toArray());
        }
        $project = AiworkProject::where('id', $projectId)->first();
        if (empty($project['id'])) {
            return $this->defaultQualityState();
        }
        $projectRow = $project->toArray();
        $output = $this->decodeObject($projectRow['output_spec'] ?? '');
        $state = $this->legacyQualityState($projectRow, $output);
        if (
            $state['creative_type'] !== ''
            || $state['revision_count'] > 0
            || $state['pending_recheck'] !== ''
            || $state['best_artifact_id'] > 0
            || $state['recovery_artifact_id'] > 0
        ) {
            $this->saveQualityState($projectRow, $state);
        }
        $fixedOutput = ProjectParams::compactOutput($output);
        if ($fixedOutput !== $output) {
            AiworkProject::where('id', $projectId)->update([
                'output_spec' => $this->encode($fixedOutput),
            ]);
        }
        return $state;
    }

    /**
     * @param array<string, mixed> $project
     * @param array<string, mixed> $output
     * @return array{creative_type: string, revision_count: int, pending_recheck: string, best_score: int, best_artifact_id: int, best_artifact_version: int, best_qa_event_id: int, recovery_artifact_id: int}
     */
    private function legacyQualityState(array $project, array $output): array
    {
        $state = $this->defaultQualityState();
        $projectMode = (string)($project['project_mode'] ?? '');
        $pendingRecheck = CreativeQualityCatalog::normalizeType(
            $output['qa_pending_recheck'] ?? '',
            $projectMode
        );
        $creativeType = CreativeQualityCatalog::normalizeType(
            $output['creative_type'] ?? '',
            $projectMode
        );
        if ($creativeType === '') {
            $creativeType = $pendingRecheck;
        }
        $state['creative_type'] = $creativeType;
        $state['pending_recheck'] = $pendingRecheck;
        if ($creativeType === '') {
            return $state;
        }
        $counts = is_array($output['qa_revision_counts'] ?? null)
            ? $output['qa_revision_counts']
            : [];
        $state['revision_count'] = intval($counts[$creativeType] ?? 0);
        $history = is_array($output['qa_evaluation_history'] ?? null)
            ? $output['qa_evaluation_history']
            : [];
        foreach (is_array($history[$creativeType] ?? null)
            ? $history[$creativeType]
            : [] as $candidate) {
            if (is_array($candidate)) {
                $state = $this->selectBestQualityCandidate($state, $candidate);
            }
        }
        $recovery = is_array($output['qa_material_recovery'] ?? null)
            ? $output['qa_material_recovery']
            : [];
        if ($recovery !== []) {
            $state['recovery_artifact_id'] = intval(
                $recovery['qa_report_artifact_id'] ?? 0
            );
        }
        return $state;
    }

    /**
     * @param array<string, mixed> $project
     * @param array<string, mixed> $state
     */
    private function saveQualityState(array $project, array $state): void
    {
        $projectId = intval($project['id'] ?? 0);
        if ($projectId <= 0) {
            return;
        }
        $state = $this->normalizeQualityState($state);
        $row = AiworkProjectQualityState::where('project_id', $projectId)->first();
        if (!empty($row['id'])) {
            AiworkProjectQualityState::where('id', intval($row['id']))->update($state);
            return;
        }
        AiworkProjectQualityState::insert(array_merge($state, [
            'project_id' => $projectId,
            'uniacid' => intval($project['uniacid'] ?? 0),
        ]));
    }

    /**
     * @param array<string, mixed> $state
     * @return array{creative_type: string, revision_count: int, pending_recheck: string, best_score: int, best_artifact_id: int, best_artifact_version: int, best_qa_event_id: int, recovery_artifact_id: int}
     */
    private function normalizeQualityState(array $state): array
    {
        return [
            'creative_type' => CreativeQualityCatalog::normalizeType(
                $state['creative_type'] ?? ''
            ),
            'revision_count' => max(0, intval($state['revision_count'] ?? 0)),
            'pending_recheck' => CreativeQualityCatalog::normalizeType(
                $state['pending_recheck'] ?? ''
            ),
            'best_score' => max(0, min(100, intval($state['best_score'] ?? 0))),
            'best_artifact_id' => max(0, intval($state['best_artifact_id'] ?? 0)),
            'best_artifact_version' => max(
                0,
                intval($state['best_artifact_version'] ?? 0)
            ),
            'best_qa_event_id' => max(0, intval($state['best_qa_event_id'] ?? 0)),
            'recovery_artifact_id' => max(
                0,
                intval($state['recovery_artifact_id'] ?? 0)
            ),
        ];
    }

    /**
     * @return array{creative_type: string, revision_count: int, pending_recheck: string, best_score: int, best_artifact_id: int, best_artifact_version: int, best_qa_event_id: int, recovery_artifact_id: int}
     */
    private function defaultQualityState(): array
    {
        return [
            'creative_type' => '',
            'revision_count' => 0,
            'pending_recheck' => '',
            'best_score' => 0,
            'best_artifact_id' => 0,
            'best_artifact_version' => 0,
            'best_qa_event_id' => 0,
            'recovery_artifact_id' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $candidate
     * @return array<string, mixed>
     */
    private function selectBestQualityCandidate(array $state, array $candidate): array
    {
        $candidateScore = intval($candidate['score'] ?? 0);
        $candidateVersion = intval($candidate['evaluated_artifact_version'] ?? 0);
        $candidateEventId = intval($candidate['qa_event_id'] ?? 0);
        $currentScore = intval($state['best_score'] ?? 0);
        $currentVersion = intval($state['best_artifact_version'] ?? 0);
        $currentEventId = intval($state['best_qa_event_id'] ?? 0);
        $isBetter = $candidateScore > $currentScore
            || (
                $candidateScore === $currentScore
                && (
                    $candidateVersion > $currentVersion
                    || (
                        $candidateVersion === $currentVersion
                        && $candidateEventId > $currentEventId
                    )
                )
            );
        if (!$isBetter) {
            return $state;
        }
        $state['best_score'] = $candidateScore;
        $state['best_artifact_id'] = intval(
            $candidate['evaluated_artifact_id'] ?? 0
        );
        $state['best_artifact_version'] = $candidateVersion;
        $state['best_qa_event_id'] = $candidateEventId;
        return $state;
    }

    /**
     * @param array<string, mixed> $patch
     */
    private function updateOutputSpec(int $projectId, array $patch): void
    {
        if ($projectId <= 0 || $patch === []) {
            return;
        }
        $this->migrateLegacyQualityState($projectId);
        $project = AiworkProject::where('id', $projectId)->first();
        if (empty($project['id'])) {
            return;
        }
        $output = ProjectParams::compactOutput(
            $this->decodeObject($project['output_spec'] ?? '')
        );
        foreach ($patch as $key => $value) {
            $output[$key] = $value;
        }
        AiworkProject::where('id', $projectId)->update([
            'output_spec' => $this->encode($output),
        ]);
    }

    private function updateMediaRequirements(int $projectId, array $payload): bool
    {
        $patch = [];
        if (is_bool($payload['needs_image'] ?? null)) {
            $patch['needs_image'] = $payload['needs_image'];
        }
        if (is_bool($payload['needs_video'] ?? null)) {
            $patch['needs_video'] = $payload['needs_video'];
        }
        if ($patch === []) {
            return false;
        }
        $project = AiworkProject::where('id', $projectId)->first();
        if (empty($project['id'])) {
            return false;
        }
        if (
            !ProjectModeCatalog::includesImage((string)($project['project_mode'] ?? ''))
        ) {
            $patch['needs_image'] = false;
        }
        if (
            !ProjectModeCatalog::includesVideo((string)($project['project_mode'] ?? ''))
        ) {
            $patch['needs_video'] = false;
        }
        $this->updateOutputSpec($projectId, $patch);
        return true;
    }

    /**
     * 在创意策划或脚本分镜完成后插入对应质检任务。
     */
    private function scheduleCreativeQualityGateAfterRole(
        int $uniacid,
        int $projectId,
        array $agent,
        int $sourceEventId
    ): void {
        $roleType = (string)($agent['role_type'] ?? '');
        $project = $this->findProject($uniacid, $projectId);
        $projectMode = (string)($project['project_mode'] ?? '');
        $creativeType = $this->projectCreativeType($project);
        if ($creativeType === '') {
            return;
        }
        $output = $this->decodeObject($project['output_spec'] ?? '');
        if ((string)($output['creative_type'] ?? '') === '') {
            $this->updateCreativeType($projectId, $creativeType);
            $output['creative_type'] = $creativeType;
        }
        $qualityState = $this->creativeQualityState($projectId);
        if ((string)($qualityState['pending_recheck'] ?? '') !== '') {
            return;
        }

        $shouldSchedule = false;
        if (
            $roleType === RoleCatalog::CREATIVE_PLANNER
            && in_array($projectMode, [
                ProjectModeCatalog::IMAGE,
                ProjectModeCatalog::VIDEO,
            ], true)
            && $creativeType !== CreativeQualityCatalog::SCRIPT_STORYBOARD
        ) {
            $shouldSchedule = true;
        } elseif (
            $creativeType === CreativeQualityCatalog::SCRIPT_STORYBOARD
            && (
                (
                    ProjectModeCatalog::includesVideo($projectMode)
                    && $roleType === RoleCatalog::STORYBOARD_DIRECTOR
                )
                || (
                    $projectMode === ProjectModeCatalog::SCRIPT
                    && $roleType === RoleCatalog::SCRIPTWRITER
                )
            )
        ) {
            $shouldSchedule = true;
        }
        if (!$shouldSchedule) {
            return;
        }

        $this->createCreativeQualityTask(
            $uniacid,
            $projectId,
            $creativeType,
            $sourceEventId
        );
    }

    /**
     * 修订完成后自动回到原质检节点复审。
     */
    private function schedulePendingQualityRecheck(
        int $uniacid,
        int $projectId
    ): bool {
        $project = $this->findProject($uniacid, $projectId);
        $qualityState = $this->creativeQualityState($projectId);
        $creativeType = CreativeQualityCatalog::normalizeType(
            $qualityState['pending_recheck'] ?? '',
            (string)($project['project_mode'] ?? '')
        );
        if ($creativeType === '') {
            return false;
        }
        $hasQueuedTask = AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('status', ProjectParams::DISPATCH_TASK_QUEUED)
            ->exists();
        if ($hasQueuedTask) {
            return false;
        }

        $this->createCreativeQualityTask(
            $uniacid,
            $projectId,
            $creativeType,
            0
        );
        $this->updateCreativeQualityState($projectId, [
            'pending_recheck' => '',
        ]);
        return true;
    }

    private function createCreativeQualityTask(
        int $uniacid,
        int $projectId,
        string $creativeType,
        int $sourceEventId
    ): void {
        $qaRoleType = CreativeQualityCatalog::roleForType($creativeType);
        if ($qaRoleType === '') {
            return;
        }
        $agent = $this->findEnabledAgent($uniacid, $projectId, $qaRoleType);
        if (empty($agent['id'])) {
            LogServer::write(json_encode([
                'event' => 'creative_quality_role_missing',
                'project_id' => $projectId,
                'creative_type' => $creativeType,
                'role_type' => $qaRoleType,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
            return;
        }
        $exists = AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('role_key', (string)$agent['role_key'])
            ->whereIn('status', [
                ProjectParams::DISPATCH_TASK_QUEUED,
                ProjectParams::DISPATCH_TASK_RUNNING,
                ProjectParams::DISPATCH_TASK_DISPATCHING,
            ])
            ->exists();
        if ($exists) {
            return;
        }
        $definition = CreativeQualityCatalog::definition($creativeType);
        $this->createDispatchTask(
            $uniacid,
            $projectId,
            0,
            $agent,
            '按《' . (string)$definition['label'] . '》质检标准审核当前创意策划内容，'
                . '输出结构化问题和可直接执行的修订指令。',
            $sourceEventId,
            AgentTaskCatalog::roleSort((string)$agent['role_type']) * 100
        );
        AiworkProject::where('id', $projectId)->update([
            'next_role_id' => 0,
            'final_review_done' => 0,
        ]);
    }

    /**
     * 同一排序阶段的选角和场景美术并发调用模型，完成后再进入创意策划。
     */
    private function executeParallelPlanningTasksIfReady(
        int $uniacid,
        int $projectId
    ): bool {
        $tasks = AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('status', ProjectParams::DISPATCH_TASK_QUEUED)
            ->whereIn('role_key', [
                RoleCatalog::CASTING_CHARACTER,
                RoleCatalog::PRODUCTION_DESIGN,
            ])
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->toArray();
        if (count($tasks) < 2) {
            return false;
        }
        $parallelSort = intval($tasks[0]['sort']);
        $tasksByRole = [];
        foreach ($tasks as $task) {
            if (intval($task['sort']) !== $parallelSort) {
                continue;
            }
            $roleKey = (string)($task['role_key'] ?? '');
            if (!isset($tasksByRole[$roleKey])) {
                $tasksByRole[$roleKey] = $task;
            }
        }
        if (
            !isset($tasksByRole[RoleCatalog::CASTING_CHARACTER])
            || !isset($tasksByRole[RoleCatalog::PRODUCTION_DESIGN])
        ) {
            return false;
        }

        $jobs = [];
        foreach ($tasksByRole as $roleKey => $task) {
            $agent = AiworkProjectAgent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('role_key', $roleKey)
                ->where('status', 0)
                ->first();
            if (empty($agent['id'])) {
                return false;
            }
            $jobs[] = [
                'task' => $task,
                'agent' => RoleCatalog::decorateAgent($agent->toArray()),
            ];
        }
        if (count($jobs) < 2) {
            return false;
        }

        foreach ($jobs as &$job) {
            $taskId = intval($job['task']['id']);
            $agent = $job['agent'];
            AiworkProjectDispatchTask::where('id', $taskId)
                ->update(['status' => ProjectParams::DISPATCH_TASK_RUNNING]);
            $this->updateRunProgress($uniacid, $projectId, $agent, true);
            $event = $this->createRoleRunEvent(
                $uniacid,
                $projectId,
                $agent,
                $job['task'],
                false
            );
            AiworkProjectDispatchTask::where('id', $taskId)
                ->update(['event_id' => intval($event['id'])]);
            $job['event'] = $event;
            $job['started_at'] = microtime(true);
        }
        unset($job);

        $results = [];
        $parallel = new Parallel();
        foreach ($jobs as $job) {
            $taskId = intval($job['task']['id']);
            $parallel->add(function () use (
                &$results,
                $uniacid,
                $projectId,
                $job,
                $taskId
            ): void {
                try {
                    $agentServer = $this->container->get(AgentServer::class);
                    $results[$taskId] = [
                        'result' => $agentServer->callAgent(
                            $uniacid,
                            $projectId,
                            $job['agent'],
                            (string)$job['task']['objective'],
                            intval($job['event']['id']),
                            false
                        ),
                        'error' => null,
                    ];
                } catch (\Throwable $e) {
                    $results[$taskId] = [
                        'result' => null,
                        'error' => $e,
                    ];
                }
            }, (string)$taskId);
        }
        $parallel->wait();

        $firstError = null;
        foreach ($jobs as $job) {
            $taskId = intval($job['task']['id']);
            $response = $results[$taskId] ?? [
                'result' => null,
                'error' => new \RuntimeException('并行规划角色未返回结果'),
            ];
            try {
                if (($response['error'] ?? null) instanceof \Throwable) {
                    throw $response['error'];
                }
                $this->handleAgentTurnResult(
                    $uniacid,
                    $projectId,
                    $this->findProject($uniacid, $projectId),
                    $job['agent'],
                    $job['event'],
                    (array)$response['result'],
                    $job['task'],
                    false
                );
            } catch (\Throwable $e) {
                $this->handleRunFailure(
                    $uniacid,
                    $projectId,
                    $job['agent'],
                    $job['event'],
                    $job['task'],
                    $e,
                    floatval($job['started_at'])
                );
                $firstError ??= $e;
            }
        }

        $this->broadcastProjectUpdated(
            $uniacid,
            $this->serializeProject($this->findProject($uniacid, $projectId))
        );
        if ($firstError instanceof \Throwable) {
            throw $firstError;
        }
        return true;
    }

    /**
     * 保存质检结论，并决定放行下游任务还是退回修订。
     */
    private function finishCreativeQualityGate(
        int $uniacid,
        int $projectId,
        array $agent,
        array $event,
        ?array $dispatchTask,
        array $report,
        ?array $qualityArtifact
    ): void {
        $roleType = (string)($agent['role_type'] ?? '');
        $creativeType = CreativeQualityCatalog::typeForRole($roleType);
        if ($creativeType === '') {
            return;
        }
        $qualityState = $this->creativeQualityState($projectId);
        $currentRound = intval($qualityState['revision_count'] ?? 0);
        $historyEntry = [
            'score' => intval($report['score'] ?? 0),
            'result' => (string)($report['result'] ?? 'revise'),
            'evaluated_artifact_id' => intval(
                $report['evaluated_artifact_id'] ?? 0
            ),
            'evaluated_artifact_version' => intval(
                $report['evaluated_artifact_version'] ?? 0
            ),
            'qa_artifact_id' => intval($qualityArtifact['id'] ?? 0),
            'qa_artifact_version' => intval($qualityArtifact['version'] ?? 0),
            'qa_event_id' => intval($event['id'] ?? 0),
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $bestState = $this->selectBestQualityCandidate(
            $qualityState,
            $historyEntry
        );

        if ((string)($report['result'] ?? '') === 'pass') {
            $this->updateCreativeQualityState($projectId, [
                'creative_type' => $creativeType,
                'revision_count' => 0,
                'pending_recheck' => '',
                'best_score' => 0,
                'best_artifact_id' => 0,
                'best_artifact_version' => 0,
                'best_qa_event_id' => 0,
                'recovery_artifact_id' => 0,
            ]);
            $this->releaseQualityBlockedTasks($uniacid, $projectId);
            return;
        }

        $this->blockQualityDownstreamTasks(
            $uniacid,
            $projectId,
            intval($dispatchTask['sort'] ?? 0)
        );
        $nextRound = $currentRound + 1;
        if ($nextRound > CreativeQualityCatalog::MAX_REVISIONS) {
            $this->updateCreativeQualityState($projectId, [
                'creative_type' => $creativeType,
                'revision_count' => 0,
                'pending_recheck' => '',
                'best_score' => intval($bestState['best_score'] ?? 0),
                'best_artifact_id' => intval($bestState['best_artifact_id'] ?? 0),
                'best_artifact_version' => intval(
                    $bestState['best_artifact_version'] ?? 0
                ),
                'best_qa_event_id' => intval($bestState['best_qa_event_id'] ?? 0),
                'recovery_artifact_id' => 0,
            ]);
            $this->adoptHighestQualityArtifact(
                $uniacid,
                $projectId,
                $creativeType,
                [
                    'score' => intval($bestState['best_score'] ?? 0),
                    'evaluated_artifact_id' => intval(
                        $bestState['best_artifact_id'] ?? 0
                    ),
                    'evaluated_artifact_version' => intval(
                        $bestState['best_artifact_version'] ?? 0
                    ),
                    'qa_event_id' => intval($bestState['best_qa_event_id'] ?? 0),
                ],
                intval($event['id'] ?? 0),
                $report
            );
            return;
        }

        $this->updateCreativeQualityState($projectId, [
            'creative_type' => $creativeType,
            'revision_count' => $nextRound,
            'pending_recheck' => $creativeType,
            'best_score' => intval($bestState['best_score'] ?? 0),
            'best_artifact_id' => intval($bestState['best_artifact_id'] ?? 0),
            'best_artifact_version' => intval(
                $bestState['best_artifact_version'] ?? 0
            ),
            'best_qa_event_id' => intval($bestState['best_qa_event_id'] ?? 0),
        ]);
        $revisionRoles = $this->qualityRevisionRoles($report, $roleType);
        $hasMaterialRecovery = in_array(
            RoleCatalog::PROJECT_MANAGER,
            $revisionRoles,
            true
        );
        if ($hasMaterialRecovery) {
            $revisionRoles = [RoleCatalog::PROJECT_MANAGER];
            $this->updateCreativeQualityState($projectId, [
                'recovery_artifact_id' => intval($qualityArtifact['id'] ?? 0),
            ]);
        }
        $createdRevisionTasks = 0;
        foreach ($revisionRoles as $revisionRole) {
            $revisionAgent = $this->findEnabledAgent(
                $uniacid,
                $projectId,
                $revisionRole
            );
            if (empty($revisionAgent['id'])) {
                continue;
            }
            $this->createDispatchTask(
                $uniacid,
                $projectId,
                0,
                $revisionAgent,
                $this->qualityRevisionObjective($report, $revisionRole),
                intval($event['id'] ?? 0),
                AgentTaskCatalog::roleSort($revisionRole) * 100
            );
            $createdRevisionTasks++;
        }
        if ($createdRevisionTasks === 0) {
            $this->updateCreativeQualityState($projectId, [
                'pending_recheck' => '',
            ]);
            AiworkProject::where('id', $projectId)->update([
                'status' => ProjectParams::STATUS_WAITING_APPROVAL,
                'error' => '质检发现问题，但没有可用的策划角色执行修订',
            ]);
            $this->appendEvent($uniacid, $projectId, [
                'kind' => ProjectParams::EVENT_SYSTEM,
                'title' => '质检修订无法继续',
                'content' => '当前项目缺少可执行修订的策划角色，请启用角色或手动修改内容。',
                'status' => ProjectParams::EVENT_FAILED,
                'payload' => [
                    'creative_type' => $creativeType,
                    'qa_report_event_id' => intval($event['id'] ?? 0),
                ],
            ]);
            return;
        }
        AiworkProject::where('id', $projectId)->update([
            'next_role_id' => 0,
            'final_review_done' => 0,
            'status' => ProjectParams::STATUS_RUNNING,
            'error' => '',
        ]);
    }

    /**
     * 项目经理完成资料回收后，自动转交创意策划修订。
     */
    private function continueCreativeRevisionAfterMaterialRecovery(
        int $uniacid,
        int $projectId,
        int $sourceEventId
    ): bool {
        $project = $this->findProject($uniacid, $projectId);
        $qualityState = $this->creativeQualityState($projectId);
        $reportArtifactId = intval($qualityState['recovery_artifact_id'] ?? 0);
        if ($reportArtifactId <= 0) {
            return false;
        }
        $report = [];
        $reportArtifact = AiworkProjectArtifact::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('id', $reportArtifactId)
            ->first();
        if ($reportArtifact !== null) {
            $report = $this->decodeObject($reportArtifact['content_json'] ?? '');
        }
        if ($report === []) {
            $latestReport = AiworkProjectArtifact::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('artifact_type', CreativeQualityCatalog::ARTIFACT_TYPE)
                ->orderByDesc('id')
                ->first();
            if ($latestReport !== null) {
                $report = $this->decodeObject($latestReport['content_json'] ?? '');
            }
        }
        $pendingRecheck = (string)($qualityState['pending_recheck'] ?? '');
        $creativeType = CreativeQualityCatalog::normalizeType(
            $pendingRecheck !== ''
                ? $pendingRecheck
                : ($qualityState['creative_type'] ?? ''),
            (string)($project['project_mode'] ?? '')
        );
        $creativeAgent = $this->findEnabledAgent(
            $uniacid,
            $projectId,
            RoleCatalog::CREATIVE_PLANNER
        );
        if ($creativeType === '' || empty($creativeAgent['id'])) {
            return false;
        }

        $this->createDispatchTask(
            $uniacid,
            $projectId,
            0,
            $creativeAgent,
            $this->qualityRevisionObjective($report, RoleCatalog::CREATIVE_PLANNER),
            $sourceEventId,
            AgentTaskCatalog::roleSort(RoleCatalog::CREATIVE_PLANNER) * 100
        );
        $this->updateCreativeQualityState($projectId, [
            'recovery_artifact_id' => 0,
            'pending_recheck' => $creativeType,
        ]);
        $this->appendEvent($uniacid, $projectId, [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'title' => '资料补充完成，转交创意策划修订',
            'content' => '项目经理已完成必要资料确认，创意策划将按质检意见完成修订后提交复审。',
            'status' => ProjectParams::EVENT_DONE,
            'payload' => [
                'phase' => 'qa_material_recovery_completed',
                'creative_type' => $creativeType,
            ],
        ]);
        AiworkProject::where('id', $projectId)->update([
            'status' => ProjectParams::STATUS_RUNNING,
            'next_role_id' => 0,
            'error' => '',
        ]);
        return true;
    }

    /**
     * 质检次数达到上限后，复制历史最高分策划作为当前最终版本并继续流程。
     *
     * @param array<string, mixed> $best
     */
    private function adoptHighestQualityArtifact(
        int $uniacid,
        int $projectId,
        string $creativeType,
        array $best,
        int $sourceEventId,
        array $latestReport
    ): void {
        $adoptArtifactType = $creativeType === CreativeQualityCatalog::SCRIPT_STORYBOARD
            ? 'shot_list'
            : 'creative_brief';
        $artifactId = intval($best['evaluated_artifact_id'] ?? 0);
        $sourceArtifact = $artifactId > 0
            ? AiworkProjectArtifact::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('id', $artifactId)
                ->first()
            : null;
        if ($sourceArtifact === null) {
            $artifacts = $this->artifactServer->latest($projectId);
            $sourceArtifact = is_array($artifacts[$adoptArtifactType] ?? null)
                ? AiworkProjectArtifact::where('uniacid', $uniacid)
                    ->where('project_id', $projectId)
                    ->where('id', intval($artifacts[$adoptArtifactType]['id'] ?? 0))
                    ->first()
                : null;
        }

        $adoptedArtifact = null;
        $agent = $this->findEnabledAgent(
            $uniacid,
            $projectId,
            RoleCatalog::CREATIVE_PLANNER
        );
        if ($sourceArtifact !== null && !empty($agent['id'])) {
            $source = $sourceArtifact->toArray();
            $adoptedArtifact = $this->artifactServer->createRevision(
                $projectId,
                $uniacid,
                $agent,
                $adoptArtifactType,
                (string)($source['title'] ?? '创意策划')
                    . ' · 质检最高分采纳版本',
                (string)($source['content_md'] ?? ''),
                $sourceEventId,
                0,
                $this->decodeObject($source['content_json'] ?? ''),
                array_values(array_map(
                    'intval',
                    $this->decodeList($source['asset_ids'] ?? '[]')
                )),
                (string)($source['format'] ?? 'markdown')
            );
        }

        $unresolved = [];
        foreach (is_array($latestReport['issues'] ?? null)
            ? $latestReport['issues']
            : [] as $issue) {
            if (count($unresolved) >= 10) {
                break;
            }
            if (
                is_array($issue)
                && in_array((string)($issue['severity'] ?? ''), ['P0', 'P1'], true)
            ) {
                $unresolved[] = [
                    'severity' => (string)$issue['severity'],
                    'problem' => mb_substr(
                        (string)($issue['problem'] ?? ''),
                        0,
                        500
                    ),
                    'revision_instruction' => mb_substr(
                        (string)($issue['revision_instruction'] ?? ''),
                        0,
                        500
                    ),
                ];
            }
        }
        $fallback = [
            'creative_type' => $creativeType,
            'source_artifact_id' => intval(
                $best['evaluated_artifact_id']
                    ?? ($sourceArtifact['id'] ?? 0)
            ),
            'source_version' => intval(
                $best['evaluated_artifact_version']
                    ?? ($sourceArtifact['version'] ?? 0)
            ),
            'score' => intval($best['score'] ?? 0),
            'adopted_artifact_id' => intval($adoptedArtifact['id'] ?? 0),
            'adopted_version' => intval($adoptedArtifact['version'] ?? 0),
            'unresolved_issues' => $unresolved,
            'selected_at' => date('Y-m-d H:i:s'),
        ];
        $unresolvedText = implode("\n", array_map(
            static fn(array $issue): string =>
                '- [' . (string)$issue['severity'] . '] '
                . (string)$issue['problem']
                . '；建议：' . (string)$issue['revision_instruction'],
            $unresolved
        ));
        $this->updateCreativeQualityState($projectId, [
            'creative_type' => $creativeType,
            'revision_count' => 0,
            'pending_recheck' => '',
            'best_score' => 0,
            'best_artifact_id' => 0,
            'best_artifact_version' => 0,
            'best_qa_event_id' => 0,
            'recovery_artifact_id' => 0,
        ]);
        $this->releaseQualityBlockedTasks($uniacid, $projectId);
        AiworkProject::where('id', $projectId)->update([
            'status' => ProjectParams::STATUS_RUNNING,
            'next_role_id' => 0,
            'error' => '',
        ]);
        $this->appendEvent($uniacid, $projectId, [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'title' => '质检上限已采用最高分版本',
            'content' => '第二次质检仍未通过，系统已采用历史最高分的创意策划版本继续制作。'
                . '采纳版本：v' . intval($fallback['adopted_version'] ?: $fallback['source_version'])
                . '，质检得分：' . intval($fallback['score'])
                . '。未解决 P0/P1 问题：'
                . ($unresolvedText !== '' ? "\n" . $unresolvedText : '无'),
            'status' => ProjectParams::EVENT_DONE,
            'payload' => array_merge(
                ['phase' => 'qa_selected_fallback'],
                $fallback
            ),
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function qualityRevisionRoles(array $report, string $qaRoleType): array
    {
        $allowed = [
            RoleCatalog::PROJECT_MANAGER,
            RoleCatalog::CREATIVE_PLANNER,
            RoleCatalog::SCRIPTWRITER,
            RoleCatalog::CASTING_CHARACTER,
            RoleCatalog::PRODUCTION_DESIGN,
            RoleCatalog::STORYBOARD_DIRECTOR,
            RoleCatalog::PROMPT_TECHNICAL_DIRECTOR,
        ];
        $roles = [];
        foreach (is_array($report['issues'] ?? null) ? $report['issues'] : [] as $issue) {
            $role = (string)($issue['target_role_key'] ?? '');
            if (in_array($role, $allowed, true) && !in_array($role, $roles, true)) {
                $roles[] = $role;
            }
        }
        if ($roles === []) {
            $fallback = (string)($report['default_revision_role'] ?? '');
            if (
                in_array($fallback, $allowed, true)
                || (
                    $fallback !== ''
                    && RoleCatalog::get($fallback) !== null
                    && !CreativeQualityCatalog::isQualityRole($fallback)
                )
            ) {
                $roles[] = $fallback;
            }
        }
        if ($roles === []) {
            $roles[] = $qaRoleType === RoleCatalog::SCRIPT_STORYBOARD_QA
                ? RoleCatalog::SCRIPTWRITER
                : RoleCatalog::CREATIVE_PLANNER;
        }
        usort(
            $roles,
            static fn(string $left, string $right): int =>
                AgentTaskCatalog::roleSort($left) <=> AgentTaskCatalog::roleSort($right)
        );
        return $roles;
    }

    private function qualityRevisionObjective(array $report, string $roleType): string
    {
        $knownRoles = [
            RoleCatalog::PROJECT_MANAGER,
            RoleCatalog::CREATIVE_PLANNER,
            RoleCatalog::SCRIPTWRITER,
            RoleCatalog::CASTING_CHARACTER,
            RoleCatalog::PRODUCTION_DESIGN,
            RoleCatalog::STORYBOARD_DIRECTOR,
            RoleCatalog::PROMPT_TECHNICAL_DIRECTOR,
        ];
        $issues = [];
        foreach (is_array($report['issues'] ?? null) ? $report['issues'] : [] as $issue) {
            $target = (string)($issue['target_role_key'] ?? '');
            if (
                $target !== ''
                && $target !== $roleType
                && in_array($target, $knownRoles, true)
            ) {
                continue;
            }
            $issues[] = '[' . (string)($issue['severity'] ?? 'P1') . '] '
                . (string)($issue['location'] ?? '当前策划') . '：'
                . (string)($issue['problem'] ?? '')
                . '；期望：' . (string)($issue['expected'] ?? '')
                . '；修改：' . (string)($issue['revision_instruction'] ?? '');
        }
        $lead = $roleType === RoleCatalog::PROJECT_MANAGER
            ? "质检发现缺少用户已确认事实或存在口径冲突。请先向用户收集并确认这些问题，"
                . "不得让创意策划猜测或编造；资料完整后再明确后续修订要求。\n"
            : "根据质检意见修订本轮策划内容，不要引入未确认信息。\n";
        return $lead
            . "质检摘要：" . (string)($report['revision_brief'] ?? $report['summary'] ?? '')
            . "\n具体问题：\n" . implode("\n", $issues);
    }

    private function blockQualityDownstreamTasks(
        int $uniacid,
        int $projectId,
        int $qualityTaskSort
    ): void {
        AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('status', ProjectParams::DISPATCH_TASK_QUEUED)
            ->where('sort', '>', $qualityTaskSort)
            ->update([
                'status' => ProjectParams::DISPATCH_TASK_BLOCKED_BY_QA,
                'error' => '等待创意策划质检通过',
            ]);
    }

    private function releaseQualityBlockedTasks(int $uniacid, int $projectId): void
    {
        AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('status', ProjectParams::DISPATCH_TASK_BLOCKED_BY_QA)
            ->update([
                'status' => ProjectParams::DISPATCH_TASK_QUEUED,
                'error' => '',
            ]);
    }

    private function creativePreflightContext(int $projectId): string
    {
        $artifacts = $this->artifactServer->latest($projectId);
        $parts = [];
        foreach (['casting_sheet', 'character_bible', 'scenario_plan', 'prop_plan'] as $type) {
            $content = trim((string)($artifacts[$type]['content_md'] ?? ''));
            if ($content !== '') {
                $parts[] = '【' . $type . "】\n" . mb_substr($content, 0, 6000);
            }
        }
        return implode("\n\n", $parts);
    }

    private function shouldPreflightCreativeArtifact(string $roleType): bool
    {
        return !in_array($roleType, [
            RoleCatalog::DISPATCHER,
            RoleCatalog::PROJECT_MANAGER,
        ], true) && !CreativeQualityCatalog::isQualityRole($roleType);
    }

    /**
     * @param array<int, array{code: string, message: string, instruction: string}> $errors
     */
    private function creativePreflightFailureMarkdown(
        array $errors,
        bool $retryFailed
    ): string {
        $lines = [
            '# 生成前校验未通过',
            '',
            $retryFailed
                ? '原角色重做后仍未通过本地校验，产物不会进入质检。'
                : '本轮产物不会进入质检，系统将退回原角色带明确问题重做一次。',
        ];
        if ($errors !== []) {
            $lines[] = '';
            $lines[] = '## 必须修正';
            foreach ($errors as $error) {
                $lines[] = '- ' . (string)($error['message'] ?? '')
                    . '；处理要求：' . (string)($error['instruction'] ?? '');
            }
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<int, array{code: string, message: string, instruction: string}>|null $errors
     */
    private function creativePreflightErrorText(?array $errors): string
    {
        return mb_substr(implode('；', array_map(
            static fn(array $error): string => (string)($error['message'] ?? ''),
            $errors ?? []
        )), 0, 500);
    }

    /**
     * @param array<string, mixed>|null $dispatchTask
     */
    private function isCreativePreflightRetry(?array $dispatchTask): bool
    {
        return str_contains(
            (string)($dispatchTask['objective'] ?? ''),
            self::CREATIVE_PREFLIGHT_RETRY_MARKER
        );
    }

    /**
     * @param array<string, mixed> $agent
     * @param array<string, mixed> $event
     * @param array<string, mixed>|null $dispatchTask
     * @param array<int, array{code: string, message: string, instruction: string}> $errors
     */
    private function handleCreativePreflightFailure(
        int $uniacid,
        int $projectId,
        array $agent,
        array $event,
        ?array $dispatchTask,
        array $errors
    ): void {
        $requiresUserFacts = array_filter(
            $errors,
            static fn(array $error): bool =>
                str_starts_with((string)($error['code'] ?? ''), 'required_')
        ) !== [];
        if (!$this->isCreativePreflightRetry($dispatchTask) && !$requiresUserFacts) {
            $requirements = [];
            foreach ($errors as $error) {
                $requirements[] = '- ' . (string)($error['message'] ?? '')
                    . '；修正要求：' . (string)($error['instruction'] ?? '');
            }
            $this->createDispatchTask(
                $uniacid,
                $projectId,
                0,
                $agent,
                self::CREATIVE_PREFLIGHT_RETRY_MARKER
                    . "\n重新完成原岗位任务。必须修正以下本地校验问题：\n"
                    . implode("\n", $requirements),
                intval($event['id'] ?? 0),
                intval($dispatchTask['sort'] ?? AgentTaskCatalog::roleSort(
                    (string)($agent['role_type'] ?? '')
                ) * 100)
            );
            AiworkProject::where('id', $projectId)->update([
                'status' => ProjectParams::STATUS_RUNNING,
                'next_role_id' => 0,
                'error' => '',
            ]);
            $this->appendEvent($uniacid, $projectId, [
                'kind' => ProjectParams::EVENT_SYSTEM,
                'title' => '产物未进入质检，已自动重做',
                'content' => '本地预检发现可修正问题，原岗位将根据问题清单重新生成一次。',
                'status' => ProjectParams::EVENT_DONE,
                'payload' => [
                    'phase' => 'creative_preflight_retry',
                    'errors' => $errors,
                ],
            ]);
            return;
        }

        $this->blockQualityDownstreamTasks(
            $uniacid,
            $projectId,
            intval($dispatchTask['sort'] ?? 0)
        );
        $errorText = $this->creativePreflightErrorText($errors);
        AiworkProject::where('id', $projectId)->update([
            'status' => ProjectParams::STATUS_WAITING_APPROVAL,
            'next_role_id' => 0,
            'error' => $errorText,
        ]);
        $this->appendEvent($uniacid, $projectId, [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'title' => $requiresUserFacts
                ? '生成前缺少必备信息'
                : '生成前校验需要人工处理',
            'content' => (
                $requiresUserFacts
                    ? '项目缺少已确认的必备信息，产物已停止，不会进入质检。'
                    : '原岗位重做后仍未满足硬约束，产物已停止，不会进入质检。'
            )
                . ($errorText !== '' ? "\n" . $errorText : ''),
            'status' => ProjectParams::EVENT_FAILED,
            'payload' => [
                'phase' => $requiresUserFacts
                    ? 'creative_preflight_missing_facts'
                    : 'creative_preflight_blocked',
                'errors' => $errors,
            ],
        ]);
    }

    private function qualityEvaluatedArtifact(
        int $projectId,
        string $qaRoleType
    ): array {
        $artifacts = $this->artifactServer->latest($projectId);
        $order = $qaRoleType === RoleCatalog::SCRIPT_STORYBOARD_QA
            ? ['shot_list', 'script', 'creative_brief']
            : ['creative_brief', 'shot_list', 'script'];
        foreach ($order as $artifactType) {
            if (is_array($artifacts[$artifactType] ?? null)) {
                return $artifacts[$artifactType];
            }
        }
        return [];
    }

    private function qualityReportMarkdown(array $report): string
    {
        $lines = [
            '# ' . ((string)($report['result'] ?? '') === 'pass' ? '质检通过' : '质检需要优化'),
            '',
            '- 得分：' . intval($report['score'] ?? 0),
            '- 结论：' . (string)($report['summary'] ?? ''),
        ];
        if ((string)($report['detected_scope'] ?? '') !== '') {
            $lines[] = '- 自动识别空间范围：' . (string)$report['detected_scope'];
        }
        if ((string)($report['detected_profile'] ?? '') !== '') {
            $lines[] = '- 自动识别创意类型：' . (string)$report['detected_profile'];
        }
        $issues = is_array($report['issues'] ?? null) ? $report['issues'] : [];
        if ($issues !== []) {
            $lines[] = '';
            $lines[] = '## 待修改问题';
            foreach ($issues as $issue) {
                $lines[] = '- [' . (string)($issue['severity'] ?? 'P1') . '] '
                    . (string)($issue['location'] ?? '当前策划')
                    . '：'
                    . (string)($issue['problem'] ?? '')
                    . '；期望：' . (string)($issue['expected'] ?? '')
                    . '；修改：' . (string)($issue['revision_instruction'] ?? '');
            }
        }
        if ((string)($report['revision_brief'] ?? '') !== '') {
            $lines[] = '';
            $lines[] = '## 修订摘要';
            $lines[] = (string)$report['revision_brief'];
        }
        return implode("\n", $lines);
    }

    /**
     * 角色执行失败时统一关闭事件、dispatch task 和项目状态，再重新抛出异常供队列记录。
     */
    private function handleRunFailure(
        int|string $uniacid,
        int|string $id,
        array $agent,
        array $event,
        ?array $dispatchTask,
        \Throwable $e,
        float $stepStartedAt
    ): void {
        $message = mb_substr($e->getMessage(), 0, 500);
        LogServer::write(json_encode([
            'event' => 'project_step_failed',
            'project_id' => intval($id),
            'role' => (string)$agent['role_key'],
            'elapsed_seconds' => round(microtime(true) - $stepStartedAt, 3),
            'error_class' => get_class($e),
            'error' => $message,
            'pid' => getmypid(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        if (!empty($dispatchTask['id'])) {
            AiworkProjectDispatchTask::where('id', intval($dispatchTask['id']))
                ->update([
                    'status' => 'failed',
                    'error' => $message,
                    'finished_at' => date('Y-m-d H:i:s'),
                ]);
        }
        $failedPayload = $this->decodeObject($event['payload'] ?? '');
        $this->updateEvent(intval($uniacid), intval($id), intval($event['id']), [
            'title' => $agent['name'] . '执行失败',
            'content' => $message,
            'status' => ProjectParams::EVENT_FAILED,
            'payload' => array_merge($failedPayload, [
                'phase' => 'failed',
                'error' => $message,
                'failed_at' => date('Y-m-d H:i:s'),
            ]),
        ]);
        AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->update([
                'status' => ProjectParams::STATUS_FAILED,
                'error' => $message,
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
        $this->broadcastProjectUpdated(
            $uniacid,
            $this->serializeProject($this->findProject($uniacid, $id))
        );
    }

    /**
     * 编排项目下一步：
     * 检查运行状态、提交/等待任务、选择角色、创建事件、执行模型并处理结果。
     */
    private function runNextUnlocked(int|string $uniacid, int|string $id): void
    {
        // 1. 只处理运行中的项目，暂停、完成或失败的项目直接退出。
        $project = $this->findProject($uniacid, $id);
        if ((string)$project['status'] !== ProjectParams::STATUS_RUNNING) {
            return;
        }
        $project['chat_id'] = $this->ensureProjectChat($uniacid, $id);
        $this->cancelUnneededVideoTasks(intval($uniacid), intval($id), $project);

        // 2. 判断当前是否仍处于项目资料确认阶段。
        $requirementsGate = $this->shouldRunRequirementsGate($project);

        // 3. 已有媒体任务排队时先批量提交，避免重复选择角色。
        if (
            !$requirementsGate
            && $this->launchQueuedExecutionTasks(intval($uniacid), intval($id))
        ) {
            return;
        }

        // 4. 尚有岗位或媒体任务执行中时等待，不重复启动下一节点。
        if ($this->hasActiveProjectTasks(intval($uniacid), intval($id))) {
            return;
        }

        // 质检退回后的修订任务全部完成后，重新进入同一质检节点。
        if (
            !$requirementsGate
            && $this->schedulePendingQualityRecheck(intval($uniacid), intval($id))
        ) {
            return;
        }

        // 选角与场景美术在同一阶段并发执行，结果共同作为创意策划输入。
        if (
            !$requirementsGate
            && $this->executeParallelPlanningTasksIfReady(
                intval($uniacid),
                intval($id)
            )
        ) {
            return;
        }

        // 5. 选择本轮执行角色/调度任务；返回 null 表示项目已直接完成。
        $step = $this->prepareNextRunStep($uniacid, $id, $project, $requirementsGate);
        if ($step === null) {
            return;
        }
        $agent = $step['agent'];
        $dispatchTask = $step['dispatch_task'];
        $runObjective = $step['objective'];
        $isFinalReview = $step['is_final_review'];
        $isTargetedReply = $step['is_targeted_reply'];

        // 6. 更新进度、下一步角色及当前执行序号。
        $this->updateRunProgress($uniacid, $id, $agent, $isTargetedReply);

        // 7. 立即创建执行节点，并把节点 id 关联回 dispatch task。
        $event = $this->createRoleRunEvent(
            $uniacid,
            $id,
            $agent,
            $dispatchTask,
            $isFinalReview
        );
        $stepStartedAt = microtime(true);
        
        LogServer::write(json_encode([
            'event' => 'project_step_start',
            'project_id' => intval($id),
            'agent_id' => intval($agent['id']),
            'role' => (string)$agent['role_key'],
            'dispatch_task_id' => intval($dispatchTask['id'] ?? 0),
            'model_id' => intval($agent['modal_id']),
            'version_id' => intval($agent['version_id']),
            'objective' => mb_substr((string)($runObjective ?? ''), 0, 300),
            'pid' => getmypid(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');

        if (!empty($dispatchTask['id'])) {
            AiworkProjectDispatchTask::where('id', intval($dispatchTask['id']))->update(['event_id' => intval($event['id'])]);
        }

        try {
            // 8. 媒体执行任务直接投递到媒体队列，不调用角色对话模型。
            if ($this->executeMediaStepIfNeeded($uniacid, $id, $dispatchTask)) {
                $this->broadcastProjectUpdated(
                    $uniacid,
                    $this->serializeProject($this->findProject($uniacid, $id))
                );
                return;
            }

            // 9. 调用当前角色的对话模型。
            $agentServer = $this->container->get(AgentServer::class);
            $result = $agentServer->callAgent(
                $uniacid,
                $id,
                $agent,
                $runObjective,
                intval($event['id']),
                $isFinalReview
            );
            LogServer::write(json_encode([
                'event' => 'project_step_model_returned',
                'project_id' => intval($id),
                'role' => (string)$agent['role_key'],
                'elapsed_seconds' => round(microtime(true) - $stepStartedAt, 3),
                'total_tokens' => intval($result['usage']['total_tokens'] ?? 0),
                'model' => (string)$result['model'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');

            // 10. 调度员、经理、规划角色分别处理返回值并推进后续流程。
            $this->handleAgentTurnResult(
                $uniacid,
                $id,
                $project,
                $agent,
                $event,
                $result,
                $dispatchTask,
                $isFinalReview
            );
        } catch (\Throwable $e) {
            // 11. 统一记录失败状态并交给队列继续处理异常。
            $this->handleRunFailure(
                $uniacid,
                $id,
                $agent,
                $event,
                $dispatchTask,
                $e,
                $stepStartedAt
            );
            throw $e;
        }

        // 12. 广播本轮结束后的最新项目状态。
        $current = $this->findProject($uniacid, $id);
        $this->broadcastProjectUpdated($uniacid, $this->serializeProject($current));
    }


    private function completeProject(int|string $uniacid, int|string $id): void
    {
        AiworkProjectEvent::where('uniacid', intval($uniacid))
            ->where('project_id', intval($id))
            ->whereIn('kind', [
                ProjectParams::EVENT_AGENT_TASK,
                ProjectParams::EVENT_GENERATED_PRODUCT,
            ])
            ->where('status', ProjectParams::EVENT_RUNNING)
            ->update([
                'status' => ProjectParams::EVENT_DONE,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->update([
                'status' => ProjectParams::STATUS_COMPLETED,
                'progress' => 100,
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
        $this->appendEvent(intval($uniacid), intval($id), [
            'kind' => ProjectParams::EVENT_SYSTEM,
            'title' => '项目组执行完成',
            'content' => '全部角色已完成本轮协作，可继续在对话框补充意见。',
            'status' => ProjectParams::EVENT_DONE,
        ]);
        $this->broadcastProjectUpdated(
            $uniacid,
            $this->serializeProject($this->findProject($uniacid, $id))
        );
    }

    private function cancelUnneededVideoTasks(
        int $uniacid,
        int $projectId,
        array $project
    ): void {
        if ($this->projectNeedsVideo($project)) {
            return;
        }
        AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->whereIn('status', ['queued', 'waiting_approval'])
            ->whereIn('role_key', [
                RoleCatalog::STORYBOARD_DIRECTOR,
                RoleCatalog::SOUND_DIRECTOR,
                RoleCatalog::EDITOR_COMPOSITOR,
            ])
            ->update([
                'status' => 'cancelled',
                'error' => '本轮无视频任务，已跳过分镜、声音和剪辑阶段',
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
        AiworkProjectDispatchTask::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('status', 'queued')
            ->whereIn('task_type', [
                AgentTaskCatalog::VIDEO,
                AgentTaskCatalog::AUDIO,
                AgentTaskCatalog::SPEECH,
            ])
            ->update([
                'status' => 'cancelled',
                'error' => '本轮无视频任务，已取消视频与声音生成',
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function appendEvent(int|string $uniacid, int|string $projectId, array $event): array
    {
        $row = Db::transaction(function () use ($uniacid, $projectId, $event): array {
            $project = AiworkProject::where('uniacid', intval($uniacid))
                ->where('id', intval($projectId))
                ->lockForUpdate()
                ->first();
            if (empty($project['id'])) {
                StatusCode::ERR('项目组不存在');
            }
            $roleKey = (string)($event['role_key'] ?? '');
            $seq = intval($project['event_seq'] ?? 0) + 1;
            AiworkProject::where('id', intval($projectId))->update(['event_seq' => $seq]);
            $id = AiworkProjectEvent::insertGetId([
                'project_id' => intval($projectId),
                'uniacid' => intval($uniacid),
                'seq' => $seq,
                'kind' => (string)($event['kind'] ?? ProjectParams::EVENT_SYSTEM),
                'role_id' => intval($event['role_id'] ?? 0),
                'role_key' => $roleKey,
                'role_name' => (string)($event['role_name'] ?? ''),
                'title' => mb_substr((string)($event['title'] ?? ''), 0, 120),
                'content' => (string)($event['content'] ?? ''),
                'status' => (string)($event['status'] ?? ProjectParams::EVENT_QUEUED),
                'payload' => $this->encode($event['payload'] ?? []),
            ]);
            return AiworkProjectEvent::where('id', intval($id))->firstOrFail()->toArray();
        },3);

        $serialized = $this->serializeEvent($row);
        $this->broadcastEvent($uniacid, $projectId, $serialized);
        return $serialized;
    }

    public function updateEvent(int|string $uniacid, int|string $projectId, int $eventId, array $data): array
    {
        AiworkProjectEvent::where('uniacid', intval($uniacid))
            ->where('project_id', intval($projectId))
            ->where('id', $eventId)
            ->update([
                'title' => mb_substr((string)($data['title'] ?? ''), 0, 120),
                'content' => (string)($data['content'] ?? ''),
                'status' => (string)($data['status'] ?? ProjectParams::EVENT_RUNNING),
                'payload' => $this->encode($data['payload'] ?? []),
            ]);
        $row = AiworkProjectEvent::where('id', $eventId)->firstOrFail()->toArray();
        $serialized = $this->serializeEvent($row);
        $this->broadcastEvent($uniacid, $projectId, $serialized);
        return $serialized;
    }


    /**
     * 建立项目组角色
     */
    private function replaceAgents(int $projectId, int $uniacid, array $roles,array $model): void
    {
        AiworkProjectAgent::where('project_id', $projectId)->where('uniacid', $uniacid)->delete();
        $agents = [];
        foreach ($roles as $role) {
            if (CreativeQualityCatalog::isQualityRole((string)$role)) {
                continue;
            }
            $agent = RoleCatalog::get($role);
            if (empty($agent)) {
                continue;
            }
            $agent['modal_id'] = $model['modal_id'];
            $agent['version_id'] = $model['version_id'];
            $agents[] = $agent;
        }
        foreach ($agents as $agent) {
            AiworkProjectAgent::insert([
                'project_id' => $projectId,
                'uniacid' => $uniacid,
                'role_key' => $agent['role_key'],
                'role_type' => $agent['role_type'],
                'name' => $agent['name'],
                'modal_id' => $agent['modal_id'],
                'version_id' => $agent['version_id'],
                'sort' => $agent['sort'],
                'status' => 0,
            ]);
        }
    }

    public function findProject(int|string $uniacid, int|string $id): array
    {
        $project = AiworkProject::where('uniacid', intval($uniacid))
            ->where('id', intval($id))
            ->first();
        if (empty($project['id'])) {
            StatusCode::ERR('项目组不存在');
        }
        return $project->toArray();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAgents(int $uniacid, int $projectId): array
    {
        $project = AiworkProject::where('uniacid', $uniacid)
            ->where('id', $projectId)
            ->first();
        $selectedQualityRole = $project
            ? CreativeQualityCatalog::roleForType(
                $this->projectCreativeType($project->toArray())
            )
            : '';
        $rows = AiworkProjectAgent::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->toArray();
        $rows = array_values(array_filter(
            $rows,
            static function (array $row) use ($selectedQualityRole): bool {
                $roleType = (string)($row['role_type'] ?? '');
                if (!in_array($roleType, ProjectParams::ROLE_TYPES, true)) {
                    return false;
                }
                return !CreativeQualityCatalog::isQualityRole($roleType)
                    || $roleType === $selectedQualityRole;
            }
        ));
        return array_map(function (array $row): array {
            return RoleCatalog::decorateAgent($row);
        }, $rows);
    }

    private function findEnabledAgent(int $uniacid, int $projectId, string $roleType): ?array
    {
        $agent = AiworkProjectAgent::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('role_type', $roleType)
            ->where('status', 0)
            ->orderBy('sort')
            ->first();
        if (empty($agent['id'])) {
            return null;
        }
        return RoleCatalog::decorateAgent($agent->toArray());
    }

    private function createDispatchTask(
        int $uniacid,
        int $projectId,
        int $requestId,
        array $agent,
        string $objective,
        int $sourceEventId,
        int $sort,
        string $taskMode = AgentTaskCatalog::MODE_PLAN,
        string $taskType = '',
        int $sourceArtifactId = 0,
        int $sourceItemIndex = 0,
        int $productIndex = 0
    ): array {
        $catalogConfig = RoleCatalog::agentConfig((string)($agent['role_type'] ?? ''));
        $tools = $catalogConfig['allowed_tools'] ?? [];
        if (is_string($tools)) {
            $tools = $this->decodeList($tools);
        }
        $paidTools = [
            ProjectParams::TOOL_IMAGE_GENERATE,
            ProjectParams::TOOL_VIDEO_GENERATE,
            ProjectParams::TOOL_AUDIO_GENERATE,
            ProjectParams::TOOL_SPEECH_GENERATE,
            ProjectParams::TOOL_RENDER_SUBMIT,
        ];
        $requiresPaid = $taskMode === AgentTaskCatalog::MODE_EXECUTE
            && count(array_intersect($tools, $paidTools)) > 0;
        $id = AiworkProjectDispatchTask::insertGetId([
            'project_id' => $projectId,
            'uniacid' => $uniacid,
            'dispatch_request_id' => $requestId,
            'agent_id' => intval($agent['id']),
            'role_key' => (string)$agent['role_key'],
            'objective' => mb_substr($objective, 0, 40000),
            'depends_on' => '[]',
            'sort' => $sort,
            'status' => $requiresPaid ? 'waiting_approval' : 'queued',
            'task_mode' => $taskMode,
            'task_type' => $taskType,
            'source_artifact_id' => $sourceArtifactId,
            'source_item_index' => $sourceItemIndex,
            'product_index' => $productIndex,
            'requires_paid_generation' => $requiresPaid ? 1 : 0,
            'estimated_yuan' => 0,
        ]);
        return AiworkProjectDispatchTask::where('id', intval($id))->firstOrFail()->toArray();
    }

    private function createTasksFromTargets(
        int $uniacid,
        int $projectId,
        int $requestId,
        array $targets,
        int $sourceEventId
    ): array {
        $project = $this->findProject($uniacid, $projectId);
        $needsVideo = $this->projectNeedsVideo($project);
        $targets = $this->expandTargetsWithDependencies(
            $uniacid,
            $projectId,
            $targets,
            $needsVideo
        );
        if (
            $targets !== []
            && (
                $this->projectNeedsImage($project)
                || $needsVideo
            )
        ) {
            $hasPlanner = false;
            foreach ($targets as $target) {
                if ((string)($target['role_key'] ?? '') === RoleCatalog::PROMPT_TECHNICAL_DIRECTOR) {
                    $hasPlanner = true;
                    break;
                }
            }
            if (!$hasPlanner) {
                $planner = AiworkProjectAgent::where('uniacid', $uniacid)
                    ->where('project_id', $projectId)
                    ->where('role_key', RoleCatalog::PROMPT_TECHNICAL_DIRECTOR)
                    ->where('status', 0)
                    ->first();
                if (!empty($planner['id'])) {
                    $targets[] = [
                        'role_key' => RoleCatalog::PROMPT_TECHNICAL_DIRECTOR,
                        'role_name' => (string)($planner['name'] ?? '提示词技术导演'),
                        'objective' => '根据已确认目标生成可直接执行的媒体参数',
                    ];
                } else {
                    StatusCode::ERR('项目组缺少启用的提示词技术导演，无法生成媒体执行参数');
                }
            }
        }
        $tasks = [];
        $addedRoles = [];
        foreach ($targets as $target) {
            $agent = AiworkProjectAgent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('role_key', (string)$target['role_key'])
                ->where('status', 0)
                ->first();
            if (empty($agent['id'])) {
                continue;
            }
            $agentRow = RoleCatalog::decorateAgent($agent->toArray());
            if (
                AgentTaskCatalog::isExecutionOnlyRole((string)$agentRow['role_type'])
                || isset($addedRoles[(string)$agentRow['role_key']])
            ) {
                continue;
            }
            $addedRoles[(string)$agentRow['role_key']] = true;
            $tasks[] = $this->createDispatchTask(
                $uniacid,
                $projectId,
                $requestId,
                $agentRow,
                (string)($target['objective'] ?: ('根据用户消息更新' . $agentRow['name'] . '产物')),
                $sourceEventId,
                AgentTaskCatalog::roleSort((string)$agentRow['role_type']) * 100
            );
        }
        return $tasks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function materializeLatestExecutionPlan(
        int $uniacid,
        int $projectId,
        string $executorRoleType
    ): array {
        $artifacts = AiworkProjectArtifact::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->whereNotNull('content_json')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->toArray();
        foreach ($artifacts as $artifact) {
            $plan = $this->decodeObject($artifact['content_json'] ?? '');
            $items = is_array($plan['items'] ?? null) ? $plan['items'] : [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $taskType = (string)($item['task_type'] ?? '');
                if (!in_array($taskType, AgentTaskCatalog::EXECUTABLE_TYPES, true)) {
                    continue;
                }
                if (AgentTaskCatalog::executorRoleType($taskType) !== $executorRoleType) {
                    continue;
                }
                return $this->executionPlanServer->materialize(
                    $uniacid,
                    $projectId,
                    intval($artifact['id'])
                );
            }
        }
        return [];
    }

    private function expandTargetsWithDependencies(
        int $uniacid,
        int $projectId,
        array $targets,
        bool $needsVideo = true
    ): array {
        $expanded = [];
        $added = [];
        $latestArtifacts = $this->artifactServer->latest($projectId);
        $appendTarget = function (
            array $target
        ) use (
            &$appendTarget,
            &$expanded,
            &$added,
            $uniacid,
            $projectId,
            $latestArtifacts,
            $needsVideo
        ): void {
            $roleKey = (string)($target['role_key'] ?? '');
            if ($roleKey === '' || isset($added[$roleKey])) {
                return;
            }
            if (!$needsVideo && AgentTaskCatalog::roleRequiresVideo($roleKey)) {
                return;
            }
            $catalog = RoleCatalog::get($roleKey) ?? [];
            foreach ($catalog['dependencies'] ?? [] as $dependency) {
                if (in_array($dependency, [
                    RoleCatalog::DISPATCHER,
                    RoleCatalog::PROJECT_MANAGER,
                ], true)) {
                    continue;
                }
                if (!$needsVideo && AgentTaskCatalog::roleRequiresVideo((string)$dependency)) {
                    continue;
                }
                $dependencyCatalog = RoleCatalog::get((string)$dependency) ?? [];
                $hasArtifact = false;
                foreach ($dependencyCatalog['artifact_types'] ?? [] as $artifactType) {
                    if (isset($latestArtifacts[$artifactType])) {
                        $hasArtifact = true;
                        break;
                    }
                }
                if (!$hasArtifact && !isset($added[$dependency])) {
                    $agent = AiworkProjectAgent::where('uniacid', $uniacid)
                        ->where('project_id', $projectId)
                        ->where('role_key', $dependency)
                        ->where('status', 0)
                        ->first();
                    if (!empty($agent['id'])) {
                        $appendTarget([
                            'role_key' => $dependency,
                            'role_name' => (string)$agent['name'],
                            'objective' => '补齐依赖岗位产物，供后续修改使用',
                        ]);
                    }
                }
            }
            $added[$roleKey] = true;
            $expanded[] = $target;
        };
        foreach ($targets as $target) {
            $appendTarget($target);
        }
        return $expanded;
    }

    private function enrichAgent(array $agent): array
    {
        $roleType = (string)($agent['role_type'] ?? '');
        if ($roleType === '') {
            $roleType = (string)($agent['role_key'] ?? '');
        }
        $catalog = RoleCatalog::get($roleType);
        $presentation = $this->rolePresentation($roleType);
        $agent['group'] = (string)($catalog['group'] ?? '其他');
        $agent['required'] = (bool)($catalog['required'] ?? false);
        $agent['dependencies'] = $catalog['dependencies'] ?? [];
        $agent['artifact_types'] = $catalog['artifact_types'] ?? [];
        $agent['avatar'] = $presentation['role_avatar'];
        $agent['avatar_color'] = $presentation['role_color'];
        return $agent;
    }

    /**
     * @return array{role_avatar: string, role_color: string}
     */
    private function rolePresentation(string $roleKey): array
    {
        if ($roleKey === '') {
            return [
                'role_avatar' => '',
                'role_color' => RoleCatalog::DEFAULT_ROLE_COLOR,
            ];
        }
        return RoleCatalog::presentation($roleKey);
    }

    public function serializeProject(array $row): array
    {
        return [
            'id' => intval($row['id'] ?? 0),
            'schema_version' => intval($row['schema_version'] ?? ProjectParams::SCHEMA_VERSION),
            'workspace_id' => intval($row['workspace_id'] ?? 0),
            'chat_id' => intval($row['chat_id'] ?? 0),
            'project_mode' => (string)($row['project_mode'] ?? ProjectModeCatalog::VIDEO),
            'name' => (string)($row['name'] ?? ''),
            'brief' => $this->decodeObject($row['brief'] ?? ''),
            'output' => $this->decodeObject($row['output_spec'] ?? ''),
            'run_policy' => $this->decodeObject($row['run_policy'] ?? ''),
            'approval' => $this->decodeObject($row['approval_config'] ?? ''),
            'generation_models' => $this->decodeObject($row['generation_models'] ?? ''),
            'status' => (string)($row['status'] ?? ProjectParams::STATUS_DRAFT),
            'progress' => intval($row['progress'] ?? 0),
            'current_role_sort' => intval($row['current_role_sort'] ?? 0),
            'next_role_id' => intval($row['next_role_id'] ?? 0),
            'final_review_done' => intval($row['final_review_done'] ?? 0),
            'requirements_ready' => intval($row['requirements_ready'] ?? 0),
            'dynamic_scheduling' => intval($row['dynamic_scheduling'] ?? 0),
            'total_tokens' => intval($row['total_tokens'] ?? 0),
            'spent_yuan' => (float)($row['spent_yuan'] ?? 0),
            'error' => (string)($row['error'] ?? ''),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
            'started_at' => (string)($row['started_at'] ?? ''),
            'finished_at' => (string)($row['finished_at'] ?? ''),
        ];
    }

    public function serializeEvent(array $row): array
    {
        $roleKey = (string)($row['role_key'] ?? '');
        $presentation = $this->rolePresentation($roleKey);
        return [
            'id' => intval($row['id'] ?? 0),
            'uniacid' => intval($row['uniacid'] ?? 0),
            'project_id' => intval($row['project_id'] ?? 0),
            'seq' => intval($row['seq'] ?? 0),
            'kind' => (string)($row['kind'] ?? ProjectParams::EVENT_SYSTEM),
            'role_id' => intval($row['role_id'] ?? 0),
            'role_key' => $roleKey,
            'role_name' => (string)($row['role_name'] ?? ''),
            'role_avatar' => $presentation['role_avatar'],
            'role_color' => $presentation['role_color'],
            'title' => (string)($row['title'] ?? ''),
            'content' => (string)($row['content'] ?? ''),
            'status' => (string)($row['status'] ?? ProjectParams::EVENT_QUEUED),
            'payload' => $this->decodeObject($row['payload'] ?? ''),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    /**
     * 序列化生成资产时保留节点预览需要的路径、类型和名称。
     */
    public function serializeGeneratedAssetPayload(int|string $uniacid, array $asset): array
    {
        $path = (string)($asset['path'] ?? '');
        $url = $path !== ''
            ? $this->util->tomedia($uniacid, $path)
            : (string)($asset['url'] ?? '');
        $type = intval($asset['type'] ?? 0);
        return [
            'id' => intval($asset['id'] ?? 0),
            'name' => (string)($asset['name'] ?? ''),
            'path' => $path,
            'url' => $url,
            'type' => $type,
            'format' => (string)($asset['format'] ?? ''),
            'kind' => match ($type) {
                1 => 'video',
                2 => 'audio',
                default => 'image',
            },
        ];
    }

    /**
     * 读取调度任务中的“生成结果调整”元数据。
     */
    public function adjustmentMetadata(array $dispatchTask): array
    {
        $metadata = $this->decodeObject($dispatchTask['depends_on'] ?? '');
        return (string)($metadata['type'] ?? '') === 'generated_result_adjustment'
            ? $metadata
            : [];
    }

    /**
     * 从执行计划产物中读取当前任务对应的提示词。
     */
    public function executionSourcePrompt(
        int $uniacid,
        int $projectId,
        array $dispatchTask
    ): string {
        $artifactId = intval($dispatchTask['source_artifact_id'] ?? 0);
        if ($artifactId <= 0) {
            return '';
        }
        $artifact = AiworkProjectArtifact::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('id', $artifactId)
            ->first();
        if (empty($artifact['id'])) {
            return '';
        }
        $plan = $this->decodeObject($artifact['content_json'] ?? '');
        $items = is_array($plan['items'] ?? null) ? $plan['items'] : [];
        $item = $items[intval($dispatchTask['source_item_index'] ?? 0)] ?? null;
        $params = is_array($item['execution_params'] ?? null)
            ? $item['execution_params']
            : [];
        return trim((string)($params['prompt'] ?? ''));
    }

    /**
     * 组装调整提示词，自动带上当前生成结果和原始创作内容。
     */
    private function buildGeneratedAdjustmentPrompt(
        string $instruction,
        string $sourcePrompt,
        string $sourceContent,
        array $sourceAssets = []
    ): string {
        $parts = [
            '请保持当前生成结果的主体、风格和已确认内容，只执行下列定向调整。',
            '调整要求：' . trim($instruction),
        ];
        $assetReferences = $this->generatedAdjustmentAssetReferences($sourceAssets);
        if ($assetReferences !== '') {
            $parts[] = '当前结果素材：' . $assetReferences;
        }
        if ($sourcePrompt !== '') {
            $parts[] = '当前创作内容：' . mb_substr($sourcePrompt, 0, 3000);
        }
        if ($sourceContent !== '') {
            $parts[] = '当前结果说明：' . mb_substr($sourceContent, 0, 1500);
        }
        $parts[] = '重新生成时要保留未被要求修改的部分，并输出可直接替换当前节点的完整结果。';
        return implode("\n\n", $parts);
    }

    /**
     * 为当前结果素材生成生成接口可识别的引用标记。
     */
    private function generatedAdjustmentAssetReferences(array $assets): string
    {
        $counters = ['image' => 0, 'video' => 0, 'voice' => 0];
        $references = [];
        foreach ($assets as $asset) {
            $kind = (string)($asset['kind'] ?? '');
            $prefix = $kind === 'audio' ? 'voice' : $kind;
            if (!isset($counters[$prefix])) {
                continue;
            }
            $counters[$prefix]++;
            $references[] = '<<<' . $prefix . '_1_' . $counters[$prefix] . '>>>';
        }
        return implode('、', $references);
    }

    /**
     * 获取当前结果节点的素材，优先使用已落库的生成资产。
     *
     * @return array<int, array<string, mixed>>
     */
    private function generatedResultAssets(
        int|string $uniacid,
        array $payload,
        int|string $aiworkTaskId
    ): array {
        $assets = is_array($payload['assets'] ?? null)
            ? $payload['assets']
            : [];
        if ($assets === [] && $aiworkTaskId > 0) {
            $assets = AiworkAsset::where('uniacid', $uniacid)
                ->where('taskid', $aiworkTaskId)
                ->where('status', 1)
                ->orderBy('id')
                ->get()
                ->toArray();
        }

        return array_values(array_filter(array_map(
            function (mixed $asset) use ($uniacid): ?array {
                if (!is_array($asset)) {
                    return null;
                }
                $path = trim((string)($asset['path'] ?? ''));
                $url = trim((string)($asset['url'] ?? ''));
                if ($url === '' && $path !== '') {
                    $url = $this->util->tomedia($uniacid, $path);
                }
                if ($path === '' && $url === '') {
                    return null;
                }
                $type = intval($asset['type'] ?? 0);
                $format = (string)($asset['format'] ?? '');
                $kind = match ($type) {
                    1 => 'video',
                    2 => 'audio',
                    default => $this->assetKindFromLocation($path ?: $url, $format),
                };
                return [
                    'id' => intval($asset['id'] ?? 0),
                    'name' => trim((string)($asset['name'] ?? '当前生成结果')),
                    'path' => $path,
                    'url' => $url,
                    'kind' => $kind,
                    'format' => $format,
                ];
            },
            $assets
        )));
    }

    private function assetKindFromLocation(string $location, string $format): string
    {
        $normalizedFormat = strtolower(trim($format));
        if (in_array($normalizedFormat, ['mp4', 'mov', 'webm', 'mkv'], true)) {
            return 'video';
        }
        if (in_array($normalizedFormat, ['mp3', 'wav', 'ogg', 'pcm', 'm4a'], true)) {
            return 'audio';
        }
        $value = strtolower($location . ' ' . $format);
        if (preg_match('/\.(mp4|mov|webm|mkv)(\?|$|\s)/', $value)) {
            return 'video';
        }
        if (preg_match('/\.(mp3|wav|ogg|pcm|m4a)(\?|$|\s)/', $value)) {
            return 'audio';
        }
        return 'image';
    }


    public function broadcastEvent(int|string $uniacid, int|string $projectId, array $event): void
    {
        $this->broadcastToProjectAdmins($uniacid, 'aiwork.project.event', [
            'project_id' => intval($projectId),
            'event' => $event,
            'notice' => 'disabled',
        ]);
    }


    public function broadcastProjectUpdated(int|string $uniacid, array $project): void
    {
        $this->broadcastToProjectAdmins($uniacid, 'aiwork.project.updated', [
            'project' => $project,
            'notice' => 'disabled',
        ]);
    }

    /**
     * 发送ws消息
     */
    public function broadcastToProjectAdmins(int|string $uniacid, string $msgId, array $data): void
    {
        $adminIds = AppsAccount::where('uniacid', intval($uniacid))
            ->pluck('adminid')
            ->toArray();
        $adminIds = array_values(array_unique(array_filter(array_map('intval', $adminIds))));
        foreach ($adminIds as $adminId) {
            try {
                $fd = $this->wsServer->getFd(intval($uniacid), 'admin', $adminId);
                if ($fd > 0) {
                    $this->wsServer->send($fd, $msgId, $data);
                }
            } catch (\Throwable) {
                // WebSocket 离线不影响项目数据持久化。
            }
        }
    }

    private function estimateCost(int $uniacid, int $modalId, int $versionId, array $usage): float
    {
        if ($modalId <= 0 || $versionId <= 0) {
            return 0.0;
        }
        try {
            $input = $this->modalServer->getPrice($uniacid, $modalId, $versionId, 'free|in');
            $output = $this->modalServer->getPrice($uniacid, $modalId, $versionId, 'free|out');
            return round(
                (
                    intval($usage['prompt_tokens'] ?? 0) * (float)($input['price'] ?? 0)
                    + intval($usage['completion_tokens'] ?? 0) * (float)($output['price'] ?? 0)
                ) / 1000000,
                4
            );
        } catch (\Throwable) {
            return 0.0;
        }
    }

    private function modelOptions(int|string $uniacid, string $productType): array
    {
        $options = [];
        $defaultIndex = null;
        foreach ($this->modalServer->getModalLevel($uniacid, $productType) as $modal) {
            foreach ($modal['children'] ?? [] as $version) {
                if ($defaultIndex === null && !empty($version['ispreferred'])) {
                    $defaultIndex = count($options);
                }
                if ($defaultIndex === null && !empty($version['iscurrent'])) {
                    $defaultIndex = count($options);
                }
                $options[] = [
                    'value' => intval($modal['value']) . ':' . intval($version['value']),
                    'label' => (string)$modal['label'] . ' · ' . (string)$version['label'],
                    'modal_id' => intval($modal['value']),
                    'version_id' => intval($version['value']),
                    'model_label' => (string)$modal['label'],
                    'version_label' => (string)$version['label'],
                    'is_default' => false,
                    'iscurrent' => intval($version['iscurrent'] ?? 0),
                ];
            }
        }
        if ($options !== []) {
            $options[$defaultIndex ?? 0]['is_default'] = true;
        }
        return $options;
    }

    private function validateGenerationModels(
        int|string $uniacid,
        string $projectMode,
        array $models
    ): void
    {
        $requiredModels = ProjectModeCatalog::requiredModels($projectMode);
        foreach (ProjectParams::MODEL_PRODUCT_TYPES as $productType) {
            $selection = $models[$productType] ?? [];
            $modalId = intval($selection['modal_id'] ?? 0);
            $versionId = intval($selection['version_id'] ?? 0);
            $required = in_array($productType, $requiredModels, true);
            if (!$required && ($modalId <= 0 || $versionId <= 0)) {
                continue;
            }
            $modal = $this->modalServer->get($modalId);
            if ((string)($modal['type'] ?? '') !== $productType) {
                StatusCode::ERR('所选模型类型与' . $productType . '不匹配');
            }
            $version = array_find(
                $modal['versions'] ?? [],
                static fn(array $item): bool => intval($item['id'] ?? 0) === $versionId
            );
            if (empty($version['id'])) {
                StatusCode::ERR('所选模型版本不存在');
            }
        }
    }

    private function serializeAssetPayload(int|string $uniacid,array $asset): array
    {
        return [
            'url' => !empty($asset['path']) ? $this->util->tomedia($uniacid,$asset['path']) : '',
            'format' => (string)($asset['format'] ?? ''),
        ];
    }

    /**
     * @param array<int, string> $taskTypes
     * @return array<int, string>
     */
    public function configuredPlanningTaskTypes(array $project, array $taskTypes): array
    {
        if ($taskTypes === []) {
            return [];
        }
        $taskTypes = AgentTaskCatalog::filterPlanningTaskTypes(
            $taskTypes,
            $this->projectNeedsImage($project),
            $this->projectNeedsVideo($project)
        );
        if ($taskTypes === []) {
            return [];
        }
        $models = $this->decodeObject($project['generation_models'] ?? '');
        return array_values(array_filter(
            $taskTypes,
            static function (string $taskType) use ($models): bool {
                $productType = AgentTaskCatalog::productType($taskType);
                $model = is_array($models[$productType] ?? null)
                    ? $models[$productType]
                    : [];
                return intval($model['modal_id'] ?? 0) > 0
                    && intval($model['version_id'] ?? 0) > 0;
            }
        ));
    }

    public function projectNeedsImage(array $project): bool
    {
        if (!ProjectModeCatalog::includesImage((string)($project['project_mode'] ?? ''))) {
            return false;
        }
        $output = $this->decodeObject($project['output_spec'] ?? '');
        return !array_key_exists('needs_image', $output)
            || ProjectParams::toBoolCompat($output['needs_image']);
    }

    public function projectNeedsVideo(array $project): bool
    {
        if (!ProjectModeCatalog::includesVideo((string)($project['project_mode'] ?? ''))) {
            return false;
        }
        $output = $this->decodeObject($project['output_spec'] ?? '');
        return !array_key_exists('needs_video', $output)
            || ProjectParams::toBoolCompat($output['needs_video']);
    }

    private function hydrateEventAssets(array $event): array
    {
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $assets = [];
        if (!empty($payload['assets'])) {
            $assets = $payload['assets'];
        }
        if(empty($assets)) {
            return $event;
        }
        $payload['assets'] = array_map(
            fn(array $asset): array => $this->serializeGeneratedAssetPayload(
                $event['uniacid'],
                $asset
            ),
            $assets
        );
        return $event;
    }

    public function encode(mixed $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? '{}' : $json;
    }

    public function decodeObject(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = json_decode((string)$value, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function decodeList(mixed $value): array
    {
        $decoded = $this->decodeObject($value);
        return array_values(array_filter(array_map('strval', $decoded)));
    }



    private function normalizeMessageAssets(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!is_array($value)) {
            return [];
        }
        $assets = [];
        foreach (array_slice($value, 0, 6) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $path = trim((string)($item['path'] ?? ''));
            $url = trim((string)($item['url'] ?? ''));
            if ($path === '' && $url === '') {
                continue;
            }
            $assets[] = [
                'id' => intval($item['id'] ?? 0),
                'name' => mb_substr(trim((string)($item['name'] ?? '图片')), 0, 255),
                'path' => $path,
                'url' => $url,
                'type' => intval($item['type'] ?? 0),
            ];
        }
        return $assets;
    }

    private function appendBriefMaterials(
        int $uniacid,
        int $projectId,
        array $resolvedQuestions
    ): void {
        if ($resolvedQuestions === []) {
            return;
        }
        $project = AiworkProject::where('uniacid', $uniacid)
            ->where('id', $projectId)
            ->first();
        if (empty($project['id'])) {
            return;
        }
        $brief = $this->decodeObject($project['brief'] ?? '');
        $materials = is_array($brief['materials'] ?? null) ? $brief['materials'] : [];
        $materialIndexes = [];
        foreach ($materials as $index => $material) {
            if (!is_array($material)) {
                continue;
            }
            $signature = $this->questionSignature((string)($material['question'] ?? ''));
            if ($signature !== '') {
                $materialIndexes[$signature] = $index;
            }
        }
        foreach ($resolvedQuestions as $resolved) {
            $signature = $this->questionSignature((string)$resolved['question']);
            if ($signature === '') {
                continue;
            }
            $previousAnswers = [];
            if (isset($materialIndexes[$signature])) {
                $index = $materialIndexes[$signature];
                $previous = is_array($materials[$index] ?? null) ? $materials[$index] : [];
                $previousAnswers = is_array($previous['answers'] ?? null)
                    ? array_values(array_map('strval', $previous['answers']))
                    : [];
                $materials[$index] = $resolved;
            } else {
                $materials[] = $resolved;
                $materialIndexes[$signature] = array_key_last($materials);
            }
            $answers = $resolved['answers'];
            $category = (string)$resolved['category'];
            $question = (string)$resolved['question'];
            if ((string)($resolved['question_id'] ?? '') === 'creative_type') {
                foreach ($answers as $answer) {
                    $creativeType = CreativeQualityCatalog::typeFromLabel(
                        (string)$answer
                    );
                    if ($creativeType !== '') {
                        $this->updateCreativeType($projectId, $creativeType);
                        break;
                    }
                }
            }
            if ($category === '受众') {
                $brief['audience'] = implode('、', $answers);
            } elseif (
                $category === '交付'
                && str_contains($question, '平台')
            ) {
                $brief['platform'] = implode('、', $answers);
            } elseif (
                $category === '视觉'
                && str_contains($question, '风格')
            ) {
                $brief['style'] = implode('、', $answers);
            } elseif (
                $category === '项目目标'
                && (str_contains($question, '目标') || str_contains($question, '用途'))
            ) {
                $brief['objective'] = implode('、', $answers);
            } elseif ($category === '合规') {
                $constraints = is_array($brief['constraints'] ?? null)
                    ? $brief['constraints']
                    : [];
                if ($previousAnswers !== []) {
                    $constraints = array_values(array_filter(
                        $constraints,
                        static fn(mixed $answer): bool =>
                            !in_array((string)$answer, $previousAnswers, true)
                    ));
                }
                foreach ($answers as $answer) {
                    if ($answer !== '暂无额外限制' && !in_array($answer, $constraints, true)) {
                        $constraints[] = $answer;
                    }
                }
                $brief['constraints'] = array_values($constraints);
            }
        }
        $brief['materials'] = array_slice($materials, -200);
        AiworkProject::where('id', $projectId)->update([
            'brief' => $this->encode($brief),
        ]);
    }

    private function questionSignature(string $question): string
    {
        $question = mb_strtolower(trim($question));
        return preg_replace('/[\s\p{P}\p{S}]+/u', '', $question) ?: '';
    }

    private function parseManagerResponse(string $content, int $questionLimit = 20): array
    {
        $decoded = $this->decodeJsonCandidate($content);
        if (is_array($decoded)) {
            $mediaRequirements = $this->extractMediaRequirements($decoded);
            $questions = $this->normalizeQuestionItems(
                isset($decoded['questions']) && is_array($decoded['questions'])
                    ? $decoded['questions']
                    : [],
                $questionLimit
            );
            return [
                'decision' => (string)($decoded['decision'] ?? ($questions !== [] ? 'ask_user' : 'continue')),
                'summary' => trim((string)($decoded['summary'] ?? '')),
                'questions' => $questions,
                'targets' => $this->normalizeDispatchTargets(
                    $decoded['selected_roles'] ?? $decoded['targets'] ?? []
                ),
                'creative_type' => CreativeQualityCatalog::normalizeType(
                    $decoded['creative_type'] ?? ''
                ),
                'needs_image' => $mediaRequirements['needs_image'],
                'needs_video' => $mediaRequirements['needs_video'],
            ];
        }

        $questions = $this->extractQuestions($content, $questionLimit);
        return [
            'decision' => $questions !== [] ? 'ask_user' : 'continue',
            'summary' => $this->stripQuestionBlock($content),
            'questions' => $questions,
            'targets' => [],
            'creative_type' => '',
            'needs_image' => null,
            'needs_video' => null,
        ];
    }

    private function parseDispatcherResponse(string $content): array
    {
        $decoded = $this->decodeJsonCandidate($content);
        if (!is_array($decoded)) {
            return [
                'decision' => 'ask_user',
                'intent' => 'ask',
                'summary' => '调度员无法解析这条消息，请确认需要修改的岗位和内容。',
                'targets' => [],
                'needs_image' => null,
                'needs_video' => null,
                'questions' => [[
                    'id' => 'dispatch_target',
                    'category' => '调度',
                    'question' => '这条修改主要交给哪个岗位处理？',
                    'multiple' => true,
                    'options' => $this->dispatchRoleOptions('dispatch_target'),
                ]],
            ];
        }
        $mediaRequirements = $this->extractMediaRequirements($decoded);
        return [
            'decision' => (string)($decoded['decision'] ?? 'dispatch'),
            'intent' => (string)($decoded['intent'] ?? 'revise'),
            'summary' => trim((string)($decoded['summary'] ?? '')),
            'targets' => $this->normalizeDispatchTargets($decoded['targets'] ?? []),
            'questions' => $this->normalizeQuestionItems(
                isset($decoded['questions']) && is_array($decoded['questions'])
                    ? $decoded['questions']
                    : [],
                5
            ),
            'needs_image' => $mediaRequirements['needs_image'],
            'needs_video' => $mediaRequirements['needs_video'],
        ];
    }

    /**
     * @return array{needs_image: ?bool, needs_video: ?bool}
     */
    private function extractMediaRequirements(array $payload): array
    {
        $needsImage = $this->nullableBool($payload['needs_image'] ?? null);
        $needsVideo = $this->nullableBool($payload['needs_video'] ?? null);
        $types = $payload['deliverable_types'] ?? $payload['media_types'] ?? null;
        if (is_array($types) && ($needsImage === null || $needsVideo === null)) {
            $normalized = array_map(
                static fn(mixed $type): string => strtolower(trim((string)$type)),
                $types
            );
            $hasImage = in_array('image', $normalized, true);
            $hasVideo = in_array('video', $normalized, true);
            if ($hasImage || $hasVideo) {
                $needsImage ??= $hasImage;
                $needsVideo ??= $hasVideo;
            }
        }
        return [
            'needs_image' => $needsImage,
            'needs_video' => $needsVideo,
        ];
    }

    private function nullableBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return intval($value) === 1;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));
        if (in_array($value, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($value, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return null;
    }

    private function normalizeDispatchTargets(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $targets = [];
        foreach (array_slice($value, 0, 12) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $roleKey = trim((string)($item['role_key'] ?? $item['role_type'] ?? ''));
            if ($roleKey === '' || in_array($roleKey, [
                RoleCatalog::DISPATCHER,
                RoleCatalog::PROJECT_MANAGER,
            ], true) || CreativeQualityCatalog::isQualityRole($roleKey)
                || !in_array($roleKey, ProjectParams::ROLE_TYPES, true)) {
                continue;
            }
            $targets[] = [
                'role_key' => $roleKey,
                'role_name' => (string)((RoleCatalog::get($roleKey) ?? [])['name'] ?? $roleKey),
                'objective' => mb_substr(
                    trim((string)($item['objective'] ?? $item['task'] ?? '')),
                    0,
                    4000
                ),
            ];
        }
        return $targets;
    }

    private function dispatchRoleOptions(string $prefix): array
    {
        $options = [];
        foreach (RoleCatalog::definitions() as $key => $definition) {
            if (in_array($key, [
                RoleCatalog::DISPATCHER,
                RoleCatalog::PROJECT_MANAGER,
            ], true) || CreativeQualityCatalog::isQualityRole($key)) {
                continue;
            }
            $options[] = [
                'value' => $prefix . '_' . $key,
                'label' => (string)$definition['name'],
            ];
        }
        return $options;
    }

    private function extractQuestions(string $content, int $limit = 20): array
    {
        if (!preg_match('/<project_questions>\s*(.*?)\s*<\/project_questions>/s', $content, $matches)) {
            return [];
        }
        $decoded = $this->decodeJsonCandidate((string)$matches[1]);
        if (!is_array($decoded)) {
            return [];
        }
        $items = isset($decoded['questions']) && is_array($decoded['questions'])
            ? $decoded['questions']
            : $decoded;
        return $this->normalizeQuestionItems($items, $limit);
    }

    private function normalizeQuestionItems(array $items, int $limit = 20): array
    {
        if (!array_is_list($items)) {
            return [];
        }

        $questions = [];
        $questionIds = [];
        foreach (array_slice($items, 0, max(1, $limit)) as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $question = mb_substr(trim((string)($item['question'] ?? '')), 0, 500);
            if ($question === '') {
                continue;
            }
            $options = [];
            $rawOptions = is_array($item['options'] ?? null) ? $item['options'] : [];
            foreach (array_slice($rawOptions, 0, 6) as $optionIndex => $option) {
                if (is_array($option)) {
                    $label = trim((string)($option['label'] ?? $option['name'] ?? ''));
                    $value = trim((string)($option['value'] ?? $option['id'] ?? ''));
                } else {
                    $label = trim((string)$option);
                    $value = '';
                }
                if ($label === '') {
                    continue;
                }
                if ($value === '') {
                    $value = 'option_' . ($optionIndex + 1);
                }
                $options[] = [
                    'value' => mb_substr($value, 0, 80),
                    'label' => mb_substr($label, 0, 300),
                ];
            }
            $allowCustom = array_key_exists('allow_custom', $item)
                ? !empty($item['allow_custom'])
                : true;
            $inputOnly = !empty($item['input_only'])
                || in_array(
                    strtolower(trim((string)($item['type'] ?? $item['input_type'] ?? ''))),
                    ['text', 'input', 'textarea'],
                    true
                );
            if ($inputOnly) {
                $options = [];
                $allowCustom = true;
            }
            if ($options === [] && !$allowCustom) {
                continue;
            }
            $questionId = mb_substr(
                trim((string)($item['id'] ?? ('q' . ($index + 1)))),
                0,
                40
            );
            if ($questionId === '' || isset($questionIds[$questionId])) {
                $questionId = 'q' . ($index + 1);
            }
            $questionIds[$questionId] = true;
            $questions[] = [
                'id' => $questionId,
                'category' => mb_substr(
                    trim((string)($item['category'] ?? $item['group'] ?? '其他')),
                    0,
                    60
                ),
                'question' => $question,
                'multiple' => !empty($item['multiple']),
                'options' => $options,
                'input_only' => $inputOnly,
                'allow_custom' => $allowCustom,
                'input_placeholder' => mb_substr(
                    trim((string)($item['input_placeholder'] ?? '可直接填写具体内容')),
                    0,
                    120
                ),
            ];
        }
        return $questions;
    }

    private function decodeJsonCandidate(string $content): ?array
    {
        $json = trim($content);
        $json = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $json) ?: $json;
        $decoded = json_decode($json, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $start = strpos($json, '{');
        $end = strrpos($json, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $decoded = json_decode(substr($json, $start, $end - $start + 1), true);
        return is_array($decoded) ? $decoded : null;
    }

    private function filterResolvedQuestions(array $questions, array $project): array
    {
        $brief = $this->decodeObject($project['brief'] ?? '');
        $resolved = [];
        foreach ($brief['materials'] ?? [] as $material) {
            if (!is_array($material)) {
                continue;
            }
            $signature = $this->questionSignature((string)($material['question'] ?? ''));
            if ($signature !== '') {
                $resolved[$signature] = true;
            }
        }
        $result = [];
        $seen = [];
        foreach ($questions as $question) {
            $signature = $this->questionSignature((string)($question['question'] ?? ''));
            if ($signature === '' || isset($resolved[$signature]) || isset($seen[$signature])) {
                continue;
            }
            $seen[$signature] = true;
            $result[] = $question;
        }
        return $result;
    }

    private function limitQuestionRounds(
        array $questions,
        int $uniacid,
        int $projectId,
        int $maxQuestions = 5
    ): array {
        if ($questions === [] || $this->questionRoundCount($uniacid, $projectId) >= 2) {
            return [];
        }
        return array_slice($questions, 0, max(1, $maxQuestions));
    }

    private function questionRoundCount(int $uniacid, int $projectId): int
    {
        $events = AiworkProjectEvent::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->toArray();
        $count = 0;
        foreach ($events as $event) {
            $kind = (string)($event['kind'] ?? '');
            if ($kind === ProjectParams::EVENT_QUESTION) {
                $count++;
                continue;
            }
            if ($kind !== ProjectParams::EVENT_USER_MESSAGE) {
                continue;
            }
            $payload = $this->decodeObject($event['payload'] ?? '');
            if (empty($payload['is_material'])) {
                break;
            }
        }
        return $count;
    }

    private function stripQuestionBlock(string $content): string
    {
        $content = preg_replace(
            '/<project_questions>.*?<\/project_questions>/s',
            '',
            $content
        ) ?: $content;
        return trim($content);
    }

    private function normalizeAnswers(mixed $value, array $questions): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($questions as $question) {
            $questionId = (string)($question['id'] ?? '');
            if (!isset($value[$questionId])) {
                continue;
            }
            $selected = $value[$questionId];
            if (!is_array($selected)) {
                $selected = [$selected];
            }
            $selected = array_values(array_unique(array_filter(
                array_map(static fn(mixed $item): string => trim((string)$item), $selected),
                static fn(string $item): bool => $item !== ''
            )));
            if ($selected !== []) {
                $result[$questionId] = $selected;
            }
        }
        return $result;
    }
}
