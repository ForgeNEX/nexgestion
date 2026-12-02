<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    header('Location: install.php');
    exit;
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/src/Security/SecurityPolicy.php';
require_once __DIR__ . '/src/Security/TwoFactorAuth.php';

use App\Security\SecurityPolicy;
use App\Security\TwoFactorAuth;

// This is the sole staff page allowed to resolve an otherwise incomplete 2FA
// account. It intentionally renders no CRM navigation or operational content.
$enrollmentUser = auth_get_current_user($pdo, true);
if (!is_array($enrollmentUser) || (int) ($enrollmentUser['id'] ?? 0) <= 0) {
    header('Location: ' . app_path('login.php'));
    exit;
}

if (SecurityPolicy::hasConfirmedTwofa($enrollmentUser)) {
    header('Location: ' . app_path('admin.php'));
    exit;
}

$userId = (int) $enrollmentUser['id'];
auth_start_session();
$lockedSessionUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($lockedSessionUserId !== $userId) {
    auth_logout($pdo);
    header('Location: ' . app_path('login.php'));
    exit;
}

$setupSecretKey = 'security_twofa_enrollment_secret';
$setupUserKey = 'security_twofa_enrollment_user_id';
$setupStartedKey = 'security_twofa_enrollment_started_at';
$setupSecret = (string) ($_SESSION[$setupSecretKey] ?? '');
$setupUserId = (int) ($_SESSION[$setupUserKey] ?? 0);
$setupStartedAt = (int) ($_SESSION[$setupStartedKey] ?? 0);
if ($setupSecret === '' || $setupUserId !== $userId || $setupStartedAt <= 0 || $setupStartedAt < (time() - 900)) {
    $setupSecret = TwoFactorAuth::generateSecret();
    $_SESSION[$setupSecretKey] = $setupSecret;
    $_SESSION[$setupUserKey] = $userId;
    $_SESSION[$setupStartedKey] = time();
}

