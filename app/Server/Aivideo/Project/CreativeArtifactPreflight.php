<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

/**
 * 创意产物进入质检前的本地确定性校验。
 */
final class CreativeArtifactPreflight
{
    private const PLACEHOLDER_PATTERN = '/待定|待补充|待确认|此处补充|未填写|未知值|TBD|TODO|FIXME/iu';

    /**
     * @param array<string, mixed> $project
     * @return array<int, string>
     */
    public static function rules(array $project, string $roleType): array
    {
        $rules = [
            '只能使用项目已确认事实、当前产物和可用素材白名单中的内容，不得编造参数、地址或素材。',
            '禁止输出待定、待补充、TBD、TODO、未知值或空字段占位。',
            '必须遵守项目简报、已确认材料和上游产物中的硬约束。',
        ];
        $output = is_array($project['output'] ?? null)
            ? $project['output']
            : json_decode((string)($project['output_spec'] ?? ''), true);
        $output = is_array($output) ? $output : [];
        if (!ProjectParams::toBoolCompat($output['needs_video'] ?? false)) {
            $rules[] = '本阶段仅交付图片，不得编写视频分镜、声音或剪辑执行内容。';
        } elseif (!ProjectParams::toBoolCompat($output['needs_image'] ?? false)) {
            $rules[] = '本阶段仅交付视频，不得输出图片生成任务。';
        }
        if ($roleType === RoleCatalog::STORYBOARD_DIRECTOR) {
            $rules[] = '每个镜头必须写清景别、主体、动作、时长和连续性，并遵守主体可见范围约束。';
        } elseif ($roleType === RoleCatalog::SCRIPTWRITER) {
            $rules[] = '脚本必须包含画面、旁白或台词、节奏和时长，不得留下未完成段落。';
        } elseif ($roleType === RoleCatalog::CREATIVE_PLANNER) {
            $rules[] = '视觉方案必须能由当前角色、场景、道具和素材直接执行，不得只写抽象风格词。';
        }
        foreach (CreativeQualityCatalog::preflightRequirements(
            self::creativeType($project)
        ) as $requirement) {
            $rules[] = '生成前必备信息：' . (string)$requirement['label'] . '。';
        }
        foreach (self::hardConstraints($project) as $constraint) {
            $rules[] = '已确认硬约束：' . $constraint;
        }
        return array_values(array_unique($rules));
    }

