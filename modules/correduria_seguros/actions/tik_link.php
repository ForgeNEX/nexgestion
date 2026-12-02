<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_ticket_detalle.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TICKETS · vincular/desvincular póliza o siniestro del ticket.
 * POST id + op=link|unlink + kind=policy|siniestro (+target_id al vincular).
 * Al vincular valida que el registro exista y sea del mismo cliente.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$tik = cs_fetch('cs_tickets', $id);
if (!$tik) return ['ok' => false, 'msg' => 'Ticket no encontrado.', 'type' => 'error'];

$op   = (string)($_POST['op'] ?? '');
$kind = (string)($_POST['kind'] ?? '');
if (!in_array($op, ['link', 'unlink'], true) || !in_array($kind, ['policy', 'siniestro'], true)) {
    return ['ok' => false, 'msg' => 'Operación de vínculo no reconocida.', 'type' => 'error'];
}
$col   = $kind === 'policy' ? 'policy_id' : 'siniestro_id';
$noun  = $kind === 'policy' ? 'póliza' : 'siniestro';

if ($op === 'unlink') {
    if (empty($tik[$col])) return ['ok' => false, 'msg' => 'El ticket no tiene ' . $noun . ' vinculada.', 'type' => 'error'];
    $pdo->prepare("UPDATE cs_tickets SET {$col} = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
    cs_audit('tickets', $id, 'editar', $col, (string)$tik[$col], null);
    return ['ok' => true, 'id' => $id, 'msg' => ucfirst($noun) . ' desvinculada del ticket ' . $tik['ticket_number'] . '.'];
}

$targetId = (int)($_POST['target_id'] ?? 0);
$target   = $targetId > 0 ? cs_fetch($kind === 'policy' ? 'cs_polizas' : 'cs_siniestros', $targetId) : null;
if (!$target) return ['ok' => false, 'msg' => 'Selecciona ' . ($kind === 'policy' ? 'la póliza' : 'el siniestro') . ' a vincular.', 'type' => 'error'];
if (!empty($tik['client_id']) && (int)$target['client_id'] !== (int)$tik['client_id']) {
    return ['ok' => false, 'msg' => 'El registro pertenece a otro cliente.', 'type' => 'error'];
}

$pdo->prepare("UPDATE cs_tickets SET {$col} = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$targetId, $id]);
cs_audit('tickets', $id, 'editar', $col, $tik[$col] !== null ? (string)$tik[$col] : null, (string)$targetId);

$ref = $kind === 'policy' ? (string)$target['policy_number'] : (string)$target['claim_number'];
return ['ok' => true, 'id' => $id, 'msg' => ucfirst($noun) . ' ' . $ref . ' vinculada al ticket ' . $tik['ticket_number'] . '.'];
