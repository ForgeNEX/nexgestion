<?php
/** RRHH · Sirve un documento del trabajador (GET id). PDF/imagen inline, resto como descarga. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_rrhh.ver', 'hue_rrhh.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}
$id = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT nombre, ruta, fichero, mime FROM hue_rrhh_documentos WHERE id = :id');
$st->execute([':id' => $id]);
$doc = $st->fetch(PDO::FETCH_ASSOC);
$abs = $doc ? tec_ruta_subida('rrhh', (string) $doc['ruta']) : null;
if (!$doc || !$abs) {
    http_response_code(404);
    return hue_admin_err('Documento no encontrado.');
}
$ext = strtolower((string) pathinfo((string) $doc['ruta'], PATHINFO_EXTENSION));
$nombre = (string) ($doc['fichero'] ?: ($doc['nombre'] . '.' . $ext));
hue_admin_servir_fichero($abs, $nombre, (string) $doc['mime']);
