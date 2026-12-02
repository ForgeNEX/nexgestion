<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · eliminar un registro del historial.
 * cs_communications no tiene deleted_at: borrado definitivo + auditoría.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$cm = cs_fetch('cs_communications', $id);
if (!$cm) return ['ok' => false, 'msg' => 'Comunicación no encontrada.', 'type' => 'error'];

if (cs_role() === 'agente' && (int)$cm['agent_id'] !== cs_agent_id()) {
    return ['ok' => false, 'msg' => 'Esta comunicación no pertenece a tu cartera.', 'type' => 'error'];
}

$label = (cs_channels()[$cm['channel']]['label'] ?? $cm['channel']) . ' · ' . ($cm['subject'] ?: $cm['outcome'] ?: cs_datetime_es($cm['completed_at'] ?: $cm['scheduled_at'] ?: $cm['created_at']));
$pdo->prepare('DELETE FROM cs_communications WHERE id = ?')->execute([$id]);
cs_audit('comunicaciones', $id, 'eliminar', null, $label, null);

return ['ok' => true, 'msg' => 'Comunicación eliminada del historial.'];
