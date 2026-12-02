<?php
require_once __DIR__ . '/_guard.php';
$guard = voip_bridge_action_bootstrap(__FILE__, ['voip_panel.configurar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$wsUrl = trim((string) ($_POST['ws_url'] ?? ''));
$sipDomain = trim((string) ($_POST['sip_domain'] ?? ''));
$sipUsername = trim((string) ($_POST['sip_username'] ?? ''));

if ($wsUrl === '' || $sipDomain === '' || $sipUsername === '') {
    return ['ok' => false, 'error' => 'Faltan datos para validar la cuenta.'];
}
if (!preg_match('/^wss?:\/\//i', $wsUrl)) {
    return ['ok' => false, 'error' => 'WS/WSS invalido.'];
}
if (!preg_match('/^[A-Za-z0-9_.\-@]+$/', $sipUsername)) {
    return ['ok' => false, 'error' => 'Usuario SIP invalido.'];
}

return [
    'ok' => true,
    'error' => null,
    'message' => 'Formato de cuenta valido. La prueba de registro real ocurre en el navegador con SIP.js.',
];
