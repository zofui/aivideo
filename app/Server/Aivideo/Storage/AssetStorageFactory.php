<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Storage;

use App\Common\StatusCode;
use App\Server\Settings\SettingServer;
use Hyperf\Di\Annotation\Inject;

/**
 * 新增存储时实现 AssetStorageInterface，并在 storageFor() 注册对应的 oss.status。
 */
class AssetStorageFactory
{
    #[Inject]
    protected AliyunOssStorage $aliyunOssStorage;

    #[Inject]
    protected TencentCosStorage $tencentCosStorage;

    #[Inject]
    protected LocalStorage $localStorage;

    /**
     * 应用存储优先，不支持时回退站点存储。
     *
     * @return array{storage: AssetStorageInterface, config_uniacid: int, oss: array}
     */
    public function resolve(int $uniacid): array
    {
        $appConfig = $uniacid > 0 ? (SettingServer::getSet($uniacid, 'appset') ?? []) : [];
        $appOss = is_array($appConfig['oss'] ?? null) ? $appConfig['oss'] : [];
        $appStorage = $this->appStorageEnabled($appOss) ? $this->storageFor($appOss) : null;
        if ($appStorage !== null) {
            $appStorage->validateConfig($appOss);
            return [
                'storage' => $appStorage,
                'config_uniacid' => $uniacid,
                'oss' => $appOss,
            ];
        }

        $siteConfig = SettingServer::getSet(0, 'siteset') ?? [];
        $siteOss = is_array($siteConfig['oss'] ?? null) ? $siteConfig['oss'] : [];
        $siteStorage = $this->storageFor($siteOss);
        if ($siteStorage === null) {
            StatusCode::ERR('当前附件存储类型不支持资源转存');
        }
        $siteStorage->validateConfig($siteOss);

        return [
            'storage' => $siteStorage,
            'config_uniacid' => 0,
            'oss' => $siteOss,
        ];
    }

    /**
     * 按资产落库时记录的配置来源解析存储，避免配置切换后使用错误密钥签名。
     */
    public function resolveStored(int $uniacid, int $usetype, string $storageKey): array
    {
        $configUniacid = $usetype === 1 ? $uniacid : 0;
        $configKey = $configUniacid > 0 ? 'appset' : 'siteset';
        $config = SettingServer::getSet($configUniacid, $configKey) ?? [];
        $oss = is_array($config['oss'] ?? null) ? $config['oss'] : [];
        $storage = $this->storageFor($oss);
        if ($storage === null) {
            StatusCode::ERR('资产对应的附件存储不可用');
        }
        if ($storageKey !== '' && $storage->key() !== $storageKey) {
            StatusCode::ERR('资产存储配置已变更，无法生成下载地址');
        }
        $storage->validateConfig($oss);
        return [
            'storage' => $storage,
            'config_uniacid' => $configUniacid,
            'oss' => $oss,
        ];
    }

    private function storageFor(array $oss): ?AssetStorageInterface
    {
        return match ((int) ($oss['status'] ?? 0)) {
            $this->localStorage->status() => $this->localStorage,
            $this->aliyunOssStorage->status() => $this->aliyunOssStorage,
            $this->tencentCosStorage->status() => $this->tencentCosStorage,
            default => null,
        };
    }

    private function appStorageEnabled(array $oss): bool
    {
        if (array_key_exists('use_own_cos', $oss)) {
            return !empty($oss['use_own_cos']);
        }
        return (int) ($oss['status'] ?? 0) !== 0;
    }
}
