<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/perfil.php - Perfil del usuario actual

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/Security/TwoFactorAuth.php';
require_once __DIR__ . '/../src/Security/SecurityPolicy.php';

use App\Themes\ThemeManager;
use App\Security\SecurityPolicy;
use App\Security\TwoFactorAuth;

$profile_action_ok = null;
$profile_action_error = null;
$profile_theme_changed = false;
$profile_twofa_setup_secret = '';
$profile_twofa_recovery_codes = [];
$profile_twofa_message = '';
if (isset($profile_action_result) && is_array($profile_action_result)) {
    $profile_action_ok = $profile_action_result['ok'] ?? false;
    $profile_action_error = $profile_action_result['error'] ?? null;
    $profile_theme_changed = !empty($profile_action_result['theme_changed']);
    $profile_twofa_setup_secret = (string) ($profile_action_result['setup_secret'] ?? '');
    $profile_twofa_recovery_codes = is_array($profile_action_result['recovery_codes'] ?? null) ? $profile_action_result['recovery_codes'] : [];
    $profile_twofa_message = (string) ($profile_action_result['message'] ?? '');
}

$current_user = auth_get_current_user($pdo);
$current_user_id = isset($current_user['id']) ? (int) $current_user['id'] : 0;

if ($current_user_id <= 0) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se pudo identificar la sesión actual.</p></div>';
    return;
}

$stmtUser = $pdo->prepare('
    SELECT u.id, u.name, u.email, u.document_id, u.address, u.avatar_style, u.avatar_seed, u.status, u.created_at,
           u.twofa_enabled, u.twofa_secret, u.twofa_confirmed_at, g.name AS group_name
    FROM users u
    LEFT JOIN groups g ON g.id = u.group_id
    WHERE u.id = :id
    LIMIT 1
');
$stmtUser->execute([':id' => $current_user_id]);
$profile_user = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];
$profile_forgenex_link = null;
try {
    $forgenexLinkStmt = $pdo->prepare("SELECT email_snapshot FROM auth_external_identities WHERE provider = 'forgenex' AND audience = 'staff' AND local_id = :id LIMIT 1");
    $forgenexLinkStmt->execute([':id' => $current_user_id]);
    $profile_forgenex_link = $forgenexLinkStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable) {
    // La vista sigue disponible durante un despliegue anterior a la migración.
}

$theme_manager = new ThemeManager(__DIR__ . '/../themes');
$themes = $theme_manager->getThemes();
$profile_theme_payloads = [];
foreach ($themes as $theme) {
    $theme_slug = (string) ($theme['slug'] ?? '');
    $tokens = is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [];
    $colors = is_array($tokens['colors'] ?? null) ? $tokens['colors'] : [];
    $typography = is_array($tokens['typography'] ?? null) ? $tokens['typography'] : [];
    $rounded = is_array($tokens['rounded'] ?? null) ? $tokens['rounded'] : [];
    $bodyFont = is_array($typography['body'] ?? null) ? (string) ($typography['body']['fontFamily'] ?? '') : '';
    $displayFont = is_array($typography['display'] ?? null) ? (string) ($typography['display']['fontFamily'] ?? '') : '';
    $labelFont = is_array($typography['label'] ?? null) ? (string) ($typography['label']['fontFamily'] ?? '') : '';

    if ($theme_slug === '') {
        continue;
    }

    $profile_theme_payloads[$theme_slug] = [
        'primary' => (string) ($colors['primary'] ?? ''),
        'secondary' => (string) ($colors['secondary'] ?? ''),
        'tertiary' => (string) ($colors['tertiary'] ?? ''),
        'neutral' => (string) ($colors['neutral'] ?? ''),
        'surface' => (string) ($colors['surface'] ?? ''),
        'fontBody' => $bodyFont,
        'fontDisplay' => $displayFont,
        'fontLabel' => $labelFont,
        'radiusSm' => (string) ($rounded['sm'] ?? ''),
        'radiusMd' => (string) ($rounded['md'] ?? ''),
        'radiusLg' => (string) ($rounded['lg'] ?? ''),
        'fontsHref' => $theme_manager->buildGoogleFontsHref($tokens),
    ];
}

