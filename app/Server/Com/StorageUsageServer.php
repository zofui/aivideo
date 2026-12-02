<?php

declare(strict_types=1);

namespace App\Server\Com;

use App\Common\Edition;
use App\Common\StatusCode;
use App\Model\Aivideo\AiworkAsset;
use App\Model\File\File;
use App\Model\File\Filesize;
use App\Server\Aivideo\VideoParams;
use App\Server\Settings\SettingServer;
use Hyperf\DbConnection\Db;

/**
 * 应用存储用量统计。
 *
 */
class StorageUsageServer
{
    private const KB = 1024;

    private const MB = 1048576;

    public function addFileUsage(int $uniacid, int $usetype, int $sizeKb): void
    {
        $this->addUsage($uniacid, $usetype, max(0, $sizeKb));
    }

    public function removeFileUsage(int $uniacid, int $usetype, int $sizeKb): void
    {
        if ($uniacid <= 0 || $sizeKb <= 0) {
            return;
        }

        $column = $this->usageColumn($usetype);
        Db::transaction(function () use ($uniacid, $column, $sizeKb): void {
            $row = Filesize::where('uniacid', $uniacid)->lockForUpdate()->first();
            if (empty($row['id'])) {
                return;
            }

            $current = max(0, (int) ($row[$column] ?? 0));
            Filesize::where('id', (int) $row['id'])->update([
                $column => max(0, $current - $sizeKb),
            ]);
        });
    }

    public function addAssetUsage(int $uniacid, int $usetype, int $sizeBytes): void
    {
        if ($sizeBytes <= 0) {
            return;
        }
        $this->addUsage($uniacid, $usetype, (int) ceil($sizeBytes / self::KB));
    }

    /**
     * 从 file 和 aiwork_asset 重算应用用量，可重复执行。
     */
    public function recalculate(int $uniacid): array
    {
        if ($uniacid <= 0) {
            StatusCode::ERR('应用id不正确');
        }

        $fileSiteKb = (int) File::where('uniacid', $uniacid)
            ->where('usetype', 0)
            ->sum('size');
        $fileAppKb = (int) File::where('uniacid', $uniacid)
            ->where('usetype', 1)
            ->sum('size');

        $assetSiteRow = AiworkAsset::where('uniacid', $uniacid)
            ->where('status', 1)
            ->where('is_transferred', 1)
            ->where('usetype', 0)
            ->selectRaw('COALESCE(SUM(CEIL(size / 1024)), 0) AS total')
            ->first();
        $assetAppRow = AiworkAsset::where('uniacid', $uniacid)
            ->where('status', 1)
            ->where('is_transferred', 1)
            ->where('usetype', 1)
            ->selectRaw('COALESCE(SUM(CEIL(size / 1024)), 0) AS total')
            ->first();

        $sitesize = max(0, $fileSiteKb) + max(0, (int) ($assetSiteRow['total'] ?? 0));
        $appsize = max(0, $fileAppKb) + max(0, (int) ($assetAppRow['total'] ?? 0));

        Db::transaction(function () use ($uniacid, $sitesize, $appsize): void {
            $row = Filesize::where('uniacid', $uniacid)->lockForUpdate()->first();
            if (empty($row['id'])) {
                Filesize::insert([
                    'uniacid' => $uniacid,
                    'appsize' => $appsize,
                    'sitesize' => $sitesize,
                ]);
                return;
            }

            Filesize::where('id', (int) $row['id'])->update([
                'appsize' => $appsize,
                'sitesize' => $sitesize,
            ]);
        });

        return $this->usage($uniacid);
    }

    /**
     * @return array{platform_used_bytes:int, own_used_bytes:int, storage_limit_bytes:int, storage_is_full:bool}
     */
    public function usage(int|string $uniacid): array
    {
        $uniacid = (int) $uniacid;
        $row = $uniacid > 0
            ? Filesize::where('uniacid', $uniacid)->first()
            : null;
        $usedKb = max(0, (int) ($row['sitesize'] ?? 0));
        $ownUsedKb = max(0, (int) ($row['appsize'] ?? 0));
        $usedBytes = $usedKb * self::KB;
        $limitBytes = $this->storageLimitBytes();

        return [
            'platform_used_bytes' => $usedBytes,
            'own_used_bytes' => $ownUsedKb * self::KB,
            'storage_limit_bytes' => $limitBytes,
            'storage_is_full' => $limitBytes > 0 && $usedBytes >= $limitBytes,
        ];
    }

