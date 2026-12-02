<?php

declare(strict_types=1);

namespace App\Crontab;

use App\Server\Aivideo\AssetServer;
use App\Server\Aivideo\AssetLibraryServer;
use App\Server\Site\RunlogServer;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Crontab\Annotation\Crontab;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Redis\Redis;

class AssetCrontab
{
    #[Inject]
    protected AssetServer $assetServer;

    #[Inject]
    protected AssetLibraryServer $assetLibraryServer;

    #[Inject]
    protected ConfigInterface $config;

    #[Inject]
    protected Redis $redis;

    #[Inject]
    protected RunlogServer $runlogServer;

    /**
     * 夜间每10秒处理一批，其他时段每分钟处理一次。
     */
    #[Crontab(
        name: 'assetSync',
        rule: '*/10 * * * * *',
        enable: true,
        singleton: true,
        memo: 'AI任务资源存储'
    )]
    public function sync(): void
    {
        $config = (array) $this->config->get('aiwork_asset', []);
        if (empty($config['enabled'])) {
            return;
        }

        $hour = (int) date('G');
        $isNight = $this->isNightHour(
            $hour,
            (int) ($config['night_start'] ?? 0),
            (int) ($config['night_end'] ?? 6)
        );
        $limit = max(1, (int) ($config[$isNight ? 'night_limit' : 'normal_limit'] ?? 1));
        $normalGateKey = CACHE_PREFIX . 'asset:normal:gate';

        if (!$this->redis->set($normalGateKey, 1, ['NX', 'EX' => 60])) {
            return;
        }

        try {
            $processed = $this->assetServer->processPending($limit);
            if ($processed > 0) {
                $this->runlogServer->setCranbtabLog('assetSync');
            }
        } catch (\Throwable $e) {
            $this->redis->del($normalGateKey);
            $this->runlogServer->addLog(6, [
                'uniacid' => 0,
                'name' => 'AI任务资源存储调度',
                'msg' => $e->getMessage(),
                'content' => $e->getMessage(),
            ]);
        }
    }


    #[Crontab(
        name: 'assetArchiveCleanup',
        rule: '0 */10 * * * *',
        enable: true,
        singleton: true,
        memo: '清理过期AI资产归档'
    )]
    public function cleanupArchive(): void
    {
        try {
            $cleaned = $this->assetLibraryServer->cleanupExpired(100);
            if ($cleaned > 0) {
                $this->runlogServer->setCranbtabLog('assetArchiveCleanup');
            }
        } catch (\Throwable $e) {
            $this->runlogServer->addLog(6, [
                'uniacid' => 0,
                'name' => 'AI资产归档清理',
                'msg' => $e->getMessage(),
                'content' => $e->getMessage(),
            ]);
        }
    }

    private function isNightHour(int $hour, int $start, int $end): bool
    {
        if ($start === $end) {
            return false;
        }

        if ($start < $end) {
            return $hour >= $start && $hour < $end;
        }

        return $hour >= $start || $hour < $end;
    }
}