$stmtTheme = $pdo->prepare('SELECT setting_key, setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :theme_key');
$stmtTheme->execute([
    ':user_id' => $current_user_id,
    ':theme_key' => 'theme_slug',
]);
$settings_rows = $stmtTheme->fetchAll(PDO::FETCH_KEY_PAIR);
$selected_theme_slug = (string) ($settings_rows['theme_slug'] ?? '');
$active_theme = $theme_manager->resolveTheme($selected_theme_slug);
$selected_theme_slug = (string) ($active_theme['slug'] ?? '');
$avatar_presets = user_avatar_presets();
$avatar_choice = user_avatar_catalog_choice(
    (string) ($profile_user['avatar_style'] ?? ''),
    (string) ($profile_user['avatar_seed'] ?? ''),
    (string) ($profile_user['email'] ?? $profile_user['name'] ?? 'user')
);
$selected_avatar_style = $avatar_choice['style'];
$selected_avatar_seed = $avatar_choice['seed'];
$profileSecurityPolicy = SecurityPolicy::load($pdo);
$profileTwofaForced = SecurityPolicy::isForceStaffTwofaOperational($profileSecurityPolicy);
$is_twofa_enabled = SecurityPolicy::hasConfirmedTwofa($profile_user);
$session_twofa_secret = (string) ($_SESSION['profile_2fa_setup_secret'] ?? '');
$session_twofa_user_id = (int) ($_SESSION['profile_2fa_setup_user_id'] ?? 0);
if ($profile_twofa_setup_secret === '' && $session_twofa_secret !== '' && $session_twofa_user_id === $current_user_id) {
    $profile_twofa_setup_secret = $session_twofa_secret;
}
$profile_twofa_uri = $profile_twofa_setup_secret !== ''
    ? TwoFactorAuth::buildOtpAuthUri((string) ($profile_user['email'] ?? ''), $profile_twofa_setup_secret, 'NEXGestion')
    : '';
$profile_twofa_qr_url = $profile_twofa_uri !== ''
    ? 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . rawurlencode($profile_twofa_uri)
    : '';
