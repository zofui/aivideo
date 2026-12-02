<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Storage;

use App\Common\StatusCode;
use App\Server\Remote\TenServer;
use Hyperf\HttpMessage\Upload\UploadedFile;

class TencentCosStorage implements AssetStorageInterface
{
    public function status(): int
    {
        return 3;
    }

    public function key(): string
    {
        return 'tencent_cos';
    }

    public function name(): string
    {
        return '腾讯云COS';
    }

    public function validateConfig(array $oss): void
    {
        foreach (['tenarea', 'tenbucket', 'tenid', 'tensecret', 'tenurl'] as $key) {
            if (trim((string) ($oss[$key] ?? '')) === '') {
                StatusCode::ERR('腾讯云COS配置不完整：' . $key);
            }
        }
    }

    public function upload(
        int $configUniacid,
        string $localPath,
        string $name,
        string $mimeType,
        string $objectKey
    ): void {
        $filesize = filesize($localPath);
        if ($filesize === false || $filesize <= 0) {
            StatusCode::ERR('待上传文件为空');
        }

        TenServer::upload(
            $configUniacid,
            new UploadedFile($localPath, $filesize, UPLOAD_ERR_OK, $name, $mimeType),
            ltrim($objectKey, '/')
        );
    }

    public function publicUrl(array $oss, string $path): string
    {
        return rtrim((string) $oss['tenurl'], '/') . '/' . ltrim($path, '/');
    }

    public function temporaryUrl(array $oss, string $path, int $expiresIn): string
    {
        $client = new \Qcloud\Cos\Client([
            'region' => (string) $oss['tenarea'],
            'credentials' => [
                'secretId' => (string) $oss['tenid'],
                'secretKey' => (string) $oss['tensecret'],
            ],
        ]);
        return $client->getObjectUrl(
            (string) $oss['tenbucket'],
            ltrim($path, '/'),
            '+' . max(1, $expiresIn) . ' seconds'
        );
    }

    public function downloadUrl(
        array $oss,
        string $path,
        string $filename,
        int $expiresIn
    ): string {
        $client = new \Qcloud\Cos\Client([
            'region' => (string) $oss['tenarea'],
            'credentials' => [
                'secretId' => (string) $oss['tenid'],
                'secretKey' => (string) $oss['tensecret'],
            ],
        ]);
        $asciiName = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'asset';
        $disposition = 'attachment; filename="' . addcslashes($asciiName, '"\\')
            . '"; filename*=UTF-8\'\'' . rawurlencode($filename);
        return $client->getObjectUrl(
            (string) $oss['tenbucket'],
            ltrim($path, '/'),
            '+' . max(1, $expiresIn) . ' seconds',
            ['ResponseContentDisposition' => $disposition]
        );
    }

    public function deleteObject(int $configUniacid, string $path): bool
    {
        TenServer::delete($configUniacid, ltrim($path, '/'));
        return true;
    }
}
