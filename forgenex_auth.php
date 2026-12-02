<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/vendor/autoload.php';

use App\Auth\ForgeNexSso;
use App\Marketplace\ControlPlaneClient;

function forgenex_auth_error(int $status, string $message): void
{
    http_response_code($status);
    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Acceso ForgeNEX</title>';
    echo '<main style="max-width:36rem;margin:10vh auto;padding:2rem;font:1rem/1.5 system-ui"><h1>Acceso con ForgeNEX</h1><p>';
    echo htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '</p><a href="' . htmlspecialchars(app_path('login.php'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">Volver al acceso local</a></main></html>';
    exit;
}

if (!CRM_INSTALLED) {
    header('Location: ' . app_path('install.php'));
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    forgenex_auth_error(405, 'Método no permitido.');
}
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (!in_array($path, ['/auth/forgenex/login', '/auth/forgenex/callback'], true)) {
    forgenex_auth_error(404, 'Ruta de acceso desconocida.');
}

try {
    $domain = ForgeNexSso::tenantDomain((string) app_env('TENANT_DOMAIN', ''));
    $issuer = (string) app_env('FORGENEX_SSO_ISSUER', ForgeNexSso::ISSUER);
    $metadata = ForgeNexSso::discovery($issuer);
    $provider = ForgeNexSso::provider($metadata, $domain);
} catch (Throwable $error) {
    error_log('ForgeNEX SSO configuration: ' . get_class($error));
    forgenex_auth_error(503, 'El acceso con ForgeNEX no está disponible temporalmente.');
}

auth_start_session();
header('Cache-Control: no-store');

if ($path === '/auth/forgenex/login') {
    try {
        $nonce = bin2hex(random_bytes(32));
        $url = $provider->getAuthorizationUrl(['scope' => ['openid', 'email', 'profile'], 'nonce' => $nonce]);
        $_SESSION['forgenex_sso'] = [
            'state' => $provider->getState(),
            'nonce' => $nonce,
            'code_verifier' => $provider->getPkceCode(),
            'until' => time() + 600,
        ];
        session_write_close();
        header('Location: ' . $url, true, 302);
        exit;
    } catch (Throwable $error) {
        error_log('ForgeNEX SSO start: ' . get_class($error));
        forgenex_auth_error(503, 'No se pudo iniciar el acceso con ForgeNEX.');
    }
}

$pending = $_SESSION['forgenex_sso'] ?? null;
unset($_SESSION['forgenex_sso']);
if (isset($_GET['error'])) {
    forgenex_auth_error(403, 'ForgeNEX no autorizó el acceso a este CRM.');
}
try {
    $pending = ForgeNexSso::validPending($pending, $_GET['state'] ?? null, $_GET['code'] ?? null, $_GET['iss'] ?? null);
} catch (InvalidArgumentException) {
    forgenex_auth_error(400, 'La solicitud ha caducado o no corresponde a esta sesión.');
}
$code = (string) $_GET['code'];

try {
    $provider->setPkceCode($pending['code_verifier']);
    $token = $provider->getAccessToken('authorization_code', ['code' => $code]);
    $idToken = $token->getValues()['id_token'] ?? null;
    if (!is_string($idToken)) {
        throw new RuntimeException('Falta id_token.');
    }
    $identity = ForgeNexSso::verifiedClaims(
        $idToken,
        ForgeNexSso::jwks((string) $metadata['jwks_uri']),
        $domain,
        (string) $pending['nonce']
    );

    $tenantSlug = strtolower(trim((string) app_env('TENANT_SLUG', '')));
    if ($tenantSlug !== '') {
        $billing = (new ControlPlaneClient(
            defined('CONTROL_PLANE_URL') ? CONTROL_PLANE_URL : '',
            defined('CONTROL_PLANE_INTEGRATION_CLIENT_ID') ? CONTROL_PLANE_INTEGRATION_CLIENT_ID : '',
            defined('CONTROL_PLANE_INTEGRATION_CLIENT_SECRET') ? CONTROL_PLANE_INTEGRATION_CLIENT_SECRET : ''
        ))->fetchTenantBillingAccess($tenantSlug);
        $mode = (string) ($billing['access']['mode'] ?? '');
        if (($billing['ok'] ?? false) && in_array($mode, ['payment_required', 'suspended'], true)) {
            forgenex_auth_error(403, 'El acceso a este tenant está suspendido.');
        }
    }

    $user = ForgeNexSso::linkStaff($pdo, $identity);
    auth_start_user_session($pdo, $user);
    audit_log_staff_login_attempt($pdo, (string) $user['email'], true, (int) $user['id']);
    header('Location: ' . app_path('admin.php'), true, 302);
    exit;
} catch (Throwable $error) {
    error_log('ForgeNEX SSO callback: ' . get_class($error));
    forgenex_auth_error(403, 'No se pudo validar tu acceso con ForgeNEX. Contacta con el administrador del CRM.');
}
