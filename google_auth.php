<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/portal_auth.php';
require_once __DIR__ . '/src/Auth/GoogleIdentity.php';
require_once __DIR__ . '/src/Auth/MobileGoogleLogin.php';
require_once __DIR__ . '/src/Marketplace/ControlPlaneClient.php';

use App\Auth\GoogleIdentity;
use App\Auth\MobileGoogleLogin;
use App\Marketplace\ControlPlaneClient;

/**
 * Presenta los rechazos terminales del flujo Google con el mismo lenguaje
 * visual SaaS del CRM, sin exponer una respuesta de texto plano al navegador.
 */
function render_google_auth_error(
    int $status,
    string $title,
    string $description,
    string $guidance,
    string $primaryUrl,
    string $primaryLabel,
    string $secondaryUrl,
    string $secondaryLabel
): void {
    http_response_code($status);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Content-Type: text/html; charset=utf-8');

    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeTitle = $escape($title);
    $safeDescription = $escape($description);
    $safeGuidance = $escape($guidance);
    $safePrimaryUrl = $escape($primaryUrl);
    $safePrimaryLabel = $escape($primaryLabel);
    $safeSecondaryUrl = $escape($secondaryUrl);
    $safeSecondaryLabel = $escape($secondaryLabel);
    ?>
    <!doctype html>
    <html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex,nofollow">
        <title><?= $safeTitle ?> · NEXGestión</title>
        <style>
            :root{color-scheme:light;--google-ink:#172033;--google-muted:#64748b;--google-line:#dbe2ec;--google-surface:#fff;--google-canvas:#f4f6fa;--google-brand:#3d63d8;--google-brand-soft:#edf2ff;--google-warning:#a96a29;--google-warning-soft:#fff7eb}
            *{box-sizing:border-box}
            body{margin:0;min-height:100vh;background:var(--google-canvas);color:var(--google-ink);font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
            .google-auth-page{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:2rem 1rem}
            .google-auth-shell{width:min(640px,100%)}
            .google-auth-brand{display:flex;align-items:center;gap:.65rem;margin:0 0 1rem .35rem;color:#53627b;font-size:.86rem;font-weight:800;letter-spacing:.01em}
            .google-auth-brand__mark{display:grid;place-items:center;width:2rem;height:2rem;border:1px solid #bfd0ff;border-radius:.7rem;background:var(--google-brand-soft);color:var(--google-brand);font-weight:900}
            .google-auth-card{padding:clamp(1.6rem,5vw,3rem);border:1px solid var(--google-line);border-radius:1.15rem;background:var(--google-surface);box-shadow:0 18px 50px rgba(27,42,73,.09)}
            .google-auth-status{display:inline-flex;align-items:center;gap:.45rem;padding:.35rem .65rem;border-radius:999px;background:var(--google-warning-soft);color:var(--google-warning);font-size:.7rem;font-weight:850;letter-spacing:.08em;text-transform:uppercase}
            .google-auth-status__dot{width:.45rem;height:.45rem;border-radius:50%;background:currentColor}
            .google-auth-title{margin:1.1rem 0 .7rem;font-size:clamp(1.75rem,5vw,2.5rem);letter-spacing:-.045em;line-height:1.08}
            .google-auth-description{max-width:48rem;margin:0;color:var(--google-muted);font-size:1rem;line-height:1.65}
            .google-auth-guidance{margin:1.35rem 0 0;padding:1rem 1.1rem;border:1px solid #e7ebf2;border-radius:.75rem;background:#fbfcfe;color:#475569;font-size:.86rem;line-height:1.55}
            .google-auth-actions{display:flex;flex-wrap:wrap;gap:.65rem;margin-top:1.7rem}
            .google-auth-button{display:inline-flex;align-items:center;justify-content:center;min-height:2.65rem;border:1px solid var(--google-line);border-radius:.65rem;padding:.65rem .9rem;background:#fff;color:var(--google-ink);font:inherit;font-size:.82rem;font-weight:800;text-decoration:none;transition:border-color .15s ease,background .15s ease,transform .15s ease}
            .google-auth-button:hover{border-color:#b6c5de;background:#f8faff;transform:translateY(-1px)}
            .google-auth-button:focus-visible{outline:3px solid #bfd0ff;outline-offset:2px}
            .google-auth-button:active{transform:translateY(1px)}
            .google-auth-button--primary{border-color:var(--google-brand);background:var(--google-brand);color:#fff}
            .google-auth-button--primary:hover{border-color:#3154c3;background:#3154c3}
            .google-auth-footer{margin:1rem .35rem 0;color:#8793a7;font-size:.7rem}
            @media(max-width:520px){.google-auth-actions .google-auth-button{width:100%}}
            @media(prefers-reduced-motion:reduce){.google-auth-button{transition:none}.google-auth-button:hover,.google-auth-button:active{transform:none}}
        </style>
    </head>
    <body>
    <main class="google-auth-page">
        <div class="google-auth-shell">
            <div class="google-auth-brand"><span class="google-auth-brand__mark" aria-hidden="true">N</span><span>NEXGestión</span></div>
            <section class="google-auth-card" aria-labelledby="google-auth-title" role="alert">
                <span class="google-auth-status"><span class="google-auth-status__dot" aria-hidden="true"></span>Acceso Google</span>
                <h1 id="google-auth-title" class="google-auth-title"><?= $safeTitle ?></h1>
                <p class="google-auth-description"><?= $safeDescription ?></p>
                <p class="google-auth-guidance"><?= $safeGuidance ?></p>
                <div class="google-auth-actions">
                    <a class="google-auth-button google-auth-button--primary" href="<?= $safePrimaryUrl ?>"><?= $safePrimaryLabel ?></a>
                    <a class="google-auth-button" href="<?= $safeSecondaryUrl ?>"><?= $safeSecondaryLabel ?></a>
                </div>
            </section>
            <p class="google-auth-footer">El acceso Google se habilita después de vincular la cuenta desde el perfil interno.</p>
        </div>
    </main>
    </body>
    </html>
    <?php
    exit;
}

if (!CRM_INSTALLED) { header('Location: install.php'); exit; }

$audience = strtolower(trim((string) ($_GET['audience'] ?? '')));
$action = strtolower(trim((string) ($_GET['action'] ?? 'start')));
if (!in_array($audience, ['staff', 'client', 'staff_link'], true)) { http_response_code(400); exit('Solicitud Google inválida.'); }
$tenantSlug = strtolower(trim((string) app_env('TENANT_SLUG', '')));
$baseUrl = rtrim((string) (app_public_base_url($pdo) ?? ''), '/');
if ($tenantSlug === '' || $baseUrl === '') { http_response_code(503); exit('El acceso Google no está configurado para este tenant.'); }
$client = new ControlPlaneClient((string) CONTROL_PLANE_URL, (string) CONTROL_PLANE_INTEGRATION_CLIENT_ID, (string) CONTROL_PLANE_INTEGRATION_CLIENT_SECRET);

if ($action === 'start') {
    auth_start_session();
    $intent = bin2hex(random_bytes(24));
    if ($audience === 'staff_link') {
        $user = auth_get_current_user($pdo);
        if (!$user) { header('Location: ' . app_path('login.php')); exit; }
        $_SESSION['google_auth_link_user_id'] = (int) $user['id'];
    }
    $_SESSION['google_auth_intent'] = $intent;
    $_SESSION['google_auth_audience'] = $audience;
    $_SESSION['google_auth_until'] = time() + 600;
    $returnUrl = $baseUrl . '/google_auth.php?action=complete&audience=' . rawurlencode($audience) . '&intent=' . rawurlencode($intent);
    $result = $client->startGoogleLogin($tenantSlug, $audience, $returnUrl);
    $url = trim((string) ($result['authorize_url'] ?? ''));
    if (!($result['ok'] ?? false) || $url === '') { http_response_code(503); exit('No se pudo iniciar Google: ' . s((string) ($result['error'] ?? 'configuración no disponible'))); }
    header('Location: ' . $url); exit;
}

$intent = (string) ($_GET['intent'] ?? '');
$grant = (string) ($_GET['grant'] ?? '');
if ((string) ($_GET['mobile'] ?? '') === '1') {
    if (!in_array($audience, ['staff', 'client'], true) || $grant === '') { http_response_code(400); exit('Solicitud móvil Google inválida.'); }
    $redeemed = $client->redeemGoogleLogin($tenantSlug, $audience, $grant);
    $identity = is_array($redeemed['identity'] ?? null) ? $redeemed['identity'] : [];
    if (!($redeemed['ok'] ?? false) || !MobileGoogleLogin::capture($audience, $intent, $identity, $redeemed)) { http_response_code(401); exit('No se pudo validar el acceso Google móvil.'); }
    header('Content-Type: text/html; charset=utf-8');
    $callback = 'nexgestion://auth/google?intent=' . rawurlencode($intent);
    echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><p>Acceso validado. Volviendo a NEXGestión…</p><script>location.replace(' . json_encode($callback) . ');</script><a href="' . s($callback) . '">Volver a la app</a>';
    exit;
}
auth_start_session();
if (!hash_equals((string) ($_SESSION['google_auth_intent'] ?? ''), $intent) || (string) ($_SESSION['google_auth_audience'] ?? '') !== $audience || (int) ($_SESSION['google_auth_until'] ?? 0) < time() || $grant === '') { http_response_code(400); exit('El acceso Google ha caducado o no corresponde a esta sesión.'); }
$redeemed = $client->redeemGoogleLogin($tenantSlug, $audience, $grant);
unset($_SESSION['google_auth_intent'], $_SESSION['google_auth_audience'], $_SESSION['google_auth_until']);
$identity = is_array($redeemed['identity'] ?? null) ? $redeemed['identity'] : [];
if (!($redeemed['ok'] ?? false) || !GoogleIdentity::valid($identity)) { http_response_code(401); exit('No se pudo validar la identidad Google.'); }

if ($audience === 'staff_link') {
    $userId = (int) ($_SESSION['google_auth_link_user_id'] ?? 0); unset($_SESSION['google_auth_link_user_id']);
    $currentUser = auth_get_current_user($pdo);
    if (!$currentUser || (int) ($currentUser['id'] ?? 0) !== $userId) { http_response_code(403); exit('La sesión interna ya no corresponde al enlace solicitado.'); }
    $linked = GoogleIdentity::link($pdo, 'staff', $userId, $identity, $userId);
    header('Location: ' . app_path('admin.php?view=perfil&google=' . (($linked['ok'] ?? false) ? 'linked' : 'error'))); exit;
}
if ($audience === 'staff') {
    $link = GoogleIdentity::find($pdo, 'staff', (string) $identity['sub']);
    if (!$link && !empty($redeemed['bootstrap_staff'])) {
        $bootstrapEmail = strtolower(trim((string) ($redeemed['bootstrap_email'] ?? '')));
        if ($bootstrapEmail !== '' && hash_equals($bootstrapEmail, strtolower(trim((string) $identity['email'])))) {
            $stmtBootstrap = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
            $stmtBootstrap->execute([':email' => $bootstrapEmail]);
            $bootstrapUserId = (int) ($stmtBootstrap->fetchColumn() ?: 0);
            if ($bootstrapUserId > 0) {
                $linked = GoogleIdentity::link($pdo, 'staff', $bootstrapUserId, $identity, null);
                if ($linked['ok'] ?? false) { $link = ['local_id' => $bootstrapUserId]; }
            }
        }
    }
    if (!$link) {
        render_google_auth_error(
            403,
            'Google aún no está vinculado',
            'Esta cuenta Google no está vinculada a un usuario interno de este CRM.',
            'Entra primero con tu correo y contraseña y, después, abre Mi perfil para vincular tu cuenta Google. Cuando lo hagas, podrás volver a iniciar sesión con un clic.',
            app_path('login.php'),
            'Entrar con contraseña',
            app_path('index.php'),
            'Volver a portada'
        );
    }
    $result = auth_attempt_google_login($pdo, (int) $link['local_id']);
    if ($result['ok'] ?? false) { header('Location: ' . app_path('admin.php')); exit; }
    header('Location: ' . app_path('login.php')); exit;
}

$link = GoogleIdentity::find($pdo, 'client', (string) $identity['sub']);
if (!$link) {
    $email = strtolower(trim((string) $identity['email']));
    $stmt = $pdo->prepare('SELECT a.client_id FROM client_portal_accounts a INNER JOIN clients c ON c.id=a.client_id WHERE LOWER(a.login_email)=LOWER(:email) AND a.is_active=1 AND c.client_type=:type AND c.lifecycle_stage=:stage');
    $stmt->execute([':email' => $email, ':type' => 'persona', ':stage' => 'cliente']);
    $matches = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($matches) === 1) { $clientId = (int) $matches[0]['client_id']; }
    elseif (count($matches) === 0 && GoogleIdentity::clientSignupEnabled($pdo)) {
        $name = trim((string) ($identity['name'] ?? '')) ?: $email;
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO clients (name,first_name,client_type,lifecycle_stage,email,country) VALUES (:name,:first_name,:type,:stage,:email,:country)')->execute([':name' => $name, ':first_name' => $name, ':type' => 'persona', ':stage' => 'cliente', ':email' => $email, ':country' => 'España']);
            $clientId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO client_portal_accounts (client_id,login_email,password_hash,is_active,created_at,updated_at) VALUES (:client_id,:email,:hash,1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute([':client_id' => $clientId, ':email' => $email, ':hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); http_response_code(409); exit('No se pudo crear la cuenta de cliente.'); }
    } else { http_response_code(403); exit(count($matches) > 1 ? 'Hay varias cuentas de portal para este correo. Contacta con soporte.' : 'No existe una cuenta de portal habilitada para este correo.'); }
    $linked = GoogleIdentity::link($pdo, 'client', $clientId, $identity);
    if (!($linked['ok'] ?? false)) { http_response_code(409); exit((string) ($linked['error'] ?? 'No se pudo vincular Google.')); }
    $link = ['local_id' => $clientId];
}
$result = portal_auth_attempt_google_login($pdo, (int) $link['local_id']);
if ($result['ok'] ?? false) { header('Location: ' . app_path('portal.php')); exit; }
header('Location: ' . app_path('portal.php')); exit;
