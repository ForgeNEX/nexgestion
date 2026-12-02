<?php
// modules/recursos_humanos/actions/rrhh_file.php - Sirve un fichero de storage/uploads
// GET · permiso rrhh_empleados.ver · ?path=<relativo> · emite el fichero y exit.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.ver'], ['GET']);
if (!$g['ok']) return $g;

$rel = trim((string)($_GET['path'] ?? ''));
$notFound = static function (string $msg): void {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
};

if ($rel === '' || str_contains($rel, '..') || str_starts_with($rel, '/') || str_contains($rel, "\0")) {
    $notFound('Ruta no válida.');
    exit;
}

$base = realpath(rrhh_storage_dir());
$abs  = $base !== false ? realpath($base . '/' . $rel) : false;
// El fichero debe existir y quedar DENTRO de storage/uploads (sin escapes por symlink)
if ($base === false || $abs === false || !is_file($abs) || strncmp($abs, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) !== 0) {
    $notFound('Fichero no encontrado.');
    exit;
}

$ext = strtolower((string)pathinfo($abs, PATHINFO_EXTENSION));
$mimeMap = [
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
    'gif' => 'image/gif', 'pdf' => 'application/pdf', 'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'csv' => 'text/csv', 'txt' => 'text/plain',
];
$mime = $mimeMap[$ext] ?? null;
if ($mime === null && function_exists('finfo_open')) {
    $fi = @finfo_open(FILEINFO_MIME_TYPE);
    if ($fi) { $det = @finfo_file($fi, $abs); if (is_string($det) && $det !== '') $mime = $det; @finfo_close($fi); }
}
$mime = $mime ?: 'application/octet-stream';

$inline = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'], true);
$nombre = basename($abs);

while (ob_get_level() > 0) { @ob_end_clean(); }
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($abs));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $nombre) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($abs);
exit;
