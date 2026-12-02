<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

use App\Server\Aivideo\VideoParams;

final class ProjectModeCatalog
{
    public const SCRIPT = 'script';
    public const IMAGE = 'image';
    public const VIDEO = 'video';

    public static function isSupported(string $mode): bool
    {
        return in_array($mode, [self::SCRIPT, self::IMAGE, self::VIDEO], true);
    }

    public static function includesImage(string $mode): bool
    {
        return in_array($mode, [self::IMAGE, self::VIDEO], true);
    }

    public static function includesVideo(string $mode): bool
    {
        return $mode === self::VIDEO;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            self::SCRIPT => [
                'value' => self::SCRIPT,
                'label' => '做剧本',
                'description' => '产出创意脚本、角色设定、场景说明和评审意见',
                'roles' => [
                    RoleCatalog::DISPATCHER,
                    RoleCatalog::PROJECT_MANAGER,
                    RoleCatalog::CREATIVE_PLANNER,
                    RoleCatalog::SCRIPTWRITER,
                    RoleCatalog::CASTING_CHARACTER,
                    RoleCatalog::PRODUCTION_DESIGN,
                    RoleCatalog::SCRIPT_STORYBOARD_QA,
                ],
                'required_models' => [VideoParams::PRODUCT_TYPE_CHAT],
            ],
            self::IMAGE => [
                'value' => self::IMAGE,
                'label' => '做图',
                'description' => '产出创意方向、视觉设定、生成提示词和图片资产',
                'roles' => [
                    RoleCatalog::DISPATCHER,
                    RoleCatalog::PROJECT_MANAGER,
                    RoleCatalog::CREATIVE_PLANNER,
                    RoleCatalog::PRODUCT_VISUAL_QA,
                    RoleCatalog::PROMO_POSTER_VIDEO_QA,
                    RoleCatalog::PRODUCT_EXPLAINER_QA,
                    RoleCatalog::SPATIAL_DESIGN_QA,
                    RoleCatalog::GENERAL_CREATIVE_QA,
                    RoleCatalog::CASTING_CHARACTER,
                    RoleCatalog::PRODUCTION_DESIGN,
                    RoleCatalog::PROMPT_TECHNICAL_DIRECTOR,
                    RoleCatalog::CINEMATOGRAPHER_GENERATOR,
                ],
                'required_models' => [
                    VideoParams::PRODUCT_TYPE_CHAT,
                    VideoParams::PRODUCT_TYPE_IMAGE,
                ],
            ],
            self::VIDEO => [
                'value' => self::VIDEO,
                'label' => '做视频/图片',
                'description' => '根据用户内容自动判断并产出视频、图片或两者，涵盖创意到生成交付的完整流程',
                'roles' => array_keys(RoleCatalog::definitions()),
                'required_models' => [
                    VideoParams::PRODUCT_TYPE_CHAT,
                    VideoParams::PRODUCT_TYPE_IMAGE,
                    VideoParams::PRODUCT_TYPE_VIDEO,
                ],
            ],
        ];
    }

    public static function label(string $mode): string
    {
        return (string)(self::definitions()[$mode]['label'] ?? '做视频/图片');
    }

    /**
     * @return array<int, string>
     */
    public static function allowedRoles(string $mode): array
    {
        return self::definitions()[$mode]['roles'] ?? self::definitions()[self::VIDEO]['roles'];
    }

    /**
     * @return array<int, string>
     */
    public static function requiredModels(string $mode): array
    {
        return self::definitions()[$mode]['required_models']
            ?? self::definitions()[self::VIDEO]['required_models'];
    }
}