$profile_tasks = [];
$profile_task_summary = ['total' => 0, 'completadas' => 0, 'pendientes' => 0];
$profile_campaigns = [];
try {
    $task_summary_stmt = $pdo->prepare("
        SELECT
            COUNT(DISTINCT t.id) AS total,
            SUM(CASE WHEN LOWER(COALESCE(t.status, '')) IN ('completada', 'realizada') THEN 1 ELSE 0 END) AS completadas,
            SUM(CASE WHEN LOWER(COALESCE(t.status, '')) NOT IN ('completada', 'realizada') THEN 1 ELSE 0 END) AS pendientes
        FROM tasks t
        LEFT JOIN task_assignments ta ON ta.task_id = t.id
        WHERE t.created_by_user_id = :user_id OR ta.user_id = :user_id
    ");
    $task_summary_stmt->execute([':user_id' => $current_user_id]);
    $profile_task_summary = $task_summary_stmt->fetch(PDO::FETCH_ASSOC) ?: $profile_task_summary;

    $tasks_stmt = $pdo->prepare("
        SELECT DISTINCT t.id, t.title, t.status, t.priority, t.due_at, t.created_at
        FROM tasks t
        LEFT JOIN task_assignments ta ON ta.task_id = t.id
        WHERE t.created_by_user_id = :user_id OR ta.user_id = :user_id
        ORDER BY CASE WHEN t.due_at IS NULL THEN 1 ELSE 0 END ASC, t.due_at ASC, t.created_at DESC
        LIMIT 12
    ");
    $tasks_stmt->execute([':user_id' => $current_user_id]);
    $profile_tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $profile_tasks = [];
    $profile_task_summary = ['total' => 0, 'completadas' => 0, 'pendientes' => 0];
}
try {
    $campaign_stmt = $pdo->query("
        SELECT id, subject, status, scheduled_at, created_at
        FROM email_campaigns
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $profile_campaigns = $campaign_stmt ? $campaign_stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $profile_campaigns = [];
}

$profile_avatar_label = 'Avatar seleccionado';
foreach ($avatar_presets as $profile_avatar_preset) {
    if (($profile_avatar_preset['style'] ?? '') === $selected_avatar_style && ($profile_avatar_preset['seed'] ?? '') === $selected_avatar_seed) {
        $profile_avatar_label = (string) ($profile_avatar_preset['label'] ?? $profile_avatar_label);
        break;
    }
}
$profile_theme_name = $selected_theme_slug;
foreach ($themes as $profile_theme) {
    if (($profile_theme['slug'] ?? '') === $selected_theme_slug) {
        $profile_theme_name = (string) ($profile_theme['name'] ?? $selected_theme_slug);
        break;
    }
}
$renderCoreAction = static function (array $definition): string {
    $coreAction = $definition;
    ob_start();
    include __DIR__ . '/partials/core_action.php';
    return (string) ob_get_clean();
};
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($profile_action_ok === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Perfil actualizado correctamente.</p>
        </div>
    <?php elseif ($profile_action_error): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $profile_action_error); ?></p>
        </div>
    <?php endif; ?>

    <?php
    $moduleHeroTitle = 'Mi perfil';
    $moduleHeroKey = 'default';
    $moduleHeroDescription = 'Gestiona identidad, seguridad y preferencias visuales dentro del workspace administrativo.';
    $moduleHeroActionsHtml = '';
    $moduleHeroOnCanvas = true;
    include __DIR__ . '/partials/module_hero.php';

    ob_start();
    ?>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
        <img src="<?php echo s(user_avatar_url($selected_avatar_style, $selected_avatar_seed, 96)); ?>" alt="Avatar de <?php echo s((string) ($profile_user['name'] ?? 'Usuario')); ?>" class="h-20 w-20 rounded-2xl border border-secondary/15 bg-neutral object-cover">
        <div class="min-w-0">
            <p class="text-xl font-display font-bold text-primary"><?php echo s((string) ($profile_user['name'] ?? '')); ?></p>
            <p class="mt-1 text-sm text-secondary"><?php echo s((string) ($profile_user['email'] ?? '')); ?></p>
            <p class="mt-2 label-mono text-[10px] uppercase text-secondary">Grupo actual · <?php echo s((string) ($profile_user['group_name'] ?? 'Sin grupo')); ?></p>
        </div>
    </div>
    <?php
    $coreDetailSectionContentHtml = (string) ob_get_clean();
    $coreDetailSectionId = 'profile-identity-summary';
    $coreDetailSectionEyebrow = 'Cuenta personal';
    $coreDetailSectionTitle = 'Identidad';
    $coreDetailSectionDescription = 'Datos con los que identificamos tu cuenta dentro del workspace.';
    $coreDetailSectionActionsHtml = $renderCoreAction([
        'label' => 'Editar perfil',
        'icon' => 'pencil',
        'variant' => 'secondary',
        'attributes' => ['onclick' => "window.CorePines.openModal('profile-personal-modal', { initialFocus: '#profile-personal-close' })"],
    ]);
    $coreDetailSectionFooterHtml = '';
    include __DIR__ . '/partials/core_detail_section.php';

    $coreFieldGridItems = [
        ['label' => 'Nombre', 'value' => (string) ($profile_user['name'] ?? '')],
        ['label' => 'Correo', 'value' => (string) ($profile_user['email'] ?? '')],
        ['label' => 'DNI / NIE', 'value' => (string) ($profile_user['document_id'] ?? '')],
        ['label' => 'Dirección', 'value' => (string) ($profile_user['address'] ?? ''), 'span' => 'full'],
    ];
    ob_start();
    include __DIR__ . '/partials/core_field_grid.php';
    $coreDetailSectionContentHtml = (string) ob_get_clean();
    $coreDetailSectionId = 'profile-personal-data';
    $coreDetailSectionEyebrow = 'Información personal';
    $coreDetailSectionTitle = 'Datos de contacto';
    $coreDetailSectionDescription = 'Información utilizada por el equipo para reconocerte y contactar contigo.';
    $coreDetailSectionActionsHtml = $renderCoreAction([
        'label' => 'Editar',
        'icon' => 'pencil',
        'variant' => 'secondary',
        'attributes' => ['onclick' => "window.CorePines.openModal('profile-personal-modal', { initialFocus: '#profile-personal-close' })"],
    ]);
    include __DIR__ . '/partials/core_detail_section.php';

    $coreFieldGridItems = [
        ['label' => 'Avatar', 'value' => $profile_avatar_label],
        ['label' => 'Tema personal', 'value' => $profile_theme_name],
    ];
    ob_start();
    include __DIR__ . '/partials/core_field_grid.php';
    $coreDetailSectionContentHtml = (string) ob_get_clean();
    $coreDetailSectionId = 'profile-appearance';
    $coreDetailSectionEyebrow = 'Preferencias';
    $coreDetailSectionTitle = 'Apariencia';
    $coreDetailSectionDescription = 'Personaliza cómo se presenta tu espacio de trabajo.';
    $coreDetailSectionActionsHtml = $renderCoreAction([
        'label' => 'Personalizar',
        'icon' => 'palette',
        'variant' => 'secondary',
        'attributes' => ['onclick' => "window.CorePines.openModal('profile-appearance-modal', { initialFocus: '#profile-appearance-close' })"],
    ]);
    include __DIR__ . '/partials/core_detail_section.php';

    ob_start();
    $coreSettingRowTitle = 'Cuenta ForgeNEX';
    $coreSettingRowDescription = $profile_forgenex_link ? 'Cuenta vinculada: ' . (string) ($profile_forgenex_link['email_snapshot'] ?? '') . '.' : 'La cuenta se vincula al iniciar sesión con ForgeNEX si tu correo verificado corresponde a un administrador.';
    $coreSettingRowStatus = $profile_forgenex_link ? 'Vinculada' : 'No vinculada';
    $coreSettingRowTone = $profile_forgenex_link ? 'success' : 'neutral';
    $coreSettingRowActionHtml = '';
    include __DIR__ . '/partials/core_setting_row.php';
    $coreDetailSectionContentHtml = (string) ob_get_clean();
    $coreDetailSectionId = 'profile-access';
    $coreDetailSectionEyebrow = 'Inicio de sesión';
    $coreDetailSectionTitle = 'Acceso';
    $coreDetailSectionDescription = 'Métodos disponibles para acceder a tu cuenta.';
    $coreDetailSectionActionsHtml = '';
    include __DIR__ . '/partials/core_detail_section.php';
    ?>

    <div id="profile-personal-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="profile-personal-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="label-mono text-[10px] text-secondary">Cuenta personal</p><h2 id="profile-personal-modal-title" class="font-display text-xl font-bold text-primary">Datos de contacto</h2></div>
                    <button id="profile-personal-close" type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar datos de contacto">×</button>
                </header>

                <form hx-post="router.php?view=perfil&action=update" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                    <input type="hidden" name="avatar_style" value="<?php echo s($selected_avatar_style); ?>">
                    <input type="hidden" name="avatar_seed" value="<?php echo s($selected_avatar_seed); ?>">
                    <input type="hidden" name="theme_slug" value="<?php echo s($selected_theme_slug); ?>">
                    <div class="core-pines-modal__body min-w-0 overflow-y-auto overscroll-contain">
                        <div class="core-form-grid">
                            <?php
                            $profilePersonalFields = [
                                ['id' => 'profile-name', 'name' => 'name', 'label' => 'Nombre', 'type' => 'text', 'value' => (string) ($profile_user['name'] ?? ''), 'required' => true, 'autocomplete' => 'name', 'span' => 'full'],
                                ['id' => 'profile-email', 'name' => 'email', 'label' => 'Correo', 'type' => 'email', 'value' => (string) ($profile_user['email'] ?? ''), 'required' => true, 'autocomplete' => 'email', 'attributes' => ['data-core-mask' => 'email_sanitize']],
                                ['id' => 'profile-document-id', 'name' => 'document_id', 'label' => 'DNI / NIE', 'type' => 'text', 'value' => (string) ($profile_user['document_id'] ?? ''), 'attributes' => ['data-core-mask' => 'dni_nie']],
                                ['id' => 'profile-address', 'name' => 'address', 'label' => 'Dirección', 'type' => 'text', 'value' => (string) ($profile_user['address'] ?? ''), 'autocomplete' => 'street-address', 'span' => 'full'],
                            ];
                            foreach ($profilePersonalFields as $coreFormField) {
                                include __DIR__ . '/partials/core_form_field.php';
                            }
                            ?>
                        </div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <?php
                        $coreAction = ['label' => 'Cancelar', 'variant' => 'secondary', 'attributes' => ['data-core-pines-modal-close' => '1']];
                        include __DIR__ . '/partials/core_action.php';
                        $coreAction = ['label' => 'Guardar perfil', 'icon' => 'save', 'variant' => 'primary', 'type' => 'submit'];
                        include __DIR__ . '/partials/core_action.php';
                        ?>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <div id="profile-appearance-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="profile-appearance-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="label-mono text-[10px] text-secondary">Preferencias</p><h2 id="profile-appearance-modal-title" class="font-display text-xl font-bold text-primary">Apariencia</h2></div>
                    <button id="profile-appearance-close" type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar apariencia">×</button>
                </header>
                <form hx-post="router.php?view=perfil&action=update" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                    <input type="hidden" name="name" value="<?php echo s((string) ($profile_user['name'] ?? '')); ?>">
                    <input type="hidden" name="email" value="<?php echo s((string) ($profile_user['email'] ?? '')); ?>">
                    <input type="hidden" name="document_id" value="<?php echo s((string) ($profile_user['document_id'] ?? '')); ?>">
                    <input type="hidden" name="address" value="<?php echo s((string) ($profile_user['address'] ?? '')); ?>">
                    <div class="core-pines-modal__body min-w-0 overflow-y-auto overscroll-contain">
                        <div class="core-form-grid">
                            <?php
                            ob_start();
                            ?>
                            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
                                <?php foreach ($avatar_presets as $preset): ?>
                                    <?php
                                    $preset_style = (string) ($preset['style'] ?? '');
                                    $preset_seed = (string) ($preset['seed'] ?? '');
                                    $preset_label = (string) ($preset['label'] ?? $preset_seed);
                                    if ($preset_style === '' || $preset_seed === '') {
                                        continue;
                                    }
                                    $checked = $selected_avatar_style === $preset_style && $selected_avatar_seed === $preset_seed;
                                    ?>
                                    <label class="group relative cursor-pointer">
                                        <input type="radio" name="avatar_pick" value="<?php echo s($preset_style . '::' . $preset_seed); ?>" class="peer sr-only"<?php echo $checked ? ' checked' : ''; ?> data-avatar-style="<?php echo s($preset_style); ?>" data-avatar-seed="<?php echo s($preset_seed); ?>">
                                        <span class="flex flex-col items-center gap-2 rounded-md border border-secondary/20 bg-neutral p-3 transition-all peer-checked:border-tertiary peer-checked:ring-1 peer-checked:ring-tertiary/40 group-hover:border-secondary/40">
                                            <img src="<?php echo s(user_avatar_url($preset_style, $preset_seed, 72)); ?>" alt="<?php echo s($preset_label); ?>" class="h-14 w-14 rounded-xs border border-secondary/20 bg-surface object-cover">
                                            <span class="text-center text-xs leading-tight text-secondary"><?php echo s($preset_label); ?></span>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <input type="hidden" name="avatar_style" id="profile-avatar-style" value="<?php echo s($selected_avatar_style); ?>">
                            <input type="hidden" name="avatar_seed" id="profile-avatar-seed" value="<?php echo s($selected_avatar_seed); ?>">
                            <?php
                            $avatarControlHtml = (string) ob_get_clean();
                            $coreFormField = ['id' => 'profile-avatar-picker', 'label' => 'Avatar', 'type' => 'custom', 'control_html' => $avatarControlHtml, 'span' => 'full'];
                            include __DIR__ . '/partials/core_form_field.php';

                            $themeOptions = [];
                            foreach ($themes as $theme) {
                                $theme_slug = (string) ($theme['slug'] ?? '');
                                if ($theme_slug !== '') {
                                    $themeOptions[] = ['value' => $theme_slug, 'label' => (string) ($theme['name'] ?? $theme_slug)];
                                }
                            }
                            $coreFormField = [
                                'id' => 'profile-theme-slug',
                                'name' => 'theme_slug',
                                'label' => 'Tema personal',
                                'type' => 'select',
                                'value' => $selected_theme_slug,
                                'options' => $themeOptions,
                                'span' => 'full',
                                'attributes' => ['data-core-select' => true, 'data-core-select-placeholder' => 'Tema personal'],
                            ];
                            include __DIR__ . '/partials/core_form_field.php';
                            ?>
                        </div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <?php
                        $coreAction = ['label' => 'Cancelar', 'variant' => 'secondary', 'attributes' => ['data-core-pines-modal-close' => '1']];
                        include __DIR__ . '/partials/core_action.php';
                        $coreAction = ['label' => 'Guardar apariencia', 'icon' => 'save', 'variant' => 'primary', 'type' => 'submit'];
                        include __DIR__ . '/partials/core_action.php';
                        ?>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <div id="profile-password-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="profile-password-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="label-mono text-[10px] text-secondary">Seguridad</p><h2 id="profile-password-modal-title" class="font-display text-xl font-bold text-primary">Cambiar contraseña</h2></div>
                    <button id="profile-password-close" type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar cambio de contraseña">×</button>
                </header>
                <form hx-post="router.php?view=perfil&action=update" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                    <input type="hidden" name="name" value="<?php echo s((string) ($profile_user['name'] ?? '')); ?>">
                    <input type="hidden" name="email" value="<?php echo s((string) ($profile_user['email'] ?? '')); ?>">
                    <input type="hidden" name="document_id" value="<?php echo s((string) ($profile_user['document_id'] ?? '')); ?>">
                    <input type="hidden" name="address" value="<?php echo s((string) ($profile_user['address'] ?? '')); ?>">
                    <input type="hidden" name="avatar_style" value="<?php echo s($selected_avatar_style); ?>">
                    <input type="hidden" name="avatar_seed" value="<?php echo s($selected_avatar_seed); ?>">
                    <input type="hidden" name="theme_slug" value="<?php echo s($selected_theme_slug); ?>">
                    <div class="core-pines-modal__body min-w-0 overflow-y-auto overscroll-contain">
                        <div class="core-form-grid">
                            <?php
                            $profilePasswordFields = [
                                ['id' => 'profile-current-password', 'name' => 'current_password', 'label' => 'Contraseña actual', 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password', 'span' => 'full'],
                                ['id' => 'profile-new-password', 'name' => 'new_password', 'label' => 'Nueva contraseña', 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'help' => 'Debe tener al menos 8 caracteres.'],
                                ['id' => 'profile-new-password-confirm', 'name' => 'new_password_confirm', 'label' => 'Confirmar nueva contraseña', 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'],
                            ];
                            foreach ($profilePasswordFields as $coreFormField) {
                                include __DIR__ . '/partials/core_form_field.php';
                            }
                            ?>
                        </div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <?php
                        $coreAction = ['label' => 'Cancelar', 'variant' => 'secondary', 'attributes' => ['data-core-pines-modal-close' => '1']];
                        include __DIR__ . '/partials/core_action.php';
                        $coreAction = ['label' => 'Cambiar contraseña', 'icon' => 'key-round', 'variant' => 'primary', 'type' => 'submit'];
                        include __DIR__ . '/partials/core_action.php';
                        ?>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <?php
    ob_start();
    $coreSettingRowTitle = 'Contraseña';
    $coreSettingRowDescription = 'Cámbiala desde la edición de perfil; deberás confirmar la contraseña actual.';
    $coreSettingRowStatus = 'Protegida';
    $coreSettingRowTone = 'success';
    $coreSettingRowActionHtml = $renderCoreAction([
        'label' => 'Cambiar contraseña',
        'icon' => 'key-round',
        'variant' => 'secondary',
        'attributes' => ['onclick' => "window.CorePines.openModal('profile-password-modal', { initialFocus: '#profile-password-close' })"],
    ]);
    include __DIR__ . '/partials/core_setting_row.php';
    $coreSettingRowTitle = 'Autenticación de dos factores';
    $coreSettingRowDescription = $profileTwofaForced ? 'La política global exige 2FA para las cuentas internas.' : 'Añade una capa extra de protección a tu acceso.';
    $coreSettingRowStatus = $is_twofa_enabled ? 'Activa' : 'Inactiva';
    $coreSettingRowTone = $is_twofa_enabled ? 'success' : 'warning';
    $coreSettingRowActionHtml = '';
    include __DIR__ . '/partials/core_setting_row.php';
    $coreDetailSectionContentHtml = (string) ob_get_clean();
    $coreDetailSectionId = 'profile-security-overview';
    $coreDetailSectionEyebrow = 'Seguridad';
    $coreDetailSectionTitle = 'Protección de cuenta';
    $coreDetailSectionDescription = 'Gestiona las credenciales y los factores de acceso de tu sesión.';
    $coreDetailSectionActionsHtml = '';
    include __DIR__ . '/partials/core_detail_section.php';
    ?>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <section data-ds-component="core-detail-section" id="profile-twofa" class="bg-surface border border-secondary/10 rounded-[1.5rem] p-5 xl:col-span-3 space-y-3 shadow-[0_18px_40px_-36px_rgba(15,23,42,0.28)]">
            <div class="flex items-center justify-between gap-2">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Seguridad 2FA</h3>
                <span class="label-mono text-[10px] <?php echo $is_twofa_enabled ? 'text-emerald-700' : 'text-secondary'; ?>">
                    <?php echo $is_twofa_enabled ? 'Activo' : 'Inactivo'; ?>
                </span>
            </div>
            <?php if ($profileTwofaForced): ?>
                <div class="bg-indigo-500/10 border border-indigo-500/30 rounded-md px-3 py-2">
                    <p class="label-mono text-[10px] text-indigo-700">La política global exige 2FA para todas las cuentas internas. No se puede desactivar desde este perfil.</p>
                </div>
            <?php endif; ?>
            <?php if ($profile_action_ok === true && $profile_twofa_message !== ''): ?>
                <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-3 py-2">
                    <p class="label-mono text-[10px] text-emerald-700"><?php echo s($profile_twofa_message); ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($profile_twofa_recovery_codes)): ?>
                <div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-3 py-2">
                    <p class="label-mono text-[10px] text-amber-700">Guarda estos códigos de recuperación (solo se muestran una vez):</p>
                    <p class="mt-1 text-xs font-mono text-primary"><?php echo s(implode(' · ', $profile_twofa_recovery_codes)); ?></p>
                </div>
            <?php endif; ?>
            <?php if ($profile_twofa_setup_secret !== ''): ?>
                <div class="bg-neutral/40 border border-secondary/20 rounded-md p-3 space-y-2">
                    <p class="label-mono text-[10px] text-secondary">1) Configura tu app autenticadora con este secreto:</p>
                    <?php if ($profile_twofa_qr_url !== ''): ?>
                        <img src="<?php echo s($profile_twofa_qr_url); ?>" alt="QR 2FA" class="w-40 h-40 border border-secondary/20 rounded-md bg-white p-1">
                    <?php endif; ?>
                    <p class="text-sm font-mono text-primary break-all"><?php echo s($profile_twofa_setup_secret); ?></p>
                    <p class="label-mono text-[9px] text-secondary break-all">URI: <?php echo s($profile_twofa_uri); ?></p>
                    <form hx-post="router.php?view=perfil&action=twofa" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-col md:flex-row md:items-end gap-2">
                        <input type="hidden" name="twofa_action" value="confirm_enable">
                        <div class="flex-1">
                            <?php
                            $coreFormField = ['id' => 'profile-twofa-confirm-code', 'name' => 'otp_code', 'label' => 'Código OTP (6 dígitos)', 'type' => 'text', 'required' => true, 'placeholder' => '123456', 'attributes' => ['inputmode' => 'numeric']];
                            include __DIR__ . '/partials/core_form_field.php';
                            ?>
                        </div>
                        <?php $coreAction = ['label' => 'Confirmar 2FA', 'icon' => 'shield-check', 'variant' => 'primary', 'type' => 'submit']; include __DIR__ . '/partials/core_action.php'; ?>
                    </form>
                </div>
            <?php endif; ?>
            <?php if (!$is_twofa_enabled && $profile_twofa_setup_secret === ''): ?>
                <form hx-post="router.php?view=perfil&action=twofa" hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="twofa_action" value="prepare_enable">
                    <?php $coreAction = ['label' => 'Activar 2FA', 'icon' => 'shield-check', 'variant' => 'primary', 'type' => 'submit']; include __DIR__ . '/partials/core_action.php'; ?>
                </form>
            <?php elseif ($is_twofa_enabled && !$profileTwofaForced): ?>
                <form hx-post="router.php?view=perfil&action=twofa" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-col md:flex-row md:items-end gap-2">
                    <input type="hidden" name="twofa_action" value="disable">
                    <div class="flex-1">
                        <?php
                        $coreFormField = ['id' => 'profile-twofa-disable-code', 'name' => 'otp_code', 'label' => 'Código OTP para desactivar', 'type' => 'text', 'required' => true, 'placeholder' => '123456', 'attributes' => ['inputmode' => 'numeric']];
                        include __DIR__ . '/partials/core_form_field.php';
                        ?>
                    </div>
                    <?php $coreAction = ['label' => 'Desactivar 2FA', 'icon' => 'shield-off', 'variant' => 'danger', 'type' => 'submit']; include __DIR__ . '/partials/core_action.php'; ?>
                </form>
            <?php endif; ?>
        </section>

        <section class="bg-surface border border-secondary/10 rounded-lg p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Módulo Tareas</h3>
                <?php $coreAction = ['label' => 'Abrir módulo', 'icon' => 'arrow-right', 'variant' => 'secondary', 'size' => 'compact', 'attributes' => ['hx-get' => 'router.php?view=tareas', 'hx-target' => '#main-content']]; include __DIR__ . '/partials/core_action.php'; ?>
            </div>
            <div class="flex flex-wrap gap-2 mb-4">
                <span class="px-2 py-1 rounded-md label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Total: <?php echo (int) ($profile_task_summary['total'] ?? 0); ?></span>
                <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>">Pendientes: <?php echo (int) ($profile_task_summary['pendientes'] ?? 0); ?></span>
                <span class="<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>">Completadas: <?php echo (int) ($profile_task_summary['completadas'] ?? 0); ?></span>
            </div>
            <?php if (empty($profile_tasks)): ?>
                <p class="label-mono text-[10px] text-secondary">No tienes tareas asignadas o creadas.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($profile_tasks as $task): ?>
                        <?php
                        $task_status = strtolower((string) ($task['status'] ?? 'pendiente'));
                        $task_is_done = in_array($task_status, ['completada', 'realizada'], true);
                        $task_status_class = $task_is_done ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('warning', 'soft', 'sm');
                        ?>
                        <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40">
                            <div class="flex flex-wrap items-center gap-2 mb-1">
                                <p class="text-sm font-semibold <?php echo $task_is_done ? 'text-secondary line-through' : 'text-primary'; ?>"><?php echo s((string) ($task['title'] ?? 'Tarea')); ?></p>
                                <span class="<?php echo $task_status_class; ?>"><?php echo s((string) ($task['status'] ?? 'pendiente')); ?></span>
                                <span class="px-2 py-0.5 rounded-md label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Prioridad: <?php echo s((string) ($task['priority'] ?? 'media')); ?></span>
                            </div>
                            <p class="label-mono text-[9px] text-secondary">Vence: <?php echo s((string) (($task['due_at'] ?? '') !== '' ? $task['due_at'] : 'Sin fecha')); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="bg-surface border border-secondary/10 rounded-lg p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Módulo Campañas Email</h3>
                <?php $coreAction = ['label' => 'Abrir módulo', 'icon' => 'arrow-right', 'variant' => 'secondary', 'size' => 'compact', 'attributes' => ['hx-get' => 'router.php?view=mensajes', 'hx-target' => '#main-content']]; include __DIR__ . '/partials/core_action.php'; ?>
            </div>
            <?php if (empty($profile_campaigns)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay campañas registradas.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($profile_campaigns as $campaign): ?>
                        <?php
                        $campaign_status = strtolower((string) ($campaign['status'] ?? 'draft'));
                        $campaign_status_class = ui_badge_classes('neutral', 'soft', 'sm');
                        if ($campaign_status === 'scheduled') {
                            $campaign_status_class = ui_badge_classes('info', 'soft', 'sm');
                        } elseif ($campaign_status === 'sent') {
                            $campaign_status_class = ui_badge_classes('success', 'soft', 'sm');
                        }
                        ?>
                        <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-primary"><?php echo s((string) ($campaign['subject'] ?? 'Campaña')); ?></p>
                                <span class="<?php echo $campaign_status_class; ?>"><?php echo s((string) ($campaign['status'] ?? 'draft')); ?></span>
                            </div>
                            <p class="label-mono text-[9px] text-secondary mt-1">Programada: <?php echo s((string) (($campaign['scheduled_at'] ?? '') !== '' ? $campaign['scheduled_at'] : 'No programada')); ?></p>
                            <p class="label-mono text-[9px] text-secondary">Creada: <?php echo s((string) ($campaign['created_at'] ?? '')); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="bg-surface border border-secondary/10 rounded-lg p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Módulo Notas</h3>
                <div class="flex items-center gap-2">
                    <?php $coreAction = ['label' => 'Nueva nota', 'icon' => 'plus', 'variant' => 'secondary', 'size' => 'compact', 'attributes' => ['hx-get' => 'router.php?view=notas&modo=lista&assignee_id=' . $current_user_id . '&crear=1', 'hx-target' => '#main-content']]; include __DIR__ . '/partials/core_action.php'; ?>
                    <?php $coreAction = ['label' => 'Abrir módulo', 'icon' => 'arrow-right', 'variant' => 'secondary', 'size' => 'compact', 'attributes' => ['hx-get' => 'router.php?view=notas&modo=lista&assignee_id=' . $current_user_id, 'hx-target' => '#main-content']]; include __DIR__ . '/partials/core_action.php'; ?>
                </div>
            </div>
            <p class="label-mono text-[10px] text-secondary mb-3">Acceso rápido al hub de notas 360 con filtro de asignación a tu usuario.</p>
            <ul class="space-y-2">
                <li class="p-3 rounded-md border border-secondary/15 bg-neutral/40 label-mono text-[9px] text-secondary">Crear y editar notas propias</li>
                <li class="p-3 rounded-md border border-secondary/15 bg-neutral/40 label-mono text-[9px] text-secondary">Ver descripciones de tareas como notas</li>
                <li class="p-3 rounded-md border border-secondary/15 bg-neutral/40 label-mono text-[9px] text-secondary">Consultar reflejos de módulos externos</li>
            </ul>
        </section>
    </div>

    <?php if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')): ?>
        <section id="user-profile-hook-cards" class="space-y-4">
            <?php $gestor_modulos->do_hook('user_profile_cards', $current_user_id, $profile_user); ?>
        </section>
    <?php endif; ?>
</div>

<?php if ($profile_action_ok === true && $profile_sidebar_changed): ?>
<script>
(function () {
    setTimeout(function () {
        if (typeof window.crmReloadMainContent === 'function') {
            window.crmReloadMainContent('router.php?view=perfil', 'admin.php?view=perfil');
        } else {
            window.location.href = 'admin.php?view=perfil';
        }
    }, 120);
})();
</script>
<?php endif; ?>
<script>
(function () {
    const themePayloads = <?php echo json_encode($profile_theme_payloads, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
    const activeThemeSlug = <?php echo json_encode($selected_theme_slug, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const shouldApplyThemeLive = <?php echo $profile_action_ok === true && $profile_theme_changed ? 'true' : 'false'; ?>;
    const pickLogoColor = function (tertiary, primary) {
        const hex = String(tertiary || primary || '').trim();
        if (!/^#([0-9a-f]{6})$/i.test(hex)) {
            return String(primary || tertiary || '').trim();
        }
        const r = parseInt(hex.slice(1, 3), 16);
        const g = parseInt(hex.slice(3, 5), 16);
        const b = parseInt(hex.slice(5, 7), 16);
        const lum = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
        return lum > 0.72 ? String(primary || tertiary || '') : String(tertiary || primary || '');
    };
    const syncSidebarLogoColor = function () {
        const root = document.documentElement;
        const styles = getComputedStyle(root);
        const tertiary = (root.style.getPropertyValue('--color-tertiary') || styles.getPropertyValue('--color-tertiary') || '').trim();
        const primary = (root.style.getPropertyValue('--color-primary') || styles.getPropertyValue('--color-primary') || '').trim();
        const next = pickLogoColor(tertiary, primary);
        if (next && document.body) {
            document.body.style.setProperty('--crm-logo-color', next);
        }
    };
    const applyThemePayload = function (payload) {
        if (!payload || typeof payload !== 'object') return;
        const root = document.documentElement;
        const map = [
            ['--color-primary', 'primary'],
            ['--color-secondary', 'secondary'],
            ['--color-tertiary', 'tertiary'],
            ['--color-neutral', 'neutral'],
            ['--color-surface', 'surface'],
            ['--font-body', 'fontBody'],
            ['--font-display', 'fontDisplay'],
            ['--font-label', 'fontLabel'],
            ['--radius-sm', 'radiusSm'],
            ['--radius-md', 'radiusMd'],
            ['--radius-lg', 'radiusLg']
        ];
        map.forEach(function (entry) {
            const cssVar = entry[0];
            const key = entry[1];
            const value = payload[key];
            if (value) {
                root.style.setProperty(cssVar, value);
            }
        });

        const fontsHref = payload.fontsHref || '';
        if (fontsHref) {
            let fontsLink = document.getElementById('theme-fonts-link');
            if (!fontsLink) {
                fontsLink = document.createElement('link');
                fontsLink.id = 'theme-fonts-link';
                fontsLink.rel = 'stylesheet';
                document.head.appendChild(fontsLink);
            }
            if (fontsLink.getAttribute('href') !== fontsHref) {
                fontsLink.setAttribute('href', fontsHref);
            }
        }

        syncSidebarLogoColor();
    };
    const styleInput = document.getElementById('profile-avatar-style');
    const seedInput = document.getElementById('profile-avatar-seed');
    const radios = document.querySelectorAll('input[name="avatar_pick"]');
    const sync = function (radio) {
        if (!radio) return;
        if (styleInput) {
            styleInput.value = radio.getAttribute('data-avatar-style') || '';
        }
        if (seedInput) {
            seedInput.value = radio.getAttribute('data-avatar-seed') || '';
        }
    };

    radios.forEach((radio) => {
        if (radio.checked) {
            sync(radio);
        }
        radio.addEventListener('change', function () {
            if (this.checked) sync(this);
        });
    });

    if (shouldApplyThemeLive && activeThemeSlug && themePayloads[activeThemeSlug]) {
        applyThemePayload(themePayloads[activeThemeSlug]);
    }
})();
</script>
