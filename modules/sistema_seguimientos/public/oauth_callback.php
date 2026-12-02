<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * OAuth callback. Recibe code + state desde el provider, valida state, hace
 * exchange code → access_token + refresh_token, persiste. Renderiza una página
 * HTML simple confirmando.
 *
 * Alias canónico: oauth/callback
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../views/_helpers.php';
require_once __DIR__ . '/../actions/_common.php';

$provider = (string)($_GET['provider'] ?? '');
$code = (string)($_GET['code'] ?? '');
$state = (string)($_GET['state'] ?? '');
$error = '';
$ok = false;

$cfg = gpc_oauth_provider_config($provider);
if (!$cfg) {
    $error = 'Provider no soportado o no especificado. Usa ?provider=hubspot|pipedrive.';
} elseif ($code === '' || $state === '') {
    $error = 'Falta code o state en la URL del callback.';
} else {
    $expectedState = (string)gpc_get_setting($pdo, 'crm_oauth_' . $provider . '_state', '');
    if (!hash_equals($expectedState, $state)) {
        $error = 'State no coincide. Posible CSRF.';
    } else {
        $clientId = (string)gpc_get_setting($pdo, 'crm_oauth_' . $provider . '_client_id', '');
        $clientSecret = (string)gpc_get_setting($pdo, 'crm_oauth_' . $provider . '_client_secret', '');
        $redirect = (string)gpc_get_setting($pdo, 'crm_oauth_redirect_uri', '');
        if ($clientId === '' || $clientSecret === '' || $redirect === '') {
            $error = 'Settings OAuth incompletos. Configura client_id, client_secret y redirect_uri.';
        } else {
            $params = http_build_query([
                'grant_type'    => 'authorization_code',
                'code'          => $code,
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri'  => $redirect,
            ]);
            $ctx = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $params, 'timeout' => 6, 'ignore_errors' => true,
            ]]);
            $resp = @file_get_contents($cfg['token'], false, $ctx);
            if ($resp === false) {
                $error = 'El provider no respondió.';
            } else {
                $d = json_decode($resp, true);
                if (!is_array($d) || empty($d['access_token'])) {
                    $error = 'Respuesta inesperada del provider: ' . (string)substr((string)$resp, 0, 200);
                } else {
                    $prefix = 'crm_oauth_' . $provider . '_';
                    gpc_set_setting($pdo, $prefix . 'access_token', (string)$d['access_token']);
                    if (!empty($d['refresh_token'])) gpc_set_setting($pdo, $prefix . 'refresh_token', (string)$d['refresh_token']);
                    if (!empty($d['expires_in'])) gpc_set_setting($pdo, $prefix . 'expires_at', (string)(time() + (int)$d['expires_in']));
                    gpc_set_setting($pdo, $prefix . 'state', ''); // invalida state
                    $ok = true;
                }
            }
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>OAuth callback · NEXGestion</title>
<style>
body { font-family: Inter, system-ui, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 40px 60px; }
.card { max-width: 480px; margin: 60px auto; background: white; border-radius: 12px; padding: 32px; box-shadow: 0 8px 32px rgba(15,23,42,0.05); }
h1 { margin: 0 0 16px; font-size: 22px; }
p { font-size: 14px; color: #475569; line-height: 1.5; }
.ok { background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; padding: 12px 16px; border-radius: 8px; }
.err { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; padding: 12px 16px; border-radius: 8px; }
.btn { display: inline-block; margin-top: 16px; padding: 10px 18px; background: #6366f1; color: white; text-decoration: none; border-radius: 8px; }
</style>
</head>
<body>
<div class="card">
    <?php if ($ok): ?>
        <h1>✓ Conectado a <?php echo s(strtoupper($provider)); ?></h1>
        <p class="ok">Tokens guardados. Ya puedes exportar prospectos y recibir webhooks autenticados.</p>
        <a href="router.php?view=gpc_config&amp;tab=integrations" class="btn">Volver a configuración</a>
    <?php else: ?>
        <h1>✗ OAuth fallido</h1>
        <p class="err"><?php echo s($error); ?></p>
        <a href="router.php?view=gpc_config&amp;tab=integrations" class="btn">Volver a configuración</a>
    <?php endif; ?>
</div>
</body>
</html>
<?php exit;
