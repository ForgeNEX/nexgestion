<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_siniestros.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * SINIESTROS · informe PDF del expediente: ficha completa, importes,
 * peritación y timeline de gestiones (cs_pdf_shell). Emite y return.
 */
require_once __DIR__ . '/../includes/export.php';

cs_require('ver');
$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$sin = cs_fetch('cs_siniestros', $id);
if (!$sin) { http_response_code(404); echo 'Siniestro no encontrado.'; return; }

$pol = $sin['policy_id'] ? cs_fetch('cs_polizas', (int)$sin['policy_id'], true) : null;
$ag  = $sin['agent_id'] ? cs_fetch('cs_agents', (int)$sin['agent_id'], true) : null;

$dias = null;
if (!empty($sin['report_date'])) {
    $fin = !empty($sin['settled_at']) ? strtotime($sin['settled_at']) : time();
    $dias = max(0, (int)floor(($fin - strtotime($sin['report_date'])) / 86400));
}

// ── Ficha ────────────────────────────────────────────────────────────────────
$body = '<div class="kv">';
$pairs = [
    'Nº siniestro'      => $sin['claim_number'],
    'Ref. compañía'     => $sin['company_claim_number'] ?: '—',
    'Estado'            => cs_claim_statuses()[$sin['status']]['label'] ?? $sin['status'],
    'Prioridad'         => cs_priorities()[$sin['priority']]['label'] ?? $sin['priority'],
    'Tipo de seguro'    => cs_type_label($sin['type']),
    'Cliente'           => $sin['client_name_cache'] ?: '—',
    'Póliza'            => ($sin['policy_number_cache'] ?: '—') . ($sin['company_name_cache'] ? ' · ' . $sin['company_name_cache'] : ''),
    'Agente'            => $ag ? cs_agent_name($ag) : '—',
    'Fecha ocurrencia'  => cs_date_es($sin['incident_date']),
    'Fecha apertura'    => cs_date_es($sin['report_date']),
    'Lugar'             => $sin['location'] ?: '—',
    'Días abierto'      => $dias !== null ? $dias . ' días' : '—',
    'Importe reclamado' => cs_money($sin['estimated_amount']),
    'Indemnizado'       => cs_money($sin['settled_amount']),
    'Franquicia póliza' => $pol && $pol['deductible'] !== null ? cs_money($pol['deductible']) : '—',
    'Resuelto el'       => $sin['settled_at'] ? cs_datetime_es($sin['settled_at']) : '—',
];
foreach ($pairs as $k => $v) $body .= '<p><b>' . s($k) . '</b> ' . s((string)($v ?: '—')) . '</p>';
$body .= '</div>';

$body .= '<p class="section-title">Descripción del siniestro</p><p style="white-space:pre-line">' . s((string)$sin['description']) . '</p>';

if ($sin['adjuster_name']) {
    $body .= '<p class="section-title">Peritación</p><div class="kv">'
           . '<p><b>Perito</b> ' . s($sin['adjuster_name']) . '</p>'
           . '<p><b>Gabinete</b> ' . s((string)($sin['adjuster_company'] ?: '—')) . '</p>'
           . '<p><b>Teléfono</b> ' . s((string)($sin['adjuster_phone'] ?: '—')) . '</p>'
           . '<p><b>Visita</b> ' . cs_date_es($sin['adjuster_assigned_at']) . '</p></div>';
}
if ($sin['resolution_notes']) {
    $body .= '<p class="section-title">Resolución</p><p style="white-space:pre-line">' . s((string)$sin['resolution_notes']) . '</p>';
}

// ── Timeline de gestiones ────────────────────────────────────────────────────
$st = $pdo->prepare('SELECT * FROM cs_siniestro_gestiones WHERE siniestro_id = ? ORDER BY created_at DESC, id DESC');
$st->execute([$id]);
$gestiones = $st->fetchAll();
$body .= '<p class="section-title">Historial de gestiones (' . count($gestiones) . ')</p>'
       . '<table><thead><tr><th>Fecha</th><th>Tipo</th><th>Detalle</th><th>Usuario</th></tr></thead><tbody>';
if (!$gestiones) $body .= '<tr><td colspan="4">Sin gestiones registradas.</td></tr>';
foreach ($gestiones as $g) {
    $body .= '<tr><td>' . cs_date_es($g['date'] ?: $g['created_at'])
           . '</td><td><span class="badge">' . s(cs_gestion_types()[$g['action_type']]['label'] ?? $g['action_type']) . '</span></td>'
           . '<td>' . s((string)$g['description']) . '</td>'
           . '<td>' . s((int)$g['user_id'] === 1 ? 'Admin' : 'Usuario #' . (int)$g['user_id']) . '</td></tr>';
}
$body .= '</tbody></table>';

echo cs_pdf_shell('Informe de siniestro · ' . $sin['claim_number'], $body,
    ['filters' => ($sin['client_name_cache'] ?: 'Siniestro #' . $id) . ' · póliza ' . ($sin['policy_number_cache'] ?: '—')]);
return;
