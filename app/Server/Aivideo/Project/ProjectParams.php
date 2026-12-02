<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

use App\Common\StatusCode;
use App\Server\Aivideo\VideoParams;

/**
 * AI 项目组参数契约。
 *
 * 这里同时服务于 HTTP 入参、数据库快照和模型输出校验，
 * 避免前端、队列任务与后续 Agent 工具各自维护一套规则。
 */
final class ProjectParams
{
    public const SCHEMA_VERSION = 1;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_RUNNING = 'running';
    public const STATUS_WAITING_APPROVAL = 'waiting_approval';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_STOPPED = 'stopped';

    public const EVENT_USER_MESSAGE = 'user_message';
    public const EVENT_AGENT_TASK = 'agent_task';
    public const EVENT_DISPATCHER_MESSAGE = 'dispatcher_message';
    public const EVENT_DISPATCH_TASK = 'dispatch_task';
    public const EVENT_GENERATION_APPROVAL = 'generation_approval';
    public const EVENT_GENERATED_PRODUCT = 'generated_product';
    public const EVENT_QUESTION = 'question';
    public const EVENT_SYSTEM = 'system';

    public const EVENT_QUEUED = 'queued';
    public const EVENT_RUNNING = 'running';
    public const EVENT_DONE = 'done';
    public const EVENT_FAILED = 'failed';

    public const TOOL_CONTEXT_READ = 'context.read';
    public const TOOL_ARTIFACT_READ = 'artifact.read';
    public const TOOL_ASSET_LIST = 'asset.list';
    public const TOOL_IMAGE_GENERATE = 'media.image.generate';
    public const TOOL_VIDEO_GENERATE = 'media.video.generate';
    public const TOOL_AUDIO_GENERATE = 'media.audio.generate';
    public const TOOL_SPEECH_GENERATE = 'media.speech.generate';
    public const TOOL_APPROVAL_REQUEST = 'approval.request';
    public const TOOL_RENDER_SUBMIT = 'render.submit';

    public const ALLOWED_TOOLS = [
        self::TOOL_CONTEXT_READ,
        self::TOOL_ARTIFACT_READ,
        self::TOOL_ASSET_LIST,
        self::TOOL_IMAGE_GENERATE,
        self::TOOL_VIDEO_GENERATE,
        self::TOOL_AUDIO_GENERATE,
        self::TOOL_SPEECH_GENERATE,
        self::TOOL_APPROVAL_REQUEST,
        self::TOOL_RENDER_SUBMIT,
    ];

    public const ROLE_TYPES = [
        RoleCatalog::DISPATCHER,
        RoleCatalog::PROJECT_MANAGER,
        RoleCatalog::CREATIVE_PLANNER,
        RoleCatalog::SCRIPTWRITER,
        RoleCatalog::CASTING_CHARACTER,
        RoleCatalog::PRODUCTION_DESIGN,
        RoleCatalog::STORYBOARD_DIRECTOR,
        RoleCatalog::PROMPT_TECHNICAL_DIRECTOR,
        RoleCatalog::CINEMATOGRAPHER_GENERATOR,
        RoleCatalog::SOUND_DIRECTOR,
        RoleCatalog::EDITOR_COMPOSITOR,
        RoleCatalog::PRODUCT_VISUAL_QA,
        RoleCatalog::PROMO_POSTER_VIDEO_QA,
        RoleCatalog::PRODUCT_EXPLAINER_QA,
        RoleCatalog::SPATIAL_DESIGN_QA,
        RoleCatalog::SCRIPT_STORYBOARD_QA,
        RoleCatalog::GENERAL_CREATIVE_QA,
        'custom',
    ];

    public const ASPECT_RATIOS = ['21:9', '16:9', '4:3', '1:1', '3:4', '9:16'];

    public const MODEL_PRODUCT_TYPES = [
        VideoParams::PRODUCT_TYPE_CHAT,
        VideoParams::PRODUCT_TYPE_IMAGE,
        VideoParams::PRODUCT_TYPE_VIDEO,
        VideoParams::PRODUCT_TYPE_AUDIO,
        VideoParams::PRODUCT_TYPE_SPEECH,
    ];


