<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

use App\Common\StatusCode;
use App\Model\Aivideo\AiworkProjectArtifact;
use App\Server\Aivideo\AiworkServer;
use App\Server\Aivideo\ModalServer;
use App\Server\Aivideo\VideoParams;
use Hyperf\Di\Annotation\Inject;

/**
 * 只执行媒体任务的 Agent 入口。该方法不读取或调用角色对话模型。
 */
final class AgentTaskExecutor
{
    #[Inject]
    protected AiworkServer $aiworkServer;

    #[Inject]
    protected ModalServer $modalServer;

    public function execute(
        int $uniacid,
        array $project,
        array $agent,
        array $dispatchTask
    ): array {
        $taskType = (string)($dispatchTask['task_type'] ?? '');
        AgentTaskCatalog::validateTaskType($taskType);

        $allowedTools = RoleCatalog::agentConfig(
            (string)($agent['role_type'] ?? $agent['role_key'] ?? '')
        )['allowed_tools'];
        if (!in_array($taskType, $allowedTools, true)) {
            StatusCode::ERR('执行角色未获得任务工具：' . $taskType);
        }

        $artifactId = intval($dispatchTask['source_artifact_id'] ?? 0);
        $itemIndex = intval($dispatchTask['source_item_index'] ?? -1);
        $productIndex = max(0, intval($dispatchTask['product_index'] ?? 0));
        $artifact = AiworkProjectArtifact::where('uniacid', $uniacid)
            ->where('project_id', intval($project['id'] ?? 0))
            ->where('id', $artifactId)
            ->first();
        if (empty($artifact['id'])) {
            StatusCode::ERR('执行参数来源产物不存在');
        }
        $artifactRow = $artifact->toArray();
        $contentJson = $this->decodeJson($artifactRow['content_json'] ?? null);
        $items = is_array($contentJson['items'] ?? null) ? $contentJson['items'] : [];
        $item = $items[$itemIndex] ?? null;
        if (!is_array($item)) {
            StatusCode::ERR('执行参数条目不存在');
        }
        if ((string)($item['task_type'] ?? '') !== $taskType) {
            StatusCode::ERR('执行任务类型与参数条目不一致');
        }
        $rawParams = $item['execution_params'] ?? null;
        if (!is_array($rawParams)) {
            StatusCode::ERR('执行参数格式不正确');
        }

        $productType = AgentTaskCatalog::productType($taskType);
        $adjustment = $this->adjustmentMetadata($dispatchTask);
        $adjustmentForm = is_array($adjustment['form_params'] ?? null)
            ? $adjustment['form_params']
            : [];
        $models = $this->decodeJson($project['generation_models'] ?? null);
        $model = is_array($models[$productType] ?? null) ? $models[$productType] : [];
        $modalId = intval($adjustmentForm['modal_id'] ?? $model['modal_id'] ?? 0);
        $versionId = intval(
            $adjustmentForm['version_id'] ?? $model['version_id'] ?? 0
        );
        if ($modalId <= 0 || $versionId <= 0) {
            StatusCode::ERR('项目未配置' . AgentTaskCatalog::label($taskType) . '模型');
        }
        $modal = $this->modalServer->get($modalId);
        $version = array_find(
            $modal['versions'] ?? [],
            static fn(array $item): bool => intval($item['id'] ?? 0) === $versionId
        );
        if (empty($version['modalid'])) {
            StatusCode::ERR(AgentTaskCatalog::label($taskType) . '模型版本不存在');
        }
        $capabilities = VideoParams::getAvailableOptions(
            (string)$version['modalid'],
            $productType
        );

        if ($adjustment !== []) {
            $rawParams = $this->prepareAdjustmentParams(
                $taskType,
                $rawParams,
                $adjustment,
                $capabilities
            );
        }
        if ($taskType === AgentTaskCatalog::VIDEO && $adjustment === []) {
            $brief = $this->decodeJson($project['brief'] ?? null);
            $rawParams = $this->prepareVideoSegment(
                $rawParams,
                $productIndex,
                intval(($rawParams['duration'] ?? null) ?: ($brief['duration'] ?? 5)),
                (string)$version['modalid']
            );
        }
        $params = $this->prepareParams(
            $taskType,
            $productType,
            $rawParams,
            $project,
            $productIndex,
            $capabilities
        );
        if ($taskType === AgentTaskCatalog::IMAGE) {
            $styleId = intval(
                $adjustmentForm['style_id']
                ?? $model['style_id']
                ?? $rawParams['style_id']
                ?? ''
            );
            if ($styleId > 0) {
                $params['style_id'] = $styleId;
            }
        }
        $params['project_id'] = intval($project['id'] ?? 0);
        $params['project_dispatch_task_id'] = intval($dispatchTask['id'] ?? 0);
        $params['modal_id'] = $modalId;
        $params['version_id'] = $versionId;
        
        $task = $this->aiworkServer->create(
            uniacid: $uniacid,
            adminid: intval($project['adminid'] ?? 0),
            data: $params,
            pagetype: 'project',
            allowBatchChat: true
        );
        if (intval($task['id'] ?? 0) <= 0) {
            StatusCode::ERR(AgentTaskCatalog::label($taskType) . '任务提交失败');
        }
        return $task;
    }

