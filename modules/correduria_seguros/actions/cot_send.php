<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cotizaciones.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COTIZACIONES · enviar propuesta al cliente (status→enviada + sent_at) o,
 * con op=reject, marcar rechazada por el cliente (botón del detalle).
 * Registra la comunicación (canal email) y, si hay cliente, dispara la
 * plantilla de envío manual si existe (cs_send_template).
 * POST id [, op=reject]. Devuelve flash {ok,msg,type}.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$quote = cs_fetch('cs_cotizaciones', $id);
if (!$quote) return ['ok' => false, 'msg' => 'Cotización no encontrada.', 'type' => 'error'];

$op = (string)($_POST['op'] ?? 'send');

// ── Marcar rechazada ─────────────────────────────────────────────────────────
if ($op === 'reject') {
    if (!in_array($quote['status'], ['borrador', 'enviada'], true)) {
        return ['ok' => false, 'msg' => 'Solo se pueden rechazar cotizaciones en borrador o enviadas.', 'type' => 'error'];
    }
    $pdo->prepare("UPDATE cs_cotizaciones SET status = 'rechazada', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
    cs_audit('cotizaciones', $id, 'editar', 'status', $quote['status'], 'rechazada');
    return ['ok' => true, 'msg' => 'Cotización ' . $quote['quote_number'] . ' marcada como rechazada.'];
}

// ── Enviar propuesta ─────────────────────────────────────────────────────────
if (!in_array($quote['status'], ['borrador', 'enviada'], true)) {
    return ['ok' => false, 'msg' => 'Solo se pueden enviar cotizaciones en borrador o ya enviadas (reenvío).', 'type' => 'error'];
}
$options = cs_cot_options($pdo, $id);
if (!$options) return ['ok' => false, 'msg' => 'La cotización no tiene opciones: añádelas antes de enviarla.', 'type' => 'error'];

$pdo->prepare("UPDATE cs_cotizaciones SET status = 'enviada', sent_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
if ($quote['status'] !== 'enviada') cs_audit('cotizaciones', $id, 'editar', 'status', $quote['status'], 'enviada');
cs_audit('cotizaciones', $id, 'editar', 'sent_at', $quote['sent_at'], date('Y-m-d H:i:s'));

$target = cs_cot_target_name($quote);
$best   = min(array_map(fn($o) => (float)$o['premium_annual'], $options));
$body   = 'Propuesta comparativa ' . $quote['quote_number'] . ' (' . cs_type_label($quote['insurance_type']) . ') con '
        . count($options) . ' opción(es), desde ' . cs_money($best) . '/año. Válida hasta ' . cs_date_es($quote['valid_until']) . '.';

// Rastro en el log de comunicaciones (MOD-10), vinculado a cliente o prospecto
cs_log_comm([
    'client_id'   => $quote['client_id'] ?: null,
    'prospect_id' => $quote['prospect_id'] ?: null,
    'agent_id'    => $quote['agent_id'] ?: null,
    'channel'     => 'email',
    'direction'   => 'saliente',
    'subject'     => 'Propuesta comparativa ' . $quote['quote_number'],
    'body'        => $body,
    'outcome'     => 'Propuesta enviada a ' . $target,
]);

// Si hay cliente, envío "real" simulado con la plantilla de envío manual (si existe)
$tplSent = false;
if ($quote['client_id']) {
    $tplSent = cs_send_template('manual', (int)$quote['client_id'], [
        'policy_number' => (string)$quote['quote_number'],
        'expiry_date'   => cs_date_es($quote['valid_until']),
    ]);
}

return ['ok' => true,
        'msg' => 'Propuesta ' . $quote['quote_number'] . ' enviada a ' . $target
               . ($tplSent ? ' (plantilla de email aplicada).' : '.')];
