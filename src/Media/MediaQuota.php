<?php

declare(strict_types=1);

namespace App\Media;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/** Cuota física del repositorio uploads/media de un tenant. */
final class MediaQuota
{
    public function __construct(private readonly string $projectRoot, private readonly int $limitBytes)
    {
    }

    public static function fromEnvironment(string $projectRoot): self
    {
        $limit = function_exists('app_env') ? (int) app_env('MEDIA_MAX_STORAGE_BYTES', 0) : 0;
        return new self($projectRoot, max(0, $limit));
    }

    /** @return array{used_bytes:int,trash_bytes:int,trash_files:int,limit_bytes:int,remaining_bytes:int,percent:int} */
    public function usage(): array
    {
        $used = 0;
        $trash = 0;
        $trashFiles = 0;
        $root = $this->mediaRoot();
        $trashPrefix = rtrim($this->trashPath(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (is_dir($root)) {
            try {
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
                foreach ($iterator as $file) {
                    if (!$file instanceof SplFileInfo || !$file->isFile() || $file->isLink()) {
                        continue;
                    }
                    $size = max(0, (int) $file->getSize());
                    $used += $size;
                    if (str_starts_with($file->getPathname(), $trashPrefix)) {
                        $trash += $size;
                        ++$trashFiles;
                    }
                }
            } catch (Throwable) {
            }
        }
        $remaining = $this->limitBytes > 0 ? max(0, $this->limitBytes - $used) : 0;
        return [
            'used_bytes' => $used,
            'trash_bytes' => $trash,
            'trash_files' => $trashFiles,
            'limit_bytes' => $this->limitBytes,
            'remaining_bytes' => $remaining,
            'percent' => $this->limitBytes > 0 ? min(100, (int) round(($used / $this->limitBytes) * 100)) : 0,
        ];
    }

    public function accepts(int $incomingBytes): bool
    {
        return $this->limitBytes <= 0 || ($this->usage()['used_bytes'] + max(0, $incomingBytes)) <= $this->limitBytes;
    }

    /** @return array{files:int,bytes:int} */
    public function purgeTrash(): array
    {
        $path = $this->trashPath();
        if (!is_dir($path)) {
            return ['files' => 0, 'bytes' => 0];
        }
        $bytes = 0;
        $files = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            $pathname = $item->getPathname();
            if ($item->isLink() || $item->isFile()) {
                $bytes += max(0, (int) $item->getSize());
                $files += $item->isFile() ? 1 : 0;
                if (!@unlink($pathname)) {
                    throw new \RuntimeException('No se pudo vaciar un archivo de la papelera de Medios.');
                }
            } elseif ($item->isDir() && !@rmdir($pathname)) {
                throw new \RuntimeException('No se pudo vaciar una carpeta de la papelera de Medios.');
            }
        }
        return ['files' => $files, 'bytes' => $bytes];
    }

    private function mediaRoot(): string { return $this->projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'media'; }
    private function trashPath(): string { return $this->mediaRoot() . DIRECTORY_SEPARATOR . '.trash'; }
}
