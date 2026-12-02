<?php
/**
 * NEX Obras · gob_postventa · Export del listado de garantías (CSV/XLS/PDF) respetando los
 * filtros activos (q/tipo/est/venc60) y el periodo del menú de export (sobre
 * fecha_inicio). Emite con gob_export_emit y hace return; (no-array).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_postventa_action_bootstrap(__FILE__, ['gobv_garantias.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = gob_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ? OR c.name LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); $filtros[] = 'búsqueda "' . $q . '"'; }
$tipo = (string)($src['tipo'] ?? '');
if (isset(gobv_tipos_garantia()[$tipo])) { $where .= ' AND g.tipo = ?'; $params[] = $tipo; $filtros[] = 'tipo ' . gobv_tipos_garantia()[$tipo]['label']; }
$est = (string)($src['est'] ?? '');
if (isset(gobv_estados_garantia()[$est])) {
    $where .= $est === 'activa' ? " AND g.estado = 'activa' AND date(g.fecha_fin) >= " . gob_sql_today($pdo) . ""
                                : " AND (g.estado = 'vencida' OR date(g.fecha_fin) < " . gob_sql_today($pdo) . ")";
    $filtros[] = 'estado ' . gobv_estados_garantia()[$est]['label'];
}
if ((string)($src['venc60'] ?? '') === '1') {
    $where .= " AND g.estado = 'activa' AND date(g.fecha_fin) >= " . gob_sql_today($pdo) . " AND date(g.fecha_fin) <= " . gob_sql_date_add_days($pdo, 60) . "";
    $filtros[] = 'vencen en ≤60 días';
}
if ($desde !== null) { $where .= ' AND date(g.fecha_inicio) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(g.fecha_inicio) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT g.*, o.numero AS obra_numero, o.nombre AS obra_nombre, c.name AS cliente
                       FROM gob_garantias g
                       LEFT JOIN gob_obras o ON o.id = g.obra_id
                       LEFT JOIN clients c ON c.id = o.client_id
                      WHERE $where ORDER BY date(g.fecha_fin) ASC");
$st->execute($params);

$hoy = date('Y-m-d');
$rows = [];
foreach ($st->fetchAll() as $g) {
    $dias    = gob_days_until($g['fecha_fin']);
    $vencida = $g['estado'] === 'vencida' || (string)$g['fecha_fin'] < $hoy;
    $rows[] = [
        $g['obra_numero'] ? $g['obra_numero'] . ' · ' . $g['obra_nombre'] : '—',
        $g['cliente'] ?? '—',
        gobv_tipos_garantia()[$g['tipo']]['label'] ?? $g['tipo'],
        gob_date_es($g['fecha_inicio']),
        (int)$g['duracion_meses'] . ' meses',
        gob_date_es($g['fecha_fin']),
        $vencida ? 'vencida' : ($dias !== null ? $dias . ' días' : '—'),
        $vencida ? 'Vencida' : 'Activa',
    ];
}

gob_export_emit($fmt, 'garantias_' . date('Ymd'),
    ['Obra', 'Cliente', 'Tipo de garantía', 'Inicio', 'Duración', 'Fin', 'Días restantes', 'Estado'],
    $rows,
    ['title' => 'Garantías de obra · ' . $periodo, 'orientation' => 'landscape',
     'filters' => $filtros ? implode(' · ', $filtros) : 'sin filtros']);
return;
