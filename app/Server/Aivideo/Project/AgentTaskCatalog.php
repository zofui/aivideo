<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

use App\Common\StatusCode;
use App\Server\Aivideo\VideoParams;

/**
 * Agent 执行任务与现有 AI 媒体任务入口的固定映射。
 */
final class AgentTaskCatalog
{
    public const MODE_PLAN = 'plan';
    public const MODE_EXECUTE = 'execute';

    public const IMAGE = ProjectParams::TOOL_IMAGE_GENERATE;
    public const VIDEO = ProjectParams::TOOL_VIDEO_GENERATE;
    public const AUDIO = ProjectParams::TOOL_AUDIO_GENERATE;
    public const SPEECH = ProjectParams::TOOL_SPEECH_GENERATE;

    public const EXECUTABLE_TYPES = [
        self::IMAGE,
        self::VIDEO,
        self::AUDIO,
        self::SPEECH,
    ];

    public static function productType(string $taskType): string
    {
        return match ($taskType) {
            self::IMAGE => VideoParams::PRODUCT_TYPE_IMAGE,
            self::VIDEO => VideoParams::PRODUCT_TYPE_VIDEO,
            self::AUDIO => VideoParams::PRODUCT_TYPE_AUDIO,
            self::SPEECH => VideoParams::PRODUCT_TYPE_SPEECH,
            default => self::unsupported($taskType),
        };
    }

    public static function label(string $taskType): string
    {
        return match ($taskType) {
            self::IMAGE => '图片生成',
            self::VIDEO => '视频生成',
            self::AUDIO => '音频生成',
            self::SPEECH => '语音合成',
            default => $taskType,
        };
    }

    public static function executorRoleType(string $taskType): string
    {
        return match ($taskType) {
            self::IMAGE, self::VIDEO => RoleCatalog::CINEMATOGRAPHER_GENERATOR,
            self::AUDIO, self::SPEECH => RoleCatalog::SOUND_DIRECTOR,
            default => self::unsupported($taskType),
        };
    }

    /**
     * @return array<int, string>
     */
    public static function planningTaskTypes(string $roleType, string $projectMode): array
    {
        if ($roleType === RoleCatalog::PROMPT_TECHNICAL_DIRECTOR) {
            return match ($projectMode) {
                ProjectModeCatalog::IMAGE => [self::IMAGE],
                ProjectModeCatalog::VIDEO => [self::IMAGE, self::VIDEO],
                default => [],
            };
        }
        if ($roleType === RoleCatalog::SOUND_DIRECTOR) {
            return ProjectModeCatalog::includesVideo($projectMode)
                ? [self::AUDIO, self::SPEECH]
                : [];
        }
        return [];
    }

    public static function isMediaPlannerRole(string $roleType): bool
    {
        return in_array($roleType, [
            RoleCatalog::PROMPT_TECHNICAL_DIRECTOR,
            RoleCatalog::SOUND_DIRECTOR,
        ], true);
    }

    public static function isExecutionOnlyRole(string $roleType): bool
    {
        return $roleType === RoleCatalog::CINEMATOGRAPHER_GENERATOR;
    }

    public static function roleRequiresVideo(string $roleType): bool
    {
        return in_array($roleType, [
            RoleCatalog::STORYBOARD_DIRECTOR,
            RoleCatalog::SOUND_DIRECTOR,
            RoleCatalog::EDITOR_COMPOSITOR,
        ], true);
    }

    /**
     * @param array<int, string> $roles
     * @return array<int, string>
     */
    public static function filterRolesRequiringVideo(
        array $roles,
        bool $needsVideo
    ): array {
        return array_values(array_filter(
            $roles,
            static fn(string $role): bool =>
                $needsVideo || !self::roleRequiresVideo($role)
        ));
    }

    /**
     * @param array<int, string> $taskTypes
     * @return array<int, string>
     */
    public static function filterPlanningTaskTypes(
        array $taskTypes,
        bool $needsImage,
        bool $needsVideo
    ): array {
        return array_values(array_filter(
            $taskTypes,
            static fn(string $taskType): bool => match ($taskType) {
                self::IMAGE => $needsImage,
                self::VIDEO, self::AUDIO, self::SPEECH => $needsVideo,
                default => false,
            }
        ));
    }

    public static function roleSort(string $roleType): int
    {
        return intval((RoleCatalog::get($roleType) ?? [])['sort'] ?? 10);
    }

    public static function validateTaskType(string $taskType): void
    {
        if (!in_array($taskType, self::EXECUTABLE_TYPES, true)) {
            self::unsupported($taskType);
        }
    }

    private static function unsupported(string $taskType): never
    {
        StatusCode::ERR(
            $taskType === ProjectParams::TOOL_RENDER_SUBMIT
                ? '当前后端尚未提供成片渲染任务方法'
                : '不支持的 Agent 媒体任务类型：' . $taskType
        );
    }
}
