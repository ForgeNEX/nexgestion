<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_clientes.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** CLIENTES · borrado suave (restaurable desde Ajustes → Papelera). */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$cli = cs_fetch('cs_clients', $id);
if (!$cli) return ['ok' => false, 'msg' => 'Cliente no encontrado.', 'type' => 'error'];

$pdo->prepare("UPDATE cs_clients SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
cs_audit('clientes', $id, 'eliminar', null, cs_client_name($cli), null);

return ['ok' => true, 'msg' => 'Cliente «' . cs_client_name($cli) . '» eliminado. Puedes restaurarlo desde la papelera.'];
