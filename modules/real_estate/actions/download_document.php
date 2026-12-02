<?php
/**
 * Sirve un documento interno del inmueble tras validar sesión y permisos.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$documentId = (int) ($_GET['document_id'] ?? 0);
if ($documentId <= 0) {
    http_response_code(400);
    echo 'Documento no válido.';
    exit;
}

try {
    $stmt = $pdo->prepare('
        SELECT d.label, i.image_path, i.media_kind, i.is_public
        FROM mod_re_property_documents d
        INNER JOIN mod_re_images i ON i.id = d.media_id
        WHERE d.id = :id AND i.media_kind = \'document\' AND i.is_public = 0
        LIMIT 1
    ');
    $stmt->execute([':id' => $documentId]);
    $document = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$document) {
        http_response_code(404);
        echo 'Documento no encontrado.';
        exit;
    }

    $rootPath = realpath(__DIR__ . '/../../../');
    $mediaRoot = $rootPath ? realpath($rootPath . '/uploads/media/real_estate') : false;
    $relativePath = ltrim(str_replace('\\', '/', (string) ($document['image_path'] ?? '')), '/');
    $absolutePath = $rootPath ? realpath($rootPath . '/' . $relativePath) : false;
    if (!$rootPath || !$mediaRoot || !$absolutePath || !str_starts_with($absolutePath, $mediaRoot . DIRECTORY_SEPARATOR) || !is_file($absolutePath)) {
        http_response_code(404);
        echo 'Archivo no disponible.';
        exit;
    }

    $label = trim((string) ($document['label'] ?? 'documento'));
    $extension = strtolower((string) pathinfo($absolutePath, PATHINFO_EXTENSION));
    $filename = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $label) ?: 'documento';
    if ($extension !== '') {
        $filename .= '.' . $extension;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($absolutePath) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . str_replace('"', '', $filename) . '"');
    header('Content-Length: ' . (string) filesize($absolutePath));
    readfile($absolutePath);
    exit;
} catch (Throwable $e) {
    error_log('Error downloading real_estate document: ' . $e->getMessage());
    http_response_code(500);
    echo 'No se pudo abrir el documento.';
    exit;
}
