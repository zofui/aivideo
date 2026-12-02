<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

/**
 * 商品品类质检修饰器。
 *
 * 与 CreativeQualityCatalog（策划形态）正交：
 * - CreativeQualityCatalog 决定「审什么形态的策划」；
 * - ProductCategoryCatalog 决定「该品类额外要审什么」。
 *
 * 内置高频、差异度高的品类；未命中时走通用规则并标记需人工复核。
 * 合规敏感品类（医药/保健/烟酒/成人/金融/教育承诺）不做拦截，
 * 仅输出 compliance_hint 提示调用方另行提交合规审核，创意质检照常进行。
 */
final class ProductCategoryCatalog
{
    public const BEAUTY_SKINCARE = 'beauty_skincare';
    public const FOOD_BEVERAGE = 'food_beverage';
    public const APPAREL_ACCESSORIES = 'apparel_accessories';
    public const ELECTRONICS_APPLIANCE = 'electronics_appliance';
    public const BABY_KIDS_TOY = 'baby_kids_toy';
    public const HOME_FURNITURE = 'home_furniture';
    public const JEWELRY_WATCH = 'jewelry_watch';
    public const VIRTUAL_DIGITAL = 'virtual_digital';

    public const MEDICAL_HEALTH = 'medical_health';
    public const TOBACCO_ALCOHOL = 'tobacco_alcohol';
    public const ADULT = 'adult';
    public const FINANCE = 'finance';
    public const EDUCATION_PROMISE = 'education_promise';

    /** 内置品类列表（开放集合，未命中走通用规则）。 */
    public const CATEGORIES = [
        self::BEAUTY_SKINCARE,
        self::FOOD_BEVERAGE,
        self::APPAREL_ACCESSORIES,
        self::ELECTRONICS_APPLIANCE,
        self::BABY_KIDS_TOY,
        self::HOME_FURNITURE,
        self::JEWELRY_WATCH,
        self::VIRTUAL_DIGITAL,
        self::MEDICAL_HEALTH,
        self::TOBACCO_ALCOHOL,
        self::ADULT,
        self::FINANCE,
        self::EDUCATION_PROMISE,
    ];

    /**
     * 合规敏感品类：不拦截创意质检，仅提示调用方另行提交合规审核。
     * key 为品类常量，value 为中文标签。
     */
    public const COMPLIANCE_SENSITIVE = [
        self::MEDICAL_HEALTH => '医药/保健/器械',
        self::TOBACCO_ALCOHOL => '烟酒',
        self::ADULT => '成人用品',
        self::FINANCE => '金融理财',
        self::EDUCATION_PROMISE => '教育承诺类',
    ];

    /** 品类与策划形态的兼容矩阵：false 表示该组合无意义，应拒绝质检。 */
    private const TYPE_SUPPORT = [
        self::VIRTUAL_DIGITAL => [
            CreativeQualityCatalog::PRODUCT_VISUAL => false, // 虚拟商品无实物商品图
            CreativeQualityCatalog::PROMO_POSTER_VIDEO => true,
            CreativeQualityCatalog::PRODUCT_EXPLAINER => true,
            CreativeQualityCatalog::SCRIPT_STORYBOARD => true,
        ],
    ];

    public static function categories(): array
    {
        return self::CATEGORIES;
    }

    public static function normalizeCategory(mixed $value): string
    {
        $category = trim((string)$value);
        if (in_array($category, self::CATEGORIES, true)) {
            return $category;
        }
        $labelMap = [
            '美妆' => self::BEAUTY_SKINCARE,
            '护肤' => self::BEAUTY_SKINCARE,
            '食品' => self::FOOD_BEVERAGE,
            '饮料' => self::FOOD_BEVERAGE,
            '服饰' => self::APPAREL_ACCESSORIES,
            '服装' => self::APPAREL_ACCESSORIES,
            '裤' => self::APPAREL_ACCESSORIES,
            '裙' => self::APPAREL_ACCESSORIES,
            '上衣' => self::APPAREL_ACCESSORIES,
            '外套' => self::APPAREL_ACCESSORIES,
            '鞋包' => self::APPAREL_ACCESSORIES,
            '3c' => self::ELECTRONICS_APPLIANCE,
            '家电' => self::ELECTRONICS_APPLIANCE,
            '母婴' => self::BABY_KIDS_TOY,
            '玩具' => self::BABY_KIDS_TOY,
            '家居' => self::HOME_FURNITURE,
            '家具' => self::HOME_FURNITURE,
            '珠宝' => self::JEWELRY_WATCH,
            '腕表' => self::JEWELRY_WATCH,
            '虚拟' => self::VIRTUAL_DIGITAL,
            '数字商品' => self::VIRTUAL_DIGITAL,
            '医药' => self::MEDICAL_HEALTH,
            '保健' => self::MEDICAL_HEALTH,
            '器械' => self::MEDICAL_HEALTH,
            '烟' => self::TOBACCO_ALCOHOL,
            '酒' => self::TOBACCO_ALCOHOL,
            '成人' => self::ADULT,
            '金融' => self::FINANCE,
            '理财' => self::FINANCE,
            '教育' => self::EDUCATION_PROMISE,
            '课程' => self::EDUCATION_PROMISE,
        ];
        $lower = mb_strtolower($category);
        foreach ($labelMap as $needle => $mapped) {
            if (str_contains($lower, $needle)) {
                return $mapped;
            }
        }
        return '';
    }

