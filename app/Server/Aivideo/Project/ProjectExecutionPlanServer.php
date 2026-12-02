<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

use App\Common\StatusCode;
use App\Model\Aivideo\AiworkProject;
use App\Model\Aivideo\AiworkProjectAgent;
use App\Model\Aivideo\AiworkProjectArtifact;
use App\Model\Aivideo\AiworkProjectDispatchTask;
use App\Server\Aivideo\ModalServer;
use App\Server\Aivideo\VideoParams;
use Hyperf\Di\Annotation\Inject;

final class ProjectExecutionPlanServer
{
    private const MAX_ITEMS = 20;

    #[Inject]
    protected ModalServer $modalServer;

    /**
     * @param array<int, string> $allowedTaskTypes
     * @param array<int, array<string, mixed>> $availableAssets
     */
    public function prompt(array $allowedTaskTypes, array $availableAssets = []): string
    {
        $taskTypes = implode('、', $allowedTaskTypes);
        $visualAssets = array_values(array_filter(
            $availableAssets,
            static fn(mixed $asset): bool =>
                is_array($asset)
                && (string)($asset['kind'] ?? 'image') === 'image'
        ));
        $assetSample = array_map(
            static fn(array $asset): array => [
                'asset_key' => (string)($asset['asset_key'] ?? ''),
                'usage' => '产品主体参考',
            ],
            array_slice($visualAssets, 0, 2)
        );
        $sampleItems = array_map(function (string $taskType) use ($assetSample): array {
            $taskAssets = in_array(
                $taskType,
                [AgentTaskCatalog::IMAGE, AgentTaskCatalog::VIDEO],
                true
            ) ? $assetSample : [];
            return [
                'task_type' => $taskType,
                'title' => AgentTaskCatalog::label($taskType) . '产品',
                'execution_params' => $this->sampleParams($taskType, $taskAssets),
            ];
        }, $allowedTaskTypes);
        $sample = json_encode([
            'summary' => '本轮计划摘要',
            'items' => $sampleItems,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $assetsJson = json_encode(
            $availableAssets,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ) ?: '[]';
        $assetRule = $availableAssets === []
            ? '当前没有可用输入素材，所有 execution_params.assets 必须输出空数组 []。'
            : '可用输入素材白名单如下，只能从中选择，禁止新增或改写素材地址：' . $assetsJson
                . '。生成图片或视频时，如需要产品图、Logo、角色参考、场景参考或首尾帧，'
                . '必须在对应 item 的 execution_params.assets 中使用'
                . '{"asset_key":"material_1","usage":"产品主体参考"}的形式引用；'
                . '可引用多个素材，但只选择与当前 item 真正相关的素材。';
        return "\n\n你同时负责生成可直接执行的媒体参数。"
            . '本轮可用 task_type 仅限：' . $taskTypes . '。'
            . '必须只输出一个 JSON 对象，不得输出 Markdown 代码块或额外解释。'
            . '每个最终媒体产品必须单独占一个 items 元素；例如要求 5 张图时必须返回 5 个 item。'
            . (
                count($allowedTaskTypes) > 1
                    ? '严格根据用户本轮内容、已确认材料和项目目标判断产出类型：'
                        . '只需要视频时不要额外生成图片；只有用户需要配套图片或同时要求两者时，'
                        . '才规划图片任务。示例结构不代表每个任务类型都必须产生产品。'
                    : ''
            )
            . '视频 execution_params.duration 填写目标总时长，单个视频不得超过 '
            . VideoParams::MAX_VIDEO_TOTAL_DURATION
            . ' 秒；若超过当前模型单次上限，系统会自动拆成连续分段任务。'
            . '你必须同时组织可直接执行的提示词和该任务要提交的输入素材，'
            . '提示词中要说明素材用途，但不能用文字描述替代 assets 参数。'
            . $assetRule
            . '执行参数必须完整、可直接交给后端任务方法，不得编造已经生成的素材。'
            . '输出格式示例：' . ($sample ?: '{}');
    }

    /**
     * @param array<int, string> $allowedTaskTypes
     * @param array<int, array<string, mixed>> $availableAssets
     * @return array{summary: string, items: array<int, array<string, mixed>>}
     */
    public function decodeResponse(
        string $content,
        array $allowedTaskTypes,
        array $availableAssets = []
    ): array
    {
        $decoded = $this->decodeJsonCandidate($content);
        if (!is_array($decoded)) {
            StatusCode::ERR('规划角色未返回结构化媒体执行计划');
        }
        $items = $decoded['items'] ?? null;
        if (!is_array($items) || $items === []) {
            StatusCode::ERR('媒体执行计划缺少 items');
        }
        $items = array_slice(array_values($items), 0, self::MAX_ITEMS);
        $normalized = [];
        $totalProducts = 0;
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                StatusCode::ERR('媒体执行计划第 ' . ($index + 1) . ' 项格式不正确');
            }
            $taskType = trim((string)($item['task_type'] ?? ''));
            if (!in_array($taskType, $allowedTaskTypes, true)) {
                StatusCode::ERR('媒体执行计划包含未授权任务类型：' . $taskType);
            }
            AgentTaskCatalog::validateTaskType($taskType);
            $params = $item['execution_params'] ?? null;
            if (!is_array($params)) {
                StatusCode::ERR('媒体执行计划第 ' . ($index + 1) . ' 项缺少执行参数');
            }
            $count = $taskType === AgentTaskCatalog::IMAGE
                ? max(1, min(10, intval($params['count'] ?? 1)))
                : 1;
            $totalProducts += $count;
            if ($totalProducts > self::MAX_ITEMS) {
                StatusCode::ERR('单轮媒体执行计划最多允许 ' . self::MAX_ITEMS . ' 个产品');
            }
            $params['count'] = $count;
            $params['product_id'] = AgentTaskCatalog::productType($taskType);
            $params['assets'] = $this->normalizeExecutionAssets(
                $params['assets'] ?? [],
                $availableAssets,
                $index + 1
            );
            $this->validateExecutionParams($taskType, $params);
            $normalized[] = [
                'task_type' => $taskType,
                'title' => mb_substr(
                    trim((string)($item['title'] ?? AgentTaskCatalog::label($taskType))),
                    0,
                    120
                ),
                'execution_params' => $params,
            ];
        }
        return [
            'summary' => trim((string)($decoded['summary'] ?? '媒体执行计划已生成')),
            'items' => $normalized,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function materialize(int $uniacid, int $projectId, int $artifactId): array
    {
        $artifact = AiworkProjectArtifact::where('uniacid', $uniacid)
            ->where('project_id', $projectId)
            ->where('id', $artifactId)
            ->first();
        if (empty($artifact['id'])) {
            StatusCode::ERR('执行计划产物不存在');
        }
        $artifactRow = $artifact->toArray();
        $plan = $this->decodeJson($artifactRow['content_json'] ?? null);
        $items = is_array($plan['items'] ?? null) ? array_values($plan['items']) : [];
        if ($items === []) {
            StatusCode::ERR('执行计划没有可执行的媒体条目');
        }
        $project = AiworkProject::where('uniacid', $uniacid)
            ->where('id', $projectId)
            ->first();
        if (empty($project['id'])) {
            StatusCode::ERR('项目组不存在');
        }
        $models = $this->decodeJson($project['generation_models'] ?? null);

        $tasks = [];
        foreach ($items as $itemIndex => $item) {
            if (!is_array($item)) {
                continue;
            }
            $taskType = (string)($item['task_type'] ?? '');
            AgentTaskCatalog::validateTaskType($taskType);
            $productType = AgentTaskCatalog::productType($taskType);
            $model = is_array($models[$productType] ?? null) ? $models[$productType] : [];
            if (
                intval($model['modal_id'] ?? 0) <= 0
                || intval($model['version_id'] ?? 0) <= 0
            ) {
                StatusCode::ERR(
                    '执行计划需要' . AgentTaskCatalog::label($taskType) . '模型，请先完成项目模型配置'
                );
            }
            $params = is_array($item['execution_params'] ?? null)
                ? $item['execution_params']
                : [];
            if ($params === []) {
                StatusCode::ERR('媒体执行计划第 ' . ($itemIndex + 1) . ' 项缺少执行参数');
            }
            $this->validateExecutionParams($taskType, $params);
            $segmentDurations = $taskType === AgentTaskCatalog::VIDEO
                ? $this->videoSegmentDurations($model, $params)
                : [];
            $roleType = AgentTaskCatalog::executorRoleType($taskType);
            $agent = AiworkProjectAgent::where('uniacid', $uniacid)
                ->where('project_id', $projectId)
                ->where('role_type', $roleType)
                ->where('status', 0)
                ->orderBy('sort')
                ->first();
            if (empty($agent['id'])) {
                StatusCode::ERR('缺少可执行 ' . AgentTaskCatalog::label($taskType) . ' 的启用角色');
            }
            $agentRow = RoleCatalog::decorateAgent($agent->toArray());
            if (!in_array($taskType, $agentRow['allowed_tools'], true)) {
                StatusCode::ERR('执行角色未获得任务工具：' . $taskType);
            }

            $count = match ($taskType) {
                AgentTaskCatalog::IMAGE => max(1, min(10, intval($params['count'] ?? 1))),
                AgentTaskCatalog::VIDEO => max(1, count($segmentDurations)),
                default => 1,
            };
            for ($productIndex = 0; $productIndex < $count; $productIndex++) {
                $existing = AiworkProjectDispatchTask::where('project_id', $projectId)
                    ->where('source_artifact_id', $artifactId)
                    ->where('source_item_index', $itemIndex)
                    ->where('product_index', $productIndex)
                    ->where('task_type', $taskType)
                    ->first();
                if (!empty($existing['id'])) {
                    $tasks[] = $existing->toArray();
                    continue;
                }
                $objective = trim((string)($item['title'] ?? AgentTaskCatalog::label($taskType)));
                if ($taskType === AgentTaskCatalog::VIDEO && $count > 1) {
                    $objective .= sprintf(
                        '（视频分段 %d/%d，%d 秒）',
                        $productIndex + 1,
                        $count,
                        intval($segmentDurations[$productIndex] ?? 0)
                    );
                }
                $prompt = trim((string)($params['prompt'] ?? ''));
                if ($prompt !== '') {
                    $objective .= '：' . mb_substr($prompt, 0, 300);
                }
                $id = AiworkProjectDispatchTask::insertGetId([
                    'project_id' => $projectId,
                    'uniacid' => $uniacid,
                    'dispatch_request_id' => 0,
                    'agent_id' => intval($agentRow['id']),
                    'role_key' => (string)$agentRow['role_key'],
                    'objective' => mb_substr($objective, 0, 4000),
                    'depends_on' => '[]',
                    'sort' => min(
                        65000,
                        AgentTaskCatalog::roleSort($roleType) * 100
                            + $itemIndex * 1000
                            + min(999, $productIndex)
                    ),
                    'status' => 'queued',
                    'requires_paid_generation' => 1,
                    'estimated_yuan' => 0,
                    'task_mode' => AgentTaskCatalog::MODE_EXECUTE,
                    'task_type' => $taskType,
                    'source_artifact_id' => $artifactId,
                    'source_item_index' => $itemIndex,
                    'product_index' => $productIndex,
                ]);
                $tasks[] = AiworkProjectDispatchTask::where('id', intval($id))
                    ->firstOrFail()
                    ->toArray();
            }
        }
        return $tasks;
    }

    /**
     * @return array<int, int>
     */
    private function videoSegmentDurations(array $model, array $params): array
    {
        $modal = $this->modalServer->get(intval($model['modal_id'] ?? 0));
        $version = array_find(
            $modal['versions'] ?? [],
            static fn(array $item): bool =>
                intval($item['id'] ?? 0) === intval($model['version_id'] ?? 0)
        );
        if (empty($version['modalid'])) {
            StatusCode::ERR('视频处理模型版本不存在');
        }
        return VideoParams::splitVideoDurations(
            max(1, intval($params['duration'] ?? 5)),
            (string)$version['modalid']
        );
    }

    private function decodeJsonCandidate(string $content): ?array
    {
        $text = trim($content);
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
        $text = preg_replace('/\s*```$/', '', $text) ?? $text;
        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
        return is_array($decoded) ? $decoded : null;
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

    private function sampleParams(string $taskType, array $assetSample = []): array
    {
        return match ($taskType) {
            AgentTaskCatalog::IMAGE => [
                'product_id' => 'image',
                'mode' => 'createimg',
                'prompt' => '完整可执行提示词',
                'count' => 1,
                'ratio' => '1:1',
                'resolution' => '2K',
                'format' => 'png',
                'assets' => $assetSample,
            ],
            AgentTaskCatalog::VIDEO => [
                'product_id' => 'video',
                'mode' => 'reference',
                'prompt' => '完整可执行视频提示词',
                'count' => 1,
                'ratio' => '16:9',
                'resolution' => '1080p',
                'duration' => 5,
                'format' => 'mp4',
                'voice' => 'off',
                'assets' => $assetSample,
            ],
            AgentTaskCatalog::AUDIO => [
                'product_id' => 'audio',
                'prompt' => '音频生成描述',
                'count' => 1,
                'format' => 'mp3',
                'sample_rate' => 24000,
                'assets' => $assetSample,
            ],
            AgentTaskCatalog::SPEECH => [
                'product_id' => 'speech',
                'prompt' => '需要合成的旁白文本',
                'count' => 1,
                'speaker' => 'zh_female_vv_uranus_bigtts',
                'format' => 'mp3',
                'sample_rate' => 24000,
                'audio_config' => [
                    'speech_rate' => 0,
                    'loudness_rate' => 0,
                    'pitch_rate' => 0,
                ],
                'assets' => $assetSample,
            ],
            default => [],
        };
    }

    private function normalizeExecutionAssets(
        mixed $assets,
        array $availableAssets,
        int $itemIndex
    ): array {
        if (!is_array($assets)) {
            StatusCode::ERR('媒体执行计划第 ' . $itemIndex . ' 项 assets 格式不正确');
        }
        if ($assets === []) {
            return [];
        }

        $byKey = [];
        $byId = [];
        $byPath = [];
        $byUrl = [];
        foreach ($availableAssets as $available) {
            if (!is_array($available)) {
                continue;
            }
            $key = trim((string)($available['asset_key'] ?? ''));
            $id = intval($available['id'] ?? 0);
            $path = trim((string)($available['path'] ?? ''));
            $url = trim((string)($available['url'] ?? ''));
            if ($key !== '') {
                $byKey[$key] = $available;
            }
            if ($id > 0) {
                $byId[$id] = $available;
            }
            if ($path !== '') {
                $byPath[$path] = $available;
            }
            if ($url !== '') {
                $byUrl[$url] = $available;
            }
        }

        $normalized = [];
        $seen = [];
        foreach ($assets as $asset) {
            if (is_array($asset)) {
                $reference = $asset;
            } elseif (is_numeric($asset)) {
                $reference = ['id' => intval($asset)];
            } elseif (preg_match('/^https?:/i', trim((string)$asset)) === 1) {
                $reference = ['url' => trim((string)$asset)];
            } else {
                $reference = ['asset_key' => trim((string)$asset)];
            }
            $key = trim((string)($reference['asset_key'] ?? ''));
            $id = intval($reference['id'] ?? $reference['asset_id'] ?? 0);
            $path = trim((string)($reference['path'] ?? ''));
            $url = trim((string)($reference['url'] ?? ''));

            $matched = null;
            if ($key !== '') {
                $matched = $byKey[$key] ?? null;
            }
            if ($matched === null && $id > 0) {
                $matched = $byId[$id] ?? null;
            }
            if ($matched === null && $path !== '') {
                $matched = $byPath[$path] ?? null;
            }
            if ($matched === null && $url !== '') {
                $matched = $byUrl[$url] ?? null;
            }
            if (!is_array($matched)) {
                StatusCode::ERR(
                    '媒体执行计划第 ' . $itemIndex . ' 项引用了不存在的输入素材'
                );
            }

            $assetKey = trim((string)($matched['asset_key'] ?? ''));
            $assetId = intval($matched['id'] ?? 0);
            $assetPath = trim((string)($matched['path'] ?? ''));
            $assetUrl = trim((string)($matched['url'] ?? ''));
            $dedupeKey = $assetKey !== ''
                ? 'key:' . $assetKey
                : ($assetId > 0 ? 'id:' . $assetId : 'path:' . $assetPath . '|url:' . $assetUrl);
            if (isset($seen[$dedupeKey])) {
                continue;
            }
            $seen[$dedupeKey] = true;
            $normalized[] = [
                'asset_key' => $assetKey,
                'id' => $assetId,
                'name' => (string)($matched['name'] ?? '素材'),
                'path' => $assetPath,
                'url' => $assetUrl,
                'kind' => (string)($matched['kind'] ?? 'image'),
                'format' => (string)($matched['format'] ?? ''),
                'usage' => mb_substr(
                    trim((string)($reference['usage'] ?? '生成参考素材')),
                    0,
                    120
                ),
            ];
        }
        return $normalized;
    }

    private function validateExecutionParams(string $taskType, array $params): void
    {
        $prompt = trim((string)($params['prompt'] ?? ''));
        if ($prompt === '') {
            StatusCode::ERR(AgentTaskCatalog::label($taskType) . '提示词不能为空');
        }
        $assets = $params['assets'] ?? [];
        if (!is_array($assets)) {
            StatusCode::ERR(AgentTaskCatalog::label($taskType) . '输入素材格式不正确');
        }
        foreach ($assets as $asset) {
            if (
                !is_array($asset)
                || (
                    trim((string)($asset['path'] ?? '')) === ''
                    && trim((string)($asset['url'] ?? '')) === ''
                )
            ) {
                StatusCode::ERR(AgentTaskCatalog::label($taskType) . '输入素材缺少文件地址');
            }
        }
        if ($taskType === AgentTaskCatalog::IMAGE) {
            $modes = array_column(VideoParams::IMAGE_MODE, 'value');
            if (!in_array((string)($params['mode'] ?? 'createimg'), $modes, true)) {
                //StatusCode::ERR('图片生成模式不正确');
                $params['mode'] = 'createimg';
            }
            $ratios = array_column(VideoParams::IMAGE_RATIO, 'value');
            if (!in_array((string)($params['ratio'] ?? '1:1'), $ratios, true)) {
                $params['ratio'] = 'adaptive';
            }
            $resolutions = array_column(VideoParams::IMAGE_RESOLUTION, 'value');
            $resolution = (string)($params['resolution'] ?? '2K');
            if (
                !in_array($resolution, $resolutions, true)
                && preg_match('/^\d{3,5}x\d{3,5}$/i', $resolution) !== 1
            ) {
                //StatusCode::ERR('图片分辨率参数不正确');
                $params['resolution'] = '2K';
            }
        } elseif ($taskType === AgentTaskCatalog::VIDEO) {
            $duration = intval($params['duration'] ?? 0);
            if (
                $duration <= 0
                || $duration > VideoParams::MAX_VIDEO_TOTAL_DURATION
            ) {
                StatusCode::ERR(
                    '单个视频总时长必须在 1-'
                    . VideoParams::MAX_VIDEO_TOTAL_DURATION
                    . ' 秒之间'
                );
            }
            $modes = array_column(VideoParams::MODE, 'value');
            if (!in_array((string)($params['mode'] ?? 'reference'), $modes, true)) {
                //StatusCode::ERR('视频生成模式不正确');
                $params['mode'] = 'reference';
            }
            $resolutions = array_column(VideoParams::RESOLUTION, 'value');
            $resolution = (string)($params['resolution'] ?? '1080p');
            if (
                !in_array($resolution, $resolutions, true)
                && preg_match('/^\d{3,5}x\d{3,5}$/i', $resolution) !== 1
            ) {
                //StatusCode::ERR('视频分辨率参数不正确');
                $params['resolution'] = '720p';
            }
            $formats = array_column(VideoParams::FORMAT, 'value');
            if (!in_array((string)($params['format'] ?? 'mp4'), $formats, true)) {
                //StatusCode::ERR('视频格式参数不正确');
                $params['format'] = 'mp4';
            }
        } elseif ($taskType === AgentTaskCatalog::AUDIO) {
            $formats = array_column(VideoParams::AUDIO_FORMAT, 'value');
            if (!in_array((string)($params['format'] ?? 'mp3'), $formats, true)) {
                //StatusCode::ERR('音频格式参数不正确');
                $params['format'] = 'mp3';
            }
        } elseif ($taskType === AgentTaskCatalog::SPEECH) {
            if (trim((string)($params['speaker'] ?? '')) === '') {
                StatusCode::ERR('语音合成音色ID不能为空');
            }
            $formats = array_column(VideoParams::SPEECH_FORMAT, 'value');
            if (!in_array((string)($params['format'] ?? 'mp3'), $formats, true)) {
                //StatusCode::ERR('语音合成格式参数不正确');
                $params['format'] = 'mp3';
            }
        }
    }
}
