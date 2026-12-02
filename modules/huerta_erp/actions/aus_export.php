<?php
/** Grupo Huerta · Export de ausencias (CSV/XLS/PDF) con filtro por trabajador. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_ausencias.exportar'], ['GET', 'POST']);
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
if ($trab > 0) { $where .= ' AND a.trabajador_id = ?'; $params[] = $trab; }

$st = $pdo->prepare("SELECT a.*, t.nombre AS trab_nombre FROM hue_ausencias a
                     LEFT JOIN hue_trabajadores t ON t.id = a.trabajador_id
                     WHERE $where ORDER BY date(a.fecha_inicio) DESC");
$st->execute($params);
$rows = array_map(fn($a) => [
    $a['trab_nombre'] ?? '',
    hue_tipos_ausencia()[$a['tipo']]['label'] ?? $a['tipo'],
    hue_date_es($a['fecha_inicio']),
    hue_date_es($a['fecha_fin']),
    (string)($a['turno'] ?? ''),
    (string)($a['notas'] ?? ''),
], $st->fetchAll());

hue_export_emit($fmt, 'ausencias', ['Trabajador', 'Tipo', 'Desde', 'Hasta', 'Turno', 'Notas'], $rows, ['title' => 'Ausencias']);
return;
