<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    header('Location: install.php');
    exit;
}
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/src/Security/CaptchaVerifier.php';

use App\Security\CaptchaVerifier;
use App\Marketplace\ControlPlaneClient;

$error = null;
$billingPaymentUrl = '';
$checkTenantBillingAccess = static function (): array {
    $tenantSlug = strtolower(trim((string) app_env('TENANT_SLUG', '')));
    if ($tenantSlug === '') {
        return ['mode' => 'unavailable'];
    }
    $client = new ControlPlaneClient(
        defined('CONTROL_PLANE_URL') ? CONTROL_PLANE_URL : '',
        defined('CONTROL_PLANE_INTEGRATION_CLIENT_ID') ? CONTROL_PLANE_INTEGRATION_CLIENT_ID : '',
        defined('CONTROL_PLANE_INTEGRATION_CLIENT_SECRET') ? CONTROL_PLANE_INTEGRATION_CLIENT_SECRET : '',
    );
    $result = $client->fetchTenantBillingAccess($tenantSlug);
    $access = is_array($result['access'] ?? null) ? $result['access'] : [];
    $mode = strtolower(trim((string) ($access['mode'] ?? '')));
    if (!($result['ok'] ?? false) || !in_array($mode, ['allowed', 'payment_required', 'suspended'], true)) {
        return ['mode' => 'unavailable'];
    }
    $paymentUrl = trim((string) ($access['payment_url'] ?? ''));
    if ($paymentUrl !== '') {
        $parts = parse_url($paymentUrl);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            $paymentUrl = '';
        }
    }
    return ['mode' => $mode, 'payment_url' => $paymentUrl];
};
$currentUser = auth_get_current_user($pdo);
if (is_array($currentUser)) {
    $billingAccess = $checkTenantBillingAccess();
    if (in_array($billingAccess['mode'] ?? '', ['payment_required', 'suspended'], true)) {
        auth_logout($pdo);
        $billingPaymentUrl = (string) ($billingAccess['payment_url'] ?? '');
        $error = 'El acceso de este tenant está suspendido hasta completar el pago o regularizar la cuenta.';
    } else {
        header('Location: ' . app_path('admin.php'));
        exit;
    }
}