    /**
     * 结果调整复用原任务参数，并自动加入当前结果素材和调整提示词。
     */
    private function prepareAdjustmentParams(
        string $taskType,
        array $params,
        array $adjustment,
        array $capabilities
    ): array {
        $prompt = trim((string)($adjustment['adjustment_prompt'] ?? ''));
        if ($prompt === '') {
            $prompt = trim((string)($adjustment['instruction'] ?? ''));
        }
        if ($prompt === '') {
            StatusCode::ERR('AI 调整要求不能为空');
        }

        $formParams = is_array($adjustment['form_params'] ?? null)
            ? $adjustment['form_params']
            : [];
        unset(
            $formParams['modal_id'],
            $formParams['version_id'],
            $formParams['chatid'],
            $formParams['workspace_id'],
            $formParams['product_id'],
            $formParams['product_type'],
            $formParams['canvas_id'],
            $formParams['canvas_node_key'],
            $formParams['canvas_node_record_id'],
            $formParams['prompt']
        );
        $params = array_replace($params, $formParams);
        $params['prompt'] = $prompt;
        $params['count'] = 1;
        $sourceAssets = $this->normalizeAssets($adjustment['source_assets'] ?? []);
        $formAssets = $this->normalizeAssets($params['assets'] ?? []);
        if ($formAssets !== []) {
            $sourceAssets = $formAssets;
        }
        $sourceAssets = array_values(array_filter(
            $sourceAssets,
            static fn(array $asset): bool =>
                in_array((string)($asset['kind'] ?? ''), ['image', 'video'], true)
        ));
        if (
            $sourceAssets !== []
            && in_array($taskType, [AgentTaskCatalog::IMAGE, AgentTaskCatalog::VIDEO], true)
        ) {
            $params['assets'] = $sourceAssets;
        }

        if ($taskType === AgentTaskCatalog::IMAGE) {
            $mode = $this->firstSupportedString(
                ['edit', 'reference'],
                $capabilities['mode'] ?? []
            );
            if ($mode !== '') {
                $params['mode'] = $mode;
            }
        } elseif ($taskType === AgentTaskCatalog::VIDEO) {
            $mode = $this->firstSupportedString(
                ['edit', 'reference'],
                $capabilities['mode'] ?? []
            );
            if ($mode !== '') {
                $params['mode'] = $mode;
            }
        }

        return $params;
    }

    private function adjustmentMetadata(array $dispatchTask): array
    {
        $metadata = $this->decodeJson($dispatchTask['depends_on'] ?? null);
        return (string)($metadata['type'] ?? '') === 'generated_result_adjustment'
            ? $metadata
            : [];
    }

    private function firstSupportedString(array $desired, array $options): string
    {
        $values = array_values(array_filter(array_map(
            static fn(mixed $option): string => is_array($option)
                ? trim((string)($option['value'] ?? ''))
                : trim((string)$option),
            $options
        )));
        foreach ($desired as $candidate) {
            if (in_array($candidate, $values, true)) {
                return $candidate;
            }
        }
        return '';
    }

