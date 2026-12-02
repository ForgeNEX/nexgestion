<?php
/** RRHH · Elimina un documento del trabajador (fila + fichero). POST: id. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_rrhh.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}
$id = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT id, nombre, ruta FROM hue_rrhh_documentos WHERE id = :id');
$st->execute([':id' => $id]);
$doc = $st->fetch(PDO::FETCH_ASSOC);
if (!$doc) {
    return hue_admin_err('Documento no encontrado.');
}
$pdo->prepare('DELETE FROM hue_rrhh_documentos WHERE id = :id')->execute([':id' => $id]);
$abs = tec_ruta_subida('rrhh', (string) $doc['ruta']);
if ($abs) {
    @unlink($abs);
}
return hue_admin_ok('Documento «' . $doc['nombre'] . '» eliminado.');
