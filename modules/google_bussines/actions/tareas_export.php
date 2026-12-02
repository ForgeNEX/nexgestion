<?php
/**
 * GOOGLE BUSINESS · tareas_export — exporta el checklist (CSV / Excel / PDF).
 * POST desde el menú Exportar de gb_tareas: period/month/year/from/to/format
 * (gb_export_period, sobre created_at) + los MISMOS filtros del listado
 * (q, estado, origen, listing_id) que viajan como hidden.
 * Emite con gb_export_emit y hace `return;` (no-array): el body ya salió.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_tareas.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

[$pFrom, $pTo, $pDesc] = gb_export_period($_POST);
$where = '1=1'; $params = []; $filtrosTxt = [$pDesc];
if ($pFrom !== null) { $where .= ' AND t.created_at >= ?'; $params[] = $pFrom . ' 00:00:00'; }
if ($pTo   !== null) { $where .= ' AND t.created_at <= ?'; $params[] = $pTo . ' 23:59:59'; }

$q = trim((string)($_POST['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (t.titulo LIKE ? OR t.detalle LIKE ? OR l.nombre LIKE ? OR c.nombre LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    $filtrosTxt[] = 'Búsqueda «' . $q . '»';
}
$estado = trim((string)($_POST['estado'] ?? ''));
if (in_array($estado, ['pendiente', 'aplicada', 'descartada'], true)) {
    $where .= ' AND t.estado = ?'; $params[] = $estado;
    $filtrosTxt[] = 'Estado: ' . $estado;
}
$origen = trim((string)($_POST['origen'] ?? ''));
if (in_array($origen, ['manual', 'cambio', 'radar', 'recomendacion', 'review'], true)) {
    $where .= ' AND t.origen = ?'; $params[] = $origen;
    $filtrosTxt[] = 'Origen: ' . $origen;
}
$listingId = (int)($_POST['listing_id'] ?? 0);
if ($listingId > 0) {
    $where .= ' AND t.listing_id = ?'; $params[] = $listingId;
    $l = gb_listing($listingId, true);
    $filtrosTxt[] = 'Ficha: ' . ($l['nombre'] ?? ('#' . $listingId));
}

$st = $pdo->prepare("SELECT t.*, l.nombre AS listing_nombre, c.nombre AS cuenta_nombre, c.metodo AS cuenta_metodo
                       FROM gb_tareas t
                       LEFT JOIN gb_listings l ON l.id = t.listing_id
                       LEFT JOIN gb_cuentas  c ON c.id = t.cuenta_id
                      WHERE $where ORDER BY t.created_at DESC, t.id DESC");
$st->execute($params);
$tareas = $st->fetchAll(PDO::FETCH_ASSOC);

$origenes = ['manual' => 'Manual', 'cambio' => 'Cambio de ficha', 'radar' => 'Radar',
             'recomendacion' => 'Recomendación', 'review' => 'Reseña'];
$estadosL = ['pendiente' => 'Pendiente', 'aplicada' => 'Aplicada', 'descartada' => 'Descartada'];

$header = ['Título', 'Detalle', 'Ficha', 'Conexión', 'Método conexión', 'Origen', 'Estado', 'Creada', 'Aplicada'];
$rows = [];
foreach ($tareas as $t) {
    $rows[] = [
        (string)$t['titulo'],
        (string)($t['detalle'] ?? ''),
        (string)($t['listing_nombre'] ?? ''),
        (string)($t['cuenta_nombre'] ?? ''),
        $t['cuenta_metodo'] !== null ? (gb_metodos_conexion()[$t['cuenta_metodo']]['label'] ?? (string)$t['cuenta_metodo']) : '',
        $origenes[$t['origen']] ?? (string)$t['origen'],
        $estadosL[$t['estado']] ?? (string)$t['estado'],
        gb_datetime_es($t['created_at']),
        gb_datetime_es($t['fecha_aplicada']),
    ];
}

$format = in_array((string)($_POST['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)($_POST['format'] ?? 'csv') : 'csv';
gb_export_emit($format, 'gb_tareas_' . date('Ymd_His'), $header, $rows, [
    'title'       => 'Tareas pendientes de aplicar en Google (' . count($rows) . ')',
    'filters'     => implode(' · ', $filtrosTxt),
    'orientation' => 'landscape',
]);
return;