    private function prepareParams(
        string $taskType,
        string $productType,
        array $params,
        array $project,
        int $productIndex,
        array $capabilities
    ): array {
        $output = $this->decodeJson($project['output_spec'] ?? null);
        $brief = $this->decodeJson($project['brief'] ?? null);
        $params = array_replace([
            'chatid' => 0,
            'workspace_id' => intval($project['workspace_id'] ?? 0),
            'product_id' => $productType,
            'product_type' => $productType,
            'count' => 1,
            'assets' => [],
        ], $params);

        unset(
            $params['modal_id'],
            $params['version_id'],
            $params['chatid'],
            $params['product_type'],
            $params['canvas_id'],
            $params['canvas_node_key'],
            $params['canvas_node_record_id']
        );
        $params['chatid'] = intval($project['chat_id'] ?? 0);
        $params['workspace_id'] = intval($project['workspace_id'] ?? 0);
        $params['product_id'] = $productType;
        $params['count'] = 1;
        $params['assets'] = $this->normalizeAssets($params['assets'] ?? []);
        $params['prompt'] = trim((string)($params['prompt'] ?? ''));
        if ($params['prompt'] === '') {
            StatusCode::ERR(AgentTaskCatalog::label($taskType) . '提示词不能为空');
        }
        if (
            $productIndex > 0
            && !in_array($productType, [
                VideoParams::PRODUCT_TYPE_IMAGE,
                VideoParams::PRODUCT_TYPE_VIDEO,
            ], true)
        ) {
            StatusCode::ERR('只有图片或视频分段任务支持多产品拆分');
        }

        return match ($taskType) {
            AgentTaskCatalog::IMAGE => $this->prepareImage($params, $output, $capabilities),
            AgentTaskCatalog::VIDEO => $this->prepareVideo($params, $output, $brief, $capabilities),
            AgentTaskCatalog::AUDIO => $this->prepareAudio($params, $capabilities),
            AgentTaskCatalog::SPEECH => $this->prepareSpeech($params, $capabilities),
            default => $params,
        };
    }

    private function prepareImage(array $params, array $output, array $capabilities): array
    {
        $ratio = trim((string)($params['ratio'] ?? ($output['aspect_ratio'] ?? '1:1')));
        $params['ratio'] = $this->supportedStringValue(
            $ratio !== '' ? $ratio : '1:1',
            $capabilities['ratio'] ?? []
        );
        $params['mode'] = trim((string)($params['mode'] ?? ''));
        $params['mode'] = $params['mode'] !== '' ? $params['mode'] : VideoParams::IMAGE_MODE_CREATEIMG;
        $params['mode'] = $this->supportedStringValue(
            $params['mode'],
            $capabilities['mode'] ?? []
        );
        $params['resolution'] = $this->supportedImageResolution(
            (string)($params['resolution'] ?? ($output['resolution'] ?? '2048x2048')),
            $capabilities['resolution'] ?? []
        );
        $params['format'] = trim((string)($params['format'] ?? 'png')) ?: 'png';

        if ($params['ratio'] !== 'adaptive') {
            $ratioOption = array_find(
                VideoParams::IMAGE_RATIO,
                static fn(array $item): bool => (string)$item['value'] === $params['ratio']
            );
            if (empty($ratioOption['width']) || empty($ratioOption['height'])) {
                StatusCode::ERR('图片比例参数不正确');
            }
            $scale = match ($params['resolution']) {
                '4K' => 2,
                '1.5K' => 0.75,
                '1K' => 0.5,
                default => 1,
            };
            $params['image_width'] = intval(
                $params['image_width'] ?? round($ratioOption['width'] * $scale)
            );
            $params['image_height'] = intval(
                $params['image_height'] ?? round($ratioOption['height'] * $scale)
            );
        }
        return $params;
    }

