<?php
/** CORECONS · Export de fichajes (CSV/XLS/PDF) respetando filtros. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_fichajes.exportar'], ['GET', 'POST']);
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
if ($trab > 0) { $where .= ' AND f.trabajador_id = ?'; $params[] = $trab; }
$obra = (int)($_POST['obra'] ?? $_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND f.obra_id = ?'; $params[] = $obra; }
$tipo = (string)($_POST['tipo'] ?? $_GET['tipo'] ?? '');
if ($tipo !== '') { $where .= ' AND f.tipo = ?'; $params[] = $tipo; }
$desde = (string)($_POST['desde'] ?? $_GET['desde'] ?? '');
if ($desde !== '') { $where .= ' AND date(f.fecha) >= date(?)'; $params[] = $desde; }
$hasta = (string)($_POST['hasta'] ?? $_GET['hasta'] ?? '');
if ($hasta !== '') { $where .= ' AND date(f.fecha) <= date(?)'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT f.*, t.nombre AS trab_nombre, t.coste_hora, o.numero AS obra_num
                       FROM go_fichajes f
                       LEFT JOIN go_trabajadores t ON t.id = f.trabajador_id
                       LEFT JOIN go_obras o ON o.id = f.obra_id
                      WHERE $where ORDER BY date(f.fecha) DESC, f.id DESC");
$st->execute($params);
$rows = array_map(fn($r) => [
    go_date_es($r['fecha']),
    $r['trab_nombre'] ?? '',
    $r['obra_num'] ?? ('#' . $r['obra_id']),
    go_tipos_fichaje()[$r['tipo']]['label'] ?? $r['tipo'],
    number_format((float)$r['horas'], 2, ',', '.'),
    number_format((float)$r['horas'] * (float)($r['coste_hora'] ?? 0), 2, ',', '.') . ' €',
    $r['origen'] === 'parte' ? 'Parte' : 'Manual',
], $st->fetchAll());

go_export_emit($fmt, 'fichajes', ['Fecha', 'Trabajador', 'Obra', 'Tipo', 'Horas', 'Coste imputado', 'Origen'], $rows, ['title' => 'Fichajes de horas']);
return;
