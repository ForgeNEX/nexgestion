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
require_once __DIR__ . '/portal_auth.php';
require_once __DIR__ . '/actions/corechat/_common.php';
require_once __DIR__ . '/actions/knowledge/_knowledge_utils.php';
require_once __DIR__ . '/src/Security/TwoFactorAuth.php';
require_once __DIR__ . '/src/Security/CaptchaVerifier.php';
require_once __DIR__ . '/src/Modulos/GestorModulos.php';
require_once __DIR__ . '/src/Tickets/ticket_notifications.php';
require_once __DIR__ . '/src/Tickets/ticket_message_renderer.php';
require_once __DIR__ . '/src/Mail/system_mail_template.php';
require_once __DIR__ . '/src/Themes/ThemeSchema.php';
require_once __DIR__ . '/src/Themes/ThemeResolver.php';
require_once __DIR__ . '/src/Themes/ThemeValidator.php';
require_once __DIR__ . '/src/Themes/ThemeCompiler.php';
require_once __DIR__ . '/src/Themes/ThemeManager.php';

use App\Modulos\GestorModulos;
use App\Security\CaptchaVerifier;
use App\Security\TwoFactorAuth;
use App\Themes\ThemeManager;

$portalThemeManager = new ThemeManager(__DIR__ . '/themes');
$portalTheme = $portalThemeManager->resolveTheme(null);
$portalThemeResolved = is_array($portalTheme['resolved'] ?? null) ? $portalTheme['resolved'] : [];
$portalThemeTokens = is_array($portalThemeResolved['tokens'] ?? null) ? $portalThemeResolved['tokens'] : [];
$portalThemeRecipes = is_array($portalThemeTokens['recipes'] ?? null) ? $portalThemeTokens['recipes'] : [];
$portalThemeIsNative = (string) ($portalThemeResolved['compatibility'] ?? '') === 'native';
$portalThemeCss = $portalThemeIsNative ? $portalThemeManager->compileThemeCss($portalTheme) : '';
$portalThemeSlug = (string) ($portalTheme['slug'] ?? 'legacy');
$portalThemeRecipe = static function (string $surface, string $fallback) use ($portalThemeRecipes): string {
    return trim((string) ($portalThemeRecipes[$surface]['variant'] ?? $portalThemeRecipes[$surface] ?? $fallback));
};

if (!function_exists('portal_table_exists')) {
    function portal_table_exists(PDO $pdo, string $table): bool
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
        $stmt->execute([':name' => $table]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}
if (!function_exists('portal_parse_meeting_meta')) {
    function portal_parse_meeting_meta(string $description): array
    {
        $prefix = '[[MEETING_META]]';
        $idx = mb_strpos($description, $prefix, 0, 'UTF-8');
        if ($idx === false) {
            return ['clean_description' => trim($description), 'meta' => []];
        }
        $clean = trim(mb_substr($description, 0, $idx, 'UTF-8'));
        $jsonRaw = trim(mb_substr($description, $idx + mb_strlen($prefix, 'UTF-8'), null, 'UTF-8'));
        if ($jsonRaw === '') {
            return ['clean_description' => $clean, 'meta' => []];
        }
        $decoded = json_decode($jsonRaw, true);
        if (!is_array($decoded)) {
            return ['clean_description' => $clean, 'meta' => []];
        }
        return ['clean_description' => $clean, 'meta' => $decoded];
    }
}

$loginError = '';
$postedEmail = trim((string) ($_POST['email'] ?? ($_POST['login_id'] ?? '')));
$portalRequires2fa = portal_auth_get_pending_2fa($pdo) !== null;
$portalPendingEmail = (string) ($_SESSION['portal_2fa_pending_email'] ?? '');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['portal_login_form_ts'])) {
    $_SESSION['portal_login_form_ts'] = time();
}
$captchaConfig = CaptchaVerifier::resolveConfig($pdo);
$captchaEnforced = CaptchaVerifier::shouldEnforce($captchaConfig, 'portal');
$tenantIdentity = app_tenant_public_identity($pdo);
$tenantName = (string) $tenantIdentity['name'];
$tenantPrivacyUrl = (string) $tenantIdentity['privacy_policy_url'];
$tenantEmail = (string) $tenantIdentity['email'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hp = trim((string) ($_POST['website'] ?? ''));
    if ($hp !== '') {
        usleep(350000);
        $loginError = 'Solicitud inválida.';
    }
    $elapsed = time() - (int) ($_SESSION['portal_login_form_ts'] ?? time());
    if ($loginError === '' && $elapsed < 2) {
        usleep(250000);
        $loginError = 'Solicitud inválida.';
    }
    if ($loginError === '' && !app_csrf_validate((string) ($_POST['_csrf'] ?? ''))) {
        $loginError = 'Token de seguridad inválido.';
    }

    $authStep = strtolower(trim((string) ($_POST['auth_step'] ?? 'password')));
    if ($loginError === '' && $authStep === 'password' && $captchaEnforced) {
        $captchaToken = trim((string) ($_POST['cf-turnstile-response'] ?? ''));
        $captchaVerify = CaptchaVerifier::verifyTurnstile($captchaConfig, $captchaToken, CaptchaVerifier::clientIp());
        if (!($captchaVerify['ok'] ?? false)) {
            $loginError = (string) ($captchaVerify['error'] ?? 'Captcha inválido.');
        }
    }
    if ($loginError === '' && $authStep === '2fa') {
        $code = trim((string) ($_POST['otp_code'] ?? ''));
        $isRecovery = isset($_POST['use_recovery']) && (int) ($_POST['use_recovery'] ?? 0) === 1;
        $verify = portal_auth_verify_pending_2fa($pdo, $code, $isRecovery);
        if (!($verify['ok'] ?? false)) {
            $portalRequires2fa = true;
            $loginError = (string) ($verify['error'] ?? 'No se pudo verificar el segundo factor.');
        } else {
            header('Location: ' . app_path('portal.php'));
            exit;
        }
    } elseif ($loginError === '') {
        $password = (string) ($_POST['password'] ?? '');
        $login = portal_auth_attempt_login($pdo, $postedEmail, $password);
        if (!($login['ok'] ?? false)) {
            if (!($login['requires_2fa'] ?? false)) {
                $loginError = (string) ($login['error'] ?? 'No se pudo iniciar sesión.');
            }
            $portalRequires2fa = (bool) ($login['requires_2fa'] ?? false);
            $portalPendingEmail = (string) ($login['pending_email'] ?? $portalPendingEmail);
        } else {
            header('Location: ' . app_path('portal.php'));
            exit;
        }
    }
    $_SESSION['portal_login_form_ts'] = time();
}

