<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cumplimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CUMPLIMIENTO · registrar firma de un documento (modal fecha + firmante).
 * POST id + signed_date (opcional, hoy por defecto) + signer (opcional).
 * status→firmado. Si el tipo es consentimiento_rgpd sincroniza
 * cs_clients.gdpr_consent/gdpr_consent_date. Devuelve flash {ok,msg}.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_cumplimiento.php';

cs_require('gestionar');

$id  = (int)($_POST['id'] ?? 0);
$doc = cs_fetch('cs_compliance_docs', $id);
if (!$doc) return ['ok' => false, 'msg' => 'Documento no encontrado.', 'type' => 'error'];
if ($doc['status'] === 'firmado') {
    return ['ok' => false, 'msg' => 'El documento ya consta como firmado el ' . cs_date_es($doc['signed_date']) . '.', 'type' => 'error'];
}

$signedDate = trim((string)($_POST['signed_date'] ?? '')) ?: date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $signedDate)) $signedDate = date('Y-m-d');
$signer = trim((string)($_POST['signer'] ?? ''));

$notes = (string)($doc['notes'] ?? '');
if ($signer !== '') {
    $notes = trim($notes . ($notes !== '' ? "\n" : '') . 'Firmado por ' . $signer . ' el ' . cs_date_es($signedDate) . '.');
}

$pdo->prepare("UPDATE cs_compliance_docs SET status = 'firmado', signed_date = ?,
               issued_date = COALESCE(issued_date, ?), notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([$signedDate, $signedDate, $notes ?: null, $id]);
cs_audit('cumplimiento', $id, 'editar', 'status', $doc['status'], 'firmado');
cs_audit('cumplimiento', $id, 'editar', 'signed_date', $doc['signed_date'], $signedDate);

// Sincronizar el consentimiento RGPD del cliente (MOD-02)
if ($doc['doc_type'] === 'consentimiento_rgpd' && !empty($doc['client_id'])) {
    $cli = cs_fetch('cs_clients', (int)$doc['client_id'], true);
    if ($cli && (!(int)$cli['gdpr_consent'] || $cli['gdpr_consent_date'] !== $signedDate)) {
        $pdo->prepare("UPDATE cs_clients SET gdpr_consent = 1, gdpr_consent_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$signedDate, (int)$doc['client_id']]);
        cs_audit('clientes', (int)$doc['client_id'], 'editar', 'gdpr_consent', (string)(int)$cli['gdpr_consent'], '1');
    }
}

$label = cs_compliance_types()[$doc['doc_type']] ?? $doc['doc_type'];
return ['ok' => true, 'msg' => '«' . $label . '» de ' . ($doc['client_name_cache'] ?: 'cliente #' . $doc['client_id'])
       . ' firmado el ' . cs_date_es($signedDate) . ($signer !== '' ? ' por ' . $signer : '') . '.'];
