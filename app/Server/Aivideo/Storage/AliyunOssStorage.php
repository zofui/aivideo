<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Storage;

use App\Common\StatusCode;
use App\Server\Remote\AliServer;
use Hyperf\HttpMessage\Upload\UploadedFile;

class AliyunOssStorage implements AssetStorageInterface
{
    public function status(): int
    {
        return 1;
    }

    public function key(): string
    {
        return 'aliyun_oss';
    }

    public function name(): string
    {
        return '阿里云OSS';
    }

    public function validateConfig(array $oss): void
    {
        foreach (['aliregion', 'alibucket', 'alikey', 'alisecret', 'aliurl'] as $key) {
            if (trim((string) ($oss[$key] ?? '')) === '') {
                StatusCode::ERR('阿里云OSS配置不完整：' . $key);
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

        AliServer::upload(
            $configUniacid,
            new UploadedFile($localPath, $filesize, UPLOAD_ERR_OK, $name, $mimeType),
            ltrim($objectKey, '/')
        );
    }

    public function publicUrl(array $oss, string $path): string
    {
        return rtrim((string) $oss['aliurl'], '/') . '/' . ltrim($path, '/');
    }

    public function temporaryUrl(array $oss, string $path, int $expiresIn): string
    {
        $client = $this->client($oss);
        $result = $client->presign(
            new AliOss\Models\GetObjectRequest(
                (string) $oss['alibucket'],
                ltrim($path, '/')
            ),
            ['expires' => new \DateInterval('PT' . max(1, $expiresIn) . 'S')]
        );
        if (empty($result->url)) {
            StatusCode::ERR('生成OSS下载地址失败');
        }
        return (string) $result->url;
    }

    public function downloadUrl(
        array $oss,
        string $path,
        string $filename,
        int $expiresIn
    ): string {
        $client = $this->client($oss);
        $asciiName = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'asset';
        $disposition = 'attachment; filename="' . addcslashes($asciiName, '"\\')
            . '"; filename*=UTF-8\'\'' . rawurlencode($filename);
        $result = $client->presign(
            new AliOss\Models\GetObjectRequest(
                bucket: (string) $oss['alibucket'],
                key: ltrim($path, '/'),
                responseContentDisposition: $disposition
            ),
            ['expires' => new \DateInterval('PT' . max(1, $expiresIn) . 'S')]
        );
        if (empty($result->url)) {
            StatusCode::ERR('生成OSS下载地址失败');
        }
        return (string) $result->url;
    }

    public function deleteObject(int $configUniacid, string $path): bool
    {
        return (bool) AliServer::delete($configUniacid, ltrim($path, '/'));
    }

    private function client(array $oss): AliOss\Client
    {
        $credentials = new AliOss\Credentials\StaticCredentialsProvider(
            (string) $oss['alikey'],
            (string) $oss['alisecret']
        );
        $config = AliOss\Config::loadDefault();
        $config->setCredentialsProvider($credentials);
        $config->setRegion((string) $oss['aliregion']);
        return new AliOss\Client($config);
    }
}