    /** 是否为合规敏感品类；返回标签或空串。不用于拦截。 */
    public static function complianceSensitiveLabel(string $category): string
    {
        return self::COMPLIANCE_SENSITIVE[$category] ?? '';
    }

    /** 策划形态与品类是否兼容；未知组合默认允许。 */
    public static function supports(string $type, string $category): bool
    {
        return self::TYPE_SUPPORT[$category][$type] ?? true;
    }

    /**
     * 品类专属检查项（按创意类型可选差异化）。
     *
     * @return array<string, array<int, string>>
     */
    public static function requirements(string $category, string $type = ''): array
    {
        return match ($category) {
            self::BEAUTY_SKINCARE => [
                '妆效与肤感' => [
                    '妆效/肤感描述必须能转化为具体画面（质地、光泽、上脸效果、使用手法）。',
                    '前后对比只能使用已确认资料，不得暗示医疗或夸大效果。',
                ],
                '成分与功效' => [
                    '成分、功效、适用肤质只能引用已确认资料，不得编造。',
                    '色号、质地必须与商品参考图一致。',
                ],
            ],
            self::FOOD_BEVERAGE => [
                '食欲感表达' => [
                    '温度、光泽、质感、蒸汽等食欲元素需给出可实现方案。',
                    '食用场景需合理，不得出现与商品定位冲突的场景。',
                ],
                '配料与规格' => [
                    '配料、口味、分量、规格只能引用已确认资料，不得夸大。',
                    '不可实现的「食欲特效」不得作为唯一主视觉方案。',
                ],
            ],
            self::APPAREL_ACCESSORIES => [
                '面料与版型' => [
                    '面料质感、版型、颜色需与参考图一致，并给出还原方案。',
                    '上身图需说明模特身材参考，不得暗示不存在的上身效果。',
                ],
                '细节完整度' => [
                    '需覆盖关键细节（如背面、内里、五金、走线），不得只给正面。',
                    '尺码、材质信息不得编造。',
                ],
            ],
            self::ELECTRONICS_APPLIANCE => [
                '结构与接口' => [
                    '外观结构、接口、按键位置必须与素材一致。',
                    '屏幕/界面内容需规避未授权品牌与个人信息。',
                ],
                '功能演示' => [
                    '功能演示需给出可视化方案，不得只罗列参数。',
                    '尺寸比例感需有参照物说明。',
                ],
            ],
            self::BABY_KIDS_TOY => [
                '适用与安全' => [
                    '需标注适用年龄，安全相关表述只能引用已确认资料。',
                    '场景不得暗示危险用法。',
                ],
                '材质表述' => [
                    '材质、可啃咬等表述必须有已确认依据，不得编造认证。',
                ],
            ],
            self::HOME_FURNITURE => [
                '空间与比例' => [
                    '尺寸比例、空间关系需有参照说明，场景图不得夸大空间。',
                    '材质纹理需与素材一致。',
                ],
                '使用示意' => [
                    '组装/使用示意需清晰，不得暗示不存在的功能。',
                ],
            ],
            self::JEWELRY_WATCH => [
                '质感与细节' => [
                    '金属光泽、宝石火彩需给出模型可实现的方案。',
                    '需有微距细节展示方案。',
                ],
                '材质与证书' => [
                    '材质、克拉、证书信息不得编造。',
                ],
            ],
            self::VIRTUAL_DIGITAL => [
                '价值可视化' => [
                    '需将权益/价值转化为可视觉化的方案（界面、权益对比、使用路径）。',
                    '不得承诺无法验证的效果或收益。',
                ],
                '无实物约束' => [
                    '不适用实物商品一致性锁定；需明确界面/权益素材来源。',
                ],
            ],
            self::MEDICAL_HEALTH => [
                '功效表述' => [
                    '功效、适应症、适用人群只能引用已确认资料，不得编造或夸大。',
                    '不得使用绝对化或暗示治愈的表述。',
                ],
                '合规提示' => [
                    '本类商品需另行提交合规审核；创意质检只检查可执行性与信息一致性。',
                    '需明确资质/认证信息的展示方案，且不得编造。',
                ],
            ],
            self::TOBACCO_ALCOHOL => [
                '人群与场景' => [
                    '不得出现未成年人形象或暗示未成年人使用。',
                    '场景不得暗示过度消费或危险行为。',
                ],
                '合规提示' => [
                    '本类商品需另行提交合规审核；创意质检只检查可执行性与信息一致性。',
                    '需明确警示信息/标识的展示方案，且不得缺失。',
                ],
            ],
            self::ADULT => [
                '边界提示' => [
                    '创意质检只检查信息一致性与可执行性，不做内容分级判定。',
                    '需另行提交合规审核，并遵守目标渠道限制。',
                ],
            ],
            self::FINANCE => [
                '收益表述' => [
                    '收益、利率、风险表述只能引用已确认资料，不得承诺保本或夸大收益。',
                    '需明确风险提示的展示方案。',
                ],
                '合规提示' => [
                    '本类商品需另行提交合规审核；创意质检只检查可执行性与信息一致性。',
                ],
            ],
            self::EDUCATION_PROMISE => [
                '效果表述' => [
                    '学习效果、通过率、就业承诺只能引用已确认资料，不得编造或夸大。',
                    '需明确效果前提与适用人群。',
                ],
                '合规提示' => [
                    '本类商品需另行提交合规审核；创意质检只检查可执行性与信息一致性。',
                ],
            ],
            default => [],
        };
    }

