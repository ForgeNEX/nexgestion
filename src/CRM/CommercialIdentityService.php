<?php
declare(strict_types=1);

namespace App\CRM;

use App\Media\MediaLibrary;
use PDO;
use Throwable;

/** Writes generated and private-photo commercial identities for CRM records. */
final class CommercialIdentityService
{
    private const MAX_IMAGE_SIZE = 5 * 1024 * 1024;
    /** Las fotos de avatar no necesitan conservar resolución de cámara. */
    private const OPTIMIZE_FROM_BYTES = 900 * 1024;
    private const OPTIMIZED_MAX_DIMENSION = 1600;

    /** @param array<string,mixed> $input @param array<string,mixed>|null $file */
    public static function update(PDO $pdo, string $entityType, int $entityId, int $actorUserId, array $input, ?array $file = null): array
    {
        $entityType = strtolower(trim($entityType));
        if (!CommercialIdentity::supportsEntity($entityType) || $entityId <= 0 || $actorUserId <= 0) return ['ok' => false, 'error' => 'Identidad comercial no válida.'];
        $table = $entityType === 'client' ? 'clients' : 'prospects';
        $find = $pdo->prepare("SELECT id, name, avatar_style, avatar_seed, avatar_media_id FROM {$table} WHERE id = :id LIMIT 1");
        $find->execute([':id' => $entityId]);
        $current = $find->fetch(PDO::FETCH_ASSOC);
        if (!is_array($current)) return ['ok' => false, 'error' => 'La entidad comercial ya no existe.'];

        $before = CommercialIdentity::fromRow($entityType, $current);
        $style = CommercialIdentity::normalizeStyle((string) ($input['avatar_style'] ?? $before['style']));
        $seed = CommercialIdentity::seedFor($entityType, $entityId, (string) ($current['name'] ?? ''));
        // Las altas/ediciones comerciales incluyen siempre el selector de estilo.
        // Su presencia no significa que el usuario quiera retirar una foto existente.
        $action = strtolower(trim((string) ($input['avatar_action'] ?? 'keep')));
        $uploaded = null;
        if (is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $prepared = self::preparePhotoUpload($file);
            if (!($prepared['ok'] ?? false) || !is_array($prepared['file'] ?? null)) {
                return ['ok' => false, 'error' => (string) ($prepared['error'] ?? 'No se pudo preparar la foto.')];
            }
            $media = new MediaLibrary($pdo, dirname(__DIR__, 2));
            try {
                $result = $media->upload($prepared['file'], [
                    'uploaded_by' => $actorUserId,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'access_scope' => 'entity',
                    'max_size' => self::MAX_IMAGE_SIZE,
                    'allow_local_tmp' => !empty($prepared['allow_local_tmp']),
                ]);
            } finally {
                $temporaryPath = (string) ($prepared['temporary_path'] ?? '');
                if ($temporaryPath !== '' && is_file($temporaryPath)) @unlink($temporaryPath);
            }
            if (!($result['ok'] ?? false) || !is_array($result['media'] ?? null)) return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo guardar la foto.')];
            $uploaded = $result['media'];
            if (!str_starts_with(strtolower((string) ($uploaded['mime_type'] ?? '')), 'image/')) {
                $media->delete((int) ($uploaded['id'] ?? 0));
                return ['ok' => false, 'error' => 'La foto debe ser una imagen.'];
            }
        }
        $newMediaId = is_array($uploaded) ? (int) ($uploaded['id'] ?? 0) : (in_array($action, ['preset', 'remove_photo'], true) ? 0 : $before['media_id']);
        $ownsTransaction = !$pdo->inTransaction();
        try {
            if ($ownsTransaction) $pdo->beginTransaction();
            $update = $pdo->prepare("UPDATE {$table} SET avatar_style = :style, avatar_seed = :seed, avatar_media_id = :media_id WHERE id = :id");
            $update->execute([':style' => $style, ':seed' => $seed, ':media_id' => $newMediaId > 0 ? $newMediaId : null, ':id' => $entityId]);
            if ($ownsTransaction) $pdo->commit();
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            if (is_array($uploaded)) (new MediaLibrary($pdo, dirname(__DIR__, 2)))->delete((int) ($uploaded['id'] ?? 0));
            return ['ok' => false, 'error' => 'No se pudo actualizar la identidad comercial.'];
        }
        if ($before['media_id'] > 0 && $before['media_id'] !== $newMediaId) self::deleteReplacedPhoto($pdo, $entityType, $entityId, $before['media_id']);
        return ['ok' => true, 'error' => null, 'identity' => ['style' => $style, 'seed' => $seed, 'media_id' => $newMediaId]];
    }

