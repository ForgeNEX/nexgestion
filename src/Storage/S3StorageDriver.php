<?php
namespace App\Storage;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;

final class S3StorageDriver implements StorageDriverInterface
{
    private ?S3Client $clientInstance = null;
    public function __construct(
        private string $bucket,
        private string $region,
        private string $accessKey,
        private string $secretKey,
        private string $prefix = '',
        private string $endpoint = ''
    ) {
    }

    public function storeUploadedFile(string $tmpPath, string $relativePath, bool $isUploadedFile): bool
    {
        if (!is_file($tmpPath)) return false;
        try {
            $this->client()->putObject([
                'Bucket' => $this->bucket,
                'Key' => $this->objectKey($relativePath),
                'SourceFile' => $tmpPath,
            ]);
            return true;
        } catch (AwsException) {
            return false;
        }
    }

    public function delete(string $relativePath): bool
    {
        try {
            $this->client()->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => $this->objectKey($relativePath),
            ]);
            return true;
        } catch (AwsException) {
            return false;
        }
    }

    public function exists(string $relativePath): bool
    {
        try {
            return $this->client()->doesObjectExist($this->bucket, $this->objectKey($relativePath));
        } catch (AwsException) {
            return false;
        }
    }

    public function resolveRead(string $relativePath, int $ttlSeconds = 300): array
    {
        try {
            $ttl = max(60, min(3600, $ttlSeconds));
            $cmd = $this->client()->getCommand('GetObject', [
                'Bucket' => $this->bucket,
                'Key' => $this->objectKey($relativePath),
            ]);
            $req = $this->client()->createPresignedRequest($cmd, '+' . $ttl . ' seconds');
            return ['mode' => 'url', 'url' => (string) $req->getUri()];
        } catch (AwsException) {
            return ['mode' => 'url', 'url' => ''];
        }
    }

    private function objectKey(string $relativePath): string
    {
        $path = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        $prefix = trim(str_replace('\\', '/', $this->prefix), '/');
        return $prefix !== '' ? ($prefix . '/' . $path) : $path;
    }

    private function client(): S3Client
    {
        if ($this->clientInstance instanceof S3Client) {
            return $this->clientInstance;
        }
        $cfg = [
            'version' => 'latest',
            'region' => $this->region,
            'credentials' => [
                'key' => $this->accessKey,
                'secret' => $this->secretKey,
            ],
        ];
        if ($this->endpoint !== '') {
            $cfg['endpoint'] = $this->endpoint;
            $cfg['use_path_style_endpoint'] = true;
        }
        $this->clientInstance = new S3Client($cfg);
        return $this->clientInstance;
    }
}
