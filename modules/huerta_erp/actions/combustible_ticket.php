<?php
/** Sirve la foto/PDF del ticket de un repostaje (GET id). */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.ver', 'tec_vehiculos.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_lib.php';

$st = $pdo->prepare('SELECT ticket_path FROM tec_combustible WHERE id = :id');
$st->execute([':id' => (int) ($_GET['id'] ?? 0)]);
$rel = (string) ($st->fetchColumn() ?: '');
$ruta = $rel !== '' ? tec_ruta_subida('tickets', $rel) : null;
if ($ruta === null) {
    return ['ok' => false, 'error' => 'Ticket no encontrado.'];
}
$mime = function_exists('mime_content_type') ? (string) mime_content_type($ruta) : 'application/octet-stream';
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'application/pdf'], true)) {
    $mime = 'application/octet-stream';
}
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($ruta));
header('Content-Disposition: inline; filename="ticket-' . (int) ($_GET['id'] ?? 0) . '.' . pathinfo($ruta, PATHINFO_EXTENSION) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($ruta);
exit;
