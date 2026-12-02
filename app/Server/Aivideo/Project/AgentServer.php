<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;


use App\Common\StatusCode;
use App\Server\Aivideo\ModalServer;
use App\Server\Aivideo\BillingServer;
use App\Server\Aivideo\Project\ProjectServer;
use App\Server\Aivideo\Project\ProjectExecutionPlanServer;
use App\Server\Aivideo\Project\ProjectArtifactServer;
use App\Server\Aivideo\VideoParams;
use App\Server\Com\LogServer;

use App\Server\Third\DeepSeekChatApi;
use App\Server\Third\VolcChatApi;
use Hyperf\Di\Annotation\Inject;
use App\Model\Aivideo\AiworkProjectAgentLog;
use App\Model\Aivideo\AiworkProjectEvent;

/**
 * 项目角色的大模型 API 调用与审计日志。
 */
final class AgentServer
{


    #[Inject]
    protected ModalServer $modalServer;

    #[Inject]
    protected DeepSeekChatApi $deepSeekChatApi;

    #[Inject]
    protected VolcChatApi $volcChatApi;

    #[Inject]
    protected ProjectServer $projectServer;

    #[Inject]
    protected ProjectExecutionPlanServer $executionPlanServer;

    #[Inject]
    protected ProjectArtifactServer $artifactServer;

    #[Inject]
    protected BillingServer $billingServer;


