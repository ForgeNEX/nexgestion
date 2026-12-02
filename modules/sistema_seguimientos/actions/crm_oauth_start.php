<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** Genera la URL de authorize OAuth para el provider seleccionado. @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$provider = (string)gpc_post('provider', '');
$cfg = gpc_oauth_provider_config($provider);
if (!$cfg) return ['ok' => false, 'error' => 'Provider no soportado.'];
$clientId = (string)gpc_get_setting($pdo, 'crm_oauth_' . $provider . '_client_id', '');
$redirect = (string)gpc_get_setting($pdo, 'crm_oauth_redirect_uri', '');
if ($clientId === '' || $redirect === '') return ['ok' => false, 'error' => 'Falta client_id o redirect_uri.'];

$state = bin2hex(random_bytes(16));
gpc_set_setting($pdo, 'crm_oauth_' . $provider . '_state', $state);

$params = [
    'client_id'     => $clientId,
    'redirect_uri'  => $redirect,
    'scope'         => $cfg['scopes'],
    'state'         => $state,
    'response_type' => 'code',
];
$url = $cfg['authorize'] . '?' . http_build_query($params);
header('Content-Type: application/json');
echo json_encode(['ok' => true, 'authorize_url' => $url, 'state' => $state]);
exit;
