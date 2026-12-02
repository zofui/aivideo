<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Model\Aivideo\AiworkCase;
use App\Model\Aivideo\AiworkCaseCategory;
use App\Model\Aivideo\AiworkCaseFavorite;
use Hyperf\DbConnection\Db;

/**
 * AI 工作台案例、案例分类与收藏。
 */
class CaseServer
{
    private const CASE_PRODUCT_TYPES = [
        VideoParams::PRODUCT_TYPE_IMAGE,
        VideoParams::PRODUCT_TYPE_AUDIO,
        VideoParams::PRODUCT_TYPE_SPEECH,
        VideoParams::PRODUCT_TYPE_VIDEO,
    ];

    private const PRODUCT_LABELS = [
        VideoParams::PRODUCT_TYPE_IMAGE => '生成图片',
        VideoParams::PRODUCT_TYPE_AUDIO => '生成音频',
        VideoParams::PRODUCT_TYPE_SPEECH => '合成语音',
        VideoParams::PRODUCT_TYPE_VIDEO => '生成视频',
    ];

    public function list(int|string $uniacid, int|string $adminid, array $data): array
    {
        $productType = $this->normalizeProduct((string)($data['product_id'] ?? ''));
        $categories = $this->categoryRows($productType, true);

        $query = AiworkCase::where('product_type', $productType)->where('status', 0);
        $categoryIds = array_column($categories, 'id');
        if ($categoryIds === []) {
            return [
                'list' => [],
                'total' => 0,
                'categories' => [],
                'product_options' => $this->productOptions(),
            ];
        }
        $query->whereIn('category_id', $categoryIds);
        $categoryId = intval($data['category_id'] ?? 0);
        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }

        $keyword = trim((string)($data['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('title', 'like', '%' . $keyword . '%')
                    ->orWhere('description', 'like', '%' . $keyword . '%')
                    ->orWhere('prompt', 'like', '%' . $keyword . '%');
            });
        }

        if (!empty($data['favorite'])) {
            $favoriteIds = AiworkCaseFavorite::where('uniacid', intval($uniacid))
                ->where('adminid', intval($adminid))
                ->pluck('case_id')
                ->toArray();
            if ($favoriteIds === []) {
                return [
                    'list' => [],
                    'total' => 0,
                    'categories' => $categories,
                    'product_options' => $this->productOptions(),
                ];
            }
            $query->whereIn('id', $favoriteIds);
        }

        $pagenum = max(1, intval($data['pagenum'] ?? 1));
        $pagesize = min(100, max(1, intval($data['pagesize'] ?? 48)));
        $result = $query
            ->orderByDesc('sort')
            ->orderByDesc('id')
            ->paginate($pagesize, ['*'], 'page', $pagenum)
            ->toArray();

        $rows = $result['data'] ?? [];
        $caseIds = array_map('intval', array_column($rows, 'id'));
        $favoriteIds = $caseIds === []
            ? []
            : AiworkCaseFavorite::where('uniacid', intval($uniacid))
                ->where('adminid', intval($adminid))
                ->whereIn('case_id', $caseIds)
                ->pluck('case_id')
                ->toArray();
        $favoriteSet = array_fill_keys(array_map('intval', $favoriteIds), true);
        $categoryMap = [];
        foreach ($categories as $category) {
            $categoryMap[$category['id']] = $category['name'];
        }

