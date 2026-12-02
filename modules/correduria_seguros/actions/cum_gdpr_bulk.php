<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cumplimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CUMPLIMIENTO · RGPD en bloque sobre clientes seleccionados.
 * POST op=grant (+date opcional, hoy por defecto) | revoke, ids[] (clientes).
 * Actualiza cs_clients.gdpr_consent/gdpr_consent_date + auditoría y
 * crea/actualiza el doc consentimiento_rgpd de cada cliente (cs_cum_gdpr_doc).
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_cumplimiento.php';

cs_require('gestionar');

$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) return ['ok' => false, 'msg' => 'No hay clientes seleccionados.', 'type' => 'error'];
if (!in_array($op, ['grant', 'revoke'], true)) {
    return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
}

$date = trim((string)($_POST['date'] ?? '')) ?: date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');

$n = 0;
foreach ($ids as $cid) {
    $cli = cs_fetch('cs_clients', $cid);
    if (!$cli) continue;

    if ($op === 'grant') {
        $pdo->prepare("UPDATE cs_clients SET gdpr_consent = 1, gdpr_consent_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$date, $cid]);
        if (!(int)$cli['gdpr_consent']) cs_audit('clientes', $cid, 'editar', 'gdpr_consent', '0', '1');
        if ((string)$cli['gdpr_consent_date'] !== $date) cs_audit('clientes', $cid, 'editar', 'gdpr_consent_date', $cli['gdpr_consent_date'], $date);
        cs_cum_gdpr_doc($cid, 'grant', $date);
    } else {
        $pdo->prepare("UPDATE cs_clients SET gdpr_consent = 0, gdpr_consent_date = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$cid]);
        if ((int)$cli['gdpr_consent']) cs_audit('clientes', $cid, 'editar', 'gdpr_consent', '1', '0');
        cs_cum_gdpr_doc($cid, 'revoke');
    }
    $n++;
}

if (!$n) return ['ok' => false, 'msg' => 'Ningún cliente válido en la selección.', 'type' => 'error'];

return ['ok' => true, 'msg' => $op === 'grant'
    ? "Consentimiento RGPD registrado para {$n} cliente(s) con fecha " . cs_date_es($date) . '.'
    : "Consentimiento RGPD revocado para {$n} cliente(s)."];
