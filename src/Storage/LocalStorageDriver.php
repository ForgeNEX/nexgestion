<?php
namespace App\Storage;

use RuntimeException;

final class LocalStorageDriver implements StorageDriverInterface
{
    public function __construct(private string $projectRoot)
    {
    }

    public function storeUploadedFile(string $tmpPath, string $relativePath, bool $isUploadedFile): bool
    {
        try {
            $absPath = $this->absolutePath($relativePath);
        } catch (RuntimeException) {
            return false;
        }
        $dir = dirname($absPath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        return $isUploadedFile ? move_uploaded_file($tmpPath, $absPath) : rename($tmpPath, $absPath);
    }

    public function delete(string $relativePath): bool
    {
        try {
            $absPath = $this->absolutePath($relativePath);
        } catch (RuntimeException) {
            return false;
        }
        return !is_file($absPath) || @unlink($absPath);
    }

    public function exists(string $relativePath): bool
    {
        try {
            return is_file($this->absolutePath($relativePath));
        } catch (RuntimeException) {
            return false;
        }
    }

    public function resolveRead(string $relativePath, int $ttlSeconds = 300): array
    {
        try {
            return ['mode' => 'path', 'path' => $this->absolutePath($relativePath)];
        } catch (RuntimeException) {
            return ['mode' => 'path', 'path' => ''];
        }
    }

    private function absolutePath(string $relativePath): string
    {
        $path = str_replace('\\', '/', trim($relativePath));
        $path = ltrim($path, '/');
        if ($path === '') {
            throw new RuntimeException('Ruta vacia');
        }

        $segments = explode('/', $path);
        $safeSegments = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                throw new RuntimeException('Traversal detectado');
            }
            $safeSegments[] = $segment;
        }
        if ($safeSegments === []) {
            throw new RuntimeException('Ruta invalida');
        }

        $normalizedRelative = implode(DIRECTORY_SEPARATOR, $safeSegments);
        $fullPath = $this->projectRoot . DIRECTORY_SEPARATOR . $normalizedRelative;
        $base = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $this->projectRoot), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $candidate = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        if (strpos($candidate, $base) !== 0) {
            throw new RuntimeException('Ruta fuera de la base');
        }
        return $candidate;
    }
}