$email = trim((string) ($_POST['email'] ?? ''));
$requires2fa = auth_get_pending_2fa($pdo) !== null;
$pendingEmail = (string) ($_SESSION['auth_2fa_pending_email'] ?? '');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['login_form_ts'])) {
    $_SESSION['login_form_ts'] = time();
}
$captchaConfig = CaptchaVerifier::resolveConfig($pdo);
$captchaEnforced = CaptchaVerifier::shouldEnforce($captchaConfig, 'staff');
$tenantIdentity = app_tenant_public_identity($pdo);
$tenantName = (string) $tenantIdentity['name'];
$tenantPrivacyUrl = (string) $tenantIdentity['privacy_policy_url'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hp = trim((string) ($_POST['website'] ?? ''));
    if ($hp !== '') {
        usleep(350000);
        $error = 'Solicitud inválida.';
    }
    $elapsed = time() - (int) ($_SESSION['login_form_ts'] ?? time());
    if ($error === null && $elapsed < 2) {
        usleep(250000);
        $error = 'Solicitud inválida.';
    }
    if ($error === null && !app_csrf_validate((string) ($_POST['_csrf'] ?? ''))) {
        $error = 'Token de seguridad inválido.';
    }

    $authStep = strtolower(trim((string) ($_POST['auth_step'] ?? 'password')));
    if ($error === null && $authStep === 'password' && $captchaEnforced) {
        $captchaToken = trim((string) ($_POST['cf-turnstile-response'] ?? ''));
        $captchaVerify = CaptchaVerifier::verifyTurnstile($captchaConfig, $captchaToken, CaptchaVerifier::clientIp());
        if (!($captchaVerify['ok'] ?? false)) {
            $error = (string) ($captchaVerify['error'] ?? 'Captcha inválido.');
        }
    }
    if ($error === null && $authStep === '2fa') {
        $code = trim((string) ($_POST['otp_code'] ?? ''));
        $isRecovery = isset($_POST['use_recovery']) && (int) ($_POST['use_recovery'] ?? 0) === 1;
        $verify = auth_verify_pending_2fa($pdo, $code, $isRecovery);
        if (!($verify['ok'] ?? false)) {
            $requires2fa = true;
            $error = (string) ($verify['error'] ?? 'No se pudo verificar el segundo factor.');
        } else {
            $billingAccess = $checkTenantBillingAccess();
            if (in_array($billingAccess['mode'] ?? '', ['payment_required', 'suspended'], true)) {
                auth_logout($pdo);
                $billingPaymentUrl = (string) ($billingAccess['payment_url'] ?? '');
                $error = 'El acceso de este tenant está suspendido hasta completar el pago o regularizar la cuenta.';
                $requires2fa = false;
            } else {
                header('Location: ' . app_path('admin.php'));
                exit;
            }
        }
    } elseif ($error === null) {
        $password = (string) ($_POST['password'] ?? '');
        $result = auth_attempt_login($pdo, $email, $password);
        if (!($result['ok'] ?? false)) {
            if (!($result['requires_2fa'] ?? false)) {
                $error = (string) ($result['error'] ?? 'No se pudo iniciar sesión.');
            }
            $requires2fa = (bool) ($result['requires_2fa'] ?? false);
            $pendingEmail = (string) ($result['pending_email'] ?? $pendingEmail);
        } else {
            $billingAccess = $checkTenantBillingAccess();
            if (in_array($billingAccess['mode'] ?? '', ['payment_required', 'suspended'], true)) {
                auth_logout($pdo);
                $billingPaymentUrl = (string) ($billingAccess['payment_url'] ?? '');
                $error = 'El acceso de este tenant está suspendido hasta completar el pago o regularizar la cuenta.';
            } else {
                header('Location: ' . app_path('admin.php'));
                exit;
            }
        }
    }
    $_SESSION['login_form_ts'] = time();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?php echo s(app_path('/')); ?>">
    <title>Acceso equipo - <?php echo s($tenantName); ?></title>
    <link rel="icon" type="image/x-icon" href="<?php echo s(app_asset_url('assets/favicon.ico')); ?>">
    <link rel="manifest" href="<?php echo s(app_asset_url('manifest.webmanifest')); ?>">
    <meta name="theme-color" content="#1eb8a8">
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
    <script defer src="<?php echo s(app_asset_url('assets/js/pwa-register.js')); ?>"></script>
    <style>
        .access-page {
            min-height: 100dvh;
            display: grid;
            grid-template-columns: minmax(0, 1.16fr) minmax(30rem, 0.84fr);
            background: #ffffff;
        }
        .access-story {
            position: relative;
            isolation: isolate;
            min-height: 100dvh;
            overflow: hidden;
            display: flex;
            align-items: center;
            padding: clamp(2.5rem, 6vw, 7rem);
            background: #111827;
            color: #f8fafc;
        }
        .access-story__image,
        .access-story__image::after {
            position: absolute;
            inset: 0;
        }
        .access-story__image {
            z-index: 0;
            margin: 0;
        }
        .access-story__image::after {
            content: "";
            z-index: 1;
            background: linear-gradient(90deg, rgba(15, 23, 42, 0.98) 0%, rgba(15, 23, 42, 0.84) 42%, rgba(15, 23, 42, 0.30) 100%);
        }
        .access-story__image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: 68% center;
        }
        .access-story__content {
            position: relative;
            z-index: 1;
            max-width: 34rem;
        }
        .access-story__label {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 2rem;
            color: #f8fafc;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }
        .access-story__mark {
            width: 2.5rem;
            height: 2.5rem;
            object-fit: contain;
            border-radius: 0.75rem;
            background: rgba(255, 255, 255, 0.94);
            padding: 0.35rem;
        }
        .access-story__title {
            margin: 0;
            max-width: 12ch;
            font-size: clamp(2.5rem, 4.8vw, 5rem);
            font-weight: 800;
            line-height: 0.98;
            letter-spacing: -0.055em;
        }
        .access-story__copy {
            margin: 1.5rem 0 0;
            max-width: 30rem;
            color: #d7dee9;
            font-size: 1.08rem;
            line-height: 1.7;
        }
        .access-auth {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 3rem clamp(2rem, 5vw, 6.5rem);
            background: #ffffff;
        }
        .access-auth__inner {
            width: 100%;
            max-width: 34rem;
        }
        @media (max-width: 1023px) {
            .access-page { display: block; }
            .access-story { display: none; }
            .access-auth { min-height: 100dvh; padding: 2rem 1.25rem; }
        }
    </style>
</head>
<body class="access-page">
    <aside class="access-story">
        <figure class="access-story__image">
            <img src="assets/images/login-collaboration.webp" alt="Equipo revisando trabajo y documentación en una oficina">
        </figure>
        <div class="access-story__content">
            <div class="access-story__label">
                <img src="<?php echo s(app_path('assets/logo.png')); ?>" alt="" class="access-story__mark">
                <span><?php echo s($tenantName); ?></span>
            </div>
            <h2 class="access-story__title">Gestiona el trabajo con claridad.</h2>
            <p class="access-story__copy">Accede a la operativa diaria, el seguimiento de clientes y la información que necesita tu equipo.</p>
        </div>
    </aside>

    <main class="access-auth">
        <div class="access-auth__inner">
            <div class="mb-10 text-center">
                <img src="<?php echo s(app_path('assets/logo.png')); ?>" alt="<?php echo s($tenantName); ?>" class="h-20 w-auto mx-auto mb-8">
                <h1 class="text-2xl font-bold text-slate-900 mb-2">Iniciar sesión</h1>
                <p class="text-sm text-slate-500">Acceso de equipo para <span class="font-semibold text-slate-700"><?php echo s($tenantName); ?></span></p>
            </div>

            <?php if ($error): ?>
                <div class="mb-6 p-4 rounded-xl border border-red-100 bg-red-50 text-red-600 text-sm font-medium flex gap-3 items-start">
                    <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span><?php echo s($error); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($billingPaymentUrl !== ''): ?>
                <a href="<?php echo s($billingPaymentUrl); ?>" target="_blank" rel="noopener noreferrer" class="mb-6 w-full inline-flex justify-center py-3 px-4 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold rounded-xl shadow-xs transition-colors">Pagar y reactivar mi CRM</a>
            <?php endif; ?>

            <?php if (!$requires2fa): ?>
                <form method="post" class="space-y-5">
                    <input type="hidden" name="auth_step" value="password">
                    <input type="hidden" name="_csrf" value="<?php echo s(app_csrf_token()); ?>">
                    <input type="text" name="website" value="" autocomplete="off" tabindex="-1" class="hidden" aria-hidden="true">
                    
                    <div class="space-y-1.5">
                        <label class="block text-sm font-semibold text-slate-700">Correo electrónico</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207" /></svg>
                            </div>
                            <input type="email" name="email" value="<?php echo s($email); ?>" required class="w-full pl-10 pr-4 py-3 border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all text-slate-900 placeholder-slate-400" placeholder="tu@correo.com">
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex justify-between items-center">
                            <label class="block text-sm font-semibold text-slate-700">Contraseña</label>
                            <a href="<?php echo s(app_path('forgot_password.php?type=staff')); ?>" class="text-sm font-semibold text-indigo-600 hover:text-indigo-700 transition-colors">¿Has olvidado tu contraseña?</a>
                        </div>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg>
                            </div>
                            <input type="password" name="password" required class="w-full pl-10 pr-4 py-3 border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all text-slate-900" placeholder="••••••••">
                        </div>
                    </div>

                    <?php if ($captchaEnforced): ?>
                        <div class="pt-2">
                            <?php echo CaptchaVerifier::renderWidget($captchaConfig); ?>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="w-full py-3 px-4 bg-slate-900 hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-xs hover:shadow-md transition-all transform hover:-translate-y-0.5">
                        Entrar a mi cuenta
                    </button>
                </form>
                <div class="my-5 flex items-center gap-3 text-xs text-slate-400"><span class="h-px flex-1 bg-slate-200"></span><span>o</span><span class="h-px flex-1 bg-slate-200"></span></div>
                <a href="<?php echo s(app_path('auth/forgenex/login')); ?>" class="w-full h-10 inline-flex items-center justify-center gap-2 px-4 border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-sm font-bold rounded-lg shadow-xs transition-colors"><img src="<?php echo s(app_path('assets/forgenex-icono.png')); ?>" width="20" height="20" alt="" aria-hidden="true">Iniciar sesión con ForgeNEX</a>
                
                <?php
                $tenantQrId = 'staff-login-tenant-qr';
                $tenantQrMode = 'dialog';
                include __DIR__ . '/views/partials/_tenant_qr.php';
                ?>
            <?php else: ?>
                <form method="post" class="space-y-5">
                    <input type="hidden" name="auth_step" value="2fa">
                    <input type="hidden" name="_csrf" value="<?php echo s(app_csrf_token()); ?>">
                    <input type="text" name="website" value="" autocomplete="off" tabindex="-1" class="hidden" aria-hidden="true">
                    
                    <div class="p-4 rounded-xl border border-indigo-100 bg-indigo-50 text-sm text-indigo-900 flex gap-3 items-start">
                        <svg class="w-5 h-5 shrink-0 text-indigo-600 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>
                        <div>
                            Verifica el código de seguridad para <strong class="font-semibold"><?php echo s($pendingEmail); ?></strong>.
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-sm font-semibold text-slate-700">Código 2FA</label>
                        <input type="text" name="otp_code" inputmode="numeric" autocomplete="one-time-code" required class="w-full px-4 py-3 border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all text-center tracking-widest text-lg font-mono text-slate-900 placeholder-slate-300" placeholder="123456">
                    </div>

                    <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer group">
                        <div class="relative flex items-center justify-center w-5 h-5 border border-slate-300 rounded bg-white group-hover:border-indigo-500 transition-colors">
                            <input type="checkbox" name="use_recovery" value="1" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer peer">
                            <svg class="w-3.5 h-3.5 text-indigo-600 hidden peer-checked:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                        </div>
                        <span class="group-hover:text-slate-900 transition-colors">Usar código de recuperación</span>
                    </label>

                    <button type="submit" class="w-full py-3 px-4 bg-slate-900 hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-xs hover:shadow-md transition-all transform hover:-translate-y-0.5">
                        Verificar código
                    </button>
                </form>
            <?php endif; ?>
            
            <div class="mt-8 pt-8 border-t border-slate-100 text-center">
                <p class="text-sm text-slate-500">
                    ¿Eres cliente? <a href="<?php echo s(app_path('portal.php')); ?>" class="font-semibold text-slate-900 hover:text-indigo-600 transition-colors">Accede desde el portal</a>
                </p>
                <?php if ($tenantPrivacyUrl !== ''): ?>
                    <a href="<?php echo s($tenantPrivacyUrl); ?>" target="_blank" rel="noopener noreferrer" class="inline-block mt-3 text-xs font-medium text-slate-500 hover:text-indigo-600 transition-colors">Privacidad de la plataforma</a>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
