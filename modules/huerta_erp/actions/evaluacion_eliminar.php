<?php
/** RRHH · Elimina una evaluación y sus objetivos. POST: id. */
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
$st = $pdo->prepare('SELECT COUNT(*) FROM hue_evaluaciones WHERE id = :id');
$st->execute([':id' => $id]);
if (!(int) $st->fetchColumn()) {
    return hue_admin_err('Evaluación no encontrada.');
}
$pdo->prepare('DELETE FROM hue_evaluacion_objetivos WHERE evaluacion_id = :id')->execute([':id' => $id]);
$pdo->prepare('DELETE FROM hue_evaluaciones WHERE id = :id')->execute([':id' => $id]);
return hue_admin_ok('Evaluación eliminada.');
