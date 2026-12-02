<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_polizas.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PÓLIZAS · ficha de la póliza en PDF imprimible (cs_pdf_shell).
 * POST/GET id. Datos del contrato (cliente/compañía/agente, vigencia, primas,
 * estado), coberturas contratadas y notas, con branding de Ajustes.
 * Emite el body y termina (no-array).
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_polizas.php';

cs_require('ver');
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$p = cs_fetch('cs_polizas', $id);
if (!$p) { http_response_code(404); echo 'Póliza no encontrada.'; return; }

$cli = $p['client_id'] ? cs_fetch('cs_clients', (int)$p['client_id'], true) : null;
$statusL = cs_policy_statuses()[$p['status']]['label'] ?? $p['status'];
$freqL   = cs_frequencies()[$p['payment_frequency']]['label'] ?? $p['payment_frequency'];
$coverages = json_decode((string)$p['coverages'], true) ?: [];

// ── Datos del contrato ───────────────────────────────────────────────────────
$kv = '<div class="kv">'
    . '<p><b>Nº póliza</b> ' . s($p['policy_number']) . ' <span class="badge">' . s($statusL) . '</span></p>'
    . '<p><b>Tipo de seguro</b> ' . s(cs_type_label($p['insurance_type']) . ($p['insurance_ramo'] ? ' — ' . $p['insurance_ramo'] : '')) . '</p>'
    . '<p><b>Tomador / asegurado</b> ' . s((string)($p['client_name_cache'] ?: '—')) . '</p>'
    . '<p><b>NIF</b> ' . s($cli['nif'] ?? '—') . '</p>'
    . '<p><b>Compañía</b> ' . s((string)($p['company_name_cache'] ?: '—')) . '</p>'
    . '<p><b>Agente</b> ' . s((string)($p['agent_name_cache'] ?: '—')) . '</p>'
    . '<p><b>Fecha de inicio</b> ' . s(cs_date_es($p['start_date'])) . '</p>'
    . '<p><b>Fecha de vencimiento</b> ' . s(cs_date_es($p['end_date'])) . '</p>'
    . '<p><b>Prima anual</b> ' . s(cs_money($p['premium_annual'])) . '</p>'
    . '<p><b>Cuota (' . s($freqL) . ')</b> ' . s(cs_money($p['premium_amount'])) . '</p>'
    . '<p><b>Forma de pago</b> ' . s(cs_payment_methods()[$p['payment_method']] ?? '—') . '</p>'
    . '<p><b>Capital asegurado</b> ' . s($p['insured_capital'] !== null ? cs_money($p['insured_capital']) : '—') . '</p>'
    . '<p><b>Franquicia</b> ' . s($p['deductible'] !== null ? cs_money($p['deductible']) : '—') . '</p>'
    . '<p><b>Beneficiario</b> ' . s((string)($p['beneficiary'] ?: '—')) . '</p>'
    . '<p><b>' . s(cs_pol_object_label((string)$p['insurance_type'])) . '</b> ' . s((string)($p['insured_object'] ?: '—')) . '</p>'
    . '<p><b>Comisión</b> ' . s($p['commission_rate'] !== null ? cs_pct($p['commission_rate']) : 'Estructura de compañía') . '</p>'
    . '<p><b>Origen</b> ' . s(cs_pol_origins()[$p['origin']] ?? $p['origin']) . '</p>'
    . '<p><b>Alerta de renovación</b> ' . (int)$p['renewal_alert_days'] . ' días antes del vencimiento</p>'
    . '</div>';

// ── Coberturas contratadas ───────────────────────────────────────────────────
$cov = '<div class="section-title">Coberturas contratadas (' . count($coverages) . ')</div>';
if ($coverages) {
    $cov .= '<table><thead><tr><th style="width:30px">#</th><th>Cobertura</th></tr></thead><tbody>';
    foreach ($coverages as $i => $c) {
        $cov .= '<tr><td>' . ($i + 1) . '</td><td><span style="color:#059669">✔</span> ' . s((string)$c) . '</td></tr>';
    }
    $cov .= '</tbody></table>';
} else {
    $cov .= '<p style="color:#64748b;font-size:10.5px">Sin coberturas detalladas en la ficha.</p>';
}

$body = $kv . $cov;
if ($p['notes']) {
    $body .= '<div class="section-title">Notas internas</div><p style="font-size:10.5px;color:#475569;white-space:pre-line">' . s((string)$p['notes']) . '</p>';
}
$body .= '<p style="margin-top:10px;font-size:9px;color:#94a3b8">Documento informativo de la correduría. Las condiciones contractuales vigentes son las emitidas por '
       . s((string)($p['company_name_cache'] ?: 'la compañía aseguradora')) . '.</p>';

echo cs_pdf_shell('Ficha de póliza · ' . $p['policy_number'], $body, [
    'filters' => cs_type_label($p['insurance_type']) . ' · ' . $statusL,
]);
return;