    /**
     * @param int[] $uniacids
     * @return array<int, array{platform_used_bytes:int, storage_limit_bytes:int, storage_is_full:bool}>
     */
    public function usageMap(array $uniacids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $uniacids),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return [];
        }

        $rows = Filesize::whereIn('uniacid', $ids)->get()->toArray();
        $rowsByUniacid = [];
        foreach ($rows as $row) {
            $rowsByUniacid[(int) $row['uniacid']] = $row;
        }

        $limitBytes = $this->storageLimitBytes();
        $result = [];
        foreach ($ids as $id) {
            $usedBytes = max(0, (int) ($rowsByUniacid[$id]['sitesize'] ?? 0)) * self::KB;
            $result[$id] = [
                'platform_used_bytes' => $usedBytes,
                'storage_limit_bytes' => $limitBytes,
                'storage_is_full' => $limitBytes > 0 && $usedBytes >= $limitBytes,
            ];
        }
        return $result;
    }

    /**
     * 应用启用了自备存储时，新文件不占平台配额。
     */
    public function usesPlatformStorage(int|string $uniacid): bool
    {
        if ($uniacid <= 0) {
            return false;
        }

        $appSettings = SettingServer::getSet($uniacid, 'appset') ?? [];
        $oss = is_array($appSettings['oss'] ?? null) ? $appSettings['oss'] : [];
        $status = (int) ($oss['status'] ?? 0);
        $useOwn = array_key_exists('use_own_cos', $oss)
            ? !empty($oss['use_own_cos'])
            : $status !== 0;

        return !($useOwn && in_array($status, [1, 3], true));
    }

    /**
     * 使用的空间是否已满
     */
    public function assertMediaSubmissionAllowed(int|string $uniacid): void
    {
        if (!$this->usesPlatformStorage((int) $uniacid)) {
            return;
        }

        $usage = $this->usage($uniacid);
        if ($usage['storage_is_full']) {
            StatusCode::ERR('应用存储空间已满，暂时无法提交图片或视频任务');
        }
    }

    public function assertPlatformFileUploadAllowed(int|string $uniacid, int $incomingKb): void
    {
        if ($uniacid <= 0 || !$this->usesPlatformStorage($uniacid)) {
            return;
        }

        $usage = $this->usage($uniacid);
        if ($usage['storage_limit_bytes'] <= 0) {
            return;
        }
        if ($usage['platform_used_bytes'] + max(0, $incomingKb) * self::KB >= $usage['storage_limit_bytes']) {
            StatusCode::ERR('应用储存空间已用完，不可再上传');
        }
    }

    private function addUsage(int|string $uniacid, int|string $usetype, int $sizeKb): void
    {
        if ($uniacid <= 0 || $sizeKb <= 0) {
            return;
        }

        $column = $this->usageColumn($usetype);
        $usageId = $this->ensureUsageRow($uniacid);
        Filesize::where('id', $usageId)->increment($column, $sizeKb);
    }

    private function ensureUsageRow(int|string $uniacid): int
    {
        $row = Filesize::where('uniacid', $uniacid)->first();
        if (!empty($row['id'])) {
            return (int) $row['id'];
        }

        return (int) Filesize::insertGetId([
            'uniacid' => $uniacid,
            'appsize' => 0,
            'sitesize' => 0,
        ]);
    }

    private function usageColumn(int|string $usetype): string
    {
        return $usetype === 1 ? 'appsize' : 'sitesize';
    }

    private function storageLimitBytes(): int
    {
        if (Edition::isStandalone()) {
            return 0;
        }

        $siteSettings = SettingServer::getSet(0, 'siteset') ?? [];
        $maxMb = max(0, (int) ($siteSettings['maxappimg'] ?? 0));
        return $maxMb * self::MB;
    }
}
