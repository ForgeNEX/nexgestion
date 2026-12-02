<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
// This action outputs JSON directly for use with fetch()
header('Content-Type: application/json; charset=utf-8');

$colId = (int)($_POST['colaborador_id'] ?? 0);
if ($colId <= 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de colaborador no válido.']);
    exit;
}

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $errMsg = match ($_FILES['file']['error'] ?? -1) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el tamaño máximo permitido.',
        UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo.',
        default => 'Error al subir el archivo.',
    };
    echo json_encode(['ok' => false, 'error' => $errMsg]);
    exit;
}

$file = $_FILES['file'];
$allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$mime = mime_content_type($file['tmp_name']);

if (!in_array($mime, $allowedMimes, true)) {
    echo json_encode(['ok' => false, 'error' => 'Solo se permiten imágenes (JPEG, PNG, GIF, WEBP).']);
    exit;
}

$extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
$ext    = $extMap[$mime];

// Resolve uploads directory relative to the CRM root (3 levels up from this file)
$crmRoot = dirname(__DIR__, 3);
$dir     = $crmRoot . '/uploads/media/colaboradores/' . $colId . '/';

if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    echo json_encode(['ok' => false, 'error' => 'No se pudo crear el directorio de subida.']);
    exit;
}

$filename = 'foto_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$path     = $dir . $filename;

if (!move_uploaded_file($file['tmp_name'], $path)) {
    echo json_encode(['ok' => false, 'error' => 'Error al guardar el archivo en el servidor.']);
    exit;
}

$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\');
$crmPath = rtrim(str_replace(str_replace('\\', '/', $docRoot), '', str_replace('\\', '/', $crmRoot)), '/');
$url     = $scheme . '://' . $host . $crmPath . '/uploads/media/colaboradores/' . $colId . '/' . $filename;

// Attempt to index in core_media (best-effort)
try {
    $st = $pdo->prepare("
        INSERT INTO core_media (filename, path, mime_type, access_scope, entity_type, entity_id, created_at)
        VALUES (?, ?, ?, 'private', 'colaboradores', ?, NOW())
    ");
    $st->execute([$filename, $url, $mime, $colId]);
} catch (Throwable $e) {
    // core_media may not exist or have different schema — silently ignored
}

echo json_encode(['ok' => true, 'url' => $url]);
exit;
