<?php
/**
 * CORECONS · Export del listado de obras (CSV/XLS/PDF) respetando los filtros
 * activos (q/est/tipo/jefe) y el periodo del menú de export (sobre created_at).
 * Emite el fichero con go_export_emit y hace return; (no-array).
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyectos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = go_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ? OR c.name LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); $filtros[] = 'búsqueda "' . $q . '"'; }
$est = (string)($src['est'] ?? '');
if (isset(go_estados_obra()[$est])) { $where .= ' AND o.estado = ?'; $params[] = $est; $filtros[] = 'estado ' . go_estados_obra()[$est]['label']; }
$tipo = (string)($src['tipo'] ?? '');
if (isset(go_tipos_obra()[$tipo])) { $where .= ' AND o.tipo_obra = ?'; $params[] = $tipo; $filtros[] = 'tipo ' . go_tipos_obra()[$tipo]['label']; }
$jefe = (int)($src['jefe'] ?? 0);
if ($jefe > 0) { $where .= ' AND o.jefe_obra_id = ?'; $params[] = $jefe; $filtros[] = 'jefe #' . $jefe; }
if ($desde !== null) { $where .= ' AND date(o.created_at) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(o.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT o.*, c.name AS cliente, t.nombre AS jefe_nombre
                       FROM go_obras o
                       LEFT JOIN clients c ON c.id = o.client_id
                       LEFT JOIN go_trabajadores t ON t.id = o.jefe_obra_id
                      WHERE $where ORDER BY o.numero DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll() as $o) {
    $desv = go_desviacion_obra($pdo, $o);
    $rows[] = [
        $o['numero'], $o['nombre'], $o['cliente'] ?? '—', go_type_label($o['tipo_obra']),
        go_date_es($o['fecha_inicio']), go_date_es($o['fecha_fin_prevista']), go_date_es($o['fecha_fin_real']),
        go_pct($o['progreso_pct'], 1), go_estados_obra()[$o['estado']]['label'] ?? $o['estado'],
        $o['jefe_nombre'] ?? '—', go_money($o['importe_contratado']),
        go_money($desv['real']), ($desv['pct'] >= 0 ? '+' : '') . go_pct($desv['pct']),
    ];
}

go_export_emit($fmt, 'obras_' . date('Ymd'),
    ['Nº', 'Obra', 'Cliente', 'Tipo', 'Inicio', 'Fin previsto', 'Fin real', 'Progreso', 'Estado', 'Jefe de obra', 'Contratado', 'Coste real', 'Desviación %'],
    $rows,
    ['title' => 'Obras y proyectos · ' . $periodo, 'orientation' => 'landscape',
     'filters' => $filtros ? implode(' · ', $filtros) : 'sin filtros']);
return;
