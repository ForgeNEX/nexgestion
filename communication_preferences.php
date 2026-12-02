<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/src/Mail/campaign_mailer.php';
require_once __DIR__ . '/src/Mail/campaign_preferences.php';

$email = strtolower(trim((string) ($_REQUEST['email'] ?? '')));
$token = strtolower(trim((string) ($_REQUEST['token'] ?? '')));
$mode = strtolower(trim((string) ($_REQUEST['mode'] ?? 'manage')));
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

$valid = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && campaign_preferences_token_is_valid($pdo, $email, $token);
$message = '';
$messageTone = 'info';
$snapshot = $valid ? campaign_suppression_get_preference_snapshot($pdo, $email) : [];

if ($valid && in_array($mode, ['unsubscribe', 'manage'], true)) {
    if ($mode === 'unsubscribe' && in_array($method, ['GET', 'POST'], true)) {
        $result = campaign_preferences_apply_unsubscribe($pdo, $email, 'public_unsubscribe_link');
        $message = (string) ($result['message'] ?? 'Baja aplicada.');
        $messageTone = ($result['ok'] ?? false) ? 'success' : 'error';
        $snapshot = is_array($result['snapshot'] ?? null) ? $result['snapshot'] : $snapshot;
    } elseif ($method === 'POST') {
        $intent = strtolower(trim((string) ($_POST['intent'] ?? '')));
        if ($intent === 'unsubscribe') {
            $result = campaign_preferences_apply_unsubscribe($pdo, $email, 'public_preference_center');
            $message = (string) ($result['message'] ?? 'Baja aplicada.');
            $messageTone = ($result['ok'] ?? false) ? 'success' : 'error';
            $snapshot = is_array($result['snapshot'] ?? null) ? $result['snapshot'] : $snapshot;
        } elseif ($intent === 'grant') {
            $result = campaign_preferences_apply_grant($pdo, $email, 'public_preference_center');
            $message = (string) ($result['message'] ?? 'Preferencia actualizada.');
            $messageTone = ($result['ok'] ?? false) ? 'success' : 'error';
            $snapshot = is_array($result['snapshot'] ?? null) ? $result['snapshot'] : $snapshot;
        }
    }
}

$isSuppressed = (bool) ($snapshot['suppressed'] ?? false);
$consentStatus = strtolower(trim((string) ($snapshot['marketing_consent_status'] ?? 'unknown')));
$statusLabel = $isSuppressed || $consentStatus === 'denied'
    ? 'No recibir campañas'
    : ($consentStatus === 'granted' ? 'Recibir campañas' : 'Sin preferencia confirmada');
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Preferencias de comunicación</title>
    <style>
        :root { color-scheme: light; }
        body { margin:0; font-family: system-ui, sans-serif; background:#f5f7fb; color:#162033; }
        .wrap { max-width:760px; margin:0 auto; padding:48px 20px; }
        .card { background:#fff; border:1px solid #e6eaf2; border-radius:24px; box-shadow:0 20px 60px rgba(20,36,80,.08); overflow:hidden; }
        .head { padding:32px 32px 20px; border-bottom:1px solid #eef2f8; }
        .body { padding:32px; }
        .eyebrow { font-size:12px; text-transform:uppercase; letter-spacing:.18em; color:#5b6b8c; margin:0 0 8px; }
        h1 { margin:0; font-size:34px; line-height:1.05; }
        p { line-height:1.6; color:#5a6784; }
        .tone { border-radius:16px; padding:14px 16px; margin-bottom:20px; font-size:14px; }
        .tone-success { background:#ecfdf5; color:#166534; border:1px solid #bbf7d0; }
        .tone-error { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; }
        .tone-info { background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; }
        .grid { display:grid; gap:16px; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); margin:24px 0 28px; }
        .stat { border:1px solid #e6eaf2; border-radius:18px; padding:18px; background:#fafcff; }
        .stat small { display:block; font-size:11px; text-transform:uppercase; letter-spacing:.16em; color:#72809d; margin-bottom:8px; }
        .stat strong { font-size:20px; color:#162033; }
        form { display:flex; flex-wrap:wrap; gap:12px; margin-top:20px; }
        button { border:0; border-radius:14px; padding:14px 18px; font-weight:700; cursor:pointer; }
        .btn-primary { background:#2952f3; color:#fff; }
        .btn-muted { background:#eef2f8; color:#162033; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <div class="head">
                <p class="eyebrow">Comunicación CRM</p>
                <h1>Preferencias de campañas</h1>
            </div>
            <div class="body">
                <?php if (!$valid): ?>
                    <div class="tone tone-error">El enlace no es válido o ha sido alterado.</div>
                    <p>Solicita un nuevo correo desde el CRM o usa una campaña reciente para acceder al centro de preferencias.</p>
                <?php else: ?>
                    <?php if ($message !== ''): ?>
                        <div class="tone tone-<?php echo s($messageTone); ?>"><?php echo s($message); ?></div>
                    <?php endif; ?>
                    <p>Este centro controla solo comunicaciones comerciales y campañas. Los avisos transaccionales del CRM pueden seguir enviándose si son necesarios para la operación.</p>
                    <div class="grid">
                        <div class="stat">
                            <small>Email</small>
                            <strong><?php echo s($email); ?></strong>
                        </div>
                        <div class="stat">
                            <small>Estado actual</small>
                            <strong><?php echo s($statusLabel); ?></strong>
                        </div>
                        <div class="stat">
                            <small>Consentimiento</small>
                            <strong><?php echo s($consentStatus); ?></strong>
                        </div>
                    </div>
                    <form method="post">
                        <input type="hidden" name="email" value="<?php echo s($email); ?>">
                        <input type="hidden" name="token" value="<?php echo s($token); ?>">
                        <input type="hidden" name="mode" value="manage">
                        <button class="btn-primary" type="submit" name="intent" value="grant">Quiero seguir recibiendo campañas</button>
                        <button class="btn-muted" type="submit" name="intent" value="unsubscribe">Darme de baja de campañas</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
