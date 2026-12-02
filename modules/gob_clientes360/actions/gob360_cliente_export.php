<?php
/**
 * NEX Obras · gob_clientes360 — Export de clientes 360 (CSV/XLS/PDF) con
 * actividad agregada. Exporta lo disponible: las columnas de datos ajenos
 * (obras, presupuestos, incidencias) solo si la tabla del hermano existe.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_clientes360_action_bootstrap(__FILE__, ['gobcl_clientes.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gob_clients_ensure_columns();

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = gob_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.nif LIKE ? OR c.address LIKE ?)'; for ($i = 0; $i < 5; $i++) $params[] = "%$q%"; $filtros[] = 'Texto: ' . $q; }
if ($desde) { $where .= ' AND date(c.created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(c.created_at) <= ?'; $params[] = $hasta; }

// Columnas de datos ajenos solo si su tabla existe (degradación de la suite)
$hasObras = gob_table_exists($pdo, 'gob_obras');
$hasPres  = gob_table_exists($pdo, 'gob_presupuestos');
$hasInc   = gob_table_exists($pdo, 'gob_incidencias');

$st = $pdo->prepare("SELECT c.*,
        " . ($hasObras ? "(SELECT COUNT(*) FROM gob_obras o WHERE o.client_id = c.id)" : "0") . " AS n_obras,
        " . ($hasPres ? "(SELECT COUNT(*) FROM gob_presupuestos p WHERE p.client_id = c.id)" : "0") . " AS n_pres,
        " . ($hasInc ? "(SELECT COUNT(*) FROM gob_incidencias i WHERE i.client_id = c.id AND i.ambito='postventa')" : "0") . " AS n_inc,
        (SELECT MAX(x.created_at) FROM gob_interacciones x WHERE x.client_id = c.id) AS ultima_inter
      FROM clients c WHERE $where ORDER BY c.name");
$st->execute($params);

$headers = ['Cliente', 'NIF', 'Teléfono', 'Email', 'Dirección'];
if ($hasObras) $headers[] = 'Obras';
if ($hasPres)  $headers[] = 'Presupuestos';
if ($hasInc)   $headers[] = 'Incidencias PV';
array_push($headers, 'Última interacción', 'Actividad', 'Alta');

$rows = [];
foreach ($st->fetchAll() as $r) {
    $ts = $r['ultima_inter'] ? strtotime((string)$r['ultima_inter']) : false;
    $inactivo = ($ts === false) || ((time() - $ts) / 86400 > 180);
    $row = [
        $r['name'], (string)($r['nif'] ?? ''), (string)($r['phone'] ?? ''), (string)($r['email'] ?? ''),
        (string)($r['address'] ?? ''),
    ];
    if ($hasObras) $row[] = (int)$r['n_obras'];
    if ($hasPres)  $row[] = (int)$r['n_pres'];
    if ($hasInc)   $row[] = (int)$r['n_inc'];
    $row[] = $r['ultima_inter'] ? gob_date_es($r['ultima_inter']) : 'Nunca';
    $row[] = $inactivo ? 'Inactivo (>180 días)' : 'Activo';
    $row[] = gob_date_es($r['created_at']);
    $rows[] = $row;
}

gob_export_emit($fmt, 'clientes_' . date('Ymd'),
    $headers,
    $rows,
    ['title' => 'Clientes 360° · ' . $periodo, 'filters' => implode(' · ', array_merge([$periodo], $filtros)), 'orientation' => 'landscape']);
return;
