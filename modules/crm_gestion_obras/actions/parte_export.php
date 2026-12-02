<?php
/** CORECONS · Export de partes diarios (CSV/XLS/PDF) con filtros. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_partes.exportar'], ['GET', 'POST']);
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
if ($trab > 0) { $where .= ' AND p.trabajador_id = ?'; $params[] = $trab; }
$obra = (int)($_POST['obra'] ?? $_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND p.obra_id = ?'; $params[] = $obra; }
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if ($est !== '') { $where .= ' AND p.estado = ?'; $params[] = $est; }

$st = $pdo->prepare("SELECT p.*, t.nombre AS trab_nombre, o.numero AS obra_num
                       FROM go_partes p
                       LEFT JOIN go_trabajadores t ON t.id = p.trabajador_id
                       LEFT JOIN go_obras o ON o.id = p.obra_id
                      WHERE $where ORDER BY date(p.fecha) DESC, p.id DESC");
$st->execute($params);
$rows = array_map(fn($r) => [
    go_date_es($r['fecha']),
    $r['trab_nombre'] ?? '',
    $r['obra_num'] ?? ('#' . $r['obra_id']),
    (string)($r['tareas'] ?? ''),
    number_format((float)$r['horas'], 2, ',', '.'),
    (string)($r['materiales'] ?? ''),
    go_estados_parte()[$r['estado']]['label'] ?? $r['estado'],
], $st->fetchAll());

go_export_emit($fmt, 'partes_diarios', ['Fecha', 'Trabajador', 'Obra', 'Tareas', 'Horas', 'Materiales', 'Estado'], $rows, ['title' => 'Partes diarios de obra']);
return;
