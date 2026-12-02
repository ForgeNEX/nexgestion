<?php
/** NEX Obras · gob_rrhh · Export de formación PRL (CSV/XLS/PDF) con filtros. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_prl.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$where = '1=1'; $params = [];
$trab = (int)($_POST['trab'] ?? $_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND r.trabajador_id = ?'; $params[] = $trab; }
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if ($est !== '') { $where .= ' AND r.estado = ?'; $params[] = $est; }

$st = $pdo->prepare("SELECT r.*, t.nombre AS trab_nombre FROM gob_prl r
                     LEFT JOIN gob_trabajadores t ON t.id = r.trabajador_id
                     WHERE $where ORDER BY date(r.fecha_caducidad) IS NULL, date(r.fecha_caducidad) ASC");
$st->execute($params);
$rows = array_map(fn($r) => [
    $r['trab_nombre'] ?? '',
    $r['formacion'],
    gobh_estados_prl()[$r['estado']]['label'] ?? $r['estado'],
    gob_date_es($r['fecha']),
    gob_date_es($r['fecha_caducidad']),
], $st->fetchAll());

gob_export_emit($fmt, 'formacion_prl', ['Trabajador', 'Formación', 'Estado', 'Fecha', 'Caducidad'], $rows, ['title' => 'Formación PRL']);
return;
