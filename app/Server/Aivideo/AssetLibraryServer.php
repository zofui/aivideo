<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use App\Job\AssetJob;
use App\Server\Aivideo\Storage\AssetStorageFactory;
use App\Server\Com\WsServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Guzzle\ClientFactory;

use App\Model\Aivideo\AiworkAsset;
use App\Model\Aivideo\AiworkAssetArchive;
use App\Model\Aivideo\AiworkChat;
use App\Model\Aivideo\AiworkChatResult;
use App\Model\Aivideo\AiworkTask;
use App\Model\Aivideo\Workspace;


class AssetLibraryServer
{
    private const MAX_ARCHIVE_ITEMS = 50;

    private const MAX_ARCHIVE_BYTES = 1024*1024*300;

    private const ARCHIVE_TTL_SECONDS = 86400;

    #[Inject]
    protected AssetJob $assetJob;

    #[Inject]
    protected AssetStorageFactory $storageFactory;

    #[Inject]
    protected ClientFactory $clientFactory;

    #[Inject]
    protected WsServer $wsServer;


    public function list(int|string $uniacid, array $data): array
    {
        $type = strtolower(trim((string) ($data['type'] ?? 'all')));
        if (!in_array($type, ['all', 'image', 'video', 'audio', 'text'], true)) {
            $type = 'all';
        }
        $pagesize = min(max((int) ($data['pagesize'] ?? 24), 1), 100);
        $pagenum = max((int) ($data['pagenum'] ?? 1), 1);

        $fileQuery = null;
        $textQuery = null;
        if($type !== 'text'){
            $fileQuery = $this->fileQuery((int) $uniacid, $data, $type);
        }
        if($type === 'all' || $type === 'text'){
            $textQuery = $this->textQuery((int) $uniacid, $data);
        }

        $total = ($fileQuery ? (clone $fileQuery)->count() : 0)
            + ($textQuery ? (clone $textQuery)->count() : 0);
        $offset = ($pagenum - 1) * $pagesize;
        $candidateLimit = $offset + $pagesize;
        $rows = [];
        if ($fileQuery) {
            foreach ($fileQuery
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($candidateLimit)
                ->get()
                ->toArray() as $row) {
                $rows[] = $this->normalizeAssetRow($row);
            }
        }
        if ($textQuery) {
            foreach ($textQuery
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($candidateLimit)
                ->get()
                ->toArray() as $row) {
                $rows[] = $this->normalizeChatRow($row);
            }
        }
        $rows = $this->hydrateRows((int) $uniacid, $rows);
        usort($rows, function (array $left, array $right): int {
            $dateOrder = strcmp(
                (string) ($right['completed_at'] ?? ''),
                (string) ($left['completed_at'] ?? '')
            );
            if ($dateOrder !== 0) {
                return $dateOrder;
            }
            return strcmp(
                (string) ($right['asset_id'] ?? ''),
                (string) ($left['asset_id'] ?? '')
            );
        });
        $rows = array_slice($rows, $offset, $pagesize);

        return [
            'list' => array_map(fn (array $row): array => $this->formatAsset($row), $rows),
            'total' => $total,
            'max_select_count' => self::MAX_ARCHIVE_ITEMS,
            'max_select_size' => self::MAX_ARCHIVE_BYTES,
        ];
    }

    public function detail(int|string $uniacid, string $source, int|string $id): array
    {
        if ($source === 'text') {
            $row = $this->textQuery((int) $uniacid, [])
                ->where('id', (int) $id)
                ->first();
            if (empty($row)) {
                StatusCode::ERR('文本资产不存在');
            }
            $row = $this->normalizeChatRow($this->modelToArray($row));
            $row = $this->hydrateRows((int) $uniacid, [$row])[0] ?? [];
            $asset = $this->formatAsset($row);
            $asset['content'] = (string) ($row['content'] ?? '');
            return $asset;
        }

        if ($source !== 'file') {
            StatusCode::ERR('资产类型不正确');
        }
        $row = $this->fileQuery((int) $uniacid, [], 'all')
            ->where('id', (int) $id)
            ->first();
        if (empty($row)) {
            StatusCode::ERR('文件资产不存在');
        }
        $row = $this->normalizeAssetRow($this->modelToArray($row));
        $row = $this->hydrateRows((int) $uniacid, [$row])[0] ?? [];
        return $this->formatAsset($row);
    }

