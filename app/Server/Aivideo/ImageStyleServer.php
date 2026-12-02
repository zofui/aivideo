<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Model\Aivideo\AiworkAsset;
use App\Model\Aivideo\AiworkImageStyle;
use App\Model\Aivideo\AiworkImageStyleCategory;

use App\Common\Util;
use App\Server\Aivideo\VideoParams;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

class ImageStyleServer
{

    #[Inject]
    protected ContainerInterface $container;

    #[Inject]
    protected Util $util;

    public function adminList(array $data): array
    {
        $query = AiworkImageStyle::query();
        $categoryId = intval($data['category_id'] ?? 0);
        if ($categoryId > 0) {
            $scopeIds = [$categoryId];
            $queue = [$categoryId];
            $visited = [];
            while ($queue !== []) {
                $currentId = intval(array_shift($queue));
                if (isset($visited[$currentId])) {
                    continue;
                }
                $visited[$currentId] = true;
                foreach ($childrenByParent[$currentId] ?? [] as $childId) {
                    $scopeIds[] = intval($childId);
                    $queue[] = intval($childId);
                }
            }
            $query->whereIn('category_id', array_values(array_unique($scopeIds)));
        }
        $status = intval($data['status'] ?? 2);
        if ($status === 0 || $status === 1) {
            $query->where('status', $status);
        }
        $keyword = trim((string)($data['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('code', 'like', '%' . $keyword . '%');
            });
        }
        $pagenum = max(1, intval($data['pagenum'] ?? 1));
        $pagesize = min(100, max(1, intval($data['pagesize'] ?? 20)));
        $page = $query
            ->orderByDesc('sort')
            ->orderByDesc('id')
            ->paginate($pagesize, ['*'], 'page', $pagenum)
            ->toArray();
        return [
            'list' => array_map(
                fn(array $row): array => $this->formatStyle($row),
                $page['data'] ?? []
            ),
            'total' => intval($page['total'] ?? 0)
        ];
    }

    public function categoryList(): array
    {

        $categories = $this->categories(false);
        return [
            'list' => $categories,
            'total' => count($categories),
        ];
    }

    public function publicConfig(): array
    {
        $categories = $this->categories(true);
        $categoryIds = array_column($categories, 'id');
        $styles = $categoryIds === []
            ? []
            : AiworkImageStyle::where('status', 0)
                ->whereIn('category_id', $categoryIds)
                ->orderByDesc('sort')
                ->orderBy('id')
                ->get()
                ->toArray();
        $stylesByCategory = [];
        foreach ($styles as $style) {
            $stylesByCategory[intval($style['category_id'] ?? 0)][] = [
                'id' => intval($style['id'] ?? 0),
                'code' => (string)($style['code'] ?? ''),
                'name' => (string)($style['name'] ?? ''),
                'image_url' => !empty($style['image_path'])
                    ? $this->util->tomedia(0, (string)$style['image_path'])
                    : '',
            ];
        }
        $groups = [];
        foreach ($categories as $category) {
            $children = $stylesByCategory[intval($category['id'])] ?? [];
            if ($children === []) {
                continue;
            }
            $groups[] = [
                'id' => intval($category['id']),
                'name' => (string)$category['name'],
                'children' => $children,
            ];
        }
        $defaultCode = (string)(self::imageStyleDefault()['id'] ?? '');
        $default = null;
        foreach ($styles as $style) {
            if ((string)($style['code'] ?? '') === $defaultCode) {
                $default = $style;
                break;
            }
        }
        $default ??= $styles[0] ?? null;
        return [
            'style_groups' => $groups,
            'default_style' => empty($default)
                ? ['id' => 0, 'name' => '无风格']
                : [
                    'id' => intval($default['id'] ?? 0),
                    'name' => (string)($default['name'] ?? ''),
                ],
        ];
    }


