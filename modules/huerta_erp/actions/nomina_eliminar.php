<?php
/** Nóminas · Elimina una nómina (y su PDF). POST: id. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_nominas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}
$id = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT id, trabajador_id, periodo, pdf_ruta FROM hue_nominas WHERE id = :id');
$st->execute([':id' => $id]);
$n = $st->fetch(PDO::FETCH_ASSOC);
if (!$n) {
    return hue_admin_err('Nómina no encontrada.');
}
$pdo->prepare('DELETE FROM hue_nominas WHERE id = :id')->execute([':id' => $id]);
if (!empty($n['pdf_ruta'])) {
    $abs = tec_ruta_subida('nominas', (string) $n['pdf_ruta']);
    if ($abs) {
        @unlink($abs);
    }
}
$t = hue_admin_trabajador($pdo, (int) $n['trabajador_id']);
return hue_admin_ok('Nómina de ' . ($t['nombre'] ?? 'trabajador') . ' (' . hue_admin_mes_label((string) $n['periodo']) . ') eliminada.');
