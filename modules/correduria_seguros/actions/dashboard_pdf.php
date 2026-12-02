<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_dashboard.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PANEL · instantánea del cuadro de mando en PDF (KPIs + alertas clave).
 * Emite HTML imprimible (cs_pdf_shell) y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';

cs_require('ver');

$sc = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
$openStates = "'" . implode("','", cs_claim_open_states()) . "'";

$clientes = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND status = 'activo'{$sc}")->fetchColumn();
$polizas  = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$sc}")->fetchColumn();
$prima    = (float)$pdo->query("SELECT COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$sc}")->fetchColumn();
$comPend  = (float)$pdo->query("SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE status = 'pendiente'{$sc}")->fetchColumn();
$sinAb    = (int)$pdo->query("SELECT COUNT(*) FROM cs_siniestros WHERE deleted_at IS NULL AND status IN ({$openStates}){$sc}")->fetchColumn();
$renProx  = (int)$pdo->query("SELECT COUNT(*) FROM cs_renovaciones WHERE status IN ('pendiente','contactado','en_negociacion') AND expiry_date IS NOT NULL AND date(expiry_date) BETWEEN CURRENT_DATE AND '" . date('Y-m-d', strtotime('+30 days')) . "'{$sc}")->fetchColumn();

$body  = '<div class="kv">'
    . '<p><b>Clientes activos:</b> ' . $clientes . '</p>'
    . '<p><b>Pólizas en cartera:</b> ' . $polizas . '</p>'
    . '<p><b>Prima anual en cartera:</b> ' . cs_money($prima) . '</p>'
    . '<p><b>Comisiones pendientes:</b> ' . cs_money($comPend) . '</p>'
    . '<p><b>Siniestros abiertos:</b> ' . $sinAb . '</p>'
    . '<p><b>Renovaciones ≤ 30 días:</b> ' . $renProx . '</p>'
    . '</div>';

// Próximas renovaciones
$ren = $pdo->query("SELECT * FROM cs_renovaciones WHERE status IN ('pendiente','contactado','en_negociacion') AND expiry_date IS NOT NULL{$sc} ORDER BY date(expiry_date) ASC LIMIT 15")->fetchAll();
$body .= '<div class="section-title">Próximas renovaciones</div><table><thead><tr><th>Cliente</th><th>Póliza</th><th>Tipo</th><th>Vencimiento</th><th>Estado</th></tr></thead><tbody>';
if (!$ren) $body .= '<tr><td colspan="5" style="text-align:center;color:#94a3b8;padding:10px">Sin renovaciones próximas.</td></tr>';
foreach ($ren as $r) {
    $d = cs_days_until($r['expiry_date']);
    $body .= '<tr><td>' . s((string)($r['client_name_cache'] ?: '—')) . '</td>'
        . '<td>' . s((string)($r['policy_number_cache'] ?: '—')) . '</td>'
        . '<td>' . s(cs_type_label($r['insurance_type_cache'])) . '</td>'
        . '<td>' . cs_date_es($r['expiry_date']) . ($d !== null ? ' (' . $d . ' d)' : '') . '</td>'
        . '<td>' . s(cs_renewal_statuses()[$r['status']]['label'] ?? $r['status']) . '</td></tr>';
}
$body .= '</tbody></table>';

// Siniestros abiertos
$sin = $pdo->query("SELECT * FROM cs_siniestros WHERE deleted_at IS NULL AND status IN ({$openStates}){$sc}
                    ORDER BY CASE priority WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END, date(report_date) DESC LIMIT 15")->fetchAll();
$body .= '<div class="section-title">Siniestros abiertos</div><table><thead><tr><th>Nº</th><th>Cliente</th><th>Tipo</th><th>Declarado</th><th>Prioridad</th><th>Estado</th></tr></thead><tbody>';
if (!$sin) $body .= '<tr><td colspan="6" style="text-align:center;color:#94a3b8;padding:10px">No hay siniestros abiertos.</td></tr>';
foreach ($sin as $s) {
    $body .= '<tr><td>' . s((string)$s['claim_number']) . '</td>'
        . '<td>' . s((string)($s['client_name_cache'] ?: '—')) . '</td>'
        . '<td>' . s(cs_type_label($s['type'])) . '</td>'
        . '<td>' . cs_date_es($s['report_date']) . '</td>'
        . '<td>' . s(cs_priorities()[$s['priority']]['label'] ?? $s['priority']) . '</td>'
        . '<td>' . s(cs_claim_statuses()[$s['status']]['label'] ?? $s['status']) . '</td></tr>';
}
$body .= '</tbody></table>';

echo cs_pdf_shell('Cuadro de mando · ' . date('d/m/Y'), $body, [
    'filters' => cs_role() === 'agente' ? 'Cartera del agente en sesión' : 'Toda la correduría',
    'orientation' => 'portrait',
]);
return;
