<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Media;

use PDO;
use Throwable;
use App\Storage\StorageManager;
use App\Storage\StorageDriverInterface;

final class MediaLibrary
{
    private const DEFAULT_MAX_SIZE = 10485760; // 10 MB

    /** @var array<string, bool> */
    private const ALLOWED_MIME = [
        'application/pdf' => true,
        'application/zip' => true,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => true,
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => true,
        'application/msword' => true,
        'application/vnd.ms-excel' => true,
        'image/jpeg' => true,
        'image/png' => true,
        'image/gif' => true,
        'image/webp' => true,
        'text/plain' => true,
        'text/csv' => true,
    ];

    public function __construct(
        private PDO $pdo,
        private string $projectRoot
    ) {}

    private ?StorageDriverInterface $storageDriver = null;

    /**
     * @param array<string,mixed> $file
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function upload(array $file, array $options = []): array
    {
        $uploadedBy = (int) ($options['uploaded_by'] ?? 0);
        if ($uploadedBy <= 0) {
            return ['ok' => false, 'error' => 'Usuario de subida inválido.'];
        }

        $tmpFile = trim((string) ($file['tmp_name'] ?? ''));
        $originalName = trim((string) ($file['name'] ?? ''));
        $fileError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $size = (int) ($file['size'] ?? 0);
        $allowLocalTmp = ((bool) ($options['allow_local_tmp'] ?? false)) === true;

        if ($fileError !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Archivo no subido correctamente.'];
        }
        if ($tmpFile === '' || (!$allowLocalTmp && !is_uploaded_file($tmpFile)) || ($allowLocalTmp && !is_file($tmpFile))) {
            return ['ok' => false, 'error' => 'Archivo temporal inválido.'];
        }

        $maxSize = (int) ($options['max_size'] ?? self::DEFAULT_MAX_SIZE);
        if ($maxSize <= 0) {
            $maxSize = self::DEFAULT_MAX_SIZE;
        }
        if ($size <= 0 || $size > $maxSize) {
            return ['ok' => false, 'error' => 'El tamaño del archivo excede el máximo permitido.'];
        }
        $quota = MediaQuota::fromEnvironment($this->projectRoot);
        if (!$quota->accepts($size)) {
            return ['ok' => false, 'error' => 'No hay espacio disponible en la cuota de Medios. Vacía la papelera o solicita más capacidad.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower(trim((string) $finfo->file($tmpFile)));
        if ($detectedMime === '' || !isset(self::ALLOWED_MIME[$detectedMime])) {
            return ['ok' => false, 'error' => 'Tipo MIME no permitido.'];
        }

        $entityType = trim((string) ($options['entity_type'] ?? ''));
        $entityId = (int) ($options['entity_id'] ?? 0);
        $accessScope = strtolower(trim((string) ($options['access_scope'] ?? 'owner_admin')));
        if (!in_array($accessScope, ['owner_admin', 'entity', 'public'], true)) {
            $accessScope = 'owner_admin';
        }

        $safeBase = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($originalName, PATHINFO_FILENAME));
        $safeBase = trim((string) $safeBase, '._-');
        if ($safeBase === '') {
            $safeBase = 'media';
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($extension === '') {
            $extension = $this->extensionFromMime($detectedMime);
        }
        if ($extension === '') {
            $extension = 'bin';
        }

        $year = date('Y');
        $month = date('m');
        $relativeDir = 'uploads/media/' . $year . '/' . $month;
        // Algunos contextos (por ejemplo, un expediente elFinder) requieren
        // una carpeta estable. Solo se aceptan segmentos seguros y siempre
        // dentro de uploads/media, por lo que no se abre una vía de traversal.
        $requestedDir = trim(str_replace('\\', '/', (string) ($options['relative_dir'] ?? '')), '/');
        if ($requestedDir !== '') {
            $segments = array_values(array_filter(explode('/', $requestedDir), static fn(string $part): bool => $part !== ''));
            $safe = $segments !== [];
            foreach ($segments as $segment) {
                if (preg_match('/^[A-Za-z0-9_-]{1,80}$/', $segment) !== 1) {
                    $safe = false;
                    break;
                }
            }
            if (!$safe || !str_starts_with($requestedDir . '/', 'uploads/media/')) {
                return ['ok' => false, 'error' => 'Carpeta de destino no permitida.'];
            }
            $relativeDir = $requestedDir;
        }

        $storedName = $safeBase . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $extension;
        $relativePath = $relativeDir . '/' . $storedName;
        $absolutePath = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        $moved = $this->storageDriver()->storeUploadedFile($tmpFile, $relativePath, !$allowLocalTmp);
        if (!$moved) {
            return ['ok' => false, 'error' => 'No se pudo guardar el archivo en storage.'];
        }

        $thumbnailRelative = null;
        if ($this->isImageMime($detectedMime) && $this->storageDriver() instanceof \App\Storage\LocalStorageDriver) {
            $thumbnailRelative = $this->generateThumbnail($absolutePath, $relativeDir, $storedName, $detectedMime);
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO core_media (
                    filename, original_name, mime_type, size, path, thumbnail_path,
                    uploaded_by, entity_type, entity_id, access_scope
                ) VALUES (
                    :filename, :original_name, :mime_type, :size, :path, :thumbnail_path,
                    :uploaded_by, :entity_type, :entity_id, :access_scope
                )
            ");
            $stmt->execute([
                ':filename' => $storedName,
                ':original_name' => mb_substr($originalName !== '' ? $originalName : $storedName, 0, 255, 'UTF-8'),
                ':mime_type' => $detectedMime,
                ':size' => $size,
                ':path' => $relativePath,
                ':thumbnail_path' => $thumbnailRelative,
                ':uploaded_by' => $uploadedBy,
                ':entity_type' => $entityType !== '' ? mb_substr($entityType, 0, 80, 'UTF-8') : null,
                ':entity_id' => $entityId > 0 ? $entityId : null,
                ':access_scope' => $accessScope,
            ]);
            $mediaId = (int) $this->pdo->lastInsertId();
        } catch (Throwable $e) {
            $this->storageDriver()->delete($relativePath);
            if ($thumbnailRelative !== null) {
                $this->storageDriver()->delete($thumbnailRelative);
            }
            return ['ok' => false, 'error' => 'No se pudo registrar el archivo en la base de datos.'];
        }

        $row = $this->findById($mediaId);
        return ['ok' => true, 'media' => $row];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM core_media WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public function listByEntity(string $entityType, int $entityId, int $limit = 100): array
    {
        $entityType = trim($entityType);
        if ($entityType === '' || $entityId <= 0) {
            return [];
        }
        if ($limit < 1) {
            $limit = 1;
        } elseif ($limit > 500) {
            $limit = 500;
        }
        try {
            $stmt = $this->pdo->prepare("
                SELECT *
                FROM core_media
                WHERE entity_type = :entity_type
                  AND entity_id = :entity_id
                ORDER BY created_at DESC, id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':entity_type', $entityType);
            $stmt->bindValue(':entity_id', $entityId, PDO::PARAM_INT);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Desvincula un medio de una entidad sin eliminar el archivo físico.
     *
     * @return array<string,mixed>
     */
    public function unlinkFromEntity(int $mediaId, string $entityType, int $entityId): array
    {
        if ($mediaId <= 0 || trim($entityType) === '' || $entityId <= 0) {
            return ['ok' => false, 'error' => 'Medio y entidad no válidos.', 'status' => 422];
        }

        $media = $this->findById($mediaId);
        if (!is_array($media)) {
            return ['ok' => false, 'error' => 'Medio no encontrado.', 'status' => 404];
        }

        $entityType = strtolower(trim($entityType));
        $changed = 0;
        try {
            $this->pdo->beginTransaction();

            if (
                strtolower(trim((string) ($media['entity_type'] ?? ''))) === $entityType
                && (int) ($media['entity_id'] ?? 0) === $entityId
            ) {
                $stmt = $this->pdo->prepare('UPDATE core_media SET entity_type = NULL, entity_id = NULL WHERE id = :id');
                $stmt->execute([':id' => $mediaId]);
                $changed += (int) $stmt->rowCount();
            }

            if ($entityType === 'note') {
                if ($this->tableExists('core_note_media_links')) {
                    $stmt = $this->pdo->prepare('DELETE FROM core_note_media_links WHERE note_id = :entity_id AND media_id = :media_id');
                    $stmt->execute([':entity_id' => $entityId, ':media_id' => $mediaId]);
                    $changed += (int) $stmt->rowCount();
                }
                if ($this->columnExists('core_notes', 'media_id')) {
                    $stmt = $this->pdo->prepare('UPDATE core_notes SET media_id = NULL WHERE id = :entity_id AND media_id = :media_id');
                    $stmt->execute([':entity_id' => $entityId, ':media_id' => $mediaId]);
                    $changed += (int) $stmt->rowCount();
                }
            } elseif ($entityType === 'task' && $this->columnExists('tasks', 'media_id')) {
                $stmt = $this->pdo->prepare('UPDATE tasks SET media_id = NULL WHERE id = :entity_id AND media_id = :media_id');
                $stmt->execute([':entity_id' => $entityId, ':media_id' => $mediaId]);
                $changed += (int) $stmt->rowCount();
            } elseif ($entityType === 'client_note' && $this->columnExists('client_notes', 'media_id')) {
                $stmt = $this->pdo->prepare('UPDATE client_notes SET media_id = NULL WHERE id = :entity_id AND media_id = :media_id');
                $stmt->execute([':entity_id' => $entityId, ':media_id' => $mediaId]);
                $changed += (int) $stmt->rowCount();
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'No se pudo desvincular el medio.', 'status' => 500];
        }

        $media = $this->findById($mediaId) ?? $media;
        return [
            'ok' => true,
            'status' => 200,
            'changed' => $changed > 0,
            'media' => $media,
        ];
    }

