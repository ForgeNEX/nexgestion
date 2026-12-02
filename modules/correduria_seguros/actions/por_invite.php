<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_portal_gestion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PORTAL · invitar / reenviar invitación.
 * POST client_id. Crea (o renueva) el acceso cs_portal_users en estado
 * pendiente_activacion con token aleatorio (caducidad 7 días vía updated_at +
 * job cs_job_portal_cleanup), marca cs_clients.portal_access, registra el
 * "email" simulado en comunicaciones (cs_log_comm) y devuelve flash con el
 * enlace de activación completo (extra activation_url) para poder probarlo.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');

$clientId = (int)($_POST['client_id'] ?? 0);
$cli = $clientId > 0 ? cs_fetch('cs_clients', $clientId) : null;
if (!$cli) return ['ok' => false, 'msg' => 'Cliente no encontrado.', 'type' => 'error'];

$name  = cs_client_name($cli);
$email = trim((string)($cli['email'] ?? ''));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'msg' => 'El cliente no tiene un email válido en su ficha. Añádelo antes de invitar.', 'type' => 'error'];
}

$st = $pdo->prepare('SELECT * FROM cs_portal_users WHERE client_id = ?');
$st->execute([$clientId]);
$pu = $st->fetch() ?: null;

if ($pu && $pu['status'] === 'activo') {
    return ['ok' => false, 'msg' => $name . ' ya tiene acceso activo al portal. Usa «Restablecer contraseña» si no puede entrar.', 'type' => 'error'];
}

// el email de acceso es único: comprueba colisión con otros accesos
$st = $pdo->prepare('SELECT id FROM cs_portal_users WHERE email = ? AND client_id != ?');
$st->execute([$email, $clientId]);
if ($st->fetchColumn()) {
    return ['ok' => false, 'msg' => 'El email ' . $email . ' ya se usa en el acceso al portal de otro cliente.', 'type' => 'error'];
}

$token = bin2hex(random_bytes(16));
if ($pu) {
    $pdo->prepare("UPDATE cs_portal_users SET email = ?, status = 'pendiente_activacion', activation_token = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$email, $token, (int)$pu['id']]);
    $puId  = (int)$pu['id'];
    $isNew = false;
} else {
    $pdo->prepare("INSERT INTO cs_portal_users (client_id, email, password, status, activation_token) VALUES (?,?,?,?,?)")
        ->execute([$clientId, $email, '', 'pendiente_activacion', $token]);
    $puId  = (int)$pdo->lastInsertId();
    $isNew = true;
}

// marcar el flag de acceso al portal en la ficha del cliente
if (!(int)$cli['portal_access']) {
    $pdo->prepare("UPDATE cs_clients SET portal_access = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$clientId]);
    cs_audit('clientes', $clientId, 'editar', 'portal_access', '0', '1');
}

// enlace de activación completo
$rel    = app_public_url('correduria/portal', ['token' => $token]);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$dir    = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$url    = !empty($_SERVER['HTTP_HOST']) ? $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir . '/' . $rel : $rel;

// "envío" del email de invitación (simulado en preview): rastro en MOD-10
$brand = (string)cs_setting_get('brand_name', 'Correduría');
cs_log_comm([
    'client_id' => $clientId,
    'agent_id'  => $cli['agent_id'] ? (int)$cli['agent_id'] : null,
    'channel'   => 'email',
    'direction' => 'saliente',
    'subject'   => 'Invitación al portal del cliente de ' . $brand,
    'body'      => "Hola {$name},\n\nYa puedes activar tu acceso al portal del cliente de {$brand}. Entra en el siguiente enlace y establece tu contraseña (caduca en 7 días):\n\n{$url}\n\nUn saludo.",
    'outcome'   => $isNew ? 'Invitación al portal (simulada)' : 'Reenvío de invitación al portal (simulada)',
]);

cs_audit('portal', $puId, $isNew ? 'invitar' : 'reinvitar', 'activation_token', null, 'token renovado · ' . $email);
cs_notify(1, 'portal', ($isNew ? 'Invitación al portal: ' : 'Invitación reenviada: ') . $name,
    $email . ' · caduca en 7 días', 'router.php?view=correduria_portal_gestion');

return ['ok' => true, 'id' => $puId, 'activation_url' => $url,
        'msg' => ($isNew ? 'Invitación enviada a ' : 'Invitación reenviada a ') . $email . '. Enlace de activación (7 días): ' . $url];
