<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

/**
 * 创意策划质检标准。
 *
 * 质检只判断策划内容是否足以进入下一步，不检查最终图片、视频成品，
 * 也不替代品牌与合规审核。
 */
final class CreativeQualityCatalog
{
    public const PRODUCT_VISUAL = 'product_visual';
    public const PROMO_POSTER_VIDEO = 'promo_poster_video';
    public const PRODUCT_EXPLAINER = 'product_explainer';
    public const SPATIAL_DESIGN = 'spatial_design';
    public const SCRIPT_STORYBOARD = 'script_storyboard';
    public const GENERAL_CREATIVE = 'general_creative';

    public const CREATIVE_TYPES = [
        self::PRODUCT_VISUAL,
        self::PROMO_POSTER_VIDEO,
        self::PRODUCT_EXPLAINER,
        self::SPATIAL_DESIGN,
        self::SCRIPT_STORYBOARD,
        self::GENERAL_CREATIVE,
    ];

    public const ROLE_PRODUCT_VISUAL_QA = 'product_visual_qa';
    public const ROLE_PROMO_POSTER_VIDEO_QA = 'promo_poster_video_qa';
    public const ROLE_PRODUCT_EXPLAINER_QA = 'product_explainer_qa';
    public const ROLE_SPATIAL_DESIGN_QA = 'spatial_design_qa';
    public const ROLE_SCRIPT_STORYBOARD_QA = 'script_storyboard_qa';
    public const ROLE_GENERAL_CREATIVE_QA = 'general_creative_qa';

    public const SPATIAL_SCOPES = [
        'interior',
        'architecture',
        'landscape',
        'mixed',
        'unknown',
    ];

    public const GENERAL_PROFILES = [
        'character',
        'artwork',
        'graphic',
        'narrative',
        'general',
    ];

    public const ARTIFACT_TYPE = 'creative_qa_report';
    public const PASS_SCORE = 80;
    public const MAX_REVISIONS = 1;
    public const STANDARD_VERSION = '2026-11-20';

    /**
     * @return array<int, string>
     */
    public static function creativeTypes(): array
    {
        return self::CREATIVE_TYPES;
    }

    /**
     * 生成前通用必检信息。只定义可验证的交付类型要求，不推断行业专业细节。
     *
     * @return array<int, array{
     *     key: string,
     *     label: string,
     *     kind?: string,
     *     aliases?: array<int, string>
     * }>
     */
    public static function preflightRequirements(string $type): array
    {
        $productFacts = [
            [
                'key' => 'product_name',
                'label' => '产品名称',
                'aliases' => ['产品名称', '商品名称', '品名'],
            ],
            [
                'key' => 'product_reference_image',
                'label' => '产品资料图',
                'kind' => 'image_asset',
            ],
            [
                'key' => 'brand_name',
                'label' => '产品品牌名称',
                'aliases' => ['品牌名称', '产品品牌', '品牌', '无品牌'],
            ],
            [
                'key' => 'product_size',
                'label' => '产品尺寸或规格',
                'aliases' => ['尺寸', '规格', '长宽高', '容量', '重量'],
            ],
        ];
        return match ($type) {
            self::PRODUCT_VISUAL => $productFacts,
            self::PROMO_POSTER_VIDEO => [
                [
                    'key' => 'media_size',
                    'label' => '海报或画面尺寸',
                    'kind' => 'output_size',
                ],
                [
                    'key' => 'theme_content',
                    'label' => '主题内容',
                    'kind' => 'brief_objective',
                ],
            ],
            self::PRODUCT_EXPLAINER => array_merge($productFacts, [
                [
                    'key' => 'core_benefit',
                    'label' => '核心功能或卖点',
                    'aliases' => ['核心功能', '功能卖点', '核心卖点', '产品功能'],
                ],
            ]),
            self::SPATIAL_DESIGN => [
                [
                    'key' => 'space_type',
                    'label' => '空间类型',
                    'aliases' => ['空间类型', '室内', '建筑', '景观'],
                ],
                [
                    'key' => 'space_size',
                    'label' => '空间尺寸或面积',
                    'aliases' => ['面积', '尺寸', '长宽', '户型'],
                ],
                [
                    'key' => 'functional_requirement',
                    'label' => '功能需求',
                    'aliases' => ['功能需求', '使用需求', '功能分区'],
                ],
                [
                    'key' => 'design_style',
                    'label' => '设计风格',
                    'aliases' => ['设计风格', '风格'],
                ],
            ],
            self::SCRIPT_STORYBOARD => [
                [
                    'key' => 'project_theme',
                    'label' => '项目主题',
                    'kind' => 'brief_objective',
                ],
                [
                    'key' => 'target_audience',
                    'label' => '目标受众',
                    'aliases' => ['目标受众', '受众', '目标人群'],
                ],
                [
                    'key' => 'video_duration',
                    'label' => '成片时长',
                    'kind' => 'duration',
                ],
                [
                    'key' => 'script_content',
                    'label' => '脚本或分镜内容',
                    'aliases' => ['脚本', '分镜', '镜头'],
                ],
            ],
            self::GENERAL_CREATIVE => [
                [
                    'key' => 'creative_subject',
                    'label' => '创作对象',
                    'aliases' => ['创作对象', '人物', '插画', '概念图', '艺术'],
                ],
                [
                    'key' => 'theme_content',
                    'label' => '主题内容',
                    'kind' => 'brief_objective',
                ],
                [
                    'key' => 'visual_style',
                    'label' => '视觉风格',
                    'aliases' => ['视觉风格', '风格', '画风'],
                ],
                [
                    'key' => 'media_size',
                    'label' => '输出尺寸',
                    'kind' => 'output_size',
                ],
            ],
            default => [],
        };
    }

