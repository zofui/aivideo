<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Common\Util;
use App\Model\Aivideo\AiworkAsset;
use App\Model\Aivideo\AiworkTask;
use App\Server\Aivideo\Storage\AssetStorageFactory;
use App\Server\Site\RunlogServer;
use App\Server\Aivideo\ImageStyleServer;
use App\Server\Com\StorageUsageServer;

use Hyperf\Contract\ConfigInterface;
use Hyperf\Coroutine\Parallel;
use Hyperf\DbConnection\Db;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Guzzle\ClientFactory;
use Hyperf\Redis\Redis;

/**
 * AI 工作台资源存储与资产查询
 */
class AssetServer
{
    public const TYPE_IMAGE = 0;

    public const TYPE_VIDEO = 1;

    public const TYPE_AUDIO = 2;

    public const TYPE_OTHER = 3;

    public const TRANSFERRED_WAIT = 0;
    public const TRANSFERRED_SUCCESS = 1;
    public const TRANSFERRED_FAILED = 2;
    

    #[Inject]
    protected AssetStorageFactory $storageFactory;

    #[Inject]
    protected ConfigInterface $config;

    #[Inject]
    protected ClientFactory $clientFactory;

    #[Inject]
    protected Redis $redis;

    #[Inject]
    protected RunlogServer $runlogServer;

    #[Inject]
    protected ImageStyleServer $imageStyleServer;

    #[Inject]
    protected StorageUsageServer $storageUsageServer;


    /**
     * 处理一批到期的待转存资产。
     */
    public function processPending(int $limit): int
    {
        $limit = max(1, min($limit, 100));
        $now = date('Y-m-d H:i:s');
        $rows = AiworkAsset::where('status', 1)
            ->where('is_transferred', self::TRANSFERRED_WAIT)
            ->where(function ($query) use ($now): void {
                $query->whereNull('next_sync_at')
                    ->orWhere('next_sync_at', '<=', $now);
            })
            ->orderBy('next_sync_at', 'asc')
            ->orderBy('id', 'asc')
            ->limit($limit)
            ->get()
            ->toArray();

        $processed = 0;
        $concurrency = max(1, (int) ($this->getConfig()['concurrency'] ?? 10));
        foreach (array_chunk($rows, $concurrency) as $chunk) {
            $parallel = new Parallel();
            foreach ($chunk as $row) {
                $assetid = (int) ($row['id'] ?? 0);
                if ($assetid <= 0) {
                    continue;
                }
                $parallel->add(fn (): bool => $this->sync($assetid));
            }
            foreach ($parallel->wait() as $synced) {
                if ($synced === true) {
                    ++$processed;
                }
            }
        }

        return $processed;
    }

