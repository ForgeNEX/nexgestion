<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_agentes.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/** AGENTES · export del equipo CSV/Excel/PDF. */
require_once __DIR__ . '/../includes/export.php';

cs_require('exportar');
$src = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$header = ['Agente', 'Email', 'Teléfono', 'NIF', 'Contrato', 'Licencia DGS', 'Caducidad licencia', 'Perfil', 'Objetivo mensual', 'Estado', 'Alta'];
$rows = [];
foreach ($pdo->query('SELECT * FROM cs_agents WHERE deleted_at IS NULL ORDER BY first_name') as $a) {
    $rows[] = [cs_agent_name($a), $a['email'], $a['phone'], $a['nif'],
               cs_contract_types()[$a['contract_type']] ?? '', $a['license_number'], cs_date_es($a['license_expiry']),
               cs_commission_profiles()[$a['commission_profile']] ?? '',
               $a['monthly_target'] !== null ? number_format((float)$a['monthly_target'], 2, ',', '.') : '',
               cs_agent_statuses()[$a['status']]['label'] ?? $a['status'], cs_date_es($a['hire_date'])];
}
cs_export_emit($format, 'agentes_' . date('Ymd'), $header, $rows, ['title' => 'Equipo comercial', 'orientation' => 'landscape']);
return;
