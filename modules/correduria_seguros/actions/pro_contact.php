<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_prospectos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PROSPECTOS · registrar contacto rápido desde la ficha.
 * POST id, channel (cs_channels), note. Crea la comunicación (MOD-10,
 * prospect_id), fija first_contact_at si es el primero (dispara el factor
 * «contactado en 24 h» del lead score) y recalcula el score. {ok,msg,score}.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_prospectos.php';

cs_require('editar');

$id      = (int)($_POST['id'] ?? 0);
$channel = trim((string)($_POST['channel'] ?? ''));
$note    = trim((string)($_POST['note'] ?? ''));

$p = cs_fetch('cs_prospectos', $id);
if (!$p) return ['ok' => false, 'msg' => 'Prospecto no encontrado.', 'type' => 'error'];
if (!isset(cs_channels()[$channel])) $channel = 'llamada';
if ($note === '') return ['ok' => false, 'msg' => 'Escribe una nota breve del contacto.', 'type' => 'error'];

cs_log_comm([
    'prospect_id' => $id, 'agent_id' => $p['agent_id'] ?: null,
    'channel' => $channel, 'direction' => 'saliente',
    'subject' => cs_channels()[$channel]['label'] . ' con el prospecto ' . $p['lead_number'],
    'body' => $note,
]);

$isFirst = empty($p['first_contact_at']);
$firstAt = $p['first_contact_at'] ?: date('Y-m-d H:i:s');
$score   = cs_lead_score(array_merge($p, ['first_contact_at' => $firstAt]));

$pdo->prepare("UPDATE cs_prospectos SET first_contact_at = ?, score = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([$firstAt, $score, $id]);

cs_audit('prospectos', $id, 'contactar', 'channel', null, $channel);
if ($isFirst) cs_audit('prospectos', $id, 'editar', 'first_contact_at', null, $firstAt);

return ['ok' => true, 'score' => $score,
        'msg' => 'Contacto registrado' . ($isFirst ? ' (primer contacto: score recalculado a ' . $score . ')' : '') . '.'];
