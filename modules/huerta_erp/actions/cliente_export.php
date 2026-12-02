<?php
/** Grupo Huerta · Export de clientes de reformas (CSV/XLS/PDF) con actividad agregada. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_clientes.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';
hue_clients_ensure_columns();

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = hue_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.nif LIKE ? OR c.address LIKE ?)'; for ($i = 0; $i < 5; $i++) $params[] = "%$q%"; $filtros[] = 'Texto: ' . $q; }
if ($desde) { $where .= ' AND date(c.created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(c.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT c.*,
        (SELECT COUNT(*) FROM hue_obras o WHERE o.client_id = c.id) AS n_obras,
        (SELECT COUNT(*) FROM hue_presupuestos p WHERE p.client_id = c.id) AS n_pres,
        (SELECT COALESCE(SUM(t.importe),0) FROM hue_tesoreria t LEFT JOIN hue_obras tob ON tob.id = t.obra_id
          WHERE t.tipo = 'cobro' AND t.estado IN ('previsto','vencido') AND (t.client_id = c.id OR tob.client_id = c.id)) AS pend_cobro,
        (SELECT MAX(x.created_at) FROM hue_interacciones x WHERE x.client_id = c.id) AS ultima_inter
      FROM clients c WHERE $where ORDER BY c.name");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll() as $r) {
    $ts = $r['ultima_inter'] ? strtotime((string)$r['ultima_inter']) : false;
    $inactivo = ($ts === false) || ((time() - $ts) / 86400 > 180);
    $rows[] = [
        $r['name'], (string)($r['nif'] ?? ''), (string)($r['phone'] ?? ''), (string)($r['email'] ?? ''),
        (string)($r['address'] ?? ''),
        (int)$r['n_obras'], (int)$r['n_pres'], hue_money($r['pend_cobro']),
        $r['ultima_inter'] ? hue_date_es($r['ultima_inter']) : 'Nunca',
        $inactivo ? 'Inactivo (>180 días)' : 'Activo',
        hue_date_es($r['created_at'] ?? null),
    ];
}

hue_export_emit($fmt, 'clientes_' . date('Ymd'),
    ['Cliente', 'NIF', 'Teléfono', 'Email', 'Dirección', 'Obras', 'Presupuestos', 'Pendiente de cobro', 'Última interacción', 'Actividad', 'Alta'],
    $rows,
    ['title' => 'Clientes · ' . $periodo, 'filters' => implode(' · ', array_merge([$periodo], $filtros)), 'orientation' => 'landscape']);
return;