    public const DISPATCH_TASK_QUEUED = 'queued';
    public const DISPATCH_TASK_DISPATCHING = 'dispatching';
    public const DISPATCH_TASK_RUNNING = 'running';
    public const DISPATCH_TASK_WAITING_MEDIA = 'waiting_media';
    public const DISPATCH_TASK_SYNCING = 'syncing';
    public const DISPATCH_TASK_DONE = 'done';
    public const DISPATCH_TASK_FAILED = 'failed';
    public const DISPATCH_TASK_BLOCKED_BY_QA = 'blocked_by_qa';


    /**
     * @return array<int, array<string, mixed>>
     */
    public static function defaultAgents(): array
    {
        return RoleCatalog::defaultAgents();
    }

    /**
     * @return array<string, mixed>
     */
    public static function normalizeProject(mixed $payload): array
    {
        $data = self::decodeObject($payload, '项目参数');

        $version = intval($data['schema_version'] ?? self::SCHEMA_VERSION);
        if ($version !== self::SCHEMA_VERSION) {
            StatusCode::ERR('项目参数版本不受支持');
        }

        $workspaceId = intval($data['workspace_id'] ?? 0);
        if ($workspaceId <= 0) {
            StatusCode::ERR('请选择保存的工作空间');
        }

        $name = mb_substr(trim((string)($data['name'] ?? '')), 0, 100);
        if ($name === '') {
            StatusCode::ERR('请填写项目组名称');
        }
        $projectMode = trim((string)($data['project_mode'] ?? ''));
        if (!ProjectModeCatalog::isSupported($projectMode)) {
            StatusCode::ERR('请选择项目目的');
        }

        $brief = is_array($data['brief'] ?? null) ? $data['brief'] : [];
        $normalizedBrief = [
            'title' => mb_substr(trim((string)($brief['title'] ?? $name)), 0, 120),
            'objective' => mb_substr(trim((string)($brief['objective'] ?? '')), 0, 4000),
            'audience' => mb_substr(trim((string)($brief['audience'] ?? '')), 0, 500),
            'platform' => mb_substr(trim((string)($brief['platform'] ?? '')), 0, 80),
            'duration' => max(
                0,
                min(
                    VideoParams::MAX_VIDEO_TOTAL_DURATION,
                    intval($brief['duration'] ?? 30)
                )
            ),
            'style' => mb_substr(trim((string)($brief['style'] ?? '')), 0, 1000),
            'constraints' => self::normalizeStringList($brief['constraints'] ?? [], 20, 500),
            'materials' => self::normalizeMaterials($brief['materials'] ?? []),
        ];

        $output = is_array($data['output'] ?? null) ? $data['output'] : [];
        $imageOnly = $projectMode === ProjectModeCatalog::IMAGE;
        $defaultAspectRatio = $imageOnly ? '1:1' : '16:9';
        $defaultResolution = $imageOnly
            ? '2048x2048'
            : '1920x1080';
        $aspectRatio = trim((string)($output['aspect_ratio'] ?? $defaultAspectRatio));
        if (!in_array($aspectRatio, self::ASPECT_RATIOS, true)) {
            StatusCode::ERR('视频比例不正确');
        }
        $normalizedOutput = [
            'aspect_ratio' => $aspectRatio,
            'resolution' => mb_substr(trim((string)($output['resolution'] ?? $defaultResolution)), 0, 32),
            'fps' => max(12, min(60, intval($output['fps'] ?? 30))),
            'subtitle' => self::toBool(
                $output['subtitle'] ?? ProjectModeCatalog::includesVideo($projectMode)
            ),
            'bgm' => self::toBool(
                $output['bgm'] ?? ProjectModeCatalog::includesVideo($projectMode)
            ),
            'needs_image' => ProjectModeCatalog::includesImage($projectMode)
                && self::toBool($output['needs_image'] ?? true),
            'needs_video' => ProjectModeCatalog::includesVideo($projectMode)
                && self::toBool($output['needs_video'] ?? true),
            'creative_type' => CreativeQualityCatalog::normalizeType(
                $output['creative_type'] ?? '',
                $projectMode
            ),
        ];

        $policy = is_array($data['run_policy'] ?? null) ? $data['run_policy'] : [];
        $normalizedPolicy = [
            'budget_yuan' => round(max(0.01, min(100000, (float)($policy['budget_yuan'] ?? 20))), 2),
            'max_rounds' => max(1, min(100, intval($policy['max_rounds'] ?? 20))),
        ];

        $approval = is_array($data['approval'] ?? null) ? $data['approval'] : [];
        $normalizedApproval = [
            'plan' => self::toBool($approval['plan'] ?? true),
            'media' => self::toBool($approval['media'] ?? true),
            'final' => self::toBool($approval['final'] ?? true),
        ];

        $agentsPayload = is_array($data['agents'] ?? null) ? $data['agents'] : [];
        if ($agentsPayload === []) {
            $agentsPayload = self::defaultAgents();
        }
        if (count($agentsPayload) > 18) {
            StatusCode::ERR('项目组最多包含 18 个角色');
        }

        $agents = [];
        $roleKeys = [];
        foreach ($agentsPayload as $index => $agent) {
            $item = self::normalizeAgent($agent, $index);
            if (
                $item['role_type'] !== 'custom'
                && !in_array(
                    $item['role_type'],
                    ProjectModeCatalog::allowedRoles($projectMode),
                    true
                )
            ) {
                continue;
            }
            if (isset($roleKeys[$item['role_key']])) {
                StatusCode::ERR('角色标识不能重复');
            }
            $roleKeys[$item['role_key']] = true;
            $agents[] = $item;
        }

        $modelsPayload = is_array($data['generation_models'] ?? null)
            ? $data['generation_models']
            : [];
        $generationModels = [];
        $requiredModels = ProjectModeCatalog::requiredModels($projectMode);
        foreach (self::MODEL_PRODUCT_TYPES as $productType) {
            $selection = is_array($modelsPayload[$productType] ?? null)
                ? $modelsPayload[$productType]
                : [];
            $modalId = intval($selection['modal_id'] ?? 0);
            $versionId = intval($selection['version_id'] ?? 0);
            $required = in_array($productType, $requiredModels, true);
            if ($required && ($modalId <= 0 || $versionId <= 0)) {
                $label = match ($productType) {
                    VideoParams::PRODUCT_TYPE_CHAT => '角色对话',
                    VideoParams::PRODUCT_TYPE_IMAGE => '图片处理',
                    VideoParams::PRODUCT_TYPE_VIDEO => '视频处理',
                    VideoParams::PRODUCT_TYPE_AUDIO => '音频生成',
                    VideoParams::PRODUCT_TYPE_SPEECH => '语音合成',
                    default => $productType,
                };
                StatusCode::ERR('请选择' . $label . '模型');
            }
            $hasModel = $modalId > 0 && $versionId > 0;
            $generationModels[$productType] = [
                'modal_id' => $hasModel ? $modalId : 0,
                'version_id' => $hasModel ? $versionId : 0,
            ];
            if ($productType === VideoParams::PRODUCT_TYPE_IMAGE && $hasModel) {
                $styleId = intval($selection['style_id'] ?? 0);
                if ($styleId < 0) {
                    StatusCode::ERR('图片风格参数不正确');
                }
                if ($styleId > 0) {
                    $generationModels[$productType]['style_id'] = $styleId;
                }
            }
        }

        foreach ($agents as &$agent) {
            $agent['modal_id'] = $generationModels[VideoParams::PRODUCT_TYPE_CHAT]['modal_id'];
            $agent['version_id'] = $generationModels[VideoParams::PRODUCT_TYPE_CHAT]['version_id'];
        }
        unset($agent);
        usort($agents, static fn(array $left, array $right): int => $left['sort'] <=> $right['sort']);

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'project_mode' => $projectMode,
            'workspace_id' => $workspaceId,
            'name' => $name,
            'brief' => $normalizedBrief,
            'output' => $normalizedOutput,
            'run_policy' => $normalizedPolicy,
            'approval' => $normalizedApproval,
            'generation_models' => $generationModels,
            'agents' => $agents,
        ];
    }

    /**
     * @param array<string, mixed> $output
     * @return array<string, mixed>
     */
    public static function compactOutput(array $output): array
    {
        return array_intersect_key($output, array_flip([
            'aspect_ratio',
            'resolution',
            'fps',
            'subtitle',
            'bgm',
            'needs_image',
            'needs_video',
            'creative_type',
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public static function normalizeAgent(mixed $payload, int $index = 0): array
    {
        if (!is_array($payload)) {
            StatusCode::ERR('角色参数格式不正确');
        }

        $roleType = trim((string)($payload['role_type'] ?? 'custom'));
        if (!in_array($roleType, self::ROLE_TYPES, true)) {
            $roleType = 'custom';
        }
        $catalogConfig = RoleCatalog::agentConfig($roleType);

        $name = mb_substr(trim((string)($payload['name'] ?? '')), 0, 30);
        if ($name === '') {
            StatusCode::ERR('请填写角色名称');
        }

        $roleKey = strtolower(trim((string)($payload['role_key'] ?? '')));
        if ($roleKey === '') {
            $roleKey = 'custom_' . ($index + 1);
        }
        if (!preg_match('/^[a-z0-9_-]{1,40}$/', $roleKey)) {
            StatusCode::ERR('角色标识只能包含小写字母、数字、下划线和短横线');
        }

        $presentation = RoleCatalog::presentation($roleType);
        return [
            'role_key' => $roleKey,
            'role_type' => $roleType,
            'name' => $name,
            'avatar' => $presentation['role_avatar'],
            'avatar_color' => $presentation['role_color'],
            'description' => $catalogConfig['description'],
            'role_prompt' => $catalogConfig['role_prompt'],
            'allowed_tools' => $catalogConfig['allowed_tools'],
            'modal_id' => max(0, intval($payload['modal_id'] ?? 0)),
            'version_id' => max(0, intval($payload['version_id'] ?? 0)),
            'sort' => max(1, min(9999, intval($payload['sort'] ?? (($index + 1) * 10)))),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $agents
     */
    public static function validateForAgents(
        array $agents,
        bool $requireDispatcher = false
    ): void
    {
        if ($agents === []) {
            StatusCode::ERR('项目组至少需要一个角色');
        }

        $hasManager = false;
        $hasDispatcher = false;
        foreach ($agents as $agent) {
            if (($agent['role_type'] ?? '') === 'project_manager') {
                $hasManager = true;
            }
            if (($agent['role_type'] ?? '') === RoleCatalog::DISPATCHER) {
                $hasDispatcher = true;
            }
            if (intval($agent['modal_id'] ?? 0) <= 0 || intval($agent['version_id'] ?? 0) <= 0) {
                StatusCode::ERR('角色“' . ($agent['name'] ?? '') . '”未配置对话模型');
            }
        }
        if (!$hasManager) {
            StatusCode::ERR('项目组必须包含项目经理角色');
        }
        if ($requireDispatcher && !$hasDispatcher) {
            StatusCode::ERR('项目组必须包含调度员角色');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function decodeObject(mixed $payload, string $label): array
    {
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        if (!is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            StatusCode::ERR($label . '格式不正确');
        }
        return $payload;
    }

    /**
     * @return array<int, string>
     */
    private static function normalizeStringList(mixed $value, int $maxItems, int $maxLength): array
    {
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach (array_slice($value, 0, $maxItems) as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $text = mb_substr(trim((string)$item), 0, $maxLength);
            if ($text !== '') {
                $result[] = $text;
            }
        }
        return array_values(array_unique($result));
    }

    private static function normalizeMaterials(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $materials = [];
        foreach (array_slice($value, 0, 200) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $question = mb_substr(trim((string)($item['question'] ?? '')), 0, 500);
            if ($question === '') {
                continue;
            }
            $materials[] = [
                'question_id' => mb_substr((string)($item['question_id'] ?? ''), 0, 40),
                'category' => mb_substr(trim((string)($item['category'] ?? '其他')), 0, 60),
                'question' => $question,
                'answers' => self::normalizeStringList($item['answers'] ?? [], 20, 500),
                'created_at' => mb_substr((string)($item['created_at'] ?? ''), 0, 40),
            ];
        }
        return $materials;
    }

    private static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return in_array($value, [1, '1', 'true', 'yes', 'on'], true);
    }

    public static function toBoolCompat(mixed $value): bool
    {
        return self::toBool($value);
    }
}
