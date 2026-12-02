<?php
/** Nóminas · Sirve el PDF de la gestoría adjunto a una nómina (GET id). */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_nominas.ver', 'hue_nominas.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}
$id = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT trabajador_id, periodo, pdf_ruta, pdf_nombre FROM hue_nominas WHERE id = :id');
$st->execute([':id' => $id]);
$n = $st->fetch(PDO::FETCH_ASSOC);
$abs = ($n && $n['pdf_ruta']) ? tec_ruta_subida('nominas', (string) $n['pdf_ruta']) : null;
if (!$abs) {
    http_response_code(404);
    return hue_admin_err('Esta nómina no tiene PDF adjunto.');
}
hue_admin_servir_fichero($abs, (string) ($n['pdf_nombre'] ?: ('nomina_' . $n['periodo'] . '.pdf')), 'application/pdf');