    /**
     * 调用角色使用的 Chat API，并记录请求、响应、Token 和状态。
     *
     * @param array<string, mixed> $agent
     * @param array<string, mixed> $request
     * @return array{
     *     content: string,
     *     usage: array{prompt_tokens: int, completion_tokens: int, total_tokens: int},
     *     model: string,
     *     log_id: int
     * }
     */
    public function chat(
        int $uniacid,
        int $projectId,
        int $eventId,
        array $agent,
        array $request,
        string $provider,
        int $modalId,
        int $versionId
    ): array {
        $api = $provider === 'deepseek'
            ? $this->deepSeekChatApi
            : $this->volcChatApi;
        $startedAt = date('Y-m-d H:i:s');
        $startedMicrotime = microtime(true);

        // API Key 不写入审计表，其余请求内容完整保留，方便后续排查。
        $safeRequest = $request;
        unset($safeRequest['apikey'], $safeRequest['api_key']);
        $logId = intval(AiworkProjectAgentLog::insertGetId([
            'uniacid' => $uniacid,
            'project_id' => $projectId,
            'event_id' => $eventId,
            'agent_id' => intval($agent['id'] ?? 0),
            'role_key' => (string)($agent['role_key'] ?? ''),
            'role_name' => (string)($agent['name'] ?? ''),
            'modal_id' => $modalId,
            'version_id' => $versionId,
            'provider' => $provider,
            'model' => (string)($request['model'] ?? ''),
            'status' => 'running',
            'deduct_status' => BillingServer::initialDeductStatus(),
            'started_at' => $startedAt,
        ]));

        try {
            $response = $this->modalServer->callWithAvailableApiKey(
                $uniacid,
                $modalId,
                function(string $apiKey) use ($api, $request): array {
                    $request['apikey'] = $apiKey;
                    return $api->chat($request);
                }
            );
            $message = is_array($response['choices'][0]['message'] ?? null)
                ? $response['choices'][0]['message']
                : [];
            $content = trim((string)($message['content'] ?? ''));
            if ($content === '') {
                StatusCode::ERR('角色“' . (string)($agent['name'] ?? '') . '”未返回内容');
            }
            $usage = $this->normalizeUsage($response['usage'] ?? []);
            $estimatedYuan = $this->estimateCost($uniacid, $modalId, $versionId, $usage);
            $durationMs = intval(round((microtime(true) - $startedMicrotime) * 1000));
            $content = mb_substr($content, 0, 120000);

            AiworkProjectAgentLog::where('id', $logId)->update([
                'provider' => $provider,
                'model' => (string)($response['model'] ?? ($request['model'] ?? '')),
                'status' => 'success',
                'content' => $content,
                'prompt_tokens' => $usage['prompt_tokens'],
                'completion_tokens' => $usage['completion_tokens'],
                'total_tokens' => $usage['total_tokens'],
                'estimated_yuan' => $estimatedYuan,
                'duration_ms' => $durationMs,
                'error' => '',
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
            $this->billingServer->settleAgentLog($uniacid,$logId,$estimatedYuan);

            return [
                'content' => $content,
                'usage' => $usage,
                'model' => (string)($response['model'] ?? ($request['model'] ?? '')),
                'log_id' => $logId,
            ];
        } catch (\Throwable $e) {
            AiworkProjectAgentLog::where('id', $logId)->update([
                'status' => 'failed',
                'deduct_status' => BillingServer::NONE,
                'error' => mb_substr($e->getMessage(), 0, 2000),
                'duration_ms' => intval(round((microtime(true) - $startedMicrotime) * 1000)),
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
            throw $e;
        }
    }



    /**
     * @return array{
     *     content: string,
     *     usage: array<string, int>,
     *     model: string,
     *     input_assets: array<int, array<string, mixed>>
     * }
     */
    public function callAgent(
        int|string $uniacid,
        int|string $projectId,
        array $agent,
        ?string $objective = null,
        int $eventId = 0,
        bool $finalReview = false
    ): array
    {
        $this->updateEventPhase($uniacid, $projectId, $eventId, 'loading_model', [
            'model_id' => intval($agent['modal_id']),
            'version_id' => intval($agent['version_id']),
        ]);
        $modal = $this->modalServer->get(intval($agent['modal_id']));
        if ((string)($modal['type'] ?? '') !== VideoParams::PRODUCT_TYPE_CHAT) {
            StatusCode::ERR('角色“' . $agent['name'] . '”配置的不是对话模型');
        }
        $version = array_find(
            $modal['versions'] ?? [],
            static fn(array $item): bool => intval($item['id'] ?? 0) === intval($agent['version_id'])
        );
        if (empty($version['modalid'])) {
            StatusCode::ERR('角色“' . $agent['name'] . '”模型版本不存在');
        }
        $this->updateEventPhase($uniacid, $projectId, $eventId, 'building_context', [
            'model' => (string)$version['modalid'],
        ]);

        $project = $this->projectServer->findProject($uniacid, $projectId);
        $availableAssets = $this->collectProjectInputAssets(
            intval($uniacid),
            intval($projectId)
        );
        $events = AiworkProjectEvent::where('uniacid', intval($uniacid))
            ->where('project_id', intval($projectId))
            ->whereIn('status', [ProjectParams::EVENT_DONE])
            ->orderByDesc('seq')
            ->limit(10)
            ->get()
            ->toArray();
        $events = array_reverse($events);

        $history = [];
        foreach ($events as $event) {
            $content = mb_substr(trim((string)($event['content'] ?? '')), 0, 5000);
            $payload = $this->projectServer->decodeObject($event['payload'] ?? '');
            foreach ($payload['assets'] ?? [] as $asset) {
                if (!is_array($asset)) {
                    continue;
                }
                $name = trim((string)($asset['name'] ?? '图片'));
                $url = trim((string)($asset['url'] ?? $asset['path'] ?? ''));
                if ($url !== '') {
                    $content .= "\n[上传图片] " . $name . '：' . $url;
                }
            }
            if ($content === '') {
                continue;
            }
            $history[] = '【' . ($event['role_name'] ?: '项目记录') . '】' . $content;
        }

        $catalogConfig = RoleCatalog::agentConfig((string)($agent['role_type'] ?? ''));
        $needsImage = $this->projectServer->projectNeedsImage($project);
        $needsVideo = $this->projectServer->projectNeedsVideo($project);
        $roleType = (string)($agent['role_type'] ?? '');
        $preflightRules = in_array($roleType, [
            RoleCatalog::PROJECT_MANAGER,
            RoleCatalog::DISPATCHER,
        ], true) || CreativeQualityCatalog::isQualityRole($roleType)
            ? []
            : CreativeArtifactPreflight::rules($project, $roleType);

        $task = [
            '项目组' => (string)$project['name'],
            '项目目的' => ProjectModeCatalog::label(
                (string)($project['project_mode'] ?? ProjectModeCatalog::VIDEO)
            ),
            '项目简报' => json_decode((string)$project['brief'], true) ?: [],
            '输出规格' => json_decode((string)$project['output_spec'], true) ?: [],
            '本轮交付类型' => [
                '图片' => $needsImage,
                '视频' => $needsVideo,
            ],
            '可用输入素材' => $availableAssets,
            '当前角色' => $agent['name'],
            '角色职责' => $catalogConfig['role_prompt'],
            '生成前校验要求' => $preflightRules,
            '本轮任务' => $objective ?: '根据项目当前状态完成岗位职责',
            '当前产物版本' => array_map(
                static fn(array $artifact): array => [
                    '类型' => $artifact['artifact_type'],
                    '版本' => $artifact['version'],
                    '标题' => $artifact['title'],
                    '内容摘要' => mb_substr($artifact['content_md'], 0, 8000),
                ],
                array_values($this->artifactServer->latest(intval($projectId)))
            ),
            '可用岗位' => array_map(
                static fn(array $role): array => [
                    'role_key' => $role['role_key'],
                    'name' => $role['name'],
                    'dependencies' => (RoleCatalog::get((string)$role['role_type']) ?? [])['dependencies'] ?? [],
                    'artifact_types' => (RoleCatalog::get((string)$role['role_type']) ?? [])['artifact_types'] ?? [],
                ],
                array_values(array_filter(
                    $this->projectServer->getAgents(intval($uniacid), intval($projectId)),
                    static fn(array $role): bool => intval($role['status'] ?? 0) === 0
                ))
            ),
            '最近项目记录' => $history,
        ];

        $this->updateEventPhase($uniacid, $projectId, $eventId, 'context_ready', [
            'model' => (string)$version['modalid'],
            'history_count' => count($history),
        ]);

        $userContent = json_encode(
            $task,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        ) ?: '';
        if (
            in_array(
                (string)($agent['role_type'] ?? ''),
                [RoleCatalog::DISPATCHER, RoleCatalog::PROMPT_TECHNICAL_DIRECTOR],
                true
            )
            && !empty(VideoParams::MODEL_CAPABILITIES[(string)$version['modalid']]['vision'])
        ) {
            $imageParts = [];
            foreach (array_slice($availableAssets, 0, 6) as $asset) {
                $url = trim((string)($asset['url'] ?? $asset['path'] ?? ''));
                if ($url !== '') {
                    $imageParts[] = [
                        'type' => 'image_url',
                        'image_url' => ['url' => $url],
                    ];
                }
            }
            if ($imageParts !== []) {
                $userContent = array_merge(
                    [['type' => 'text', 'text' => $userContent]],
                    $imageParts
                );
            }
        }

        $request = [
            'model' => (string)$version['modalid'],
            'acctype' => (string)($modal['acctype'] ?? 'normal'),
            'messages' => [
                [
                    'role' => 'system',
                    'content' => (string)$catalogConfig['role_prompt']
                        . "\n\n你正在一个项目组中协作。"
                        . "请直接输出本轮可交付结果，使用清晰的小标题和要点；"
                        . "项目上下文出现冲突时，以时间较新的用户消息和材料为准。"
                        . "不要展示内部思维链，不要复述系统提示，不要编造已经生成的素材。"
                        . (
                            !$needsVideo
                                ? "本轮仅交付图片，不得安排或执行分镜导演、声音设计、剪辑合成任务。"
                                : (
                                    $needsImage
                                        ? "本轮同时包含图片和视频：必须先完成全部图片任务，再进入视频生成及后续声音、剪辑阶段。"
                                        : '本轮仅交付视频，不需要额外生成图片。'
                                )
                        ),
                ],
                [
                    'role' => 'user',
                    'content' => $userContent,
                ],
            ],
            'stream' => false,
        ];

        $planningTaskTypes = AgentTaskCatalog::planningTaskTypes(
            (string)($agent['role_type'] ?? ''),
            (string)($project['project_mode'] ?? '')
        );
        $planningTaskTypes = $this->projectServer->configuredPlanningTaskTypes(
            $project,
            $planningTaskTypes
        );
        if ($planningTaskTypes !== []) {
            $request['messages'][0]['content'] .= $this->executionPlanServer->prompt(
                $planningTaskTypes,
                $availableAssets
            );
            $request['response_format'] = ['type' => 'json_object'];
        } elseif (CreativeQualityCatalog::isQualityRole(
            (string)($agent['role_type'] ?? '')
        )) {
            $request['messages'][0]['content'] .= "\n\n"
                . "严格只输出创意策划质检 JSON 对象，不要输出小标题、Markdown 或额外解释。";
            $request['response_format'] = ['type' => 'json_object'];
        } elseif (($agent['role_type'] ?? '') === RoleCatalog::PROJECT_MANAGER) {
            if ($finalReview) {
                $request['messages'][0]['content'] .= "\n\n"
                    . "当前是项目经理终审阶段，生产产物已经生成完成。"
                    . "你必须只输出一个 JSON 对象，不得重新排班、追加材料问题或创建新的任务。"
                    . "只检查产物完整性、阻塞项、合规要求和交付条件。"
                    . "输出格式："
                    . '{"decision":"finish","summary":"终审结论",'
                    . '"selected_roles":[],"questions":[]}';
            } else {
                $requirementsQuestionRule = $this->projectServer->shouldRunRequirementsGate($project)
                    ? "当前是首次资料收集阶段，必须根据项目目的和生成类型给出 15-20 个高相关问题，"
                        . "覆盖目标、受众、品牌/主体、内容方向、视觉或叙事参数、交付规格、限制条件等适用维度；"
                        . "后续轮次只补充冲突或缺失项，最多 5 个问题。"
                    : "当前是后续补充确认，只询问确实缺失或冲突的必要问题，最多 5 个问题。";
                $request['messages'][0]['content'] .= "\n\n"
                    . "你必须只输出一个 JSON 对象，不得输出 Markdown 代码块或额外解释。"
                    . "先审查项目简报、用户材料和已有产物。只有会直接阻塞执行的必要参数无法合理推断时，"
                    . "decision 才使用 ask_user；其余信息采用合理默认值并继续执行。"
                    . "通用必备信息必须优先覆盖：商品/产品需要产品名称、产品资料图、品牌名称和尺寸或规格；"
                    . "海报需要海报或画面尺寸、主题内容；空间方案需要空间类型、尺寸或面积、功能需求和设计风格；"
                    . "脚本分镜需要项目主题、目标受众、成片时长和脚本或分镜内容。"
                    . "这些是通用交付信息，不要扩展成无法验证的行业专业判断。"
                    . "项目简报 materials 中的内容均为用户已经确认的材料，禁止再次询问；"
                    . "同一问题及其已有答案不得重复生成；后出现的材料与旧信息冲突时，以后者覆盖前者。"
                    . "只询问确实阻塞本次执行的必要参数，能从项目目标、用户材料或上传素材合理推断的内容直接采用默认值，不得反复确认。"
                    . $requirementsQuestionRule
                    . "整个任务最多向用户发起 2 轮确认。"
                    . "生成问题前必须先判断本轮生成对象和用途，禁止默认按商品图处理。"
                    . "同时必须先判断本轮交付需要图片、视频还是两者，"
                    . "needs_image 和 needs_video 必须根据用户内容和已确认材料如实填写；"
                    . "只需要图片时 needs_video=false，不得选择分镜导演、声音设计或剪辑合成。"
                    . "同时从创作目标、用户材料和项目目的中判断创意策划类型："
                    . "商品图/视频为 product_visual，宣传海报/视频为 promo_poster_video，"
                    . "产品介绍图/视频为 product_explainer，室内/建筑/景观方案效果图为 spatial_design，"
                    . "剧本或脚本分镜为 script_storyboard；人物、插画、概念图、艺术海报、"
                    . "纯视觉图片或短片等其他新生成内容为 general_creative。"
                    . "分类优先级为商品营销、空间设计、脚本分镜、其他新生成创意。"
                    . "仅在上述用途确实无法区分时，追加一个只能选择一个答案的创意类型问题。"
                    . "若生成对象是商品，才考虑产品名、品牌名、目标人群、主题色、商品背景、光线和镜头；"
                    . "若生成对象是人物、场景、海报、插画、概念图或其他类型，应改问与该对象真正相关的年龄气质、服装、环境、构图、文案、版式或风格等参数。"
                    . "只询问与已识别对象相关且会明显改变结果的参数，不要把商品图的字段机械套用到所有图片任务。"
                    . "问题按 category 标记目的，"
                    . "category 只能是项目目标、受众、品牌、创意、视觉、声音、交付、合规或其他。"
                    . "产品名称、品牌名称、Logo 名称或说明、尺寸、数量、价格和固定技术参数等必须由用户提供的明确值，"
                    . "仅在材料中确实缺失时使用 input_only=true 的输入题，options 输出空数组；"
                    . "能从用户消息、上传图片或已有产物识别出的名称和参数不得再次询问。"
                    . "能用枚举选项表达的内容尽量使用选择题，例如人群、主题色、背景、视觉风格、镜头方式、输出规格等；"
                    . "选择题必须设置 allow_custom=true，让用户可选择一个或多个选项，也可以填写补充内容。每个问题最多 6 个选项。"
                    . "信息充分时 decision 为 dispatch，并从可用岗位中选出当前项目真正需要的岗位。"
                    . "只选择完成本次任务必需的最少岗位，已有产物且需求未变化的岗位不要重复执行。"
                    . "selected_roles 必须按执行顺序排列，只选择启用岗位，不能选择 dispatcher 或 project_manager。"
                    . "输出格式："
                    . '{"decision":"ask_user|dispatch|finish","summary":"本轮判断摘要",'
                    . '"needs_image":true,"needs_video":false,'
                    . '"creative_type":"product_visual|promo_poster_video|product_explainer|'
                    . 'spatial_design|script_storyboard|general_creative",'
                    . '"selected_roles":[{"role_key":"scriptwriter","objective":"本轮具体任务"}],'
                    . '"questions":[{"id":"q1","category":"项目目标","question":"需要用户确认的问题",'
                    . '"multiple":false,"input_only":true,"allow_custom":true,"input_placeholder":"填写具体内容",'
                    . '"options":[]}]}';
            }
            $request['response_format'] = ['type' => 'json_object'];
        } elseif (($agent['role_type'] ?? '') === RoleCatalog::DISPATCHER) {
            $request['messages'][0]['content'] .= "\n\n"
                . "你必须只输出一个 JSON 对象。先理解用户消息和上传图片，判断指令属于修改、重做、上传素材、确认或询问。"
                . "项目简报 materials 是已确认材料，不得再次询问。"
                . "能从上下文合理推断时直接 dispatch，不要为了确认而确认；冲突信息以最新用户消息为准。"
                . "“怎么不动了”“还要多久”“为什么没反应”等状态催促属于 ask/noop，"
                . "不得创建新的生产岗位任务，最多交给项目经理说明当前状态。"
                . "先判断本次要求需要图片、视频还是两者，并输出 needs_image 和 needs_video；"
                . "无法判断时沿用当前输出规格。只需要图片时不得安排分镜导演、声音设计或剪辑合成。"
                . "从可用岗位中选择需要调用的角色，并按依赖关系排序。显式素材要识别为 Logo、产品图、角色参考、场景参考或合规文件。"
                . "只有目标岗位或素材归属确实无法判断时才使用 ask_user；整个任务最多询问 2 轮，每轮最多 5 个问题。"
                . "提问前先结合用户消息和上传素材判断实际生成对象，不得默认是商品图；所选问题必须与人物、商品、场景、海报或其他实际对象匹配。"
                . "产品名称、品牌名称、尺寸、数量、文案和价格等明确值仅在确实无法从材料识别时，使用 input_only=true 的输入题，不要编造选项；"
                . "能用枚举表达时优先使用选择题，并设置 allow_custom=true 允许用户选择或补充填写。"
                . "输出格式："
                . '{"decision":"dispatch|ask_user|noop","intent":"revise|regenerate|upload_material|confirm|ask|noop",'
                . '"needs_image":true,"needs_video":false,'
                . '"summary":"调度判断摘要","targets":[{"role_key":"scriptwriter","objective":"具体修改目标"}],'
                . '"questions":[{"id":"q1","category":"调度","question":"需要补充的内容",'
                . '"multiple":false,"input_only":true,"allow_custom":true,"options":[]}]}';
            $request['response_format'] = ['type' => 'json_object'];
        }

        $provider = intval($modal['apitype'] ?? 0) === ModalServer::API_TYPE_DEEPSEEK_NATIVE
            ? 'deepseek'
            : 'volc';
        $apiStartedAt = microtime(true);
        $this->updateEventPhase($uniacid, $projectId, $eventId, 'waiting_provider', [
            'provider' => $provider,
            'model' => (string)$version['modalid'],
            'api_started_at' => date('Y-m-d H:i:s'),
        ]);
        LogServer::write(json_encode([
            'event' => 'project_agent_api_start',
            'project_id' => intval($projectId),
            'role' => (string)$agent['role_key'],
            'model' => (string)$version['modalid'],
            'provider' => $provider,
            'timeout' => 300,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        try {
            $result = $this->chat(
                intval($uniacid),
                intval($projectId),
                intval($eventId),
                $agent,
                $request,
                $provider,
                intval($agent['modal_id']),
                intval($agent['version_id'])
            );
            $this->updateEventPhase($uniacid, $projectId, $eventId, 'processing_response', [
                'provider_elapsed_seconds' => round(microtime(true) - $apiStartedAt, 3),
            ]);
            LogServer::write(json_encode([
                'event' => 'project_agent_api_end',
                'project_id' => intval($projectId),
                'role' => (string)$agent['role_key'],
                'elapsed_seconds' => round(microtime(true) - $apiStartedAt, 3),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        } catch (\Throwable $e) {
            $this->updateEventPhase($uniacid, $projectId, $eventId, 'provider_failed', [
                'error_class' => get_class($e),
                'error' => mb_substr($e->getMessage(), 0, 500),
                'provider_elapsed_seconds' => round(microtime(true) - $apiStartedAt, 3),
            ]);
            LogServer::write(json_encode([
                'event' => 'project_agent_api_error',
                'project_id' => intval($projectId),
                'role' => (string)$agent['role_key'],
                'elapsed_seconds' => round(microtime(true) - $apiStartedAt, 3),
                'error_class' => get_class($e),
                'error' => mb_substr($e->getMessage(), 0, 500),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
            throw $e;
        }
        $content = trim((string)($result['content'] ?? ''));
        if ($content === '') {
            StatusCode::ERR('角色“' . $agent['name'] . '”未返回内容');
        }

        $usage = is_array($result['usage'] ?? null) ? $result['usage'] : [];
        return [
            'content' => mb_substr($content, 0, 120000),
            'usage' => [
                'prompt_tokens' => intval($usage['prompt_tokens'] ?? 0),
                'completion_tokens' => intval($usage['completion_tokens'] ?? 0),
                'total_tokens' => intval($usage['total_tokens'] ?? 0),
            ],
            'model' => (string)($result['model'] ?? $version['modalid']),
            'input_assets' => $availableAssets,
        ];
    }



    /**
     * @return array{prompt_tokens: int, completion_tokens: int, total_tokens: int}
     */
    private function normalizeUsage(mixed $usage): array
    {
        $usage = is_array($usage) ? $usage : [];
        return [
            'prompt_tokens' => intval($usage['prompt_tokens'] ?? 0),
            'completion_tokens' => intval($usage['completion_tokens'] ?? 0),
            'total_tokens' => intval($usage['total_tokens'] ?? 0),
        ];
    }



    private function updateEventPhase(
        int|string $uniacid,
        int|string $projectId,
        int $eventId,
        string $phase,
        array $details = []
    ): void {
        if ($eventId <= 0) {
            return;
        }
        $event = AiworkProjectEvent::where('uniacid', intval($uniacid))
            ->where('project_id', intval($projectId))
            ->where('id', $eventId)
            ->first();
        if (empty($event['id'])) {
            return;
        }
        $row = $event->toArray();
        $payload = $this->projectServer->decodeObject($row['payload'] ?? '');
        $this->projectServer->updateEvent($uniacid, $projectId, $eventId, [
            'title' => (string)$row['title'],
            'content' => (string)$row['content'],
            'status' => (string)$row['status'],
            'payload' => array_merge($payload, $details, [
                'phase' => $phase,
                'phase_updated_at' => date('Y-m-d H:i:s'),
            ]),
        ]);
    }


    /**
     * @return array<int, array<string, mixed>>
     */
    private function collectProjectInputAssets(
        int $uniacid,
        int $projectId,
        int $limit = 20
    ): array {
        $events = AiworkProjectEvent::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('kind', ProjectParams::EVENT_USER_MESSAGE)
            ->where('status', ProjectParams::EVENT_DONE)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->toArray();

        $assets = [];
        $seen = [];
        foreach ($events as $event) {
            $payload = $this->projectServer->decodeObject($event['payload'] ?? '');
            foreach ($payload['assets'] ?? [] as $asset) {
                if (!is_array($asset)) {
                    continue;
                }
                $id = intval($asset['id'] ?? 0);
                $path = trim((string)($asset['path'] ?? ''));
                $url = trim((string)($asset['url'] ?? ''));
                if ($path === '' && $url === '') {
                    continue;
                }
                $dedupeKey = $id > 0
                    ? 'id:' . $id
                    : 'path:' . $path . '|url:' . $url;
                if (isset($seen[$dedupeKey])) {
                    continue;
                }
                $seen[$dedupeKey] = true;
                $location = $url !== '' ? $url : $path;
                $format = strtolower(trim((string)($asset['format'] ?? '')));
                if ($format === '') {
                    $format = strtolower((string)pathinfo(
                        (string)parse_url($location, PHP_URL_PATH),
                        PATHINFO_EXTENSION
                    ));
                }
                $kind = strtolower(trim((string)($asset['kind'] ?? '')));
                if ($kind === '') {
                    $kind = match ($format) {
                        'mp3', 'wav', 'aac', 'm4a', 'ogg' => 'audio',
                        'mp4', 'mov', 'webm' => 'video',
                        default => 'image',
                    };
                }
                $name = trim((string)($asset['name'] ?? ''));
                if ($name === '') {
                    $name = basename((string)parse_url($location, PHP_URL_PATH)) ?: '素材';
                }
                $assets[] = [
                    'asset_key' => 'material_' . (count($assets) + 1),
                    'id' => $id,
                    'name' => mb_substr($name, 0, 255),
                    'path' => $path,
                    'url' => $url,
                    'kind' => $kind,
                    'format' => $format,
                    'source_event_id' => intval($event['id'] ?? 0),
                ];
                if (count($assets) >= max(1, $limit)) {
                    return $assets;
                }
            }
        }
        return $assets;
    }


    /**
     * 使用当前模型价格计算本次调用消费，价格缺失时记录为 0。
     */
    private function estimateCost(
        int $uniacid,
        int $modalId,
        int $versionId,
        array $usage
    ): float {
        try {
            $input = $this->modalServer->getPrice($uniacid, $modalId, $versionId, 'free|in');
            $output = $this->modalServer->getPrice($uniacid, $modalId, $versionId, 'free|out');
            return round(
                (
                    intval($usage['prompt_tokens'] ?? 0) * (float)($input['price'] ?? 0)
                    + intval($usage['completion_tokens'] ?? 0) * (float)($output['price'] ?? 0)
                ) / 1000000,
                6
            );
        } catch (\Throwable) {
            return 0.0;
        }
    }

}