    /**
     * 执行单个资产转存。
     */
    public function sync(int $assetid): bool
    {
        $lockToken = bin2hex(random_bytes(16));
        $lockSeconds = max(60, (int) ($this->getConfig()['lock_seconds'] ?? 1800));
        if (!$this->redis->set($this->lockKey($assetid), $lockToken, ['NX', 'EX' => $lockSeconds])) {
            return false;
        }

        $asset = AiworkAsset::where('id', $assetid)->first();
        if (
            empty($asset['id'])
            || (int) $asset['status'] !== 1
            || (int) $asset['is_transferred'] != self::TRANSFERRED_WAIT
        ) {
            $this->releaseLock($assetid, $lockToken);
            return false;
        }

        $asset = $asset->toArray();
        $tempPath = null;

        try {
            $sourceUrl = trim((string) ($asset['url'] ?? ''));
            if(empty($sourceUrl)){
                StatusCode::ERR('资产原始链接不正确');
            }

            $scheme = strtolower((string) parse_url($sourceUrl, PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'], true)) {
                StatusCode::ERR('资产原始链接不正确');
            }

            $download = $this->download($sourceUrl, $asset, $tempPath);

            $type = $this->assetTypeName($asset['type'] ?? self::TYPE_OTHER);
            $path = $this->createObjectPath((int) ($asset['uniacid'] ?? 0), $type, $download['extension']);
            $storage = $this->storageFactory->resolve((int) ($asset['uniacid'] ?? 0));
            $this->uploadAsset($download, $path, $storage);

            $this->finalize($asset, $path, $download, $storage);

            // 更新图片风格预览图路径
            $task = AiworkTask::where('id', $asset['taskid'])->first();
            if(!empty($task['id'])){
                $taskparams = json_decode($task['params'] ?? '', true);
                if(!empty($params['image_style_id']) && !empty($taskParams['image_style_preview'])){
                    $this->imageStyleServer->updatePreviewPath(
                        intval($taskparams['image_style_id'] ?? 0),
                        intval($assetid)
                    );
                }
            }

        } catch (\Throwable $e) {
            $this->recordFailure($assetid, $e);
        } finally {
            if (is_string($tempPath) && $tempPath !== '' && is_file($tempPath)) {
                @unlink($tempPath);
            }
            $this->releaseLock($assetid, $lockToken);
        }

        return true;
    }

    /**
     * 将供应商返回的远程媒体直接登记为待转存资产。
     *
     * @return int[]
     */
    public function createAssets(int $uniacid, int $taskid, array $assets): array
    {
        $ids = [];
        foreach ($assets as $asset) {
            $sourceUrl = trim((string) ($asset['url'] ?? ''));
            if ($sourceUrl === '') {
                continue;
            }

            $kind = $this->normalizeType((string) ($asset['type'] ?? ''));
            $format = strtolower(trim((string) ($asset['format'] ?? '')));
            $sourceName = $this->sourceName($sourceUrl);
            $extension = $this->resolveExtension($sourceName, $format, '', $kind);
            $assetid = AiworkAsset::insertGetId([
                'uniacid' => $uniacid,
                'taskid' => $taskid,
                'path' => '',
                'url' => $sourceUrl,
                'name' => $this->resourceName($sourceName, $extension),
                'filekey' => null,
                'storage' => '',
                'usetype' => 0,
                'type' => $this->typeNumber($kind),
                'format' => $format !== '' ? $format : $extension,
                'size' => 0,
                'resolution' => (string) ($asset['size'] ?? ''),
                'source_url' => $sourceUrl,
                'is_transferred' => self::TRANSFERRED_WAIT,
                'sync_attempts' => 0,
                'sync_error' => '',
                'next_sync_at' => null,
                'synced_at' => null,
                'status' => 1,
            ]);
            if (empty($assetid)) {
                StatusCode::ERR('创建AI资产记录失败');
            }
            $ids[] = (int) $assetid;
        }

        return $ids;
    }

    /**
     * 将供应商内联 Base64 结果直接写入配置的附件存储。
     */
    public function storeBinaryResult(
        int $uniacid,
        int $taskid,
        string $type,
        string $format,
        string $content,
        string $displaySize = ''
    ): int {
        if ($content === '') {
            StatusCode::ERR('内联结果数据为空');
        }
        $assetid = AiworkAsset::insertGetId([
            'uniacid' => $uniacid,
            'taskid' => $taskid,
            'path' => '',
            'url' => '',
            'name' => '',
            'filekey' => null,
            'storage' => '',
            'usetype' => 0,
            'type' => $this->typeNumber($type),
            'format' => $format,
            'size' => 0,
            'resolution' => $displaySize,
            'source_url' => '',
            'is_transferred' => self::TRANSFERRED_WAIT,
            'sync_attempts' => 0,
            'sync_error' => '',
            'next_sync_at' => null,
            'synced_at' => null,
            'status' => 1,
        ]);
        if (empty($assetid)) {
            StatusCode::ERR('创建内联结果记录失败');
        }

        $asset = AiworkAsset::where('id', $assetid)->first()->toArray();
        $lockToken = bin2hex(random_bytes(16));
        $lockSeconds = max(60, (int) ($this->getConfig()['lock_seconds'] ?? 1800));
        if (!$this->redis->set($this->lockKey($assetid), $lockToken, ['NX', 'EX' => $lockSeconds])) {
            AiworkAsset::where('id', $assetid)->where('is_transferred', self::TRANSFERRED_WAIT)->delete();
            StatusCode::ERR('AI结果资源正在处理');
        }

        $tempPath = null;
        try {
            $tempPath = tempnam(sys_get_temp_dir(), 'aiv_inline_');
            if ($tempPath === false) {
                StatusCode::ERR('无法创建临时文件');
            }
            file_put_contents($tempPath, $content);
            $extension = $this->resolveExtension('', $format, '', $type);
            $download = [
                'temp_path' => $tempPath,
                'name' => Util::generateRandomString(30).'.'.$extension,
                'mime_type' => $this->mimeType($extension),
                'extension' => $extension,
                'filesize' => strlen($content),
            ];
            $path = $this->createObjectPath($uniacid, $this->normalizeType($type), $extension);
            $storage = $this->storageFactory->resolve($uniacid);
            $this->uploadAsset($download, $path, $storage);
            $this->finalize($asset, $path, $download, $storage);
            return (int) $assetid;
        } catch (\Throwable $e) {
            AiworkAsset::where('id', $assetid)->where('is_transferred', self::TRANSFERRED_WAIT)->delete();
            throw $e;
        } finally {
            if (is_string($tempPath) && $tempPath !== '' && is_file($tempPath)) {
                @unlink($tempPath);
            }
            $this->releaseLock($assetid, $lockToken);
        }
    }

    /**
     * 记录失败并设置指数退避，结果继续保持待处理状态。
     */
    public function recordFailure(int $assetid, \Throwable $e): void
    {
        $asset = AiworkAsset::where('id', $assetid)->first();
        if (empty($asset['id']) || (int) $asset['is_transferred'] === self::TRANSFERRED_SUCCESS) {
            return;
        }

        $config = $this->getConfig();
        $attempts = min(255, max(0, (int) ($asset['sync_attempts'] ?? 0)) + 1);
        $baseSeconds = max(1, (int) ($config['retry_base_seconds'] ?? 60));
        $maxSeconds = max($baseSeconds, (int) ($config['retry_max_seconds'] ?? 3600));
        $multiplier = 1 << min(max(0, $attempts - 1), 10);
        $retrySeconds = min($maxSeconds, $baseSeconds * $multiplier);
        $message = mb_substr(trim($e->getMessage()) ?: '资源转存失败', 0, 500);
        $maxTimes = max(5, (int) ($config['max_times'] ?? 5));
        
        if($attempts > $maxTimes){
            AiworkAsset::where('id', $assetid)->update(['is_transferred' => self::TRANSFERRED_FAILED,'sync_error' => $message]);
        }else{
            AiworkAsset::where('id', $assetid)
            ->where('is_transferred', self::TRANSFERRED_WAIT)
            ->update([
                'sync_attempts' => $attempts,
                'sync_error' => $message,
                'next_sync_at' => date('Y-m-d H:i:s', time() + $retrySeconds),
            ]);
        }

        try {
            $this->runlogServer->addLog(6, [
                'uniacid' => (int) ($asset['uniacid'] ?? 0),
                'name' => 'AI任务资源存储',
                'msg' => $message,
                'content' => $message,
            ]);
        } catch (\Throwable $ignored) {
            // 日志失败不能中断批次中的其他资源
        }
    }

    /**
     * 查询当前应用的已转换资源资产。
     */
    public function list(int|string $uniacid, array $data = []): array
    {
        $query = AiworkAsset::where('uniacid', (int) $uniacid)
            ->where('status', 1);

        $type = strtolower(trim((string) ($data['type'] ?? '')));
        if ($type === 'image' || $type === 'video') {
            $query->where('type', $type === 'video' ? self::TYPE_VIDEO : self::TYPE_IMAGE);
        } else {
            $query->whereIn('type', [self::TYPE_IMAGE, self::TYPE_VIDEO]);
        }

        $pagesize = min(max((int) ($data['pagesize'] ?? 20), 1), 100);
        $pagenum = max((int) ($data['pagenum'] ?? 1), 1);
        $result = $query->orderBy('id', 'desc')
            ->paginate($pagesize, ['*'], 'page', $pagenum)
            ->toArray();
        $assets = $result['data'] ?? [];

        $taskIds = array_values(array_unique(array_filter(array_map(
            static fn (array $asset): int => (int) ($asset['taskid'] ?? 0),
            $assets
        ))));
        $tasks = [];
        if ($taskIds !== []) {
            foreach (AiworkTask::where('uniacid', (int) $uniacid)
                ->whereIn('id', $taskIds)
                ->get()
                ->toArray() as $task) {
                $tasks[(int) $task['id']] = $task;
            }
        }

        $list = [];
        foreach ($assets as $asset) {
            $assetType = (int) ($asset['type'] ?? self::TYPE_OTHER);
            $kind = $assetType === self::TYPE_VIDEO ? 'video' : 'image';
            $task = $tasks[(int) ($asset['taskid'] ?? 0)] ?? [];
            $title = mb_substr(trim((string) ($task['prompt'] ?? '')), 0, 30);
            if ($title === '') {
                $title = $kind === 'video' ? 'AI生成视频' : 'AI生成图片';
            }

            $specParts = array_values(array_filter([
                trim((string) ($asset['resolution'] ?? '')),
                strtoupper(trim((string) ($asset['format'] ?? ''))),
            ]));
            $url = (string) ($asset['url'] ?? '');
            if ($url === '' && !empty($asset['path'])) {
                $url = Util::tomedia((int) ($asset['uniacid'] ?? 0), (string) $asset['path']);
            }

            $list[] = [
                'id' => (int) ($asset['id'] ?? 0),
                'name' => (string) ($asset['name'] ?? ''),
                'title' => $title,
                'kind' => $kind,
                'image' => $kind === 'image' ? $url : '',
                'url' => $url,
                'spec' => implode(' · ', $specParts),
                'created_at' => $this->formatDateValue($asset['created_at'] ?? ''),
            ];
        }

        return [
            'list' => $list,
            'total' => (int) ($result['total'] ?? count($list)),
        ];
    }

    private function download(string $url, array $asset, ?string &$tempPath): array
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'aiv_asset_');
        if ($tempPath === false) {
            $tempPath = null;
            StatusCode::ERR('无法创建临时文件');
        }