    /**
     * 前端只消费分组和名称，提示词仅由后端拼接。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function imageStyleOptions(): array
    {
        return array_map(
            static fn(array $group): array => [
                'name' => (string)$group['name'],
                'id' => (string)$group['code'],
                'children' => array_map(
                    static fn(array $style): array => [
                        'name' => (string)$style['name'],
                        'id' => (string)$style['code'],
                        'image_path' => '',
                        'image_url' => '',
                    ],
                    $group['children'] ?? []
                ),
            ],
            self::IMAGE_STYLE_GROUPS
        );
    }

    /**
     * @return array{id: string, name: string}
     */
    public static function imageStyleDefault(): array
    {
        foreach (self::IMAGE_STYLE_GROUPS as $group) {
            foreach ($group['children'] ?? [] as $style) {
                if ((string)($style['value'] ?? '') === VideoParams::DEFAULT_IMAGE_STYLE_ID) {
                    return [
                        'id' => (string)($style['code'] ?? ''),
                        'name' => (string)($style['name'] ?? ''),
                    ];
                }
            }
        }
        return ['id' => '', 'name' => '无风格'];
    }



    public function hasStyle(int|string $styleId): bool
    {
        return AiworkImageStyle::where('status', 0)
            ->where('id', intval($styleId))
            ->exists();
    }

    public function applyStyle(string $prompt, int|string $styleId, string $mode): string
    {

        if($mode == VideoParams::IMAGE_MODE_SPLITIMG){
            return $prompt;
        }

        $style = AiworkImageStyle::where('status', 0)
            ->where('id', intval($styleId))
            ->first();
        $stylePrompt = trim((string)($style['prompt'] ?? ''));
        if ($stylePrompt === '') {
            return $prompt;
        }
        return trim($prompt) . "\n\n画面风格：" . $stylePrompt;
    }

    /**
     * 更新图片风格预览图路径
     */
    public function updatePreviewPath(
        int|string $styleId,
        int|string $assetId
    ): bool {
        $asset = AiworkAsset::find(intval($assetId));
        $path = trim((string)($asset['path'] ?? ''));
        if (empty($path)) {
            $path = $asset['url'] ?? '';
        }
        $query = AiworkImageStyle::where('id', intval($styleId));
        return $query->update(['image_path' => $path]) > 0;
    }


