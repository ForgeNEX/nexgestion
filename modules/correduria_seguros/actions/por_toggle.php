<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_portal_gestion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PORTAL · activar / desactivar un acceso existente.
 * POST id (cs_portal_users). Alterna activo ↔ inactivo, sincroniza
 * cs_clients.portal_access y audita el cambio. Los accesos pendientes de
 * activación se gestionan reenviando la invitación (por_invite).
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');

$id = (int)($_POST['id'] ?? 0);
$pu = $id > 0 ? cs_fetch('cs_portal_users', $id) : null;
if (!$pu) return ['ok' => false, 'msg' => 'Acceso al portal no encontrado.', 'type' => 'error'];

$cli  = cs_fetch('cs_clients', (int)$pu['client_id'], true);
$name = $cli ? cs_client_name($cli) : ('cliente #' . (int)$pu['client_id']);

if ($pu['status'] === 'pendiente_activacion') {
    return ['ok' => false, 'msg' => 'El acceso de ' . $name . ' está pendiente de activación: reenvía la invitación o espera a que fije su contraseña.', 'type' => 'error'];
}

$new = $pu['status'] === 'activo' ? 'inactivo' : 'activo';
if ($new === 'activo' && (string)$pu['password'] === '') {
    return ['ok' => false, 'msg' => $name . ' aún no tiene contraseña: envíale una invitación para que la establezca.', 'type' => 'error'];
}

$pdo->prepare("UPDATE cs_portal_users SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$new, $id]);
cs_audit('portal', $id, 'cambiar_estado', 'status', $pu['status'], $new);

// sincronizar el flag de la ficha del cliente
if ($cli && (int)$cli['portal_access'] !== ($new === 'activo' ? 1 : 0)) {
    $pdo->prepare("UPDATE cs_clients SET portal_access = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$new === 'activo' ? 1 : 0, (int)$cli['id']]);
    cs_audit('clientes', (int)$cli['id'], 'editar', 'portal_access', (string)(int)$cli['portal_access'], $new === 'activo' ? '1' : '0');
}

return ['ok' => true, 'id' => $id,
        'msg' => 'Acceso al portal de ' . $name . ' → «' . cs_portal_statuses()[$new]['label'] . '».'];