    /**
     * Elimina un medio del catálogo, sus referencias conocidas y el storage.
     *
     * @return array<string,mixed>
     */
    public function delete(int $mediaId): array
    {
        if ($mediaId <= 0) {
            return ['ok' => false, 'error' => 'Medio no válido.', 'status' => 422];
        }

        $media = $this->findById($mediaId);
        if (!is_array($media)) {
            return ['ok' => false, 'error' => 'Medio no encontrado.', 'status' => 404];
        }

        $paths = array_values(array_unique(array_filter([
            trim((string) ($media['path'] ?? '')),
            trim((string) ($media['thumbnail_path'] ?? '')),
        ])));
        foreach ($paths as $path) {
            if (!$this->deletePath($path)) {
                return ['ok' => false, 'error' => 'No se pudo eliminar el archivo del storage.', 'status' => 500];
            }
        }

        try {
            $this->pdo->beginTransaction();
            $this->clearReferences($mediaId);
            $stmt = $this->pdo->prepare('DELETE FROM core_media WHERE id = :id');
            $stmt->execute([':id' => $mediaId]);
            if ((int) $stmt->rowCount() === 0) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'El medio ya no existe en el catálogo.', 'status' => 404];
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'No se pudo eliminar el registro del medio.', 'status' => 500];
        }

        return ['ok' => true, 'status' => 200, 'media' => $media];
    }

    /**
     * @param array<string,mixed> $mediaRow
     */
    public function canView(array $mediaRow, int $viewerUserId, bool $isAdminGroup, bool $hasEntityAccess = false): bool
    {
        if ($isAdminGroup) {
            return true;
        }

        $scope = strtolower(trim((string) ($mediaRow['access_scope'] ?? 'owner_admin')));
        $owner = (int) ($mediaRow['uploaded_by'] ?? 0);
        if ($owner > 0 && $viewerUserId > 0 && $owner === $viewerUserId) {
            return true;
        }

        if ($scope === 'public') {
            return true;
        }
        if ($scope === 'entity' && $hasEntityAccess) {
            return true;
        }

        return false;
    }

    private function extensionFromMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
            'application/zip' => 'zip',
            default => '',
        };
    }

    private function isImageMime(string $mime): bool
    {
        return str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml';
    }

    public function deletePath(string $relativePath): bool
    {
        try {
            return $this->storageDriver()->delete($relativePath);
        } catch (Throwable $e) {
            return false;
        }
    }

    private function clearReferences(int $mediaId): void
    {
        if ($this->tableExists('core_note_media_links')) {
            $this->pdo->prepare('DELETE FROM core_note_media_links WHERE media_id = :media_id')->execute([':media_id' => $mediaId]);
        }
        foreach ([['core_notes', 'id'], ['tasks', 'id'], ['client_notes', 'id']] as [$table, $idColumn]) {
            if (!$this->columnExists($table, 'media_id')) {
                continue;
            }
            $this->pdo->prepare("UPDATE {$table} SET media_id = NULL WHERE media_id = :media_id")
                ->execute([':media_id' => $mediaId]);
        }
    }

    private function tableExists(string $table): bool
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
            return false;
        }
        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                $stmt->execute([':name' => $table]);
                return (bool) $stmt->fetchColumn();
            }
            $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name LIMIT 1');
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1 || preg_match('/^[A-Za-z0-9_]+$/', $column) !== 1) {
            return false;
        }
        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query("PRAGMA table_info({$table})");
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    if ((string) ($row['name'] ?? '') === $column) {
                        return true;
                    }
                }
                return false;
            }
            $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name LIMIT 1');
            $stmt->execute([':table_name' => $table, ':column_name' => $column]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * @return array{mode:string,path?:string,url?:string}
     */
    public function resolveRead(string $relativePath, int $ttlSeconds = 300): array
    {
        return $this->storageDriver()->resolveRead($relativePath, $ttlSeconds);
    }

    private function storageDriver(): StorageDriverInterface
    {
        if ($this->storageDriver !== null) {
            return $this->storageDriver;
        }
        $manager = new StorageManager($this->pdo, $this->projectRoot);
        $this->storageDriver = $manager->driver();
        return $this->storageDriver;
    }

    private function generateThumbnail(string $absolutePath, string $relativeDir, string $storedName, string $mime): ?string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }

        $source = null;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $source = @imagecreatefromjpeg($absolutePath);
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $source = @imagecreatefrompng($absolutePath);
        } elseif ($mime === 'image/gif' && function_exists('imagecreatefromgif')) {
            $source = @imagecreatefromgif($absolutePath);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $source = @imagecreatefromwebp($absolutePath);
        }

        if (!$source) {
            return null;
        }

        $srcW = (int) imagesx($source);
        $srcH = (int) imagesy($source);
        if ($srcW <= 0 || $srcH <= 0) {
            imagedestroy($source);
            return null;
        }

        $maxW = 320;
        $maxH = 320;
        $ratio = min($maxW / $srcW, $maxH / $srcH, 1.0);
        $dstW = max(1, (int) floor($srcW * $ratio));
        $dstH = max(1, (int) floor($srcH * $ratio));

        $thumb = imagecreatetruecolor($dstW, $dstH);
        if (!$thumb) {
            imagedestroy($source);
            return null;
        }
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        $transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
        imagefilledrectangle($thumb, 0, 0, $dstW, $dstH, $transparent);

        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        $thumbName = 'thumb_' . $storedName . '.jpg';
        $thumbRelative = $relativeDir . '/' . $thumbName;
        $thumbAbs = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $thumbRelative);
        $ok = imagejpeg($thumb, $thumbAbs, 85);

        imagedestroy($thumb);
        imagedestroy($source);

        return $ok ? $thumbRelative : null;
    }
}
