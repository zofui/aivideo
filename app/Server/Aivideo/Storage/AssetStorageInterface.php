<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Storage;

interface AssetStorageInterface
{
    /**
     * 与现有设置中 oss.status 对应的存储类型。
     */
    public function status(): int;

    /**
     * 保存到资产表中的稳定存储标识。
     */
    public function key(): string;

    public function name(): string;

    public function validateConfig(array $oss): void;

    public function upload(
        int $configUniacid,
        string $localPath,
        string $name,
        string $mimeType,
        string $objectKey
    ): void;

    public function publicUrl(array $oss, string $path): string;

    public function temporaryUrl(array $oss, string $path, int $expiresIn): string;

    public function downloadUrl(
        array $oss,
        string $path,
        string $filename,
        int $expiresIn
    ): string;

    public function deleteObject(int $configUniacid, string $path): bool;
}
