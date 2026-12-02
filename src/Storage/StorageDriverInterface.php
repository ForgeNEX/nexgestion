<?php
namespace App\Storage;

interface StorageDriverInterface
{
    public function storeUploadedFile(string $tmpPath, string $relativePath, bool $isUploadedFile): bool;

    public function delete(string $relativePath): bool;

    public function exists(string $relativePath): bool;

    /**
     * @return array{mode:string,path?:string,url?:string}
     */
    public function resolveRead(string $relativePath, int $ttlSeconds = 300): array;
}