    public function prepareDownload(int|string $uniacid, string $source, int|string $id): array
    {
        if ($source !== 'text') {
            StatusCode::ERR('文本资产类型不正确');
        }
        $row = $this->textQuery((int) $uniacid, [])
            ->where('id', (int) $id)
            ->first();
        if (empty($row)) {
            StatusCode::ERR('文本资产不存在');
        }
        $row = $this->modelToArray($row);
        $row = $this->normalizeChatRow($row);
        $content = trim((string) ($row['content'] ?? ''));
        if ($content === '') {
            StatusCode::ERR('文本结果不存在');
        }
        $filename = $this->safeFileName('task-' . (int) ($row['task_id'] ?? $id), 'md');
        $path = $this->createDownloadPath('md');
        if (file_put_contents($path, $content) === false) {
            StatusCode::ERR('创建文本下载文件失败');
        }
        return [
            'path' => $path,
            'mime_type' => 'text/markdown; charset=utf-8',
            'filename' => $filename,
        ];
    }

    public function fileDownloadUrl(int|string $uniacid, int|string $id): array
    {
        $row = AiworkAsset::where('uniacid', (int) $uniacid)
            ->where('id', (int) $id)
            ->first();
        if (empty($row['id'])) {
            StatusCode::ERR('文件资产不存在');
        }
        $row = $this->modelToArray($row);
        if (
            (int) ($row['is_transferred'] ?? 0) !== 1
            || trim((string) ($row['path'] ?? '')) === ''
        ) {
            StatusCode::ERR('文件尚未完成COS转存');
        }
        $format = strtolower(trim((string) ($row['format'] ?? '')));
        $extension = preg_match('/^[a-z0-9]{1,10}$/', $format) ? $format : 'bin';
        $filename = $this->safeFileName((string) ($row['name'] ?? ''), $extension);
        $storage = $this->storageFactory->resolveStored(
            (int) $uniacid,
            (int) ($row['usetype'] ?? 0),
            (string) ($row['storage'] ?? '')
        );
        $downloadUrl = $storage['storage']->downloadUrl(
            $storage['oss'],
            (string) $row['path'],
            $filename,
            600
        );

        return [
            'download_url' => $downloadUrl,
            'filename' => $filename,
            'expires_in' => 600,
        ];
    }