    public function saveCategory(array|string|null $payload): array
    {
        $data = $this->decodeObject($payload);
        $id = intval($data['id'] ?? 0);
        $code = trim((string)($data['code'] ?? ''));
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            StatusCode::ERR('请填写分类名称');
        }
        if (mb_strlen($name) > 50) {
            StatusCode::ERR('分类名称不能超过50个字符');
        }
        if ($code === '') {
            $code = $this->nextCode(AiworkImageStyleCategory::query(), 5);
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $code)) {
            StatusCode::ERR('分类编号只能包含字母、数字、下划线或短横线');
        }
        $parentId = intval($data['parent_id'] ?? 0);
        $this->validateCategoryParent($id, $parentId);
        $exists = AiworkImageStyleCategory::where('code', $code)
            ->when($id > 0, fn($query) => $query->where('id', '<>', $id))
            ->first();
        if (!empty($exists['id'])) {
            StatusCode::ERR('分类编号已存在');
        }

        $row = [
            'parent_id' => $parentId,
            'code' => $code,
            'name' => $name,
            'sort' => intval($data['sort'] ?? 0),
            'status' => intval($data['status'] ?? 0) === 1 ? 1 : 0,
        ];
        if ($id > 0) {
            $category = AiworkImageStyleCategory::find($id);
            if (empty($category['id'])) {
                StatusCode::ERR('分类不存在');
            }
            AiworkImageStyleCategory::where('id', $id)->update($row);
            $category = AiworkImageStyleCategory::find($id);
        } else {
            $category = new AiworkImageStyleCategory();
            foreach ($row as $key => $value) {
                $category->{$key} = $value;
            }
            $category->save();
        }
        return $this->formatCategory($category->toArray());
    }

    public function deleteCategory(int|string $id): bool
    {

        $categoryId = intval($id);
        $category = AiworkImageStyleCategory::find($categoryId);
        if (empty($category['id'])) {
            StatusCode::ERR('分类不存在');
        }
        if (AiworkImageStyleCategory::where('parent_id', $categoryId)->exists()) {
            StatusCode::ERR('该分类下还有子分类，请先删除或移动子分类');
        }
        if (AiworkImageStyle::where('category_id', $categoryId)->exists()) {
            StatusCode::ERR('该分类下还有图片风格，请先删除风格');
        }
        $category->delete();
        return true;
    }


    public function save(int|string $adminid,array|string|null $payload): array
    {

        $data = $this->decodeObject($payload);
        $id = intval($data['id'] ?? 0);
        $categoryId = intval($data['category_id'] ?? 0);
        $category = AiworkImageStyleCategory::find($categoryId);
        if (empty($category['id'])) {
            StatusCode::ERR('请选择分类');
        }
        $code = trim((string)($data['code'] ?? ''));
        if ($code === '') {
            $code = $this->nextCode(AiworkImageStyle::query(), 1001);
        }

        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            StatusCode::ERR('请填写风格名称');
        }
        if (mb_strlen($name) > 80) {
            StatusCode::ERR('风格名称不能超过80个字符');
        }
        $prompt = trim((string)($data['prompt'] ?? ''));
        if ($prompt === '') {
            StatusCode::ERR('请填写风格提示词');
        }
        if(mb_strlen($prompt) > 2000){
            StatusCode::ERR('风格提示词不能超过2000个字符');
        }

        $row = [
            'category_id' => $categoryId,
            'code' => $code,
            'name' => $name,
            'prompt' => $prompt,
            'image_path' => $this->cleanImagePath((string)($data['image_path'] ?? '')),
            'sort' => intval($data['sort'] ?? 0),
            'status' => intval($data['status'] ?? 0) === 1 ? 1 : 0,
        ];
        if ($id > 0) {
            $style = AiworkImageStyle::find($id);
            if (empty($style['id'])) {
                StatusCode::ERR('图片风格不存在');
            }
            AiworkImageStyle::where('id', $id)->update($row);
            $style = AiworkImageStyle::find($id);
            $styleId = intval($style['id'] ?? 0);
        } else {
            $styleId = AiworkImageStyle::insertGetId($row);
            $style = AiworkImageStyle::find($styleId);
        }

        if($styleId && empty($row['image_path'])){
            $this->createImage($adminid, $styleId, $categoryId, $name, $prompt);
        }

        return $this->formatStyle($style->toArray());
    }

    public function delete(array|string|null $payload): int
    {
 
        $ids = array_values(array_unique(array_filter(array_map(
            'intval',
            $this->decodeList($payload ?? [])
        ))));
        if ($ids === []) {
            StatusCode::ERR('请选择要删除的图片风格');
        }
        return intval(AiworkImageStyle::whereIn('id', $ids)->delete());
    }


    public function import(int|string $uniacid = 0, int|string $adminid = 0): array
    {
        $insertedCategories = 0;
        $insertedStyles = 0;
        $skipped = 0;
        $queuedPreviews = 0;
        $previewErrors = [];

        foreach (self::IMAGE_STYLE_GROUPS as $groupIndex => $group) {
            $categoryCode = (string)($group['code'] ?? '');
            $category = AiworkImageStyleCategory::where('code', $categoryCode)->first();
            if (empty($category['id'])) {
                $category = new AiworkImageStyleCategory();
                $category->parent_id = 0;
                $category->code = $categoryCode;
                $category->name = (string)($group['name'] ?? '');
                $category->sort = 100 - $groupIndex;
                $category->status = 0;
                $category->save();
                ++$insertedCategories;
            }
            $categoryId = intval($category['id']);

            foreach ($group['children'] ?? [] as $styleIndex => $style) {
                $styleCode = (string)($style['code'] ?? '');
                $existing = AiworkImageStyle::where('code', $styleCode)->first();
                if (!empty($existing['id'])) {
                    ++$skipped;
                    if (trim((string)($existing['image_path'] ?? '')) !== '') {
                        continue;
                    }
                    $styleId = intval($existing['id']);
                    $styleName = (string)($existing['name'] ?? $style['name'] ?? '');
                    $prompt = (string)($existing['prompt'] ?? '');
                } else {
                    $prompt = (string)($style['prompt'] ?? '');
                    $styleId = intval(AiworkImageStyle::insertGetId([
                        'category_id' => $categoryId,
                        'code' => $styleCode,
                        'name' => (string)($style['name'] ?? ''),
                        'prompt' => (string)($style['prompt'] ?? ''),
                        'image_path' => '',
                        'sort' => 100 - $styleIndex,
                        'status' => 0,
                    ]));
                    if ($styleId <= 0) {
                        $previewErrors[] = [
                            'code' => $styleCode,
                            'name' => (string)($style['name'] ?? ''),
                            'error' => '图片风格插入失败',
                        ];
                        continue;
                    }
                    $styleName = (string)($style['name'] ?? '');
                    ++$insertedStyles;
                }

                try {
                    $this->createImage(intval($adminid), $styleId, $categoryId, $styleName, $prompt);
                    ++$queuedPreviews;
                } catch (\Throwable $e) {
                    $previewErrors[] = [
                        'code' => $styleCode,
                        'name' => $styleName,
                        'error' => $e->getMessage(),
                    ];
                }
            }
        }

        return [
            'inserted_categories' => $insertedCategories,
            'inserted_styles' => $insertedStyles,
            'skipped' => $skipped,
            'queued_previews' => $queuedPreviews,
            'failed_previews' => count($previewErrors),
            'preview_errors' => $previewErrors,
        ];
    }


    public function createImage(
        int|string $adminid,
        int|string $styleId, 
        int|string $categoryId, 
        string $styleName,
        string $prompt
    ){
        
        $aiworkServer = $this->container->get(AiworkServer::class);
        $modelConfig = $aiworkServer->getModal(
            0,
            VideoParams::PRODUCT_TYPE_IMAGE
        );
        $modalId = intval($modelConfig['default_modal']['value'] ?? 0);
        $versionId = intval($modelConfig['default_version']['value'] ?? 0);

        if ($modalId <= 0 || $versionId <= 0) {
            StatusCode::ERR('未配置可用的图片生成模型');
        }
        $aiworkServer->create(
            0,
            intval($adminid),
            [
                'workspace_id' => 0,
                'modal_id' => $modalId,
                'version_id' => $versionId,
                'product_id' => VideoParams::PRODUCT_TYPE_IMAGE,
                'prompt' => sprintf(
                    '生成一张用于展示「%s」图片风格的代表性预览图。正方形构图，画面简洁，主体完整，高质量，不含文字、水印、边框和拼贴。%s',
                    $styleName,
                    $prompt
                ),
                'style_id' => $styleId,
                'mode' => VideoParams::IMAGE_MODE_CREATEIMG,
                'count' => 1,
                'ratio' => '1:1',
                'resolution' => '1K',
                'image_width' => 1000,
                'image_height' => 1000,
                'format' => 'png',
                'assets' => [],
                'image_style_preview' => 1,
                'image_style_id' => $styleId,
                'image_style_category_id' => $categoryId,
            ],
            'single'
        );
    }


    public function importCategories(): array
    {

        $inserted = 0;
        $skipped = 0;
        foreach (self::IMAGE_STYLE_GROUPS as $groupIndex => $group) {
            $categoryCode = (string)($group['code'] ?? '');
            if (AiworkImageStyleCategory::where('code', $categoryCode)->exists()) {
                ++$skipped;
                continue;
            }
            $category = new AiworkImageStyleCategory();
            $category->parent_id = 0;
            $category->code = $categoryCode;
            $category->name = (string)($group['name'] ?? '');
            $category->sort = 100 - $groupIndex;
            $category->status = 0;
            $category->save();
            ++$inserted;
        }
        return [
            'inserted' => $inserted,
            'skipped' => $skipped,
        ];
    }

    private function validateCategoryParent(int $categoryId, int $parentId): void
    {
        if ($parentId <= 0) {
            return;
        }
        if ($categoryId > 0 && $parentId === $categoryId) {
            StatusCode::ERR('上级分类不能选择当前分类');
        }
        $parent = AiworkImageStyleCategory::find($parentId);
        if (empty($parent['id'])) {
            StatusCode::ERR('上级分类不存在');
        }
        $cursor = $parent;
        $visited = [];
        while (!empty($cursor['id'])) {
            $cursorId = intval($cursor['id']);
            if ($cursorId === $categoryId) {
                StatusCode::ERR('上级分类不能形成循环层级');
            }
            if (isset($visited[$cursorId])) {
                StatusCode::ERR('现有分类层级存在循环，请先修正');
            }
            $visited[$cursorId] = true;
            $nextParentId = intval($cursor['parent_id'] ?? 0);
            if ($nextParentId <= 0) {
                break;
            }
            $cursor = AiworkImageStyleCategory::find($nextParentId);
        }
    }

    public function categories(bool $activeOnly): array
    {
        $query = AiworkImageStyleCategory::query();
        if ($activeOnly) {
            $query->where('status', 0);
        }
        $rows = $query->orderByDesc('sort')->orderBy('id')->get()->toArray();
        $nameMap = array_column($rows, 'name', 'id');
        return array_map(
            fn(array $row): array => $this->formatCategory($row, $nameMap),
            $rows
        );
    }

    private function formatCategory(array $row, array $nameMap = []): array
    {
        $parentId = intval($row['parent_id'] ?? 0);
        return [
            'id' => intval($row['id'] ?? 0),
            'parent_id' => $parentId,
            'parent_name' => (string)($nameMap[$parentId] ?? ''),
            'code' => (string)($row['code'] ?? ''),
            'name' => (string)($row['name'] ?? ''),
            'sort' => intval($row['sort'] ?? 0),
            'status' => intval($row['status'] ?? 0),
        ];
    }

    private function formatStyle(array $row): array
    {
        $categoryId = intval($row['category_id'] ?? 0);
        $category_name = '';
        if(!empty($categoryId)){
            $sort = AiworkImageStyleCategory::where('id',$categoryId)->first();
            $category_name = $sort['name'] ?? '';
        }

        return [
            'id' => intval($row['id'] ?? 0),
            'category_id' => $categoryId,
            'category_name' => $category_name,
            'code' => (string)($row['code'] ?? ''),
            'name' => (string)($row['name'] ?? ''),
            'prompt' => (string)($row['prompt'] ?? ''),
            'image_path' => (string)($row['image_path'] ?? ''),
            'image_url' => !empty($row['image_path']) ? $this->util->tomedia(0,$row['image_path']) : '',
            'sort' => intval($row['sort'] ?? 0),
            'status' => intval($row['status'] ?? 0)
        ];
    }

    private function nextCode(mixed $query, int $fallback): string
    {
        $max = 0;
        foreach ($query->pluck('code')->toArray() as $code) {
            if (preg_match('/^\d+$/', (string)$code)) {
                $max = max($max, intval($code));
            }
        }
        return (string)($max > 0 ? $max + 1 : $fallback);
    }


    private function cleanImagePath(string $path): string
    {
        $path = trim($path);
        if ($path !== '' && str_contains($path, '..')) {
            StatusCode::ERR('图片路径格式不正确');
        }
        return $path;
    }

    private function decodeObject(array|string|null $payload): array
    {
        $data = is_array($payload) ? $payload : json_decode((string)$payload, true);
        if (!is_array($data) || $data === []) {
            StatusCode::ERR('数据格式不正确');
        }
        return $data;
    }

    private function decodeList(array|string $payload): array
    {
        $data = is_array($payload) ? $payload : json_decode($payload, true);
        if (!is_array($data)) {
            StatusCode::ERR('数据格式不正确');
        }
        return array_values($data);
    }




    public const IMAGE_STYLE_GROUPS = [
        [
            'code' => '1',
            'name' => '摄影写真',
            'value' => 'photography',
            'children' => [
                [
                    'code' => '1001',
                    'name' => '写实摄影',
                    'value' => 'realistic_photo',
                    'prompt' => '真实摄影照片风格，写实自然的质感与材质，真实环境纹理、光影和空间透视，清晰细节，避免插画、动漫、漫画和夸张3D渲染',
                ],
                [
                    'code' => '1002',
                    'name' => '日系',
                    'value' => 'japanese_portrait',
                    'prompt' => '日系写真摄影风格，柔和自然光，低饱和清透色调，浅景深，细腻胶片颗粒，真实环境与自然环境',
                ],
                [
                    'code' => '1003',
                    'name' => '欧美时尚',
                    'value' => 'western_fashion',
                    'prompt' => '欧美时尚杂志摄影风格，高级棚拍布光，清晰轮廓光，时尚大片构图，真实环境与质感',
                ],
                [
                    'code' => '1004',
                    'name' => 'ins极简静物',
                    'value' => 'ins_minimal_stilllife',
                    'prompt' => 'Instagram极简静物摄影风格，大面积留白，柔和自然光，克制的莫兰迪配色，真实材质纹理',
                ],
                [
                    'code' => '1005',
                    'name' => '港台复古',
                    'value' => 'hongkong_retro',
                    'prompt' => '九十年代港台复古写真风格，暖黄街灯，柔和胶片颗粒，高光轻微泛光，真实环境与质感',
                ],
                [
                    'code' => '1006',
                    'name' => '明代古风',
                    'value' => 'ming_dynasty',
                    'prompt' => '明代历史写实摄影风格，考据明制服饰与器物，自然天光，庄重古典构图，真实织物质感，避免现代元素',
                ],
                [
                    'code' => '1007',
                    'name' => '民国风',
                    'value' => 'republic_china',
                    'prompt' => '民国时期写实摄影风格，复古感环境、旧式建筑年代细节，暖灰胶片色调，真实历史氛围',
                ],
                [
                    'code' => '1008',
                    'name' => '90年代',
                    'value' => 'china_90s',
                    'prompt' => '九十年代中国纪实摄影风格，年代街景与服饰，真实生活氛围，柯达式暖色胶片颗粒',
                ],
            ],
        ],
        [
            'code' => '2',
            'name' => '电商营销',
            'value' => 'ecommerce',
            'children' => [
                [
                    'code' => '2001',
                    'name' => '美妆',
                    'value' => 'beauty_cosmetics',
                    'prompt' => '高端美妆商业摄影，洁净布景，柔硬结合的棚拍布光，真实妆面、肤质和包装材质',
                ],
                [
                    'code' => '2002',
                    'name' => '户外',
                    'value' => 'outdoor_sports',
                    'prompt' => '户外运动商业摄影，自然环境中的真实动态瞬间，阳光、空气感与真实装备材质',
                ],
                [
                    'code' => '2003',
                    'name' => '家居',
                    'value' => 'home_living',
                    'prompt' => '家居生活方式商业摄影，温馨自然光，真实空间尺度，织物、木材和石材纹理细腻',
                ],
                [
                    'code' => '2004',
                    'name' => '数码家电',
                    'value' => 'digital_appliance',
                    'prompt' => '数码家电商业摄影，精密产品布光，金属与玻璃材质反射真实，简洁高级背景',
                ],
                [
                    'code' => '2005',
                    'name' => '食品饮料',
                    'value' => 'food_beverage',
                    'prompt' => '食品饮料商业摄影，高速抓拍感，水汽、食材和包装纹理真实，诱人的自然光',
                ],
                [
                    'code' => '2006',
                    'name' => '服饰鞋包',
                    'value' => 'fashion_apparel',
                    'prompt' => '服饰鞋包商业摄影，时尚棚拍构图，面料、皮革和金属配件纹理真实，模特姿态自然',
                ],
            ],
        ],
        [
            'code' => '3',
            'name' => '动漫游戏',
            'value' => 'anime_game',
            'children' => [
                [
                    'code' => '3001',
                    'name' => '二次元',
                    'value' => 'anime_cel',
                    'prompt' => '日系二次元赛璐璐动画风格，清晰线稿，分层平涂，明快配色，动画截图质感',
                ],
                [
                    'code' => '3002',
                    'name' => '线稿',
                    'value' => 'line_art',
                    'prompt' => '精细线稿风格，干净轮廓，准确透视与结构，适度排线，黑白漫画原稿质感',
                ],
                [
                    'code' => '3003',
                    'name' => '像素复古RPG',
                    'value' => 'pixel_rpg',
                    'prompt' => '16-bit像素复古RPG风格，有限色板，像素化光影，游戏角色与场景设计',
                ],
                [
                    'code' => '3004',
                    'name' => '原神风',
                    'value' => 'genshin_style',
                    'prompt' => '开放世界二次元幻想游戏风格，清透高饱和色彩，精致角色设计，壮阔自然与幻想场景',
                ],
                [
                    'code' => '3005',
                    'name' => '国风动漫',
                    'value' => 'guofeng_anime',
                    'prompt' => '新国风动漫风格，东方审美，精致服饰纹样，写意光影，丰富层次',
                ],
                [
                    'code' => '3006',
                    'name' => '美漫漫画',
                    'value' => 'american_comic',
                    'prompt' => '美式漫画风格，粗轮廓与强透视，排线或网点阴影，高对比动作构图',
                ],
            ],
        ],
        [
            'code' => '4',
            'name' => '插画',
            'value' => 'illustration',
            'children' => [
                [
                    'code' => '4001',
                    'name' => '水墨画',
                    'value' => 'ink_wash',
                    'prompt' => '传统水墨画风格，宣纸肌理，墨色浓淡晕染，留白构图，写意笔触',
                ],
                [
                    'code' => '4002',
                    'name' => '扁平肌理',
                    'value' => 'flat_texture',
                    'prompt' => '扁平肌理插画风格，几何化造型，纸张或噪点肌理，柔和有限色板，编辑插画质感',
                ],
                [
                    'code' => '4003',
                    'name' => '青绿山水',
                    'value' => 'green_landscape',
                    'prompt' => '中国传统青绿山水插画风格，矿物青绿色彩，层叠山峦与云雾，细腻勾勒',
                ],
                [
                    'code' => '4004',
                    'name' => '国潮',
                    'value' => 'guochao',
                    'prompt' => '国潮插画风格，东方纹样与现代平面构成融合，高饱和撞色，层次清晰',
                ],
                [
                    'code' => '4005',
                    'name' => '水彩',
                    'value' => 'watercolor',
                    'prompt' => '水彩插画风格，透明叠色，自然晕染，纸张纹理和柔和边缘',
                ],
                [
                    'code' => '4006',
                    'name' => '儿童绘本',
                    'value' => 'picture_book',
                    'prompt' => '儿童绘本插画风格，温暖手绘线条，柔和色块，友好角色和丰富细节',
                ],
            ],
        ],
    ];

}
