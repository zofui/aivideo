<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Common\Util;
use App\Model\Admin\Admin;
use App\Model\Aivideo\AiworkVoice;
use App\Model\Aivideo\AiworkVoiceFavorite;
use App\Model\Aivideo\AiworkVoiceCategory;
use App\Model\Site\App;
use Hyperf\DbConnection\Db;
use Hyperf\Di\Annotation\Inject;

use App\Server\Aivideo\VoiceData;

/**
 * 站点音色模板与客户端上传音色。
 */
class VoiceServer
{
    public const SOURCE_TEMPLATE = 'template';
    public const SOURCE_USER = 'user';

    private const SOURCE_TYPES = [
        self::SOURCE_TEMPLATE,
        self::SOURCE_USER,
    ];

    private const SOURCE_TYPE_LABELS = [
        self::SOURCE_TEMPLATE => '站点模板',
        self::SOURCE_USER => '用户上传',
    ];

    private const GENDER_LABELS = [
        'male' => '男性',
        'female' => '女性',
    ];

    private const AGE_GROUP_LABELS = [
        'child' => '童音',
        'teen' => '少年',
        'youth' => '青年',
        'middle' => '中年',
        'elder' => '老年',
    ];

    #[Inject()]
    protected Util $util;

    /**
     * 站点后台音色列表。
     */
    public function adminList(array $data): array
    {
        $sourceType = trim((string)($data['source_type'] ?? ''));
        if ($sourceType !== '' && !in_array($sourceType, self::SOURCE_TYPES, true)) {
            StatusCode::ERR('音色类型不正确');
        }

        $query = AiworkVoice::query();
        if ($sourceType !== '') {
            $query->where('source_type', $sourceType);
        }
        $categoryId = intval($data['category_id'] ?? 0);
        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }
        $gender = trim((string)($data['gender'] ?? ''));
        if ($gender !== '') {
            if (!isset(self::GENDER_LABELS[$gender])) {
                StatusCode::ERR('音色性别不正确');
            }
            $query->where('gender', $gender);
        }
        $ageGroup = trim((string)($data['age_group'] ?? ''));
        if ($ageGroup !== '') {
            if (!isset(self::AGE_GROUP_LABELS[$ageGroup])) {
                StatusCode::ERR('音色年龄类型不正确');
            }
            $query->where('age_group', $ageGroup);
        }
        $status = intval($data['status'] ?? 2);
        if (in_array($status, [0, 1], true)) {
            $query->where('status', $status);
        }

        $keyword = trim((string)($data['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('description', 'like', '%' . $keyword . '%')
                    ->orWhere('source_speaker', 'like', '%' . $keyword . '%')
                    ->orWhere('audio_url', 'like', '%' . $keyword . '%');
            });
        }

        $pagenum = max(1, intval($data['pagenum'] ?? 1));
        $pagesize = min(100, max(1, intval($data['pagesize'] ?? 20)));
        $result = $query
            ->orderByDesc('id')
            ->paginate($pagesize, ['*'], 'page', $pagenum)
            ->toArray();

        $rows = $result['data'] ?? [];
        $appIds = [];
        $adminIds = [];
        foreach ($rows as $row) {
            if (intval($row['uniacid'] ?? 0) > 0) {
                $appIds[] = intval($row['uniacid']);
            }
            if (intval($row['adminid'] ?? 0) > 0) {
                $adminIds[] = intval($row['adminid']);
            }
        }
        $appIds = array_values(array_unique($appIds));
        $adminIds = array_values(array_unique($adminIds));
        $appMap = $appIds === []
            ? []
            : App::whereIn('id', $appIds)->pluck('name', 'id')->toArray();
        $adminMap = $adminIds === []
            ? []
            : Admin::whereIn('id', $adminIds)->pluck('name', 'id')->toArray();
        $categoryRows = $this->categoryRows();
        $categoryMap = [];
        foreach ($categoryRows as $category) {
            $categoryMap[$category['id']] = $category['name'];
        }

