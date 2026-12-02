<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
// Outputs JSON directly for use with fetch()
header('Content-Type: application/json; charset=utf-8');

$colId = (int)($_POST['colaborador_id'] ?? 0);
if ($colId <= 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de colaborador no válido.']);
    exit;
}

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $errMsg = match ($_FILES['file']['error'] ?? -1) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el tamaño máximo permitido.',
        UPLOAD_ERR_NO_FILE                        => 'No se seleccionó ningún archivo.',
        default                                   => 'Error al subir el archivo.',
    };
    echo json_encode(['ok' => false, 'error' => $errMsg]);
    exit;
}

$file = $_FILES['file'];
$mime = mime_content_type($file['tmp_name']);

if ($mime !== 'application/pdf') {
    echo json_encode(['ok' => false, 'error' => 'Solo se permiten archivos PDF.']);
    exit;
}

// Resolve uploads directory — 3 levels up from this file (modules/colaboradores/actions/)
$crmRoot = dirname(__DIR__, 3);
$dir     = $crmRoot . '/uploads/media/colaboradores/' . $colId . '/contratos/';

if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    echo json_encode(['ok' => false, 'error' => 'No se pudo crear el directorio de subida.']);
    exit;
}

$baseName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
$baseName = substr($baseName ?: 'contrato', 0, 60);
$filename = 'contrato_' . date('Ymd') . '_' . bin2hex(random_bytes(4)) . '_' . $baseName . '.pdf';
$path     = $dir . $filename;

if (!move_uploaded_file($file['tmp_name'], $path)) {
    echo json_encode(['ok' => false, 'error' => 'Error al guardar el archivo en el servidor.']);
    exit;
}

// Build public URL
$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\');
$crmPath = rtrim(str_replace(str_replace('\\', '/', $docRoot), '', str_replace('\\', '/', $crmRoot)), '/');
$url     = $scheme . '://' . $host . $crmPath . '/uploads/media/colaboradores/' . $colId . '/contratos/' . $filename;

// Index in core_media (best-effort — silently ignored if table absent/different schema)
try {
    $st = $pdo->prepare("
        INSERT INTO core_media (filename, path, mime_type, access_scope, entity_type, entity_id, created_at)
        VALUES (?, ?, 'application/pdf', 'private', 'colaboradores', ?, NOW())
    ");
    $st->execute([$filename, $url, $colId]);
} catch (Throwable $e) {}

echo json_encode(['ok' => true, 'url' => $url, 'filename' => $filename]);
exit;
