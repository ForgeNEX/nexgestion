<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_renovaciones.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * RENOVACIONES · exportación CSV/Excel/PDF (patrón cli_export).
 * Acepta: format, period(+month/year/from/to) aplicado sobre expiry_date y
 * los filtros del listado (q, st, sem, ag, cia, tp, fd, fh vía cs_ren_filters
 * + extras rl y win como en la vista). Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_renovaciones.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

[$where, $params, $chips] = cs_ren_filters($src);

// Extras propios del listado (riesgo + ventana), igual que views/renovaciones.php
$today = date('Y-m-d');
$rl = (string)($src['rl'] ?? '');
if (isset(cs_risk_levels()[$rl])) {
    $where .= ' AND r.risk_level = ?'; $params[] = $rl;
    $chips[] = ['k' => 'rl', 'label' => 'Riesgo: ' . cs_risk_levels()[$rl]['label']];
}
$win = (int)($src['win'] ?? 0);
if (in_array($win, [7, 30, 60], true)) {
    $where .= " AND date(r.expiry_date) <= date('{$today}', '+{$win} days')";
    $chips[] = ['k' => 'win', 'label' => 'Vence en ≤ ' . $win . ' días'];
}

[$from, $to, $pdesc] = cs_export_period($src);
if ($from) { $where .= ' AND date(r.expiry_date) >= date(?)'; $params[] = $from; }
if ($to)   { $where .= ' AND date(r.expiry_date) <= date(?)'; $params[] = $to; }
$desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');

$st = $pdo->prepare("SELECT r.*, a.first_name AS agf, a.last_name AS agl,
        (SELECT MAX(cm.completed_at) FROM cs_communications cm
          WHERE cm.policy_id = r.policy_id AND cm.status = 'completada') AS last_contact
        FROM cs_renovaciones r LEFT JOIN cs_agents a ON a.id = r.agent_id
        WHERE {$where} ORDER BY date(r.expiry_date), r.id");
$st->execute($params);

$header = ['Cliente', 'Nº póliza', 'Compañía', 'Tipo', 'Vencimiento', 'Días', 'Riesgo', 'Estado',
           'Prima anterior', 'Prima nueva', 'Agente', 'Últ. contacto', 'Renovada el', 'Cerrada el', 'Notas'];
$rows = [];
while ($r = $st->fetch()) {
    $rows[] = [
        $r['client_name_cache'], $r['policy_number_cache'], $r['company_name_cache'],
        cs_type_label($r['insurance_type_cache']),
        cs_date_es($r['expiry_date']),
        cs_days_until($r['expiry_date']) ?? '',
        cs_risk_levels()[$r['risk_level']]['label'] ?? $r['risk_level'],
        cs_renewal_statuses()[$r['status']]['label'] ?? $r['status'],
        $r['previous_premium'] !== null ? number_format((float)$r['previous_premium'], 2, ',', '.') : '',
        $r['new_premium'] !== null ? number_format((float)$r['new_premium'], 2, ',', '.') : '',
        trim(($r['agf'] ?? '') . ' ' . ($r['agl'] ?? '')),
        $r['last_contact'] ? cs_datetime_es($r['last_contact']) : '',
        $r['renewed_at'] ? cs_date_es($r['renewed_at']) : '',
        $r['cancelled_at'] ? cs_date_es($r['cancelled_at']) : '',
        (string)($r['renewal_notes'] ?? ''),
    ];
}

cs_export_emit($format, 'renovaciones_' . date('Ymd'), $header, $rows, [
    'title' => 'Gestiones de renovación', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
