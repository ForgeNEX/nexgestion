<?php
/**
 * FLOTA · vehiculo_export — exporta el inventario (CSV / Excel / PDF).
 * POST desde el menú Exportar del panel: period/month/year/from/to/format
 * (fl_export_period, aplicado sobre fecha_alta) + los MISMOS filtros del
 * listado (q, estado, marca, fa, fh, pmin, pmax, vm) que viajan como hidden.
 * Emite con fl_export_emit y hace `return;` (no-array): el body ya salió.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_panel.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

// ── Periodo (sobre fecha_alta) + filtros del listado ─────────────────────────
[$pFrom, $pTo, $pDesc] = fl_export_period($_POST);
$where = 'v.deleted_at IS NULL'; $params = []; $filtrosTxt = [$pDesc];
if ($pFrom !== null) { $where .= ' AND v.fecha_alta >= ?'; $params[] = $pFrom; }
if ($pTo   !== null) { $where .= ' AND v.fecha_alta <= ?'; $params[] = $pTo; }

$q = trim((string)($_POST['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (v.matricula LIKE ? OR v.marca LIKE ? OR v.modelo LIKE ? OR c.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    $filtrosTxt[] = 'Búsqueda «' . $q . '»';
}
$estadoGet = trim((string)($_POST['estado'] ?? ''));
if ($estadoGet !== '') {
    $eRow = ctype_digit($estadoGet) ? fl_estado((int)$estadoGet) : fl_estado_by_clave($estadoGet);
    if ($eRow) {
        $where .= ' AND v.estado_id = ?'; $params[] = (int)$eRow['id'];
        $filtrosTxt[] = 'Estado: ' . $eRow['nombre'];
    }
}
$marca = trim((string)($_POST['marca'] ?? ''));
if ($marca !== '') { $where .= ' AND v.marca = ?'; $params[] = $marca; $filtrosTxt[] = 'Marca: ' . $marca; }
$fa = trim((string)($_POST['fa'] ?? ''));
if ($fa !== '') { $where .= ' AND v.fecha_alta >= ?'; $params[] = $fa; $filtrosTxt[] = 'Alta desde ' . fl_date_es($fa); }
$fh = trim((string)($_POST['fh'] ?? ''));
if ($fh !== '') { $where .= ' AND v.fecha_alta <= ?'; $params[] = $fh; $filtrosTxt[] = 'Alta hasta ' . fl_date_es($fh); }
$pmin = fl_dec($_POST['pmin'] ?? '');
if ($pmin !== null) { $where .= ' AND v.precio_venta >= ?'; $params[] = $pmin; $filtrosTxt[] = 'Precio ≥ ' . fl_money($pmin); }
$pmax = fl_dec($_POST['pmax'] ?? '');
if ($pmax !== null) { $where .= ' AND v.precio_venta <= ?'; $params[] = $pmax; $filtrosTxt[] = 'Precio ≤ ' . fl_money($pmax); }
$vm = trim((string)($_POST['vm'] ?? ''));
if (preg_match('/^\d{4}-\d{2}$/', $vm)) {
    $where .= ' AND ' . fl_sql_month_expr($pdo, 'v.fecha_venta') . ' = ?'; $params[] = $vm;
    $filtrosTxt[] = 'Vendido en ' . date('m/Y', strtotime($vm . '-01'));
}

// ── Datos ────────────────────────────────────────────────────────────────────
$st = $pdo->prepare("SELECT v.*, c.name AS cliente_nombre, e.nombre AS estado_nombre, fu.nombre AS fuente_nombre
                       FROM fl_vehiculos v
                       LEFT JOIN clients c ON c.id = v.cliente_id
                       LEFT JOIN fl_estados e ON e.id = v.estado_id
                       LEFT JOIN fl_fuentes fu ON fu.id = v.fuente_id
                      WHERE $where ORDER BY v.fecha_alta DESC, v.id DESC");
$st->execute($params);
$vehiculos = $st->fetchAll(PDO::FETCH_ASSOC);

$header = ['Matrícula', 'VIN', 'Marca', 'Modelo', 'Versión', 'Año', 'Km', 'Combustible', 'Cambio', 'Color',
           'Precio compra', 'Precio venta', 'Estado', 'Cliente', 'Días en stock', 'Ubicación',
           'Fecha alta', 'Fecha venta', 'Fuente adquisición'];
$rows = [];
foreach ($vehiculos as $v) {
    $ubic = trim((string)($v['ubicacion_zona'] ?? ''));
    if (!empty($v['ubicacion_posicion'])) $ubic .= ($ubic !== '' ? ' · ' : '') . $v['ubicacion_posicion'];
    $rows[] = [
        (string)$v['matricula'],
        (string)($v['vin'] ?? ''),
        (string)$v['marca'],
        (string)$v['modelo'],
        (string)($v['version'] ?? ''),
        (string)(int)$v['anio'],
        fl_km($v['km']),
        fl_combustibles()[$v['combustible']]['label'] ?? (string)$v['combustible'],
        fl_cambios()[$v['cambio']]['label'] ?? (string)$v['cambio'],
        (string)($v['color'] ?? ''),
        fl_money($v['precio_compra']), // SOLO admin en producción (columna fl-admin-only)
        fl_money($v['precio_venta']),
        (string)($v['estado_nombre'] ?? '—'),
        (string)($v['cliente_nombre'] ?? ''),
        fl_dias_stock($v) . ' d',
        $ubic,
        fl_date_es($v['fecha_alta']),
        fl_date_es($v['fecha_venta']),
        (string)($v['fuente_nombre'] ?? ($v['origen_texto'] ?? '')),
    ];
}

$format = in_array((string)($_POST['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)($_POST['format'] ?? 'csv') : 'csv';
fl_export_emit($format, 'flota_inventario_' . date('Ymd_His'), $header, $rows, [
    'title'       => 'Inventario de vehículos (' . count($rows) . ')',
    'filters'     => implode(' · ', $filtrosTxt),
    'orientation' => 'landscape',
]);
return;