    /**
     * 品类专属阻断项。
     *
     * @return array<int, string>
     */
    public static function blockingRules(string $category): array
    {
        return match ($category) {
            self::BEAUTY_SKINCARE => [
                '编造成分、功效或适用肤质。',
                '前后对比暗示医疗效果或与已确认资料冲突。',
                '色号/质地与商品参考图不一致。',
            ],
            self::FOOD_BEVERAGE => [
                '编造配料、口味、分量或规格。',
                '主视觉依赖不可实现的食欲特效且无替代方案。',
            ],
            self::APPAREL_ACCESSORIES => [
                '颜色/面料/版型与参考图冲突。',
                '缺少关键细节展示且无说明。',
                '编造尺码或材质信息。',
            ],
            self::ELECTRONICS_APPLIANCE => [
                '接口/按键位置与素材不符。',
                '功能演示无法被画面表达且无替代方案。',
                '屏幕内容出现未授权品牌或个人信息。',
            ],
            self::BABY_KIDS_TOY => [
                '编造安全认证或材质依据。',
                '适用年龄缺失或与资料冲突。',
                '场景暗示危险用法。',
            ],
            self::HOME_FURNITURE => [
                '尺寸比例明显失真且无参照说明。',
                '材质与素材不符。',
                '场景暗示不存在的功能。',
            ],
            self::JEWELRY_WATCH => [
                '编造材质、克拉或证书信息。',
                '主视觉依赖模型难以实现的光效且无替代方案。',
            ],
            self::VIRTUAL_DIGITAL => [
                '承诺无法验证的效果或收益。',
                '未说明界面/权益素材来源。',
            ],
            self::MEDICAL_HEALTH => [
                '编造功效、适应症、适用人群或认证信息。',
                '使用绝对化或暗示治愈的表述。',
                '资质/认证展示方案缺失。',
            ],
            self::TOBACCO_ALCOHOL => [
                '出现未成年人形象或暗示未成年人使用。',
                '警示信息/标识展示方案缺失。',
                '场景暗示过度消费或危险行为。',
            ],
            self::ADULT => [
                '未说明目标渠道限制与合规审核状态。',
            ],
            self::FINANCE => [
                '承诺保本或夸大收益。',
                '风险提示展示方案缺失。',
            ],
            self::EDUCATION_PROMISE => [
                '编造学习效果、通过率或就业承诺。',
                '效果前提与适用人群缺失。',
            ],
            default => [],
        };
    }

