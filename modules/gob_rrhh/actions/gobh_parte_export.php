<?php
/** NEX Obras · gob_rrhh · Export de partes diarios (CSV/XLS/PDF) con filtros. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_partes.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$where = '1=1'; $params = [];
$trab = (int)($_POST['trab'] ?? $_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND p.trabajador_id = ?'; $params[] = $trab; }
$obra = (int)($_POST['obra'] ?? $_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND p.obra_id = ?'; $params[] = $obra; }
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if ($est !== '') { $where .= ' AND p.estado = ?'; $params[] = $est; }

$st = $pdo->prepare("SELECT p.*, t.nombre AS trab_nombre
                       FROM gob_partes p
                       LEFT JOIN gob_trabajadores t ON t.id = p.trabajador_id
                      WHERE $where ORDER BY date(p.fecha) DESC, p.id DESC");
$st->execute($params);
$rows = array_map(fn($r) => [
    gob_date_es($r['fecha']),
    $r['trab_nombre'] ?? '',
    gob_obra_label((int)$r['obra_id']) ?: ($r['obra_id'] ? '#' . $r['obra_id'] : ''), // degrada a '' sin Obras
    (string)($r['tareas'] ?? ''),
    number_format((float)$r['horas'], 2, ',', '.'),
    (string)($r['materiales'] ?? ''),
    gobh_estados_parte()[$r['estado']]['label'] ?? $r['estado'],
    (string)($r['incidencia'] ?? ''),
    !empty($r['firma_file']) ? ((string)($r['firma_nombre'] ?? 'Firmado') . ' · ' . gob_datetime_es($r['firma_at'])) : '',
], $st->fetchAll());

gob_export_emit($fmt, 'partes_diarios', ['Fecha', 'Trabajador', 'Obra', 'Tareas', 'Horas', 'Materiales', 'Estado', 'Incidencia', 'Firma jefe de obra'], $rows, ['title' => 'Partes diarios de obra']);
return;
