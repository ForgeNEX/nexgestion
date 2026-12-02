<?php
/**
 * Reformas: sirve un adjunto (GET ?id=N[&descargar=1]) con su mime tras validar la
 * ruta con tec_ruta_subida(). Emite el cuerpo y corta (exit).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.ver', 'tec_reformas.gestionar'], ['GET']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$id = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT a.* FROM tec_orden_adjuntos a JOIN tec_ordenes o ON o.id = a.orden_id WHERE a.id = :id AND o.linea = :lin');
$st->execute([':id' => $id, ':lin' => 'reformas']);
$a = $st->fetch(PDO::FETCH_ASSOC);
$ruta = $a ? tec_ruta_subida('reformas', (string) $a['ruta']) : null;
if ($ruta === null) {
    http_response_code(404);
    return ['ok' => false, 'error' => 'Adjunto no encontrado.'];
}
$mime = (string) ($a['mime'] ?: 'application/octet-stream');
$inline = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'], true) && empty($_GET['descargar']);
while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($ruta));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
$nombre = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string) ($a['nombre'] ?: basename($ruta)));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nombre . '"');
readfile($ruta);
exit;