    /**
     * 品类专属文案规则。
     *
     * @return array<string, array<int, string>>
     */
    public static function copywritingRequirements(string $category): array
    {
        return match ($category) {
            self::BEAUTY_SKINCARE => [
                '功效与对比' => [
                    '功效、成分、适用肤质表述只能引用已确认资料，不得暗示医疗或治愈。',
                    '前后对比文案不得使用绝对化或无法验证的效果描述。',
                ],
            ],
            self::FOOD_BEVERAGE => [
                '配料与分量' => [
                    '配料、口味、分量、规格文案不得夸大，不得使用“纯天然”“零添加”等未确认表述。',
                    '食用场景文案不得暗示不存在的功效。',
                ],
            ],
            self::APPAREL_ACCESSORIES => [
                '材质与尺码' => [
                    '面料、版型、尺码文案不得编造，不得暗示不存在的上身效果。',
                    '颜色描述需与参考图一致，避免“显白”“显瘦”等无依据表述。',
                ],
            ],
            self::ELECTRONICS_APPLIANCE => [
                '参数与功能' => [
                    '参数、功能、续航、性能文案只能引用已确认资料，不得编造对比结论。',
                    '不得使用未确认的“行业领先”“第一”等表述。',
                ],
            ],
            self::BABY_KIDS_TOY => [
                '适用与安全' => [
                    '适用年龄、材质、安全相关文案必须有已确认依据，不得编造认证。',
                    '不得使用暗示绝对安全的表述（如“百分百安全”）。',
                ],
            ],
            self::HOME_FURNITURE => [
                '尺寸与功能' => [
                    '尺寸、材质、承重、功能文案不得编造，不得暗示不存在的功能。',
                ],
            ],
            self::JEWELRY_WATCH => [
                '材质与证书' => [
                    '材质、克拉、证书、保值相关文案不得编造，不得承诺升值。',
                ],
            ],
            self::VIRTUAL_DIGITAL => [
                '权益与承诺' => [
                    '权益、服务范围、有效期文案必须与已确认资料一致，不得承诺无法验证的效果或收益。',
                ],
            ],
            self::MEDICAL_HEALTH => [
                '功效与合规' => [
                    '功效、适应症、适用人群文案只能引用已确认资料，不得使用绝对化或暗示治愈的表述。',
                    '需说明资质/认证信息展示位置，且不得编造。',
                ],
            ],
            self::TOBACCO_ALCOHOL => [
                '人群与警示' => [
                    '文案不得出现面向未成年人的诱导性表述。',
                    '需明确警示信息/标识的文案位置，且不得缺失。',
                ],
            ],
            self::ADULT => [
                '渠道与边界' => [
                    '文案需说明目标渠道限制，不得出现超出渠道允许范围的表述。',
                ],
            ],
            self::FINANCE => [
                '收益与风险' => [
                    '收益、利率文案不得承诺保本或夸大收益；需明确风险提示文案。',
                ],
            ],
            self::EDUCATION_PROMISE => [
                '效果与前提' => [
                    '学习效果、通过率、就业承诺文案不得编造或夸大；需说明效果前提与适用人群。',
                ],
            ],
            default => [],
        };
    }

    /**
     * 品类专属文案阻断项。
     *
     * @return array<int, string>
     */
    public static function copywritingBlockingRules(string $category): array
    {
        return match ($category) {
            self::BEAUTY_SKINCARE => [
                '文案暗示医疗效果或治愈。',
                '编造成分、功效或适用肤质。',
            ],
            self::FOOD_BEVERAGE => [
                '编造配料、分量或使用未确认的“纯天然/零添加”等表述。',
            ],
            self::APPAREL_ACCESSORIES => [
                '编造材质、尺码或暗示不存在的上身效果。',
            ],
            self::ELECTRONICS_APPLIANCE => [
                '编造参数、性能或使用未确认的对比结论。',
            ],
            self::BABY_KIDS_TOY => [
                '编造安全认证或使用“百分百安全”等绝对化表述。',
            ],
            self::HOME_FURNITURE => [
                '编造尺寸、承重或暗示不存在的功能。',
            ],
            self::JEWELRY_WATCH => [
                '编造材质、证书或承诺升值。',
            ],
            self::VIRTUAL_DIGITAL => [
                '承诺无法验证的效果或收益。',
            ],
            self::MEDICAL_HEALTH => [
                '使用绝对化或暗示治愈的表述。',
                '编造功效、适应症或资质信息。',
            ],
            self::TOBACCO_ALCOHOL => [
                '出现面向未成年人的诱导性文案。',
                '警示信息文案缺失。',
            ],
            self::ADULT => [
                '文案超出目标渠道允许范围且无说明。',
            ],
            self::FINANCE => [
                '承诺保本或夸大收益。',
                '风险提示文案缺失。',
            ],
            self::EDUCATION_PROMISE => [
                '编造学习效果、通过率或就业承诺。',
            ],
            default => [],
        };
    }
}
