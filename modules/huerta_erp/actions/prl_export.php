<?php
/** Grupo Huerta · Export de formación PRL (CSV/XLS/PDF) con filtros. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_prl.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$where = '1=1'; $params = [];
$trab = (int)($_POST['trab'] ?? $_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND r.trabajador_id = ?'; $params[] = $trab; }
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if ($est !== '') { $where .= ' AND r.estado = ?'; $params[] = $est; }

$st = $pdo->prepare("SELECT r.*, t.nombre AS trab_nombre FROM hue_prl r
                     LEFT JOIN hue_trabajadores t ON t.id = r.trabajador_id
                     WHERE $where ORDER BY date(r.fecha_caducidad) IS NULL, date(r.fecha_caducidad) ASC");
$st->execute($params);
$rows = array_map(fn($r) => [
    $r['trab_nombre'] ?? '',
    $r['formacion'],
    hue_estados_prl()[$r['estado']]['label'] ?? $r['estado'],
    hue_date_es($r['fecha']),
    hue_date_es($r['fecha_caducidad']),
], $st->fetchAll());

hue_export_emit($fmt, 'formacion_prl', ['Trabajador', 'Formación', 'Estado', 'Fecha', 'Caducidad'], $rows, ['title' => 'Formación PRL']);
return;
