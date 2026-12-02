<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Model\Aivideo\AiworkTask;
use App\Model\Aivideo\Modal;
use App\Model\Aivideo\ModalVersion;
use App\Model\Aivideo\AiworkProject;
use App\Model\Aivideo\AiworkProjectAgentLog;
use App\Model\Aivideo\Workspace;
use Hyperf\DbConnection\Db;

use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;

/**
 * AI 视频工作空间
 */
class WorkspaceServer
{
    public const STATUS_ENABLED = 0;

    public const STATUS_DISABLED = 1;

    /**
     * 列表
     *
     * @param array $data [name, modal_id, status, pagenum, pagesize]
     */
    public function list(int|string $uniacid, array $data): array
    {
        $query = Workspace::where('uniacid', $uniacid);

        $name = trim((string) ($data['name'] ?? ''));
        if ($name !== '') {
            $query->where('name', 'like', '%' . $name . '%');
        }

        $modalId = intval($data['modal_id'] ?? 0);
        if ($modalId > 0) {
            $query->where('modal_id', $modalId);
        }

        if (isset($data['status']) && $data['status'] !== '') {
            $status = intval($data['status']);
            if (in_array($status, [self::STATUS_ENABLED, self::STATUS_DISABLED], true)) {
                $query->where('status', $status);
            }
        }

        $pagenum = max(1, intval($data['pagenum'] ?? 1));
        $pagesize = min(100, max(1, intval($data['pagesize'] ?? 10)));
        $result = $query
            ->orderBy('is_default', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($pagesize, ['*'], 'page', $pagenum)
            ->toArray();

        $items = $result['data'] ?? [];
        $stats = $this->taskStats(
            $uniacid,
            array_map(
                static fn (array $item): int => intval($item['id'] ?? 0),
                $items
            )
        );

        return [
            'list' => array_map(
                fn (array $item): array => $this->structItem(
                    $item,
                    $stats[intval($item['id'] ?? 0)] ?? []
                ),
                $items
            ),
            'total' => $result['total'] ?? 0,
        ];
    }

    /**
     * 详情
     */
    public function get(int|string $uniacid, int|string $id): array
    {
        $info = Workspace::where('uniacid', $uniacid)->where('id', $id)->first();
        if (empty($info['id'])) {
            StatusCode::ERR('工作空间不存在');
        }

        $item = $info->toArray();
        $stats = $this->taskStats($uniacid, [intval($item['id'])]);
        return $this->structItem($item, $stats[intval($item['id'])] ?? []);
    }

    /**
     * 新增或编辑
     *
     * @param string|array $jsondata [id, name, description, modal_id, ratio, duration, resolution, status, is_default]
     */
    public function save(int|string $uniacid, string|array $jsondata): array
    {
        $data = $this->decodeData($jsondata);
        $id = intval($data['id'] ?? 0);
        $name = trim((string) ($data['name'] ?? ''));
        $desc = trim((string) ($data['desc'] ?? $data['desc'] ?? ''));

        $modalId = !empty($data['modal']) && is_array($data['modal']) ? $data['modal'][0] : '';
        $versionId = !empty($data['modal']) && is_array($data['modal']) ? $data['modal'][1] : '';

        $ratio = trim((string) ($data['ratio'] ?? ''));
        $duration = intval($data['duration'] ?? 0);
        $resolution = trim((string) ($data['resolution'] ?? ''));
        $status = $this->toStatus($data['status'] ?? self::STATUS_ENABLED);
        $isDefault = !empty($data['is_default']) ? 1 : 0;
        $voice = $data['voice'] ?? '';
        $format = $data['format'] ?? '';

        if ($name === '') {
            StatusCode::ERR('工作空间名称不能为空');
        }
        if (mb_strlen($name) > 100) {
            StatusCode::ERR('工作空间名称不能超过100个字符');
        }
        if ($modalId <= 0) {
            StatusCode::ERR('请选择模型');
        }
        if ($ratio === '') {
            StatusCode::ERR('请选择视频比例');
        }
        if ($duration <= 0) {
            StatusCode::ERR('视频时长必须大于0');
        }
        if ($resolution === '') {
            StatusCode::ERR('请选择视频分辨率');
        }
        if ($status === self::STATUS_DISABLED && $isDefault === 1) {
            StatusCode::ERR('停用的工作空间不能设为默认');
        }

        $modal = Modal::where('id', $modalId)
            ->whereIn('uniacid', [0, intval($uniacid)])
            ->first();
        if (empty($modal['id'])) {
            StatusCode::ERR('模型不存在或无权使用');
        }

        return Db::transaction(function () use (
            $uniacid,
            $id,
            $name,
            $desc,
            $modalId,
            $versionId,
            $ratio,
            $duration,
            $resolution,
            $status,
            $isDefault,
            $voice,
            $format
        ): array {
            $duplicate = Workspace::where('uniacid', $uniacid)->where('name', $name);
            if ($id > 0) {
                $duplicate->where('id', '<>', $id);
            }
            if (!empty($duplicate->first()['id'])) {
                StatusCode::ERR('工作空间名称已存在');
            }

            $indata = [
                'name' => $name,
                'desc' => $desc,
                'modal_id' => $modalId,
                'version_id' => $versionId,
                'ratio' => $ratio,
                'duration' => $duration,
                'resolution' => $resolution,
                'voice' => $voice,
                'status' => $status,
                'is_default' => $isDefault,
                'format' => $format,
            ];

            if ($id > 0) {
                $info = Workspace::where('uniacid', $uniacid)->where('id', $id)->first();
                if (empty($info['id'])) {
                    StatusCode::ERR('工作空间不存在');
                }
                Workspace::where('uniacid', $uniacid)->where('id', $id)->update($indata);
            } else {
                $indata['uniacid'] = intval($uniacid);
                if (
                    $status === self::STATUS_ENABLED
                    && !Workspace::where('uniacid', $uniacid)->exists()
                ) {
                    $indata['is_default'] = 1;
                }
                $id = Workspace::insertGetId($indata);
                $isDefault = intval($indata['is_default']);
            }

            if ($isDefault === 1) {
                Workspace::where('uniacid', $uniacid)
                    ->where('id', '<>', $id)
                    ->update(['is_default' => 0]);
            } else {
                $this->ensureDefault($uniacid);
            }

            return ['id' => $id];
        });
    }

    /**
     * 删除单个工作空间
     */
    public function delete(int|string $uniacid, int|string $id): array
    {
        return $this->deal($uniacid, 'delete', json_encode([intval($id)], JSON_UNESCAPED_UNICODE));
    }

    /**
     * 批量处理
     *
     * @param string $type delete删除 up启用 down停用 default设为默认
     * @param string|array $datalist 工作空间 ID 数组
     */
    public function deal(int|string $uniacid, string $type, string|array $datalist): array
    {
        $data = is_array($datalist) ? $datalist : json_decode($datalist, true);
        if (!is_array($data)) {
            StatusCode::ERR('数据格式不正确');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $data))));
        if ($ids === []) {
            StatusCode::ERR('请选择工作空间');
        }

        $rows = Workspace::where('uniacid', $uniacid)->whereIn('id', $ids)->get()->toArray();
        if ($rows === []) {
            StatusCode::ERR('工作空间不存在');
        }

        if ($type === 'default') {
            if (count($ids) !== 1) {
                StatusCode::ERR('只能设置一个默认工作空间');
            }
            $this->switchDefault($uniacid, $ids[0]);
            return ['count' => 1];
        }

        if (!in_array($type, ['delete', 'up', 'down'], true)) {
            StatusCode::ERR('处理类型不正确');
        }

        Db::transaction(function () use ($uniacid, $type, $ids): void {
            if ($type === 'delete') {
                Workspace::where('uniacid', $uniacid)->whereIn('id', $ids)->delete();
            } elseif ($type === 'up') {
                Workspace::where('uniacid', $uniacid)->whereIn('id', $ids)
                    ->update(['status' => self::STATUS_ENABLED]);
            } else {
                Workspace::where('uniacid', $uniacid)->whereIn('id', $ids)
                    ->update([
                        'status' => self::STATUS_DISABLED,
                        'is_default' => 0,
                    ]);
            }

            $this->ensureDefault($uniacid);
        });

        return ['count' => count($rows)];
    }

    /**
     * 设置默认工作空间
     */
    public function switchDefault(int|string $uniacid, int|string $id): void
    {
        $info = Workspace::where('uniacid', $uniacid)->where('id', $id)->first();
        if (empty($info['id'])) {
            StatusCode::ERR('工作空间不存在');
        }
        if (intval($info['status']) === self::STATUS_DISABLED) {
            StatusCode::ERR('停用的工作空间不能设为默认');
        }

        Db::transaction(function () use ($uniacid, $id): void {
            Workspace::where('uniacid', $uniacid)
                ->where('id', '<>', $id)
                ->update(['is_default' => 0]);
            Workspace::where('uniacid', $uniacid)
                ->where('id', $id)
                ->update(['is_default' => 1]);
        });
    }

    protected function ensureDefault(int|string $uniacid): void
    {
        if (Workspace::where('uniacid', $uniacid)->where('is_default', 1)->exists()) {
            return;
        }

        $candidate = Workspace::where('uniacid', $uniacid)
            ->where('status', self::STATUS_ENABLED)
            ->orderBy('id', 'desc')
            ->first();
        if (!empty($candidate['id'])) {
            Workspace::where('id', $candidate['id'])->update([
                'is_default' => 1,
            ]);
        }
    }

    protected function taskStats(int|string $uniacid, array $workspaceIds): array
    {
        $workspaceIds = array_values(array_unique(array_filter(array_map(
            'intval',
            $workspaceIds
        ))));
        if ($workspaceIds === []) {
            return [];
        }

        $rows = AiworkTask::where('uniacid', intval($uniacid))
            ->whereIn('workspace_id', $workspaceIds)
            ->where('unset', 0)
            ->selectRaw(
                'workspace_id,
                COUNT(*) AS task_count,
                SUM(CASE WHEN product_id = ? THEN 1 ELSE 0 END) AS image_count,
                SUM(CASE WHEN product_id = ? THEN 1 ELSE 0 END) AS video_count,
                SUM(CASE WHEN product_id = ? THEN 1 ELSE 0 END) AS speech_count,
                COALESCE(SUM(consume_money), 0) AS total_cost',
                [
                    VideoParams::PRODUCT_TYPE_IMAGE,
                    VideoParams::PRODUCT_TYPE_VIDEO,
                    VideoParams::PRODUCT_TYPE_SPEECH,
                ]
            )
            ->groupBy('workspace_id')
            ->get()
            ->toArray();

        $stats = [];
        foreach ($workspaceIds as $workspaceId) {
            $stats[$workspaceId] = [
                'task_count' => 0,
                'image_count' => 0,
                'video_count' => 0,
                'speech_count' => 0,
                'total_cost' => 0.0,
            ];
        }
        foreach ($rows as $row) {
            $workspaceId = intval($row['workspace_id'] ?? 0);
            if ($workspaceId <= 0) {
                continue;
            }
            $stats[$workspaceId] = [
                'task_count' => intval($row['task_count'] ?? 0),
                'image_count' => intval($row['image_count'] ?? 0),
                'video_count' => intval($row['video_count'] ?? 0),
                'speech_count' => intval($row['speech_count'] ?? 0),
                'total_cost' => round((float) ($row['total_cost'] ?? 0), 6),
            ];
        }

        $projects = AiworkProject::where('uniacid', intval($uniacid))
            ->whereIn('workspace_id', $workspaceIds)
            ->get(['id', 'workspace_id'])
            ->toArray();
        $workspaceByProject = [];
        foreach ($projects as $project) {
            $projectId = intval($project['id'] ?? 0);
            if ($projectId > 0) {
                $workspaceByProject[$projectId] = intval($project['workspace_id'] ?? 0);
            }
        }
        if ($workspaceByProject !== []) {
            $projectCosts = AiworkProjectAgentLog::where(
                'uniacid',
                intval($uniacid)
            )
                ->whereIn('project_id', array_keys($workspaceByProject))
                ->selectRaw(
                    'project_id, COALESCE(SUM(consume_money), 0) AS total_cost'
                )
                ->groupBy('project_id')
                ->get()
                ->toArray();
            foreach ($projectCosts as $cost) {
                $workspaceId = $workspaceByProject[intval($cost['project_id'] ?? 0)] ?? 0;
                if ($workspaceId > 0) {
                    $stats[$workspaceId]['total_cost'] += (float) (
                        $cost['total_cost'] ?? 0
                    );
                }
            }
        }
        foreach ($stats as &$stat) {
            $stat['total_cost'] = round($stat['total_cost'], 6);
        }
        unset($stat);
        return $stats;
    }

    protected function structItem(array $item, array $stats = []): array
    {
        $item['modal'] = [$item['modal_id'] ?? '', $item['version_id'] ?? ''];

        $modal_name = '';
        if(!empty($item['modal_id'])) {
            $modal = Modal::where('id', $item['modal_id'])->first();
            if(!empty($modal['id'])) {
                $modal_name = $modal['name'];
            }
            $version = ModalVersion::where('id', $item['version_id'])->first();
            if(!empty($version['id'])) {
                $modal_name .= ' ' . $version['name'];
            }
        }

        $item['modal_name'] = $modal_name;
        $item['statusstr'] = intval($item['status'] ?? 0) === self::STATUS_DISABLED ? '已归档' : '使用中';
        $item['task_count'] = intval($stats['task_count'] ?? 0);
        $item['image_count'] = intval($stats['image_count'] ?? 0);
        $item['video_count'] = intval($stats['video_count'] ?? 0);
        $item['speech_count'] = intval($stats['speech_count'] ?? 0);
        $item['total_cost'] = round((float) ($stats['total_cost'] ?? 0), 6);
        return $item;
    }

    protected function decodeData(string|array $jsondata): array
    {
        $data = is_array($jsondata) ? $jsondata : json_decode($jsondata, true);
        if (!is_array($data) || $data === []) {
            StatusCode::ERR('数据格式不正确');
        }
        return $data;
    }

    protected function toFlag(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true) ? 1 : 0;
        }
        return intval((bool) $value);
    }

    protected function toStatus(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? self::STATUS_DISABLED : self::STATUS_ENABLED;
        }
        if (is_string($value)) {
            $value = strtolower(trim($value));
            if (in_array($value, ['1', 'true', 'disabled', 'off', 'inactive'], true)) {
                return self::STATUS_DISABLED;
            }
            return self::STATUS_ENABLED;
        }
        return intval($value) === self::STATUS_DISABLED
            ? self::STATUS_DISABLED
            : self::STATUS_ENABLED;
    }
}
