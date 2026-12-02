<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cumplimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CUMPLIMIENTO · entregar documento al cliente.
 * Modo A — POST id: documento existente → status entregado + issued_date,
 *   plantilla de envío manual si existe (cs_send_template) + cs_log_comm.
 * Modo B — POST op=request_gdpr + client_id: «Solicitar consentimiento» del
 *   tab RGPD → crea/actualiza el doc consentimiento_rgpd como entregado y
 *   registra el envío. Devuelve flash {ok,msg}.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_cumplimiento.php';

cs_require('gestionar');

$op = (string)($_POST['op'] ?? 'send');

// ── Modo B · solicitar consentimiento RGPD ──────────────────────────────────
if ($op === 'request_gdpr') {
    $clientId = (int)($_POST['client_id'] ?? 0);
    $client = $clientId > 0 ? cs_fetch('cs_clients', $clientId) : null;
    if (!$client) return ['ok' => false, 'msg' => 'Cliente no encontrado.', 'type' => 'error'];

    cs_cum_gdpr_doc($clientId, 'request');
    $tplSent = cs_send_template('manual', $clientId);
    cs_log_comm([
        'client_id' => $clientId, 'agent_id' => $client['agent_id'] ?: null,
        'channel' => 'email', 'direction' => 'saliente',
        'subject' => 'Solicitud de consentimiento RGPD',
        'body'    => 'Envío del documento de consentimiento para el tratamiento de datos personales (RGPD UE 2016/679).',
        'outcome' => 'Consentimiento RGPD solicitado a ' . cs_client_name($client),
    ]);
    return ['ok' => true, 'msg' => 'Consentimiento RGPD solicitado a ' . cs_client_name($client)
           . ($tplSent ? ' (plantilla de email aplicada).' : '.')];
}

// ── Modo A · entregar documento existente ──────────────────────────────────
$id  = (int)($_POST['id'] ?? 0);
$doc = cs_fetch('cs_compliance_docs', $id);
if (!$doc) return ['ok' => false, 'msg' => 'Documento no encontrado.', 'type' => 'error'];
if ($doc['status'] === 'firmado') {
    return ['ok' => false, 'msg' => 'El documento ya está firmado: no es necesario reenviarlo.', 'type' => 'error'];
}

$today = date('Y-m-d');
$pdo->prepare("UPDATE cs_compliance_docs SET status = 'entregado', issued_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([$today, $id]);
if ($doc['status'] !== 'entregado') cs_audit('cumplimiento', $id, 'editar', 'status', $doc['status'], 'entregado');
cs_audit('cumplimiento', $id, 'editar', 'issued_date', $doc['issued_date'], $today);

$label  = cs_compliance_types()[$doc['doc_type']] ?? $doc['doc_type'];
$client = !empty($doc['client_id']) ? cs_fetch('cs_clients', (int)$doc['client_id'], true) : null;
$policy = !empty($doc['policy_id']) ? cs_fetch('cs_polizas', (int)$doc['policy_id'], true) : null;

$tplSent = false;
if ($client) {
    $tplSent = cs_send_template('manual', (int)$client['id'], [
        'policy_number' => $policy['policy_number'] ?? '',
        'expiry_date'   => cs_date_es($doc['expiry_date']),
    ]);
    cs_log_comm([
        'client_id' => (int)$client['id'], 'policy_id' => $doc['policy_id'] ?: null,
        'agent_id'  => $client['agent_id'] ?: null,
        'channel'   => 'email', 'direction' => 'saliente',
        'subject'   => 'Entrega de documentación: ' . $label,
        'body'      => 'Entrega del documento normativo «' . $label . '»'
                     . ($policy ? ' vinculado a la póliza ' . $policy['policy_number'] : '') . '.',
        'outcome'   => 'Documento de cumplimiento entregado',
    ]);
}

return ['ok' => true, 'msg' => '«' . $label . '» entregado a ' . ($doc['client_name_cache'] ?: 'cliente #' . $doc['client_id'])
       . ($tplSent ? ' (plantilla de email aplicada).' : '.')];
