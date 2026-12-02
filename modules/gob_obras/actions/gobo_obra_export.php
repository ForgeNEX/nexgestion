<?php
/**
 * NEX Obras · gob_obras · Export del listado de obras (CSV/XLS/PDF) respetando los filtros
 * activos (q/est/tipo/jefe) y el periodo del menú de export (sobre created_at).
 * Emite el fichero con gob_export_emit y hace return; (no-array).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyectos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST);

$hasTrab  = gob_table_exists($pdo, 'gob_trabajadores'); // degradación: RRHH opcional
$joinJefe = $hasTrab ? ' LEFT JOIN gob_trabajadores t ON t.id = o.jefe_obra_id' : '';
$selJefe  = $hasTrab ? 't.nombre AS jefe_nombre' : 'NULL AS jefe_nombre';
[$desde, $hasta, $periodo] = gob_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ? OR c.name LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); $filtros[] = 'búsqueda "' . $q . '"'; }
$est = (string)($src['est'] ?? '');
if (isset(gobo_estados_obra()[$est])) { $where .= ' AND o.estado = ?'; $params[] = $est; $filtros[] = 'estado ' . gobo_estados_obra()[$est]['label']; }
$tipo = (string)($src['tipo'] ?? '');
if (isset(gob_tipos_obra()[$tipo])) { $where .= ' AND o.tipo_obra = ?'; $params[] = $tipo; $filtros[] = 'tipo ' . gob_tipos_obra()[$tipo]['label']; }
$jefe = (int)($src['jefe'] ?? 0);
if ($jefe > 0) { $where .= ' AND o.jefe_obra_id = ?'; $params[] = $jefe; $filtros[] = 'jefe #' . $jefe; }
if ($desde !== null) { $where .= ' AND date(o.created_at) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(o.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT o.*, c.name AS cliente, $selJefe
                       FROM gob_obras o
                       LEFT JOIN clients c ON c.id = o.client_id$joinJefe
                      WHERE $where ORDER BY o.numero DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll() as $o) {
    $desv = gobo_desviacion_obra($pdo, $o);
    $rows[] = [
        $o['numero'], $o['nombre'], $o['cliente'] ?? '—', gob_type_label($o['tipo_obra']),
        gob_date_es($o['fecha_inicio']), gob_date_es($o['fecha_fin_prevista']), gob_date_es($o['fecha_fin_real']),
        gob_pct($o['progreso_pct'], 1), gobo_estados_obra()[$o['estado']]['label'] ?? $o['estado'],
        $o['jefe_nombre'] ?? '—', gob_money($o['importe_contratado']),
        gob_money($desv['real']), ($desv['pct'] >= 0 ? '+' : '') . gob_pct($desv['pct']),
    ];
}

gob_export_emit($fmt, 'obras_' . date('Ymd'),
    ['Nº', 'Obra', 'Cliente', 'Tipo', 'Inicio', 'Fin previsto', 'Fin real', 'Progreso', 'Estado', 'Jefe de obra', 'Contratado', 'Coste real', 'Desviación %'],
    $rows,
    ['title' => 'Obras y proyectos · ' . $periodo, 'orientation' => 'landscape',
     'filters' => $filtros ? implode(' · ', $filtros) : 'sin filtros']);
return;
