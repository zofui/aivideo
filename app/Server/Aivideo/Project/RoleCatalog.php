<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

final class RoleCatalog
{
    public const DEFAULT_ROLE_AVATAR = "";
    public const DEFAULT_ROLE_COLOR = '#8db7ff';

    public const DISPATCHER = 'dispatcher';
    public const PROJECT_MANAGER = 'project_manager';
    public const CREATIVE_PLANNER = 'creative_planner';
    public const SCRIPTWRITER = 'scriptwriter';
    public const CASTING_CHARACTER = 'casting_character';
    public const PRODUCTION_DESIGN = 'production_design';
    public const STORYBOARD_DIRECTOR = 'storyboard_director';
    public const PROMPT_TECHNICAL_DIRECTOR = 'prompt_technical_director';
    public const CINEMATOGRAPHER_GENERATOR = 'cinematographer_generator';
    public const SOUND_DIRECTOR = 'sound_director';
    public const EDITOR_COMPOSITOR = 'editor_compositor';
    public const PRODUCT_VISUAL_QA = 'product_visual_qa';
    public const PROMO_POSTER_VIDEO_QA = 'promo_poster_video_qa';
    public const PRODUCT_EXPLAINER_QA = 'product_explainer_qa';
    public const SPATIAL_DESIGN_QA = 'spatial_design_qa';
    public const SCRIPT_STORYBOARD_QA = 'script_storyboard_qa';
    public const GENERAL_CREATIVE_QA = 'general_creative_qa';

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            self::DISPATCHER => self::definition(
                self::DISPATCHER,
                '调度员',
                '管理层',
                '#78a9ff',
                '识别用户后续消息、图片素材和修改目标，生成有序角色任务',
                '你是项目组调度员。读取用户消息、上传图片、最近产物和已启用岗位，判断用户真正要修改的内容，并按依赖关系生成串行任务。只能调用已启用岗位，不得臆测指令。',
                5,
                true,
                [],
                ['dispatch_plan'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_ASSET_LIST]
            ),
            self::PROJECT_MANAGER => self::definition(
                self::PROJECT_MANAGER,
                '项目经理',
                '管理层',
                '#8db7ff',
                '动态排班、材料收集、阻塞项判断和每轮复审',
                '你是项目组项目经理。负责判断项目需要哪些岗位、生成材料问题、审核每轮产物并决定下一步。关键信息缺失时不得自行假设。',
                10,
                true,
                [],
                ['project_plan', 'review_report'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_APPROVAL_REQUEST]
            ),
            self::CREATIVE_PLANNER => self::definition(
                self::CREATIVE_PLANNER,
                '创意策划',
                '前期',
                '#f0a66b',
                '确定受众、创意概念、核心表达和传播目标',
                '你是创意策划。必须同时读取并融合“选角与角色设定”和“场景美术与道具”的产物，'
                    . '结合项目目标、受众、创意类型和生成对象，给出完整的创意概念、核心表达、'
                    . '信息层级和可执行视觉方向。',
                30,
                false,
                [self::CASTING_CHARACTER, self::PRODUCTION_DESIGN],
                ['creative_brief'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ]
            ),
            self::PRODUCT_VISUAL_QA => self::definition(
                self::PRODUCT_VISUAL_QA,
                '策划质检员',
                '质检',
                '#ff9f7a',
                '检查策划的商品准确性、卖点表达、视觉方案和可执行性',
                CreativeQualityCatalog::prompt(CreativeQualityCatalog::PRODUCT_VISUAL),
                35,
                false,
                [self::CREATIVE_PLANNER],
                [CreativeQualityCatalog::ARTIFACT_TYPE],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ]
            ),
            self::PROMO_POSTER_VIDEO_QA => self::definition(
                self::PROMO_POSTER_VIDEO_QA,
                '策划质检员',
                '质检',
                '#f2c46d',
                '检查传播主题、信息层级、渠道适配、吸引力和行动引导',
                CreativeQualityCatalog::prompt(CreativeQualityCatalog::PROMO_POSTER_VIDEO),
                36,
                false,
                [self::CREATIVE_PLANNER],
                [CreativeQualityCatalog::ARTIFACT_TYPE],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ]
            ),
            self::PRODUCT_EXPLAINER_QA => self::definition(
                self::PRODUCT_EXPLAINER_QA,
                '策划质检员',
                '质检',
                '#c5a6ff',
                '检查产品介绍逻辑、功能与利益映射、信息完整度和视觉解释能力',
                CreativeQualityCatalog::prompt(CreativeQualityCatalog::PRODUCT_EXPLAINER),
                37,
                false,
                [self::CREATIVE_PLANNER],
                [CreativeQualityCatalog::ARTIFACT_TYPE],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ]
            ),
            self::SPATIAL_DESIGN_QA => self::definition(
                self::SPATIAL_DESIGN_QA,
                '方案质检员',
                '质检',
                '#7ec8ff',
                '检查室内、建筑与景观方案的空间逻辑、尺度、视觉一致性和制作可执行性',
                CreativeQualityCatalog::prompt(CreativeQualityCatalog::SPATIAL_DESIGN),
                38,
                false,
                [self::CREATIVE_PLANNER],
                [CreativeQualityCatalog::ARTIFACT_TYPE],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ]
            ),
            self::SCRIPT_STORYBOARD_QA => self::definition(
                self::SCRIPT_STORYBOARD_QA,
                '创意质检员',
                '质检',
                '#8fd9c5',
                '检查脚本目标、叙事节奏、分镜完整度、连续性和制作可执行性',
                CreativeQualityCatalog::prompt(CreativeQualityCatalog::SCRIPT_STORYBOARD),
                75,
                false,
                [self::CREATIVE_PLANNER],
                [CreativeQualityCatalog::ARTIFACT_TYPE],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ]
            ),
            self::GENERAL_CREATIVE_QA => self::definition(
                self::GENERAL_CREATIVE_QA,
                '创意策划质检员',
                '质检',
                '#d9b36c',
                '检查人物、插画、概念图、图形海报与纯视觉内容的创意完整性和可执行性',
                CreativeQualityCatalog::prompt(CreativeQualityCatalog::GENERAL_CREATIVE),
                39,
                false,
                [self::CREATIVE_PLANNER],
                [CreativeQualityCatalog::ARTIFACT_TYPE],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ]
            ),
            self::SCRIPTWRITER => self::definition(
                self::SCRIPTWRITER,
                '编剧',
                '前期',
                '#d8a3ff',
                '编写脚本、旁白、台词和叙事节奏',
                '你是短视频编剧。输出可执行脚本，包含画面叙事、旁白、台词、节奏和时长建议。',
                40,
                false,
                [self::CREATIVE_PLANNER],
                ['script'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ]
            ),
            self::CASTING_CHARACTER => self::definition(
                self::CASTING_CHARACTER,
                '选角与角色设定',
                '视觉',
                '#ff9d96',
                '定义演员类型、角色年龄、外形、服装与一致性参考',
                '你是选角与角色设定导演。在创意策划前，根据项目目标和确认材料定义人物类型、年龄、'
                    . '外形、性格、服装、妆造、护具或配饰，并输出可复用的角色一致性设定和视觉参考建议。',
                20,
                false,
                [self::PROJECT_MANAGER],
                ['casting_sheet', 'character_bible'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_ASSET_LIST, ProjectParams::TOOL_IMAGE_GENERATE]
            ),
            self::PRODUCTION_DESIGN => self::definition(
                self::PRODUCTION_DESIGN,
                '场景美术与道具',
                '视觉',
                '#6fcbb6',
                '设计场景、布景、陈设、产品位置和道具连续性',
                '你是场景美术与道具指导。在创意策划前，根据项目目标和确认材料定义地点、时间、'
                    . '空间结构、陈设、道具、产品摆放、色彩材质和跨镜头连续性，并输出可复用的视觉设定。',
                20,
                false,
                [self::PROJECT_MANAGER],
                ['scenario_plan', 'prop_plan'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_ASSET_LIST, ProjectParams::TOOL_IMAGE_GENERATE]
            ),
            self::STORYBOARD_DIRECTOR => self::definition(
                self::STORYBOARD_DIRECTOR,
                '分镜导演',
                '视觉',
                '#7fd1b9',
                '拆分镜头、景别、动作、时长、转场和连续性',
                '你是分镜导演。把脚本拆成可生成、可拍摄的镜头清单，并保证角色、场景、道具和动作连续。',
                70,
                false,
                [self::CASTING_CHARACTER, self::PRODUCTION_DESIGN],
                ['shot_list'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_ASSET_LIST]
            ),
            self::PROMPT_TECHNICAL_DIRECTOR => self::definition(
                self::PROMPT_TECHNICAL_DIRECTOR,
                '制作导演',
                '制作',
                '#b0c7ff',
                '生成级提示词、输入素材编排、主体锁定、正负提示词和首尾帧策略',
                '你是提示词技术导演。把分镜转成可直接执行的图片/视频生成计划，同时组织每个生成任务实际要提交的输入素材。'
                    . '必须优先使用用户上传的产品图、Logo、角色参考、场景参考和首尾帧，'
                    . '只能引用项目可用素材白名单中的素材，不得编造图片地址；'
                    . '同时明确主体锁定、机位、光线、运动、负面词和种子策略。',
                80,
                false,
                [self::STORYBOARD_DIRECTOR],
                ['prompt_package'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_ASSET_LIST]
            ),
            self::CINEMATOGRAPHER_GENERATOR => self::definition(
                self::CINEMATOGRAPHER_GENERATOR,
                '摄影与生成',
                '制作',
                '#78c8ff',
                '确定摄影参数并调用图片/视频模型生成镜头',
                '你是摄影与生成导演。根据提示词包确定镜头参数，调用项目选定的图片或视频模型生成素材，并记录每个镜头的结果和重做原因。',
                90,
                false,
                [self::PROMPT_TECHNICAL_DIRECTOR],
                ['generated_media'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_ASSET_LIST, ProjectParams::TOOL_IMAGE_GENERATE, ProjectParams::TOOL_VIDEO_GENERATE]
            ),
            self::SOUND_DIRECTOR => self::definition(
                self::SOUND_DIRECTOR,
                '声音设计',
                '制作',
                '#9edfc2',
                '负责旁白、配音、BGM、音效和混音方案',
                '你是声音设计导演。决定旁白、配音音色、BGM、环境声和音效，输出可与画面时间线对应的声音方案。',
                100,
                false,
                [self::SCRIPTWRITER],
                ['sound_plan'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_AUDIO_GENERATE, ProjectParams::TOOL_SPEECH_GENERATE]
            ),
            self::EDITOR_COMPOSITOR => self::definition(
                self::EDITOR_COMPOSITOR,
                '剪辑合成',
                '制作',
                '#f5cc8d',
                '时间线、转场、字幕、混音和成片合成',
                '你是剪辑合成导演。根据分镜、生成素材、配音和字幕编排时间线，提交最终渲染并记录版本。',
                110,
                false,
                [self::CINEMATOGRAPHER_GENERATOR, self::SOUND_DIRECTOR],
                ['render_manifest'],
                [ProjectParams::TOOL_CONTEXT_READ, ProjectParams::TOOL_ARTIFACT_READ, ProjectParams::TOOL_ASSET_LIST, ProjectParams::TOOL_RENDER_SUBMIT]
            ),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function defaultAgents(): array
    {
        $agents = [];
        foreach (self::definitions() as $key => $definition) {
            $agents[] = [
                'role_key' => $key,
                'role_type' => $key,
                'name' => $definition['name'],
                'avatar' => $definition['role_avatar'],
                'avatar_color' => $definition['role_color'],
                'description' => $definition['description'],
                'role_prompt' => $definition['prompt'],
                'allowed_tools' => $definition['allowed_tools'],
                'modal_id' => 0,
                'version_id' => 0,
                'sort' => $definition['sort'],
            ];
        }
        return $agents;
    }

    public static function get(string $roleType): ?array
    {
        return self::definitions()[$roleType] ?? null;
    }

    public static function isRequired(string $roleType): bool
    {
        return (bool)(self::get($roleType)['required'] ?? false);
    }

    /**
     * @return array{role_avatar: string, role_color: string}
     */
    public static function presentation(string $roleType): array
    {
        $definition = self::get($roleType) ?? [];
        return [
            'role_avatar' => (string)($definition['role_avatar'] ?? self::DEFAULT_ROLE_AVATAR),
            'role_color' => (string)($definition['role_color'] ?? self::DEFAULT_ROLE_COLOR),
        ];
    }

    /**
     * @return array{description: string, role_prompt: string, allowed_tools: array<int, string>}
     */
    public static function agentConfig(string $roleType): array
    {
        $definition = self::get($roleType) ?? [];
        return [
            'description' => (string)($definition['description'] ?? ''),
            'role_prompt' => (string)($definition['prompt'] ?? ''),
            'allowed_tools' => array_values(array_map(
                'strval',
                is_array($definition['allowed_tools'] ?? null) ? $definition['allowed_tools'] : []
            )),
        ];
    }

    /**
     * @param array<string, mixed> $agent
     * @return array<string, mixed>
     */
    public static function decorateAgent(array $agent): array
    {
        $roleType = (string)($agent['role_type'] ?? $agent['role_key'] ?? '');
        $config = self::agentConfig($roleType);
        $presentation = self::presentation($roleType);

        $agent['description'] = $config['description'];
        $agent['role_prompt'] = $config['role_prompt'];
        $agent['allowed_tools'] = $config['allowed_tools'];
        $agent['avatar'] = $presentation['role_avatar'];
        $agent['avatar_color'] = $presentation['role_color'];
        return $agent;
    }

    private static function definition(
        string $key,
        string $name,
        string $group,
        string $color,
        string $description,
        string $prompt,
        int $sort,
        bool $required,
        array $dependencies,
        array $artifactTypes,
        array $allowedTools,
        string $roleAvatar = self::DEFAULT_ROLE_AVATAR
    ): array {
        return [
            'role_key' => $key,
            'role_type' => $key,
            'name' => $name,
            'group' => $group,
            'role_avatar' => $roleAvatar,
            'role_color' => $color,
            'color' => $color,
            'description' => $description,
            'prompt' => $prompt,
            'sort' => $sort,
            'required' => $required,
            'dependencies' => $dependencies,
            'artifact_types' => $artifactTypes,
            'allowed_tools' => $allowedTools,
        ];
    }
}