    public function createArchive(int|string $uniacid, int|string $adminid, array|string $items): array
    {
        $items = $this->normalizeItems((int) $uniacid, $items);
        $archiveId = AiworkAssetArchive::insertGetId([
            'uniacid' => (int) $uniacid,
            'adminid' => (int) $adminid,
            'status' => 'queued',
            'items_json' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'total_count' => count($items),
        ]);
        if (empty($archiveId)) {
            StatusCode::ERR('创建资产归档任务失败');
        }

        try {
            $this->assetJob->archive((int) $archiveId);
        } catch (\Throwable $e) {
            AiworkAssetArchive::where('id', $archiveId)->update([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 500),
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
            StatusCode::ERR('资产归档任务投递失败');
        }

        return $this->archiveStatus($uniacid, $adminid, (int) $archiveId);
    }

    public function archiveStatus(int|string $uniacid, int|string $adminid, int|string $id): array
    {
        $archive = $this->archiveRow($uniacid, $adminid, $id);
        if (
            (string) ($archive['status'] ?? '') === 'ready'
            && !empty($archive['expires_at'])
            && strtotime((string) $archive['expires_at']) <= time()
        ) {
            AiworkAssetArchive::where('id', (int) $archive['id'])->update(['status' => 'expired']);
            $archive['status'] = 'expired';
        }

        return $this->formatArchive((int) $uniacid, $archive);
    }


    /**
     * 打包的zip列表
     */
    public function archiveList(int|string $uniacid, int|string $adminid, int $limit = 30): array
    {
        AiworkAssetArchive::where('uniacid', (int) $uniacid)
            ->where('adminid', (int) $adminid)
            ->where('status', 'ready')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', date('Y-m-d H:i:s'))
            ->update(['status' => 'expired']);

        $rows = AiworkAssetArchive::where('uniacid', (int) $uniacid)
            ->whereIn('status', ['queued','ready','processing','failed'])
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->toArray();

        return [
            'list' => array_map(
                fn (array $archive): array => $this->formatArchive((int) $uniacid, $archive),
                $rows
            ),
            'total' => count($rows),
        ];
    }

    private function formatArchive(int $uniacid, array $archive): array
    {
        $status = (string) ($archive['status'] ?? 'queued');
        $downloadUrl = '';
        if (
            $status === 'ready'
            && empty($archive['cleaned_at'])
            && trim((string) ($archive['archive_path'] ?? '')) !== ''
        ) {
            try {
                $remaining = max(1, strtotime((string) ($archive['expires_at'] ?? '')) - time());
                $storage = $this->storageFactory->resolveStored(
                    $uniacid,
                    (int) ($archive['storage_uniacid'] ?? 0) > 0 ? 1 : 0,
                    (string) ($archive['storage'] ?? '')
                );
                $downloadUrl = $storage['storage']->downloadUrl(
                    $storage['oss'],
                    (string) $archive['archive_path'],
                    'aiwork-assets-' . (int) ($archive['id'] ?? 0) . '.zip',
                    $remaining
                );
            } catch (\Throwable $e) {
                $archive['error'] = mb_substr($e->getMessage(), 0, 500);
            }
        }

        $total = max(0, (int) ($archive['total_count'] ?? 0));
        $finished = (int) ($archive['success_count'] ?? 0) + (int) ($archive['failed_count'] ?? 0);
        return [
            'id' => (int) $archive['id'],
            'status' => $status,
            'progress' => $status === 'ready' ? 100 : ($total > 0 ? min(99, (int) floor($finished * 100 / $total)) : 0),
            'total_count' => $total,
            'success_count' => (int) ($archive['success_count'] ?? 0),
            'failed_count' => (int) ($archive['failed_count'] ?? 0),
            'archive_size' => (int) ($archive['archive_size'] ?? 0),
            'download_url' => $downloadUrl,
            'expires_at' => (string) ($archive['expires_at'] ?? ''),
            'finished_at' => (string) ($archive['finished_at'] ?? ''),
            'created_at' => (string) ($archive['created_at'] ?? ''),
            'cleaned_at' => (string) ($archive['cleaned_at'] ?? ''),
            'error' => (string) ($archive['error'] ?? ''),
        ];
    }

    public function processArchive(int|string $id): void
    {
        $affected = AiworkAssetArchive::where('id', (int) $id)
            ->where('status', 'queued')
            ->update(['status' => 'processing', 'error' => '']);
        if ($affected <= 0) {
            return;
        }

        $archive = AiworkAssetArchive::where('id', (int) $id)->first();
        if (empty($archive['id'])) {
            return;
        }
        $archive = $archive->toArray();
        $items = $this->decodeJson($archive['items_json'] ?? '');
        $tempZip = tempnam(sys_get_temp_dir(), 'aiwork_archive_');
        $zip = new \ZipArchive();
        $success = 0;
        $failed = 0;
        $totalBytes = 0;
        $failures = [];
        $tempFiles = [];
        $zipOpen = false;

        try {
            if ($tempZip === false || $zip->open($tempZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                StatusCode::ERR('创建ZIP文件失败');
            }
            $zipOpen = true;

            foreach ($items as $item) {
                try {
                    $bytes = $this->addArchiveItem(
                        $zip,
                        (int) $archive['uniacid'],
                        $item,
                        self::MAX_ARCHIVE_BYTES - $totalBytes,
                        $tempFiles
                    );
                    $totalBytes += $bytes;
                    ++$success;
                } catch (\Throwable $e) {
                    ++$failed;
                    $failures[] = $this->itemLabel($item) . '：' . $e->getMessage();
                }
                AiworkAssetArchive::where('id', (int) $id)->update([
                    'success_count' => $success,
                    'failed_count' => $failed,
                ]);
            }

            if ($success <= 0) {
                StatusCode::ERR('所选资产均无法下载');
            }
            if ($failures !== []) {
                $zip->addFromString(
                    'manifest.txt',
                    "以下资产未能加入压缩包：\n\n" . implode("\n", $failures) . "\n"
                );
            }
            $zip->close();
            $zipOpen = false;

            $storage = $this->storageFactory->resolve((int) $archive['uniacid']);
            $archivePath = '/aiwork/' . (int) $archive['uniacid'] . '/archives/'
                . date('Y/m/') . 'aiwork-assets-' . date('Ymd-His') . '-'
                . bin2hex(random_bytes(8)) . '.zip';
            $archiveName = 'aiwork-assets-' . date('Ymd-His') . '.zip';
            $storage['storage']->upload(
                (int) $storage['config_uniacid'],
                $tempZip,
                $archiveName,
                'application/zip',
                $archivePath
            );
            $expiresAt = date('Y-m-d H:i:s', time() + self::ARCHIVE_TTL_SECONDS);
            AiworkAssetArchive::where('id', (int) $id)->update([
                'status' => 'ready',
                'success_count' => $success,
                'failed_count' => $failed,
                'archive_path' => $archivePath,
                'storage' => $storage['storage']->key(),
                'storage_uniacid' => (int) $storage['config_uniacid'],
                'archive_size' => (int) filesize($tempZip),
                'error' => '',
                'expires_at' => $expiresAt,
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
            $this->notify($archive, 'done', sprintf(
                '资产打包完成，成功 %d 项，失败 %d 项',
                $success,
                $failed
            ));
        } catch (\Throwable $e) {
            if ($zipOpen) {
                @$zip->close();
            }
            AiworkAssetArchive::where('id', (int) $id)->update([
                'status' => 'failed',
                'success_count' => $success,
                'failed_count' => $failed,
                'error' => mb_substr($e->getMessage(), 0, 500),
                'finished_at' => date('Y-m-d H:i:s'),
            ]);
            $this->notify($archive, 'failed', '资产打包失败：' . $e->getMessage());
        } finally {
            foreach ($tempFiles as $tempFile) {
                @unlink($tempFile);
            }
            if (is_string($tempZip) && $tempZip !== '' && is_file($tempZip)) {
                @unlink($tempZip);
            }
        }
    }

    public function cleanupExpired(int $limit = 20): int
    {
        $rows = AiworkAssetArchive::whereIn('status', ['ready', 'expired'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', date('Y-m-d H:i:s'))
            ->whereNull('cleaned_at')
            ->where('archive_path', '<>', '')
            ->orderBy('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->toArray();
        $cleaned = 0;

        foreach ($rows as $row) {
            try {
                $storage = $this->storageFactory->resolveStored(
                    (int) $row['uniacid'],
                    (int) ($row['storage_uniacid'] ?? 0) > 0 ? 1 : 0,
                    (string) ($row['storage'] ?? '')
                );
                $deleted = $storage['storage']->deleteObject(
                    (int) ($row['storage_uniacid'] ?? 0),
                    (string) $row['archive_path']
                );
                if (!$deleted) {
                    StatusCode::ERR('归档对象删除失败');
                }
                AiworkAssetArchive::where('id', (int) $row['id'])->update([
                    'status' => 'expired',
                    'error' => '',
                    'cleaned_at' => date('Y-m-d H:i:s'),
                ]);
                ++$cleaned;
            } catch (\Throwable $e) {
                AiworkAssetArchive::where('id', (int) $row['id'])->update([
                    'status' => 'expired',
                    'error' => mb_substr('归档清理失败：' . $e->getMessage(), 0, 500),
                ]);
            }
        }
        return $cleaned;
    }

    
    /**
     * 文件查询
     */
    private function fileQuery(int $uniacid, array $data, string $type)
    {
        $query = AiworkAsset::query()
            ->where('uniacid', $uniacid)
            ->where('status', 1)
            ->whereIn(
                'taskid',
                $this->taskScopeQuery($uniacid, $data)->select('id')->getQuery()
            );

        if (in_array($type, ['image', 'video', 'audio'], true)) {
            $assetType = match ($type) {
                'image' => 0,
                'video' => 1,
                'audio' => 2,
                default => 3,
            };
            $query->where('type', $assetType);
        } else {
            $query->whereIn('type', [0, 1, 2]);
        }
        $keyword = trim((string) ($data['keyword'] ?? ''));
        if ($keyword !== '') {
            $promptTaskIds = $this->taskScopeQuery($uniacid, $data)
                ->where('prompt', 'like', '%' . $keyword . '%')
                ->select('id')
                ->getQuery();
            $query->where(function ($builder) use ($keyword, $promptTaskIds): void {
                $builder->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('url', 'like', '%' . $keyword . '%')
                    ->orWhere('source_url', 'like', '%' . $keyword . '%')
                    ->orWhereIn('taskid', $promptTaskIds);
            });
        }

        return $query;
    }

    private function textQuery(int $uniacid, array $data)
    {
        $query = AiworkChatResult::query()
            ->where('uniacid', $uniacid)
            ->whereIn(
                'taskid',
                $this->taskScopeQuery($uniacid, $data)
                    ->where('product_id', 'chat')
                    ->select('id')
                    ->getQuery()
            )
            ->where(function ($builder): void {
                $builder->where('content', '<>', '')
                    ->orWhere('result_json', 'like', '%choices%');
            });
        $keyword = trim((string) ($data['keyword'] ?? ''));
        if ($keyword !== '') {
            $promptTaskIds = $this->taskScopeQuery($uniacid, $data)
                ->where('product_id', 'chat')
                ->where('prompt', 'like', '%' . $keyword . '%')
                ->select('id')
                ->getQuery();
            $query->where(function ($builder) use ($keyword, $promptTaskIds): void {
                $builder->where('content', 'like', '%' . $keyword . '%')
                    ->orWhereIn('taskid', $promptTaskIds);
            });
        }

        return $query;
    }

    private function taskScopeQuery(int $uniacid, array $data)
    {
        $query = AiworkTask::where('uniacid', $uniacid)
            ->where('status', 'done');
        $workspaceId = (int) ($data['workspace_id'] ?? 0);
        if ($workspaceId > 0) {
            $query->where('workspace_id', $workspaceId);
        }
        $chatId = (int) ($data['chatid'] ?? 0);
        if ($chatId > 0) {
            $query->where('chatid', $chatId);
        }
        $startDate = trim((string) ($data['start_date'] ?? ''));
        $endDate = trim((string) ($data['end_date'] ?? ''));
        if ($startDate !== '' || $endDate !== '') {
            $startAt = $startDate !== '' ? $startDate . ' 00:00:00' : '';
            $endAt = $endDate !== '' ? $endDate . ' 23:59:59' : '';
            $applyBounds = function ($dateQuery, string $column) use ($startAt, $endAt): void {
                if ($startAt !== '') {
                    $dateQuery->where($column, '>=', $startAt);
                }
                if ($endAt !== '') {
                    $dateQuery->where($column, '<=', $endAt);
                }
            };
            $query->where(function ($effectiveDate) use ($applyBounds): void {
                $effectiveDate->where(function ($dateQuery) use ($applyBounds): void {
                    $dateQuery->whereNotNull('finished_at');
                    $applyBounds($dateQuery, 'finished_at');
                })->orWhere(function ($dateQuery) use ($applyBounds): void {
                    $dateQuery->whereNull('finished_at')
                        ->whereNotNull('updated_at');
                    $applyBounds($dateQuery, 'updated_at');
                })->orWhere(function ($dateQuery) use ($applyBounds): void {
                    $dateQuery->whereNull('finished_at')
                        ->whereNull('updated_at')
                        ->whereNotNull('created_at');
                    $applyBounds($dateQuery, 'created_at');
                });
            });
        }
        return $query;
    }

    private function normalizeAssetRow(array $row): array
    {
        if ($row === []) {
            return [];
        }

        $typeMap = [0 => 'image', 1 => 'video', 2 => 'audio', 3 => 'other'];
        $type = (int) ($row['type'] ?? 3);
        $kind = $typeMap[$type] ?? 'other';
        $id = (int) ($row['id'] ?? 0);

        $row['asset_id'] = 'file:' . $id;
        $row['source_type'] = 'file';
        $row['source_id'] = $id;
        $row['task_id'] = (int) ($row['taskid'] ?? 0);
        $row['prompt'] = '';
        $row['name'] = trim((string) ($row['name'] ?? '')) ?: 'AI资产 #' . $id;
        $row['kind'] = $kind;
        $row['file_size'] = (int) ($row['size'] ?? 0);
        $row['workspace_id'] = 0;
        $row['workspace_name'] = '';
        $row['product_id'] = $kind;
        $row['sync_status'] = (int) ($row['is_transferred'] ?? 0) === 1
            ? 'ready'
            : ((int) ($row['sync_attempts'] ?? 0) > 0 ? 'retrying' : 'syncing');
        $row['sync_error'] = (string) ($row['sync_error'] ?? '');
        $row['completed_at'] = $this->formatDateValue($row['created_at'] ?? '');
        $row['text_excerpt'] = '';
        $row['content'] = null;

        return $row;
    }

    private function normalizeChatRow(array $row): array
    {
        if ($row === []) {
            return [];
        }

        $id = (int) ($row['id'] ?? 0);
        $content = trim((string) ($row['content'] ?? ''));
        if ($content === '') {
            $storedResponse = $this->decodeJson($row['result_json'] ?? '');
            $content = trim((string) (
                $storedResponse['choices'][0]['message']['content']
                ?? ''
            ));
        }
        $row['asset_id'] = 'text:' . $id;
        $row['source_type'] = 'text';
        $row['source_id'] = $id;
        $row['task_id'] = (int) ($row['taskid'] ?? 0);
        $row['prompt'] = '';
        $row['name'] = '对话回答 #' . $id;
        $row['kind'] = 'text';
        $row['url'] = '';
        $row['format'] = 'md';
        $row['file_size'] = strlen($content);
        $row['resolution'] = '';
        $row['workspace_id'] = 0;
        $row['workspace_name'] = '';
        $row['product_id'] = 'chat';
        $row['sync_status'] = 'text';
        $row['sync_error'] = '';
        $row['completed_at'] = $this->formatDateValue($row['created_at'] ?? '');
        $row['text_excerpt'] = mb_substr($content, 0, 240);

        return $row;
    }

    private function hydrateRows(int $uniacid, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $taskIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['task_id'] ?? 0),
            $rows
        ))));
        $tasks = [];
        if ($taskIds !== []) {
            foreach (AiworkTask::where('uniacid', $uniacid)
                ->whereIn('id', $taskIds)
                ->get()
                ->toArray() as $task) {
                $tasks[(int) $task['id']] = $task;
            }
        }

        $workspaceIds = array_values(array_unique(array_filter(array_map(
            static fn (array $task): int => (int) ($task['workspace_id'] ?? 0),
            array_values($tasks)
        ))));
        $workspaces = [];
        if ($workspaceIds !== []) {
            foreach (Workspace::where('uniacid', $uniacid)
                ->whereIn('id', $workspaceIds)
                ->get()
                ->toArray() as $workspace) {
                $workspaces[(int) $workspace['id']] = (string) ($workspace['name'] ?? '');
            }
        }

        foreach ($rows as &$row) {
            $task = $tasks[(int) ($row['task_id'] ?? 0)] ?? [];
            if ($task !== []) {
                $params = $this->decodeJson($task['params'] ?? '');
                $prompt = trim((string) ($task['prompt'] ?? ''));
                if ($prompt === '') {
                    $prompt = trim((string) ($params['prompt'] ?? ''));
                }
                $row['prompt'] = $prompt;
                $row['workspace_id'] = (int) ($task['workspace_id'] ?? 0);
                $row['workspace_name'] = $workspaces[$row['workspace_id']] ?? '未归属空间';
                $row['product_id'] = (string) (
                    $task['product_id']
                    ?: ($row['product_id'] ?? '')
                );
                $row['completed_at'] = $this->formatDateValue(
                    $task['finished_at']
                    ?? $task['updated_at']
                    ?? ($row['completed_at'] ?? '')
                );
            } else {
                $row['workspace_name'] = $row['workspace_name'] ?: '未归属空间';
                $row['completed_at'] = $this->formatDateValue($row['completed_at'] ?? '');
            }
        }
        unset($row);

        return $rows;
    }

    private function formatAsset(array $row): array
    {
        $prompt = trim((string) ($row['prompt'] ?? ''));
        $kind = (string) ($row['kind'] ?? 'other');
        $title = mb_substr($prompt, 0, 30);
        if ($title === '') {
            $title = $kind === 'text' ? '对话文本' : 'AI生成资产';
        }
        return [
            'id' => (string) $row['asset_id'],
            'source' => (string) $row['source_type'],
            'source_id' => (int) $row['source_id'],
            'task_id' => (int) $row['task_id'],
            'title' => $title,
            'name' => (string) ($row['name'] ?? ''),
            'kind' => $kind,
            'url' => (string) ($row['url'] ?? ''),
            'format' => (string) ($row['format'] ?? ''),
            'file_size' => (int) ($row['file_size'] ?? 0),
            'resolution' => (string) ($row['resolution'] ?? ''),
            'workspace_id' => (int) ($row['workspace_id'] ?? 0),
            'workspace_name' => (string) ($row['workspace_name'] ?? ''),
            'product_id' => (string) ($row['product_id'] ?? ''),
            'sync_status' => (string) ($row['sync_status'] ?? ''),
            'sync_error' => (string) ($row['sync_error'] ?? ''),
            'completed_at' => (string) ($row['completed_at'] ?? ''),
            'text_excerpt' => (string) ($row['text_excerpt'] ?? ''),
            'prompt' => $prompt,
        ];
    }

    public function workspaceOptions(int|string $uniacid): array
    {
        return Workspace::where('uniacid', $uniacid)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
            ])
            ->toArray();
    }

