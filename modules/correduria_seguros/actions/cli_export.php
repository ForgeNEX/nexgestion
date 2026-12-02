<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_clientes.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CLIENTES · exportación CSV/Excel/PDF.
 * Acepta: format, period(+month/year/from/to), filtros del listado (q,tp,st,
 * ag,pr,pol) o ids[] (export de selección). Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_clientes.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$ids = array_values(array_filter(array_map('intval', (array)($src['ids'] ?? []))));
if ($ids) {
    $where = 'c.deleted_at IS NULL AND c.id IN (' . implode(',', $ids) . ')';
    $params = [];
    $desc = 'Selección manual (' . count($ids) . ' clientes)';
} else {
    [$where, $params, $chips] = cs_cli_filters($src);
    [$from, $to, $pdesc] = cs_export_period($src);
    if ($from) { $where .= ' AND date(c.created_at) >= ?'; $params[] = $from; }
    if ($to)   { $where .= ' AND date(c.created_at) <= ?'; $params[] = $to; }
    $desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');
}

$st = $pdo->prepare("SELECT c.*,
        (SELECT COUNT(*) FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa') AS npol,
        (SELECT COALESCE(SUM(p.premium_annual),0) FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa') AS prima,
        a.first_name AS agf, a.last_name AS agl
        FROM cs_clients c LEFT JOIN cs_agents a ON a.id = c.agent_id
        WHERE {$where} ORDER BY COALESCE(c.company_name, c.last_name)");
$st->execute($params);

$header = ['Nombre', 'NIF', 'Tipo', 'Email', 'Teléfono', 'Provincia', 'Agente', 'Pólizas activas', 'Prima total', 'Estado', 'RGPD', 'Fecha alta'];
$rows = [];
while ($c = $st->fetch()) { // chunked por cursor: sin cargar toda la cartera en memoria de golpe
    $rows[] = [
        cs_client_name($c), $c['nif'], cs_client_types()[$c['client_type']]['label'] ?? $c['client_type'],
        $c['email'], $c['phone_mobile'], $c['province'], trim(($c['agf'] ?? '') . ' ' . ($c['agl'] ?? '')),
        (int)$c['npol'], number_format((float)$c['prima'], 2, ',', '.'),
        cs_client_statuses()[$c['status']]['label'] ?? $c['status'],
        $c['gdpr_consent'] ? 'Sí' : 'No', cs_date_es($c['created_at']),
    ];
}

cs_export_emit($format, 'clientes_' . date('Ymd'), $header, $rows, [
    'title' => 'Cartera de clientes', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
