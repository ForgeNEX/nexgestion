<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comisiones.gestionar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMISIONES · recibo de liquidación PDF de un agente en un periodo.
 * Enlazado desde la card de agente: &agent_id=&month=&year=. Lista las
 * comisiones PENDIENTES del periodo (lo que se le va a liquidar), con subtotal,
 * total y línea de firma. Emite HTML imprimible (cs_pdf_shell) y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_comisiones.php';

cs_require('gestionar');

$agentId = (int)($_GET['agent_id'] ?? $_POST['agent_id'] ?? 0);
$month   = (int)($_GET['month'] ?? $_POST['month'] ?? date('n'));
$year    = (int)($_GET['year'] ?? $_POST['year'] ?? date('Y'));
if ($month < 1 || $month > 12) $month = (int)date('n');
if ($year < 2000 || $year > 2100) $year = (int)date('Y');
$pm = sprintf('%04d-%02d', $year, $month);

$agent = $agentId ? cs_fetch('cs_agents', $agentId, true) : null;
$agentName = $agent ? cs_agent_name($agent) : ('Agente #' . $agentId);

$rows = cs_com_liquidacion_rows($pdo, $agentId, $pm);

$body  = '<div class="kv">';
$body .= '<p><b>Agente:</b> ' . s($agentName) . '</p>';
$body .= '<p><b>Periodo de liquidación:</b> ' . s(sprintf('%02d/%04d', $month, $year)) . '</p>';
if ($agent) {
    $body .= '<p><b>NIF:</b> ' . s((string)($agent['nif'] ?? '—')) . '</p>';
    $body .= '<p><b>Tipo de contrato:</b> ' . s(cs_contract_types()[$agent['contract_type'] ?? ''] ?? '—') . '</p>';
    $body .= '<p><b>Email:</b> ' . s((string)($agent['email'] ?? '—')) . '</p>';
    $body .= '<p><b>Perfil comisión:</b> ' . s(cs_commission_profiles()[$agent['commission_profile'] ?? ''] ?? '—') . '</p>';
}
$body .= '</div>';

$body .= '<div class="section-title">Comisiones pendientes de liquidar</div>';
$body .= '<table><thead><tr>'
       . '<th>Póliza</th><th>Cliente</th><th>Compañía</th><th>Tipo</th>'
       . '<th style="text-align:right">Prima</th><th style="text-align:right">%</th><th style="text-align:right">Comisión</th>'
       . '</tr></thead><tbody>';
$total = 0.0;
if (!$rows) {
    $body .= '<tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:14px">No hay comisiones pendientes en este periodo.</td></tr>';
}
foreach ($rows as $r) {
    $total += (float)($r['commission_amount'] ?? 0);
    $body .= '<tr>'
        . '<td>' . s((string)($r['policy_number_cache'] ?: '#' . (int)$r['policy_id'])) . '</td>'
        . '<td>' . s((string)($r['client_name_cache'] ?: '—')) . '</td>'
        . '<td>' . s((string)($r['company_name_cache'] ?: '—')) . '</td>'
        . '<td>' . s(cs_type_label($r['insurance_type'])) . '</td>'
        . '<td style="text-align:right">' . cs_money($r['premium_amount']) . '</td>'
        . '<td style="text-align:right">' . ($r['commission_rate'] !== null ? cs_pct($r['commission_rate']) : '—') . '</td>'
        . '<td style="text-align:right">' . cs_money($r['commission_amount']) . '</td>'
        . '</tr>';
}
$body .= '<tr class="total-row"><td colspan="6" style="text-align:right">TOTAL A LIQUIDAR</td>'
       . '<td style="text-align:right">' . cs_money($total) . '</td></tr>';
$body .= '</tbody></table>';

$body .= '<div style="margin-top:34px;display:flex;justify-content:space-between;gap:40px">'
       . '<div style="flex:1"><p style="border-top:1px solid #64748b;padding-top:6px;margin-top:40px;font-size:10px;color:#475569">Firma de la correduría</p></div>'
       . '<div style="flex:1"><p style="border-top:1px solid #64748b;padding-top:6px;margin-top:40px;font-size:10px;color:#475569">Recibí conforme · ' . s($agentName) . '</p></div>'
       . '</div>';

echo cs_pdf_shell('Liquidación de comisiones · ' . sprintf('%02d/%04d', $month, $year), $body, [
    'filters' => 'Agente: ' . $agentName . ' · Periodo ' . sprintf('%02d/%04d', $month, $year) . ' · Solo comisiones pendientes',
    'orientation' => 'portrait',
]);
return;
