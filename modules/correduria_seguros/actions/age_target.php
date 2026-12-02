<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_agentes.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** AGENTES · fijar objetivo mensual (admin). */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$ag = cs_fetch('cs_agents', $id);
if (!$ag) return ['ok' => false, 'msg' => 'Agente no encontrado.', 'type' => 'error'];
$target = cs_dec($_POST['monthly_target'] ?? '');
$pdo->prepare("UPDATE cs_agents SET monthly_target = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$target, $id]);
cs_audit('agentes', $id, 'editar', 'monthly_target', $ag['monthly_target'], $target);
return ['ok' => true, 'msg' => 'Objetivo actualizado a ' . cs_money($target) . '.'];
