<?php
/**
 * Grupo Huerta · Export del listado de obras (CSV/XLS/PDF) respetando los filtros
 * activos (q/est/tipo/jefe) y el periodo del menú de export (sobre created_at).
 * Emite el fichero con hue_export_emit y hace return; (no-array).
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyectos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = hue_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ? OR c.name LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); $filtros[] = 'búsqueda "' . $q . '"'; }
$est = (string)($src['est'] ?? '');
if (isset(hue_estados_obra()[$est])) { $where .= ' AND o.estado = ?'; $params[] = $est; $filtros[] = 'estado ' . hue_estados_obra()[$est]['label']; }
$tipo = (string)($src['tipo'] ?? '');
if (isset(hue_tipos_obra()[$tipo])) { $where .= ' AND o.tipo_obra = ?'; $params[] = $tipo; $filtros[] = 'tipo ' . hue_tipos_obra()[$tipo]['label']; }
$jefe = (int)($src['jefe'] ?? 0);
if ($jefe > 0) { $where .= ' AND o.jefe_obra_id = ?'; $params[] = $jefe; $filtros[] = 'jefe #' . $jefe; }
if ($desde !== null) { $where .= ' AND date(o.created_at) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(o.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT o.*, c.name AS cliente, t.nombre AS jefe_nombre
                       FROM hue_obras o
                       LEFT JOIN clients c ON c.id = o.client_id
                       LEFT JOIN hue_trabajadores t ON t.id = o.jefe_obra_id
                      WHERE $where ORDER BY o.numero DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll() as $o) {
    $desv = hue_desviacion_obra($pdo, $o);
    $rows[] = [
        $o['numero'], $o['nombre'], $o['cliente'] ?? '—', hue_type_label($o['tipo_obra']),
        hue_date_es($o['fecha_inicio']), hue_date_es($o['fecha_fin_prevista']), hue_date_es($o['fecha_fin_real']),
        hue_pct($o['progreso_pct'], 1), hue_estados_obra()[$o['estado']]['label'] ?? $o['estado'],
        $o['jefe_nombre'] ?? '—', hue_money($o['importe_contratado']),
        hue_money($desv['real']), ($desv['pct'] >= 0 ? '+' : '') . hue_pct($desv['pct']),
    ];
}

hue_export_emit($fmt, 'hue_' . date('Ymd'),
    ['Nº', 'Obra', 'Cliente', 'Tipo', 'Inicio', 'Fin previsto', 'Fin real', 'Progreso', 'Estado', 'Jefe de obra', 'Contratado', 'Coste real', 'Desviación %'],
    $rows,
    ['title' => 'Obras · ' . $periodo, 'orientation' => 'landscape',
     'filters' => $filtros ? implode(' · ', $filtros) : 'sin filtros']);
return;