        return [
            'list' => array_map(
                fn(array $row): array => $this->formatAdminItem(
                    $row,
                    $appMap,
                    $adminMap,
                    $categoryMap
                ),
                $rows
            ),
            'total' => intval($result['total'] ?? 0),
            'source_type_options' => $this->sourceTypeOptions(),
            'category_options' => $categoryRows,
            'gender_options' => $this->optionRows(self::GENDER_LABELS),
            'age_group_options' => $this->optionRows(self::AGE_GROUP_LABELS),
        ];
    }

    /**
     * 音色分类列表。
     */
    public function categoryList(): array
    {
        $rows = $this->categoryRows();
        return [
            'list' => $rows,
            'total' => count($rows),
        ];
    }

    /**
     * 新增或编辑音色分类。
     */
    public function saveCategory(array|string|null $payload): array
    {
        $data = $this->decodeObject($payload);
        $id = intval($data['id'] ?? 0);
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            StatusCode::ERR('请填写分类名称');
        }
        if (mb_strlen($name) > 40) {
            StatusCode::ERR('分类名称不能超过40个字符');
        }

        $existing = $id > 0 ? AiworkVoiceCategory::find($id) : null;
        if ($id > 0 && empty($existing['id'])) {
            StatusCode::ERR('音色分类不存在');
        }
        $duplicate = AiworkVoiceCategory::where('name', $name)
            ->when($id > 0, fn($builder) => $builder->where('id', '<>', $id))
            ->first();
        if (!empty($duplicate['id'])) {
            StatusCode::ERR('分类名称已存在');
        }

        $row = [
            'name' => $name,
            'description' => mb_substr(trim((string)($data['description'] ?? '')), 0, 255),
            'sort' => max(0, intval($data['sort'] ?? 0)),
            'status' => intval($data['status'] ?? 1) === 0 ? 0 : 1,
        ];
        if ($existing !== null) {
            AiworkVoiceCategory::where('id', $id)->update($row);
        } else {
            $category = new AiworkVoiceCategory();
            foreach ($row as $key => $value) {
                $category->{$key} = $value;
            }
            $category->save();
            $id = intval($category['id']);
        }

        return $this->categoryItem($id);
    }

    /**
     * 删除未被音色使用的分类。
     */
    public function deleteCategory(int|string $id): void
    {
        $categoryId = intval($id);
        if ($categoryId <= 0) {
            StatusCode::ERR('分类编号不正确');
        }
        $category = AiworkVoiceCategory::find($categoryId);
        if (empty($category['id'])) {
            StatusCode::ERR('音色分类不存在');
        }
        if (AiworkVoice::where('category_id', $categoryId)->count() > 0) {
            StatusCode::ERR('该分类下还有音色，请先移动或删除音色');
        }
        AiworkVoiceCategory::where('id', $categoryId)->delete();
    }


    /**
     * 导入音色分类。
     */
    public function categoryImport(): void
    {
        $sort = VoiceData::getSort();
        foreach ($sort as $item) {
            $indata = [
                'name' => $item['name'] ?? '',
                'description' => $item['description'] ?? '',
                'sort' => $item['sort'] ?? 0,
                'status' => $item['status'] ?? 1,
            ];
            $isset = AiworkVoiceCategory::where('name', $item['name'])->first();
            if (empty($isset['id'])) {
                AiworkVoiceCategory::insertGetId($indata);
            }
        }
    }


    public function import(int|string $adminid)
    {
        $voiceData = VoiceData::get();
        foreach ($voiceData as $voice) {
            $category_id = 0;
            $category_name = $voice['category_name'] ?? [];
            if(!empty($category_name[0])){
                $category = AiworkVoiceCategory::where('name', $category_name[0])->first();
                if(!empty($category['id'])){
                    $category_id = $category['id'];
                }
            }

            $indata = [
                'name' => $voice['name'] ?? '',
                'description' => $voice['description'] ?? '',
                'sort' => $voice['sort'] ?? 0,
                'status' => $voice['status'] ?? 1,
                'audio_url' => $voice['audio_url'] ?? '',
                'gender' => $voice['gender'] ?? 'male',
                'age_group' => $voice['age_group'] ?? 'teen',
                'source_speaker' => $voice['source_speaker'] ?? '',
                'category_id' => $category_id,
            ];
            
            $this->save(0, $adminid, $indata, true);
        }
        return [
            'count' => count($voiceData)
        ];
    }



    /**
     * 新增或编辑音色。新建的站点音色固定为模板。
     */
    public function save(string|int $uniacid,string|int $adminid,array|string|null $payload,$istemp=false): array
    {
        $data = $this->decodeObject($payload);
        $id = intval($data['id'] ?? 0);
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            StatusCode::ERR('请填写音色名称');
        }
        if (mb_strlen($name) > 40) {
            StatusCode::ERR('音色名称不能超过40个字符');
        }

        $description = mb_substr(trim((string)($data['description'] ?? '')), 0, 255);
        $gender = $this->normalizeGender((string)($data['gender'] ?? ''));
        $ageGroup = $this->normalizeAgeGroup((string)($data['age_group'] ?? ''));
        $categoryId = intval($data['category_id'] ?? 0);
        if ($categoryId > 0 && empty(AiworkVoiceCategory::find($categoryId)['id'])) {
            StatusCode::ERR('音色分类不存在');
        }
        $sourceSpeaker = trim((string)($data['source_speaker'] ?? ''));
        $audioPath = $this->cleanPath((string)($data['audio_path'] ?? ''));
        $audioUrl = $this->cleanUrl((string)($data['audio_url'] ?? ''));
        if (mb_strlen($sourceSpeaker) > 128) {
            StatusCode::ERR('基础音色ID不能超过128个字符');
        }
        if ($sourceSpeaker === '' && $audioPath === '' && $audioUrl === '') {
            StatusCode::ERR('请填写基础音色ID或上传试听音频');
        }

        $existing = $id > 0 ? AiworkVoice::find($id) : null;
        if ($id > 0 && empty($existing['id'])) {
            StatusCode::ERR('音色不存在');
        }
        $sourceType = $istemp ? self::SOURCE_TEMPLATE : self::SOURCE_USER;

        if(!empty($sourceSpeaker)){
            $duplicate = AiworkVoice::where('uniacid', $uniacid)
            ->where('source_speaker', $sourceSpeaker)
            ->when($id > 0, fn($builder) => $builder->where('id', '<>', $id))
            ->first();
            if (!empty($duplicate['id'])) {
                return $this->adminItem($duplicate['id']);
            }
        }

        $row = [
            'category_id' => $categoryId,
            'gender' => $gender,
            'age_group' => $ageGroup,
            'name' => $name,
            'description' => $description,
            'source_speaker' => $sourceSpeaker,
            'audio_path' => $audioPath,
            'audio_url' => $audioUrl,
            'sort' => max(0, intval($data['sort'] ?? 0)),
            'status' => intval($data['status'] ?? 1) === 0 ? 0 : 1,
        ];

        if ($existing !== null) {
            AiworkVoice::where('id', $id)->update($row);
        } else {
            $row['uniacid'] = $uniacid;
            $row['adminid'] = $adminid;
            $row['source_type'] = $sourceType;
            $id = AiworkVoice::insertGetId($row);
        }
        return $this->adminItem($id);
    }


    /**
     * 批量删除、启用或停用。
     */
    public function deal(array|string $payload, string $action): array
    {
        $ids = array_values(array_filter(
            array_map('intval', $this->decodeList($payload)),
            fn(int $id): bool => $id > 0
        ));
        if ($ids === []) {
            StatusCode::ERR('请选择音色');
        }
        if (!in_array($action, ['delete', 'up', 'down'], true)) {
            StatusCode::ERR('处理类型不正确');
        }

        $query = AiworkVoice::whereIn('id', $ids);
        if ($query->count() === 0) {
            StatusCode::ERR('音色不存在');
        }
        if ($action === 'delete') {
            $count = $query->delete();
            AiworkVoiceFavorite::whereIn('voice_id', $ids)->delete();
        } else {
            $count = $query->update(['status' => $action === 'up' ? 1 : 0]);
        }
        return ['count' => intval($count)];
    }

    /**
     * 反转全部音色的排序序号。
     */
    public function reverseSort(): array
    {
        $rows = AiworkVoice::query()
            ->orderByDesc('sort')
            ->orderByDesc('id')
            ->get(['id', 'sort'])
            ->toArray();
        if (count($rows) < 2) {
            return ['count' => count($rows)];
        }

        $sortValues = array_reverse(array_map(
            fn(array $row): int => intval($row['sort'] ?? 0),
            $rows
        ));

        Db::transaction(function () use ($rows, $sortValues): void {
            foreach ($rows as $index => $row) {
                AiworkVoice::where('id', intval($row['id']))
                    ->update(['sort' => $sortValues[$index]]);
            }
        });

        return ['count' => count($rows)];
    }

    /**
     * 当前客户端管理员可用的音色：站点模板 + 本人上传。
     */
    public function availableVoices(int|string $uniacid): array
    {
        
        $rows = AiworkVoice::where('status', 1)
            ->where(function ($builder) use ($uniacid): void {
                $builder->where(function ($template) {
                    $template->where('source_type', self::SOURCE_TEMPLATE)
                        ->where('uniacid', 0)
                        ->where('adminid', 0);
                })->orWhere(function ($user) use ($uniacid) {
                    $user->where('source_type', self::SOURCE_USER)
                        ->where('uniacid', intval($uniacid));
                });
            })
            ->orderBy('source_type')
            ->orderByDesc('sort')
            ->orderByDesc('id')
            ->get()
            ->toArray();

        return array_map(
            fn(array $row): array => $this->formatAvailableVoice($row),
            $rows
        );
    }

    /**
     * 客户端音色模板列表。
     */
    public function templateVoices(
        array $data,
        int|string $uniacid,
        int|string $adminid
    ): array
    {
        $query = AiworkVoice::where('status', 1)
            ->where('source_type', self::SOURCE_TEMPLATE)
            ->where('uniacid', 0);
        $favoriteIds = AiworkVoiceFavorite::where('uniacid', intval($uniacid))
            ->pluck('voice_id')
            ->toArray();
        $favoriteSet = array_fill_keys(array_map('intval', $favoriteIds), true);
        if (!empty($data['favorite'])) {
            $query->whereIn('id', $favoriteSet === [] ? [0] : array_keys($favoriteSet));
        }

        $categoryId = intval($data['category_id'] ?? 0);
        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }
        $gender = trim((string)($data['gender'] ?? ''));
        if ($gender !== '') {
            if (!isset(self::GENDER_LABELS[$gender])) {
                StatusCode::ERR('音色性别不正确');
            }
            $query->where('gender', $gender);
        }
        $ageGroup = trim((string)($data['age_group'] ?? ''));
        if ($ageGroup !== '') {
            if (!isset(self::AGE_GROUP_LABELS[$ageGroup])) {
                StatusCode::ERR('音色年龄类型不正确');
            }
            $query->where('age_group', $ageGroup);
        }
        $keyword = trim((string)($data['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('description', 'like', '%' . $keyword . '%')
                    ->orWhere('source_speaker', 'like', '%' . $keyword . '%');
            });
        }

        $pagenum = max(1, intval($data['pagenum'] ?? 1));
        $pagesize = min(60, max(1, intval($data['pagesize'] ?? 12)));
        $result = $query
            ->orderByDesc('sort')
            ->orderByDesc('id')
            ->paginate($pagesize, ['*'], 'page', $pagenum)
            ->toArray();
        $templateCategoryIds = array_values(array_unique(array_map(
            'intval',
            AiworkVoice::where('status', 1)
                ->where('source_type', self::SOURCE_TEMPLATE)
                ->where('uniacid', 0)
                ->where('category_id', '>', 0)
                ->pluck('category_id')
                ->toArray()
        )));
        $categoryRows = array_values(array_filter(
            $this->categoryRows(),
            fn(array $category): bool => intval($category['status'] ?? 0) === 1
                && in_array(intval($category['id'] ?? 0), $templateCategoryIds, true)
        ));
        $categoryMap = [];
        foreach ($categoryRows as $category) {
            $categoryMap[$category['id']] = $category['name'];
        }

        return [
            'list' => array_map(
                function (array $row) use ($categoryMap, $favoriteSet): array {
                    $item = $this->formatAvailableVoice($row, $categoryMap);
                    $item['is_favorite'] = !empty($favoriteSet[intval($row['id'] ?? 0)]);
                    return $item;
                },
                $result['data'] ?? []
            ),
            'total' => intval($result['total'] ?? 0),
            'category_options' => array_map(
                fn(array $category): array => [
                    'id' => $category['id'],
                    'name' => $category['name'],
                ],
                $categoryRows
            ),
            'gender_options' => $this->optionRows(self::GENDER_LABELS),
            'age_group_options' => $this->optionRows(self::AGE_GROUP_LABELS),
        ];
    }

    /**
     * 收藏或取消收藏音色。
     */
    public function toggleFavorite(
        int|string $uniacid,
        int|string $adminid,
        int|string $voiceId
    ): array {
        $voiceId = intval($voiceId);
        $voice = AiworkVoice::where('id', $voiceId)
            ->where('status', 1)
            ->where('source_type', self::SOURCE_TEMPLATE)
            ->where('uniacid', 0)
            ->first();
        if (empty($voice['id'])) {
            StatusCode::ERR('音色不存在或已停用');
        }

        $favorite = AiworkVoiceFavorite::where('uniacid', intval($uniacid))
            ->where('adminid', intval($adminid))
            ->where('voice_id', $voiceId)
            ->first();
        if (!empty($favorite['id'])) {
            $favorite->delete();
            $isFavorite = false;
        } else {
            AiworkVoiceFavorite::insert([
                'uniacid' => intval($uniacid),
                'adminid' => intval($adminid),
                'voice_id' => $voiceId,
            ]);
            $isFavorite = true;
        }

        return [
            'voice_id' => $voiceId,
            'is_favorite' => $isFavorite,
        ];
    }

    /**
     * 客户端管理员新增本人录音音色。
     */
    public function createUserVoice(
        int|string $uniacid,
        int|string $adminid,
        array $data
    ): array {
        if (intval($adminid) <= 0) {
            StatusCode::ERR('管理员信息不正确');
        }
        $name = trim((string)($data['name'] ?? ''));
        $description = mb_substr(trim((string)($data['description'] ?? '')), 0, 255);
        $gender = $this->normalizeGender((string)($data['gender'] ?? ''));
        $ageGroup = $this->normalizeAgeGroup((string)($data['age_group'] ?? ''));
        $sourceSpeaker = trim((string)($data['source_speaker'] ?? $data['speaker'] ?? ''));
        $audioPath = $this->cleanPath((string)($data['audio_path'] ?? ''));
        $audioUrl = $this->cleanUrl((string)($data['audio_url'] ?? ''));
        if ($name === '') {
            StatusCode::ERR('请填写音色名称');
        }
        if (mb_strlen($name) > 40) {
            StatusCode::ERR('音色名称不能超过40个字符');
        }
        if (mb_strlen($sourceSpeaker) > 128) {
            StatusCode::ERR('基础音色ID不能超过128个字符');
        }
        if ($sourceSpeaker === '' && $audioPath === '' && $audioUrl === '') {
            StatusCode::ERR('请录制或上传音色音频');
        }

        $exists = AiworkVoice::where('uniacid', intval($uniacid))
            ->where('adminid', intval($adminid))
            ->where('name', $name)
            ->first();
        if (!empty($exists['id'])) {
            StatusCode::ERR('音色名称已存在');
        }

        $voice = new AiworkVoice();
        $voice->uniacid = intval($uniacid);
        $voice->adminid = intval($adminid);
        $voice->source_type = self::SOURCE_USER;
        $voice->category_id = 0;
        $voice->gender = $gender;
        $voice->age_group = $ageGroup;
        $voice->name = $name;
        $voice->description = $description;
        $voice->source_speaker = $sourceSpeaker;
        $voice->audio_path = $audioPath;
        $voice->audio_url = $audioUrl;
        $voice->sort = 0;
        $voice->status = 1;
        $voice->save();

        return $this->formatAvailableVoice($voice->toArray());
    }

    /**
     * 根据音色值或基础音色ID查找可试听的音色记录。
     */
    public function resolvePreviewVoice(
        int|string $uniacid,
        int|string $adminid,
        string $speaker
    ): array {
        $speaker = trim($speaker);
        if ($speaker === '' || intval($adminid) <= 0) {
            return [];
        }
        $query = AiworkVoice::where('status', 1)
            ->where(function ($builder) use ($uniacid, $adminid): void {
                $builder->where(function ($template) {
                    $template->where('source_type', self::SOURCE_TEMPLATE)
                        ->where('uniacid', 0)
                        ->where('adminid', 0);
                })->orWhere(function ($user) use ($uniacid, $adminid) {
                    $user->where('source_type', self::SOURCE_USER)
                        ->where('uniacid', intval($uniacid))
                        ->where('adminid', intval($adminid));
                });
            });

        if (preg_match('/^custom-(\d+)$/', $speaker, $matches)) {
            $row = $query->where('id', intval($matches[1]))->first();
            return empty($row['id']) ? [] : $this->formatAvailableVoice($row->toArray());
        }

        $rows = $query->where('source_speaker', $speaker)->get()->toArray();
        foreach ($rows as $row) {
            $item = $this->formatAvailableVoice($row);
            if ($item['preview_url'] !== '') {
                return $item;
            }
        }
        return $rows === [] ? [] : $this->formatAvailableVoice($rows[0]);
    }

    private function adminItem(int|string $id): array
    {
        $row = AiworkVoice::find($id);
        if (empty($row['id'])) {
            StatusCode::ERR('音色不存在');
        }
        $data = $row->toArray();
        $uniacid = intval($data['uniacid'] ?? 0);
        $adminid = intval($data['adminid'] ?? 0);
        $appMap = $uniacid > 0
            ? App::where('id', $uniacid)->pluck('name', 'id')->toArray()
            : [];
        $adminMap = $adminid > 0
            ? Admin::where('id', $adminid)->pluck('name', 'id')->toArray()
            : [];
        $categoryId = intval($data['category_id'] ?? 0);
        $categoryMap = $categoryId > 0
            ? AiworkVoiceCategory::where('id', $categoryId)->pluck('name', 'id')->toArray()
            : [];
        return $this->formatAdminItem($data, $appMap, $adminMap, $categoryMap);
    }

    private function formatAdminItem(
        array $row,
        array $appMap,
        array $adminMap,
        array $categoryMap
    ): array
    {
        $uniacid = intval($row['uniacid'] ?? 0);
        $adminid = intval($row['adminid'] ?? 0);
        $categoryId = intval($row['category_id'] ?? 0);
        $sourceType = $this->normalizeSourceType((string)($row['source_type'] ?? self::SOURCE_USER));
        $gender = (string)($row['gender'] ?? '');
        $ageGroup = (string)($row['age_group'] ?? '');
        return [
            'id' => intval($row['id'] ?? 0),
            'source_type' => $sourceType,
            'source_type_label' => self::SOURCE_TYPE_LABELS[$sourceType],
            'category_id' => $categoryId,
            'category_name' => $categoryId > 0
                ? (string)($categoryMap[$categoryId] ?? ('分类 #' . $categoryId))
                : '未分类',
            'gender' => $gender,
            'gender_label' => self::GENDER_LABELS[$gender] ?? '未设置',
            'age_group' => $ageGroup,
            'age_group_label' => self::AGE_GROUP_LABELS[$ageGroup] ?? '未设置',
            'name' => (string)($row['name'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'source_speaker' => (string)($row['source_speaker'] ?? ''),
            'audio_path' => (string)($row['audio_path'] ?? ''),
            'audio_url' => $this->resolveAudioUrl($row),
            'uniacid' => $uniacid,
            'app_name' => $uniacid > 0
                ? (string)($appMap[$uniacid] ?? ('应用 #' . $uniacid))
                : '站点全局',
            'adminid' => $adminid,
            'uploader_name' => $adminid > 0
                ? (string)($adminMap[$adminid] ?? ('管理员 #' . $adminid))
                : '站点管理员',
            'sort' => intval($row['sort'] ?? 0),
            'status' => intval($row['status'] ?? 0),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    private function formatAvailableVoice(array $row, array $categoryMap = []): array
    {
        $sourceSpeaker = trim((string)($row['source_speaker'] ?? ''));
        $id = intval($row['id'] ?? 0);
        $sourceType = $this->normalizeSourceType((string)($row['source_type'] ?? self::SOURCE_USER));
        $gender = (string)($row['gender'] ?? '');
        $ageGroup = (string)($row['age_group'] ?? '');
        $categoryId = intval($row['category_id'] ?? 0);
        return [
            'id' => $id,
            'value' => ($sourceType === self::SOURCE_TEMPLATE ? 'voice-' : 'custom-') . $id,
            'source_value' => $sourceSpeaker,
            'name' => (string)($row['name'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'custom' => $sourceType === self::SOURCE_USER,
            'voice_type' => $sourceType,
            'voice_type_label' => self::SOURCE_TYPE_LABELS[$sourceType],
            'category_id' => $categoryId,
            'category_name' => $categoryId > 0 ? (string)($categoryMap[$categoryId] ?? '') : '',
            'gender' => $gender,
            'gender_label' => self::GENDER_LABELS[$gender] ?? '',
            'age_group' => $ageGroup,
            'age_group_label' => self::AGE_GROUP_LABELS[$ageGroup] ?? '',
            'preview_url' => $this->resolveAudioUrl($row),
        ];
    }

    private function resolveAudioUrl(array $row): string
    {
        $audioUrl = trim((string)($row['audio_url'] ?? ''));
        if ($audioUrl !== '') {
            return $audioUrl;
        }
        $audioPath = trim((string)($row['audio_path'] ?? ''));
        if ($audioPath === '') {
            return '';
        }
        return $this->util->tomedia(intval($row['uniacid'] ?? 0), $audioPath);
    }

    private function categoryRows(): array
    {
        $rows = AiworkVoiceCategory::orderByDesc('sort')
            ->orderBy('id')
            ->get()
            ->toArray();
        $categoryIds = array_map(
            'intval',
            AiworkVoice::where('category_id', '>', 0)->pluck('category_id')->toArray()
        );
        $counts = array_count_values($categoryIds);
        return array_map(
            fn(array $row): array => $this->formatCategory(
                $row,
                intval($counts[intval($row['id'] ?? 0)] ?? 0)
            ),
            $rows
        );
    }

    private function categoryItem(int|string $id): array
    {
        $row = AiworkVoiceCategory::find($id);
        if (empty($row['id'])) {
            StatusCode::ERR('音色分类不存在');
        }
        return $this->formatCategory(
            $row->toArray(),
            AiworkVoice::where('category_id', intval($row['id']))->count()
        );
    }

    private function formatCategory(array $row, int $voiceCount): array
    {
        return [
            'id' => intval($row['id'] ?? 0),
            'name' => (string)($row['name'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'sort' => intval($row['sort'] ?? 0),
            'status' => intval($row['status'] ?? 0),
            'voice_count' => $voiceCount,
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    private function sourceTypeOptions(): array
    {
        $options = [];
        foreach (self::SOURCE_TYPES as $sourceType) {
            $options[] = [
                'value' => $sourceType,
                'name' => self::SOURCE_TYPE_LABELS[$sourceType],
            ];
        }
        return $options;
    }

    private function optionRows(array $labels): array
    {
        $options = [];
        foreach ($labels as $value => $name) {
            $options[] = [
                'value' => $value,
                'name' => $name,
            ];
        }
        return $options;
    }

    private function normalizeGender(string $gender): string
    {
        $gender = trim($gender);
        if (!isset(self::GENDER_LABELS[$gender])) {
            var_dump($gender);
            StatusCode::ERR('请选择音色性别');
        }
        return $gender;
    }

    private function normalizeAgeGroup(string $ageGroup): string
    {
        $ageGroup = trim($ageGroup);
        if (!isset(self::AGE_GROUP_LABELS[$ageGroup])) {
            StatusCode::ERR('请选择音色年龄类型');
        }
        return $ageGroup;
    }

    private function normalizeSourceType(string $sourceType): string
    {
        return in_array($sourceType, self::SOURCE_TYPES, true)
            ? $sourceType
            : self::SOURCE_USER;
    }

    private function cleanUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '//') || preg_match('/[\r\n]/', $url)) {
            StatusCode::ERR('音频地址格式不正确');
        }
        if (
            str_starts_with($url, '/')
            || str_starts_with($url, 'http://')
            || str_starts_with($url, 'https://')
        ) {
            return $url;
        }
        StatusCode::ERR('音频地址格式不正确');
    }

    private function cleanPath(string $path): string
    {
        $path = trim($path);
        if ($path !== '' && str_contains($path, '..')) {
            StatusCode::ERR('音频路径格式不正确');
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
