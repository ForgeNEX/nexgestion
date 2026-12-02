<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · cerrar una comunicación planificada.
 * POST id + status (completada|cancelada) + outcome? + duration_minutes?.
 * Solo actúa sobre planificadas; al completar sella completed_at. Flash-array.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$cm = cs_fetch('cs_communications', $id);
if (!$cm) return ['ok' => false, 'msg' => 'Comunicación no encontrada.', 'type' => 'error'];

if (cs_role() === 'agente' && (int)$cm['agent_id'] !== cs_agent_id()) {
    return ['ok' => false, 'msg' => 'Esta comunicación no pertenece a tu cartera.', 'type' => 'error'];
}

$new = trim((string)($_POST['status'] ?? 'completada'));
if (!isset(cs_comm_statuses()[$new])) {
    return ['ok' => false, 'msg' => 'Estado de comunicación no válido.', 'type' => 'error'];
}
if ($cm['status'] !== 'planificada') {
    $label = cs_comm_statuses()[$cm['status']]['label'] ?? $cm['status'];
    return ['ok' => false, 'msg' => 'Solo las comunicaciones planificadas admiten cambio de estado (esta está «' . $label . '»).', 'type' => 'error'];
}
if ($new === 'planificada') {
    return ['ok' => false, 'msg' => 'La comunicación ya está planificada.', 'type' => 'error'];
}

$outcome = trim((string)($_POST['outcome'] ?? ''));
$dur     = trim((string)($_POST['duration_minutes'] ?? ''));
$after = [
    'status'           => $new,
    'completed_at'     => $new === 'completada' ? date('Y-m-d H:i:s') : $cm['completed_at'],
    'outcome'          => $outcome !== '' ? $outcome : $cm['outcome'],
    'duration_minutes' => ($dur !== '' && (int)$dur >= 0) ? (int)$dur : $cm['duration_minutes'],
];
$pdo->prepare("UPDATE cs_communications SET status = ?, completed_at = ?, outcome = ?, duration_minutes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([$after['status'], $after['completed_at'], $after['outcome'], $after['duration_minutes'], $id]);
cs_audit_diff('comunicaciones', $id, $cm, $after, ['status' => 1, 'outcome' => 1, 'duration_minutes' => 1]);

$msg = $new === 'completada'
    ? 'Comunicación marcada como completada.'
    : 'Comunicación planificada cancelada.';
return ['ok' => true, 'id' => $id, 'msg' => $msg];