    private function prepareVideo(
        array $params,
        array $output,
        array $brief,
        array $capabilities
    ): array
    {
        $params['mode'] = trim((string)($params['mode'] ?? ''));
        $params['mode'] = $params['mode'] !== '' ? $params['mode'] : VideoParams::VIDEO_MODE_REFERENCE;
        $params['mode'] = $this->supportedStringValue(
            $params['mode'],
            $capabilities['mode'] ?? []
        );
        $params['ratio'] = $this->supportedStringValue(
            trim((string)($params['ratio'] ?? ($output['aspect_ratio'] ?? '16:9'))),
            $capabilities['ratio'] ?? []
        );
        $params['resolution'] = $this->supportedVideoResolution(
            (string)($params['resolution'] ?? ($output['resolution'] ?? '1080p')),
            $capabilities['resolution'] ?? []
        );
        $params['duration'] = $this->supportedNumericValue(
            intval($params['duration'] ?? ($brief['duration'] ?? 5)),
            $capabilities['duration'] ?? []
        );
        $params['format'] = $this->supportedStringValue(
            trim((string)($params['format'] ?? 'mp4')) ?: 'mp4',
            $capabilities['format'] ?? []
        );
        $params['voice'] = (string)($params['voice'] ?? 'off') === 'on' ? 'on' : 'off';
        return $params;
    }

    private function prepareVideoSegment(
        array $params,
        int $productIndex,
        int $totalDuration,
        string $modelId
    ): array {
        $totalDuration = max(1, $totalDuration);
        if ($totalDuration > VideoParams::MAX_VIDEO_TOTAL_DURATION) {
            StatusCode::ERR(
                '单个视频总时长不能超过 '
                . VideoParams::MAX_VIDEO_TOTAL_DURATION
                . ' 秒'
            );
        }
        $durations = VideoParams::splitVideoDurations($totalDuration, $modelId);
        if (!isset($durations[$productIndex])) {
            StatusCode::ERR('视频分段序号超出可用范围');
        }
        if (count($durations) <= 1) {
            $params['duration'] = $durations[0];
            return $params;
        }

        $prompt = trim((string)($params['prompt'] ?? ''));
        if ($prompt === '') {
            StatusCode::ERR('视频生成提示词不能为空');
        }
        $segmentDuration = $durations[$productIndex];
        $start = array_sum(array_slice($durations, 0, $productIndex));
        $end = $start + $segmentDuration;
        $durationOptions = VideoParams::videoDurationOptions($modelId);
        $modelLimit = $durationOptions !== [] ? max($durationOptions) : max($durations);
        $params['duration'] = $segmentDuration;
        $params['prompt'] = $prompt
            . "\n\n【视频分段约束】目标总时长为 {$totalDuration} 秒；"
            . '当前模型单次只能生成 ' . $modelLimit . ' 秒以内，'
            . '本任务生成第 ' . ($productIndex + 1) . '/' . count($durations)
            . " 段，时长 {$segmentDuration} 秒，对应整片 {$start}-{$end} 秒。"
            . '请保持人物、商品、场景、画幅、光线与镜头方向一致；'
            . '本段只完成所分配时间段的动作，不要把整片内容压缩进本段，也不要添加与时段不符的片尾总结。';
        return $params;
    }

    private function prepareAudio(array $params, array $capabilities): array
    {
        $params['format'] = $this->supportedStringValue(
            trim((string)($params['format'] ?? 'mp3')) ?: 'mp3',
            $capabilities['format'] ?? []
        );
        $params['sample_rate'] = $this->supportedNumericValue(
            intval($params['sample_rate'] ?? 24000),
            $capabilities['sample_rate'] ?? []
        );
        $params['audio_config'] = is_array($params['audio_config'] ?? null)
            ? $params['audio_config']
            : [];
        $params['enable_subtitle'] = !empty($params['enable_subtitle']);
        return $params;
    }

    private function prepareSpeech(array $params, array $capabilities): array
    {
        $params['format'] = $this->supportedStringValue(
            trim((string)($params['format'] ?? 'mp3')) ?: 'mp3',
            $capabilities['format'] ?? []
        );
        $params['sample_rate'] = $this->supportedNumericValue(
            intval($params['sample_rate'] ?? 24000),
            $capabilities['sample_rate'] ?? []
        );
        $params['audio_config'] = is_array($params['audio_config'] ?? null)
            ? $params['audio_config']
            : [];
        return $params;
    }

    private function supportedStringValue(string $desired, array $options): string
    {
        $values = array_values(array_filter(array_map(
            static fn(mixed $option): string => is_array($option)
                ? trim((string)($option['value'] ?? ''))
                : trim((string)$option),
            $options
        )));
        if ($values === []) {
            return $desired;
        }
        if (in_array($desired, $values, true)) {
            return $desired;
        }
        return $values[0];
    }