    public static function normalizeType(
        mixed $value,
        string $projectMode = ''
    ): string {
        $type = trim((string)$value);
        if (in_array($type, self::CREATIVE_TYPES, true)) {
            return $type;
        }
        return $projectMode === ProjectModeCatalog::SCRIPT
            ? self::SCRIPT_STORYBOARD
            : '';
    }

    public static function roleForType(string $type): string
    {
        return match ($type) {
            self::PRODUCT_VISUAL => self::ROLE_PRODUCT_VISUAL_QA,
            self::PROMO_POSTER_VIDEO => self::ROLE_PROMO_POSTER_VIDEO_QA,
            self::PRODUCT_EXPLAINER => self::ROLE_PRODUCT_EXPLAINER_QA,
            self::SPATIAL_DESIGN => self::ROLE_SPATIAL_DESIGN_QA,
            self::SCRIPT_STORYBOARD => self::ROLE_SCRIPT_STORYBOARD_QA,
            self::GENERAL_CREATIVE => self::ROLE_GENERAL_CREATIVE_QA,
            default => '',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function qualityRoles(): array
    {
        return array_values(array_filter(array_map(
            static fn(string $type): string => self::roleForType($type),
            self::CREATIVE_TYPES
        )));
    }

    public static function typeFromLabel(string $value): string
    {
        $value = trim($value);
        if (in_array($value, self::CREATIVE_TYPES, true)) {
            return $value;
        }
        if (str_contains($value, '商品图') || str_contains($value, '商品视频')) {
            return self::PRODUCT_VISUAL;
        }
        if (str_contains($value, '宣传海报') || str_contains($value, '宣传视频')) {
            return self::PROMO_POSTER_VIDEO;
        }
        if (str_contains($value, '产品介绍')) {
            return self::PRODUCT_EXPLAINER;
        }
        if (preg_match(
            '/空间设计|室内设计|室内效果图|装修|家装|建筑效果图|建筑外观|建筑漫游|'
                . '景观效果图|园林景观|庭院设计|户型|空间漫游/u',
            $value
        ) === 1) {
            return self::SPATIAL_DESIGN;
        }
        if (str_contains($value, '脚本') || str_contains($value, '分镜')) {
            return self::SCRIPT_STORYBOARD;
        }
        if (preg_match(
            '/通用创意|人物图|人物视频|角色设定|插画|概念图|概念艺术|艺术海报|'
                . '概念视频|贴纸|纯视觉|创意短片|创意视频|故事短片/u',
            $value
        ) === 1) {
            return self::GENERAL_CREATIVE;
        }
        return '';
    }

    public static function typeForRole(string $roleType): string
    {
        return match ($roleType) {
            self::ROLE_PRODUCT_VISUAL_QA => self::PRODUCT_VISUAL,
            self::ROLE_PROMO_POSTER_VIDEO_QA => self::PROMO_POSTER_VIDEO,
            self::ROLE_PRODUCT_EXPLAINER_QA => self::PRODUCT_EXPLAINER,
            self::ROLE_SPATIAL_DESIGN_QA => self::SPATIAL_DESIGN,
            self::ROLE_SCRIPT_STORYBOARD_QA => self::SCRIPT_STORYBOARD,
            self::ROLE_GENERAL_CREATIVE_QA => self::GENERAL_CREATIVE,
            default => '',
        };
    }

    public static function isQualityRole(string $roleType): bool
    {
        return self::typeForRole($roleType) !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public static function definition(string $type): array
    {
        return match ($type) {
            self::PRODUCT_VISUAL => [
                'type' => self::PRODUCT_VISUAL,
                'label' => '商品图/视频策划',
                'role_type' => self::ROLE_PRODUCT_VISUAL_QA,
                'description' => '检查商品视觉策划是否准确、聚焦卖点、可生成并适合投放',
                'requirements' => [
                    '目标与受众' => [
                        '明确目标人群、使用场景、投放平台和本轮传播目标。',
                        '创意主题必须服务于商品销售或认知目标，不能只有泛化氛围描述。',
                    ],
                    '商品信息' => [
                        '写明商品名称、品类、核心外观特征、颜色/材质/结构和使用方式。',
                        '只使用已确认资料中的商品信息，不得编造规格、功效、价格、赠品或认证。',
                    ],
                    '卖点表达' => [
                        '给出 1 个主卖点和不超过 3 个次卖点，并说明卖点对应的用户利益。',
                        '每个卖点必须能通过画面、文案或镜头被看见，不能只停留在抽象形容词。',
                    ],
                    '视觉方案' => [
                        '明确主体占比、构图、机位、背景、光线、色彩、道具和文案安全区。',
                        '图片需说明画面层级与文字位置；视频需说明镜头顺序、动作、转场和时长。',
                    ],
                    '可执行性' => [
                        '每个生成任务必须具备主体、环境、构图/机位、光线、风格和负面约束。',
                        '明确商品一致性锁定方式，并列出需要使用的商品参考图或 Logo 素材。',
                    ],
                ],
                'blocking_rules' => [
                    '商品主体错误、核心外观特征缺失或与已确认素材冲突。',
                    '编造商品参数、功效、价格、赠品或无法验证的承诺。',
                    '主卖点缺失，或卖点无法被画面/镜头表达。',
                    '没有可执行的视觉方案或生成提示，无法进入下一步。',
                ],
                'revision_role' => RoleCatalog::CREATIVE_PLANNER,
            ],
            self::PROMO_POSTER_VIDEO => [
                'type' => self::PROMO_POSTER_VIDEO,
                'label' => '宣传海报/视频策划',
                'role_type' => self::ROLE_PROMO_POSTER_VIDEO_QA,
                'description' => '检查传播主题、信息层级、吸引力和行动引导是否清晰',
                'requirements' => [
                    '传播目标' => [
                        '明确目标受众、投放渠道、传播阶段和希望用户产生的认知或行动。',
                        '全案只保留一个核心主张，避免多个主题互相竞争。',
                    ],
                    '创意概念' => [
                        '说明创意概念、吸引点、差异化理由以及为什么适合当前受众。',
                        '创意不能只写风格词，必须能转化成清楚的画面或镜头语言。',
                    ],
                    '信息层级' => [
                        '海报需明确主标题、副标题、正文、CTA、Logo 和辅助信息层级。',
                        '视频需明确开场钩子、核心信息展开、情绪高潮和收口行动。',
                    ],
                    '渠道适配' => [
                        '说明画幅、尺寸、时长、信息密度、安全区以及首屏/前三秒重点。',
                        '文案长度和镜头节奏必须符合目标渠道，不能只按通用规格描述。',
                    ],
                    '可执行性' => [
                        '给出构图、镜头、动作、转场、光线、色彩和文字排版的可执行方案。',
                        '所有生成提示必须能够直接转化为图片或视频制作任务。',
                    ],
                ],
                'blocking_rules' => [
                    '核心传播主题不明确或同时存在互相冲突的主张。',
                    '有转化目标却没有明确 CTA，或有品牌目标却缺少核心记忆点。',
                    '信息层级缺失，用户无法判断先看什么、记住什么。',
                    '画幅、时长或信息密度明显不适合目标渠道，且没有调整方案。',
                ],
                'revision_role' => RoleCatalog::CREATIVE_PLANNER,
            ],
            self::PRODUCT_EXPLAINER => [
                'type' => self::PRODUCT_EXPLAINER,
                'label' => '产品介绍图/视频策划',
                'role_type' => self::ROLE_PRODUCT_EXPLAINER_QA,
                'description' => '检查产品介绍逻辑、功能理解和信息完整度',
                'requirements' => [
                    '介绍结构' => [
                        '按“使用场景/痛点 → 产品能力 → 用户收益 → 证明信息 → 总结或行动”组织内容。',
                        '每一屏或每个镜头只承担一个主要信息，避免信息堆叠。',
                    ],
                    '功能与利益' => [
                        '核心功能逐项说明，并明确每项功能给用户带来的实际利益。',
                        '功能顺序按重要性和理解成本排序，不能只罗列参数。',
                    ],
                    '信息完整性' => [
                        '覆盖产品是什么、适合谁、解决什么问题、如何使用和为什么值得选择。',
                        '只用已确认资料，不得补写未提供的规格、效果或对比结论。',
                    ],
                    '视觉解释' => [
                        '为功能、步骤、结构和对比信息设计可读的画面表达。',
                        '视频需控制信息密度和节奏，明确镜头时长、字幕和转场。',
                    ],
                    '可执行性' => [
                        '生成提示需明确主体、动作、结构展示方式、构图、光线和文字位置。',
                        '需要连续展示时，明确商品、场景和人物的一致性约束。',
                    ],
                ],
                'blocking_rules' => [
                    '遗漏核心功能或用户最关心的使用场景。',
                    '只有参数罗列，没有转化为用户利益。',
                    '介绍顺序会导致误解，或缺少产品是什么/适合谁/怎么用。',
                    '信息密度、时长或画面承载方式明显不可执行。',
                ],
                'revision_role' => RoleCatalog::CREATIVE_PLANNER,
            ],
            self::SPATIAL_DESIGN => [
                'type' => self::SPATIAL_DESIGN,
                'label' => '空间设计方案/效果图',
                'role_type' => self::ROLE_SPATIAL_DESIGN_QA,
                'description' => '检查室内、建筑与景观方案的空间逻辑、尺度、视觉一致性和制作可执行性',
                'copywriting_policy' => 'conditional',
                'requirements' => [
                    '空间依据与用途' => [
                        '先从项目目标、用户材料和参考图中识别空间范围为 interior、architecture、landscape 或 mixed；'
                            . '无法可靠识别时标记为 unknown，不得自行补造空间对象。',
                        '同时判断交付用途属于概念表达、方案决策或施工落地：概念表达允许合理艺术化；'
                            . '方案决策须保证空间、功能和材料足够明确；施工落地须给出关键尺寸、结构和节点依据。',
                        '写明空间类型、使用对象、场地/户型依据、关键尺寸/比例参照以及已知限制；缺失信息应明确需补充。',
                    ],
                    '空间功能与动线' => [
                        '明确功能分区、人物或车辆动线、开门方向、通道宽度和主要视线关系。',
                        '家具、陈设、植物、设备和景观构筑物不得阻塞通行，也不得出现无法进入或无法使用的空间。',
                    ],
                    '范围专项' => [
                        '室内项目须说明墙顶地、门窗、硬装软装、收纳、照明和关键材质；'
                            . '建筑项目须说明体量、立面、入口、屋顶、结构关系和场地关系；'
                            . '景观项目须说明地形、路径、植被、季节、水景、排水、视线和养护可行性。',
                        '不得承诺未经确认的结构改造、承重、消防、给排水、电气、工程审批或植物生长效果。',
                    ],
                    '视觉表达' => [
                        '说明透视或轴测方式、相机高度、焦段感、构图、采光时段、天气、主色和材质表现。',
                        '生成提示需同时约束空间对象、尺度参照、结构关系、材质、光线和负面条件。',
                    ],
                    '可执行与一致性' => [
                        '有参考图时须锁定户型、场地边界、建筑轮廓、既有结构、材质和不可修改区域。',
                        '无参考图时须建立平面关系、主要尺寸、入口、家具/植被锚点和跨镜头一致性规则。',
                        '多图或多镜头交付须说明同一空间的视角关系、材质、家具、植物、光线和时间的连续性。',
                    ],
                ],
                'blocking_rules' => [
                    '缺少可识别的空间对象、场地或户型依据，导致无法判断方案是否成立。',
                    '空间范围或交付用途前后冲突，且没有明确采用哪一种标准。',
                    '功能分区、动线、尺度、结构或材质与已确认资料直接冲突。',
                    '室内、建筑或景观专项中至少一个已声明范围的关键方案缺失或明显不可执行。',
                    '没有可执行的空间生成提示、参考约束或一致性方案，无法进入制作。',
                ],
                'revision_role' => RoleCatalog::CREATIVE_PLANNER,
            ],
            self::SCRIPT_STORYBOARD => [
                'type' => self::SCRIPT_STORYBOARD,
                'label' => '创意脚本/分镜',
                'role_type' => self::ROLE_SCRIPT_STORYBOARD_QA,
                'description' => '检查脚本目标、叙事节奏、分镜完整度和制作可执行性',
                'requirements' => [
                    '目标一致' => [
                        '脚本和分镜必须服务于已确认的项目目标、受众和核心创意。',
                        '每个段落都要说明其在叙事、信息或情绪推进中的作用。',
                    ],
                    '叙事与节奏' => [
                        '具备明确的开场钩子、发展、高潮和收口。',
                        '旁白、对白、画面和动作的节奏必须匹配目标时长。',
                    ],
                    '分镜完整度' => [
                        '每个镜头必须包含场景、景别、机位、主体动作、画面重点、时长和转场。',
                        '需要旁白、对白、字幕或音效的镜头必须明确对应内容。',
                    ],
                    '连续性' => [
                        '角色、商品、服装、场景、道具、光线和时间关系保持连续。',
                        '跨镜头变化必须有可见原因，不能依赖观众自行补全。',
                    ],
                    '制作可执行性' => [
                        '每个镜头都能由当前图片/视频模型执行，必要时给出替代方案。',
                        '明确所需参考图、首尾帧、负面约束和连续性锁定信息。',
                    ],
                ],
                'blocking_rules' => [
                    '脚本目标与项目目标不一致，或核心受众明显错误。',
                    '缺少完整分镜，无法按镜头进入图片/视频制作。',
                    '商品、角色或场景连续性存在直接冲突。',
                    '镜头内容不可生成、时长严重超限，或没有可行替代方案。',
                ],
                'revision_role' => RoleCatalog::SCRIPTWRITER,
            ],
            self::GENERAL_CREATIVE => [
                'type' => self::GENERAL_CREATIVE,
                'label' => '通用创意图/视频',
                'role_type' => self::ROLE_GENERAL_CREATIVE_QA,
                'description' => '检查人物、插画、概念图、图形海报与纯视觉影像的创意完整性和制作可执行性',
                'copywriting_policy' => 'conditional',
                'requirements' => [
                    '内容识别与目标' => [
                        '先从项目目标、材料和画面用途识别 profile 为 character、artwork、graphic、narrative 或 general；'
                            . '无法确定更细分类时使用 general。',
                        '说明生成对象、核心视觉目标、目标受众或使用场景；纯视觉内容可以不要求销售目标或 CTA。',
                    ],
                    '主体与视觉设定' => [
                        '人物 profile 须说明身份识别特征、年龄气质、五官、体型、服装、妆造和肢体结构。',
                        '插画/概念图 profile 须说明主体、环境、构图、色彩、光影、材质、风格和参考一致范围。',
                        '图形/海报 profile 须说明版式、层级、字体风格、文字内容、可读性和安全区；'
                            . '不得把模型无法稳定生成的文字当作无风险方案。',
                    ],
                    '叙事与时间' => [
                        '叙事视频须说明主体动作、镜头顺序、时间推进、转场、声音和多镜头连续性。',
                        '跨镜头或系列图须锁定人物身份、服装、空间、道具、光线和风格中需要保持一致的部分。',
                    ],
                    '参考与可执行性' => [
                        '有参考图时须写明哪些特征必须保持、哪些允许变化；无参考图时须建立新的角色或视觉锚点。',
                        '每个生成任务须具备主体、动作或状态、环境、构图/镜头、光线、风格、输出规格和负面约束。',
                    ],
                    '质量边界' => [
                        '人物内容须检查手指、肢体、面部和服装结构，但不得替代肖像权、版权或商标法律判定。',
                        '不审核最终媒体画质；只判断策划和提示词是否足以稳定支持目标生成结果。',
                    ],
                ],
                'blocking_rules' => [
                    '生成对象与核心目标不一致，或通用创意被错误套用商品卖点和转化标准。',
                    '人物身份、外观或肢体结构缺乏可执行的保持方案，导致跨图或跨镜头无法一致。',
                    '图形海报的关键文字不可读、不可生成且没有替代方案。',
                    '叙事视频缺少必要镜头、时间或连续性信息，无法进入后续制作。',
                    '没有可执行的视觉方案、参考约束或生成提示。',
                ],
                'revision_role' => RoleCatalog::CREATIVE_PLANNER,
            ],
            default => [],
        };
    }

    /**
     * 按策划类型返回评分权重；非法类型返回通用权重。
     *
     * @return array<string, int>
     */
    public static function scoreWeights(string $type = ''): array
    {
        $base = [
            '目标与受众匹配' => 15,
            '信息与卖点逻辑' => 20,
            '创意与传播表达' => 20,
            '视觉与制作可执行性' => 25,
            '一致性与交付适配' => 20,
        ];
        $byType = [
            self::PRODUCT_VISUAL => [
                '目标与受众匹配' => 15,
                '信息与卖点逻辑' => 20,
                '创意与传播表达' => 15,
                '视觉与制作可执行性' => 30,
                '一致性与交付适配' => 20,
            ],
            self::PROMO_POSTER_VIDEO => [
                '目标与受众匹配' => 20,
                '信息与卖点逻辑' => 15,
                '创意与传播表达' => 25,
                '视觉与制作可执行性' => 20,
                '一致性与交付适配' => 20,
            ],
            self::PRODUCT_EXPLAINER => [
                '目标与受众匹配' => 10,
                '信息与卖点逻辑' => 25,
                '创意与传播表达' => 15,
                '视觉与制作可执行性' => 25,
                '一致性与交付适配' => 25,
            ],
            self::SPATIAL_DESIGN => [
                '目标与受众匹配' => 10,
                '信息与卖点逻辑' => 25,
                '创意与传播表达' => 15,
                '视觉与制作可执行性' => 30,
                '一致性与交付适配' => 20,
            ],
            self::SCRIPT_STORYBOARD => [
                '目标与受众匹配' => 15,
                '信息与卖点逻辑' => 10,
                '创意与传播表达' => 25,
                '视觉与制作可执行性' => 30,
                '一致性与交付适配' => 20,
            ],
            self::GENERAL_CREATIVE => [
                '目标与受众匹配' => 10,
                '信息与卖点逻辑' => 25,
                '创意与传播表达' => 20,
                '视觉与制作可执行性' => 25,
                '一致性与交付适配' => 20,
            ],
        ];
        $weights = $byType[$type] ?? $base;
        $sum = array_sum($weights);
        if ($sum !== 100) {
            $weights['一致性与交付适配'] += 100 - $sum;
        }
        return $weights;
    }

    /**
     * 通用文案规则：所有含文案的策划都需满足。
     *
     * @return array<string, array<int, string>>
     */
    public static function copywritingRequirements(): array
    {
        return [
            '文案目标' => [
                '文案必须服务于本类型已声明的传播目标或转化目标，不得出现与目标无关的文案。',
                '有转化目标时必须给出明确 CTA，并说明 CTA 的落点（点击/购买/留资/关注等）。',
            ],
            '主张与卖点' => [
                '全案只允许一个主主张；主主张必须能被画面或镜头支撑，不能只靠文案成立。',
                '卖点文案必须对应具体用户利益，禁止只堆形容词（如“高端”“精致”“品质之选”）。',
            ],
            '表述边界' => [
                '不得编造商品参数、功效、价格、赠品、认证、销量、排名或用户评价。',
                '不得使用无法验证的绝对化表述（如“最”“第一”“永久”“100%”），此类问题只做提示，不做合规判定。',
                '不得出现与已确认资料冲突的表述。',
            ],
            '可读与可执行' => [
                '文案长度必须匹配目标渠道与画幅，需说明主标题/副标题/正文/CTA 的字数上限。',
                '文案需标注在画面中的位置、层级与安全区，避免遮挡主体。',
                '视频口播稿需标注时长、语速与对应镜头，避免口播与画面脱节。',
            ],
            '一致性' => [
                '同一物料内文案口径一致，不得前后矛盾。',
                '跨物料文案需说明哪些必须一致、哪些允许渠道变体。',
            ],
        ];
    }

    /**
     * 通用文案阻断项：任一项存在即不得通过。
     *
     * @return array<int, string>
     */
    public static function copywritingBlockingRules(): array
    {
        return [
            '编造商品参数、功效、价格、赠品、认证、销量或用户评价。',
            '有转化目标却没有明确 CTA，或 CTA 落点缺失。',
            '主主张缺失，或主主张与画面/镜头无法对应。',
            '文案长度明显超出目标渠道承载，且没有调整方案。',
            '同一物料内文案口径直接矛盾。',
        ];
    }

    /**
     * 条件文案规则：仅在策划实际包含标题、正文、口播或 CTA 时启用。
     *
     * @return array<string, array<int, string>>
     */
    public static function conditionalCopywritingRequirements(): array
    {
        return [
            '文案启用判定' => [
                '先判断产物是否存在标题、正文、字幕、口播、卖点短语或 CTA；完全不存在时不要把“缺少文案”作为问题。',
                '存在文案时，说明文案目标、信息层级、可读长度、画面位置和安全区。',
                '声明传播或转化目标时，按营销文案检查单一主主张、信息优先级和行动引导；'
                    . '纯效果图或纯视觉表达不得因没有主主张、CTA 被阻断。',
            ],
            '文案与画面一致' => [
                '文案中的尺寸、材质、地点、功能、人物身份、风格和承诺必须与已确认资料及画面方案一致。',
                '主标题或主记忆点必须能被画面、镜头或版式支撑，不得只依赖空泛形容词。',
            ],
            '行动引导' => [
                '只有存在传播、销售或转化目标且使用 CTA 时，才要求明确 CTA 文案和落点。',
                '纯效果图、纯视觉图或艺术表达没有 CTA 时，不得因缺少行动引导而阻断。',
            ],
            '文字可执行性' => [
                '需说明文字由生成模型直接生成还是后期排版；对模型不稳定的文字须提供后期排版或替代方案。',
                '文字长度、字重、对比度和安全区必须适合目标画幅与渠道。',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function conditionalCopywritingBlockingRules(): array
    {
        return [
            '存在文案且内容与已确认资料或画面方案直接冲突。',
            '存在关键宣传文案或主标题，但不可读、不可生成且没有后期排版替代方案。',
            '声明传播或转化目标，但缺少单一主主张或信息层级互相冲突。',
            '声明了传播/转化目标并设置了 CTA，却没有说明 CTA 落点。',
            '文案层级或长度明显超出目标画幅承载，且没有调整方案。',
        ];
    }

    public static function prompt(string $type, string $category = ''): string
    {
        $definition = self::definition($type);
        if ($definition === []) {
            $definition = [
                'label' => '创意策划',
                'requirements' => [],
                'blocking_rules' => [],
            ];
        }

        $usesProductCategory = !in_array($type, [
            self::SPATIAL_DESIGN,
            self::GENERAL_CREATIVE,
        ], true);
        $category = $usesProductCategory
            ? ProductCategoryCatalog::normalizeCategory($category)
            : '';

        if ($category !== '' && !ProductCategoryCatalog::supports($type, $category)) {
            return "\n\n该策划类型（{$definition['label']}）与商品品类（{$category}）不兼容，"
                . "请检查上游任务配置。";
        }

        $requirements = [];
        foreach ($definition['requirements'] as $group => $items) {
            $requirements[] = '【' . $group . '】' . implode('', array_map(
                static fn(string $item): string => "\n- " . $item,
                $items
            ));
        }
        $blocking = [];
        foreach ($definition['blocking_rules'] as $rule) {
            $blocking[] = '- ' . $rule;
        }

        if ($usesProductCategory) {
            // 品类专属规则
            foreach (ProductCategoryCatalog::requirements($category, $type) as $group => $items) {
                $requirements[] = '【品类·' . $group . '】' . implode('', array_map(
                    static fn(string $item): string => "\n- " . $item,
                    $items
                ));
            }
            foreach (ProductCategoryCatalog::blockingRules($category) as $rule) {
                $blocking[] = '- 【品类】' . $rule;
            }
        }

        if (($definition['copywriting_policy'] ?? 'always') === 'conditional') {
            foreach (self::conditionalCopywritingRequirements() as $group => $items) {
                $requirements[] = '【条件文案·' . $group . '】' . implode('', array_map(
                    static fn(string $item): string => "\n- " . $item,
                    $items
                ));
            }
            foreach (self::conditionalCopywritingBlockingRules() as $rule) {
                $blocking[] = '- 【条件文案】' . $rule;
            }
        } else {
            // 通用文案规则
            foreach (self::copywritingRequirements() as $group => $items) {
                $requirements[] = '【文案·' . $group . '】' . implode('', array_map(
                    static fn(string $item): string => "\n- " . $item,
                    $items
                ));
            }
            foreach (self::copywritingBlockingRules() as $rule) {
                $blocking[] = '- 【文案】' . $rule;
            }

            if ($usesProductCategory) {
                // 品类文案规则
                foreach (ProductCategoryCatalog::copywritingRequirements($category) as $group => $items) {
                    $requirements[] = '【文案·品类·' . $group . '】' . implode('', array_map(
                        static fn(string $item): string => "\n- " . $item,
                        $items
                    ));
                }
                foreach (ProductCategoryCatalog::copywritingBlockingRules($category) as $rule) {
                    $blocking[] = '- 【文案·品类】' . $rule;
                }
            }
        }

        $categoryHint = !$usesProductCategory
            ? "\n本类型不属于商品品类质检，不套用商品品类及其文案规则。"
            : (
                $category === ''
                    ? "\n本次未提供商品品类，按通用标准质检；请在 issues 中标注需人工复核品类特有风险。"
                    : "\n本次商品品类：" . $category . "，须同时满足通用标准与品类专属标准。"
            );

        $complianceLabel = $usesProductCategory
            ? ProductCategoryCatalog::complianceSensitiveLabel($category)
            : '';
        $complianceHint = $complianceLabel === ''
            ? ''
            : "\n合规提示：本品类（{$complianceLabel}）需另行提交合规审核；"
                . "创意质检只检查信息一致性与可执行性，不替代合规判定。";
        $detectionHint = match ($type) {
            self::SPATIAL_DESIGN => "\n自动识别要求：必须先判断 detected_scope，"
                . "只能是 interior、architecture、landscape、mixed 或 unknown。"
                . "无法识别空间对象时使用 unknown，并产生 P1 问题。"
                . "同时根据材料判断用途是概念表达、方案决策还是施工落地。",
            self::GENERAL_CREATIVE => "\n自动识别要求：必须先判断 detected_profile，"
                . "只能是 character、artwork、graphic、narrative 或 general；"
                . "无法确定更细分类时使用 general。",
            default => "\n本次不是空间设计或通用创意，detected_scope 与 detected_profile 输出空字符串。",
        };

        return "\n\n你现在执行创意策划质检。"
            . "只审核创意、脚本、文案、视觉方案和提示词，不审核最终图片/视频成品，也不做法律合规审查。"
            . "\n本次质检类型：" . (string)$definition['label']
            . $categoryHint
            . $complianceHint
            . $detectionHint
            . "\n标准版本：" . self::STANDARD_VERSION
            . "\n必检标准：\n" . implode("\n", $requirements)
            . "\n阻断项（任一项存在即不得通过）：\n" . implode("\n", $blocking)
            . "\n阻断项一旦命中，问题级别必须标记为 P0 或 P1。"
            . "\n系统已在进入质检前完成占位内容、素材引用、时长和已知硬约束预检。"
            . "P0 只用于用户权威事实无法确定、已确认材料互相冲突、产物无法执行等致命阻断；"
            . "P1 只用于无法通过当前产物补全且必须由用户补充权威事实的阻断项；"
            . "可通过改写、补全、统一口径或调整方案解决的内容，不得标记为 P0/P1，应标记为 P2。"
            . "\n不属于本次质检范围（发现也不得作为问题上报）：法律合规判定、广告法违禁词判定、"
            . "最终图片/视频画质与分辨率、品牌 VI 细节。"
            . "\n评分维度及满分：" . json_encode(
                self::scoreWeights($type),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            )
            . "\n通过条件：总分不低于 " . self::PASS_SCORE
            . "，且不存在 P0/P1 问题。"
            . "\n修改意见必须是可执行指令，写清问题位置、当前问题、期望结果和负责人；"
            . "禁止只写“加强创意”“优化表达”“提升质感”等空泛结论。"
            . "\n责任角色判定规则："
            . "缺少商品名、颜色、材质、结构、尺寸、走线、工艺等必须由用户确认的事实，"
            . "或不同材料/产物存在口径冲突且无法确定时，target_role_key 必须填写 project_manager；"
            . "创意方向、卖点组织、视觉方案、提示词和已确认事实的表达问题，"
            . "target_role_key 填写 creative_planner；脚本和分镜执行问题填写 scriptwriter 或 storyboard_director。"
            . "创意策划不得编造用户尚未确认的事实。"
            . "\n你必须只输出一个 JSON 对象，不得输出 Markdown 代码块或额外解释。"
            . "\n输出格式："
            . '{"result":"pass|revise","score":0,"summary":"质检结论",'
            . '"detected_scope":"interior|architecture|landscape|mixed|unknown|",'
            . '"detected_profile":"character|artwork|graphic|narrative|general|",'
            . '"issues":[{"severity":"P0|P1|P2",'
            . '"category":"目标受众|信息卖点|空间功能|场景尺度|创意表达|视觉执行|一致性|文案",'
            . '"rule_scope":"general|category|copywriting|category_copywriting",'
            . '"location":"具体段落或产物位置","problem":"具体问题","expected":"期望结果",'
            . '"revision_instruction":"可直接执行的修改指令",'
            . '"target_role_key":"project_manager|creative_planner|scriptwriter|storyboard_director"}],'
            . '"revision_brief":"给修订角色的完整修订摘要"}';
    }

    /**
     * @return array{
     *     result: string,
     *     score: int,
     *     summary: string,
     *     issues: array<int, array<string, mixed>>,
     *     p2_advisory: array<int, string>,
     *     revision_brief: string,
     *     default_revision_role: string,
     *     standard_version: string,
     *     category: string,
     *     category_review_required: bool,
     *     compliance_hint: string,
     *     copywriting_issue_count: int,
     *     detected_scope: string,
     *     detected_profile: string
     * }
     */
    public static function parseReport(string $content, string $roleType, string $category = ''): array
    {
        $decoded = json_decode(self::extractJson($content), true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('质检角色未返回结构化质检报告');
        }

        $type = self::typeForRole($roleType);
        if ($type === '') {
            throw new \InvalidArgumentException('非法质检角色：' . $roleType);
        }
        $category = ProductCategoryCatalog::normalizeCategory($category);
        $detectedScope = strtolower(trim((string)($decoded['detected_scope'] ?? '')));
        $detectedProfile = strtolower(trim((string)($decoded['detected_profile'] ?? '')));
        if ($type !== self::SPATIAL_DESIGN) {
            $detectedScope = '';
        } elseif (!in_array($detectedScope, self::SPATIAL_SCOPES, true)) {
            $detectedScope = 'unknown';
        }
        if ($type !== self::GENERAL_CREATIVE) {
            $detectedProfile = '';
        } elseif (!in_array($detectedProfile, self::GENERAL_PROFILES, true)) {
            $detectedProfile = 'general';
        }

        $issues = [];
        foreach (is_array($decoded['issues'] ?? null) ? $decoded['issues'] : [] as $issue) {
            if (count($issues) >= 30) {
                break;
            }
            if (!is_array($issue)) {
                continue;
            }
            $severity = strtoupper(trim((string)($issue['severity'] ?? 'P1')));
            if (!in_array($severity, ['P0', 'P1', 'P2'], true)) {
                $severity = 'P1';
            }
            $ruleScope = trim((string)($issue['rule_scope'] ?? 'general'));
            if (!in_array($ruleScope, ['general', 'category', 'copywriting', 'category_copywriting'], true)) {
                $ruleScope = 'general';
            }
            $issues[] = [
                'severity' => $severity,
                'category' => mb_substr(trim((string)($issue['category'] ?? '其他')), 0, 40),
                'rule_scope' => $ruleScope,
                'location' => mb_substr(trim((string)($issue['location'] ?? '')), 0, 200),
                'problem' => mb_substr(trim((string)($issue['problem'] ?? '')), 0, 1000),
                'expected' => mb_substr(trim((string)($issue['expected'] ?? '')), 0, 1000),
                'revision_instruction' => mb_substr(
                    trim((string)($issue['revision_instruction'] ?? '')),
                    0,
                    2000
                ),
                'target_role_key' => mb_substr(
                    trim((string)($issue['target_role_key'] ?? '')),
                    0,
                    40
                ),
            ];
        }
        $hasUnknownScopeIssue = count(array_filter(
            $issues,
            static fn(array $issue): bool =>
                $issue['category'] === '场景尺度'
                && str_contains((string)$issue['problem'], '空间范围')
        )) > 0;
        if ($type === self::SPATIAL_DESIGN && $detectedScope === 'unknown' && !$hasUnknownScopeIssue) {
            $issues[] = [
                'severity' => 'P1',
                'category' => '场景尺度',
                'rule_scope' => 'general',
                'location' => '项目目标与空间材料',
                'problem' => '无法可靠识别室内、建筑或景观空间范围。',
                'expected' => '补充项目对象、场地或户型信息，或明确属于混合空间设计。',
                'revision_instruction' => '补充可识别的空间对象、场地/户型依据和交付用途后再重新质检。',
                'target_role_key' => RoleCatalog::CREATIVE_PLANNER,
            ];
        }

        $score = max(0, min(100, intval($decoded['score'] ?? 0)));
        $blocking = array_filter(
            $issues,
            static fn(array $issue): bool =>
                in_array((string)$issue['severity'], ['P0', 'P1'], true)
        );
        $result = strtolower(trim((string)($decoded['result'] ?? '')));
        $passed = $result === 'pass' && $score >= self::PASS_SCORE && $blocking === [];

        $summary = mb_substr(trim((string)($decoded['summary'] ?? '')), 0, 2000);
        if ($result === 'pass' && !$passed) {
            $summary .= '（模型自评 pass 但分数未达标或存在阻断项，已强制转 revise）';
        }

        $definition = self::definition($type);

        $categoryHit = array_filter(
            $issues,
            static fn(array $issue): bool =>
                in_array($issue['rule_scope'], ['category', 'category_copywriting'], true)
        );
        $categoryReviewRequired = $category === '' && $categoryHit !== [];

        $p2Advisory = array_map(
            static fn(array $issue): string => $issue['location'] . '：' . $issue['problem'],
            array_filter($issues, static fn(array $issue): bool => $issue['severity'] === 'P2')
        );

        $copywritingIssueCount = count(array_filter(
            $issues,
            static fn(array $issue): bool =>
                in_array($issue['rule_scope'], ['copywriting', 'category_copywriting'], true)
        ));

        $complianceLabel = ProductCategoryCatalog::complianceSensitiveLabel($category);
        $complianceHint = $complianceLabel === ''
            ? ''
            : "本品类（{$complianceLabel}）需另行提交合规审核；创意质检不替代合规判定。";

        return [
            'result' => $passed ? 'pass' : 'revise',
            'score' => $score,
            'summary' => $summary,
            'issues' => $issues,
            'p2_advisory' => array_values($p2Advisory),
            'revision_brief' => mb_substr(
                trim((string)($decoded['revision_brief'] ?? '')),
                0,
                4000
            ),
            'default_revision_role' => (string)($definition['revision_role'] ?? ''),
            'standard_version' => self::STANDARD_VERSION,
            'category' => $category,
            'category_review_required' => $categoryReviewRequired,
            'compliance_hint' => $complianceHint,
            'copywriting_issue_count' => $copywritingIssueCount,
            'detected_scope' => $detectedScope,
            'detected_profile' => $detectedProfile,
        ];
    }

    private static function extractJson(string $content): string
    {
        $content = trim($content);
        if (str_starts_with($content, '```')) {
            $content = preg_replace('/^```(?:json)?\s*/i', '', $content) ?: $content;
            $lastFence = strrpos($content, '```');
            if ($lastFence !== false) {
                $content = substr($content, 0, $lastFence);
            }
        }
        $content = trim($content);
        if (str_starts_with($content, '{')) {
            $end = strrpos($content, '}');
            return $end !== false ? substr($content, 0, $end + 1) : $content;
        }
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        return $start !== false && $end !== false && $end > $start
            ? substr($content, $start, $end - $start + 1)
            : $content;
    }
}