    public function chatOptions(int|string $uniacid): array
    {
        return AiworkChat::where('uniacid', (int) $uniacid)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row['id'],
                'name' => trim((string) ($row['title'] ?? '')) ?: '对话 #' . (int) $row['id'],
            ])
            ->toArray();
    }

    private function normalizeItems(int $uniacid, array|string $items): array
    {
        if (is_string($items)) {
            $items = json_decode($items, true);
        }
        if (!is_array($items) || $items === []) {
            StatusCode::ERR('请选择要打包的资产');
        }

        $result = [];
        foreach ($items as $item) {
            $source = (string) ($item['source'] ?? '');
            $id = (int) ($item['id'] ?? 0);
            if (!in_array($source, ['file', 'text'], true) || $id <= 0) {
                continue;
            }
            $result[$source . ':' . $id] = ['source' => $source, 'id' => $id];
        }
        $result = array_values($result);
        if ($result === []) {
            StatusCode::ERR('请选择要打包的资产');
        }
        if (count($result) > self::MAX_ARCHIVE_ITEMS) {
            StatusCode::ERR('单次最多打包50个资产');
        }

        $totalSize = 0;
        foreach ($result as $item) {
            if ($item['source'] === 'file') {
                $asset = AiworkAsset::where('uniacid', $uniacid)
                    ->where('id', (int) $item['id'])
                    ->first();
                if (empty($asset['id'])) {
                    StatusCode::ERR('所选文件资产不存在');
                }
                $totalSize += max(0, (int) ($asset['size'] ?? 0));
                continue;
            }

            $chatResult = AiworkChatResult::where('uniacid', $uniacid)
                ->where('id', (int) $item['id'])
                ->first();
            if (empty($chatResult['id'])) {
                StatusCode::ERR('所选对话文本不存在');
            }
            $totalSize += strlen((string) ($chatResult['content'] ?? ''));
        }
        if ($totalSize > self::MAX_ARCHIVE_BYTES) {
            StatusCode::ERR('所选资产总大小超过1GB限制');
        }

        return $result;
    }

    private function archiveRow(int|string $uniacid, int|string $adminid, int|string $id): array
    {
        $archive = AiworkAssetArchive::where('id', (int) $id)
            ->where('uniacid', (int) $uniacid)
            ->where('adminid', (int) $adminid)
            ->first();
        if (empty($archive['id'])) {
            StatusCode::ERR('归档任务不存在');
        }
        return $archive->toArray();
    }

    private function addArchiveItem(
        \ZipArchive $zip,
        int $uniacid,
        array $item,
        int $remainingBytes,
        array &$tempFiles
    ): int
    {
        if ($remainingBytes <= 0) {
            StatusCode::ERR('压缩包超过1GB限制');
        }
        $source = (string) ($item['source'] ?? '');
        $id = (int) ($item['id'] ?? 0);

        if ($source === 'text') {
            $row = $this->textQuery($uniacid, [])
                ->where('id', $id)
                ->first();
            if (empty($row)) {
                StatusCode::ERR('文本资产不存在');
            }
            $row = $this->modelToArray($row);
            $row = $this->normalizeChatRow($row);
            $content = trim((string) ($row['content'] ?? ''));
            if ($content === '') {
                StatusCode::ERR('文本结果不存在');
            }
            $bytes = strlen($content);
            if ($bytes > $remainingBytes) {
                StatusCode::ERR('压缩包超过1GB限制');
            }
            $taskId = (int) ($row['task_id'] ?? 0);
            $zip->addFromString('task-' . $taskId . '.md', $content);
            return $bytes;
        }

        if ($source !== 'file') {
            StatusCode::ERR('资产类型不正确');
        }
        $row = $this->fileQuery($uniacid, [], 'all')
            ->where('id', $id)
            ->first();
        if (empty($row)) {
            StatusCode::ERR('文件资产不存在');
        }
        $row = $this->modelToArray($row);
        $row = $this->normalizeAssetRow($row);
        if ($row === [] || empty($row['url'])) {
            StatusCode::ERR('文件地址不存在');
        }
        $temp = tempnam(sys_get_temp_dir(), 'aiwork_asset_');
        if ($temp === false) {
            StatusCode::ERR('创建临时文件失败');
        }
        try {
            $client = $this->clientFactory->create([
                'timeout' => 120,
                'connect_timeout' => 10,
                'allow_redirects' => true,
                'http_errors' => true,
            ]);
            $client->get((string) $row['url'], ['sink' => $temp]);
            $bytes = (int) filesize($temp);
            if ($bytes <= 0) {
                StatusCode::ERR('下载的文件为空');
            }
            if ($bytes > $remainingBytes) {
                StatusCode::ERR('压缩包超过1GB限制');
            }
            $name = $this->safeFileName((string) ($row['name'] ?? ''), (string) ($row['format'] ?? ''));
            $zip->addFile(
                $temp,
                'task-' . (int) $row['task_id'] . '-asset-' . $id . '-' . $name
            );
            $tempFiles[] = $temp;
            return $bytes;
        } catch (\Throwable $e) {
            @unlink($temp);
            throw $e;
        }
    }

    private function safeFileName(string $name, string $format): string
    {
        $name = preg_replace('/[^\pL\pN._-]+/u', '_', trim($name)) ?: '';
        $name = trim($name, '._');
        if ($name === '') {
            $name = 'asset';
        }
        if (pathinfo($name, PATHINFO_EXTENSION) === '' && $format !== '') {
            $name .= '.' . preg_replace('/[^a-z0-9]/i', '', $format);
        }
        return mb_substr($name, 0, 180);
    }

    private function createDownloadPath(string $extension): string
    {
        $directory = BASE_PATH . '/runtime/asset_downloads';
        if (
            !is_dir($directory)
            && !mkdir($directory, 0755, true)
            && !is_dir($directory)
        ) {
            StatusCode::ERR('创建下载目录失败');
        }
        foreach (glob($directory . '/aiwork-download-*') ?: [] as $oldFile) {
            if (is_file($oldFile) && filemtime($oldFile) < time() - 3600) {
                @unlink($oldFile);
            }
        }
        return $directory . '/aiwork-download-' . bin2hex(random_bytes(16)) . '.' . $extension;
    }

    private function downloadMimeType(string $extension): string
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
            'ogg', 'ogg_opus' => 'audio/ogg',
            'pcm' => 'audio/pcm',
            'md' => 'text/markdown; charset=utf-8',
            default => 'application/octet-stream',
        };
    }

    private function itemLabel(array $item): string
    {
        return ucfirst((string) ($item['source'] ?? 'asset')) . ' #' . (int) ($item['id'] ?? 0);
    }

    private function notify(array $archive, string $status, string $content): void
    {
        try {
            $fd = $this->wsServer->getFd(
                (int) $archive['uniacid'],
                'admin',
                (int) $archive['adminid']
            );
            if (empty($fd)) {
                return;
            }
            $this->wsServer->send($fd, 'aiwork.asset.archive', [
                'archive_id' => (int) $archive['id'],
                'status' => $status,
                'content' => $content,
                'title' => $status === 'done' ? '资产打包完成' : '资产打包失败',
                'path' => '/assets',
                'notice' => 'enabled',
                'statuscode' => $status === 'done' ? 'success' : 'error',
            ]);
        } catch (\Throwable $e) {
            // 页面仍会通过状态接口兜底。
        }
    }

    private function modelToArray(mixed $row): array
    {
        if (is_array($row)) {
            return $row;
        }
        if (is_object($row) && method_exists($row, 'toArray')) {
            $data = $row->toArray();
            return is_array($data) ? $data : [];
        }
        return [];
    }

    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function formatDateValue(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        return (string) ($value ?? '');
    }
}