    private static function deleteReplacedPhoto(PDO $pdo, string $entityType, int $entityId, int $mediaId): void
    {
        $media = new MediaLibrary($pdo, dirname(__DIR__, 2));
        $row = $media->findById($mediaId);
        if (is_array($row) && strtolower(trim((string) ($row['entity_type'] ?? ''))) === $entityType && (int) ($row['entity_id'] ?? 0) === $entityId) $media->delete($mediaId);
    }

    /**
     * Re-codifica fotos grandes antes de que entren en la biblioteca. GIF se
     * conserva porque GD no puede garantizar que una animación sobreviva.
     *
     * @param array<string,mixed> $file
     * @return array{ok:bool,file?:array<string,mixed>,allow_local_tmp?:bool,temporary_path?:string,error?:string}
     */
    private static function preparePhotoUpload(array $file): array
    {
        $size = (int) ($file['size'] ?? 0);
        $tmpName = trim((string) ($file['tmp_name'] ?? ''));
        // La optimización reduce almacenamiento, no relaja el límite contractual
        // de subida: un fichero mayor de 5 MB debe seguir ser rechazado.
        if ($size <= self::OPTIMIZE_FROM_BYTES || $size > self::MAX_IMAGE_SIZE || $tmpName === '' || !is_file($tmpName)) {
            return ['ok' => true, 'file' => $file];
        }
        if (!function_exists('getimagesize') || !function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) {
            return ['ok' => true, 'file' => $file];
        }

        $imageInfo = @getimagesize($tmpName);
        $mime = strtolower(trim((string) ($imageInfo['mime'] ?? '')));
        $create = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? 'imagecreatefromjpeg' : null,
            'image/png' => function_exists('imagecreatefrompng') ? 'imagecreatefrompng' : null,
            'image/webp' => function_exists('imagecreatefromwebp') ? 'imagecreatefromwebp' : null,
            default => null,
        };
        if ($create === null) {
            return ['ok' => true, 'file' => $file];
        }

        $source = @$create($tmpName);
        if ($source === false) {
            return ['ok' => true, 'file' => $file];
        }
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        if ($sourceWidth <= 0 || $sourceHeight <= 0) {
            imagedestroy($source);
            return ['ok' => true, 'file' => $file];
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'crm-avatar-');
        if ($temporaryPath === false) {
            imagedestroy($source);
            return ['ok' => true, 'file' => $file];
        }
        $bestSize = null;
        try {
            $scale = min(1.0, self::OPTIMIZED_MAX_DIMENSION / max($sourceWidth, $sourceHeight));
            for ($attempt = 0; $attempt < 6; $attempt++) {
                $width = max(1, (int) round($sourceWidth * $scale));
                $height = max(1, (int) round($sourceHeight * $scale));
                $canvas = imagecreatetruecolor($width, $height);
                imagealphablending($canvas, false);
                imagesavealpha($canvas, true);
                imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
                imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);
                $quality = max(50, 82 - ($attempt * 6));
                $written = @imagewebp($canvas, $temporaryPath, $quality);
                imagedestroy($canvas);
                $bestSize = $written && is_file($temporaryPath) ? (int) filesize($temporaryPath) : null;
                if ($bestSize !== null && $bestSize <= self::OPTIMIZE_FROM_BYTES) break;
                $scale *= 0.72;
            }
        } finally {
            imagedestroy($source);
        }
        if ($bestSize === null || $bestSize <= 0) {
            @unlink($temporaryPath);
            return ['ok' => true, 'file' => $file];
        }
        $baseName = pathinfo((string) ($file['name'] ?? 'avatar'), PATHINFO_FILENAME);
        $baseName = $baseName !== '' ? $baseName : 'avatar';
        return [
            'ok' => true,
            'file' => array_replace($file, [
                'tmp_name' => $temporaryPath,
                'name' => $baseName . '.webp',
                'type' => 'image/webp',
                'size' => $bestSize,
                'error' => UPLOAD_ERR_OK,
            ]),
            'allow_local_tmp' => true,
            'temporary_path' => $temporaryPath,
        ];
    }
}
