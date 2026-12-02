<?php
/** CORECONS · D2 CRM — Export de clientes 360 (CSV/XLS/PDF) con actividad agregada. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_clientes.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';
go_clients_ensure_columns();

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = go_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.nif LIKE ? OR c.address LIKE ?)'; for ($i = 0; $i < 5; $i++) $params[] = "%$q%"; $filtros[] = 'Texto: ' . $q; }
if ($desde) { $where .= ' AND date(c.created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(c.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT c.*,
        (SELECT COUNT(*) FROM go_obras o WHERE o.client_id = c.id) AS n_obras,
        (SELECT COUNT(*) FROM go_presupuestos p WHERE p.client_id = c.id) AS n_pres,
        (SELECT COUNT(*) FROM go_incidencias i WHERE i.client_id = c.id AND i.ambito='postventa') AS n_inc,
        (SELECT MAX(x.created_at) FROM go_interacciones x WHERE x.client_id = c.id) AS ultima_inter
      FROM clients c WHERE $where ORDER BY c.name");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll() as $r) {
    $ts = $r['ultima_inter'] ? strtotime((string)$r['ultima_inter']) : false;
    $inactivo = ($ts === false) || ((time() - $ts) / 86400 > 180);
    $rows[] = [
        $r['name'], (string)($r['nif'] ?? ''), (string)($r['phone'] ?? ''), (string)($r['email'] ?? ''),
        (string)($r['address'] ?? ''),
        (int)$r['n_obras'], (int)$r['n_pres'], (int)$r['n_inc'],
        $r['ultima_inter'] ? go_date_es($r['ultima_inter']) : 'Nunca',
        $inactivo ? 'Inactivo (>180 días)' : 'Activo',
        go_date_es($r['created_at']),
    ];
}

go_export_emit($fmt, 'clientes_' . date('Ymd'),
    ['Cliente', 'NIF', 'Teléfono', 'Email', 'Dirección', 'Obras', 'Presupuestos', 'Incidencias PV', 'Última interacción', 'Actividad', 'Alta'],
    $rows,
    ['title' => 'Clientes 360° · ' . $periodo, 'filters' => implode(' · ', array_merge([$periodo], $filtros)), 'orientation' => 'landscape']);
return;
