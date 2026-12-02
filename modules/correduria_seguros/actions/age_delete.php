<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_agentes.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** AGENTES · borrado suave. */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$ag = cs_fetch('cs_agents', $id);
if (!$ag) return ['ok' => false, 'msg' => 'Agente no encontrado.', 'type' => 'error'];
$pdo->prepare("UPDATE cs_agents SET deleted_at = CURRENT_TIMESTAMP, status = 'inactivo' WHERE id = ?")->execute([$id]);
cs_audit('agentes', $id, 'eliminar', null, cs_agent_name($ag), null);
return ['ok' => true, 'msg' => 'Agente «' . cs_agent_name($ag) . '» dado de baja.'];
