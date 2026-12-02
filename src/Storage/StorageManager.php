<?php
namespace App\Storage;

use PDO;

final class StorageManager
{
    private ?StorageDriverInterface $driver = null;
    /** @var array<string,string> */
    private array $settings = [];

    public function __construct(private PDO $pdo, private string $projectRoot)
    {
    }

    public function driver(): StorageDriverInterface
    {
        if ($this->driver !== null) {
            return $this->driver;
        }
        $driver = strtolower(trim($this->cfg('STORAGE_DRIVER', 'storage_driver', 'local')));
        if ($driver === 's3') {
            $bucket = trim($this->cfg('STORAGE_S3_BUCKET', 'storage_s3_bucket', ''));
            $region = trim($this->cfg('STORAGE_S3_REGION', 'storage_s3_region', 'us-east-1'));
            $key = trim($this->cfg('STORAGE_S3_ACCESS_KEY', 'storage_s3_access_key', ''));
            $secret = $this->cfg('STORAGE_S3_SECRET_KEY', 'storage_s3_secret_key', '');
            $prefix = trim($this->cfg('STORAGE_S3_PREFIX', 'storage_s3_prefix', ''));
            $endpoint = trim($this->cfg('STORAGE_S3_ENDPOINT', 'storage_s3_endpoint', ''));
            if ($bucket !== '' && $key !== '' && $secret !== '') {
                $this->driver = new S3StorageDriver($bucket, $region, $key, $secret, $prefix, $endpoint);
                return $this->driver;
            }
        }
        $this->driver = new LocalStorageDriver($this->projectRoot);
        return $this->driver;
    }

    /**
     * @return array<string,string>
     */
    private function settings(): array
    {
        if ($this->settings !== []) {
            return $this->settings;
        }
        $keys = [
            'storage_driver',
            'storage_s3_bucket',
            'storage_s3_region',
            'storage_s3_access_key',
            'storage_s3_secret_key',
            'storage_s3_prefix',
            'storage_s3_endpoint',
        ];
        $in = implode(',', array_fill(0, count($keys), '?'));
        $stmt = $this->pdo->prepare("SELECT `key`, `value` FROM settings WHERE `key` IN ({$in})");
        foreach ($keys as $idx => $key) {
            $stmt->bindValue($idx + 1, $key);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $map = [];
        foreach ($rows as $row) {
            $k = trim((string) ($row['key'] ?? ''));
            if ($k === '') {
                continue;
            }
            $map[$k] = (string) ($row['value'] ?? '');
        }
        $this->settings = $map;
        return $this->settings;
    }

    private function cfg(string $envKey, string $settingKey, string $default): string
    {
        $envValue = null;
        if (function_exists('app_env')) {
            $envValue = app_env($envKey, null);
        } else {
            $raw = getenv($envKey);
            $envValue = $raw === false ? null : $raw;
        }
        if ($envValue !== null) {
            $envString = trim((string) $envValue);
            if ($envString !== '') {
                return $envString;
            }
        }

        $settings = $this->settings();
        $settingValue = trim((string) ($settings[$settingKey] ?? ''));
        if ($settingValue !== '') {
            return $settingValue;
        }
        return $default;
    }
}
