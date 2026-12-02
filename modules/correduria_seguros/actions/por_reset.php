<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_portal_gestion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PORTAL · restablecer contraseña.
 * POST id (cs_portal_users). Genera un nuevo token de activación (caducidad
 * 7 días vía updated_at + cs_job_portal_cleanup) sin invalidar la contraseña
 * actual: al completar el enlace, el cliente fija la nueva. "Envía" el email
 * simulado (cs_log_comm) y devuelve flash con el enlace (activation_url).
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');

$id = (int)($_POST['id'] ?? 0);
$pu = $id > 0 ? cs_fetch('cs_portal_users', $id) : null;
if (!$pu) return ['ok' => false, 'msg' => 'Acceso al portal no encontrado.', 'type' => 'error'];

$cli = cs_fetch('cs_clients', (int)$pu['client_id']);
if (!$cli) return ['ok' => false, 'msg' => 'El cliente de este acceso no existe (quizá está en la papelera).', 'type' => 'error'];
$name = cs_client_name($cli);

if ($pu['status'] === 'inactivo') {
    return ['ok' => false, 'msg' => 'El acceso de ' . $name . ' está desactivado: actívalo antes de restablecer la contraseña.', 'type' => 'error'];
}

$token = bin2hex(random_bytes(16));
$pdo->prepare("UPDATE cs_portal_users SET activation_token = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$token, $id]);
cs_audit('portal', $id, 'reset_password', 'activation_token', null, 'token de restablecimiento generado');

$rel    = app_public_url('correduria/portal', ['token' => $token]);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$dir    = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$url    = !empty($_SERVER['HTTP_HOST']) ? $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir . '/' . $rel : $rel;

$brand = (string)cs_setting_get('brand_name', 'Correduría');
cs_log_comm([
    'client_id' => (int)$cli['id'],
    'agent_id'  => $cli['agent_id'] ? (int)$cli['agent_id'] : null,
    'channel'   => 'email',
    'direction' => 'saliente',
    'subject'   => 'Restablecimiento de contraseña del portal de ' . $brand,
    'body'      => "Hola {$name},\n\nHemos recibido una solicitud para restablecer tu contraseña del portal del cliente de {$brand}. Establece la nueva en este enlace (caduca en 7 días):\n\n{$url}\n\nSi no lo has pedido, ignora este mensaje.",
    'outcome'   => 'Reset de contraseña del portal (simulado)',
]);

return ['ok' => true, 'id' => $id, 'activation_url' => $url,
        'msg' => 'Enlace de restablecimiento generado para ' . $pu['email'] . ': ' . $url];