    private function supportedNumericValue(int $desired, array $options): int
    {
        $values = array_values(array_filter(array_map(
            static fn(mixed $option): int => is_array($option)
                ? intval($option['value'] ?? 0)
                : intval($option),
            $options
        ), static fn(int $value): bool => $value > 0));
        if ($values === []) {
            return $desired;
        }
        if (in_array($desired, $values, true)) {
            return $desired;
        }
        sort($values);
        $selected = $values[0];
        foreach ($values as $value) {
            if ($value > $desired) {
                break;
            }
            $selected = $value;
        }
        return $selected;
    }

    private function supportedImageResolution(string $desired, array $options): string
    {
        $normalized = $this->imageResolution($desired);
        $values = array_values(array_filter(array_map(
            static fn(mixed $option): string => is_array($option)
                ? trim((string)($option['value'] ?? ''))
                : trim((string)$option),
            $options
        )));
        if ($values === []) {
            return $normalized;
        }
        if (in_array($normalized, $values, true)) {
            return $normalized;
        }
        $ranks = ['1K' => 1, '1.5K' => 2, '2K' => 3, '4K' => 4];
        $desiredRank = $ranks[$normalized] ?? 1;
        usort(
            $values,
            static fn(string $left, string $right): int =>
                ($ranks[$left] ?? 0) <=> ($ranks[$right] ?? 0)
        );
        $selected = $values[0];
        foreach ($values as $value) {
            if (($ranks[$value] ?? 0) > $desiredRank) {
                break;
            }
            $selected = $value;
        }
        return $selected;
    }

    private function supportedVideoResolution(string $desired, array $options): string
    {
        $normalized = $this->videoResolution($desired);
        $values = array_values(array_filter(array_map(
            static fn(mixed $option): string => is_array($option)
                ? trim((string)($option['value'] ?? ''))
                : trim((string)$option),
            $options
        )));
        if ($values === []) {
            return $normalized;
        }
        if (in_array($normalized, $values, true)) {
            return $normalized;
        }
        $ranks = ['480p' => 1, '720p' => 2, '1080p' => 3, '4k' => 4];
        $desiredRank = $ranks[$normalized] ?? 1;
        usort(
            $values,
            static fn(string $left, string $right): int =>
                ($ranks[$left] ?? 0) <=> ($ranks[$right] ?? 0)
        );
        $selected = $values[0];
        foreach ($values as $value) {
            if (($ranks[$value] ?? 0) > $desiredRank) {
                break;
            }
            $selected = $value;
        }
        return $selected;
    }

    private function normalizeAssets(mixed $assets): array
    {
        if (!is_array($assets)) {
            return [];
        }
        return array_values(array_filter(array_map(
            static function (mixed $asset): ?array {
                if (!is_array($asset)) {
                    return null;
                }
                $path = trim((string)($asset['path'] ?? ''));
                $url = trim((string)($asset['url'] ?? ''));
                if ($path === '' && $url === '') {
                    return null;
                }
                return [
                    'id' => intval($asset['id'] ?? 0),
                    'name' => trim((string)($asset['name'] ?? '素材')),
                    'path' => $path,
                    'url' => $url,
                    'kind' => trim((string)($asset['kind'] ?? 'image')),
                    'format' => trim((string)($asset['format'] ?? '')),
                ];
            },
            $assets
        )));
    }

    private function imageResolution(string $value): string
    {
        $normalized = strtolower($value);
        if (
            str_contains($normalized, '4k')
            || str_contains($normalized, '3840')
            || str_contains($normalized, '4096')
        ) {
            return '4K';
        }
        if (str_contains($normalized, '1.5k') || str_contains($normalized, '1536')) {
            return '1.5K';
        }
        if (
            str_contains($normalized, '2k')
            || str_contains($normalized, '2048')
            || str_contains($normalized, '2304')
            || str_contains($normalized, '2560')
        ) {
            return '2K';
        }
        return '1K';
    }

    private function videoResolution(string $value): string
    {
        $normalized = strtolower($value);
        if (str_contains($normalized, '4k')) {
            return '4k';
        }
        if (str_contains($normalized, '720')) {
            return '720p';
        }
        if (str_contains($normalized, '480')) {
            return '480p';
        }
        return '1080p';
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
}