        $config = $this->getConfig();
        $client = $this->clientFactory->create([
            'timeout' => max(1, (int) ($config['download_timeout'] ?? 120)),
            'connect_timeout' => max(1, (int) ($config['connect_timeout'] ?? 10)),
            'allow_redirects' => true,
            'http_errors' => true,
        ]);
        $response = $client->get($url, ['sink' => $tempPath]);
        clearstatcache(true, $tempPath);
        $filesize = filesize($tempPath);
        if ($filesize === false || $filesize <= 0) {
            StatusCode::ERR('下载的资源文件为空');
        }

        $contentType = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));
        $sourceName = $this->sourceName($url);
        $extension = $this->resolveExtension(
            $sourceName,
            (string) ($asset['format'] ?? ''),
            $contentType,
            $this->assetTypeName($asset['type'] ?? self::TYPE_OTHER)
        );
        $name = $this->resourceName($sourceName, $extension);
        $mimeType = str_contains($contentType, '/')
            ? $contentType
            : $this->mimeType($extension);

        return [
            'temp_path' => $tempPath,
            'name' => $name,
            'mime_type' => $mimeType,
            'extension' => $extension,
            'filesize' => (int) $filesize,
        ];
    }

    private function uploadAsset(array $download, string $path, array $storage): void
    {
        $storage['storage']->upload(
            (int) $storage['config_uniacid'],
            (string) $download['temp_path'],
            (string) $download['name'],
            (string) $download['mime_type'],
            $path
        );
    }

    private function finalize(
        array $asset,
        string $path,
        array $download,
        array $storage
    ): void {
        $publicUrl = $storage['storage']->publicUrl($storage['oss'], $path);
        $usetype = (int) $storage['config_uniacid'] > 0 ? 1 : 0;
        Db::transaction(function () use ($asset, $path, $download, $storage, $publicUrl, $usetype): void {
            $affected = AiworkAsset::where('id', (int) $asset['id'])
                ->where('status', 1)
                ->where('is_transferred', self::TRANSFERRED_WAIT)
                ->update([
                    'path' => $path,
                    'url' => $publicUrl,
                    'name' => $download['name'],
                    'filekey' => md5($path),
                    'storage' => $storage['storage']->key(),
                    'usetype' => $usetype,
                    'format' => $download['extension'],
                    'size' => (int) $download['filesize'],
                    'is_transferred' => self::TRANSFERRED_SUCCESS,
                    'sync_error' => '',
                    'next_sync_at' => null,
                    'synced_at' => date('Y-m-d H:i:s'),
                ]);
            if ((int) $affected > 0) {
                $this->storageUsageServer->addAssetUsage(
                    (int) $asset['uniacid'],
                    $usetype,
                    (int) $download['filesize']
                );
            }
        });
    }

    private function createObjectPath(int $uniacid, string $type, string $extension): string
    {
        $typeDirectory = $type . 's';
        $filename = Util::generateRandomString(30) . '.' . $extension;
        return '/aiwork/' . $uniacid . '/' . $typeDirectory . '/' . date('Y/m/') . $filename;
    }

    private function sourceName(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $name = rawurldecode(basename($path));
        $name = preg_replace('/[^\pL\pN._-]+/u', '_', $name) ?? '';
        return trim($name, '._');
    }

    private function resourceName(string $sourceName, string $extension): string
    {
        $name = $sourceName !== '' ? $sourceName : Util::generateRandomString(30);
        if (pathinfo($name, PATHINFO_EXTENSION) === '') {
            $name .= '.' . $extension;
        }
        return mb_substr($name, 0, 255);
    }

    private function resolveExtension(
        string $sourceName,
        string $format,
        string $contentType,
        string $type
    ): string {
        foreach ([pathinfo($sourceName, PATHINFO_EXTENSION), $format] as $candidate) {
            $candidate = strtolower(trim((string) $candidate));
            $candidate = match ($candidate) {
                'ogg_opus' => 'ogg',
                default => $candidate,
            };
            if (preg_match('/^[a-z0-9]{1,10}$/', $candidate)) {
                return $candidate;
            }
        }

        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            'audio/mpeg' => 'mp3',
            'audio/wav' => 'wav',
            'audio/ogg' => 'ogg',
            'audio/pcm' => 'pcm',
        ];
        if (isset($mimeMap[$contentType])) {
            return $mimeMap[$contentType];
        }

        return match ($this->normalizeType($type)) {
            'image' => 'jpg',
            'video' => 'mp4',
            'audio' => 'mp3',
            default => 'bin',
        };
    }

    private function mimeType(string $extension): string
    {
        return match (strtolower($extension)) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'mp4' => 'video/mp4',
            'mov' => 'video/quicktime',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'ogg' => 'audio/ogg',
            'pcm' => 'audio/pcm',
            default => 'application/octet-stream',
        };
    }

    private function normalizeType(string $type): string
    {
        $type = strtolower(trim($type));
        return in_array($type, ['image', 'video', 'audio', 'other'], true)
            ? $type
            : 'other';
    }

    private function assetTypeName(mixed $type): string
    {
        if (is_numeric($type)) {
            return match ((int) $type) {
                self::TYPE_IMAGE => 'image',
                self::TYPE_VIDEO => 'video',
                self::TYPE_AUDIO => 'audio',
                default => 'other',
            };
        }
        return $this->normalizeType((string) $type);
    }

    private function typeNumber(string $type): int
    {
        return match ($this->normalizeType($type)) {
            'image' => self::TYPE_IMAGE,
            'video' => self::TYPE_VIDEO,
            'audio' => self::TYPE_AUDIO,
            default => self::TYPE_OTHER,
        };
    }

    private function formatDateValue(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        return (string) ($value ?? '');
    }

    private function getConfig(): array
    {
        return (array) $this->config->get('aiwork_asset', []);
    }

    private function lockKey(int $assetid): string
    {
        return CACHE_PREFIX . 'aiwork:asset:lock:' . $assetid;
    }

    private function ownsLock(int $assetid, string $lockToken): bool
    {
        return hash_equals((string) $this->redis->get($this->lockKey($assetid)), $lockToken);
    }

    private function releaseLock(int $assetid, string $lockToken): void
    {
        if ($lockToken === '') {
            return;
        }
        if ($this->ownsLock($assetid, $lockToken)) {
            $this->redis->del($this->lockKey($assetid));
        }
    }
}