        return [
            'list' => array_map(
                fn(array $row): array => $this->formatCase($row, $categoryMap, $favoriteSet),
                $rows
            ),
            'total' => intval($result['total'] ?? 0),
            'categories' => $categories,
            'product_options' => $this->productOptions(),
        ];
    }

    public function toggleFavorite(int|string $uniacid, int|string $adminid, int|string $caseId): array
    {
        $case = AiworkCase::where('id', intval($caseId))->where('status', 0)->first();
        if (empty($case['id'])) {
            StatusCode::ERR('案例不存在或已下架');
        }

        $favorite = AiworkCaseFavorite::where('uniacid', intval($uniacid))
            ->where('adminid', intval($adminid))
            ->where('case_id', intval($caseId))
            ->first();
        if (!empty($favorite['id'])) {
            $favorite->delete();
            $isFavorite = false;
        } else {
            AiworkCaseFavorite::insert([
                'uniacid' => intval($uniacid),
                'adminid' => intval($adminid),
                'case_id' => intval($caseId),
            ]);
            $isFavorite = true;
        }

        return [
            'case_id' => intval($caseId),
            'is_favorite' => $isFavorite,
        ];
    }

    public function adminList(array $data): array
    {
        $productType = $data['product_id'] ?? '';
        $query = AiworkCase::query();

        $categoryId = intval($data['category_id'] ?? 0);
        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }
        $status = intval($data['status'] ?? 2);
        if ($status === 0 || $status === 1) {
            $query->where('status', $status);
        }
        $keyword = trim((string)($data['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('title', 'like', '%' . $keyword . '%')
                    ->orWhere('description', 'like', '%' . $keyword . '%');
            });
        }
        if(!empty($data['product_id'])){
            $query->where('product_type', $data['product_id']);
        }

        $pagenum = max(1, intval($data['pagenum'] ?? 1));
        $pagesize = min(100, max(1, intval($data['pagesize'] ?? 20)));
        $result = $query
            ->orderByDesc('sort')
            ->orderByDesc('id')
            ->paginate($pagesize, ['*'], 'page', $pagenum)
            ->toArray();
        
        $categories = [];
        $categoryMap = [];
        if(!empty($productType)){
            $categories = $this->categoryRows($productType, false);
            $categoryMap = [];
            foreach ($categories as $category) {
                $categoryMap[$category['id']] = $category['name'];
            }
        }

        return [
            'list' => array_map(
                fn(array $row): array => $this->formatCase($row, $categoryMap, []),
                $result['data'] ?? []
            ),
            'total' => intval($result['total'] ?? 0),
            'categories' => $categories,
            'product_options' => $this->productOptions(),
        ];
    }

    public function categoryList(array $data): array
    {
        $productType = $this->normalizeProduct((string)($data['product_id'] ?? ''));
        $categories = $this->categoryRows($productType, false);
        $categoryIds = array_column($categories, 'id');
        $counts = [];
        if ($categoryIds !== []) {
            $caseCategoryIds = AiworkCase::where('product_type', $productType)
                ->whereIn('category_id', $categoryIds)
                ->pluck('category_id')
                ->toArray();
            $counts = array_count_values(array_map('intval', $caseCategoryIds));
        }
        foreach ($categories as &$category) {
            $category['case_count'] = intval($counts[$category['id']] ?? 0);
        }
        unset($category);

        return [
            'list' => $categories,
            'total' => count($categories),
            'product_options' => $this->productOptions(),
        ];
    }

    public function save(array|string|null $payload): array
    {
        $data = $this->decodeObject($payload);
        $id = intval($data['id'] ?? 0);
        $productType = $this->normalizeProduct((string)($data['product_type'] ?? ''));
        $categoryId = $this->resolveCategory(
            $productType,
            intval($data['category_id'] ?? 0),
            trim((string)($data['category_name'] ?? ''))
        );
        $title = trim((string)($data['title'] ?? ''));
        if (mb_strlen($title) > 100) {
            StatusCode::ERR('案例标题不能超过100个字符');
        }

        $mediaType = $this->mediaType($productType);
        $coverPath = $this->cleanPath((string)($data['cover_path'] ?? ''));
        $coverUrl = $this->cleanUrl((string)($data['cover_url'] ?? ''));
        $mediaPath = $this->cleanPath((string)($data['media_path'] ?? ''));
        $mediaUrl = $this->cleanUrl((string)($data['media_url'] ?? ''));
        
        $asset = '';
        if (!empty($data['asset']) && is_array($data['asset'])) {
            $asset = json_encode($data['asset']);
        }elseif(!empty($data['asset']) && is_string($data['asset'])) {
            $asset = $data['asset'];
        }

        if ($coverPath === '' && $coverUrl === '' && $productType === VideoParams::PRODUCT_TYPE_IMAGE) {
            $coverUrl = $mediaUrl;
        }

        $row = [
            'category_id' => $categoryId,
            'product_type' => $productType,
            'mode' => mb_substr(trim((string)($data['mode'] ?? '')), 0, 32),
            'title' => $title,
            'description' => mb_substr(trim((string)($data['description'] ?? '')), 0, 500),
            'prompt' => mb_substr(trim((string)($data['prompt'] ?? '')), 0, 10000),
            'cover_path' => $coverPath,
            'cover_url' => $coverUrl,
            'media_path' => $mediaPath,
            'media_url' => $mediaUrl,
            'media_type' => $mediaType,
            'ratio' => trim((string)($data['ratio'] ?? '')) ?: $this->defaultRatio($productType),
            'spec' => mb_substr(trim((string)($data['spec'] ?? '')), 0, 100),
            'sort' => intval($data['sort'] ?? 0),
            'status' => intval($data['status'] ?? 0) === 1 ? 1 : 0,
            'asset' => $asset,
        ];
        

        if ($id > 0) {
            $case = AiworkCase::find($id);
            if (empty($case['id'])) {
                StatusCode::ERR('案例不存在');
            }
            AiworkCase::where('id', $id)->update($row);
            $id = intval($case['id']);
        } else {
            $case = new AiworkCase();
            foreach ($row as $key => $value) {
                $case->{$key} = $value;
            }
            $case->save();
            $id = intval($case['id']);
        }

        return $this->adminItem($id);
    }

    public function delete(array|string $payload): int
    {
        $ids = array_values(array_unique(array_filter(array_map(
            'intval',
            $this->decodeList($payload)
        ))));
        if ($ids === []) {
            StatusCode::ERR('请选择要删除的案例');
        }

        return Db::transaction(function () use ($ids): int {
            $count = AiworkCase::whereIn('id', $ids)->delete();
            AiworkCaseFavorite::whereIn('case_id', $ids)->delete();
            return intval($count);
        });
    }

    public function saveCategory(array|string|null $payload): array
    {
        $data = $this->decodeObject($payload);
        $id = intval($data['id'] ?? 0);
        $productType = $this->normalizeProduct((string)($data['product_type'] ?? ''));
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            StatusCode::ERR('请填写分类名称');
        }
        if (mb_strlen($name) > 30) {
            StatusCode::ERR('分类名称不能超过30个字符');
        }
        $exists = AiworkCaseCategory::where('product_type', $productType)
            ->where('name', $name)
            ->when($id > 0, fn($query) => $query->where('id', '<>', $id))
            ->first();
        if (!empty($exists['id'])) {
            StatusCode::ERR('同一产品下已存在该分类');
        }

        $row = [
            'product_type' => $productType,
            'name' => $name,
            'sort' => intval($data['sort'] ?? 0),
            'status' => intval($data['status'] ?? 0) === 1 ? 1 : 0,
        ];
        if ($id > 0) {
            $category = AiworkCaseCategory::find($id);
            if (empty($category['id'])) {
                StatusCode::ERR('分类不存在');
            }
            if ($category['product_type'] !== $productType && AiworkCase::where('category_id', $id)->exists()) {
                StatusCode::ERR('该分类下已有案例，不能更换产品类型');
            }
            AiworkCaseCategory::where('id', $id)->update($row);
            $category = AiworkCaseCategory::find($id);
        } else {
            $category = new AiworkCaseCategory();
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
        $category = AiworkCaseCategory::find($categoryId);
        if (empty($category['id'])) {
            StatusCode::ERR('分类不存在');
        }
        if (AiworkCase::where('category_id', $categoryId)->exists()) {
            StatusCode::ERR('该分类下还有案例，请先移动或删除案例');
        }
        $category->delete();
        return true;
    }


    /**
     * 导入分类
     */
    public function categoryimport(): array
    {
        $data = CaseData::getSort();
        foreach ($data as $item) {
            try{
                $this->saveCategory([
                    'product_type' => $item['product_type'],
                    'name' => $item['name'],
                    'status' => 0,
                ]);
            }catch(\Exception $e){
                continue;
            }
        }
        return ['count' => count($data)];
    }


    public function import(): array
    {
        $data = CaseData::get();
        foreach ($data as $item) {
            try{
                $indata = [
                    'product_type' => $item['product_type'] ?? '',
                    'mode' => $item['mode'] ?? '',
                    'category_name' => $item['category_name'] ?? '',
                    'title' => $item['title'] ?? '',
                    'description' => $item['description'] ?? '',
                    'prompt' => $item['prompt'] ?? '',
                    'cover_path' => $item['cover_path'] ?? '',
                    'cover_url' => $item['cover_url'] ?? $item['asset'][0] ?? '',
                    'media_path' => $item['media_path'] ?? '',
                    'media_url' => $item['video_url'] ?? $item['result'][0] ?? $item['media_url'] ?? '',
                    'media_type' => $item['product_type'] ?? '',
                ];

                $indata['asset'] = [
                    'asset' => $item['asset'] ?? [],
                    'result' => $item['result'] ?? [],
                ];

                if(!empty($item['title'])){
                    $isset = AiworkCase::where('title', $item['title'])->first();
                    if (!empty($isset['id'])) {
                        $indata['id'] = $isset['id'];
                    }
                }

                $this->save($indata);
            }catch(\Exception $e){
                var_dump($e->getMessage());
                continue;
            }
        }
        return ['count' => count($data)];
    }

    private function adminItem(int|string $id): array
    {
        $row = AiworkCase::find($id);
        if (empty($row['id'])) {
            StatusCode::ERR('案例不存在');
        }
        $category = AiworkCaseCategory::find($row['category_id']);
        $categoryMap = empty($category['id'])
            ? []
            : [intval($category['id']) => (string)$category['name']];
        return $this->formatCase($row->toArray(), $categoryMap, []);
    }

    private function categoryRows(string $productType, bool $activeOnly): array
    {
        $query = AiworkCaseCategory::where('product_type', $productType);
        if ($activeOnly) {
            $query->where('status', 0);
        }
        $rows = $query->orderByDesc('sort')->orderBy('id')->get()->toArray();
        return array_map(fn(array $row): array => $this->formatCategory($row), $rows);
    }

    private function formatCategory(array $row): array
    {
        return [
            'id' => intval($row['id'] ?? 0),
            'product_type' => (string)($row['product_type'] ?? ''),
            'name' => (string)($row['name'] ?? ''),
            'sort' => intval($row['sort'] ?? 0),
            'status' => intval($row['status'] ?? 0),
        ];
    }

    private function formatCase(array $row, array $categoryMap, array $favoriteSet): array
    {
        $caseId = intval($row['id'] ?? 0);
        $coverUrl = (string)($row['cover_url'] ?? '');
        $mediaUrl = (string)($row['media_url'] ?? '');
        $asset = json_decode((string)($row['asset'] ?? ''), true);
        $asset = is_array($asset) ? $asset : [];
        return [
            'id' => $caseId,
            'category_id' => intval($row['category_id'] ?? 0),
            'category_name' => $categoryMap[intval($row['category_id'] ?? 0)] ?? '',
            'product_type' => (string)($row['product_type'] ?? ''),
            'mode' => (string)($row['mode'] ?? ''),
            'title' => (string)($row['title'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'prompt' => (string)($row['prompt'] ?? ''),
            'cover_path' => (string)($row['cover_path'] ?? ''),
            'cover_url' => $coverUrl,
            'media_path' => (string)($row['media_path'] ?? ''),
            'media_url' => $mediaUrl,
            'media_type' => (string)($row['media_type'] ?? ''),
            'ratio' => (string)($row['ratio'] ?? ''),
            'spec' => (string)($row['spec'] ?? ''),
            'asset' => [
                'asset' => is_array($asset['asset'] ?? null) ? array_values($asset['asset']) : [],
                'result' => is_array($asset['result'] ?? null) ? array_values($asset['result']) : [],
            ],
            'sort' => intval($row['sort'] ?? 0),
            'status' => intval($row['status'] ?? 0),
            'is_favorite' => !empty($favoriteSet[$caseId]),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    private function resolveCategory(string $productType, int $categoryId, string $categoryName): int
    {
        if ($categoryId > 0) {
            $category = AiworkCaseCategory::where('id', $categoryId)
                ->where('product_type', $productType)
                ->first();
            if (empty($category['id'])) {
                StatusCode::ERR('案例分类不属于当前产品');
            }
            return $categoryId;
        }
        if ($categoryName !== '') {
            if (mb_strlen($categoryName) > 30) {
                StatusCode::ERR('案例分类名称不能超过30个字符');
            }
            $category = AiworkCaseCategory::where('product_type', $productType)
                ->where('name', $categoryName)
                ->first();
            if (empty($category['id'])) {
                $category = new AiworkCaseCategory();
                $category->product_type = $productType;
                $category->name = mb_substr($categoryName, 0, 30);
                $category->sort = 0;
                $category->status = 0;
                $category->save();
            }
            return intval($category['id']);
        }
        StatusCode::ERR('请选择案例分类');
    }

    private function normalizeProduct(string $productType): string
    {
        if (!in_array($productType, self::CASE_PRODUCT_TYPES, true)) {
            StatusCode::ERR('该产品不支持案例');
        }
        return $productType;
    }

    private function productOptions(): array
    {
        $options = [];
        foreach (self::CASE_PRODUCT_TYPES as $productType) {
            $options[] = [
                'value' => $productType,
                'name' => self::PRODUCT_LABELS[$productType],
            ];
        }
        return $options;
    }

    private function mediaType(string $productType): string
    {
        if ($productType === VideoParams::PRODUCT_TYPE_IMAGE) {
            return 'image';
        }
        if ($productType === VideoParams::PRODUCT_TYPE_VIDEO) {
            return 'video';
        }
        return 'audio';
    }

    private function defaultRatio(string $productType): string
    {
        return match ($productType) {
            VideoParams::PRODUCT_TYPE_IMAGE => '4 / 3',
            VideoParams::PRODUCT_TYPE_VIDEO => '16 / 9',
            default => '1 / 1',
        };
    }

    private function cleanUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '//') || preg_match('/[\r\n]/', $url)) {
            StatusCode::ERR('媒体地址格式不正确');
        }
        if (str_starts_with($url, '/') || str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }
        StatusCode::ERR('媒体地址格式不正确');
    }

    private function cleanPath(string $path): string
    {
        $path = trim($path);
        if ($path !== '' && str_contains($path, '..')) {
            StatusCode::ERR('媒体路径格式不正确');
        }
        return $path;
    }

    private function decodeObject(array|string|null $payload): array
    {
        if (is_array($payload)) {
            return $payload;
        }
        $data = json_decode((string)$payload, true);
        if (!is_array($data) || $data === []) {
            StatusCode::ERR('数据格式不正确');
        }
        return $data;
    }

    private function decodeList(array|string $payload): array
    {
        if (is_array($payload)) {
            return array_values($payload);
        }
        $data = json_decode($payload, true);
        if (!is_array($data)) {
            StatusCode::ERR('数据格式不正确');
        }
        return array_values($data);
    }
}