    /**
     * @param array<string, mixed> $project
     * @param array<int, array<string, mixed>> $inputAssets
     * @return array{passed: bool, errors: array<int, array{code: string, message: string, instruction: string}>}
     */
    public static function validate(
        array $project,
        string $roleType,
        string $artifactType,
        string $content,
        array $inputAssets = [],
        string $context = ''
    ): array {
        $errors = [];
        $content = trim($content);
        if ($content === '') {
            $errors[] = self::error(
                'empty_content',
                '本轮产物为空。',
                '重新输出可执行的完整产物。'
            );
        }

        if ($content !== '' && preg_match_all(
            self::PLACEHOLDER_PATTERN,
            $content,
            $matches
        ) > 0) {
            $examples = array_values(array_unique(array_map('strval', $matches[0] ?? [])));
            $errors[] = self::error(
                'placeholder_content',
                '产物包含未完成占位：' . implode('、', array_slice($examples, 0, 6)),
                '补全所有占位内容；无法从已确认材料确定时，不得编造，应明确列出阻塞事实。'
            );
        }

        $brief = self::brief($project);
        $expectedDuration = intval($brief['duration'] ?? 0);
        if (
            $expectedDuration > 0
            && preg_match_all('/总时长\s*[:：]?\s*(\d{1,4})\s*(?:秒|s)/iu', $content, $matches) > 0
        ) {
            $duration = max(array_map('intval', $matches[1] ?? [0]));
            if ($duration > $expectedDuration) {
                $errors[] = self::error(
                    'duration_overflow',
                    '产物总时长 ' . $duration . ' 秒超过项目规格 ' . $expectedDuration . ' 秒。',
                    '压缩分镜和脚本节奏，使总时长不超过 ' . $expectedDuration . ' 秒。'
                );
            }
        }

        if ($content !== '') {
            $allowedKeys = [];
            foreach ($inputAssets as $asset) {
                $key = trim((string)($asset['asset_key'] ?? ''));
                if ($key !== '') {
                    $allowedKeys[$key] = true;
                }
            }
            if (preg_match_all('/material_\d+/i', $content, $matches) > 0) {
                $referenced = array_values(array_unique(array_map(
                    static fn(string $key): string => strtolower($key),
                    $matches[0] ?? []
                )));
                foreach ($referenced as $key) {
                    if (!isset($allowedKeys[$key])) {
                        $errors[] = self::error(
                            'unknown_asset',
                            '产物引用了不存在的素材标识：' . $key,
                            '只能引用当前项目可用输入素材，并保持素材标识完全一致。'
                        );
                    }
                }
            }
        }

        if (
            $artifactType === 'shot_list'
            && $content !== ''
            && !str_contains($content, '镜头')
            && !str_contains($content, '分镜')
        ) {
            $errors[] = self::error(
                'shot_list_structure',
                '分镜产物没有可识别的镜头或分镜结构。',
                '按镜头编号输出景别、主体、动作、时长、转场和连续性。'
            );
        }

        $creativeType = self::creativeType($project);
        $confirmedFacts = self::confirmedFactsText($project);
        $output = self::output($project);
        foreach (CreativeQualityCatalog::preflightRequirements($creativeType) as $requirement) {
            $kind = (string)($requirement['kind'] ?? 'fact');
            $satisfied = match ($kind) {
                'image_asset' => count(array_filter(
                    $inputAssets,
                    static fn(array $asset): bool =>
                        strtolower((string)($asset['kind'] ?? '')) === 'image'
                )) > 0,
                'output_size' => trim((string)($output['aspect_ratio'] ?? '')) !== ''
                    && trim((string)($output['resolution'] ?? '')) !== '',
                'duration' => intval($brief['duration'] ?? 0) > 0,
                'brief_objective' => trim((string)($brief['objective'] ?? '')) !== '',
                default => self::containsAnyAlias(
                    $confirmedFacts,
                    is_array($requirement['aliases'] ?? null)
                        ? $requirement['aliases']
                        : []
                ),
            };
            if (!$satisfied) {
                $errors[] = self::error(
                    'required_' . (string)$requirement['key'],
                    '缺少生成前必备信息：' . (string)$requirement['label'] . '。',
                    '请补充该项已确认事实或对应素材；不得由生成角色自行编造。'
                );
            }
        }

        return [
            'passed' => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * @param array<string, mixed> $project
     * @return array<int, string>
     */
    public static function hardConstraints(array $project): array
    {
        $brief = self::brief($project);
        $items = is_array($brief['constraints'] ?? null)
            ? array_values($brief['constraints'])
            : [];
        foreach (is_array($brief['materials'] ?? null)
            ? $brief['materials']
            : [] as $material) {
            if (!is_array($material)) {
                continue;
            }
            foreach (is_array($material['answers'] ?? null)
                ? $material['answers']
                : [] as $answer) {
                if (is_scalar($answer)) {
                    $items[] = (string)$answer;
                }
            }
        }
        $constraints = [];
        foreach ($items as $item) {
            $text = mb_substr(trim((string)$item), 0, 500);
            if (
                $text !== ''
                && preg_match('/必须|不得|禁止|严禁|始终|完整|保留|不能|不可|不裁切/iu', $text)
            ) {
                $constraints[] = $text;
            }
        }
        return array_values(array_unique(array_slice($constraints, 0, 20)));
    }

    /**
     * @param array<string, mixed> $project
     * @return array<string, mixed>
     */
    private static function brief(array $project): array
    {
        $brief = $project['brief'] ?? [];
        if (!is_array($brief)) {
            $brief = json_decode((string)$brief, true);
        }
        return is_array($brief) ? $brief : [];
    }

    /**
     * @param array<string, mixed> $project
     * @return array<string, mixed>
     */
    private static function output(array $project): array
    {
        $output = $project['output'] ?? $project['output_spec'] ?? [];
        if (!is_array($output)) {
            $output = json_decode((string)$output, true);
        }
        return is_array($output) ? $output : [];
    }

    /**
     * @param array<string, mixed> $project
     */
    private static function creativeType(array $project): string
    {
        $output = self::output($project);
        $brief = self::brief($project);
        $type = CreativeQualityCatalog::normalizeType(
            $output['creative_type'] ?? '',
            (string)($project['project_mode'] ?? '')
        );
        if ($type !== '') {
            return $type;
        }
        return CreativeQualityCatalog::typeFromLabel(
            (string)($brief['objective'] ?? '')
        );
    }

    /**
     * @param array<string, mixed> $project
     */
    private static function confirmedFactsText(array $project): string
    {
        $brief = self::brief($project);
        $parts = [];
        foreach (['title', 'objective', 'audience', 'platform', 'style'] as $key) {
            $value = trim((string)($brief[$key] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }
        foreach (is_array($brief['constraints'] ?? null)
            ? $brief['constraints']
            : [] as $constraint) {
            $parts[] = (string)$constraint;
        }
        foreach (is_array($brief['materials'] ?? null)
            ? $brief['materials']
            : [] as $material) {
            if (!is_array($material)) {
                continue;
            }
            $answers = array_values(array_filter(array_map(
                static fn(mixed $answer): string => trim((string)$answer),
                is_array($material['answers'] ?? null) ? $material['answers'] : []
            )));
            if ($answers !== []) {
                $parts[] = trim((string)($material['question'] ?? ''))
                    . ' ' . implode(' ', $answers);
            }
        }
        return implode("\n", $parts);
    }

    /**
     * @param array<int, mixed> $aliases
     */
    private static function containsAnyAlias(string $text, array $aliases): bool
    {
        foreach ($aliases as $alias) {
            $alias = trim((string)$alias);
            if ($alias !== '' && str_contains($text, $alias)) {
                return true;
            }
        }
        return false;
    }

    private static function containsAffirmedTerm(string $content, string $term): bool
    {
        $offset = 0;
        $termLength = mb_strlen($term);
        while (($position = mb_strpos($content, $term, $offset)) !== false) {
            $before = mb_substr($content, max(0, $position - 10), 10);
            $after = mb_substr($content, $position + $termLength, 10);
            if (!preg_match('/不得|禁止|严禁|避免|不要|不能|不使用|不采用|排除|取消/iu', $before . $after)) {
                return true;
            }
            $offset = $position + $termLength;
        }
        return false;
    }

    /**
     * @return array{code: string, message: string, instruction: string}
     */
    private static function error(string $code, string $message, string $instruction): array
    {
        return [
            'code' => $code,
            'message' => mb_substr($message, 0, 500),
            'instruction' => mb_substr($instruction, 0, 500),
        ];
    }
}