$portalClient = portal_auth_get_current_client($pdo);
if ($portalClient === null):
?>
<!DOCTYPE html>
<html lang="es" data-ds-v2="<?php echo $portalThemeIsNative ? '1' : '0'; ?>" data-ds-theme="<?php echo s($portalThemeSlug); ?>" data-ds-card="<?php echo s($portalThemeRecipe('card', 'outlined')); ?>" data-ds-table="<?php echo s($portalThemeRecipe('table', 'contained')); ?>" data-ds-list="<?php echo s($portalThemeRecipe('list', 'contained')); ?>" data-ds-detail="<?php echo s($portalThemeRecipe('detail', 'standard')); ?>" data-ds-form="<?php echo s($portalThemeRecipe('form', 'sectioned')); ?>" data-ds-overlay="<?php echo s($portalThemeRecipe('overlay', 'standard')); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?php echo s(app_path('/')); ?>">
    <title>Portal de clientes - <?php echo s($tenantName); ?></title>
    <link rel="manifest" href="<?php echo s(app_asset_url('manifest.webmanifest')); ?>">
    <meta name="theme-color" content="#1eb8a8">
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/theme-runtime-v2.css')); ?>">
    <style><?php echo $portalThemeCss; ?></style>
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
        .access-story__image::after { position: absolute; inset: 0; }
        .access-story__image { z-index: 0; margin: 0; }
        .access-story__image::after {
            content: "";
            z-index: 1;
            background: linear-gradient(90deg, rgba(15, 23, 42, 0.98) 0%, rgba(15, 23, 42, 0.84) 42%, rgba(15, 23, 42, 0.30) 100%);
        }
        .access-story__image img { width: 100%; height: 100%; object-fit: cover; object-position: 68% center; }
        .access-story__content { position: relative; z-index: 1; max-width: 34rem; }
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
        .access-story__copy { margin: 1.5rem 0 0; max-width: 30rem; color: #d7dee9; font-size: 1.08rem; line-height: 1.7; }
        .access-auth {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 3rem clamp(2rem, 5vw, 6.5rem);
            background: #ffffff;
        }
        .access-auth__inner { width: 100%; max-width: 34rem; }
        @media (max-width: 1023px) {
            .access-page { display: block; }
            .access-story { display: none; }
            .access-auth { min-height: 100dvh; padding: 2rem 1.25rem; }
        }
    </style>
</head>
<body data-ds-component="portal" class="access-page">
    <aside class="access-story">
        <figure class="access-story__image">
            <img src="assets/images/login-collaboration.webp" alt="Equipo revisando trabajo y documentación en una oficina">
        </figure>
        <div class="access-story__content">
            <div class="access-story__label">
                <img src="<?php echo s(app_path('assets/logo.png')); ?>" alt="" class="access-story__mark">
                <span><?php echo s($tenantName); ?></span>
            </div>
            <h2 class="access-story__title">Todo lo importante, a mano.</h2>
            <p class="access-story__copy">Consulta tu actividad, documentos y comunicaciones con <?php echo s($tenantName); ?> desde un espacio privado.</p>
        </div>
    </aside>

    <main class="access-auth">
        <div class="access-auth__inner">
            <div class="mb-10 text-center">
                <img src="<?php echo s(app_path('assets/logo.png')); ?>" alt="<?php echo s($tenantName); ?>" class="h-20 w-auto mx-auto mb-8">
                <h1 class="text-2xl font-bold text-slate-900 mb-2">Acceso cliente</h1>
                <p class="text-sm text-slate-500">Portal privado de <span class="font-semibold text-slate-700"><?php echo s($tenantName); ?></span></p>
            </div>

            <?php if ($loginError !== ''): ?>
                <div class="mb-6 p-4 rounded-xl border border-red-100 bg-red-50 text-red-600 text-sm font-medium flex gap-3 items-start">
                    <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span><?php echo s($loginError); ?></span>
                </div>
            <?php endif; ?>

            <?php if (!$portalRequires2fa): ?>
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
                            <input type="email" name="email" value="<?php echo s($postedEmail); ?>" required class="w-full pl-10 pr-4 py-3 border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500 transition-all text-slate-900 placeholder-slate-400" placeholder="tu@correo.com">
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex justify-between items-center">
                            <label class="block text-sm font-semibold text-slate-700">Contraseña</label>
                            <a href="<?php echo s(app_path('forgot_password.php?type=client')); ?>" class="text-sm font-semibold text-teal-600 hover:text-teal-700 transition-colors">¿Has olvidado tu contraseña?</a>
                        </div>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg>
                            </div>
                            <input type="password" name="password" required class="w-full pl-10 pr-4 py-3 border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500 transition-all text-slate-900" placeholder="••••••••">
                        </div>
                    </div>

                    <?php if ($captchaEnforced): ?>
                        <div class="pt-2">
                            <?php echo CaptchaVerifier::renderWidget($captchaConfig); ?>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="w-full py-3 px-4 bg-slate-900 hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-xs hover:shadow-md transition-all transform hover:-translate-y-0.5">
                        Entrar al portal
                    </button>
                </form>
                
                <?php
                $tenantQrId = 'portal-login-tenant-qr';
                $tenantQrMode = 'dialog';
                include __DIR__ . '/views/partials/_tenant_qr.php';
                ?>
            <?php else: ?>
                <form method="post" class="space-y-5">
                    <input type="hidden" name="auth_step" value="2fa">
                    <input type="hidden" name="_csrf" value="<?php echo s(app_csrf_token()); ?>">
                    <input type="text" name="website" value="" autocomplete="off" tabindex="-1" class="hidden" aria-hidden="true">
                    
                    <div class="p-4 rounded-xl border border-teal-100 bg-teal-50 text-sm text-teal-900 flex gap-3 items-start">
                        <svg class="w-5 h-5 shrink-0 text-teal-600 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>
                        <div>
                            Verifica el código de seguridad para <strong class="font-semibold"><?php echo s($portalPendingEmail); ?></strong>.
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-sm font-semibold text-slate-700">Código 2FA</label>
                        <input type="text" name="otp_code" inputmode="numeric" autocomplete="one-time-code" required class="w-full px-4 py-3 border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500 transition-all text-center tracking-widest text-lg font-mono text-slate-900 placeholder-slate-300" placeholder="123456">
                    </div>

                    <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer group">
                        <div class="relative flex items-center justify-center w-5 h-5 border border-slate-300 rounded bg-white group-hover:border-teal-500 transition-colors">
                            <input type="checkbox" name="use_recovery" value="1" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer peer">
                            <svg class="w-3.5 h-3.5 text-teal-600 hidden peer-checked:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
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
                    ¿Eres staff? <a href="<?php echo s(app_path('login.php')); ?>" class="font-semibold text-slate-900 hover:text-teal-600 transition-colors">Accede desde login</a>
                </p>
                <div class="mt-4 flex flex-wrap justify-center gap-x-4 gap-y-2 text-xs font-medium">
                    <?php if ($tenantPrivacyUrl !== ''): ?>
                        <a href="<?php echo s($tenantPrivacyUrl); ?>" target="_blank" rel="noopener noreferrer" class="text-slate-500 hover:text-teal-700 transition-colors">Privacidad de la plataforma</a>
                    <?php endif; ?>
                    <a href="<?php echo s(app_path('privacy.php#derechos')); ?>" class="text-slate-500 hover:text-teal-700 transition-colors">Solicitud RGPD</a>
                    <?php if ($tenantEmail !== ''): ?>
                        <a href="mailto:<?php echo rawurlencode($tenantEmail); ?>?subject=<?php echo rawurlencode('Consulta de privacidad - ' . $tenantName); ?>" class="text-slate-500 hover:text-teal-700 transition-colors">Contacto</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
<?php
exit;
endif;

$portalImpersonatorUserId = (int) ($_SESSION['portal_impersonator_user_id'] ?? 0);
$portalImpersonatorLabel = trim((string) ($_SESSION['portal_impersonator_label'] ?? ''));
$isPortalImpersonated = $portalImpersonatorUserId > 0;

$portalRepresentative = $portalClient;
$portalRepresentativeId = (int) ($portalRepresentative['id'] ?? 0);
$portalRepresentativeName = (string) ($portalRepresentative['name'] ?? 'Cliente');
$portalRepresentativeEmail = (string) ($portalRepresentative['email'] ?? '');

$representedCompanies = [];
if ($portalRepresentativeId > 0) {
    try {
    $companyStmt = $pdo->prepare('
        SELECT c.id, c.name, c.email, c.phone, c.client_type, c.lifecycle_stage, c.nif, c.dni, c.address, c.zip_code, c.city
        FROM client_representatives cr
        INNER JOIN clients c ON c.id = cr.company_client_id
        WHERE cr.representative_client_id = :representative_client_id
          AND c.lifecycle_stage = :stage
          AND c.client_type = :client_type
        ORDER BY c.name ASC
    ');
    $companyStmt->execute([
        ':representative_client_id' => $portalRepresentativeId,
        ':stage' => 'cliente',
        ':client_type' => 'empresa',
    ]);
    $representedCompanies = $companyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        // La función de representante es opcional: su tabla no puede impedir
        // que el cliente acceda al resto de su portal.
        error_log('Portal representative companies unavailable: ' . $e->getMessage());
        $representedCompanies = [];
    }
}

$isRepresentativePortal = !empty($representedCompanies);
if ($isRepresentativePortal) {
    $companyById = [];
    foreach ($representedCompanies as $company) {
        $companyId = (int) ($company['id'] ?? 0);
        if ($companyId > 0) {
            $companyById[$companyId] = $company;
        }
    }
    $requestedCompanyId = (int) ($_GET['company_id'] ?? 0);
    if ($requestedCompanyId <= 0 || !isset($companyById[$requestedCompanyId])) {
        $requestedCompanyId = (int) ($representedCompanies[0]['id'] ?? 0);
    }
    $portalClient = $companyById[$requestedCompanyId] ?? $representedCompanies[0];
}

$portalClientId = (int) ($portalClient['id'] ?? 0);
$portalClientName = (string) ($portalClient['name'] ?? 'Cliente');
$portalClientEmail = (string) ($portalClient['email'] ?? '');

try {
    $normalizedPortalEmail = strtolower(trim($portalClientEmail));
    if ($portalClientId > 0 && $normalizedPortalEmail !== '') {
        $stmtLinkGuestTickets = $pdo->prepare("
            UPDATE mod_tickets
            SET client_id = :client_id, updated_at = CURRENT_TIMESTAMP
            WHERE client_id IS NULL
              AND LOWER(COALESCE(guest_email, '')) = :guest_email
        ");
        $stmtLinkGuestTickets->execute([
            ':client_id' => $portalClientId,
            ':guest_email' => $normalizedPortalEmail,
        ]);
    }
} catch (Throwable $e) {
    error_log('Portal ticket-link by email error: ' . $e->getMessage());
}

portal_auth_set_active_client_context($portalClientId, $portalClientName, $portalClientEmail);
$_SESSION['portal_company_client_id'] = $portalClientId;
$_SESSION['portal_effective_client_id'] = $portalClientId;

$portalCommercialClient = null;
try {
    $stmtPortalCommercialClient = $pdo->prepare('SELECT * FROM clients WHERE id = :id LIMIT 1');
    $stmtPortalCommercialClient->execute([':id' => $portalClientId]);
    $portalCommercialClient = $stmtPortalCommercialClient->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
    $portalCommercialClient = null;
}

$portalNormalizeCommercialFiscalId = static function ($value): string {
    return strtoupper((string) preg_replace('/[^A-Z0-9]/', '', trim((string) $value)));
};

$portalCommercialFiscalIds = [];
foreach ([
    $portalCommercialClient['dni'] ?? null,
    $portalCommercialClient['nif'] ?? null,
    $portalClient['dni'] ?? null,
    $portalClient['nif'] ?? null,
] as $portalCommercialRawId) {
    $portalCommercialNormalized = $portalNormalizeCommercialFiscalId($portalCommercialRawId);
    if ($portalCommercialNormalized !== '') {
        $portalCommercialFiscalIds[$portalCommercialNormalized] = true;
    }
}
$portalCommercialFiscalIds = array_keys($portalCommercialFiscalIds);

$portalCommercialClientEmail = strtolower(trim((string) ($portalCommercialClient['email'] ?? $portalClientEmail ?? '')));
$portalCommercialClientName = mb_strtolower(trim((string) ($portalCommercialClient['name'] ?? $portalClientName ?? '')), 'UTF-8');

$portalBuildCurrentUrl = static function (array $overrides = [], array $remove = []): string {
    $params = $_GET;
    foreach (['portal_billing_download', 'portal_commercial_ok', 'portal_commercial_error'] as $dropKey) {
        unset($params[$dropKey]);
    }
    foreach ($remove as $dropKey) {
        unset($params[$dropKey]);
    }
    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }
    $query = http_build_query($params);
    return 'portal.php' . ($query !== '' ? '?' . $query : '');
};

$portalInvoiceBelongsToClient = static function (array $invoiceRow) use ($portalCommercialFiscalIds, $portalCommercialClientEmail, $portalCommercialClientName, $portalNormalizeCommercialFiscalId): bool {
    $invoiceFiscalId = $portalNormalizeCommercialFiscalId($invoiceRow['customer_tax_id'] ?? '');
    if ($invoiceFiscalId !== '' && in_array($invoiceFiscalId, $portalCommercialFiscalIds, true)) {
        return true;
    }

    $payload = json_decode((string) ($invoiceRow['payload_json'] ?? '{}'), true);
    if (!is_array($payload)) {
        $payload = [];
    }

    $payloadEmail = strtolower(trim((string) ($payload['customer_email'] ?? '')));
    if ($payloadEmail !== '' && $portalCommercialClientEmail !== '' && hash_equals($portalCommercialClientEmail, $payloadEmail)) {
        return true;
    }

    $invoiceName = mb_strtolower(trim((string) ($invoiceRow['customer_name'] ?? '')), 'UTF-8');
    if ($invoiceFiscalId === '' && $payloadEmail === '' && $invoiceName !== '' && $portalCommercialClientName !== '' && hash_equals($portalCommercialClientName, $invoiceName)) {
        return true;
    }

    return false;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['portal_commercial_action'])) {
    $portalCommercialAction = strtolower(trim((string) ($_POST['portal_commercial_action'] ?? '')));
    try {
        if (!in_array($portalCommercialAction, ['accept_budget', 'reject_budget'], true)) {
            throw new RuntimeException('Acción comercial no permitida.');
        }

        $budgetId = (int) ($_POST['budget_id'] ?? 0);
        if ($budgetId <= 0 || $portalClientId <= 0) {
            throw new RuntimeException('Presupuesto no válido.');
        }

        $stmtPortalBudget = $pdo->prepare('
            SELECT id, client_id, title, document_label, status
            FROM core_budgets
            WHERE id = :id AND client_id = :client_id
            LIMIT 1
        ');
        $stmtPortalBudget->execute([
            ':id' => $budgetId,
            ':client_id' => $portalClientId,
        ]);
        $portalBudgetRow = $stmtPortalBudget->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$portalBudgetRow) {
            throw new RuntimeException('El presupuesto indicado no pertenece al cliente activo.');
        }

        $currentStatus = strtolower(trim((string) ($portalBudgetRow['status'] ?? 'draft')));
        if ($currentStatus !== 'sent') {
            throw new RuntimeException('Solo se pueden aceptar o rechazar presupuestos enviados.');
        }

        $nextStatus = $portalCommercialAction === 'accept_budget' ? 'accepted' : 'rejected';
        $updatePortalBudget = $pdo->prepare('
            UPDATE core_budgets
            SET status = :status,
                updated_by_user_id = 0,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND client_id = :client_id
        ');
        $updatePortalBudget->execute([
            ':status' => $nextStatus,
            ':id' => $budgetId,
            ':client_id' => $portalClientId,
        ]);

        $budgetLabel = trim((string) ($portalBudgetRow['document_label'] ?? ''));
        if ($budgetLabel === '') {
            $budgetLabel = 'Presupuesto';
        }
        $budgetTitle = trim((string) ($portalBudgetRow['title'] ?? ''));
        $budgetHref = 'router.php?view=propuestas_presupuestos&budget_id=' . $budgetId;
        $budgetActionLabel = $nextStatus === 'accepted' ? 'aceptado' : 'rechazado';
        $clientDisplayName = trim((string) $portalClientName);
        if ($clientDisplayName === '') {
            $clientDisplayName = 'Cliente';
        }
        $budgetDescriptor = $budgetLabel . ' #' . $budgetId;
        if ($budgetTitle !== '') {
            $budgetDescriptor .= ' (' . $budgetTitle . ')';
        }
        $staffMessage = $clientDisplayName . ' ha ' . $budgetActionLabel . ' ' . mb_strtolower($budgetDescriptor, 'UTF-8') . '.';
        $staffRecipients = function_exists('tickets_admin_recipients') ? tickets_admin_recipients($pdo) : [];
        foreach ($staffRecipients as $staffRecipient) {
            $staffUserId = (int) ($staffRecipient['id'] ?? 0);
            if ($staffUserId > 0) {
                core_notify($staffUserId, $staffMessage, $nextStatus === 'accepted' ? 'success' : 'warning', $budgetHref, [
                    'source' => 'portal_budget_status',
                    'entity_type' => 'budget',
                    'entity_id' => $budgetId,
                    'budget_id' => $budgetId,
                    'client_id' => $portalClientId,
                ]);
            }

            $staffEmail = strtolower(trim((string) ($staffRecipient['email'] ?? '')));
            if ($staffEmail === '') {
                continue;
            }
            $mailSubject = '[' . APP_NAME . '] ' . $budgetLabel . ' ' . ($nextStatus === 'accepted' ? 'aceptado' : 'rechazado') . ' por cliente';
            $mailText = $staffMessage . "\n\n"
                . 'Cliente: ' . $clientDisplayName . "\n"
                . $budgetLabel . ': #' . $budgetId . ($budgetTitle !== '' ? ' - ' . $budgetTitle : '') . "\n"
                . 'Acceso: ' . $budgetHref;
            $mailHtml = system_mail_render($pdo, [
                'eyebrow' => 'Portal cliente',
                'title' => $budgetLabel . ' ' . ($nextStatus === 'accepted' ? 'aceptado' : 'rechazado'),
                'lead' => $staffMessage,
                'accent' => $nextStatus === 'accepted' ? '#16a34a' : '#d97706',
                'accent_soft' => $nextStatus === 'accepted' ? '#f0fdf4' : '#fffbeb',
                'summary_rows' => [
                    ['label' => 'Cliente', 'value' => $clientDisplayName],
                    ['label' => $budgetLabel, 'value' => '#' . $budgetId . ($budgetTitle !== '' ? ' · ' . $budgetTitle : '')],
                    ['label' => 'Decisión', 'value' => $nextStatus === 'accepted' ? 'Aceptado' : 'Rechazado'],
                ],
                'cta_label' => 'Abrir en el CRM',
                'cta_url' => app_absolute_url($budgetHref, $pdo),
                'footer_text' => 'Esta notificación se ha generado desde el portal del cliente.',
            ]);
            tickets_send_mail_safe(
                $pdo,
                $staffEmail,
                $mailSubject,
                $mailText,
                (string) ($staffRecipient['name'] ?? 'Staff'),
                $mailHtml
            );
        }

        header('Location: ' . $portalBuildCurrentUrl([
            'portal_commercial_ok' => $nextStatus === 'accepted'
                ? 'Presupuesto aceptado correctamente.'
                : 'Presupuesto rechazado correctamente.',
        ]));
        exit;
    } catch (Throwable $e) {
        header('Location: ' . $portalBuildCurrentUrl([
            'portal_commercial_error' => $e->getMessage(),
        ]));
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['portal_billing_download'])) {
    try {
        $invoiceId = (int) ($_GET['portal_billing_download'] ?? 0);
        if ($invoiceId <= 0 || $portalClientId <= 0) {
            throw new RuntimeException('Factura no válida.');
        }

        $invoiceStmt = $pdo->prepare('SELECT * FROM billing_invoices WHERE id = :id AND status <> :draft LIMIT 1');
        $invoiceStmt->execute([
            ':id' => $invoiceId,
            ':draft' => 'draft',
        ]);
        $invoiceRow = $invoiceStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($invoiceRow)) {
            throw new RuntimeException('La factura solicitada no existe.');
        }
        if (!$portalInvoiceBelongsToClient($invoiceRow)) {
            throw new RuntimeException('La factura solicitada no pertenece al cliente activo.');
        }

        require_once __DIR__ . '/src/Billing/DocumentRenderer.php';
        require_once __DIR__ . '/src/Billing/DocumentContext.php';

        $billingBusiness = [
            'name' => 'NEXGestion CRM',
            'legal_name' => 'NEXGestion CRM',
            'tax_id' => '',
            'email' => '',
            'phone' => '',
            'website' => '',
            'country' => 'España',
            'address' => '',
            'logo_path' => '',
        ];
        $billingRuntime = [
            'series_code' => 'A',
            'initial_invoice_number' => '0001',
            'default_currency' => 'EUR',
            'default_template_key' => 'detailed',
            'document_type_defaults' => BillingDocumentContext::defaultDocumentTypeDefaults(),
            'tax_catalog' => BillingDocumentContext::defaultTaxCatalog(),
            'bank_iban' => '',
            'bank_holder' => '',
            'bank_bic' => '',
            'footer_note' => '',
        ];
        $billingDocumentContext = BillingDocumentContext::load($pdo);
        $billingBusiness = array_merge($billingBusiness, (array) ($billingDocumentContext['business'] ?? []));
        $billingRuntime = array_merge($billingRuntime, (array) ($billingDocumentContext['runtime'] ?? []));
        $billingDocumentTypeDefaults = is_array($billingRuntime['document_type_defaults'] ?? null)
            ? $billingRuntime['document_type_defaults']
            : BillingDocumentContext::defaultDocumentTypeDefaults();
        $billingTaxCatalog = is_array($billingRuntime['tax_catalog'] ?? null)
            ? array_values($billingRuntime['tax_catalog'])
            : BillingDocumentContext::defaultTaxCatalog();
        $billingResolveDocTypeConfig = static function (string $docType) use ($billingDocumentTypeDefaults): array {
            return (array) ($billingDocumentTypeDefaults[$docType] ?? $billingDocumentTypeDefaults['FACTURA'] ?? [
                'label' => 'Factura',
                'series_code' => 'FAC',
                'start_number' => '0001',
            ]);
        };
        $billingDocTypeLabel = static function (string $docType) use ($billingDocumentTypeDefaults): string {
            return (string) ($billingDocumentTypeDefaults[$docType]['label'] ?? $docType);
        };
        $billingFindTaxOptionByKey = static function (string $taxType, string $key) use ($billingTaxCatalog): array {
            foreach ($billingTaxCatalog as $option) {
                if (strtoupper((string) ($option['type'] ?? '')) !== strtoupper($taxType)) {
                    continue;
                }
                if ((string) ($option['key'] ?? '') === $key) {
                    return $option;
                }
            }
            foreach ($billingTaxCatalog as $option) {
                if (strtoupper((string) ($option['type'] ?? '')) === strtoupper($taxType) && !empty($option['is_default'])) {
                    return $option;
                }
            }
            return [];
        };
        $billingResolveDraftSeriesCode = static function (string $docType, array $docConfig = []): string {
            $docType = strtoupper(trim($docType));
            $officialSeries = strtoupper(trim((string) ($docConfig['series_code'] ?? '')));
            if ($officialSeries === '') {
                $officialSeries = match ($docType) {
                    'ALBARAN' => 'ALB',
                    'RECTIFICATIVA' => 'REC',
                    'FACTURA PROFORMA' => 'PRO',
                    'PRESUPUESTO' => 'PRE',
                    default => 'FAC',
                };
            }
            return 'BO-' . $officialSeries;
        };

        $payload = json_decode((string) ($invoiceRow['payload_json'] ?? '{}'), true);
        if (!is_array($payload)) {
            $payload = [];
        }
        $previewLines = (array) ($payload['lines'] ?? []);
        if ($previewLines === []) {
            $previewLines = [[
                'description' => (string) ($invoiceRow['description'] ?? ''),
                'quantity' => 1,
                'unit_price' => (string) ($invoiceRow['total_amount'] ?? '0.00'),
            ]];
        }

        $docType = (string) ($payload['doc_type'] ?? 'FACTURA');
        $docConfig = $billingResolveDocTypeConfig($docType);
        $taxKey = (string) ($payload['tax_key'] ?? 'iva_21');
        $irpfKey = (string) ($payload['irpf_key'] ?? 'irpf_0');
        $taxOption = $billingFindTaxOptionByKey('IVA', $taxKey);
        $irpfOption = $billingFindTaxOptionByKey('IRPF', $irpfKey);

        echo BillingDocumentRenderer::renderPage(
            [
                'doc_type' => $docType,
                'doc_type_label' => $billingDocTypeLabel($docType),
                'series_code' => (string) ($invoiceRow['series_code'] ?? ($payload['series_code'] ?? $billingResolveDraftSeriesCode($docType, $docConfig))),
                'invoice_number' => (string) ($invoiceRow['invoice_number'] ?? ($payload['invoice_number'] ?? '0001')),
                'issue_date' => (string) ($invoiceRow['issue_date'] ?? date('Y-m-d')),
                'due_date' => (string) ($payload['due_date'] ?? ''),
                'customer_name' => (string) ($invoiceRow['customer_name'] ?? ''),
                'customer_tax_id' => (string) ($invoiceRow['customer_tax_id'] ?? ''),
                'customer_address' => (string) ($payload['customer_address'] ?? ''),
                'customer_zip_code' => (string) ($payload['customer_zip_code'] ?? ''),
                'customer_city' => (string) ($payload['customer_city'] ?? ''),
                'customer_province' => (string) ($payload['customer_province'] ?? ''),
                'customer_country' => (string) ($payload['customer_country'] ?? 'España'),
                'description' => (string) ($invoiceRow['description'] ?? ''),
                'notes' => (string) ($payload['notes'] ?? ''),
                'payment_method' => (string) ($payload['payment_method'] ?? 'Transferencia'),
                'tax_name' => (string) ($taxOption['name'] ?? 'IVA'),
                'tax_rate' => (string) ($payload['tax_rate'] ?? ($taxOption['rate'] ?? 21)),
                'irpf_name' => (string) ($irpfOption['name'] ?? 'Sin IRPF'),
                'irpf_rate' => (string) ($payload['irpf_rate'] ?? ($irpfOption['rate'] ?? 0)),
            ],
            $billingBusiness,
            $previewLines,
            $billingRuntime,
            [
                'title' => 'Factura ' . (string) ($invoiceRow['series_code'] ?? 'FAC') . '-' . (string) ($invoiceRow['invoice_number'] ?? '0001'),
            ]
        );
        exit;
    } catch (Throwable $e) {
        header('Location: ' . $portalBuildCurrentUrl([
            'portal_commercial_error' => $e->getMessage(),
        ]));
        exit;
    }
}

$ticketActionResult = null;
$portalChatActionResult = null;
$dataErasureActionResult = null;
$portal2faResult = null;
$portal2faSetup = null;
$portal2faRecoveryPlain = [];
$portalAccount2fa = ['enabled' => false, 'secret' => '', 'recovery_codes' => []];
$portalTicketTags = [];
$portalChatStatusFilter = strtolower(trim((string) ($_GET['chat_status'] ?? 'all')));
if (!in_array($portalChatStatusFilter, ['all', 'open', 'resolved', 'archived'], true)) {
    $portalChatStatusFilter = 'all';
}
$activeChatTopicId = (int) ($_GET['chat_topic_id'] ?? 0);

try {
    $tagStmt = $pdo->query('SELECT id, name, color FROM ticket_tags ORDER BY name ASC');
    $portalTicketTags = $tagStmt ? $tagStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $portalTicketTags = [];
}

try {
    $stmtPortal2fa = $pdo->prepare('SELECT twofa_enabled, twofa_secret, twofa_recovery_codes FROM client_portal_accounts WHERE client_id = :client_id LIMIT 1');
    $stmtPortal2fa->execute([':client_id' => $portalRepresentativeId > 0 ? $portalRepresentativeId : $portalClientId]);
    $portal2faRow = $stmtPortal2fa->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($portal2faRow) {
        $portalAccount2fa['enabled'] = (int) ($portal2faRow['twofa_enabled'] ?? 0) === 1;
        $portalAccount2fa['secret'] = (string) ($portal2faRow['twofa_secret'] ?? '');
        $portalAccount2fa['recovery_codes'] = TwoFactorAuth::decodeJsonCodes((string) ($portal2faRow['twofa_recovery_codes'] ?? ''));
    }
} catch (Throwable $e) {
    $portal2faResult = ['ok' => false, 'error' => 'No se pudo cargar configuración 2FA del portal.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $portal2faAction = strtolower(trim((string) ($_POST['portal_2fa_action'] ?? '')));
    if ($portal2faAction !== '') {
        $targetClientId = $portalRepresentativeId > 0 ? $portalRepresentativeId : $portalClientId;
        try {
            if ($portal2faAction === 'prepare_enable') {
                $secret = TwoFactorAuth::generateSecret();
                $_SESSION['portal_2fa_setup_secret'] = $secret;
                $_SESSION['portal_2fa_setup_client_id'] = $targetClientId;
                $portal2faSetup = [
                    'secret' => $secret,
                    'uri' => TwoFactorAuth::buildOtpAuthUri((string) ($portalRepresentativeEmail !== '' ? $portalRepresentativeEmail : $portalClientEmail), $secret, 'NEXGestion'),
                ];
            } elseif ($portal2faAction === 'confirm_enable') {
                $setupSecret = (string) ($_SESSION['portal_2fa_setup_secret'] ?? '');
                $setupClientId = (int) ($_SESSION['portal_2fa_setup_client_id'] ?? 0);
                $otpCode = trim((string) ($_POST['otp_code'] ?? ''));
                if ($setupSecret === '' || $setupClientId !== $targetClientId) {
                    $portal2faResult = ['ok' => false, 'error' => 'Debes generar primero el secreto 2FA.'];
                } elseif (!TwoFactorAuth::verifyTotp($setupSecret, $otpCode)) {
                    $portal2faResult = ['ok' => false, 'error' => 'Código OTP inválido para activar 2FA.'];
                    $portal2faSetup = [
                        'secret' => $setupSecret,
                        'uri' => TwoFactorAuth::buildOtpAuthUri((string) ($portalRepresentativeEmail !== '' ? $portalRepresentativeEmail : $portalClientEmail), $setupSecret, 'NEXGestion'),
                    ];
                } else {
                    $recovery = TwoFactorAuth::generateRecoveryCodes(8);
                    $stmtUpdate2fa = $pdo->prepare('
                        UPDATE client_portal_accounts
                        SET twofa_enabled = 1,
                            twofa_secret = :secret,
                            twofa_recovery_codes = :codes,
                            twofa_confirmed_at = CURRENT_TIMESTAMP,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE client_id = :client_id
                    ');
                    $stmtUpdate2fa->execute([
                        ':secret' => $setupSecret,
                        ':codes' => json_encode($recovery['hashed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ':client_id' => $targetClientId,
                    ]);
                    unset($_SESSION['portal_2fa_setup_secret'], $_SESSION['portal_2fa_setup_client_id']);
                    $portal2faRecoveryPlain = $recovery['plain'];
                    $portal2faResult = ['ok' => true, 'message' => '2FA activado en tu cuenta de portal. Guarda tus códigos de recuperación.'];
                    $portalAccount2fa['enabled'] = true;
                }
            } elseif ($portal2faAction === 'disable') {
                $otpCode = trim((string) ($_POST['otp_code'] ?? ''));
                if (!TwoFactorAuth::verifyTotp((string) ($portalAccount2fa['secret'] ?? ''), $otpCode)) {
                    $portal2faResult = ['ok' => false, 'error' => 'Código OTP inválido para desactivar 2FA.'];
                } else {
                    $stmtDisable2fa = $pdo->prepare('
                        UPDATE client_portal_accounts
                        SET twofa_enabled = 0,
                            twofa_secret = NULL,
                            twofa_recovery_codes = NULL,
                            twofa_confirmed_at = NULL,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE client_id = :client_id
                    ');
                    $stmtDisable2fa->execute([':client_id' => $targetClientId]);
                    unset($_SESSION['portal_2fa_setup_secret'], $_SESSION['portal_2fa_setup_client_id']);
                    $portal2faResult = ['ok' => true, 'message' => '2FA desactivado en tu cuenta de portal.'];
                    $portalAccount2fa = ['enabled' => false, 'secret' => '', 'recovery_codes' => []];
                }
            }
        } catch (Throwable $e) {
            error_log('Portal 2FA action error: ' . $e->getMessage());
            $portal2faResult = ['ok' => false, 'error' => 'No se pudo actualizar la configuración 2FA.'];
        }
    }

    $requestAction = strtolower(trim((string) ($_POST['request_action'] ?? '')));
    if ($requestAction === 'erasure_request') {
        if (!portal_table_exists($pdo, 'data_erasure_requests')) {
            $dataErasureActionResult = ['ok' => false, 'error' => 'El sistema de solicitudes RGPD no está disponible todavía.'];
        } else {
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if (mb_strlen($reason, 'UTF-8') > 2000) {
                $reason = mb_substr($reason, 0, 2000, 'UTF-8');
            }
            try {
                $existingStmt = $pdo->prepare('SELECT id FROM data_erasure_requests WHERE requester_client_id = :requester_client_id AND target_client_id = :target_client_id AND status = :status LIMIT 1');
                $existingStmt->execute([
                    ':requester_client_id' => $portalRepresentativeId > 0 ? $portalRepresentativeId : $portalClientId,
                    ':target_client_id' => $portalClientId,
                    ':status' => 'pending',
                ]);
                $existingId = (int) ($existingStmt->fetchColumn() ?: 0);
                if ($existingId > 0) {
                    $dataErasureActionResult = ['ok' => false, 'error' => 'Ya existe una solicitud pendiente para esta cuenta.'];
                } else {
                    $insert = $pdo->prepare('
                        INSERT INTO data_erasure_requests (
                            requester_client_id, target_client_id, requester_email, reason, status, created_at, updated_at
                        ) VALUES (
                            :requester_client_id, :target_client_id, :requester_email, :reason, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                        )
                    ');
                    $insert->execute([
                        ':requester_client_id' => $portalRepresentativeId > 0 ? $portalRepresentativeId : $portalClientId,
                        ':target_client_id' => $portalClientId,
                        ':requester_email' => $portalRepresentativeEmail !== '' ? $portalRepresentativeEmail : $portalClientEmail,
                        ':reason' => $reason !== '' ? $reason : null,
                        ':status' => 'pending',
                    ]);
                    $requestId = (int) $pdo->lastInsertId();

                    if (portal_table_exists($pdo, 'notifications')) {
                        $notif = $pdo->prepare("INSERT INTO notifications (user_id, type, message, href, is_read, created_at) VALUES (NULL, :type, :message, :href, 0, CURRENT_TIMESTAMP)");
                        $notif->execute([
                            ':type' => 'rgpd',
                            ':message' => 'Nueva solicitud RGPD #' . $requestId . ' de ' . ($portalClientName !== '' ? $portalClientName : ('cliente #' . $portalClientId)),
                            ':href' => 'router.php?view=solicitudes_datos',
                        ]);
                    }

                    $dataErasureActionResult = ['ok' => true, 'message' => 'Solicitud enviada. El equipo revisará tu caso y te notificará en el portal.'];
                }
            } catch (Throwable $e) {
                error_log('Portal data erasure request error: ' . $e->getMessage());
                $dataErasureActionResult = ['ok' => false, 'error' => 'No se pudo registrar la solicitud en este momento.'];
            }
        }
    }

    $ticketAction = strtolower(trim((string) ($_POST['ticket_action'] ?? '')));
    if (in_array($ticketAction, ['create', 'reply'], true)) {
        try {
            if ($ticketAction === 'create') {
                $subject = trim((string) ($_POST['subject'] ?? ''));
                $message = trim((string) ($_POST['message'] ?? ''));
                $rawTagNames = trim((string) ($_POST['tag_names'] ?? ''));
                $priority = strtolower(trim((string) ($_POST['priority'] ?? 'normal')));
                if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
                    $priority = 'normal';
                }
                if ($subject === '' || $message === '') {
                    $ticketActionResult = ['ok' => false, 'error' => 'Asunto y mensaje son obligatorios.'];
                } else {
                    $ticketLeadService = new \App\Application\Service\TicketService($pdo);
                    $notifyEmail = $portalRepresentativeEmail !== '' ? $portalRepresentativeEmail : $portalClientEmail;
                    $prospectId = $ticketLeadService->ensureProspectForContact(
                        $portalRepresentativeName,
                        $notifyEmail,
                        '',
                        $portalClientId,
                        'Portal'
                    );
                    $pdo->beginTransaction();
                    $stmtCreate = $pdo->prepare("
                        INSERT INTO mod_tickets (client_id, prospect_id, guest_name, guest_email, subject, department, priority, status, source, created_at, updated_at)
                        VALUES (:client_id, :prospect_id, :guest_name, :guest_email, :subject, 'Portal', :priority, 'open', 'Portal', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ");
                    $stmtCreate->execute([
                        ':client_id' => $portalClientId > 0 ? $portalClientId : null,
                        ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                        ':guest_name' => $portalRepresentativeName,
                        ':guest_email' => $notifyEmail,
                        ':subject' => $subject,
                        ':priority' => $priority,
                    ]);
                    $ticketId = (int) $pdo->lastInsertId();
                    $stmtMsg = $pdo->prepare("
                        INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply, created_at)
                        VALUES (:ticket_id, NULL, :message, 0, CURRENT_TIMESTAMP)
                    ");
                    $stmtMsg->execute([
                        ':ticket_id' => $ticketId,
                        ':message' => $message,
                    ]);

                    $tagNames = array_values(array_unique(array_filter(array_map(
                        static function (string $value): string {
                            return trim($value);
                        },
                        preg_split('/[\n,]+/u', $rawTagNames) ?: []
                    ), static function (string $value): bool {
                        return $value !== '';
                    })));
                    if (!empty($tagNames)) {
                        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                        foreach ($tagNames as $tagName) {
                            $safeTagName = mb_substr($tagName, 0, 80, 'UTF-8');
                            if ($safeTagName === '') {
                                continue;
                            }
                            $tagId = 0;
                            $findTag = $pdo->prepare('SELECT id FROM ticket_tags WHERE LOWER(name) = LOWER(:name) LIMIT 1');
                            $findTag->execute([':name' => $safeTagName]);
                            $tagId = (int) ($findTag->fetchColumn() ?: 0);
                            if ($tagId <= 0) {
                                $insertTag = $pdo->prepare('INSERT INTO ticket_tags (name, color) VALUES (:name, :color)');
                                $insertTag->execute([
                                    ':name' => $safeTagName,
                                    ':color' => '#3B82F6',
                                ]);
                                $tagId = (int) $pdo->lastInsertId();
                            }
                            if ($tagId <= 0) {
                                continue;
                            }
                            if ($driver === 'sqlite') {
                                $assignTag = $pdo->prepare('INSERT INTO ticket_tag_assignments (ticket_id, tag_id) VALUES (:ticket_id, :tag_id) ON CONFLICT(ticket_id, tag_id) DO NOTHING');
                            } else {
                                $assignTag = $pdo->prepare('INSERT INTO ticket_tag_assignments (ticket_id, tag_id) VALUES (:ticket_id, :tag_id) ON DUPLICATE KEY UPDATE tag_id = VALUES(tag_id)');
                            }
                            $assignTag->execute([
                                ':ticket_id' => $ticketId,
                                ':tag_id' => $tagId,
                            ]);
                        }
                    }
                    $pdo->commit();

                    tickets_notify_new_from_client($pdo, $ticketId, $subject, $portalRepresentativeName, $notifyEmail);
                    try {
                        $triggerEngine = new \App\Triggers\TriggerEngine($pdo);
                        $triggerEngine->evaluate('ticket.created', [
                            'ticket_id' => $ticketId,
                            'ticket' => [
                                'id' => $ticketId,
                                'subject' => $subject,
                                'status' => 'open',
                                'client_id' => $portalClientId,
                                'prospect_id' => $prospectId,
                                'guest_name' => $portalRepresentativeName,
                                'guest_email' => $notifyEmail,
                            ],
                            'client_id' => $portalClientId,
                            'prospect_id' => $prospectId,
                            'ticket_subject' => $subject,
                            'ticket_message' => $message,
                            'ticket_status' => 'open',
                            'ticket_client_email' => $notifyEmail,
                            'ticket_client_name' => $portalRepresentativeName,
                        ]);
                    } catch (Throwable $e) {
                        error_log('Portal trigger ticket.created error: ' . $e->getMessage());
                    }
                    $ticketActionResult = ['ok' => true, 'message' => 'Ticket creado correctamente (#' . $ticketId . ').'];
                }
            } elseif ($ticketAction === 'reply') {
                $ticketId = (int) ($_POST['ticket_id'] ?? 0);
                $message = trim((string) ($_POST['message'] ?? ''));
                if ($ticketId <= 0 || $message === '') {
                    $ticketActionResult = ['ok' => false, 'error' => 'Datos de respuesta inválidos.'];
                } else {
                    $stmtOwn = $pdo->prepare('SELECT id, subject, status, client_id, prospect_id, guest_name, guest_email FROM mod_tickets WHERE id = :id LIMIT 1');
                    $stmtOwn->execute([':id' => $ticketId]);
                    $ticketRow = $stmtOwn->fetch(PDO::FETCH_ASSOC) ?: null;
                    if (!$ticketRow || (int) ($ticketRow['client_id'] ?? 0) !== $portalClientId) {
                        $ticketActionResult = ['ok' => false, 'error' => 'Ticket no encontrado para esta cuenta.'];
                    } elseif ((string) ($ticketRow['status'] ?? '') === 'closed') {
                        $ticketActionResult = ['ok' => false, 'error' => 'El ticket está cerrado.'];
                    } else {
                        $pdo->beginTransaction();
                        $stmtMsg = $pdo->prepare("
                            INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply, created_at)
                            VALUES (:ticket_id, NULL, :message, 0, CURRENT_TIMESTAMP)
                        ");
                        $stmtMsg->execute([
                            ':ticket_id' => $ticketId,
                            ':message' => $message,
                        ]);
                        $stmtUpdate = $pdo->prepare("UPDATE mod_tickets SET status = 'answered_customer', updated_at = CURRENT_TIMESTAMP WHERE id = :id");
                        $stmtUpdate->execute([':id' => $ticketId]);
                        $pdo->commit();

                        $notifyEmail = $portalRepresentativeEmail !== '' ? $portalRepresentativeEmail : $portalClientEmail;
                        tickets_notify_client_reply(
                            $pdo,
                            $ticketId,
                            (string) ($ticketRow['subject'] ?? 'Ticket'),
                            $portalRepresentativeName,
                            $notifyEmail
                        );
                        try {
                            $triggerEngine = new \App\Triggers\TriggerEngine($pdo);
                            $triggerEngine->evaluate('ticket.customer_replied', [
                                'ticket_id' => $ticketId,
                                'ticket' => [
                                    'id' => $ticketId,
                                    'subject' => (string) ($ticketRow['subject'] ?? ''),
                                    'status' => 'answered_customer',
                                    'client_id' => (int) ($ticketRow['client_id'] ?? 0),
                                    'prospect_id' => (int) ($ticketRow['prospect_id'] ?? 0),
                                    'guest_name' => (string) ($ticketRow['guest_name'] ?? ''),
                                    'guest_email' => (string) ($ticketRow['guest_email'] ?? ''),
                                ],
                                'client_id' => (int) ($ticketRow['client_id'] ?? 0),
                                'prospect_id' => (int) ($ticketRow['prospect_id'] ?? 0),
                                'ticket_subject' => (string) ($ticketRow['subject'] ?? ''),
                                'ticket_message' => $message,
                                'ticket_status' => 'answered_customer',
                                'ticket_client_email' => $notifyEmail,
                                'ticket_client_name' => $portalRepresentativeName,
                            ]);
                            $triggerEngine->evaluate('ticket.status_changed', [
                                'ticket_id' => $ticketId,
                                'ticket' => [
                                    'id' => $ticketId,
                                    'subject' => (string) ($ticketRow['subject'] ?? ''),
                                    'status' => 'answered_customer',
                                    'client_id' => (int) ($ticketRow['client_id'] ?? 0),
                                    'prospect_id' => (int) ($ticketRow['prospect_id'] ?? 0),
                                ],
                                'client_id' => (int) ($ticketRow['client_id'] ?? 0),
                                'prospect_id' => (int) ($ticketRow['prospect_id'] ?? 0),
                                'ticket_status' => 'answered_customer',
                                'previous_status' => (string) ($ticketRow['status'] ?? ''),
                            ]);
                        } catch (Throwable $e) {
                            error_log('Portal trigger ticket.customer_replied error: ' . $e->getMessage());
                        }
                        $ticketActionResult = ['ok' => true, 'message' => 'Respuesta enviada correctamente.'];
                    }
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Portal tickets action error: ' . $e->getMessage());
            $ticketActionResult = ['ok' => false, 'error' => 'No se pudo procesar la acción del ticket.'];
        }
    }

    $portalChatAction = strtolower(trim((string) ($_POST['portal_chat_action'] ?? '')));
    if ($portalChatAction === 'reply') {
        $chatTopicId = (int) ($_POST['chat_topic_id'] ?? 0);
        $messageText = trim((string) ($_POST['message'] ?? ''));
        if ($chatTopicId <= 0 || $messageText === '') {
            $portalChatActionResult = ['ok' => false, 'error' => 'Escribe un mensaje antes de enviarlo.'];
        } else {
            $chatPost = corechat_post_client_message(
                $pdo,
                [
                    'id' => $portalClientId,
                    'name' => $portalClientName,
                    'email' => $portalClientEmail,
                ],
                $chatTopicId,
                corechat_build_paragraph_doc_from_text($messageText)
            );
            if (!($chatPost['ok'] ?? false)) {
                $portalChatActionResult = ['ok' => false, 'error' => (string) ($chatPost['error'] ?? 'No se pudo enviar el mensaje.')];
            } else {
                $portalChatActionResult = ['ok' => true, 'message' => 'Mensaje enviado correctamente.'];
                $activeChatTopicId = $chatTopicId;
            }
        }
    }
}

$portalTickets = [];
$portalTicketsAll = [];
$portalTicketMessages = [];
$portalUpcomingMeetings = [];
$portalTicketTagMap = [];
$activeTicketId = (int) ($_GET['ticket_id'] ?? 0);
$portalTicketStatusFilter = strtolower(trim((string) ($_GET['ticket_status'] ?? 'all')));
if (!in_array($portalTicketStatusFilter, ['all', 'open', 'answered_staff', 'answered_customer', 'closed'], true)) {
    $portalTicketStatusFilter = 'all';
}
$portalTicketCounters = [
    'all' => 0,
    'open' => 0,
    'answered_staff' => 0,
    'answered_customer' => 0,
    'closed' => 0,
];
try {
    $stmtPortalTickets = $pdo->prepare("
        SELECT id, subject, status, priority, created_at, updated_at
        FROM mod_tickets
        WHERE client_id = :client_id
        ORDER BY updated_at DESC, id DESC
        LIMIT 100
    ");
    $stmtPortalTickets->execute([':client_id' => $portalClientId]);
    $portalTicketsAll = $stmtPortalTickets->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($portalTicketsAll as $ticketRow) {
        $status = strtolower(trim((string) ($ticketRow['status'] ?? 'open')));
        if (!isset($portalTicketCounters[$status])) {
            $status = 'open';
        }
        $portalTicketCounters['all']++;
        $portalTicketCounters[$status]++;
    }
    $portalTickets = $portalTicketsAll;
    if ($portalTicketStatusFilter !== 'all') {
        $portalTickets = array_values(array_filter($portalTicketsAll, static function (array $row) use ($portalTicketStatusFilter): bool {
            return strtolower(trim((string) ($row['status'] ?? 'open'))) === $portalTicketStatusFilter;
        }));
    }

    if ($activeTicketId <= 0 && !empty($portalTicketsAll)) {
        $activeTicketId = (int) ($portalTicketsAll[0]['id'] ?? 0);
    }

    if ($activeTicketId > 0) {
        $owned = false;
        foreach ($portalTicketsAll as $ticketRow) {
            if ((int) ($ticketRow['id'] ?? 0) === $activeTicketId) {
                $owned = true;
                break;
            }
        }
        if (!$owned) {
            $activeTicketId = 0;
        }
    }

    if ($activeTicketId > 0) {
        $stmtMsgs = $pdo->prepare("
            SELECT id, message, is_staff_reply, created_at
            FROM mod_ticket_messages
            WHERE ticket_id = :ticket_id
            ORDER BY created_at ASC, id ASC
        ");
        $stmtMsgs->execute([':ticket_id' => $activeTicketId]);
        $portalTicketMessages = $stmtMsgs->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    if (!empty($portalTicketsAll)) {
        $ticketIds = array_values(array_filter(array_map(static function (array $row): int {
            return (int) ($row['id'] ?? 0);
        }, $portalTicketsAll), static function (int $id): bool {
            return $id > 0;
        }));
        if (!empty($ticketIds)) {
            $placeholders = implode(',', array_fill(0, count($ticketIds), '?'));
            $stmtTags = $pdo->prepare("
                SELECT a.ticket_id, t.id AS tag_id, t.name, t.color
                FROM ticket_tag_assignments a
                INNER JOIN ticket_tags t ON t.id = a.tag_id
                WHERE a.ticket_id IN ($placeholders)
                ORDER BY t.name ASC
            ");
            $stmtTags->execute($ticketIds);
            foreach (($stmtTags->fetchAll(PDO::FETCH_ASSOC) ?: []) as $tagRow) {
                $ticketId = (int) ($tagRow['ticket_id'] ?? 0);
                if ($ticketId <= 0) {
                    continue;
                }
                if (!isset($portalTicketTagMap[$ticketId])) {
                    $portalTicketTagMap[$ticketId] = [];
                }
                $tagColor = trim((string) ($tagRow['color'] ?? '#3B82F6'));
                if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $tagColor)) {
                    $tagColor = '#3B82F6';
                }
                $portalTicketTagMap[$ticketId][] = [
                    'id' => (int) ($tagRow['tag_id'] ?? 0),
                    'name' => trim((string) ($tagRow['name'] ?? 'Etiqueta')),
                    'color' => $tagColor,
                ];
            }
        }
    }
} catch (Throwable $e) {
    error_log('Portal tickets load error: ' . $e->getMessage());
    $portalTickets = [];
    $portalTicketsAll = [];
    $portalTicketMessages = [];
    $portalTicketTagMap = [];
}
try {
    $stmtMeetings = $pdo->prepare("
        SELECT id, title, description, location, start_at, end_at, client_id, prospect_id
        FROM core_calendar_events
        WHERE event_type = 'meeting'
          AND client_id = :client_id
          AND start_at >= CURRENT_TIMESTAMP
        ORDER BY start_at ASC, id ASC
        LIMIT 12
    ");
    $stmtMeetings->execute([':client_id' => $portalClientId]);
    foreach ($stmtMeetings->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $parsed = portal_parse_meeting_meta((string) ($row['description'] ?? ''));
        $meta = is_array($parsed['meta'] ?? null) ? $parsed['meta'] : [];
        $portalUpcomingMeetings[] = [
            'id' => (int) ($row['id'] ?? 0),
            'title' => trim((string) ($row['title'] ?? 'Reunión')),
            'description' => (string) ($parsed['clean_description'] ?? ''),
            'location' => trim((string) ($row['location'] ?? '')),
            'start_at' => (string) ($row['start_at'] ?? ''),
            'end_at' => (string) ($row['end_at'] ?? ''),
            'channel' => trim((string) ($meta['channel'] ?? '')),
            'link' => trim((string) ($meta['link'] ?? '')),
            'duration' => (int) ($meta['duration'] ?? 0),
            'reminder' => trim((string) ($meta['reminder'] ?? '')),
        ];
    }
} catch (Throwable $e) {
    error_log('Portal meetings load error: ' . $e->getMessage());
    $portalUpcomingMeetings = [];
}

$portalChatTopics = [];
$portalChatTopicPayload = null;
$portalChatTopicMessages = [];
$portalChatHashtags = [];
$portalChatCounters = [
    'all' => 0,
    'open' => 0,
    'resolved' => 0,
    'archived' => 0,
];
try {
    $portalChatTopicsAll = corechat_fetch_topics_for_client($pdo, $portalClientId, 'all');
    foreach ($portalChatTopicsAll as $chatTopicRow) {
        $status = strtolower(trim((string) ($chatTopicRow['status'] ?? 'open')));
        if (!isset($portalChatCounters[$status])) {
            $status = 'open';
        }
        $portalChatCounters['all']++;
        $portalChatCounters[$status]++;
    }
    $portalChatTopics = $portalChatTopicsAll;
    if ($portalChatStatusFilter !== 'all') {
        $portalChatTopics = array_values(array_filter($portalChatTopicsAll, static function (array $row) use ($portalChatStatusFilter): bool {
            return strtolower(trim((string) ($row['status'] ?? 'open'))) === $portalChatStatusFilter;
        }));
    }
    if ($activeChatTopicId <= 0 && !empty($portalChatTopicsAll)) {
        $activeChatTopicId = (int) ($portalChatTopicsAll[0]['id'] ?? 0);
    }
    if ($activeChatTopicId > 0) {
        $portalChatTopicPayload = corechat_fetch_client_topic_payload($pdo, $portalClientId, $activeChatTopicId);
        if (!($portalChatTopicPayload['ok'] ?? false)) {
            $activeChatTopicId = 0;
            $portalChatTopicPayload = null;
        } else {
            $portalChatTopicMessages = (array) ($portalChatTopicPayload['messages'] ?? []);
            $portalChatHashtags = (array) ($portalChatTopicPayload['hashtags'] ?? []);
        }
    }
} catch (Throwable $e) {
    error_log('Portal chat load error: ' . $e->getMessage());
    $portalChatTopics = [];
    $portalChatTopicPayload = null;
    $portalChatTopicMessages = [];
    $portalChatHashtags = [];
}

$portalKnowledgeSearch = trim((string) ($_GET['knowledge_search'] ?? ''));
$portalKnowledgeTag = strtolower(trim((string) ($_GET['knowledge_tag'] ?? '')));
$portalKnowledgeBookId = (int) ($_GET['knowledge_book_id'] ?? 0);
$portalKnowledgeArticleId = (int) ($_GET['knowledge_article_id'] ?? 0);
$portalKnowledgePageId = (int) ($_GET['knowledge_page_id'] ?? 0);
$portalKnowledgeBooks = [];
$portalKnowledgeArticles = [];
$portalKnowledgePages = [];
$portalKnowledgeTags = [];
$portalKnowledgeSelectedPage = null;
$portalKnowledgeSelectedPageSteps = [];
$portalKnowledgeSelectedPageTags = [];
$portalKnowledgeSelectedPageAttachments = [];
try {
    knowledge_bootstrap_schema($pdo);
    $portalKnowledgeBooks = knowledge_fetch_portal_books($pdo, $portalClientId);
    $portalKnowledgeBookIds = array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $portalKnowledgeBooks);
    if ($portalKnowledgeBookId <= 0 || !in_array($portalKnowledgeBookId, $portalKnowledgeBookIds, true)) {
        $portalKnowledgeBookId = $portalKnowledgeBookIds[0] ?? 0;
    }

    $portalKnowledgeArticles = knowledge_fetch_portal_articles($pdo, $portalClientId, $portalKnowledgeBookId);
    $portalKnowledgeArticleIds = array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $portalKnowledgeArticles);
    if ($portalKnowledgeArticleId <= 0 || !in_array($portalKnowledgeArticleId, $portalKnowledgeArticleIds, true)) {
        $portalKnowledgeArticleId = $portalKnowledgeArticleIds[0] ?? 0;
    }

    $portalKnowledgeTags = knowledge_fetch_portal_tags($pdo, $portalClientId, [
        'book_id' => $portalKnowledgeBookId,
        'article_id' => $portalKnowledgeArticleId,
    ]);

    $portalKnowledgePages = knowledge_fetch_portal_pages($pdo, $portalClientId, [
        'book_id' => $portalKnowledgeBookId,
        'article_id' => $portalKnowledgeArticleId,
        'search' => $portalKnowledgeSearch,
        'tag' => $portalKnowledgeTag,
    ]);
    $portalKnowledgePageIds = array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $portalKnowledgePages);
    if ($portalKnowledgePageId <= 0 || !in_array($portalKnowledgePageId, $portalKnowledgePageIds, true)) {
        $portalKnowledgePageId = $portalKnowledgePageIds[0] ?? 0;
    }

    foreach ($portalKnowledgePages as $portalKnowledgePageRow) {
        if ((int) ($portalKnowledgePageRow['id'] ?? 0) === $portalKnowledgePageId) {
            $portalKnowledgeSelectedPage = $portalKnowledgePageRow;
            break;
        }
    }
    if ($portalKnowledgeSelectedPage) {
        $portalKnowledgeSelectedPageSteps = knowledge_fetch_page_steps($pdo, (int) ($portalKnowledgeSelectedPage['id'] ?? 0));
        $portalKnowledgeSelectedPageTags = knowledge_fetch_page_tags($pdo, (int) ($portalKnowledgeSelectedPage['id'] ?? 0));
        $portalKnowledgeSelectedPageAttachments = knowledge_fetch_page_attachments($pdo, (int) ($portalKnowledgeSelectedPage['id'] ?? 0));
    }
} catch (Throwable $e) {
    error_log('Portal knowledge load error: ' . $e->getMessage());
    $portalKnowledgeBooks = [];
    $portalKnowledgeArticles = [];
    $portalKnowledgePages = [];
    $portalKnowledgeTags = [];
    $portalKnowledgeSelectedPage = null;
    $portalKnowledgeSelectedPageSteps = [];
    $portalKnowledgeSelectedPageTags = [];
    $portalKnowledgeSelectedPageAttachments = [];
}

$portalKnowledgeDownloadAttachmentId = (int) ($_GET['knowledge_download_attachment_id'] ?? 0);
if ($portalKnowledgeDownloadAttachmentId > 0) {
    if (!knowledge_client_can_access_attachment($pdo, $portalClientId, $portalKnowledgeDownloadAttachmentId)) {
        http_response_code(403);
        echo 'No tienes acceso a este adjunto.';
        exit;
    }

    $attachmentStmt = $pdo->prepare('SELECT storage_path, original_name, mime_type FROM knowledge_page_attachments WHERE id = :id LIMIT 1');
    $attachmentStmt->execute([':id' => $portalKnowledgeDownloadAttachmentId]);
    $attachmentRow = $attachmentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$attachmentRow) {
        http_response_code(404);
        echo 'Adjunto no encontrado.';
        exit;
    }

    $storageManager = new \App\Storage\StorageManager($pdo, __DIR__);
    $resolved = $storageManager->driver()->resolve((string) ($attachmentRow['storage_path'] ?? ''));
    if (!($resolved['ok'] ?? false)) {
        http_response_code(404);
        echo 'Adjunto no disponible.';
        exit;
    }

    header('Content-Type: ' . ((string) ($attachmentRow['mime_type'] ?? '') !== '' ? (string) $attachmentRow['mime_type'] : 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string) ($attachmentRow['original_name'] ?? 'adjunto')) . '"');
    header('Location: ' . (string) $resolved['url'], true, 302);
    exit;
}

$gestor_modulos = new GestorModulos($pdo, __DIR__);
$mounts = $gestor_modulos->obtenerMontajes('client.profile.panels', null);

$visibilityRows = [];
try {
    $visStmt = $pdo->query('SELECT module_slug, mount_id, is_enabled, sort_order FROM client_portal_mount_visibility');
    $visibilityRows = $visStmt ? $visStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $visibilityRows = [];
}

$visibilityMap = [];
$hasVisibilityConfig = !empty($visibilityRows);
foreach ($visibilityRows as $row) {
    $moduleSlug = strtolower(trim((string) ($row['module_slug'] ?? '')));
    $mountId = strtolower(trim((string) ($row['mount_id'] ?? '')));
    if ($moduleSlug === '' || $mountId === '') {
        continue;
    }
    $visibilityMap[$moduleSlug . '::' . $mountId] = [
        'enabled' => (int) ($row['is_enabled'] ?? 0) === 1,
        'order' => (int) ($row['sort_order'] ?? 999),
    ];
}

$portalTabs = [];
foreach ($mounts as $mount) {
    if (!is_array($mount)) {
        continue;
    }
    $moduleSlug = strtolower(trim((string) ($mount['slug'] ?? '')));
    $mountId = strtolower(trim((string) ($mount['id'] ?? '')));
    if ($moduleSlug === '' || $mountId === '') {
        continue;
    }

    $key = $moduleSlug . '::' . $mountId;
    $visibility = $visibilityMap[$key] ?? null;
    $isEnabled = $visibility === null ? true : (bool) ($visibility['enabled'] ?? false);
    if (!$isEnabled) {
        continue;
    }

    $tabId = strtolower(trim((string) ($mount['tab_id'] ?? 'vista_general')));
    if (!preg_match('/^[a-z0-9_]+$/', $tabId)) {
        $tabId = 'vista_general';
    }
    if (!isset($portalTabs[$tabId])) {
        $portalTabs[$tabId] = [
            'title' => trim((string) ($mount['tab_title'] ?? $mount['title'] ?? $tabId)),
            'items' => [],
        ];
    }

    $sortOrder = $visibility === null ? (int) ($mount['order'] ?? 999) : (int) ($visibility['order'] ?? 999);
    $mount['portal_sort_order'] = $sortOrder;
    $portalTabs[$tabId]['items'][] = $mount;
}

foreach ($portalTabs as $tabId => $tabData) {
    usort($portalTabs[$tabId]['items'], static function (array $a, array $b): int {
        $orderA = (int) ($a['portal_sort_order'] ?? 999);
        $orderB = (int) ($b['portal_sort_order'] ?? 999);
        if ($orderA !== $orderB) {
            return $orderA <=> $orderB;
        }
        return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    });
}

$portalTabs = $portalTabs ?: [
    'vista_general' => [
        'title' => 'Inicio',
        'items' => [],
    ],
];

$tabKeys = array_keys($portalTabs);
$activeTab = strtolower(trim((string) ($_GET['tab'] ?? ($tabKeys[0] ?? ''))));
if ($activeTab === '' || !isset($portalTabs[$activeTab])) {
    $activeTab = $tabKeys[0] ?? '';
}
$portalView = strtolower(trim((string) ($_GET['view_section'] ?? 'resumen')));
if (!in_array($portalView, ['resumen', 'knowledge', 'seguridad', 'privacidad', 'soporte', 'chat'], true)) {
    $portalView = 'resumen';
}
?>
<!DOCTYPE html>
<html lang="es" data-ds-v2="<?php echo $portalThemeIsNative ? '1' : '0'; ?>" data-ds-theme="<?php echo s($portalThemeSlug); ?>" data-ds-card="<?php echo s($portalThemeRecipe('card', 'outlined')); ?>" data-ds-table="<?php echo s($portalThemeRecipe('table', 'contained')); ?>" data-ds-list="<?php echo s($portalThemeRecipe('list', 'contained')); ?>" data-ds-detail="<?php echo s($portalThemeRecipe('detail', 'standard')); ?>" data-ds-form="<?php echo s($portalThemeRecipe('form', 'sectioned')); ?>" data-ds-overlay="<?php echo s($portalThemeRecipe('overlay', 'standard')); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?php echo s(app_path('/')); ?>">
    <title>Portal Cliente - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/corechat.css?v=1')); ?>">
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/vendor/tagify/tagify.css')); ?>">
    <style>
        .portal-readonly [hx-get],
        .portal-readonly [hx-post],
        .portal-readonly form,
        .portal-readonly button {
            pointer-events: none;
            opacity: 0.7;
        }
        .portal-readonly [data-portal-interactive="1"],
        .portal-readonly [data-portal-interactive="1"] *,
        .portal-readonly [data-portal-interactive="1"] form,
        .portal-readonly [data-portal-interactive="1"] button,
        .portal-readonly [data-portal-interactive="1"] [hx-get],
        .portal-readonly [data-portal-interactive="1"] [hx-post] {
            pointer-events: auto !important;
            opacity: 1 !important;
        }
    </style>
</head>
<body data-ds-component="portal" class="min-h-screen bg-slate-100 text-slate-900">
    <div class="max-w-6xl mx-auto py-8 px-4 space-y-6">
        <header class="bg-white border border-slate-200 rounded-lg p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="text-xs uppercase tracking-wide text-slate-500">Portal cliente</p>
                <h1 class="text-2xl font-bold"><?php echo s($portalClientName); ?></h1>
                <?php if ($isRepresentativePortal): ?>
                    <p class="text-sm text-slate-500">Representante: <?php echo s($portalRepresentativeName); ?><?php echo $portalRepresentativeEmail !== '' ? ' · ' . s($portalRepresentativeEmail) : ''; ?></p>
                <?php else: ?>
                    <p class="text-sm text-slate-500"><?php echo s($portalClientEmail); ?></p>
                <?php endif; ?>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if ($isPortalImpersonated): ?>
                    <a href="<?php echo s(app_path('portal_logout.php?return_to_crm=1')); ?>" class="inline-flex items-center px-4 py-2 bg-orange-500 text-white rounded hover:bg-orange-600 text-sm">Volver al CRM</a>
                <?php endif; ?>
                <a href="<?php echo s(app_path('portal_logout.php')); ?>" class="inline-flex items-center px-4 py-2 bg-slate-900 text-white rounded hover:bg-slate-800 text-sm">Cerrar sesión</a>
            </div>
        </header>
        <?php $portalCommercialFlashOk = trim((string) ($_GET['portal_commercial_ok'] ?? '')); ?>
        <?php $portalCommercialFlashError = trim((string) ($_GET['portal_commercial_error'] ?? '')); ?>
        <?php if ($portalCommercialFlashOk !== ''): ?>
            <section class="bg-emerald-50 border border-emerald-200 rounded-lg px-4 py-3">
                <p class="text-sm font-medium text-emerald-700"><?php echo s($portalCommercialFlashOk); ?></p>
            </section>
        <?php endif; ?>
        <?php if ($portalCommercialFlashError !== ''): ?>
            <section class="bg-rose-50 border border-rose-200 rounded-lg px-4 py-3">
                <p class="text-sm font-medium text-rose-700"><?php echo s($portalCommercialFlashError); ?></p>
            </section>
        <?php endif; ?>
        <?php if ($isPortalImpersonated): ?>
            <section class="bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
                <p class="text-xs text-amber-800 uppercase tracking-wide">Modo vista cliente</p>
                <p class="text-sm text-amber-900">Estás navegando como cliente<?php echo $portalImpersonatorLabel !== '' ? ' (abierto por ' . s($portalImpersonatorLabel) . ')' : ''; ?>.</p>
            </section>
        <?php endif; ?>

        <?php if ($isRepresentativePortal): ?>
            <section class="bg-white border border-slate-200 rounded-lg p-4">
                <p class="text-xs uppercase tracking-wide text-slate-500 mb-2">Empresa representada</p>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($representedCompanies as $representedCompany): ?>
                        <?php
                        $representedCompanyId = (int) ($representedCompany['id'] ?? 0);
                        $isCurrentCompany = $representedCompanyId === $portalClientId;
                        $companyFiscalId = trim((string) ($representedCompany['nif'] ?? $representedCompany['dni'] ?? ''));
                        $companyEmail = trim((string) ($representedCompany['email'] ?? ''));
                        $companyPhone = trim((string) ($representedCompany['phone'] ?? ''));
                        $companyAddressParts = array_values(array_filter([
                            trim((string) ($representedCompany['address'] ?? '')),
                            trim((string) ($representedCompany['zip_code'] ?? '')),
                            trim((string) ($representedCompany['city'] ?? '')),
                        ], static fn (string $value): bool => $value !== ''));
                        $companyAddress = implode(', ', $companyAddressParts);
                        $companyHasFiscalInfo = $companyFiscalId !== '' || $companyEmail !== '' || $companyPhone !== '' || $companyAddress !== '';
                        ?>
                        <div class="relative group">
                            <button type="button" class="whitespace-nowrap px-3 py-2 rounded border text-xs uppercase tracking-wide cursor-default <?php echo $isCurrentCompany ? 'bg-orange-500 text-white border-orange-500' : 'bg-slate-100 text-slate-700 border-slate-200'; ?>" aria-label="<?php echo s('Empresa representada: ' . (string) ($representedCompany['name'] ?? 'Empresa')); ?>">
                                <?php echo s((string) ($representedCompany['name'] ?? 'Empresa')); ?>
                            </button>
                            <div class="pointer-events-none absolute left-0 top-full z-10 mt-2 hidden min-w-[260px] max-w-[320px] rounded-lg border border-slate-200 bg-white p-3 text-left shadow-xl group-hover:block group-focus-within:block">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-2">Ficha fiscal</p>
                                <div class="space-y-1.5 text-sm text-slate-700">
                                    <p><span class="text-slate-500">Empresa:</span> <?php echo s((string) ($representedCompany['name'] ?? 'Empresa')); ?></p>
                                    <p><span class="text-slate-500">NIF:</span> <?php echo s($companyFiscalId !== '' ? $companyFiscalId : 'No informado'); ?></p>
                                    <p><span class="text-slate-500">Correo:</span> <?php echo s($companyEmail !== '' ? $companyEmail : 'No informado'); ?></p>
                                    <p><span class="text-slate-500">Teléfono:</span> <?php echo s($companyPhone !== '' ? $companyPhone : 'No informado'); ?></p>
                                    <p><span class="text-slate-500">Dirección:</span> <?php echo s($companyAddress !== '' ? $companyAddress : 'No informada'); ?></p>
                                </div>
                                <p class="mt-2 text-[11px] <?php echo $companyHasFiscalInfo ? 'text-emerald-600' : 'text-amber-600'; ?>">
                                    <?php echo s($companyHasFiscalInfo ? 'Datos fiscales disponibles.' : 'La ficha fiscal de esta empresa está incompleta.'); ?>
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
        <section class="bg-white border border-slate-200 rounded-lg p-3">
            <div class="flex flex-wrap items-center gap-2">
                <?php
                $menuItems = [
                    'resumen' => 'Resumen',
                    'knowledge' => 'Conocimiento',
                    'chat' => 'Chat',
                    'seguridad' => 'Seguridad',
                    'privacidad' => 'Privacidad',
                    'soporte' => 'Soporte',
                ];
                foreach ($menuItems as $menuKey => $menuLabel):
                    $menuUrl = app_path('portal.php?view_section=' . urlencode($menuKey));
                    if ($activeTab !== '') {
                        $menuUrl .= '&tab=' . urlencode($activeTab);
                    }
                    if ($activeTicketId > 0) {
                        $menuUrl .= '&ticket_id=' . urlencode((string) $activeTicketId);
                    }
                    if ($portalTicketStatusFilter !== 'all') {
                        $menuUrl .= '&ticket_status=' . urlencode($portalTicketStatusFilter);
                    }
                    if ($activeChatTopicId > 0) {
                        $menuUrl .= '&chat_topic_id=' . urlencode((string) $activeChatTopicId);
                    }
                    if ($portalChatStatusFilter !== 'all') {
                        $menuUrl .= '&chat_status=' . urlencode($portalChatStatusFilter);
                    }
                    if ($isRepresentativePortal) {
                        $menuUrl .= '&company_id=' . urlencode((string) $portalClientId);
                    }
                    $activeMenu = $portalView === $menuKey;
                ?>
                    <a href="<?php echo s($menuUrl); ?>" class="px-3 py-2 rounded border text-xs uppercase tracking-wide <?php echo $activeMenu ? 'bg-orange-500 text-white border-orange-500' : 'bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200'; ?>"><?php echo s($menuLabel); ?></a>
                <?php endforeach; ?>
            </div>
        </section>

        <?php if ($portalView === 'resumen'): ?>
        <section class="bg-white border border-slate-200 rounded-lg p-4 space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-slate-900">Próximas reuniones</h2>
                <span class="text-xs uppercase tracking-wide text-slate-500"><?php echo (int) count($portalUpcomingMeetings); ?> programadas</span>
            </div>
            <?php if (empty($portalUpcomingMeetings)): ?>
                <p class="text-sm text-slate-500">No hay reuniones próximas para este cliente.</p>
            <?php else: ?>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                    <?php foreach ($portalUpcomingMeetings as $meeting): ?>
                        <?php
                        $startTs = strtotime((string) ($meeting['start_at'] ?? ''));
                        $endTs = strtotime((string) ($meeting['end_at'] ?? ''));
                        $when = $startTs ? date('d/m/Y H:i', $startTs) : 'Sin fecha';
                        if ($endTs && $endTs > 0) {
                            $when .= ' · ' . date('H:i', $endTs);
                        }
                        ?>
                        <article class="rounded border border-slate-200 bg-slate-50 p-3 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-semibold text-slate-900"><?php echo s((string) ($meeting['title'] ?? 'Reunión')); ?></p>
                                <span class="text-[11px] uppercase tracking-wide text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded">Reunión</span>
                            </div>
                            <p class="text-xs text-slate-600"><?php echo s($when); ?></p>
                            <div class="flex flex-wrap gap-2 text-xs text-slate-600">
                                <?php if ((string) ($meeting['channel'] ?? '') !== ''): ?><span class="px-2 py-0.5 rounded border border-slate-200 bg-white">Canal: <?php echo s((string) $meeting['channel']); ?></span><?php endif; ?>
                                <?php if ((int) ($meeting['duration'] ?? 0) > 0): ?><span class="px-2 py-0.5 rounded border border-slate-200 bg-white">Duración: <?php echo (int) $meeting['duration']; ?>m</span><?php endif; ?>
                                <?php if ((string) ($meeting['reminder'] ?? '') !== ''): ?><span class="px-2 py-0.5 rounded border border-slate-200 bg-white">Recordatorio: <?php echo s((string) $meeting['reminder']); ?></span><?php endif; ?>
                            </div>
                            <?php if ((string) ($meeting['location'] ?? '') !== ''): ?>
                                <p class="text-xs text-slate-700">Ubicación: <?php echo s((string) $meeting['location']); ?></p>
                            <?php endif; ?>
                            <?php if ((string) ($meeting['link'] ?? '') !== ''): ?>
                                <a href="<?php echo s((string) $meeting['link']); ?>" target="_blank" rel="noopener noreferrer" class="inline-flex text-xs text-orange-700 hover:underline">Abrir enlace de reunión</a>
                            <?php endif; ?>
                            <?php if ((string) ($meeting['description'] ?? '') !== ''): ?>
                                <p class="text-sm text-slate-700 whitespace-pre-wrap"><?php echo s((string) $meeting['description']); ?></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($portalView === 'seguridad'): ?>
        <section class="bg-white border border-slate-200 rounded-lg p-4 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-slate-900">Seguridad de acceso (2FA)</h2>
                <span class="text-xs uppercase tracking-wide <?php echo !empty($portalAccount2fa['enabled']) ? 'text-emerald-700' : 'text-slate-500'; ?>">
                    <?php echo !empty($portalAccount2fa['enabled']) ? 'Activo' : 'Inactivo'; ?>
                </span>
            </div>
            <?php if (is_array($portal2faResult) && ($portal2faResult['ok'] ?? false) === true): ?>
                <div class="rounded border border-emerald-200 bg-emerald-50 text-emerald-700 px-3 py-2 text-sm"><?php echo s((string) ($portal2faResult['message'] ?? 'Configuración 2FA actualizada.')); ?></div>
            <?php elseif (is_array($portal2faResult) && ($portal2faResult['error'] ?? '') !== ''): ?>
                <div class="rounded border border-red-200 bg-red-50 text-red-700 px-3 py-2 text-sm"><?php echo s((string) ($portal2faResult['error'] ?? 'No se pudo actualizar 2FA.')); ?></div>
            <?php endif; ?>
            <?php if (!empty($portal2faRecoveryPlain)): ?>
                <div class="rounded border border-amber-200 bg-amber-50 text-amber-800 px-3 py-2 text-sm">
                    <p class="font-semibold">Guarda estos códigos de recuperación (solo se muestran una vez):</p>
                    <p class="mt-1 font-mono text-xs"><?php echo s(implode(' · ', $portal2faRecoveryPlain)); ?></p>
                </div>
            <?php endif; ?>

            <?php if (is_array($portal2faSetup) && !empty($portal2faSetup['secret'])): ?>
                <?php $portal2faQrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . rawurlencode((string) ($portal2faSetup['uri'] ?? '')); ?>
                <div class="rounded border border-slate-200 bg-slate-50 p-3 space-y-2">
                    <p class="text-sm text-slate-700">1) Añade la cuenta en tu app autenticadora con este secreto:</p>
                    <img src="<?php echo s($portal2faQrUrl); ?>" alt="QR 2FA portal" class="w-40 h-40 border border-slate-200 rounded bg-white p-1">
                    <p class="font-mono text-sm text-slate-900 break-all"><?php echo s((string) $portal2faSetup['secret']); ?></p>
                    <p class="text-xs text-slate-500 break-all">URI: <?php echo s((string) ($portal2faSetup['uri'] ?? '')); ?></p>
                    <form method="post" class="flex flex-col sm:flex-row gap-2 sm:items-end">
                        <input type="hidden" name="portal_2fa_action" value="confirm_enable">
                        <div class="flex-1">
                            <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Código OTP (6 dígitos)</label>
                            <input type="text" name="otp_code" required inputmode="numeric" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500" placeholder="123456">
                        </div>
                        <button type="submit" class="px-4 py-2 bg-orange-500 text-white rounded hover:bg-orange-600 text-sm">Confirmar y activar</button>
                    </form>
                </div>
            <?php endif; ?>

            <?php if (empty($portalAccount2fa['enabled']) && !(is_array($portal2faSetup) && !empty($portal2faSetup['secret']))): ?>
                <form method="post">
                    <input type="hidden" name="portal_2fa_action" value="prepare_enable">
                    <button type="submit" class="px-4 py-2 bg-slate-900 text-white rounded hover:bg-slate-800 text-sm">Activar 2FA</button>
                </form>
            <?php elseif (!empty($portalAccount2fa['enabled'])): ?>
                <form method="post" class="flex flex-col sm:flex-row gap-2 sm:items-end">
                    <input type="hidden" name="portal_2fa_action" value="disable">
                    <div>
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Código OTP para desactivar</label>
                        <input type="text" name="otp_code" required inputmode="numeric" class="px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500" placeholder="123456">
                    </div>
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700 text-sm">Desactivar 2FA</button>
                </form>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($portalView === 'resumen' && count($portalTabs) > 1): ?>
            <section class="bg-white border border-slate-200 rounded-lg p-4">
                <div class="flex items-center gap-2 overflow-x-auto">
                    <?php foreach ($portalTabs as $tabId => $tabData): ?>
                        <?php $isActive = $activeTab === $tabId; ?>
                        <?php
                        $tabUrl = app_path('portal.php?tab=' . urlencode($tabId));
                        if ($isRepresentativePortal) {
                            $tabUrl .= '&company_id=' . urlencode((string) $portalClientId);
                        }
                        ?>
                        <a href="<?php echo s($tabUrl); ?>" class="whitespace-nowrap px-3 py-2 rounded border text-xs uppercase tracking-wide <?php echo $isActive ? 'bg-orange-500 text-white border-orange-500' : 'bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200'; ?>">
                            <?php echo s((string) ($tabData['title'] ?? $tabId)); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>

            <main id="portal-panels" class="portal-readonly space-y-4">
                <?php foreach (($portalTabs[$activeTab]['items'] ?? []) as $mount): ?>
                    <?php
                    $module_mount = $mount;
                    $module_mount_point = 'client.profile.panels';
                    $module_mount_tab_id = $activeTab;
                    $module_mount_client = $portalClient;
                    $module_mount_client_id = $portalClientId;
                    $module_mount_representative_client = $portalRepresentative;
                    $module_mount_representative_client_id = $portalRepresentativeId;
                    $module_mount_is_representative_context = $isRepresentativePortal;
                    $module_mount_context = 'client_portal';
                    $module_mount_readonly = true;
                    $clientId = $portalClientId;
                    $client = $portalClient;
                    $module_mount_path = (string) ($mount['path'] ?? '');
                    if ($module_mount_path === '' || !is_file($module_mount_path)) {
                        continue;
                    }
                    include $module_mount_path;
                    ?>
                <?php endforeach; ?>
            </main>
        <?php endif; ?>

        <?php if ($portalView === 'knowledge'): ?>
            <section class="bg-white border border-slate-200 rounded-lg p-5 space-y-4">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">Base de conocimiento</h2>
                        <p class="text-sm text-slate-500">Documentación compartida para este cliente con estructura biblioteca, artículo y página.</p>
                    </div>
                    <form method="get" class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <input type="hidden" name="view_section" value="knowledge">
                        <?php if ($isRepresentativePortal): ?>
                            <input type="hidden" name="company_id" value="<?php echo (int) $portalClientId; ?>">
                        <?php endif; ?>
                        <input type="hidden" name="knowledge_book_id" value="<?php echo (int) $portalKnowledgeBookId; ?>">
                        <input type="hidden" name="knowledge_article_id" value="<?php echo (int) $portalKnowledgeArticleId; ?>">
                        <input
                            type="text"
                            name="knowledge_search"
                            value="<?php echo s($portalKnowledgeSearch); ?>"
                            placeholder="Buscar procedimiento o página"
                            class="w-full sm:w-80 px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:border-orange-500"
                        >
                        <button type="submit" class="px-4 py-2 bg-slate-900 text-white rounded-lg hover:bg-slate-800 text-sm">Buscar</button>
                    </form>
                </div>

                <?php if (!empty($portalKnowledgeTags)): ?>
                    <div class="flex flex-wrap gap-2">
                        <?php
                        $allTagUrl = app_path('portal.php?view_section=knowledge&knowledge_book_id=' . urlencode((string) $portalKnowledgeBookId) . '&knowledge_article_id=' . urlencode((string) $portalKnowledgeArticleId) . '&knowledge_search=' . urlencode($portalKnowledgeSearch));
                        if ($isRepresentativePortal) {
                            $allTagUrl .= '&company_id=' . urlencode((string) $portalClientId);
                        }
                        ?>
                        <a href="<?php echo s($allTagUrl); ?>" class="inline-flex items-center gap-2 px-3 py-1.5 rounded border text-xs <?php echo $portalKnowledgeTag === '' ? 'bg-orange-50 text-orange-700 border-orange-300' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'; ?>">
                            Todas
                        </a>
                        <?php foreach ($portalKnowledgeTags as $knowledgeTag): ?>
                            <?php
                            $tagSlug = (string) ($knowledgeTag['slug'] ?? '');
                            $tagUrl = app_path('portal.php?view_section=knowledge&knowledge_book_id=' . urlencode((string) $portalKnowledgeBookId) . '&knowledge_article_id=' . urlencode((string) $portalKnowledgeArticleId) . '&knowledge_tag=' . urlencode($tagSlug) . '&knowledge_search=' . urlencode($portalKnowledgeSearch));
                            if ($isRepresentativePortal) {
                                $tagUrl .= '&company_id=' . urlencode((string) $portalClientId);
                            }
                            ?>
                            <a href="<?php echo s($tagUrl); ?>" class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs <?php echo $portalKnowledgeTag === $tagSlug ? 'border-orange-300 bg-orange-50 text-orange-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'; ?>">
                                <?php echo s((string) ($knowledgeTag['name'] ?? 'Tag')); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 xl:grid-cols-[260px_320px_minmax(0,1fr)] gap-4">
                    <div class="rounded border border-slate-200 overflow-hidden">
                        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">Bibliotecas</div>
                        <div class="max-h-[720px] overflow-y-auto divide-y divide-slate-200">
                            <?php if (empty($portalKnowledgeBooks)): ?>
                                <p class="px-3 py-6 text-sm text-slate-500">No hay bibliotecas publicadas para este cliente.</p>
                            <?php else: ?>
                                <?php foreach ($portalKnowledgeBooks as $knowledgeBook): ?>
                                    <?php
                                    $knowledgeBookItemId = (int) ($knowledgeBook['id'] ?? 0);
                                    $knowledgeBookUrl = app_path('portal.php?view_section=knowledge&knowledge_book_id=' . urlencode((string) $knowledgeBookItemId));
                                    if ($isRepresentativePortal) {
                                        $knowledgeBookUrl .= '&company_id=' . urlencode((string) $portalClientId);
                                    }
                                    ?>
                                    <a href="<?php echo s($knowledgeBookUrl); ?>" class="block px-3 py-3 hover:bg-slate-50 <?php echo $knowledgeBookItemId === $portalKnowledgeBookId ? 'bg-orange-50' : ''; ?>">
                                        <p class="font-semibold text-sm text-slate-900"><?php echo s((string) ($knowledgeBook['title'] ?? 'Biblioteca')); ?></p>
                                        <?php if ((string) ($knowledgeBook['description'] ?? '') !== ''): ?>
                                            <p class="mt-1 text-xs text-slate-500 line-clamp-3"><?php echo s((string) ($knowledgeBook['description'] ?? '')); ?></p>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="rounded border border-slate-200 overflow-hidden">
                        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">Artículos</div>
                        <div class="max-h-[720px] overflow-y-auto divide-y divide-slate-200">
                            <?php if (empty($portalKnowledgeArticles)): ?>
                                <p class="px-3 py-6 text-sm text-slate-500">No hay artículos visibles en esta biblioteca.</p>
                            <?php else: ?>
                                <?php foreach ($portalKnowledgeArticles as $knowledgeArticle): ?>
                                    <?php
                                    $knowledgeArticleItemId = (int) ($knowledgeArticle['id'] ?? 0);
                                    $knowledgeArticleUrl = app_path('portal.php?view_section=knowledge&knowledge_book_id=' . urlencode((string) $portalKnowledgeBookId) . '&knowledge_article_id=' . urlencode((string) $knowledgeArticleItemId));
                                    if ($portalKnowledgeSearch !== '') {
                                        $knowledgeArticleUrl .= '&knowledge_search=' . urlencode($portalKnowledgeSearch);
                                    }
                                    if ($portalKnowledgeTag !== '') {
                                        $knowledgeArticleUrl .= '&knowledge_tag=' . urlencode($portalKnowledgeTag);
                                    }
                                    if ($isRepresentativePortal) {
                                        $knowledgeArticleUrl .= '&company_id=' . urlencode((string) $portalClientId);
                                    }
                                    ?>
                                    <a href="<?php echo s($knowledgeArticleUrl); ?>" class="block px-3 py-3 hover:bg-slate-50 <?php echo $knowledgeArticleItemId === $portalKnowledgeArticleId ? 'bg-orange-50' : ''; ?>">
                                        <p class="font-semibold text-sm text-slate-900"><?php echo s((string) ($knowledgeArticle['title'] ?? 'Artículo')); ?></p>
                                        <?php if ((string) ($knowledgeArticle['summary'] ?? '') !== ''): ?>
                                            <p class="mt-1 text-xs text-slate-500 line-clamp-3"><?php echo s((string) ($knowledgeArticle['summary'] ?? '')); ?></p>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="rounded border border-slate-200 overflow-hidden bg-slate-50/50">
                        <div class="px-4 py-3 bg-white border-b border-slate-200">
                            <?php if (is_array($portalKnowledgeSelectedPage)): ?>
                                <p class="text-xs uppercase tracking-wide text-slate-500"><?php echo s((string) ($portalKnowledgeSelectedPage['book_title'] ?? '')); ?> · <?php echo s((string) ($portalKnowledgeSelectedPage['article_title'] ?? '')); ?></p>
                                <h3 class="mt-1 text-2xl font-bold text-slate-900"><?php echo s((string) ($portalKnowledgeSelectedPage['title'] ?? 'Página')); ?></h3>
                                <?php if ((string) ($portalKnowledgeSelectedPage['summary'] ?? '') !== ''): ?>
                                    <p class="mt-2 text-sm text-slate-500"><?php echo s((string) ($portalKnowledgeSelectedPage['summary'] ?? '')); ?></p>
                                <?php endif; ?>
                                <?php if (!empty($portalKnowledgeSelectedPageTags)): ?>
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <?php foreach ($portalKnowledgeSelectedPageTags as $knowledgeTag): ?>
                                            <span class="inline-flex items-center rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-600"><?php echo s((string) ($knowledgeTag['name'] ?? 'Tag')); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <h3 class="text-lg font-semibold text-slate-900">Selecciona una página</h3>
                                <p class="text-sm text-slate-500 mt-1">Aquí verás el detalle del conocimiento compartido.</p>
                            <?php endif; ?>
                        </div>

                        <div class="grid grid-cols-1 <?php echo $portalKnowledgeSelectedPage ? 'lg:grid-cols-[280px_minmax(0,1fr)]' : ''; ?>">
                            <?php if ($portalKnowledgeSelectedPage): ?>
                                <aside class="border-r border-slate-200 bg-white">
                                    <div class="px-3 py-2 border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">Páginas</div>
                                    <div class="max-h-[640px] overflow-y-auto divide-y divide-slate-200">
                                        <?php foreach ($portalKnowledgePages as $knowledgePage): ?>
                                            <?php
                                            $knowledgePageItemId = (int) ($knowledgePage['id'] ?? 0);
                                            $knowledgePageUrl = app_path('portal.php?view_section=knowledge&knowledge_book_id=' . urlencode((string) $portalKnowledgeBookId) . '&knowledge_article_id=' . urlencode((string) $portalKnowledgeArticleId) . '&knowledge_page_id=' . urlencode((string) $knowledgePageItemId));
                                            if ($portalKnowledgeSearch !== '') {
                                                $knowledgePageUrl .= '&knowledge_search=' . urlencode($portalKnowledgeSearch);
                                            }
                                            if ($portalKnowledgeTag !== '') {
                                                $knowledgePageUrl .= '&knowledge_tag=' . urlencode($portalKnowledgeTag);
                                            }
                                            if ($isRepresentativePortal) {
                                                $knowledgePageUrl .= '&company_id=' . urlencode((string) $portalClientId);
                                            }
                                            ?>
                                            <a href="<?php echo s($knowledgePageUrl); ?>" class="block px-3 py-3 hover:bg-slate-50 <?php echo $knowledgePageItemId === $portalKnowledgePageId ? 'bg-orange-50' : ''; ?>">
                                                <p class="font-semibold text-sm text-slate-900"><?php echo s((string) ($knowledgePage['title'] ?? 'Página')); ?></p>
                                                <?php if ((string) ($knowledgePage['summary'] ?? '') !== ''): ?>
                                                    <p class="mt-1 text-xs text-slate-500 line-clamp-2"><?php echo s((string) ($knowledgePage['summary'] ?? '')); ?></p>
                                                <?php endif; ?>
                                                <p class="mt-2 text-[11px] text-slate-400"><?php echo (int) ($knowledgePage['steps_count'] ?? 0); ?> pasos</p>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </aside>

                                <div class="p-5 space-y-5">
                                    <?php if (!empty($portalKnowledgeSelectedPageSteps)): ?>
                                        <section class="space-y-3">
                                            <div class="flex items-center justify-between gap-3">
                                                <h4 class="text-sm font-semibold uppercase tracking-wide text-slate-700">Pasos</h4>
                                                <span class="text-xs text-slate-400"><?php echo (int) count($portalKnowledgeSelectedPageSteps); ?> bloques</span>
                                            </div>
                                            <ol class="space-y-3">
                                                <?php foreach ($portalKnowledgeSelectedPageSteps as $stepIndex => $knowledgeStep): ?>
                                                    <li class="rounded-xl border border-slate-200 bg-white p-4">
                                                        <div class="flex items-start gap-3">
                                                            <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-orange-100 text-xs font-semibold text-orange-700"><?php echo $stepIndex + 1; ?></span>
                                                            <div>
                                                                <p class="font-semibold text-sm text-slate-900"><?php echo s((string) ($knowledgeStep['title'] ?? 'Paso')); ?></p>
                                                                <?php if ((string) ($knowledgeStep['body'] ?? '') !== ''): ?>
                                                                    <p class="mt-1 text-sm text-slate-600"><?php echo nl2br(s((string) ($knowledgeStep['body'] ?? ''))); ?></p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ol>
                                        </section>
                                    <?php endif; ?>

                                    <section class="prose prose-slate max-w-none">
                                        <?php echo (string) ($portalKnowledgeSelectedPage['content_html'] ?? ''); ?>
                                    </section>

                                    <?php if (!empty($portalKnowledgeSelectedPageAttachments)): ?>
                                        <section class="space-y-3">
                                            <h4 class="text-sm font-semibold uppercase tracking-wide text-slate-700">Adjuntos</h4>
                                            <div class="flex flex-wrap gap-2">
                                                <?php foreach ($portalKnowledgeSelectedPageAttachments as $attachment): ?>
                                                    <?php
                                                    $attachmentUrl = app_path('portal.php?view_section=knowledge&knowledge_book_id=' . urlencode((string) $portalKnowledgeBookId) . '&knowledge_article_id=' . urlencode((string) $portalKnowledgeArticleId) . '&knowledge_page_id=' . urlencode((string) $portalKnowledgePageId) . '&knowledge_download_attachment_id=' . urlencode((string) ((int) ($attachment['id'] ?? 0))));
                                                    if ($portalKnowledgeSearch !== '') {
                                                        $attachmentUrl .= '&knowledge_search=' . urlencode($portalKnowledgeSearch);
                                                    }
                                                    if ($portalKnowledgeTag !== '') {
                                                        $attachmentUrl .= '&knowledge_tag=' . urlencode($portalKnowledgeTag);
                                                    }
                                                    if ($isRepresentativePortal) {
                                                        $attachmentUrl .= '&company_id=' . urlencode((string) $portalClientId);
                                                    }
                                                    ?>
                                                    <a href="<?php echo s($attachmentUrl); ?>" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                                        <?php echo s((string) ($attachment['original_name'] ?? 'Adjunto')); ?>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                        </section>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="p-6">
                                    <p class="text-sm text-slate-500">No hay páginas publicadas con los filtros actuales.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($portalView === 'chat'): ?>
            <section class="bg-white border border-slate-200 rounded-lg p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-xl font-bold text-slate-900">Chat compartido</h2>
                    <span class="text-xs uppercase tracking-wide text-slate-500"><?php echo (int) $portalChatCounters['all']; ?> topics</span>
                </div>

                <div class="flex flex-wrap gap-2">
                    <?php
                    $chatFilters = [
                        'all' => 'Todos',
                        'open' => 'Abiertos',
                        'resolved' => 'Resueltos',
                        'archived' => 'Archivados',
                    ];
                    foreach ($chatFilters as $filterKey => $filterLabel):
                        $chatFilterUrl = app_path('portal.php?view_section=chat&chat_status=' . urlencode($filterKey));
                        if ($activeTab !== '') {
                            $chatFilterUrl .= '&tab=' . urlencode($activeTab);
                        }
                        if ($activeChatTopicId > 0) {
                            $chatFilterUrl .= '&chat_topic_id=' . urlencode((string) $activeChatTopicId);
                        }
                        if ($isRepresentativePortal) {
                            $chatFilterUrl .= '&company_id=' . urlencode((string) $portalClientId);
                        }
                        $isActiveFilter = $portalChatStatusFilter === $filterKey;
                        $count = (int) ($portalChatCounters[$filterKey] ?? 0);
                    ?>
                        <a href="<?php echo s($chatFilterUrl); ?>" class="inline-flex items-center gap-2 px-3 py-1.5 rounded border text-xs <?php echo $isActiveFilter ? 'bg-orange-50 text-orange-700 border-orange-300' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'; ?>">
                            <span><?php echo s($filterLabel); ?></span>
                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700"><?php echo $count; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if (is_array($portalChatActionResult) && ($portalChatActionResult['ok'] ?? false) === true): ?>
                    <div class="rounded border border-emerald-200 bg-emerald-50 text-emerald-700 px-3 py-2 text-sm"><?php echo s((string) ($portalChatActionResult['message'] ?? 'Operación completada.')); ?></div>
                <?php elseif (is_array($portalChatActionResult) && ($portalChatActionResult['error'] ?? '') !== ''): ?>
                    <div class="rounded border border-red-200 bg-red-50 text-red-700 px-3 py-2 text-sm"><?php echo s((string) ($portalChatActionResult['error'] ?? 'No se pudo completar la operación.')); ?></div>
                <?php endif; ?>

                <div class="grid grid-cols-1 lg:grid-cols-[320px_minmax(0,1fr)] gap-4">
                    <div class="rounded border border-slate-200 overflow-hidden">
                        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">Topics compartidos</div>
                        <div class="max-h-[720px] overflow-y-auto divide-y divide-slate-200">
                            <?php if (empty($portalChatTopics)): ?>
                                <p class="px-3 py-6 text-sm text-slate-500">No hay topics compartidos para este cliente.</p>
                            <?php else: ?>
                                <?php foreach ($portalChatTopics as $chatTopicItem): ?>
                                    <?php
                                    $chatTopicItemId = (int) ($chatTopicItem['id'] ?? 0);
                                    $chatTopicUrl = app_path('portal.php?view_section=chat&chat_topic_id=' . urlencode((string) $chatTopicItemId));
                                    if ($portalChatStatusFilter !== 'all') {
                                        $chatTopicUrl .= '&chat_status=' . urlencode($portalChatStatusFilter);
                                    }
                                    if ($activeTab !== '') {
                                        $chatTopicUrl .= '&tab=' . urlencode($activeTab);
                                    }
                                    if ($isRepresentativePortal) {
                                        $chatTopicUrl .= '&company_id=' . urlencode((string) $portalClientId);
                                    }
                                    $topicStatus = strtolower(trim((string) ($chatTopicItem['status'] ?? 'open')));
                                    $topicStatusLabel = match ($topicStatus) {
                                        'resolved' => 'Resuelto',
                                        'archived' => 'Archivado',
                                        default => 'Abierto',
                                    };
                                    ?>
                                    <a href="<?php echo s($chatTopicUrl); ?>" class="block px-3 py-3 hover:bg-slate-50 <?php echo $chatTopicItemId === $activeChatTopicId ? 'bg-orange-50' : ''; ?>">
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="font-semibold text-sm text-slate-900"><?php echo s((string) ($chatTopicItem['title'] ?? 'Topic')); ?></p>
                                            <span class="text-[11px] uppercase tracking-wide <?php echo $topicStatus === 'archived' ? 'text-slate-500' : ($topicStatus === 'resolved' ? 'text-indigo-600' : 'text-emerald-600'); ?>">
                                                <?php echo s($topicStatusLabel); ?>
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs text-slate-500"><?php echo s((string) ($chatTopicItem['channel_name'] ?? 'Canal')); ?> · <?php echo (int) ($chatTopicItem['message_count'] ?? 0); ?> mensajes</p>
                                        <?php if ((string) ($chatTopicItem['last_message_preview'] ?? '') !== ''): ?>
                                            <p class="mt-2 text-sm text-slate-600 line-clamp-2"><?php echo s((string) $chatTopicItem['last_message_preview']); ?></p>
                                        <?php endif; ?>
                                        <?php if ((string) ($chatTopicItem['last_message_at'] ?? '') !== ''): ?>
                                            <p class="mt-2 text-[11px] text-slate-400"><?php echo s((string) $chatTopicItem['last_message_at']); ?></p>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="rounded border border-slate-200 overflow-hidden">
                        <div class="px-4 py-3 bg-slate-50 border-b border-slate-200">
                            <?php if (is_array($portalChatTopicPayload) && ($portalChatTopicPayload['ok'] ?? false) === true): ?>
                                <p class="text-xs uppercase tracking-wide text-slate-500"><?php echo s((string) (($portalChatTopicPayload['channel']['name'] ?? 'Canal'))); ?></p>
                                <div class="mt-1 flex items-center justify-between gap-3">
                                    <div>
                                        <h3 class="text-lg font-semibold text-slate-900"><?php echo s((string) ($portalChatTopicPayload['topic']['title'] ?? 'Topic')); ?></h3>
                                        <p class="text-sm text-slate-500">Compartido con <?php echo s((string) ($portalChatTopicPayload['topic']['shared_client_name'] ?? $portalClientName)); ?></p>
                                    </div>
                                    <span class="px-2.5 py-1 rounded-full text-xs uppercase tracking-wide <?php echo (string) ($portalChatTopicPayload['topic']['status'] ?? 'open') === 'resolved' ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : ((string) ($portalChatTopicPayload['topic']['status'] ?? 'open') === 'archived' ? 'bg-slate-100 text-slate-600 border border-slate-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'); ?>">
                                        <?php echo s((string) ($portalChatTopicPayload['topic']['status'] ?? 'open')); ?>
                                    </span>
                                </div>
                                <?php if (!empty($portalChatHashtags)): ?>
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <?php foreach ($portalChatHashtags as $tag): ?>
                                            <span class="inline-flex items-center rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-600">
                                                #<?php echo s((string) ($tag['label'] ?? 'tag')); ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <h3 class="text-lg font-semibold text-slate-900">Selecciona un topic</h3>
                                <p class="text-sm text-slate-500 mt-1">Aquí verás la conversación compartida con el equipo.</p>
                            <?php endif; ?>
                        </div>

                        <div id="portal-chat-thread" class="max-h-[560px] overflow-y-auto bg-slate-50/70 p-4 space-y-3">
                            <?php if (empty($portalChatTopicMessages)): ?>
                                <p class="text-sm text-slate-500">No hay mensajes en este topic todavía.</p>
                            <?php else: ?>
                                <?php foreach ($portalChatTopicMessages as $chatMessage): ?>
                                    <?php
                                    $chatActor = is_array($chatMessage['actor'] ?? null) ? $chatMessage['actor'] : [];
                                    $chatActorType = (string) ($chatActor['type'] ?? 'user');
                                    $isClientMessage = $chatActorType === 'client';
                                    ?>
                                    <article class="rounded-2xl border px-4 py-3 <?php echo $isClientMessage ? 'border-orange-200 bg-orange-50/80' : 'border-slate-200 bg-white'; ?>">
                                        <div class="flex items-start gap-3">
                                            <img src="<?php echo s((string) ($chatActor['avatar_url'] ?? '')); ?>" alt="" class="w-10 h-10 rounded-xl border border-slate-200 bg-white object-cover shrink-0">
                                            <div class="min-w-0 flex-1">
                                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                    <p class="font-semibold text-sm text-slate-900"><?php echo s((string) ($chatActor['name'] ?? 'Usuario')); ?></p>
                                                    <span class="text-xs text-slate-500"><?php echo s((string) ($chatActor['role_label'] ?? '')); ?></span>
                                                    <span class="text-xs text-slate-400"><?php echo s((string) ($chatMessage['created_at'] ?? '')); ?></span>
                                                </div>
                                                <div class="mt-2 corechat-message__body prose prose-sm max-w-none">
                                                    <?php echo (string) ($chatMessage['body_html'] ?? ''); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <?php if (is_array($portalChatTopicPayload) && ($portalChatTopicPayload['ok'] ?? false) === true && (string) ($portalChatTopicPayload['topic']['status'] ?? 'open') !== 'archived'): ?>
                            <form method="post" class="p-4 border-t border-slate-200 space-y-3 bg-white">
                                <input type="hidden" name="portal_chat_action" value="reply">
                                <input type="hidden" name="chat_topic_id" value="<?php echo $activeChatTopicId; ?>">
                                <textarea name="message" rows="4" required placeholder="Escribe tu respuesta para el equipo..." class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-hidden focus:border-orange-500 resize-y"></textarea>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-xs text-slate-500">Admite texto y hashtags como <span class="font-medium text-slate-700">#seguimiento</span>.</p>
                                    <button type="submit" class="px-4 py-2 bg-slate-900 text-white rounded-lg hover:bg-slate-800 text-sm">Enviar mensaje</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($portalView === 'privacidad'): ?>
            <section class="bg-white border border-slate-200 rounded-lg p-5 space-y-4">
                <div class="rounded border border-slate-200 bg-slate-50 p-4 space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-base font-semibold text-slate-900">Privacidad y eliminación de datos</h2>
                    </div>
                    <?php if (is_array($dataErasureActionResult) && ($dataErasureActionResult['ok'] ?? false) === true): ?>
                        <div class="rounded border border-emerald-200 bg-emerald-50 text-emerald-700 px-3 py-2 text-sm"><?php echo s((string) ($dataErasureActionResult['message'] ?? 'Solicitud enviada.')); ?></div>
                    <?php elseif (is_array($dataErasureActionResult) && ($dataErasureActionResult['error'] ?? '') !== ''): ?>
                        <div class="rounded border border-red-200 bg-red-50 text-red-700 px-3 py-2 text-sm"><?php echo s((string) ($dataErasureActionResult['error'] ?? 'No se pudo enviar la solicitud.')); ?></div>
                    <?php endif; ?>
                    <p class="text-sm text-slate-600">Puedes solicitar la eliminación de tus datos desde aquí. La solicitud será validada y procesada por administración.</p>
                    <form method="post" class="space-y-3">
                        <input type="hidden" name="request_action" value="erasure_request">
                        <textarea name="reason" rows="2" maxlength="2000" placeholder="Motivo o detalle adicional (opcional)" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500 resize-y"></textarea>
                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700 text-sm">Solicitar eliminación de datos</button>
                        </div>
                    </form>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($portalView === 'soporte'): ?>
            <section class="bg-white border border-slate-200 rounded-lg p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-xl font-bold text-slate-900">Soporte · Tickets</h2>
                    <span class="text-xs uppercase tracking-wide text-slate-500"><?php echo (int) $portalTicketCounters['all']; ?> tickets</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <?php
                    $ticketFilters = [
                        'all' => 'Todos',
                        'open' => 'Abiertos',
                        'answered_staff' => 'Respondidos staff',
                        'answered_customer' => 'Pendientes staff',
                        'closed' => 'Cerrados',
                    ];
                    foreach ($ticketFilters as $filterKey => $filterLabel):
                        $filterUrl = app_path('portal.php?view_section=soporte&ticket_status=' . urlencode($filterKey));
                        if ($activeTab !== '') {
                            $filterUrl .= '&tab=' . urlencode($activeTab);
                        }
                        if ($activeTicketId > 0) {
                            $filterUrl .= '&ticket_id=' . urlencode((string) $activeTicketId);
                        }
                        if ($isRepresentativePortal) {
                            $filterUrl .= '&company_id=' . urlencode((string) $portalClientId);
                        }
                        $isActiveFilter = $portalTicketStatusFilter === $filterKey;
                        $count = (int) ($portalTicketCounters[$filterKey] ?? 0);
                    ?>
                        <a href="<?php echo s($filterUrl); ?>" class="inline-flex items-center gap-2 px-3 py-1.5 rounded border text-xs <?php echo $isActiveFilter ? 'bg-orange-50 text-orange-700 border-orange-300' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'; ?>">
                            <span><?php echo s($filterLabel); ?></span>
                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700"><?php echo $count; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if (is_array($ticketActionResult) && ($ticketActionResult['ok'] ?? false) === true): ?>
                    <div class="rounded border border-emerald-200 bg-emerald-50 text-emerald-700 px-3 py-2 text-sm"><?php echo s((string) ($ticketActionResult['message'] ?? 'Operación completada.')); ?></div>
                <?php elseif (is_array($ticketActionResult) && ($ticketActionResult['error'] ?? '') !== ''): ?>
                    <div class="rounded border border-red-200 bg-red-50 text-red-700 px-3 py-2 text-sm"><?php echo s((string) ($ticketActionResult['error'] ?? 'No se pudo completar la operación.')); ?></div>
                <?php endif; ?>

                <div class="flex justify-end">
                    <button type="button" id="portal-ticket-open-modal" class="px-4 py-2 bg-orange-500 text-white rounded hover:bg-orange-600 text-sm">Nuevo ticket</button>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div class="rounded border border-slate-200 overflow-hidden">
                        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">Tus tickets</div>
                        <div class="max-h-[320px] overflow-y-auto divide-y divide-slate-200">
                            <?php if (empty($portalTickets)): ?>
                                <p class="px-3 py-6 text-sm text-slate-500">Aún no tienes tickets.</p>
                            <?php else: ?>
                                <?php foreach ($portalTickets as $ticketItem): ?>
                                    <?php
                                    $ticketItemId = (int) ($ticketItem['id'] ?? 0);
                                    $status = (string) ($ticketItem['status'] ?? 'open');
                                    $ticketItemTags = $portalTicketTagMap[$ticketItemId] ?? [];
                                    $statusLabel = match ($status) {
                                        'answered_staff' => 'Respondido por soporte',
                                        'answered_customer' => 'Pendiente de soporte',
                                        'closed' => 'Cerrado',
                                        default => 'Abierto',
                                    };
                                    $ticketUrl = app_path('portal.php?ticket_id=' . urlencode((string) $ticketItemId));
                                    if ($activeTab !== '') {
                                        $ticketUrl .= '&tab=' . urlencode($activeTab);
                                    }
                                    if ($isRepresentativePortal) {
                                        $ticketUrl .= '&company_id=' . urlencode((string) $portalClientId);
                                    }
                                    ?>
                                    <a href="<?php echo s($ticketUrl); ?>" class="block px-3 py-3 hover:bg-slate-50 <?php echo $ticketItemId === $activeTicketId ? 'bg-orange-50' : ''; ?>">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="font-semibold text-sm text-slate-900">#<?php echo $ticketItemId; ?> · <?php echo s((string) ($ticketItem['subject'] ?? 'Ticket')); ?></p>
                                            <span class="text-[11px] uppercase tracking-wide <?php echo $status === 'closed' ? 'text-slate-500' : ($status === 'answered_staff' ? 'text-indigo-600' : ($status === 'answered_customer' ? 'text-amber-600' : 'text-emerald-600')); ?>">
                                                <?php echo s($statusLabel); ?>
                                            </span>
                                        </div>
                                        <?php if (!empty($ticketItemTags)): ?>
                                            <div class="mt-1 flex flex-wrap gap-1">
                                                <?php foreach ($ticketItemTags as $tag): ?>
                                                    <?php $chipColor = (string) ($tag['color'] ?? '#3B82F6'); ?>
                                                    <span class="inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-medium" style="border-color: <?php echo s($chipColor); ?>66; color: <?php echo s($chipColor); ?>; background-color: <?php echo s($chipColor); ?>11;">
                                                        <?php echo s((string) ($tag['name'] ?? 'Etiqueta')); ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <p class="text-xs text-slate-500 mt-1"><?php echo s((string) ($ticketItem['updated_at'] ?? $ticketItem['created_at'] ?? '')); ?></p>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="rounded border border-slate-200 overflow-hidden">
                        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">Seguimiento</div>
                        <div class="p-3 space-y-3 max-h-[320px] overflow-y-auto">
                            <?php if ($activeTicketId > 0 && !empty($portalTicketTagMap[$activeTicketId])): ?>
                                <div class="flex flex-wrap gap-1">
                                    <?php foreach ($portalTicketTagMap[$activeTicketId] as $tag): ?>
                                        <?php $chipColor = (string) ($tag['color'] ?? '#3B82F6'); ?>
                                        <span class="inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-medium" style="border-color: <?php echo s($chipColor); ?>66; color: <?php echo s($chipColor); ?>; background-color: <?php echo s($chipColor); ?>11;">
                                            <?php echo s((string) ($tag['name'] ?? 'Etiqueta')); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (empty($portalTicketMessages)): ?>
                                <p class="text-sm text-slate-500">Selecciona un ticket para ver el hilo.</p>
                            <?php else: ?>
                                <?php foreach ($portalTicketMessages as $msg): ?>
                                    <?php $isStaff = (int) ($msg['is_staff_reply'] ?? 0) === 1; ?>
                                    <div class="rounded border px-3 py-2 <?php echo $isStaff ? 'border-indigo-200 bg-indigo-50' : 'border-slate-200 bg-slate-50'; ?>">
                                        <p class="text-xs uppercase tracking-wide <?php echo $isStaff ? 'text-indigo-600' : 'text-slate-500'; ?>">
                                            <?php echo $isStaff ? 'Soporte' : 'Cliente'; ?> · <?php echo s((string) ($msg['created_at'] ?? '')); ?>
                                        </p>
                                        <div class="text-sm text-slate-800 break-words [overflow-wrap:anywhere] leading-relaxed mt-1"><?php echo tickets_render_message_html((string) ($msg['message'] ?? '')); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <?php
                        $canReply = false;
                        foreach ($portalTicketsAll as $ticketItem) {
                            if ((int) ($ticketItem['id'] ?? 0) === $activeTicketId && (string) ($ticketItem['status'] ?? '') !== 'closed') {
                                $canReply = true;
                                break;
                            }
                        }
                        ?>
                        <?php if ($activeTicketId > 0 && $canReply): ?>
                            <form method="post" id="portal-ticket-reply-form" class="p-3 border-t border-slate-200 space-y-2">
                                <input type="hidden" name="ticket_action" value="reply">
                                <input type="hidden" name="ticket_id" value="<?php echo $activeTicketId; ?>">
                                <div class="rounded-md border border-slate-300 bg-slate-50 p-2">
                                    <div id="portal-ticket-reply-editor" class="min-h-[140px]"></div>
                                </div>
                                <input type="hidden" name="message" id="portal-ticket-reply-message" required>
                                <input type="hidden" name="message_json" id="portal-ticket-reply-message-json">
                                <div class="flex justify-end">
                                    <button type="submit" class="px-4 py-2 bg-slate-900 text-white rounded hover:bg-slate-800 text-sm">Enviar respuesta</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="portal-ticket-modal" class="hidden fixed inset-0 z-[80] p-2 sm:p-4">
                    <div id="portal-ticket-modal-backdrop" class="absolute inset-0 bg-black/45 backdrop-blur-xs"></div>
                    <div class="relative z-10 mx-auto flex h-[92vh] w-full max-w-6xl flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-semibold text-slate-900 px-5 pt-5">Nuevo ticket</h3>
                            <button type="button" id="portal-ticket-close-modal" class="mt-5 mr-5 px-2 py-1 border border-slate-200 rounded text-sm text-slate-600">Cerrar</button>
                        </div>
                        <form method="post" id="portal-ticket-create-form" class="space-y-3 overflow-y-auto px-5 pb-5">
                            <input type="hidden" name="ticket_action" value="create">
                            <input type="text" name="subject" placeholder="Asunto del ticket" required class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                            <input type="text" id="portal-ticket-tagify" placeholder="Etiquetas (opcional)" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                            <input type="hidden" name="tag_names" id="portal-ticket-tag-names">
                            <select name="priority" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                                <option value="normal">Prioridad normal</option>
                                <option value="high">Prioridad alta</option>
                                <option value="urgent">Urgente</option>
                                <option value="low">Baja</option>
                            </select>
                            <div class="rounded-md border border-slate-300 bg-slate-50 p-2">
                                <div id="portal-ticket-create-editor" class="min-h-[280px]"></div>
                            </div>
                            <input type="hidden" name="message" id="portal-ticket-create-message" required>
                            <input type="hidden" name="message_json" id="portal-ticket-create-message-json">
                            <div class="flex justify-end">
                                <button type="submit" class="px-4 py-2 bg-orange-500 text-white rounded hover:bg-orange-600 text-sm">Abrir ticket</button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </div>
    <script src="<?php echo s(app_asset_url('assets/vendor/tagify/tagify.min.js')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/editorjs.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/paragraph.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/header.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/list.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/checklist.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/quote.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/marker.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/underline.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/vendor/editorjs/inline-code.umd.js?v=1')); ?>"></script>
    <script src="<?php echo s(app_asset_url('assets/js/core-rich-editor.js?v=1')); ?>"></script>
    <script>
    (() => {
        const openBtn = document.getElementById('portal-ticket-open-modal');
        const modal = document.getElementById('portal-ticket-modal');
        const closeBtn = document.getElementById('portal-ticket-close-modal');
        const backdrop = document.getElementById('portal-ticket-modal-backdrop');
        const createForm = document.getElementById('portal-ticket-create-form');
        const replyForm = document.getElementById('portal-ticket-reply-form');
        const tagifyInput = document.getElementById('portal-ticket-tagify');
        const tagNamesHidden = document.getElementById('portal-ticket-tag-names');
        let createEditor = null;
        let replyEditor = null;
        let portalTagify = null;
        let createSubmitting = false;
        let replySubmitting = false;

        if (tagifyInput && tagNamesHidden && typeof window.Tagify === 'function') {
            const whitelist = <?php echo json_encode(array_values(array_map(static function (array $tag): string {
                return (string) ($tag['name'] ?? '');
            }, $portalTicketTags)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            portalTagify = new window.Tagify(tagifyInput, {
                trim: true,
                duplicates: false,
                enforceWhitelist: false,
                whitelist: whitelist,
                maxTags: 20,
                dropdown: {
                    enabled: 0,
                    closeOnSelect: false,
                    maxItems: 20,
                    fuzzySearch: true
                }
            });
            const syncTagNames = () => {
                if (!portalTagify) return;
                tagNamesHidden.value = portalTagify.value.map((item) => String(item.value || '').trim()).filter(Boolean).join(',');
            };
            portalTagify.on('add', syncTagNames);
            portalTagify.on('remove', syncTagNames);
            portalTagify.on('input', syncTagNames);
            syncTagNames();
        }

        const bindEditorToForm = (formEl, holderId, messageId, jsonId, assignEditor) => {
            if (!formEl || !window.CoreRichEditor) return;
            const holder = document.getElementById(holderId);
            const messageInput = document.getElementById(messageId);
            const jsonInput = document.getElementById(jsonId);
            if (!holder || !messageInput || !jsonInput) return;

            const sync = async (editor) => {
                if (!editor) return;
                await window.CoreRichEditor.syncHidden(editor, messageInput, jsonInput);
            };

            window.CoreRichEditor.createEditor({
                holder,
                initialHtml: '',
                initialJson: '',
                autofocus: false,
                onChange: function () { sync(assignEditor()).catch(function(){}); }
            }).then((editorInstance) => {
                assignEditor(editorInstance);
                sync(editorInstance).catch(function(){});
            }).catch(() => {
                holder.innerHTML = '';
                const fallback = document.createElement('textarea');
                fallback.name = 'message';
                fallback.required = true;
                fallback.rows = holderId.includes('reply') ? 3 : 8;
                fallback.placeholder = holderId.includes('reply') ? 'Responder al ticket...' : 'Describe tu solicitud...';
                fallback.className = 'w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500 resize-y';
                holder.appendChild(fallback);
                messageInput.remove();
                jsonInput.remove();
            });
        };

        bindEditorToForm(createForm, 'portal-ticket-create-editor', 'portal-ticket-create-message', 'portal-ticket-create-message-json', (value) => {
            if (typeof value !== 'undefined') createEditor = value;
            return createEditor;
        });
        bindEditorToForm(replyForm, 'portal-ticket-reply-editor', 'portal-ticket-reply-message', 'portal-ticket-reply-message-json', (value) => {
            if (typeof value !== 'undefined') replyEditor = value;
            return replyEditor;
        });

        const interceptSubmit = (formEl, getEditor, getSubmitting, setSubmitting) => {
            if (!formEl) return;
            formEl.addEventListener('submit', (ev) => {
                if (getSubmitting()) return;
                if (formEl === createForm && portalTagify && tagNamesHidden) {
                    tagNamesHidden.value = portalTagify.value.map((item) => String(item.value || '').trim()).filter(Boolean).join(',');
                }
                const editor = getEditor();
                if (!editor || !window.CoreRichEditor) return;
                ev.preventDefault();
                window.CoreRichEditor.syncHidden(
                    editor,
                    formEl.querySelector('input[name="message"]'),
                    formEl.querySelector('input[name="message_json"]')
                ).then(() => {
                    setSubmitting(true);
                    formEl.submit();
                }).catch(() => {
                    setSubmitting(true);
                    formEl.submit();
                });
            });
        };
        interceptSubmit(createForm, () => createEditor, () => createSubmitting, (v) => { createSubmitting = v; });
        interceptSubmit(replyForm, () => replyEditor, () => replySubmitting, (v) => { replySubmitting = v; });

        const open = () => {
            if (!modal) return;
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden', 'crm-overlay-active');
        };
        const close = () => {
            if (!modal) return;
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden', 'crm-overlay-active');
        };
        openBtn?.addEventListener('click', open);
        closeBtn?.addEventListener('click', close);
        backdrop?.addEventListener('click', close);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') close();
        });

        const params = new URLSearchParams(window.location.search);
        const currentSection = params.get('view_section') || 'resumen';
        const inSupport = currentSection === 'soporte';
        const hasTicket = /^\d+$/.test(String(params.get('ticket_id') || ''));
        if (inSupport && hasTicket) {
            window.setInterval(() => {
                const q = new URLSearchParams(window.location.search);
                q.set('_autorefresh', String(Date.now()));
                window.location.search = q.toString();
            }, 30000);
        }

        const inChat = currentSection === 'chat';
        const hasChatTopic = /^\d+$/.test(String(params.get('chat_topic_id') || ''));
        const chatThread = document.getElementById('portal-chat-thread');
        if (chatThread) {
            chatThread.scrollTop = chatThread.scrollHeight;
        }
        if (inChat && hasChatTopic) {
            window.setInterval(() => {
                const q = new URLSearchParams(window.location.search);
                q.set('_autorefresh', String(Date.now()));
                window.location.search = q.toString();
            }, 30000);
        }
    })();
    </script>
</body>
</html>
