<?php
/**
 * GOOGLE BUSINESS · cuenta_export — exporta las conexiones (CSV / Excel / PDF).
 * POST desde el menú Exportar de gb_cuentas: period/month/year/from/to/format
 * (gb_export_period, sobre created_at) + los MISMOS filtros del listado
 * (q, estado, metodo, cliente) que viajan como hidden.
 * Emite con gb_export_emit y hace `return;` (no-array): el body ya salió.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_cuentas.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

[$pFrom, $pTo, $pDesc] = gb_export_period($_POST);
$where = 'c.deleted_at IS NULL'; $params = []; $filtrosTxt = [$pDesc];
if ($pFrom !== null) { $where .= ' AND c.created_at >= ?'; $params[] = $pFrom . ' 00:00:00'; }
if ($pTo   !== null) { $where .= ' AND c.created_at <= ?'; $params[] = $pTo . ' 23:59:59'; }

$q = trim((string)($_POST['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (c.nombre LIKE ? OR c.google_email LIKE ? OR cl.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
    $filtrosTxt[] = 'Búsqueda «' . $q . '»';
}
$estado = trim((string)($_POST['estado'] ?? ''));
if ($estado !== '' && isset(gb_estados_cuenta()[$estado])) {
    $where .= ' AND c.estado = ?'; $params[] = $estado;
    $filtrosTxt[] = 'Estado: ' . gb_estados_cuenta()[$estado]['label'];
}
$metodo = trim((string)($_POST['metodo'] ?? ''));
if ($metodo !== '' && isset(gb_metodos_conexion()[$metodo])) {
    $where .= ' AND c.metodo = ?'; $params[] = $metodo;
    $filtrosTxt[] = 'Método: ' . gb_metodos_conexion()[$metodo]['label'];
}
$clienteId = (int)($_POST['cliente'] ?? 0);
if ($clienteId > 0) {
    $where .= ' AND c.cliente_id = ?'; $params[] = $clienteId;
    $filtrosTxt[] = 'Cliente: ' . gb_client_name($clienteId);
}

$st = $pdo->prepare("SELECT c.*, cl.name AS cliente_nombre,
                            (SELECT COUNT(*) FROM gb_listings l WHERE l.cuenta_id = c.id AND l.deleted_at IS NULL) AS num_fichas
                       FROM gb_cuentas c
                       LEFT JOIN clients cl ON cl.id = c.cliente_id
                      WHERE $where ORDER BY c.nombre, c.id");
$st->execute($params);
$cuentas = $st->fetchAll(PDO::FETCH_ASSOC);

$header = ['Conexión', 'Método', 'Cuenta Google', 'Cliente CRM', 'Grupo ubicaciones',
           'Nº fichas', 'Estado', 'Token caduca', 'Último sync', 'Notas', 'Creada'];
$rows = [];
foreach ($cuentas as $c) {
    $rows[] = [
        (string)$c['nombre'],
        gb_metodos_conexion()[$c['metodo']]['label'] ?? (string)$c['metodo'],
        (string)($c['google_email'] ?? ''),
        (string)($c['cliente_nombre'] ?? ''),
        (string)($c['grupo_ubicaciones'] ?? ''),
        (string)(int)$c['num_fichas'],
        gb_estados_cuenta()[$c['estado']]['label'] ?? (string)$c['estado'],
        gb_date_es($c['token_expira']),
        gb_datetime_es($c['ultimo_sync']),
        (string)($c['notas'] ?? ''),
        gb_date_es($c['created_at']),
    ];
}

$format = in_array((string)($_POST['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)($_POST['format'] ?? 'csv') : 'csv';
gb_export_emit($format, 'gb_cuentas_' . date('Ymd_His'), $header, $rows, [
    'title'       => 'Cuentas y conexiones de Google Business (' . count($rows) . ')',
    'filters'     => implode(' · ', $filtrosTxt),
    'orientation' => 'landscape',
]);
return;
