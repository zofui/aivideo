<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Storage;

use App\Common\StatusCode;

class LocalStorage implements AssetStorageInterface
{
    public function status(): int
    {
        return 0;
    }

    public function key(): string
    {
        return 'local';
    }

    public function name(): string
    {
        return '本地存储';
    }

    public function validateConfig(array $oss): void
    {
        if (trim((string) ($oss['uri'] ?? '')) === '') {
            StatusCode::ERR('本地存储访问地址未配置');
        }
    }

    public function upload(
        int $configUniacid,
        string $localPath,
        string $name,
        string $mimeType,
        string $objectKey
    ): void {
        if (!is_file($localPath) || filesize($localPath) === 0) {
            StatusCode::ERR('待保存文件为空');
        }
        $target = BASE_PATH . '/attachment/' . ltrim($objectKey, '/');
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            StatusCode::ERR('本地存储目录创建失败');
        }
        if (!copy($localPath, $target)) {
            StatusCode::ERR('本地文件保存失败');
        }
    }

    public function publicUrl(array $oss, string $path): string
    {
        return rtrim((string) $oss['uri'], '/') . '/attachment/' . ltrim($path, '/');
    }

    public function temporaryUrl(array $oss, string $path, int $expiresIn): string
    {
        return $this->publicUrl($oss, $path);
    }

    public function downloadUrl(
        array $oss,
        string $path,
        string $filename,
        int $expiresIn
    ): string {
        return $this->publicUrl($oss, $path);
    }

    public function deleteObject(int $configUniacid, string $path): bool
    {
        $target = BASE_PATH . '/attachment/' . ltrim($path, '/');
        if (str_starts_with($path, '/attachment/')) {
            $target = BASE_PATH . $path;
        }
        return !is_file($target) || unlink($target);
    }
}
