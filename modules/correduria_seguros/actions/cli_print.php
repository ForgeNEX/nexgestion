<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cliente_detalle.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/** CLIENTES · ficha imprimible (PDF) con pólizas, siniestros y cumplimiento. */
require_once __DIR__ . '/../includes/export.php';

cs_require('ver');
$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$cli = cs_fetch('cs_clients', $id);
if (!$cli) { http_response_code(404); echo 'Cliente no encontrado.'; return; }

$name = cs_client_name($cli);
$agente = $cli['agent_id'] ? cs_fetch('cs_agents', (int)$cli['agent_id'], true) : null;

$body = '<div class="kv">';
$pairs = [
    'Tipo' => cs_client_types()[$cli['client_type']]['label'] ?? '', 'NIF' => $cli['nif'],
    'Email' => $cli['email'], 'Teléfono' => $cli['phone_mobile'],
    'Dirección' => trim(($cli['address'] ?? '') . ', ' . ($cli['postal_code'] ?? '') . ' ' . ($cli['city'] ?? ''), ', '),
    'Provincia' => $cli['province'],
    'Estado' => cs_client_statuses()[$cli['status']]['label'] ?? '', 'Agente' => $agente ? cs_agent_name($agente) : '—',
    'RGPD' => $cli['gdpr_consent'] ? 'Firmado ' . cs_date_es($cli['gdpr_consent_date']) : 'Pendiente',
    'Alta' => cs_date_es($cli['created_at']),
];
foreach ($pairs as $k => $v) $body .= '<p><b>' . s($k) . '</b> ' . s((string)($v ?: '—')) . '</p>';
$body .= '</div>';

// Pólizas
$st = $pdo->prepare('SELECT * FROM cs_polizas WHERE client_id = ? AND deleted_at IS NULL ORDER BY end_date DESC');
$st->execute([$id]);
$body .= '<p class="section-title">Pólizas</p><table><thead><tr><th>Nº</th><th>Tipo</th><th>Compañía</th><th>Inicio</th><th>Vencimiento</th><th>Prima anual</th><th>Estado</th></tr></thead><tbody>';
$prima = 0.0; $n = 0;
foreach ($st->fetchAll() as $p) {
    $n++;
    if ($p['status'] === 'activa') $prima += (float)$p['premium_annual'];
    $body .= '<tr><td>' . s($p['policy_number']) . '</td><td>' . s(cs_type_label($p['insurance_type'])) . '</td><td>' . s((string)$p['company_name_cache'])
           . '</td><td>' . cs_date_es($p['start_date']) . '</td><td>' . cs_date_es($p['end_date']) . '</td><td>' . cs_money($p['premium_annual'])
           . '</td><td>' . s(cs_policy_statuses()[$p['status']]['label'] ?? $p['status']) . '</td></tr>';
}
if (!$n) $body .= '<tr><td colspan="7">Sin pólizas</td></tr>';
$body .= '<tr class="total-row"><td colspan="5">Prima total anual (activas)</td><td colspan="2">' . cs_money($prima) . '</td></tr></tbody></table>';

// Siniestros
$st = $pdo->prepare('SELECT * FROM cs_siniestros WHERE client_id = ? AND deleted_at IS NULL ORDER BY report_date DESC');
$st->execute([$id]);
$sins = $st->fetchAll();
if ($sins) {
    $body .= '<p class="section-title">Siniestros</p><table><thead><tr><th>Nº</th><th>Tipo</th><th>Fecha</th><th>Estado</th><th>Importe estimado</th><th>Liquidado</th></tr></thead><tbody>';
    foreach ($sins as $sx) {
        $body .= '<tr><td>' . s($sx['claim_number']) . '</td><td>' . s(cs_type_label($sx['type'])) . '</td><td>' . cs_date_es($sx['incident_date'])
               . '</td><td>' . s(cs_claim_statuses()[$sx['status']]['label'] ?? $sx['status']) . '</td><td>' . cs_money($sx['estimated_amount'])
               . '</td><td>' . cs_money($sx['settled_amount']) . '</td></tr>';
    }
    $body .= '</tbody></table>';
}

echo cs_pdf_shell('Ficha de cliente · ' . $name, $body, ['filters' => 'Cliente #' . $id . ' · ' . $cli['nif']]);
return;
