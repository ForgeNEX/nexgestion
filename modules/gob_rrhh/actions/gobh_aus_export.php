<?php
/** NEX Obras · gob_rrhh · Export de ausencias (CSV/XLS/PDF) con filtro por
 *  trabajador y por ESTADO de aprobación (pendiente/aprobada/rechazada), los
 *  mismos filtros que el listado de la vista. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_ausencias.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$where = '1=1'; $params = [];
$trab = (int)($_POST['trab'] ?? $_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND a.trabajador_id = ?'; $params[] = $trab; }
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if (isset(gobh_estados_aprobacion_ausencia()[$est])) { $where .= ' AND a.estado = ?'; $params[] = $est; }

$st = $pdo->prepare("SELECT a.*, t.nombre AS trab_nombre FROM gob_ausencias a
                     LEFT JOIN gob_trabajadores t ON t.id = a.trabajador_id
                     WHERE $where ORDER BY date(a.fecha_inicio) DESC");
$st->execute($params);
$rows = array_map(fn($a) => [
    $a['trab_nombre'] ?? '',
    gobh_tipos_ausencia()[$a['tipo']]['label'] ?? $a['tipo'],
    gob_date_es($a['fecha_inicio']),
    gob_date_es($a['fecha_fin']),
    (string)($a['turno'] ?? ''),
    gobh_estados_aprobacion_ausencia()[$a['estado'] ?? 'pendiente']['label'] ?? (string)($a['estado'] ?? ''),
    gob_date_es($a['aprobado_at'] ?? null),
    (string)($a['motivo_rechazo'] ?? ''),
    (string)($a['notas'] ?? ''),
], $st->fetchAll());

gob_export_emit($fmt, 'ausencias', ['Trabajador', 'Tipo', 'Desde', 'Hasta', 'Turno', 'Estado', 'Resuelta el', 'Motivo rechazo', 'Notas'], $rows, ['title' => 'Ausencias']);
return;