$error = '';
$recoveryCodes = [];
$enrollmentComplete = false;
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!app_verify_same_origin_request() || !app_csrf_validate((string) ($_POST['_csrf'] ?? ''))) {
        $error = 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.';
    } elseif (strtolower(trim((string) ($_POST['action'] ?? ''))) !== 'confirm') {
        $error = 'Acción de inscripción inválida.';
    } elseif ($setupSecret === '' || $setupUserId !== $userId || $setupStartedAt < (time() - 900)) {
        $error = 'El secreto de configuración ha caducado. Recarga la página para generar uno nuevo.';
    } elseif (!TwoFactorAuth::verifyTotp($setupSecret, trim((string) ($_POST['otp_code'] ?? '')))) {
        $error = 'El código de seis dígitos no es válido. Revisa la hora de tu dispositivo e inténtalo de nuevo.';
    } else {
        try {
            $recovery = TwoFactorAuth::generateRecoveryCodes(8);
            $stmt = $pdo->prepare(
                'UPDATE users
                 SET twofa_enabled = 1,
                     twofa_secret = :secret,
                     twofa_recovery_codes = :codes,
                     twofa_confirmed_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            );
            $stmt->execute([
                ':secret' => $setupSecret,
                ':codes' => json_encode($recovery['hashed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':id' => $userId,
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Staff user was not updated during two-factor enrollment.');
            }

            $recoveryCodes = $recovery['plain'];
            $enrollmentComplete = true;
            unset($_SESSION[$setupSecretKey], $_SESSION[$setupUserKey], $_SESSION[$setupStartedKey]);
        } catch (Throwable $e) {
            error_log('[twofa_setup] enrollment failed: ' . $e->getMessage());
            $error = 'No se pudo completar la configuración 2FA. Inténtalo de nuevo.';
        }
    }
}

$accountEmail = (string) ($enrollmentUser['email'] ?? '');
$otpUri = TwoFactorAuth::buildOtpAuthUri($accountEmail, $setupSecret, 'NEXGestion');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <base href="<?php echo s(app_path('/')); ?>">
    <title>Configurar verificación en dos pasos</title>
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 antialiased">
    <main class="min-h-screen flex items-center justify-center px-4 py-8">
        <section class="w-full max-w-xl rounded-2xl border border-slate-700/70 bg-slate-900 p-6 shadow-2xl sm:p-8" aria-labelledby="twofa-setup-title">
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-teal-300">Seguridad de la cuenta</p>
            <h1 id="twofa-setup-title" class="mt-2 text-2xl font-bold tracking-tight text-white">Configura la verificación en dos pasos</h1>
            <p class="mt-3 text-sm leading-6 text-slate-300">Tu organización requiere 2FA para acceder al CRM. Añade esta cuenta a tu aplicación autenticadora y confirma el código antes de continuar.</p>

            <?php if ($error !== ''): ?>
                <div class="mt-5 rounded-xl border border-red-400/30 bg-red-400/10 px-4 py-3 text-sm text-red-100" role="alert">
                    <?php echo s($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($enrollmentComplete): ?>
                <div class="mt-6 rounded-xl border border-amber-300/30 bg-amber-300/10 p-4" role="status">
                    <h2 class="font-semibold text-amber-100">Guarda tus códigos de recuperación</h2>
                    <p class="mt-1 text-sm text-amber-50/90">Solo se muestran ahora. Guárdalos en un lugar seguro y no los compartas.</p>
                    <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm text-white" aria-label="Códigos de recuperación">
                        <?php foreach ($recoveryCodes as $recoveryCode): ?>
                            <li class="rounded bg-slate-950/60 px-3 py-2"><?php echo s((string) $recoveryCode); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <a href="<?php echo s(app_path('admin.php')); ?>" class="mt-6 inline-flex w-full justify-center rounded-xl bg-teal-400 px-4 py-3 text-sm font-bold text-slate-950 transition hover:bg-teal-300 focus:outline-hidden focus:ring-2 focus:ring-teal-200 focus:ring-offset-2 focus:ring-offset-slate-900">Entrar al CRM</a>
            <?php else: ?>
                <ol class="mt-6 space-y-4 text-sm text-slate-200">
                    <li class="rounded-xl border border-slate-700 bg-slate-950/40 p-4">
                        <p class="font-semibold text-white">1. Añade la cuenta en tu aplicación autenticadora</p>
                        <p class="mt-2 text-slate-300">Introduce este secreto manualmente:</p>
                        <code class="mt-2 block break-all rounded-lg bg-slate-950 px-3 py-2 text-xs text-teal-200 select-all"><?php echo s($setupSecret); ?></code>
                        <p class="mt-3 text-xs text-slate-400">Cuenta: <?php echo s($accountEmail); ?> · Tipo: TOTP · 6 dígitos · 30 segundos</p>
                        <details class="mt-3 text-xs text-slate-400">
                            <summary class="cursor-pointer text-teal-300">Mostrar URI de configuración</summary>
                            <code class="mt-2 block break-all text-slate-300 select-all"><?php echo s($otpUri); ?></code>
                        </details>
                    </li>
                    <li class="rounded-xl border border-slate-700 bg-slate-950/40 p-4">
                        <p class="font-semibold text-white">2. Confirma el código actual</p>
                        <form method="post" class="mt-3 space-y-3">
                            <input type="hidden" name="_csrf" value="<?php echo s(app_csrf_token()); ?>">
                            <input type="hidden" name="action" value="confirm">
                            <label for="twofa-otp" class="block text-sm text-slate-200">Código de seis dígitos</label>
                            <input id="twofa-otp" name="otp_code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus class="mt-1 w-full rounded-xl border border-slate-600 bg-slate-900 px-4 py-3 text-center font-mono text-lg tracking-[0.35em] text-white outline-hidden focus:border-teal-300 focus:ring-2 focus:ring-teal-300/30" placeholder="123456">
                            <button type="submit" class="w-full rounded-xl bg-teal-400 px-4 py-3 text-sm font-bold text-slate-950 transition hover:bg-teal-300 focus:outline-hidden focus:ring-2 focus:ring-teal-200 focus:ring-offset-2 focus:ring-offset-slate-900">Confirmar 2FA</button>
                        </form>
                    </li>
                </ol>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
