<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/config.php';
// El panel autenticado nunca debe reutilizar HTML de una sesión o despliegue
// anterior. Los assets se versionan aparte con ASSET_VERSION.
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}
if (!CRM_INSTALLED) {
    header('Location: install.php');
    exit;
}
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/src/Tickets/ticket_reads.php';

use App\Modulos\GestorModulos;
use App\Themes\ThemeManager;
use App\Triggers\TriggerEngine;

$current_user = auth_get_current_user($pdo);
if (!$current_user) {
    header('Location: ' . app_path('login.php'));
    exit;
}

$current_user_id = (int) ($current_user['id'] ?? 0);
$current_group_id = isset($current_user['group_id']) ? (int) $current_user['group_id'] : null;
$gestor_modulos = new GestorModulos($pdo, __DIR__);
TriggerEngine::registerHooks($gestor_modulos, $pdo);
$menu_modular = $gestor_modulos->obtenerNavegacionModular($current_group_id);
$sidebar_mounts = $gestor_modulos->obtenerMontajes('sidebar.main', $current_group_id);
$iconos_menu = $gestor_modulos->obtenerCatalogoIconosSidebar();
$default_icon_svg = (string) ($iconos_menu['file'] ?? '');
$default_view = !empty($menu_modular) ? $menu_modular[0]['view'] : 'dashboard';
$direct_core_views = ['extracciones', 'corechat', 'charts_lab'];
$admin_workspace_section_views = [
    'configuracion_general',
    'configuracion_correo',
    'configuracion_temas',
    'configuracion_modulos',
    'configuracion_sidebar',
    'configuracion_seguridad',
    'configuracion_papelera',
    'configuracion_portal_clientes',
    'configuracion_auditoria',
    'configuracion_usuarios',
    'configuracion_grupos',
    'configuracion_api',
    'configuracion_agentes',
    'configuracion_pagos',
    'configuracion_facturacion',
    'configuracion_triggers',
];
// Las antiguas fichas `modo=detalle` son aliases GET. La carga completa
// redirige antes de resolver permisos para dejar una URL canónica y estable.
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    $profileDetailTarget = \App\UI\ProfileDetailRoutes::resolveLegacyGet($_GET);
    if ($profileDetailTarget !== null) {
        header('Location: ' . app_path('admin.php') . '?' . http_build_query($profileDetailTarget));
        exit;
    }
}
// MD4-500: Espacios deja de existir como contenedor. Una URL histórica
// (`view=espacios`, con o sin `area`) se resuelve al destino suelto
// equivalente y se redirige conservando el resto de parámetros, de modo que la
// barra de direcciones queda ya en la ruta canónica. El mapa es el mismo que
// aplica router.php a la peticion HTMX: src/UI/EspaciosLegacyRoutes.php.
if (\App\UI\EspaciosLegacyRoutes::isLegacyView((string) ($_GET['view'] ?? ''))) {
    $espaciosLegacyTarget = \App\UI\EspaciosLegacyRoutes::resolve(
        $_GET,
        static fn (string $slug, string $permission): bool => $gestor_modulos->tienePermiso($slug, $permission, $current_group_id)
    );
    header('Location: ' . app_path('admin.php') . '?' . http_build_query($espaciosLegacyTarget['query']));
    exit;
}
$requested_view = strtolower(trim((string) ($_GET['view'] ?? '')));
if ($requested_view !== '' && preg_match(\App\Modulos\GestorModulos::PATRON_IDENTIFICADOR, $requested_view)) {
    $requested_view_info = $gestor_modulos->obtenerVista($requested_view, $current_group_id);
    if (
        $requested_view_info &&
        ($requested_view_info['enabled'] ?? false) &&
        ($requested_view_info['allowed'] ?? false)
    ) {
        $requested_view_slug = (string) ($requested_view_info['slug'] ?? '');
        if ($gestor_modulos->tienePermisoVista($requested_view, $current_group_id)) {
            $default_view = $requested_view;
        }
    } elseif (in_array($requested_view, $direct_core_views, true) && is_file(__DIR__ . '/views/' . $requested_view . '.php')) {
        $default_view = $requested_view;
    }
}
$default_view_query = $_GET;
if (in_array($requested_view, $admin_workspace_section_views, true)) {
    $default_view = 'configuracion';
    if (!isset($default_view_query['section']) || trim((string) $default_view_query['section']) === '') {
        $default_view_query['section'] = $requested_view;
    }
}
$default_view_query['view'] = $default_view;
$default_view_route = 'router.php?' . http_build_query($default_view_query);
$admin_workspace_views = [
    'configuracion',
    ...$admin_workspace_section_views,
    'modulos',
    'solicitudes_datos',
];
$default_view_is_admin_workspace = in_array($default_view, $admin_workspace_views, true);
$admin_config_permission_keys = [
    'configuracion_general.ver', 'configuracion_campos.ver', 'configuracion_temas.ver',
    'configuracion_modulos.ver', 'configuracion_sidebar.ver', 'configuracion_seguridad.ver',
    'configuracion_papelera.ver', 'configuracion_portal_clientes.ver', 'configuracion_auditoria.ver',
    'configuracion_usuarios.ver', 'configuracion_grupos.ver', 'configuracion_api.ver',
    'configuracion_pagos.ver', 'configuracion_triggers.ver', 'solicitudes_datos.ver',
];
$can_view_any_admin_config = false;
foreach ($admin_config_permission_keys as $admin_config_permission_key) {
    if ($gestor_modulos->tienePermiso('crm_core', $admin_config_permission_key, $current_group_id)) {
        $can_view_any_admin_config = true;
        break;
    }
}
$can_open_launchpad = $gestor_modulos->tienePermiso('crm_core', 'apps.ver', $current_group_id);
$can_open_media_utility = $gestor_modulos->tienePermiso('crm_core', 'media.ver', $current_group_id);
$can_open_spotlight = $gestor_modulos->tienePermiso('crm_core', 'spotlight.ver', $current_group_id);
$current_user_name = (string) ($current_user['name'] ?? 'Usuario');
$current_user_email = (string) ($current_user['email'] ?? '');
$current_group_name = (string) ($current_user['group_name'] ?? 'Sin grupo');
$current_user_avatar = user_avatar_choice(
    (string) ($current_user['avatar_style'] ?? ''),
    (string) ($current_user['avatar_seed'] ?? ''),
    (string) ($current_user['email'] ?? $current_user['name'] ?? 'user')
);
$notifications_csrf_token = app_csrf_token();
$current_user_avatar_url = user_avatar_url($current_user_avatar['style'], $current_user_avatar['seed'], 64);
$crm_logo_rel_path = 'assets/logo.svg';
try {
    $stmtLogo = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
    $stmtLogo->execute([':key' => 'business_logo_path']);
    $logoSetting = trim((string) ($stmtLogo->fetchColumn() ?: ''));
    if ($logoSetting !== '' && preg_match('/\.svg$/i', $logoSetting)) {
        $crm_logo_rel_path = ltrim(str_replace('\\', '/', $logoSetting), '/');
    }
} catch (Throwable $e) {
    $crm_logo_rel_path = 'assets/logo.svg';
}
$crm_logo_url = app_path($crm_logo_rel_path);
$crm_logo_abs_path = __DIR__ . '/' . ltrim(str_replace('\\', '/', $crm_logo_rel_path), '/');
$crm_logo_version = is_file($crm_logo_abs_path) ? (string) @filemtime($crm_logo_abs_path) : (string) time();
$crm_logo_url_versioned = $crm_logo_url . (str_contains($crm_logo_url, '?') ? '&' : '?') . 'v=' . rawurlencode($crm_logo_version);
$favicon_rel_path = 'assets/favicon.ico';
$favicon_abs_path = __DIR__ . '/' . ltrim($favicon_rel_path, '/');
$favicon_version = is_file($favicon_abs_path) ? (string) @filemtime($favicon_abs_path) : (string) time();
$favicon_url_versioned = app_path($favicon_rel_path) . '?v=' . rawurlencode($favicon_version);
$intranet_css_rel_path = 'assets/css/intranet.css';
$intranet_css_abs_path = __DIR__ . '/' . ltrim($intranet_css_rel_path, '/');
$intranet_css_version = is_file($intranet_css_abs_path) ? (string) @filemtime($intranet_css_abs_path) : (string) time();
$intranet_css_url_versioned = app_path($intranet_css_rel_path) . '?v=' . rawurlencode($intranet_css_version);
$core_pines_css_rel_path = 'assets/css/core-pines.css';
$core_pines_css_abs_path = __DIR__ . '/' . ltrim($core_pines_css_rel_path, '/');
$core_pines_css_version = is_file($core_pines_css_abs_path) ? (string) @filemtime($core_pines_css_abs_path) : '3';
$core_pines_css_url_versioned = app_path($core_pines_css_rel_path) . '?v=' . rawurlencode($core_pines_css_version);
$core_pines_js_rel_path = 'assets/js/core-pines.js';
$core_pines_js_abs_path = __DIR__ . '/' . ltrim($core_pines_js_rel_path, '/');
$core_pines_js_version = is_file($core_pines_js_abs_path) ? (string) @filemtime($core_pines_js_abs_path) : '1';
$core_pines_js_url_versioned = app_path($core_pines_js_rel_path) . '?v=' . rawurlencode($core_pines_js_version);
$core_list_js_rel_path = 'assets/js/core-list.js';
$core_list_js_abs_path = __DIR__ . '/' . ltrim($core_list_js_rel_path, '/');
$core_list_js_version = is_file($core_list_js_abs_path) ? (string) @filemtime($core_list_js_abs_path) : '1';
$activity_observatory_css_rel_path = 'assets/css/activity-observatory.css';
$activity_observatory_css_abs_path = __DIR__ . '/' . ltrim($activity_observatory_css_rel_path, '/');
$activity_observatory_css_version = is_file($activity_observatory_css_abs_path) ? (string) @filemtime($activity_observatory_css_abs_path) : '1';
$activity_observatory_js_rel_path = 'assets/js/activity-observatory.js';
$activity_observatory_js_abs_path = __DIR__ . '/' . ltrim($activity_observatory_js_rel_path, '/');
$activity_observatory_js_version = is_file($activity_observatory_js_abs_path) ? (string) @filemtime($activity_observatory_js_abs_path) : '1';
$crm_compact_base_css_rel_path = 'assets/css/crm-compact-base.css';
$crm_compact_base_css_abs_path = __DIR__ . '/' . ltrim($crm_compact_base_css_rel_path, '/');
$crm_compact_base_css_version = is_file($crm_compact_base_css_abs_path) ? (string) @filemtime($crm_compact_base_css_abs_path) : '1';
$crm_compact_base_css_url_versioned = app_path($crm_compact_base_css_rel_path) . '?v=' . rawurlencode($crm_compact_base_css_version);
$clickup_icon_motion_js_rel_path = 'assets/js/core-clickup-sidebar-icon-motion.js';
$clickup_icon_motion_js_abs_path = __DIR__ . '/' . ltrim($clickup_icon_motion_js_rel_path, '/');
$clickup_icon_motion_js_version = is_file($clickup_icon_motion_js_abs_path) ? (string) @filemtime($clickup_icon_motion_js_abs_path) : '1';
$clickup_icon_motion_js_url_versioned = app_path($clickup_icon_motion_js_rel_path) . '?v=' . rawurlencode($clickup_icon_motion_js_version);
// Versionado de assets: el dueño único es helpers.php
// (app_asset_build_token / app_asset_url). El token sin ruta sigue siendo la
// identidad de compilación que consumen window.CRM_ASSET_VERSION y el Service
// Worker; cada asset añade además el mtime de su propio fichero, de modo que
// editar un CSS/JS en vivo invalide sólo esa URL.
$asset_deploy_version = app_asset_build_token();
$asset_url = static function (string $path): string {
    return app_asset_url($path);
};
// CRMUI-061: el CRM nace con el carril lateral COLAPSADO (solo iconos) y se
// expande a nombres desde el conmutador de la marca. Esta es la unica linea
// que fija esa preferencia por defecto: ponerla a false devuelve el arranque
// expandido. Si el usuario ya guardo user_settings.sidebar_colapsado, manda
// el valor guardado y esta linea no interviene.
$sidebar_colapsado = true;
$selected_theme_slug = null;
$theme_layout_mode = 'theme';
$current_group_name_norm = strtolower(trim($current_group_name));
$is_admin_group = in_array($current_group_name_norm, ['administrador', 'admin', 'administrator'], true);
$first_setup_wizard_state = ['status' => 'pending'];
$first_setup_wizard_show = false;
$first_setup_wizard_disabled_global = false;
$first_setup_wizard_settings = [
    'business_name' => '',
    'business_legal_name' => '',
    'business_tax_id' => '',
    'business_email' => '',
    'business_phone' => '',
    'business_website' => '',
    'business_privacy_policy_url' => '',
    'business_country' => 'España',
    'business_address' => '',
    'smtp_enabled' => '0',
    'smtp_host' => '',
    'smtp_port' => '587',
    'smtp_encryption' => 'tls',
    'smtp_username' => '',
    'smtp_from_name' => '',
    'smtp_from_email' => '',
    'captcha_provider' => 'none',
    'captcha_site_key' => '',
    'captcha_enforced_staff' => '0',
    'captcha_enforced_portal' => '0',
];
// CRMUI-062: el escritorio vuelve al shell ClickUp. Se probo en vivo el arbol
// legacy (CRMUI-060/061) y se descarto por una razon de producto, no de
// aspecto: pinta quince entradas al mismo nivel, asi que un taller ve
// Clientes, Prospectos, Calendario, Conocimiento, Notas y Pizarra antes de
// llegar a lo suyo. El rail agrupado si jerarquiza el negocio del cliente.
// Las dos ramas siguen enteras y esta constante es su unico dueno: el arbol
// sigue sirviendo el cajon movil, donde la lista plana si funciona.
$sidebar_style = 'clickup';

$stmt_settings = $pdo->prepare('
    SELECT setting_key, setting_value
    FROM user_settings
    WHERE user_id = :user_id
      AND setting_key IN (:sidebar_key, :theme_key, :theme_layout_key)
');
$stmt_settings->execute([
    ':user_id' => $current_user_id,
    ':sidebar_key' => 'sidebar_colapsado',
    ':theme_key' => 'theme_slug',
    ':theme_layout_key' => 'theme_layout_mode',
]);
$settings_rows = $stmt_settings->fetchAll(PDO::FETCH_ASSOC);
foreach ($settings_rows as $setting_row) {
    $key = (string) ($setting_row['setting_key'] ?? '');
    $value = (string) ($setting_row['setting_value'] ?? '');
    if ($key === 'sidebar_colapsado') {
        $sidebar_colapsado = $value === '1';
    } elseif ($key === 'theme_slug') {
        $selected_theme_slug = $value;
    } elseif ($key === 'theme_layout_mode') {
        $theme_layout_mode = $value;
    }
}

if (!in_array($theme_layout_mode, ['theme', 'user'], true)) {
    $theme_layout_mode = 'theme';
}

// Compatibilidad temporal: el asistente antiguo queda inactivo. La bienvenida
// actual es personal, educativa y no modifica la configuración global.
if (false && $is_admin_group) {
    try {
        $globalWizardStmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
        $globalWizardStmt->execute([':key' => 'first_setup_wizard_disabled_global']);
        $first_setup_wizard_disabled_global = ((string) ($globalWizardStmt->fetchColumn() ?: '0')) === '1';
    } catch (Throwable $e) {
        $first_setup_wizard_disabled_global = false;
    }

    try {
        $wizardSettingStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $wizardSettingStmt->execute([
            ':user_id' => $current_user_id,
            ':setting_key' => 'first_setup_wizard_state_v1',
        ]);
        $rawWizardState = (string) ($wizardSettingStmt->fetchColumn() ?: '');
        if ($rawWizardState !== '') {
            $decodedWizardState = json_decode($rawWizardState, true);
            if (is_array($decodedWizardState)) {
                $first_setup_wizard_state = array_merge($first_setup_wizard_state, $decodedWizardState);
            }
        }
    } catch (Throwable $e) {
        $first_setup_wizard_state = ['status' => 'pending'];
    }

    try {
        $wizardKeys = array_keys($first_setup_wizard_settings);
        $quotedKeys = implode(', ', array_fill(0, count($wizardKeys), '?'));
        $wizardSettingsStmt = $pdo->prepare("SELECT `key`, `value` FROM settings WHERE `key` IN ($quotedKeys)");
        $wizardSettingsStmt->execute($wizardKeys);
        $wizardRows = $wizardSettingsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($wizardRows as $wizardRow) {
            $key = (string) ($wizardRow['key'] ?? '');
            if (array_key_exists($key, $first_setup_wizard_settings)) {
                $first_setup_wizard_settings[$key] = (string) ($wizardRow['value'] ?? '');
            }
        }
    } catch (Throwable $e) {
        // Mantener defaults en caso de error.
    }

    $wizardStatus = strtolower(trim((string) ($first_setup_wizard_state['status'] ?? 'pending')));
    $first_setup_wizard_show = !$first_setup_wizard_disabled_global && !in_array($wizardStatus, ['completed', 'dismissed'], true);
    if ($first_setup_wizard_show) {
        try {
            $wizardKeys = array_keys($first_setup_wizard_settings);
            $quotedKeys = implode(', ', array_fill(0, count($wizardKeys), '?'));
            $wizardSettingsStmt = $pdo->prepare("SELECT `key`, `value` FROM settings WHERE `key` IN ($quotedKeys)");
            $wizardSettingsStmt->execute($wizardKeys);
            $wizardRows = $wizardSettingsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($wizardRows as $wizardRow) {
                $key = (string) ($wizardRow['key'] ?? '');
                if (array_key_exists($key, $first_setup_wizard_settings)) {
                    $first_setup_wizard_settings[$key] = (string) ($wizardRow['value'] ?? '');
                }
            }
        } catch (Throwable $e) {
            // Mantener defaults en caso de error.
        }

    }
}

$guided_onboarding_state = ['status' => 'pending', 'step' => 0];
try {
    $guidedOnboardingStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
    $guidedOnboardingStmt->execute([
        ':user_id' => $current_user_id,
        ':setting_key' => 'crm_guided_onboarding_v1',
    ]);
    $rawGuidedOnboardingState = (string) ($guidedOnboardingStmt->fetchColumn() ?: '');
    if ($rawGuidedOnboardingState !== '') {
        $decodedGuidedOnboardingState = json_decode($rawGuidedOnboardingState, true);
        if (is_array($decodedGuidedOnboardingState)) {
            $guided_onboarding_state = array_merge($guided_onboarding_state, $decodedGuidedOnboardingState);
        }
    }
} catch (Throwable $e) {
    $guided_onboarding_state = ['status' => 'pending', 'step' => 0];
}
$guided_onboarding_status = strtolower(trim((string) ($guided_onboarding_state['status'] ?? 'pending')));
$guided_onboarding_show = !in_array($guided_onboarding_status, ['completed', 'dismissed'], true);

$theme_manager = new ThemeManager(__DIR__ . '/themes');
$active_theme = $theme_manager->resolveTheme($selected_theme_slug);
$theme_tokens = is_array($active_theme['tokens'] ?? null) ? $active_theme['tokens'] : [];
$theme_colors = is_array($theme_tokens['colors'] ?? null) ? $theme_tokens['colors'] : [];
$theme_typography = is_array($theme_tokens['typography'] ?? null) ? $theme_tokens['typography'] : [];
$theme_rounded = is_array($theme_tokens['rounded'] ?? null) ? $theme_tokens['rounded'] : [];

$color_primary = (string) ($theme_colors['primary'] ?? COLOR_PRIMARY);
$color_secondary = (string) ($theme_colors['secondary'] ?? COLOR_SECONDARY);
$color_tertiary = (string) ($theme_colors['tertiary'] ?? COLOR_TERTIARY);
$color_neutral = (string) ($theme_colors['neutral'] ?? COLOR_NEUTRAL);
$color_surface = (string) ($theme_colors['surface'] ?? COLOR_SURFACE);
$crm_logo_color = $color_tertiary;
if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $crm_logo_color) === 1) {
    $hex = strtolower($crm_logo_color);
    if (strlen($hex) === 4) {
        $hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
    }
    $r = hexdec(substr($hex, 1, 2));
    $g = hexdec(substr($hex, 3, 2));
    $b = hexdec(substr($hex, 5, 2));
    $lum = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
    if ($lum > 0.72) {
        $crm_logo_color = $color_primary;
    }
} else {
    $crm_logo_color = $color_primary;
}

$font_display = (string) (($theme_typography['display']['fontFamily'] ?? 'Space Grotesk'));
$font_body = (string) (($theme_typography['body']['fontFamily'] ?? 'Inter'));
$font_label = (string) (($theme_typography['label']['fontFamily'] ?? 'IBM Plex Mono'));
$radius_sm = (string) ($theme_rounded['sm'] ?? '3px');
$radius_md = (string) ($theme_rounded['md'] ?? '6px');
$radius_lg = (string) ($theme_rounded['lg'] ?? '10px');
$theme_fonts_href = (string) $theme_manager->buildGoogleFontsHref($theme_tokens);
if ($theme_fonts_href === '') {
    $theme_fonts_href = app_path('assets/css/theme-fonts-local.css?v=1');
}
$theme_v2_css = '';
$theme_resolved = is_array($active_theme['resolved'] ?? null) ? $active_theme['resolved'] : [];
$theme_v2_native = (string) ($theme_resolved['compatibility'] ?? '') === 'native';
$theme_v2_active = defined('THEME_DESIGN_SYSTEM_V2_ENABLED')
    && THEME_DESIGN_SYSTEM_V2_ENABLED
    && $theme_v2_native;
$theme_v2_tokens = is_array($theme_resolved['tokens'] ?? null) ? $theme_resolved['tokens'] : [];
$theme_v2_meta = is_array($active_theme['meta'] ?? null) ? $active_theme['meta'] : [];
$theme_v2_appearance = strtolower(trim((string) ($theme_v2_meta['appearance'] ?? 'light')));
if (!in_array($theme_v2_appearance, ['light', 'dark'], true)) {
    $theme_v2_appearance = 'light';
}
$theme_browser_color = $theme_v2_active
    ? trim((string) ($theme_v2_tokens['semantic']['surface']['canvas'] ?? ''))
    : trim((string) $color_tertiary);
if (!preg_match('/^#[0-9a-f]{6}$/i', $theme_browser_color)) {
    $theme_browser_color = '#F2F3F5';
}
$theme_v2_recipes = is_array($theme_v2_tokens['recipes'] ?? null) ? $theme_v2_tokens['recipes'] : [];
$theme_v2_layout = is_array($theme_v2_tokens['layout'] ?? null) ? $theme_v2_tokens['layout'] : [];
$theme_v2_sidebar = is_array($theme_v2_tokens['component']['sidebar'] ?? null) ? $theme_v2_tokens['component']['sidebar'] : [];
$theme_v2_preset = trim((string) ($theme_resolved['extends'] ?? 'enterprise'));
$theme_v2_button_recipe = trim((string) ($theme_v2_recipes['button']['variant'] ?? 'solid'));
$theme_v2_card_recipe = trim((string) ($theme_v2_recipes['card']['variant'] ?? 'outlined'));
$theme_v2_table_recipe = trim((string) ($theme_v2_recipes['table']['variant'] ?? 'contained'));
$theme_v2_shell_recipe = trim((string) ($theme_v2_layout['shell'] ?? 'sidebar'));
$workspace_promo_weather = $theme_v2_active && $theme_v2_shell_recipe === 'framed-workspace'
    ? \App\Geo\PostalWeatherService::forBusiness($pdo)
    : null;
$workspace_promo_items = [
    ['text' => 'Busca con Ctrl+K', 'weather' => false],
    ['text' => 'Prioriza tus vencidas', 'weather' => false],
    ['text' => 'Atajos en Acciones', 'weather' => false],
];
if ($workspace_promo_weather !== null) {
    array_unshift($workspace_promo_items, ['text' => '', 'weather' => true]);
}
$workspace_promo_items = array_slice($workspace_promo_items, 0, 3);
if ($workspace_promo_items === []) {
    $workspace_promo_items[] = ['text' => 'Tu espacio está listo', 'weather' => false];
}
$theme_v2_navigation_surface = trim((string) ($theme_v2_recipes['navigation']['surface'] ?? 'standard'));
$theme_v2_dashboard_surface = trim((string) ($theme_v2_recipes['dashboard']['surface'] ?? 'standard'));
$theme_v2_dashboard_kpi_recipe = trim((string) ($theme_v2_recipes['dashboard']['kpi'] ?? 'standard'));
$theme_v2_dashboard_panel_recipe = trim((string) ($theme_v2_recipes['dashboard']['panels'] ?? 'standard'));
$theme_v2_dashboard_layout = trim((string) ($theme_v2_layout['dashboard'] ?? 'modular-grid'));
$theme_v2_list_recipe = trim((string) ($theme_v2_recipes['list']['variant'] ?? $theme_v2_table_recipe));
$theme_v2_detail_recipe = trim((string) ($theme_v2_recipes['detail']['variant'] ?? 'standard'));
$theme_v2_form_recipe = trim((string) ($theme_v2_recipes['form']['variant'] ?? 'sectioned'));
$theme_v2_overlay_recipe = trim((string) ($theme_v2_recipes['overlay']['variant'] ?? 'standard'));
$theme_v2_density_recipe = trim((string) ($theme_v2_recipes['density'] ?? 'comfortable'));
$theme_v2_detail_layout = trim((string) ($theme_v2_layout['detail']['mode'] ?? 'split'));
$theme_v2_list_layout = trim((string) ($theme_v2_layout['list'] ?? $theme_v2_layout['table'] ?? 'contained'));
$theme_view_family_map = [
    'dashboard' => 'dashboard',
    'clientes' => 'records',
    'prospectos' => 'records',
    'tareas' => 'operations',
    'tickets' => 'operations',
    'formularios' => 'operations',
    'notas' => 'operations',
    'solicitudes_datos' => 'operations',
    'gestion' => 'operations',
    'calendario_fullcalendar' => 'planning',
    'booking_panel' => 'planning',
    'correo' => 'communication',
    'mensajes' => 'communication',
    'corechat' => 'communication',
    'intranet' => 'communication',
    'knowledge' => 'content',
    'media' => 'content',
    'whiteboards' => 'content',
    'propuestas_presupuestos' => 'content',
    'perfil' => 'account',
    'configuracion' => 'settings',
];
if (str_starts_with($default_view, 'configuracion_')) {
    $theme_view_family = 'settings';
} else {
    $theme_view_family = $theme_view_family_map[$default_view] ?? 'workspace';
}
$theme_layout_mode_effective = $theme_v2_active ? $theme_layout_mode : 'user';
if ($theme_v2_active) {
    $theme_v2_css = $theme_manager->compileThemeCss($active_theme);
}
$sidebar_clickup_bg = trim((string) ($theme_v2_sidebar['background'] ?? ''));
if ($sidebar_clickup_bg === '') {
    $sidebar_clickup_bg = $color_primary;
}
$sidebar_clickup_content = trim((string) ($theme_v2_sidebar['content'] ?? 'rgba(255,255,255,0.45)'));
$sidebar_clickup_divider = trim((string) ($theme_v2_sidebar['divider'] ?? 'rgba(255,255,255,0.08)'));
$sidebar_clickup_button_bg = trim((string) ($theme_v2_sidebar['buttonBackground'] ?? 'transparent'));
$sidebar_clickup_button_content = trim((string) ($theme_v2_sidebar['buttonContent'] ?? 'rgba(255,255,255,0.45)'));
$sidebar_clickup_button_hover_bg = trim((string) ($theme_v2_sidebar['buttonHoverBackground'] ?? 'rgba(255,255,255,0.06)'));
$sidebar_clickup_button_hover_content = trim((string) ($theme_v2_sidebar['buttonHoverContent'] ?? '#FFFFFF'));
$sidebar_clickup_button_active_bg = trim((string) ($theme_v2_sidebar['buttonActiveBackground'] ?? 'rgba(255,255,255,0.08)'));
$sidebar_clickup_button_active_content = trim((string) ($theme_v2_sidebar['buttonActiveContent'] ?? '#FFFFFF'));
$sidebar_clickup_active_accent = trim((string) ($theme_v2_sidebar['activeBackground'] ?? $color_tertiary));
$sidebar_clickup_active_content = trim((string) ($theme_v2_sidebar['activeContent'] ?? '#FFFFFF'));
$tr_quick_view = $gestor_modulos->obtenerVista('tr_recepcion', $current_group_id);
$can_quick_tr_recepcion = $tr_quick_view
    && ($tr_quick_view['enabled'] ?? false)
    && ($tr_quick_view['allowed'] ?? false)
    && $gestor_modulos->tienePermiso('taller_reparaciones', 'tr_recepcion.crear', $current_group_id);
$energia_quick_view = $gestor_modulos->obtenerVista('energia_contrato_form', $current_group_id);
$can_quick_energia_contrato = $energia_quick_view
    && ($energia_quick_view['enabled'] ?? false)
    && ($energia_quick_view['allowed'] ?? false)
    && $gestor_modulos->tienePermiso('energia', 'energia_contratos.crear', $current_group_id);
// Altas rapidas: el mapa accion -> modulo/permiso y su resolucion viven en
// src/UI/WorkspaceMenuCatalog.php. Es el dueno unico desde CRMUI-020d, porque
// el fragmento del sidebar (router.php?view=sidebar_clickup_fragment) tambien
// necesita estos permisos para pintar la seccion ACCIONES del panel contextual
// sin repetir el mapa.
require_once __DIR__ . '/src/UI/WorkspaceMenuCatalog.php';
$quick_create_allowed = \App\UI\WorkspaceMenuCatalog::resolveQuickCreateAllowed(
    $gestor_modulos,
    $current_group_id
);
$can_open_campaigns = $gestor_modulos->tienePermiso('crm_core', 'mensajes.ver', $current_group_id);
?>
<!DOCTYPE html>
<html
    lang="es"
    data-ds-v2="<?php echo $theme_v2_active ? '1' : '0'; ?>"
    data-ds-theme="<?php echo s((string) ($active_theme['slug'] ?? 'legacy')); ?>"
    data-ds-appearance="<?php echo s($theme_v2_appearance); ?>"
    data-ds-preset="<?php echo s($theme_v2_preset); ?>"
    data-ds-button="<?php echo s($theme_v2_button_recipe); ?>"
    data-ds-card="<?php echo s($theme_v2_card_recipe); ?>"
    data-ds-table="<?php echo s($theme_v2_table_recipe); ?>"
    data-ds-layout-shell="<?php echo s($theme_v2_shell_recipe); ?>"
    data-ds-navigation-surface="<?php echo s($theme_v2_navigation_surface); ?>"
    data-ds-dashboard-surface="<?php echo s($theme_v2_dashboard_surface); ?>"
    data-ds-dashboard-kpi="<?php echo s($theme_v2_dashboard_kpi_recipe); ?>"
    data-ds-dashboard-panels="<?php echo s($theme_v2_dashboard_panel_recipe); ?>"
    data-ds-layout-dashboard="<?php echo s($theme_v2_dashboard_layout); ?>"
    data-ds-list="<?php echo s($theme_v2_list_recipe); ?>"
    data-ds-detail="<?php echo s($theme_v2_detail_recipe); ?>"
    data-ds-form="<?php echo s($theme_v2_form_recipe); ?>"
    data-ds-overlay="<?php echo s($theme_v2_overlay_recipe); ?>"
    data-ds-density="<?php echo s($theme_v2_density_recipe); ?>"
    data-ds-layout-list="<?php echo s($theme_v2_list_layout); ?>"
    data-ds-layout-detail="<?php echo s($theme_v2_detail_layout); ?>"
    data-ds-layout-mode="<?php echo s($theme_layout_mode_effective); ?>"
>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?php echo s(app_path('/')); ?>">
    <title><?php echo APP_NAME; ?></title>
    <link rel="icon" type="image/x-icon" href="<?php echo s($favicon_url_versioned); ?>">
    <link rel="manifest" href="<?php echo s($asset_url('manifest.webmanifest')); ?>">
    <meta name="theme-color" content="<?php echo s($theme_browser_color); ?>">
    <script>window.CRM_ASSET_VERSION = <?php echo json_encode($asset_deploy_version, JSON_UNESCAPED_SLASHES); ?>;</script>
    <script>window.CRM_SESSION_SECURITY_CONFIG = <?php echo json_encode([
        'endpoint' => app_path('actions/security/session.php'),
        'csrfToken' => $notifications_csrf_token,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;</script>

    <script>
        /*
         * Estado del lateral resuelto ANTES del primer pintado (CRMUI-020b).
         * Documento dueno: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md, seccion 3.
         *
         * Es inline y sincrono a proposito: corre durante el parseo del <head>,
         * cuando todavia no existe #sidebar-clickup-shell, asi que publica el
         * estado en <html> y el CSS lo proyecta al shell en la primera pintura.
         * No introduce una segunda via de persistencia: lee la misma clave por
         * dispositivo que despues usara Alpine en sidebarExpanded y no toca
         * user_settings.sidebar_colapsado.
         *
         * data-sidebar-expanded es solo un puente de arranque. En cuanto Alpine
         * proyecta .is-expanded se retira el atributo, para que el toggle no
         * compita contra un estado congelado del <html>.
         */
        (function () {
            if (window.__nxgShellPrepaint) {
                return;
            }
            window.__nxgShellPrepaint = true;

            var root = document.documentElement;
            // Sin preferencia guardada el escritorio arranca con el shell de dos
            // niveles (rail + panel contextual); colapsar es la excepcion opt-in.
            var expanded = true;
            try {
                var storedExpanded = window.localStorage.getItem('crm_sidebar_clickup_expanded_v2');
                expanded = storedExpanded === null ? true : storedExpanded === '1';
            } catch (_) {}

            root.setAttribute('data-sidebar-expanded', expanded ? '1' : '0');
            root.classList.add('nxg-no-transitions');

            var transitionsReleased = false;
            var releaseTransitions = function () {
                if (transitionsReleased) {
                    return;
                }
                transitionsReleased = true;
                root.classList.remove('nxg-no-transitions');
            };
            var handoffToAlpine = function () {
                root.removeAttribute('data-sidebar-expanded');
                releaseTransitions();
            };

            var alpineTookOver = false;
            document.addEventListener('alpine:initialized', function () {
                alpineTookOver = true;
                window.requestAnimationFrame(handoffToAlpine);
            }, { once: true });

            // Red de seguridad: si Alpine no arranca, se recuperan las
            // transiciones y ADEMAS se fuerza el lateral a expandido.
            //
            // Lote "panel del CRM base" (2026-09): antes el atributo se
            // conservaba tal cual "para no colapsar el lateral", pero con la
            // preferencia guardada en '0' lo que conservaba era justo lo
            // contrario -el panel oculto- y sin Alpine el rail es inerte: sus
            // botones solo llevan @click, nada de href, asi que no habia forma
            // de volver a abrirlo. Ese es el modo degradado en el que pulsar
            // el area del CRM "no hace nada". Expandido, el usuario al menos
            // conserva la NAVEGACION del panel, que son enlaces HTMX normales.
            window.setTimeout(function () {
                releaseTransitions();
                if (!alpineTookOver) {
                    root.setAttribute('data-sidebar-expanded', '1');
                }
            }, 1500);
        })();
    </script>
    
    <link id="theme-fonts-link" href="<?php echo s($theme_fonts_href); ?>" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo s($asset_url('assets/vendor/tagify/tagify.css')); ?>">
    <link rel="stylesheet" href="<?php echo s($asset_url($intranet_css_rel_path)); ?>">
    <link rel="stylesheet" href="<?php echo s($core_pines_css_url_versioned); ?>">
    <link rel="stylesheet" href="<?php echo s($asset_url('assets/css/corechat.css')); ?>">

    <link rel="stylesheet" href="<?php echo s($asset_url('assets/css/compiled.css')); ?>">
    <link rel="stylesheet" href="<?php echo s($asset_url('assets/css/document-template-engine.css')); ?>">
    <link rel="stylesheet" href="<?php echo s($asset_url('assets/css/theme-runtime-v2.css')); ?>">
    <link rel="stylesheet" href="<?php echo s($asset_url($activity_observatory_css_rel_path . '?v=' . rawurlencode($activity_observatory_css_version))); ?>">
    <!-- Las cuadrículas se cargan bajo demanda por CRMAssetLoader en las vistas que las usan. -->
    <script defer src="<?php echo s($asset_url('assets/js/document-template-engine.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/pwa-register.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-address-autocomplete.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-entity-navigation.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-asset-loader.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-theme-runtime.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/vendor/tagify/tagify.min.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/vendor/lucide/lucide.min.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-echarts.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-rich-editor.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-filepond.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-tagify.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-select.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-entity-select.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-identity-profile.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url($core_list_js_rel_path . '?v=' . rawurlencode($core_list_js_version))); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-datepicker.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-mask.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-auto-animate.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-motion.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-confetti.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-icons.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-workspace-breadcrumb.js')); ?>"></script>
    <script defer src="<?php echo s($clickup_icon_motion_js_url_versioned); ?>"></script>
    <script defer src="<?php echo s($core_pines_js_url_versioned); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-document-quick-preview.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-floating-view.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-config-spa.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-scroll-preservation.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-alpine-swap-teardown.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-alpine-fragment-components.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-error-experience.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url($activity_observatory_js_rel_path . '?v=' . rawurlencode($activity_observatory_js_version))); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/core-session-security.js')); ?>"></script>
    <script defer src="<?php echo s($asset_url('assets/js/corechat-shell.js')); ?>"></script>
    <script>window.CRM_CONTEXT_GUIDES_ENDPOINT = <?php echo json_encode(app_path('router.php?view=context_guides'), JSON_UNESCAPED_SLASHES); ?>;</script>
    <script defer src="<?php echo s($asset_url('assets/js/context-guides.js')); ?>"></script>
    <!-- HTMX + SSE + Alpine (local vendor) -->
    <script src="<?php echo s($asset_url('assets/vendor/htmx/htmx.min.js')); ?>"></script>
    <script src="<?php echo s($asset_url('assets/vendor/htmx/sse.js')); ?>"></script>
    <script>
        (function () {
            if (window.__nxgSafeObjectIteratorsPatched) {
                return;
            }
            window.__nxgSafeObjectIteratorsPatched = true;

            const nativeObjectValues = Object.values;
            const nativeObjectEntries = Object.entries;

            Object.values = function (value) {
                if (value == null) {
                    return [];
                }
                return nativeObjectValues(value);
            };

            Object.entries = function (value) {
                if (value == null) {
                    return [];
                }
                return nativeObjectEntries(value);
            };
        })();
    </script>
    <script defer src="<?php echo s($asset_url('assets/vendor/alpine/alpine.min.js')); ?>"></script>
    <script>
        if (window.htmx) {
            window.htmx.config.allowScriptTags = true;
            window.htmx.config.allowEval = true;
            // El historial sólo vive durante este documento. Una carga completa
            // descarta snapshots anteriores y evita restaurar markup de otro build.
            try {
                window.localStorage.removeItem('htmx-history-cache');
            } catch (_) {}
            window.htmx.config.historyCacheSize = 10;
            // Un history-MISS vuelve a pedir la pagina COMPLETA por XHR y la
            // inyecta en el area de contenido: el layout entero -sidebar,
            // cabecera, un segundo #main-content y copias de los modales con
            // los MISMOS id- acaba dentro de si mismo, y a partir de ahi
            // getElementById devuelve el elemento equivocado. Una recarga real
            // del navegador es la unica salida limpia.
            //
            // Cuatro modulos (crm_gestion_obras, gob_base, proveedores,
            // captacion_vehiculos) habian llegado a esta misma conclusion y lo
            // ponian cada uno por su cuenta, tocando configuracion GLOBAL de
            // htmx desde dentro de un modulo. Es una decision del core y vive
            // aqui, en un solo sitio.
            window.htmx.config.refreshOnHistoryMiss = true;
        }
    </script>
    
    <style>
        [x-cloak] { display: none !important; }
        :root {
            --color-primary:    <?php echo s($color_primary); ?>;
            --color-secondary:  <?php echo s($color_secondary); ?>;
            --color-tertiary:   <?php echo s($color_tertiary); ?>;
            --color-neutral:    <?php echo s($color_neutral); ?>;
            --color-surface:    <?php echo s($color_surface); ?>;
            --color-on_primary: #ffffff;
            --nxg-bottom-safe:  max(20px, env(safe-area-inset-bottom, 0px));
            --font-body:        '<?php echo s($font_body); ?>';
            --font-display:     '<?php echo s($font_display); ?>';
            --font-label:       '<?php echo s($font_label); ?>';
            --radius-sm:        <?php echo s($radius_sm); ?>;
            --radius-md:        <?php echo s($radius_md); ?>;
            --radius-lg:        <?php echo s($radius_lg); ?>;
            --sidebar-clickup-bg: <?php echo s($sidebar_clickup_bg); ?>;
            --sidebar-clickup-content: <?php echo s($sidebar_clickup_content); ?>;
            --sidebar-clickup-divider: <?php echo s($sidebar_clickup_divider); ?>;
            --sidebar-clickup-button-bg: <?php echo s($sidebar_clickup_button_bg); ?>;
            --sidebar-clickup-button-content: <?php echo s($sidebar_clickup_button_content); ?>;
            --sidebar-clickup-button-hover-bg: <?php echo s($sidebar_clickup_button_hover_bg); ?>;
            --sidebar-clickup-button-hover-content: <?php echo s($sidebar_clickup_button_hover_content); ?>;
            --sidebar-clickup-button-active-bg: <?php echo s($sidebar_clickup_button_active_bg); ?>;
            --sidebar-clickup-button-active-content: <?php echo s($sidebar_clickup_button_active_content); ?>;
            --sidebar-clickup-active-accent: <?php echo s($sidebar_clickup_active_accent); ?>;
            --sidebar-clickup-active-content: <?php echo s($sidebar_clickup_active_content); ?>;
        }
        <?php echo $theme_v2_css; ?>
        /* Altura de la cabecera: un solo valor, el token component.topbar.height.
           La variable se declara en assets/css/theme-runtime-v2.css (:root). */
        #workspace-header {
            min-height: var(--nxg-topbar-height);
        }
        /* Padding del lienzo: origen unico. --nxg-canvas-padding equivale a
           p-6 md:p-8 de referencias/dashboard.html y se declara una sola vez en
           assets/css/theme-runtime-v2.css (:root). Las utilidades Tailwind del
           contenedor y los overrides de Theme V2 se retiraron con CRMUI-020b. */
        #main-content {
            padding: var(--nxg-canvas-padding);
            padding-bottom: calc(1rem + var(--nxg-bottom-safe));
            scroll-padding-bottom: calc(1rem + var(--nxg-bottom-safe));
            overflow-anchor: none;
        }
        #main-content > .nxg-initial-loader {
            position: fixed;
            inset: 0;
            z-index: 500;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 1rem;
            background: var(--ds-semantic-navigation-background, var(--color-primary));
            color: var(--ds-semantic-navigation-content, #fff);
        }
        .nxg-initial-loader .crm-brand-logo {
            width: 42px;
            height: 42px;
            background: currentColor;
        }
        .nxg-initial-loader__bar {
            width: 3rem;
            height: 2px;
            overflow: hidden;
            background: currentColor;
            opacity: .6;
        }
        .nxg-initial-loader__bar::after {
            content: '';
            display: block;
            width: 100%;
            height: 100%;
            background: var(--ds-semantic-action-primary, var(--color-tertiary));
            animation: progress 1.5s infinite linear;
        }
        @media (prefers-reduced-motion: reduce) {
            .nxg-initial-loader__bar::after {
                animation: none;
            }
        }
        #main-content > .space-y-6 > :not(:last-child),
        #main-content > .animate-in.space-y-6 > :not(:last-child) {
            margin-block-end: 0.75rem !important;
        }
        #dashboard-layout,
        [id$="-dashboard-layout"],
        #client-profile-layout {
            gap: 0.75rem !important;
        }
        body.admin-workspace #main-content {
            padding-left: 1.25rem;
            padding-right: 1.25rem;
        }
        #app-shell {
            height: 100vh;
            min-height: 100svh;
        }
        @supports (height: 100dvh) {
            #app-shell {
                height: 100dvh;
            }
        }
        /* Evita que los contenedores animados de HTMX creen containing block para modales fixed */
        body.crm-overlay-active #main-content > .animate-in {
            transform: none !important;
            animation: none !important;
            opacity: 1 !important;
        }
        #sidebar-menu-container {
            padding-bottom: calc(0.75rem + var(--nxg-bottom-safe));
        }
        aside > div.p-6.flex.flex-col.h-full {
            padding-bottom: calc(1.25rem + var(--nxg-bottom-safe));
        }
        .text-on_primary { color: var(--color-on_primary) !important; }
        .bg-on_primary { background-color: var(--color-on_primary) !important; }
        .htmx-indicator { display: none; }
        .htmx-request .htmx-indicator { display: block; }
        .htmx-request.htmx-indicator { display: block; }
        .crm-mobile-fill {
            width: 100% !important;
        }
        .crm-mobile-row {
            flex-direction: column !important;
            align-items: stretch !important;
        }
        @media (min-width: 768px) {
            .crm-mobile-fill {
                width: auto !important;
            }
            .crm-mobile-row {
                flex-direction: row !important;
                align-items: center !important;
            }
        }

        /* Patch Responsivo Universal para Modales Flotantes */
        .fixed.inset-0[class*="z-"]:not(.hidden) {
            overflow-y: auto;
            padding: 0.5rem;
            display: flex;
            align-items: flex-start;
            justify-content: center;
        }
        @media (min-width: 768px) {
            .fixed.inset-0[class*="z-"]:not(.hidden) { align-items: center; padding: 2rem; }
        }
        body.admin-workspace #admin-backdrop {
            background:
                radial-gradient(circle at top right, color-mix(in srgb, var(--color-tertiary) 10%, transparent) 0%, transparent 38%),
                linear-gradient(180deg, color-mix(in srgb, var(--color-surface) 94%, var(--color-tertiary) 6%) 0%, color-mix(in srgb, var(--color-neutral) 94%, var(--color-tertiary) 6%) 100%);
        }
        body.admin-workspace #workspace-header {
            background: color-mix(in srgb, var(--color-surface) 92%, var(--color-tertiary) 8%);
            border-bottom-color: color-mix(in srgb, var(--color-tertiary) 22%, rgba(107,114,128,.15));
        }
        body.admin-workspace #admin-mode-badge {
            display: inline-flex;
        }
        #admin-mode-badge {
            display: none;
        }
        body.admin-workspace #crm-back-button {
            display: inline-flex;
        }
        #crm-back-button {
            display: none;
        }
        @media (min-width: 1024px) {
            body.admin-workspace #sidebar-clickup-shell,
            body.admin-workspace #legacy-sidebar-shell {
                display: none !important;
            }
        }
        body.admin-workspace #workspace-main {
            background:
                linear-gradient(180deg, color-mix(in srgb, var(--color-surface) 88%, white 12%) 0%, color-mix(in srgb, var(--color-neutral) 92%, white 8%) 100%);
        }
        /* Hasta que el estado del lateral esta resuelto, el shell no anima: el
           script sincrono del <head> retira .nxg-no-transitions cuando Alpine
           ya ha proyectado .is-expanded (CONTRATO_CORE_SHELL, seccion 3). */
        /* La superficie intercambiable no participa en la caja: el rail y el
           panel siguen siendo hijos directos de #sidebar-clickup-shell. */
        #sidebar-clickup-surface {
            display: contents;
        }
        html.nxg-no-transitions #sidebar-clickup-shell,
        html.nxg-no-transitions #sidebar-clickup-shell * {
            transition: none !important;
        }
        @media (min-width: 1024px) {
            #sidebar-clickup-shell {
                width: var(--sidebar-clickup-collapsed-width) !important;
                transition: width 0.18s cubic-bezier(0.16, 1, 0.3, 1);
            }
            /* Antes del primer paint manda el atributo que escribe el script del
               <head>; despues manda .is-expanded, que proyecta Alpine. Los dos
               leen la misma variable: no hay un segundo valor de anchura.
               Quien crece es el contenedor: el rail .clickup-shell mide siempre
               --sidebar-clickup-rail-width y el panel contextual aporta el resto
               (CRMUI-020c, CONTRATO_CORE_SHELL seccion 2). */
            html[data-sidebar-expanded="1"] #sidebar-clickup-shell,
            #sidebar-clickup-shell.is-expanded {
                width: var(--sidebar-clickup-expanded-width) !important;
            }
        }
        /* Aqui vivio un remiendo que dibujaba la esquina de encaje del bloque
           de contenido con una mascara radial. Se retiro: pintaba una cuna
           visible -un triangulo claro- en la esquina, y lo hacia en LOS DOS
           estados, abierto y cerrado. El encaje que si funciona es el del
           panel sobre el rail, y ese no necesita remiendo porque el panel es
           hijo del shell y comparte su fondo. #workspace-header es hermano,
           no hijo, asi que no tiene detras ninguna superficie que revelar:
           redondear su esquina solo puede dejar un hueco o una cuna pintada.
           Se queda plano, por decision del usuario tras verlo en pantalla. */
        body.admin-workspace #admin-backdrop {
            z-index: 0;
        }
        body.admin-workspace #workspace-header,
        body.admin-workspace #main-content,
        body.admin-workspace .htmx-indicator {
            position: relative;
            z-index: 1;
        }
        body.admin-workspace .admin-shell-card {
            border: 1px solid color-mix(in srgb, var(--color-tertiary) 18%, rgba(148, 163, 184, 0.18));
            background:
                linear-gradient(180deg, color-mix(in srgb, var(--color-surface) 94%, white 6%) 0%, color-mix(in srgb, var(--color-surface) 90%, var(--color-tertiary) 10%) 100%);
            box-shadow: 0 24px 70px -42px rgba(15, 23, 42, 0.42);
        }
        body.admin-workspace .admin-soft-panel {
            border: 1px solid color-mix(in srgb, var(--color-tertiary) 14%, rgba(148, 163, 184, 0.16));
            background:
                linear-gradient(180deg, color-mix(in srgb, white 84%, var(--color-surface) 16%) 0%, color-mix(in srgb, var(--color-surface) 94%, var(--color-tertiary) 6%) 100%);
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.6);
        }
        body.admin-workspace .admin-rail-surface {
            border: 1px solid color-mix(in srgb, var(--color-tertiary) 22%, rgba(148, 163, 184, 0.18));
            background:
                linear-gradient(180deg, color-mix(in srgb, var(--color-surface) 86%, white 14%) 0%, color-mix(in srgb, var(--color-surface) 82%, var(--color-tertiary) 18%) 100%);
            box-shadow: 0 24px 60px -40px rgba(15, 23, 42, 0.45);
        }
        body.admin-workspace .admin-file:not(.ui-field) {
            min-height: 2.9rem;
            border-radius: 1rem;
            border: 1px solid color-mix(in srgb, var(--color-tertiary) 16%, rgba(148, 163, 184, 0.28));
            background: color-mix(in srgb, white 80%, var(--color-surface) 20%);
            color: color-mix(in srgb, var(--color-primary) 88%, var(--color-tertiary) 12%);
            box-shadow:
                0 14px 34px -26px rgba(15, 23, 42, 0.38),
                inset 0 1px 0 rgba(255,255,255,0.72);
            transition: border-color .18s ease, box-shadow .18s ease, background-color .18s ease, transform .18s ease;
        }
        body.admin-workspace .admin-file:not(.ui-field) {
            width: 100%;
            padding: 0.75rem 0.95rem;
        }
        body.admin-workspace .admin-file:not(.ui-field) {
            background: color-mix(in srgb, var(--color-surface) 88%, var(--color-tertiary) 12%);
        }
        body.admin-workspace .admin-file:not(.ui-field):hover {
            border-color: color-mix(in srgb, var(--color-tertiary) 34%, rgba(148, 163, 184, 0.24));
        }
        body.admin-workspace .admin-file:not(.ui-field):focus,
        body.admin-workspace .admin-file:not(.ui-field):focus-visible {
            outline: none;
            border-color: color-mix(in srgb, var(--color-tertiary) 58%, rgba(59,130,246,0.7));
            box-shadow:
                0 0 0 3px color-mix(in srgb, var(--color-tertiary) 18%, transparent),
                0 18px 38px -28px rgba(59,130,246,0.55);
        }
        /*
         * LAS REGLAS DE CAMPO DE ESTA HOJA: UNA ACOTADA Y UNA RETIRADA.
         *
         * `.admin-control` DECIDIA LA CAJA de cualquier campo que la llevara
         * -`min-height: 2.9rem`, `border-radius: 1rem`, borde por `color-mix`,
         * degradado, sombra y `padding: .75rem .95rem`-, y esta hoja no esta
         * en ninguna capa: ganaba a `@layer utilities`, asi que un campo que
         * adoptara la primitiva quedaba adoptado en el fichero y pisado en la
         * pantalla. Sus seis sujetos -la barra de Modulos y la de rutas
         * publicas- migraron, y con ellos el ultimo del core: la clase se
         * quedo SIN UN SOLO SUJETO en todo el repositorio, asi que sus reglas
         * se retiran en vez de acotarse. Una regla sin sujetos no es
         * inofensiva: la siguiente lectura la toma por viva. Con ella se va la
         * flecha dibujada de `select.admin-control`, que ya sobraba porque la
         * primitiva deja ver la nativa.
         *
         * `.admin-button` SIGUIO EL MISMO CAMINO, en su propio lote. Sus
         * treinta y un sujetos -veintiocho en Modulos y tres en la tienda
         * interna- pasaron a `ui_button_classes(..., 'sm')`, que emite la
         * MISMA tipografia que ya tenian -`label-mono text-[10px]`- con 32 px
         * de alto en vez de los 46 que imponia esta hoja. Sin sujetos, sus
         * reglas y sus cuatro variantes se retiran. Una de ellas,
         * `.admin-button-primary`, no existia: seis botones la pedian y solo
         * recibian la piel base, asi que migran a `secondary`, que es lo que
         * de verdad se veia.
         *
         * `.admin-file` SIGUE VIVA -su unico sujeto es el `input[type=file]`
         * del ZIP, que CoreFilePond sustituye- y queda ACOTADA con
         * `:not(.ui-field)` para el dia que migre.
         *
         * LA DE ABAJO SI DECIDIA ALGO HOY.
         *
         * `body.admin-workspace input[type="checkbox"]` mide (0,2,2) y no esta
         * en ninguna capa, asi que ganaba a la utilidad de acento que emite la
         * variante de casilla de la primitiva. Es decir: las 88 casillas del
         * core que YA pasan por ella sacaban su acento de `--color-tertiary` y
         * no de `semantic.action.primary`, que es el token que la primitiva
         * declara. MEDIDO en Chromium con el tema publicado, los dos resuelven
         * a #2F63D9 -por eso no se veia-, pero son dos tokens distintos y un
         * tema que los separe pintaria la marca de un color que la primitiva
         * no eligio. Con el `:not()` la casilla migrada toma el suyo y la que
         * no ha migrado conserva este. Lo comprueba, separando los dos tokens
         * en el navegador, `ui_field_view_stylesheet_geometry_render_test.js`.
         */
        body.admin-workspace input[type="checkbox"]:not(.ui-field) {
            accent-color: var(--color-tertiary);
        }
        /* Configuración conserva controles táctiles en móvil, pero gana densidad en escritorio. */
        @media (min-width: 1024px) {
            body.admin-workspace #main-content:has([data-admin-settings-shell="1"]) {
                padding-top: 1rem;
                padding-bottom: 1rem;
            }
            body.admin-workspace [data-admin-settings-shell="1"] [data-admin-settings-hero="1"] {
                margin-bottom: 1rem !important;
                border-radius: 1.15rem !important;
                padding: .9rem 1.15rem !important;
            }
            body.admin-workspace [data-admin-settings-shell="1"] [data-admin-settings-hero="1"] .text-3xl {
                font-size: 1.75rem !important;
                line-height: 1.05;
            }
            body.admin-workspace [data-admin-settings-shell="1"] [data-admin-settings-hero="1"] .label-mono {
                font-size: 9px !important;
            }
            body.admin-workspace [data-admin-settings-shell="1"] [data-admin-settings-layout="1"] {
                gap: 1rem !important;
            }
            body.admin-workspace [data-admin-settings-shell="1"] [data-admin-settings-nav="1"] {
                border-radius: 1.15rem !important;
                padding: .75rem !important;
            }
            body.admin-workspace [data-admin-settings-shell="1"] [data-admin-settings-nav="1"] .space-y-2 > :not(:last-child) {
                margin-block-end: .4rem !important;
            }
            body.admin-workspace [data-admin-settings-shell="1"] [data-admin-config-link="1"] {
                min-height: 2.45rem;
                padding: .58rem .8rem !important;
                border-radius: .85rem !important;
                font-size: 9px !important;
                letter-spacing: .16em !important;
            }
            body.admin-workspace [data-admin-settings-shell="1"] #config-seccion .admin-shell-card,
            body.admin-workspace [data-admin-settings-shell="1"] #config-seccion .admin-soft-panel {
                border-radius: 1rem !important;
            }
            body.admin-workspace [data-admin-settings-shell="1"] #config-seccion .admin-file:not(.ui-field) {
                min-height: 2.4rem;
                padding: .5rem .72rem;
                border-radius: .72rem;
                font-size: .84rem;
            }
            body.admin-workspace [data-admin-settings-shell="1"] #config-seccion :is(.text-4xl, .text-3xl) {
                font-size: 1.6rem !important;
                line-height: 1.1;
            }
            body.admin-workspace [data-admin-settings-shell="1"] #config-seccion :is(.text-2xl, .text-xl) {
                font-size: 1.2rem !important;
                line-height: 1.2;
            }
            body.admin-workspace [data-admin-settings-shell="1"] #config-seccion .label-mono {
                font-size: 9px;
            }
            body.admin-workspace [data-admin-settings-shell="1"] #config-seccion :is(.p-8, .p-7, .p-6) {
                padding: 1rem !important;
            }
            body.admin-workspace [data-admin-settings-shell="1"] #config-seccion :is(.gap-8, .gap-7, .gap-6) {
                gap: 1rem !important;
            }
        }
        /* Forzar que el backdrop absoluto cubra todo el scroll y se quede detrás */
        .fixed.inset-0[class*="z-"]:not(.hidden) > div.absolute.inset-0 {
            position: fixed;
            z-index: -1;
        }
        /* Desactiva el wrapper que forzaba h-full y ocultaba el scroll */
        .fixed.inset-0[class*="z-"]:not(.hidden) > div.relative.h-full.w-full {
            height: auto;
            min-height: 100%;
            display: flex;
            align-items: inherit;
            justify-content: center;
            padding: 0;
            z-index: 10;
        }
        /* La tarjeta del modal: max-height y scroll interno */
        .fixed.inset-0[class*="z-"]:not(.hidden) > div.relative > .bg-surface,
        .fixed.inset-0[class*="z-"]:not(.hidden) .bg-surface.rounded-lg.shadow-xl {
            max-height: calc(100vh - 2rem);
            display: flex;
            flex-direction: column;
            margin: auto 0;
            width: 100%;
            overflow: hidden;
        }
        /* Asegurar que el contenido interno (formulario o lista) sea el que scrollee */
        .fixed.inset-0[class*="z-"]:not(.hidden) > div.relative > .bg-surface > form,
        .fixed.inset-0[class*="z-"]:not(.hidden) > div.relative > .bg-surface > div:not([class*="border-b"]):not([class*="border-t"]),
        .fixed.inset-0[class*="z-"]:not(.hidden) .bg-surface.rounded-lg.shadow-xl > form,
        .fixed.inset-0[class*="z-"]:not(.hidden) .bg-surface.rounded-lg.shadow-xl > div:not([class*="border-b"]):not([class*="border-t"]) {
            overflow-y: auto;
            flex-grow: 1;
            min-height: 0;
        }
        /* Fix para modales anidados (representante sobre cliente) */
        #client-quick-representative-modal, #prospect-quick-representative-modal, #prospect-quick-activity-modal {
            z-index: 100 !important;
        }
        .nxg-progress {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 2px;
            z-index: 120;
            pointer-events: none;
            opacity: 0;
            transition: opacity 120ms ease;
        }
        .nxg-progress.is-active {
            opacity: 1;
        }
        .nxg-progress__bar {
            width: 0%;
            height: 100%;
            background: linear-gradient(90deg, var(--color-tertiary), #23d5c8);
            box-shadow: 0 0 10px rgba(30, 184, 168, 0.55);
            transition: width 140ms ease;
        }
        .nxg-progress__label {
            position: fixed;
            top: 8px;
            right: 10px;
            z-index: 121;
            pointer-events: none;
            padding: 2px 8px;
            border-radius: 999px;
            border: 1px solid color-mix(in srgb, var(--color-secondary) 25%, transparent);
            background: color-mix(in srgb, var(--color-surface) 86%, transparent);
            color: var(--color-secondary);
            font-family: var(--font-label), monospace;
            font-size: 10px;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            opacity: 0;
            transform: translateY(-2px);
            transition: opacity 140ms ease, transform 140ms ease;
        }
        .nxg-progress__label.is-active {
            opacity: 1;
            transform: translateY(0);
        }
        .crm-notice-stack {
            position: fixed;
            right: 14px;
            top: var(--nxg-toast-top-safe, 4.5rem);
            bottom: calc(14px + var(--nxg-bottom-safe));
            z-index: var(--nxg-z-toast, 440);
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            gap: 8px;
            max-width: min(92vw, 420px);
            max-height: calc(100dvh - var(--nxg-toast-top-safe, 4.5rem) - 14px - var(--nxg-bottom-safe));
            overflow: hidden;
            pointer-events: none;
        }
        .crm-notice {
            pointer-events: auto;
            border-radius: 12px;
            border: 1px solid color-mix(in srgb, var(--color-secondary) 22%, transparent);
            background: color-mix(in srgb, var(--color-surface) 95%, transparent);
            color: var(--color-primary);
            box-shadow: 0 20px 40px -24px rgba(10, 12, 20, 0.55);
            padding: 10px 12px;
            display: flex;
            align-items: flex-start;
            gap: 8px;
            transform: translateY(8px);
            opacity: 0;
            transition: opacity 160ms ease, transform 180ms ease;
        }
        .crm-notice.is-visible {
            opacity: 1;
            transform: translateY(0);
        }
        .crm-notice--error {
            border-color: color-mix(in srgb, #ef4444 38%, transparent);
            background: color-mix(in srgb, #ef4444 8%, var(--color-surface));
        }
        .crm-notice--warn {
            border-color: color-mix(in srgb, #f59e0b 36%, transparent);
            background: color-mix(in srgb, #f59e0b 8%, var(--color-surface));
        }
        .crm-notice__icon {
            flex: 0 0 auto;
            font-size: 13px;
            line-height: 1.2;
            margin-top: 1px;
        }
        .crm-notice__msg {
            flex: 1 1 auto;
            font-size: 12px;
            line-height: 1.35;
        }
        .crm-notice__close {
            flex: 0 0 auto;
            appearance: none;
            border: 0;
            background: transparent;
            color: var(--color-secondary);
            font-size: 14px;
            line-height: 1;
            cursor: pointer;
        }
        
        body {
            background-color: var(--color-neutral);
            color: var(--color-primary);
            font-family: var(--font-body), sans-serif;
        }

        h1, h2, h3, .font-display {
            font-family: var(--font-display), sans-serif;
        }

        .label-mono {
            font-family: var(--font-label), monospace;
            font-size: 0.72rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }
        .crm-brand-logo {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            background: var(--crm-logo-color, var(--color-tertiary));
            box-shadow: 0 8px 18px rgba(0,0,0,.18);
            -webkit-mask: var(--crm-logo-src) center/contain no-repeat;
            mask: var(--crm-logo-src) center/contain no-repeat;
        }
        .crm-brand-logo--sm {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            box-shadow: none;
        }
        .crm-brand-logo--md {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            box-shadow: 0 6px 14px rgba(0,0,0,.16);
        }

        /* El pulgar ocupa siempre el mismo ancho y se revela al interactuar. */
        :root {
            --nxg-scrollbar-thumb: color-mix(in srgb, var(--color-secondary, #64748b) 28%, transparent);
            --nxg-scrollbar-thumb-hover: color-mix(in srgb, var(--color-secondary, #64748b) 46%, transparent);
        }
        body:not(.a11y-high-contrast) :where(*)::-webkit-scrollbar { width: 6px; height: 6px; }
        body:not(.a11y-high-contrast) :where(*)::-webkit-scrollbar-track { background: transparent; }
        body:not(.a11y-high-contrast) :where(*)::-webkit-scrollbar-thumb {
            border-radius: 999px;
            background: var(--nxg-scrollbar-thumb);
        }
        body:not(.a11y-high-contrast) :where(*)::-webkit-scrollbar-thumb:hover {
            background: var(--nxg-scrollbar-thumb-hover);
        }
        @media (hover: hover) and (pointer: fine) {
            body:not(.a11y-high-contrast) :where(*)::-webkit-scrollbar-thumb { background: transparent; }
            body:not(.a11y-high-contrast) :where(*.nxg-scrollbar-active)::-webkit-scrollbar-thumb {
                background: var(--nxg-scrollbar-thumb);
            }
        }
        @supports (-moz-appearance: none) {
            :where(body:not(.a11y-high-contrast) *) { scrollbar-width: thin; }
            body:not(.a11y-high-contrast) :where(*) { scrollbar-color: var(--nxg-scrollbar-thumb) transparent; }
            @media (hover: hover) and (pointer: fine) {
                body:not(.a11y-high-contrast) :where(*) { scrollbar-color: transparent transparent; }
                body:not(.a11y-high-contrast) :where(*:hover, *.nxg-scrollbar-active) {
                    scrollbar-color: var(--nxg-scrollbar-thumb) transparent;
                }
            }
        }

        /* El menú lateral conserva el color de navegación y el ancho fijo. */
        @supports (-moz-appearance: none) {
            body:not(.a11y-high-contrast) #sidebar-menu-container {
                scrollbar-width: thin;
                scrollbar-color: color-mix(in srgb, var(--ds-component-sidebar-content, var(--color-secondary)) 28%, transparent) transparent;
            }
            @media (hover: hover) and (pointer: fine) {
                body:not(.a11y-high-contrast) #sidebar-menu-container { scrollbar-color: transparent transparent; }
                body:not(.a11y-high-contrast) #sidebar-menu-container:is(:hover, .nxg-scrollbar-active) {
                    scrollbar-color: color-mix(in srgb, var(--ds-component-sidebar-content, var(--color-secondary)) 28%, transparent) transparent;
                }
            }
        }
        body:not(.a11y-high-contrast) #sidebar-menu-container::-webkit-scrollbar { width: 6px; }
        body:not(.a11y-high-contrast) #sidebar-menu-container::-webkit-scrollbar-track { background: transparent; }
        body:not(.a11y-high-contrast) #sidebar-menu-container::-webkit-scrollbar-thumb {
            background: color-mix(in srgb, var(--ds-component-sidebar-content, var(--color-secondary)) 28%, transparent);
            border-radius: 999px;
            transition: background 160ms ease;
        }
        @media (hover: hover) and (pointer: fine) {
            body:not(.a11y-high-contrast) #sidebar-menu-container::-webkit-scrollbar-thumb { background: transparent; }
            body:not(.a11y-high-contrast) #sidebar-menu-container.nxg-scrollbar-active::-webkit-scrollbar-thumb {
                background: color-mix(in srgb, var(--ds-component-sidebar-content, var(--color-secondary)) 28%, transparent);
            }
        }
        body:not(.a11y-high-contrast) #sidebar-menu-container::-webkit-scrollbar-thumb:hover {
            background: color-mix(in srgb, var(--ds-component-sidebar-content, var(--color-secondary)) 45%, transparent);
        }

        #launchpad-fab { z-index: 95; }
        #launchpad-overlay {
            z-index: 120;
        }
        #launchpad-card {
            transform: translateY(12px) scale(0.98);
            opacity: 0;
            transition: transform 220ms cubic-bezier(0.16, 1, 0.3, 1), opacity 180ms ease;
            background: var(--color-surface);
            border: 1px solid color-mix(in srgb, var(--color-secondary) 15%, transparent);
            box-shadow: 0 24px 60px -12px rgba(0,0,0,0.18), 0 8px 24px -4px rgba(0,0,0,0.08);
            border-radius: 0.875rem;
            overflow: hidden;
            width: 100%;
            max-width: 680px;
            max-height: min(560px, calc(100vh - 6rem));
            overflow-y: auto;
        }
        #launchpad-overlay[data-open="1"] #launchpad-card {
            transform: translateY(0) scale(1);
            opacity: 1;
        }
        .launchpad-app {
            opacity: 0;
            transform: translateY(4px);
            transition:
                transform 200ms cubic-bezier(0.34, 1.56, 0.64, 1),
                opacity 200ms ease,
                background 150ms ease;
            border-radius: 0.5rem;
        }
        #launchpad-overlay[data-open="1"] .launchpad-app {
            opacity: 1;
            transform: translateY(0);
        }
        .launchpad-app:hover, .launchpad-app.launchpad-app-active {
            background: color-mix(in srgb, var(--color-neutral) 80%, transparent);
        }
        .launchpad-app:focus-visible {
            outline: 2px solid var(--color-tertiary);
            outline-offset: 1px;
        }
        .launchpad-icon-wrapper {
            width: 36px;
            height: 36px;
            border-radius: 0.5rem;
            position: relative;
            overflow: hidden;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .launchpad-app svg {
            width: 18px;
            height: 18px;
            color: white !important;
            position: relative;
            z-index: 10;
        }
        /*
         * LA PIEL DEL BUSCADOR DEL LAUNCHPAD SE RETIRO DE AQUI.
         *
         * Habia un bloque `#launchpad-search` que declaraba fondo, borde,
         * radio, cuerpo, relleno, color y ancho, mas su `:focus` y su
         * `::placeholder`. Era el UNICO campo de `admin.php` cuya piel
         * decidia una hoja escrita dentro de la vista, y decidia bastante
         * mas que las otras dos: el launchpad cuelga del `body`, FUERA de
         * `#main-content`, asi que la regla global de `theme-runtime-v2.css`
         * -que dentro del lienzo impone borde, radio y fondo con
         * `!important`- aqui no llega. MEDIDO en Chromium con la ascendencia
         * real: borde de 1 px a rgba(75,88,112,.15) -por debajo del 3:1 que
         * WCAG 1.4.11 exige-, radio 8 px, cuerpo 13 px, alto 36,75 px.
         *
         * No se acota con `:not(.ui-field)` como en el resto del lote porque
         * aqui la regla tiene UN solo sujeto: acotarla la dejaria muerta. Se
         * retira, y la geometria pasa al marcado con la primitiva. Lo unico
         * que no es piel de campo -el hueco de 2,25 rem que deja sitio a la
         * lupa- viaja como utilidad `pl-9`, que Tailwind emite DESPUES de
         * `px-3` -comprobado en el CSS compilado- y por eso gana.
         */
        @media (max-width: 640px) {
            #launchpad-card {
                max-width: calc(100vw - 1.5rem);
            }
        }
    </style>
    <link rel="stylesheet" href="<?php echo $crm_compact_base_css_url_versioned; ?>">
</head>
<body
    style="--crm-logo-src: url('<?php echo s($crm_logo_url_versioned); ?>'); --crm-logo-color: <?php echo s($crm_logo_color); ?>;"
    class="antialiased overflow-hidden <?php echo $default_view_is_admin_workspace ? 'admin-workspace' : ''; ?>"
    @keydown.escape.window="sidebarOpen = false"
    x-data="{
        sidebarOpen: false,
        sidebarExpanded: (() => {
            try { const stored = localStorage.getItem('crm_sidebar_clickup_expanded_v2'); return stored === null ? true : stored === '1'; } catch (_) { return true; }
        })(),
        sidebarCollapsed: <?php echo $sidebar_colapsado ? 'true' : 'false'; ?>,
        adminMode: <?php echo $default_view_is_admin_workspace ? 'true' : 'false'; ?>,
        toggleSidebarExpanded() {
            this.sidebarExpanded = !this.sidebarExpanded;
            try {
                localStorage.setItem('crm_sidebar_clickup_expanded_v2', this.sidebarExpanded ? '1' : '0');
            } catch (_) {}
        },
        toggleSidebarCollapse() {
            this.sidebarCollapsed = !this.sidebarCollapsed;
            fetch('actions/usuarios/save_setting.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    key: 'sidebar_colapsado',
                    value: this.sidebarCollapsed ? '1' : '0'
                })
            }).catch(() => {});
        },
        setAdminMode(next) {
            this.adminMode = !!next;
            document.body.classList.toggle('admin-workspace', this.adminMode);
            if (this.adminMode) {
                this.sidebarOpen = false;
            }
        }
    }"
>
    <div id="nxg-progress" class="nxg-progress" aria-hidden="true">
        <div id="nxg-progress-bar" class="nxg-progress__bar"></div>
    </div>
    <div id="nxg-progress-label" class="nxg-progress__label" aria-hidden="true">Cargando vista...</div>
    <div id="crm-notice-stack" class="crm-notice-stack" aria-live="assertive" aria-atomic="true"></div>
    <div id="hx-global-loading" class="htmx-indicator" role="status" aria-live="polite" aria-label="Procesando solicitud">
        <span aria-hidden="true"></span>
        <span class="sr-only">Procesando solicitud…</span>
    </div>
    <style>
        #hx-global-loading {
            position: fixed;
            right: 1rem;
            bottom: 1rem;
            z-index: 120;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.75rem;
            height: 2.75rem;
            opacity: 0;
            pointer-events: none;
            border: 1px solid color-mix(in srgb, var(--color-primary, #0f1d36) 18%, transparent);
            border-radius: 999px;
            background: color-mix(in srgb, var(--color-surface, #ffffff) 92%, transparent);
            box-shadow: 0 12px 26px rgba(15, 29, 54, .16);
            transform: translateY(.35rem) scale(.94);
            transition: opacity .16s ease, transform .16s ease;
        }
        #hx-global-loading.htmx-request {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
        #hx-global-loading > span[aria-hidden="true"] {
            width: 1rem;
            height: 1rem;
            border: 2px solid color-mix(in srgb, var(--color-tertiary, #4169d8) 25%, transparent);
            border-top-color: var(--color-tertiary, #4169d8);
            border-radius: 999px;
            animation: nxg-hx-spin .75s linear infinite;
        }
        @keyframes nxg-hx-spin { to { transform: rotate(360deg); } }
    </style>

    <!-- Mobile Header -->
    <header id="workspace-mobile-header" class="lg:hidden bg-surface p-4 flex justify-between items-center border-b border-secondary/20 sticky top-0 z-40">
        <div class="flex items-center gap-2">
            <a href="admin.php?view=dashboard"
               hx-get="router.php?view=dashboard"
               hx-target="#main-content"
               hx-push-url="admin.php?view=dashboard"
               @click="sidebarOpen = false"
               class="flex items-center gap-2"
               title="NEXGestión">
                <div class="crm-brand-logo crm-brand-logo--sm"></div>
                <span class="font-display font-bold text-lg tracking-tight uppercase">NEXGestión</span>
            </a>
        </div>
        <div class="flex items-center gap-2">
            <?php if ($can_open_media_utility): ?>
            <a href="admin.php?view=media" data-media-utility-open="1" class="<?php echo ui_button_classes('ghost', 'sm', true); ?>" aria-label="Abrir Medios" title="Abrir Medios">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z"></path></svg>
            </a>
            <?php endif; ?>
            <button data-spotlight-open="1" class="<?php echo ui_button_classes('ghost', 'sm', true); ?>" title="Buscar">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
            </button>
            <button id="mobile-sidebar-toggle" @click="sidebarOpen = true" class="<?php echo ui_button_classes('ghost', 'sm', true); ?>">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
            </button>
        </div>
    </header>

    <div id="app-shell" class="flex overflow-visible">
        <!-- Mobile Overlay -->
        <div
            id="mobile-sidebar-backdrop"
            x-show="sidebarOpen"
            @click="sidebarOpen = false"
            class="fixed inset-0 bg-primary/20 backdrop-blur-xs lg:hidden z-40"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
        ></div>

        <!-- Sidebar Navigation -->
        <?php if ($sidebar_style === 'clickup'): ?>
            <div id="sidebar-clickup-shell"
                 data-scroll-allow-top="1"
                 x-data="{
                    sidebarGroup: (() => {
                        try { return String(localStorage.getItem('sideshell_panel_group') || ''); } catch (_) { return ''; }
                    })(),
                    railGroups() {
                        return Array.from(document.querySelectorAll('#sidebar-clickup-shell [data-clickup-rail-group]'))
                            .map((el) => String(el.getAttribute('data-clickup-rail-group') || ''))
                            .filter((id) => id !== '');
                    },
                    resolvedSidebarGroup() {
                        const groups = this.railGroups();
                        if (groups.length === 0) return '';
                        return groups.includes(this.sidebarGroup) ? this.sidebarGroup : groups[0];
                    },
                    isSidebarGroup(id) {
                        return this.resolvedSidebarGroup() === String(id || '');
                    },
                    setSidebarGroup(id) {
                        // Lote «panel del CRM base» (2026-09): pulsar un area del
                        // rail ABRE su menu. Siempre. Nunca lo cierra.
                        //
                        // CRMUI-020f habia hecho del rail un expandir/colapsar:
                        // pulsar el area YA activa cerraba el panel. Con un solo
                        // pin de nucleo (ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS
                        // tiene hoy un unico grupo `crm`, siempre el primero y por
                        // tanto casi siempre el activo), ese atajo convertia al
                        // boton mas usado del shell en un interruptor ciego: quien
                        // pulsaba el icono del CRM para sacar el segundo sidebar
                        // lo que hacia era cerrarlo, y el gesto se leia como que el
                        // boton no hacia nada.
                        //
                        // Colapsar no se pierde: tiene su boton propio y explicito
                        // en la cabecera del panel (.clickup-context-panel__collapse,
                        // views/partials/sidebar_clickup_panel.php), que es donde
                        // un usuario lo busca. Y pulsar un area estando colapsado
                        // sigue expandiendo con ese grupo, como antes.
                        const next = String(id || '');
                        this.sidebarGroup = next;
                        try { localStorage.setItem('sideshell_panel_group', this.sidebarGroup); } catch (_) {}
                        if (!this.sidebarExpanded) { this.toggleSidebarExpanded(); }
                    }
                 }"
                 :class="sidebarExpanded ? 'is-expanded' : ''"
                 class="relative hidden h-full min-h-0 shrink-0 overflow-visible lg:flex">
                <?php
                /*
                 * Superficie intercambiable del lateral (lote «panel del CRM
                 * base», 2026-09). El refresco del sidebar apunta AQUI, no a
                 * #sidebar-clickup-shell.
                 *
                 * El nodo que guarda el x-data del shell -sidebarGroup,
                 * setSidebarGroup(), y el :class que proyecta .is-expanded- no
                 * puede ser nunca el objetivo de un swap de htmx. Cualquier
                 * tercero puede registrar un `htmx:beforeSwap` global que haga
                 * Alpine.destroyTree(e.detail.target) -patron corriente para
                 * evitar efectos huerfanos sobre nodos ya retirados- y, si el
                 * objetivo es el propio shell, ese destroyTree se lleva por
                 * delante su componente: htmx repuebla el interior, Alpine monta
                 * los hijos nuevos, pero el envoltorio ya no tiene efectos, deja
                 * de proyectar .is-expanded y el lateral se queda colapsado para
                 * siempre -pulsar un area cambia el estado y no se ve nada-.
                 *
                 * Con esta capa el objetivo del swap es un nodo SIN estado: que
                 * un tercero lo desmonte no cuesta nada, porque su contenido se
                 * reemplaza igualmente.
                 *
                 * `display: contents` (mas arriba, en la hoja de esta misma
                 * pagina) la deja fuera del flujo: el rail y el panel siguen
                 * siendo hijos de caja de #sidebar-clickup-shell, asi que la
                 * geometria y los selectores de descendencia no cambian.
                 */
                ?>
                <div id="sidebar-clickup-surface">
                    <?php include __DIR__ . '/views/sidebar_clickup.php'; ?>
                </div>
            </div>
            <div class="lg:hidden">
                <aside
                    :class="[sidebarOpen ? 'translate-x-0' : '-translate-x-full', sidebarCollapsed ? 'lg:w-24' : 'lg:w-64']"
                    class="fixed inset-y-0 left-0 z-50 w-64 bg-surface border-r border-secondary/20 transform transition-all duration-300 ease-in-out lg:relative lg:translate-x-0"
                    x-cloak
                >            <div x-data="{ sidebarCollapsed: false }" class="flex flex-col h-full transition-all duration-300" :class="sidebarCollapsed ? 'p-4' : 'p-6'">
                        <!-- Logo Section -->
                        <div class="flex items-center gap-3 mb-6" :class="sidebarCollapsed ? 'justify-center' : ''">
                            <a href="admin.php?view=dashboard"
                               hx-get="router.php?view=dashboard"
                               hx-target="#main-content"
                               hx-push-url="admin.php?view=dashboard"
                               @click="sidebarOpen = false"
                               class="flex items-center gap-3"
                               title="NEXGestión">
                                <div class="crm-brand-logo crm-brand-logo--md"></div>
                                <span class="text-xl font-display font-bold tracking-tight uppercase leading-none" x-show="!sidebarCollapsed">NEXGestión</span>
                            </a>
                        </div>

                        <div class="mb-4">
                            <button
                                type="button"
                                @click="toggleSidebarCollapse()"
                                class="hidden lg:flex w-full items-center rounded-md border border-secondary/20 px-3 py-2 text-secondary hover:text-primary hover:border-secondary/40 transition-all"
                                :class="sidebarCollapsed ? 'justify-center' : 'justify-between'"
                            >
                                <span class="label-mono text-[10px]" x-show="!sidebarCollapsed">Colapsar</span>
                                <svg class="w-4 h-4" :class="sidebarCollapsed ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                            </button>
                        </div>

                        <div id="sidebar-menu-container" data-scroll-allow-top="1" class="flex-1 min-h-0 overflow-y-auto" :class="sidebarCollapsed ? 'pr-0' : 'pr-1'">
                            <?php if ($default_view_is_admin_workspace): ?>
                                <?php include __DIR__ . '/views/sidebar_admin_menu.php'; ?>
                            <?php else: ?>
                                <?php include __DIR__ . '/views/sidebar_menu.php'; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </aside>
            </div>
        <?php else: ?>
        <aside
            id="legacy-sidebar-shell"
            data-sidebar-rail="<?php echo $sidebar_colapsado ? 'collapsed' : 'expanded'; ?>"
            :data-sidebar-rail="sidebarCollapsed ? 'collapsed' : 'expanded'"
            :class="[sidebarOpen ? 'translate-x-0' : '-translate-x-full', sidebarCollapsed ? 'lg:w-24' : 'lg:w-64']"
            class="nxg-rail fixed inset-y-0 left-0 z-50 w-64 bg-surface border-r border-secondary/20 transform transition-all duration-300 ease-in-out lg:relative lg:translate-x-0"
            x-cloak
        >            <div class="nxg-rail__column flex flex-col h-full p-6 transition-all duration-300">
                <!-- Marca pequena + conmutador de carril al lado (CRMUI-061).
                     El conmutador es hidden lg:flex: por debajo de 1024 px este
                     mismo <aside> es el cajon movil y alli no existe colapso. -->
                <div class="nxg-rail__head flex items-center gap-3 mb-6">
                    <a href="admin.php?view=dashboard"
                       hx-get="router.php?view=dashboard"
                       hx-target="#main-content"
                       hx-push-url="admin.php?view=dashboard"
                       @click="sidebarOpen = false"
                       class="nxg-rail__brand flex min-w-0 flex-1 items-center gap-3"
                       title="NEXGestión">
                        <div class="crm-brand-logo crm-brand-logo--md nxg-rail__brand-mark"></div>
                        <span class="nxg-rail__brand-name text-xl font-display font-bold tracking-tight uppercase leading-none truncate">NEXGestión</span>
                    </a>
                    <button
                        type="button"
                        @click="toggleSidebarCollapse()"
                        class="nxg-rail__toggle hidden lg:flex shrink-0 <?php echo ui_button_classes('ghost', 'sm', true); ?>"
                        :aria-expanded="sidebarCollapsed ? 'false' : 'true'"
                        aria-controls="sidebar-menu-container"
                        :title="sidebarCollapsed ? 'Expandir menú' : 'Colapsar menú'"
                    >
                        <span class="sr-only" x-text="sidebarCollapsed ? 'Expandir menú' : 'Colapsar menú'"></span>
                        <svg class="nxg-rail__toggle-icon w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                    </button>
                </div>

                <div id="sidebar-menu-container" class="nxg-rail__nav flex-1 min-h-0 overflow-y-auto pr-1">
                    <?php include __DIR__ . '/views/sidebar_menu.php'; ?>
                </div>

                <!-- Tarjeta de perfil compacta -->
                <div class="nxg-rail__account mt-auto pt-6 border-t border-secondary/10 relative" x-data="{ cuentaMenuAbierto: false }" @keydown.escape.window="cuentaMenuAbierto = false">
                    <button
                        type="button"
                        @click="cuentaMenuAbierto = !cuentaMenuAbierto"
                        @click.outside="cuentaMenuAbierto = false"
                        :aria-expanded="cuentaMenuAbierto ? 'true' : 'false'"
                        class="nxg-rail__account-button w-full flex items-center gap-3 px-2 py-2 rounded-md hover:bg-neutral/40 transition-all min-h-[56px]"
                        title="<?php echo s($current_user_name . ' · ' . $current_group_name); ?>"
                    >
                        <img src="<?php echo s($current_user_avatar_url); ?>" alt="<?php echo s($current_user_name); ?>" class="nxg-rail__account-avatar w-10 h-10 rounded-xs bg-surface border border-secondary/20 object-cover shrink-0">
                        <div class="nxg-rail__account-identity overflow-hidden text-left flex-1">
                            <p class="nxg-rail__account-name text-xs font-bold truncate text-primary uppercase"><?php echo s($current_user_name); ?></p>
                            <p class="nxg-rail__account-mail label-mono text-[9px] text-secondary truncate"><?php echo s($current_user_email); ?></p>
                            <p class="nxg-rail__account-role label-mono text-[9px] text-secondary truncate"><?php echo s($current_group_name); ?></p>
                        </div>
                        <svg class="nxg-rail__account-caret w-4 h-4 text-secondary" :class="cuentaMenuAbierto ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </button>

                    <div
                        x-show="cuentaMenuAbierto"
                        x-transition
                        class="nxg-rail__account-menu mt-2 w-full border border-secondary/20 rounded-md shadow-xl overflow-hidden z-[75]"
                    >
                        <div class="px-3 py-2 border-b border-secondary/10">
                            <p class="label-mono text-[9px] text-secondary truncate uppercase"><?php echo s($current_group_name); ?></p>
                        </div>
                        <a
                            href="admin.php?view=perfil"
                            hx-get="router.php?view=perfil"
                            hx-target="#main-content"
                            hx-push-url="admin.php?view=perfil"
                            @click="cuentaMenuAbierto = false; sidebarOpen = false"
                            class="block px-3 py-2 label-mono text-[10px] text-primary hover:bg-neutral/40 transition-colors"
                        >
                            Mi perfil
                        </a>
                        <?php if ($can_view_any_admin_config): ?>
                        <a
                            href="admin.php?view=configuracion"
                            hx-get="router.php?view=configuracion"
                            hx-target="#main-content"
                            hx-push-url="admin.php?view=configuracion"
                            @click="cuentaMenuAbierto = false; sidebarOpen = false"
                            class="block px-3 py-2 label-mono text-[10px] text-primary hover:bg-neutral/40 transition-colors"
                        >
                            Ajustes
                        </a>
                        <?php endif; ?>
                        <button
                            type="button"
                            data-accessibility-open="1"
                            @click="cuentaMenuAbierto = false; sidebarOpen = false"
                            class="block w-full px-3 py-2 label-mono text-[10px] text-primary text-left hover:bg-neutral/40 transition-colors"
                        >
                            Accesibilidad
                        </button>
                        <a
                            href="logout.php"
                            class="block px-3 py-2 label-mono text-[10px] text-red-700 hover:bg-red-500/10 transition-colors"
                        >
                            Cerrar sesión
                        </a>
                    </div>
                </div>
            </div>
        </aside>
        <?php endif; ?>

        <!-- Main Workspace Area -->
        <main id="workspace-main" class="flex-1 flex flex-col min-w-0 bg-neutral relative">
            <div id="admin-backdrop" class="absolute inset-0 pointer-events-none"></div>
            <!-- Header (Desktop Optimized) -->
            <header id="workspace-header" data-ds-component="app-topbar" class="hidden lg:flex shrink-0 items-center justify-between px-4 xl:px-5 py-0.5 border-b border-secondary/10 bg-surface z-[170] relative">
                <?php include __DIR__ . '/views/partials/core_workspace_context_nav.php'; ?>
                <div class="workspace-promo">
                    <i <?php echo core_icon_attrs('sparkles', 'workspace-promo__icon'); ?> aria-hidden="true"></i>
                    <span class="workspace-promo__messages">
                        <?php foreach ($workspace_promo_items as $workspace_promo_item): ?>
                            <?php if ($workspace_promo_item['weather'] && $workspace_promo_weather !== null): ?>
                                <span class="workspace-promo__message workspace-promo__message--weather" title="<?php echo s($workspace_promo_weather['place']); ?> · Datos de MET Norway; ubicación de GeoNames vía Zippopotam.us">
                                    <span aria-hidden="true"><?php echo s($workspace_promo_weather['icon']); ?></span>
                                    <span><?php echo s((string) $workspace_promo_weather['temperature']); ?> °C</span>
                                    <a href="https://api.met.no/doc/License.html" target="_blank" rel="noopener noreferrer" title="Datos meteorológicos de MET Norway, licencia CC BY 4.0">MET Norway</a>
                                </span>
                            <?php else: ?>
                                <span class="workspace-promo__message"><?php echo s($workspace_promo_item['text']); ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </span>
                </div>
                <div class="workspace-shell-context flex items-center gap-3 min-w-0">
                    <button
                        id="crm-back-button"
                        type="button"
                        hx-get="router.php?view=dashboard"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=dashboard"
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                        Volver al CRM
                    </button>
                    <span id="admin-mode-badge" class="items-center rounded-full border border-tertiary/25 bg-tertiary/10 px-2 py-0.5 label-mono text-[8px] uppercase tracking-[0.22em] text-tertiary">Modo admin</span>
                </div>
                <div class="workspace-topbar-actions">
                    <div id="topbar-icons-container" class="topbar-utility-icons">
                        <?php include __DIR__ . '/views/topbar_icons.php'; ?>
                    </div>
                    <?php if ($can_open_spotlight): ?>
                    <button
                        type="button"
                        data-spotlight-open="1"
                        class="topbar-search-trigger"
                        title="Buscar (Ctrl+K)"
                    >
                        <svg class="w-4 h-4 text-secondary group-hover:text-tertiary transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        <span class="label-mono text-[9px] text-secondary/70">Ctrl+K</span>
                    </button>
                    <?php endif; ?>
                    <div class="topbar-primary-tools">
                    <?php if ($can_open_launchpad): ?>
                    <button
                        type="button"
                        data-launchpad-open="1"
                        data-motion-pop="1"
                        class="topbar-tool-button"
                        title="Launchpad de módulos"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"></path>
                        </svg>
                    </button>
                    <?php endif; ?>
                    <?php if ($can_open_media_utility): ?>
                    <a href="admin.php?view=media" data-media-utility-open="1" class="topbar-tool-button" aria-label="Abrir Medios" title="Abrir Medios">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z"></path></svg>
                    </a>
                    <?php endif; ?>
                    </div>
                    <div class="topbar-tool-cluster topbar-tool-cluster--secondary">
                    <?php
                    $can_top_automations = true;
                    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
                        $can_top_automations = $gestor_modulos->tienePermiso('crm_core', 'configuracion_triggers.ver', isset($current_group_id) ? (int) $current_group_id : null);
                    }
                    ?>
                    <?php if ($can_top_automations): ?>
                    <button
                        hx-get="router.php?view=configuracion&section=configuracion_triggers"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=configuracion&section=configuracion_triggers"
                        class="topbar-tool-button topbar-tool-button--automation group"
                        title="Automatizar"
                    >
                        <i <?php echo core_icon_attrs('workflow', 'w-5 h-5'); ?>></i>
                    </button>
                    <?php endif; ?>
                    <?php
                    $can_top_observatory = true;
                    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
                        $can_top_observatory = $gestor_modulos->tienePermiso('crm_core', 'configuracion_auditoria.ver', isset($current_group_id) ? (int) $current_group_id : null);
                    }
                    ?>
                    <?php if ($can_top_observatory): ?>
                    <button
                        hx-get="router.php?view=configuracion&section=configuracion_auditoria&audit_mode=office"
                        hx-target="#main-content"
                        hx-push-url="admin.php?view=configuracion&section=configuracion_auditoria&audit_mode=office"
                        class="topbar-tool-button topbar-tool-button--observatory group"
                        title="Modo oficina"
                        aria-label="Abrir Modo oficina"
                    >
                        <i <?php echo core_icon_attrs('building-2', 'w-5 h-5'); ?>></i>
                    </button>
                    <?php endif; ?>
                    <?php include __DIR__ . '/views/partials/corechat/launcher.php'; ?>
                    <?php if ($can_open_campaigns): ?>
                    <button
                        id="email-campaigns-top"
                        type="button"
                        class="topbar-tool-button group"
                        title="Campañas Email"
                    >
                        <svg class="w-4 h-4 text-secondary group-hover:text-tertiary transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 6.5v11m0-11L18.5 4v16L11 17.5m0-11H7a3 3 0 00-3 3v5a3 3 0 003 3h4"></path></svg>
                    </button>
                    <?php endif; ?>
                    <?php if (!empty($can_open_internal_store)): ?>
                    <button type="button"
                            data-internal-store-open
                            class="topbar-tool-button"
                            title="Tienda de módulos"
                            aria-haspopup="dialog"
                            aria-controls="internal-module-store">
                        <i <?php echo core_icon_attrs('shopping-bag', 'w-4 h-4'); ?>></i>
                        <span class="sr-only">Tienda de módulos</span>
                    </button>
                    <?php endif; ?>
                    </div>
                </div>
            </header>

            <!-- Dynamic Fragment Container -->
            <div id="main-content" data-ds-component="workspace" data-ds-page-root="1" data-ds-page="<?php echo s($default_view); ?>" data-ds-view-family="<?php echo s($theme_view_family); ?>" class="flex-1 overflow-y-auto" hx-get="<?php echo s($default_view_route); ?>" hx-trigger="load" hx-sync="this:replace" hx-history-elt>
                <!-- Initial Loader -->
                <div class="nxg-initial-loader" role="status" aria-live="polite">
                    <span class="crm-brand-logo crm-brand-logo--sm" aria-hidden="true"></span>
                    <span class="nxg-initial-loader__bar" aria-hidden="true"></span>
                    <span class="label-mono text-xs">Iniciando interfaz...</span>
                </div>
            </div>

            <style>
                @keyframes progress {
                    0% { transform: translateX(-100%); }
                    100% { transform: translateX(100%); }
                }
            </style>

            <!-- HTMX Indicator -->
            <div class="htmx-indicator fixed bottom-6 right-6 z-50">
                <div class="bg-surface border border-tertiary px-3 py-1.5 rounded-xs flex items-center gap-2 shadow-xs">
                    <div class="w-1.5 h-1.5 bg-tertiary rounded-full animate-ping"></div>
                    <span class="label-mono text-[9px] text-primary">Sincronizando...</span>
                </div>
            </div>
        </main>
    </div>

    <!-- Mount persistente para modales contextuales HTMX; no se reemplaza al navegar por el workspace. -->
    <div id="group-permission-modal-container" aria-live="polite"></div>


    <div id="spotlight-modal" class="hidden fixed inset-0 z-[80]" aria-hidden="true" inert>
        <div id="spotlight-backdrop" class="absolute inset-0 bg-primary/45 backdrop-blur-xs"></div>
        <div class="relative h-full w-full flex items-start justify-center p-4 md:p-8">
            <div id="spotlight-panel" class="w-full max-w-3xl bg-surface border border-secondary/20 rounded-lg shadow-xl overflow-hidden mt-8 md:mt-12">
                <div class="px-4 py-3 border-b border-secondary/10 flex items-center gap-3">
                    <svg class="w-4 h-4 text-secondary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    <input
                        id="spotlight-input"
                        type="text"
                        name="q"
                        autocomplete="off"
                        placeholder="Buscar usuarios, clientes, leads..."
                        class="w-full bg-transparent outline-hidden text-sm text-primary placeholder:text-secondary"
                        hx-get="router.php?view=spotlight"
                        hx-target="#spotlight-results"
                        hx-trigger="keyup changed delay:180ms, search"
                    >
                    <button id="spotlight-close" type="button" class="<?php echo ui_button_classes('ghost', 'sm', true); ?>">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                <div id="spotlight-suggestions" data-auto-animate="1" class="hidden border-b border-secondary/10 bg-neutral/20"></div>
                <div id="spotlight-feedback" class="hidden px-3 py-2 border-b text-xs"></div>
                <div id="spotlight-results" data-auto-animate="1" class="max-h-[65vh] overflow-y-auto"></div>
            </div>
        </div>
    </div>

    <div id="accessibility-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="accessibility-title" aria-describedby="accessibility-description" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="core-pines-modal__eyebrow">Preferencias personales · Este navegador</p><h2 id="accessibility-title" class="core-pines-modal__title">Accesibilidad</h2><p id="accessibility-description" class="core-pines-modal__description">Ajusta la lectura, el foco y el movimiento. Los cambios se aplican al instante y puedes restablecerlos cuando quieras.</p></div>
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar accesibilidad"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg></button>
                </header>
                <div class="core-pines-modal__content a11y-preferences-grid">
                    <fieldset class="a11y-preferences-group"><legend>Visibilidad y navegación</legend>
                        <label class="core-pines-choice"><input type="checkbox" class="m-0 <?php echo ui_field_classes('choice'); ?>" data-a11y-high-contrast="1"><span><strong>Alto contraste</strong><small>Refuerza colores, bordes y controles.</small></span></label>
                        <label class="core-pines-choice"><input type="checkbox" class="m-0 <?php echo ui_field_classes('choice'); ?>" data-a11y-focus-visible="1"><span><strong>Foco reforzado</strong><small>Hace más visible el elemento que manejas con teclado.</small></span></label>
                        <label class="core-pines-choice"><input type="checkbox" class="m-0 <?php echo ui_field_classes('choice'); ?>" data-a11y-underlined-links="1"><span><strong>Subrayar enlaces</strong><small>Distingue enlaces del texto normal en todo el CRM.</small></span></label>
                    </fieldset>
                    <fieldset class="a11y-preferences-group"><legend>Lectura y movimiento</legend>
                        <label class="core-pines-choice"><input type="checkbox" class="m-0 <?php echo ui_field_classes('choice'); ?>" data-a11y-reduce-motion="1"><span><strong>Reducir movimiento</strong><small>Evita animaciones no esenciales y desplazamientos suaves.</small></span></label>
                        <label class="a11y-field"><span>Escala de interfaz</span><select data-a11y-scale="1" data-core-select data-core-select-engine="native" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>"><option value="100">Predeterminada</option><option value="112">Grande</option><option value="125">Muy grande</option><option value="140">Extra grande</option></select></label>
                        <label class="a11y-field"><span>Altura de línea</span><select data-a11y-line-height="1" data-core-select data-core-select-engine="native" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>"><option value="0">Predeterminada</option><option value="1">Cómoda</option><option value="2">Amplia</option></select></label>
                        <label class="a11y-field"><span>Espaciado entre palabras</span><select data-a11y-word-spacing="1" data-core-select data-core-select-engine="native" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>"><option value="0">Predeterminado</option><option value="1">Cómodo</option><option value="2">Amplio</option></select></label>
                    </fieldset>
                </div>
                <footer class="core-pines-modal__footer"><button type="button" data-accessibility-reset="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Restablecer preferencias</button><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar y cerrar</button></footer>
            </section>
        </div>
    </div>

    <div id="launchpad-overlay" class="hidden fixed inset-0 bg-primary/30 backdrop-blur-xs" style="z-index:120" data-open="0" aria-hidden="true">
        <div class="absolute inset-0" data-launchpad-close="1"></div>
        <div id="launchpad-shell" class="relative h-full w-full flex items-center justify-center p-4 md:p-8">
            <div id="launchpad-card" class="relative w-full">

                <!-- Header: búsqueda + cerrar -->
                <div class="flex items-center gap-2 px-4 py-3 border-b border-secondary/10">
                    <div class="relative flex-1">
                        <div class="absolute inset-y-0 left-3 flex items-center pointer-events-none">
                            <svg class="w-4 h-4 text-secondary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        </div>
                        <input
                            id="launchpad-search"
                            type="text"
                            autocomplete="off"
                            class="pl-9 <?php echo ui_field_classes('text'); ?>"
                            placeholder="Buscar módulo..."
                        >
                    </div>
                    <button type="button" data-launchpad-close="1"
                        class="<?php echo ui_button_classes('secondary', 'sm', true); ?> shrink-0"
                        aria-label="Cerrar launchpad">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>

                <?php include __DIR__ . '/views/partials/launchpad_catalog.php'; ?>
            </div>
        </div>
    </div>
    <?php if ($can_open_media_utility): ?>
        <?php include __DIR__ . '/views/partials/media_utility.php'; ?>
    <?php endif; ?>
    <?php if ($first_setup_wizard_show): ?>
    <div id="first-setup-wizard-modal" class="fixed inset-0 z-[90]">
        <div class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
        <div class="relative h-full w-full flex items-center justify-center p-4 md:p-8">
            <div class="w-full max-w-4xl max-h-[90vh] overflow-hidden bg-surface border border-secondary/20 rounded-lg shadow-xl">
                <div class="px-5 py-4 border-b border-secondary/10 flex items-center justify-between">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Primera configuración</p>
                        <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight">Asistente Inicial</h3>
                    </div>
                    <span id="first-setup-wizard-step-label" class="label-mono text-[10px] text-secondary">Paso 1/3</span>
                </div>

                <form id="first-setup-wizard-form" class="p-5 md:p-6 overflow-y-auto max-h-[65vh] space-y-6">
                    <input type="hidden" name="decision" id="first-setup-wizard-decision" value="finish">

                    <section data-wizard-step="0" class="space-y-4">
                        <h4 class="font-semibold text-primary">Datos del negocio</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Nombre comercial</span>
                                <input type="text" name="business_name" value="<?php echo s((string) ($first_setup_wizard_settings['business_name'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Razón social</span>
                                <input type="text" name="business_legal_name" value="<?php echo s((string) ($first_setup_wizard_settings['business_legal_name'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">NIF/CIF</span>
                                <input type="text" name="business_tax_id" value="<?php echo s((string) ($first_setup_wizard_settings['business_tax_id'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Teléfono</span>
                                <input type="text" name="business_phone" value="<?php echo s((string) ($first_setup_wizard_settings['business_phone'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Email</span>
                                <input type="email" name="business_email" value="<?php echo s((string) ($first_setup_wizard_settings['business_email'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Web</span>
                                <input type="url" name="business_website" value="<?php echo s((string) ($first_setup_wizard_settings['business_website'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Política privacidad</span>
                                <input type="url" name="business_privacy_policy_url" value="<?php echo s((string) ($first_setup_wizard_settings['business_privacy_policy_url'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">País</span>
                                <input type="text" name="business_country" value="<?php echo s((string) ($first_setup_wizard_settings['business_country'] ?? 'España')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                        </div>
                        <label class="block">
                            <span class="label-mono text-[10px] text-secondary">Dirección</span>
                            <input type="text" name="business_address" value="<?php echo s((string) ($first_setup_wizard_settings['business_address'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                        </label>
                    </section>

                    <section data-wizard-step="1" class="space-y-4 hidden">
                        <h4 class="font-semibold text-primary">SMTP</h4>
                        <label class="inline-flex items-center gap-2 text-sm text-primary">
                            <input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" name="smtp_enabled" value="1" <?php echo ((string) ($first_setup_wizard_settings['smtp_enabled'] ?? '0')) === '1' ? 'checked' : ''; ?>>
                            Activar envío por SMTP
                        </label>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Host</span>
                                <input type="text" name="smtp_host" value="<?php echo s((string) ($first_setup_wizard_settings['smtp_host'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Puerto</span>
                                <input type="number" name="smtp_port" min="1" max="65535" value="<?php echo s((string) ($first_setup_wizard_settings['smtp_port'] ?? '587')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Cifrado</span>
                                <select name="smtp_encryption" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                                    <?php $smtpEnc = strtolower(trim((string) ($first_setup_wizard_settings['smtp_encryption'] ?? 'tls'))); ?>
                                    <option value="none" <?php echo $smtpEnc === 'none' ? 'selected' : ''; ?>>Sin cifrado</option>
                                    <option value="ssl" <?php echo $smtpEnc === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                    <option value="tls" <?php echo $smtpEnc === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Usuario</span>
                                <input type="text" name="smtp_username" value="<?php echo s((string) ($first_setup_wizard_settings['smtp_username'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Contraseña</span>
                                <input type="password" name="smtp_password" value="" placeholder="Dejar vacío para conservar" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Nombre remitente</span>
                                <input type="text" name="smtp_from_name" value="<?php echo s((string) ($first_setup_wizard_settings['smtp_from_name'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block md:col-span-2">
                                <span class="label-mono text-[10px] text-secondary">Email remitente</span>
                                <input type="email" name="smtp_from_email" value="<?php echo s((string) ($first_setup_wizard_settings['smtp_from_email'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                        </div>
                    </section>

                    <section data-wizard-step="2" class="space-y-4 hidden">
                        <h4 class="font-semibold text-primary">Antibot de login (Turnstile)</h4>
                        <?php $wizardCaptchaProvider = strtolower(trim((string) ($first_setup_wizard_settings['captcha_provider'] ?? 'none'))); ?>
                        <label class="block">
                            <span class="label-mono text-[10px] text-secondary">Proveedor</span>
                            <select name="captcha_provider" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                                <option value="none" <?php echo $wizardCaptchaProvider === 'none' ? 'selected' : ''; ?>>Desactivado</option>
                                <option value="turnstile" <?php echo $wizardCaptchaProvider === 'turnstile' ? 'selected' : ''; ?>>Cloudflare Turnstile</option>
                            </select>
                        </label>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Site Key</span>
                                <input type="text" name="captcha_site_key" value="<?php echo s((string) ($first_setup_wizard_settings['captcha_site_key'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                            <label class="block">
                                <span class="label-mono text-[10px] text-secondary">Secret Key</span>
                                <input type="password" name="captcha_secret_key" value="" placeholder="Dejar vacío para conservar" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                            </label>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <label class="inline-flex items-center gap-2 text-sm text-primary">
                                <input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" name="captcha_enforced_staff" value="1" <?php echo ((string) ($first_setup_wizard_settings['captcha_enforced_staff'] ?? '0')) === '1' ? 'checked' : ''; ?>>
                                Exigir captcha en staff
                            </label>
                            <label class="inline-flex items-center gap-2 text-sm text-primary">
                                <input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" name="captcha_enforced_portal" value="1" <?php echo ((string) ($first_setup_wizard_settings['captcha_enforced_portal'] ?? '0')) === '1' ? 'checked' : ''; ?>>
                                Exigir captcha en portal cliente
                            </label>
                        </div>
                    </section>

                    <input type="hidden" name="public_rate_limit_read_per_min" value="180">
                    <input type="hidden" name="public_rate_limit_write_per_min" value="30">
                </form>

                <div class="px-5 py-4 border-t border-secondary/10 bg-neutral/20">
                    <div id="first-setup-wizard-feedback" class="hidden mb-3 px-3 py-2 rounded border text-xs"></div>
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <button type="button" id="first-setup-wizard-prev" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Atrás</button>
                            <button type="button" id="first-setup-wizard-next" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Siguiente</button>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" id="first-setup-wizard-dismiss" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Descartar para siempre</button>
                            <button type="button" id="first-setup-wizard-finish" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Guardar y finalizar</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($guided_onboarding_show): ?>
    <div id="crm-guided-onboarding-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-dismissible="false" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="crm-guided-onboarding-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-xl">
                <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Bienvenida a NEXGestión</p><h3 id="crm-guided-onboarding-title" class="core-pines-modal__title">Conoce tu CRM</h3><p class="core-pines-modal__description">Te mostraremos las áreas a las que tienes acceso.</p></div><span id="crm-guided-onboarding-progress" class="label-mono text-[10px] text-secondary"></span></header>
                <div class="core-pines-modal__content"><div class="rounded-lg border border-secondary/15 bg-neutral/30 p-5"><p id="crm-guided-onboarding-area" class="label-mono text-[10px] text-tertiary uppercase"></p><h4 id="crm-guided-onboarding-step-title" class="mt-2 text-xl font-display font-bold text-primary"></h4><p id="crm-guided-onboarding-step-text" class="mt-2 text-sm text-secondary"></p></div><p id="crm-guided-onboarding-feedback" class="mt-3 text-sm text-red-700" hidden></p></div>
                <footer class="core-pines-modal__footer flex-wrap gap-2"><button type="button" id="crm-guided-onboarding-dismiss" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Omitir bienvenida</button><div class="ml-auto flex gap-2"><button type="button" id="crm-guided-onboarding-next" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Siguiente</button><button type="button" id="crm-guided-onboarding-open" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Ver esta área</button></div></footer>
            </section>
        </div>
    </div>
    <?php endif; ?>

    <!-- View Title Handler -->
    <script>
        window.__firstSetupWizard = <?php echo json_encode([
            'show' => $first_setup_wizard_show,
            'endpoint' => 'router.php?view=configuracion_seguridad&action=first_setup_wizard&ajax=1',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        window.CRMCurrentUser = <?php echo json_encode([
            'id' => (int) $current_user_id,
            'name' => (string) $current_user_name,
            'email' => (string) $current_user_email,
            'avatarUrl' => (string) $current_user_avatar_url,
            'initials' => strtoupper(substr(trim((string) $current_user_name), 0, 2)),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        window.__crmGuidedOnboarding = <?php echo json_encode([
            'show' => $guided_onboarding_show,
            'step' => max(0, (int) ($guided_onboarding_state['step'] ?? 0)),
            'endpoint' => 'router.php?view=onboarding&action=save_state',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

        // Re-inyeccion del layout: un history-MISS de HTMX vuelve a pedir la
        // pagina COMPLETA por XHR y reejecuta estos <script>. Con `const` el
        // segundo paso moria con «finishSidebarClickupRefresh has already been
        // declared», un SyntaxError que se llevaba por delante el resto del
        // swap. Cuatro modulos habian puesto htmx.config.refreshOnHistoryMiss
        // para esquivarlo y dejaron escrito que el arreglo tocaba al core.
        // Aqui esta: asignacion idempotente sobre window, sin ligadura lexica.
        window.finishSidebarClickupRefresh = window.finishSidebarClickupRefresh || function () {
            window.__sidebarClickupRefreshing = false;
            if (!window.__sidebarClickupRefreshQueued) {
                return;
            }
            window.__sidebarClickupRefreshQueued = false;
            const scheduleRefresh = typeof window.requestAnimationFrame === 'function'
                ? window.requestAnimationFrame.bind(window)
                : function (callback) { window.setTimeout(callback, 0); };
            scheduleRefresh(function () {
                document.body.dispatchEvent(new Event('sidebarActualizado'));
            });
        };

        document.body.addEventListener('sidebarActualizado', function () {
            if (!window.htmx) {
                return;
            }
            if (window.__sidebarClickupRefreshing) {
                window.__sidebarClickupRefreshQueued = true;
                return;
            }
            try {
                const currentSidebarContext = (function () {
                    try {
                        const current = new URL(window.location.href);
                        const params = new URLSearchParams();
                        params.set('active_view', String(current.searchParams.get('view') || 'dashboard'));
                        const activeSection = String(current.searchParams.get('section') || '').trim();
                        if (activeSection !== '') {
                            params.set('active_section', activeSection);
                        }
                        const activeModo = String(current.searchParams.get('modo') || '').trim();
                        if (activeModo !== '') {
                            params.set('active_modo', activeModo);
                        }
                        return params.toString();
                    } catch (_) {
                        return 'active_view=dashboard';
                    }
                })();
                const clickupSurface = document.getElementById('sidebar-clickup-surface');
                if (clickupSurface) {
                    window.__sidebarClickupRefreshing = true;
                    window.htmx.ajax('GET', 'router.php?view=sidebar_clickup_fragment&' + currentSidebarContext, { target: '#sidebar-clickup-surface', swap: 'innerHTML' });
                }

                document.querySelectorAll('#sidebar-menu-container').forEach(function (el) {
                    if (el instanceof HTMLElement && !el.closest('#sidebar-clickup-shell')) {
                        window.htmx.ajax('GET', 'router.php?view=sidebar_menu_fragment&' + currentSidebarContext, { target: el, swap: 'innerHTML' });
                    }
                });

                const topbar = document.getElementById('topbar-icons-container');
                if (topbar) {
                    if (typeof window.crmCloseAllTopMenus === 'function') {
                        window.crmCloseAllTopMenus();
                    }
                    window.htmx.ajax('GET', 'router.php?view=topbar_icons_fragment', { target: '#topbar-icons-container', swap: 'innerHTML' });
                }

                <?php if ($can_open_launchpad): ?>
                const launchpadCatalog = document.getElementById('launchpad-catalog');
                if (launchpadCatalog) {
                    window.htmx.ajax('GET', 'router.php?view=launchpad_fragment', { target: '#launchpad-catalog', swap: 'innerHTML', select: '#launchpad-catalog > *' });
                }
                <?php endif; ?>
            } catch (_) {
                finishSidebarClickupRefresh();
            }
        });

        window.handleSidebarRevalidate = window.handleSidebarRevalidate || function () {
            const now = Date.now();
            const lastRun = Number(window.__sidebarClickupLastRevalidateAt || 0);
            if (window.__sidebarClickupRefreshing) {
                return;
            }
            if (lastRun > 0 && (now - lastRun) < 1200) {
                return;
            }
            window.__sidebarClickupLastRevalidateAt = now;
            document.body.dispatchEvent(new Event('sidebarActualizado'));
        };
        document.body.addEventListener('crm-sidebar-revalidate', handleSidebarRevalidate);
        window.addEventListener('crm-sidebar-revalidate', handleSidebarRevalidate);

        document.body.addEventListener('htmx:afterSwap', function (evt) {
            const target = evt?.target;
            if (!(target instanceof HTMLElement)) {
                return;
            }
            if (target.id !== 'sidebar-clickup-surface') {
                return;
            }
            // CRMUI-020d: no hay flyout que reabrir. El grupo abierto del panel
            // vive en el x-data de #sidebar-clickup-shell, que el swap ya no
            // toca -apunta a #sidebar-clickup-surface, un nodo sin estado-,
            // respaldado por localStorage.
            const finishSidebarSwap = function () {
                finishSidebarClickupRefresh();
            };

            // Alpine 3 observa por sí mismo los nodos añadidos por HTMX. Invocar
            // initTree aquí volvería a registrar los @click del fragmento. El
            // siguiente frame sólo restaura estado una vez terminado ese montaje.
            if (typeof window.requestAnimationFrame === 'function') {
                window.requestAnimationFrame(finishSidebarSwap);
            } else {
                window.setTimeout(finishSidebarSwap, 0);
            }
        });

        document.body.addEventListener('htmx:afterRequest', function (evt) {
            const target = evt?.detail?.target;
            if (!(target instanceof HTMLElement) || target.id !== 'sidebar-clickup-surface') {
                return;
            }
            if (evt?.detail?.successful === false) {
                finishSidebarClickupRefresh();
            }
        });

        document.body.addEventListener('htmx:afterSwap', function (evt) {
            const target = evt?.target;
            if (!(target instanceof HTMLElement) || target.id !== 'main-content') {
                return;
            }
            if (typeof window.__crmReconcileMainRequestState === 'function') {
                window.__crmReconcileMainRequestState();
            }
        });

        document.body.addEventListener('htmx:afterSwap', function (evt) {
            const target = evt?.target;
            if (!(target instanceof HTMLElement) || target.id !== 'topbar-icons-container') {
                return;
            }
            try {
                if (typeof window.crmCloseAllTopMenus === 'function') {
                    window.crmCloseAllTopMenus();
                }
                syncFloatingTopMenus();
            } catch (_) {}
        });

        if (!window.__crmShellScrollBindingsAttached) {
            document.body.addEventListener('htmx:afterSwap', function(evt) {
                if (evt?.target?.id === 'main-content' && window.htmx) {
                    const requestPath = evt?.detail?.pathInfo?.requestPath || evt?.detail?.requestConfig?.path || '';
                    const query = requestPath.includes('?') ? requestPath.split('?')[1] : '';
                    const view = new URLSearchParams(query).get('view');
                    if (view) {
                        const mainContent = document.getElementById('main-content');
                        if (mainContent instanceof HTMLElement) {
                            const themeViewFamilies = <?php echo json_encode($theme_view_family_map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                            const family = view.indexOf('configuracion_') === 0
                                ? 'settings'
                                : (themeViewFamilies[view] || 'workspace');
                            mainContent.dataset.dsPage = view;
                            mainContent.dataset.dsViewFamily = family;
                        }
                        const shell = document.body;
                        const alpineRoot = shell;
                        const adminViews = <?php echo json_encode(array_values($admin_workspace_views), JSON_UNESCAPED_UNICODE); ?>;
                        const nextAdminMode = adminViews.includes(view);
                        shell.classList.toggle('admin-workspace', nextAdminMode);
                        if (alpineRoot && alpineRoot._x_dataStack && alpineRoot._x_dataStack[0] && typeof alpineRoot._x_dataStack[0].setAdminMode === 'function') {
                            alpineRoot._x_dataStack[0].setAdminMode(nextAdminMode);
                        }
                        document.body.dispatchEvent(new Event('sidebarActualizado'));
                    }

                    // El dashboard carga GridStack de forma diferida. Un enlace de
                    // navegación puede completar el swap antes de que sus assets
                    // queden disponibles; reintentar aquí es seguro e idempotente.
                    if (view === 'dashboard' && typeof window.CRMInitializeDashboardGrid === 'function') {
                        window.requestAnimationFrame(function () {
                            window.CRMInitializeDashboardGrid();
                        });
                    }

                }
            });

            window.__crmShellScrollBindingsAttached = true;
        }

        (function () {
            const cfg = window.__firstSetupWizard || {};
            if (!cfg.show) {
                return;
            }
            const modal = document.getElementById('first-setup-wizard-modal');
            const form = document.getElementById('first-setup-wizard-form');
            const decisionInput = document.getElementById('first-setup-wizard-decision');
            const stepLabel = document.getElementById('first-setup-wizard-step-label');
            const prevBtn = document.getElementById('first-setup-wizard-prev');
            const nextBtn = document.getElementById('first-setup-wizard-next');
            const dismissBtn = document.getElementById('first-setup-wizard-dismiss');
            const finishBtn = document.getElementById('first-setup-wizard-finish');
            const feedback = document.getElementById('first-setup-wizard-feedback');
            if (!(modal instanceof HTMLElement) || !(form instanceof HTMLElement)) {
                return;
            }

            const steps = Array.from(form.querySelectorAll('[data-wizard-step]'));
            let current = 0;
            const total = steps.length;

            const showFeedback = function (ok, message) {
                if (!(feedback instanceof HTMLElement)) return;
                feedback.classList.remove('hidden', 'border-red-500/30', 'bg-red-500/10', 'text-red-700', 'border-emerald-500/30', 'bg-emerald-500/10', 'text-emerald-700');
                feedback.classList.add(ok ? 'border-emerald-500/30' : 'border-red-500/30');
                feedback.classList.add(ok ? 'bg-emerald-500/10' : 'bg-red-500/10');
                feedback.classList.add(ok ? 'text-emerald-700' : 'text-red-700');
                feedback.textContent = message || (ok ? 'Operación completada.' : 'No se pudo completar la operación.');
            };

            const renderStep = function () {
                steps.forEach(function (node, idx) {
                    node.classList.toggle('hidden', idx !== current);
                });
                if (stepLabel) {
                    stepLabel.textContent = 'Paso ' + (current + 1) + '/' + total;
                }
                if (prevBtn) prevBtn.disabled = current === 0;
                if (nextBtn) nextBtn.disabled = current >= (total - 1);
            };

            const postDecision = function (decision) {
                if (!(decisionInput instanceof HTMLInputElement)) {
                    return;
                }
                decisionInput.value = decision;
                const formData = new FormData(form);
                fetch(String(cfg.endpoint || ''), {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'HX-Request': 'true'
                    }
                }).then(function (response) {
                    return response.json().catch(function () { return { ok: false, error: 'Respuesta inválida del servidor.' }; });
                }).then(function (data) {
                    const ok = !!(data && data.ok);
                    const msg = String((data && (data.message || data.error)) || '');
                    if (ok) {
                        if (decision === 'dismiss') {
                            showFeedback(true, msg || 'Asistente descartado para todos los administradores. Puedes configurarlo desde admin.php (Ajustes).');
                        } else {
                            showFeedback(true, msg || 'Configuración guardada correctamente.');
                        }
                        window.setTimeout(function () {
                            modal.classList.add('hidden');
                            if (decision === 'finish') {
                                if (typeof window.crmRequestMainContentRefresh === 'function') {
                                    window.crmRequestMainContentRefresh({ delayMs: 0 });
                                } else {
                                    // Fallback técnico si el shell todavía no ha inicializado HTMX.
                                    window.location.reload();
                                }
                            }
                        }, 900);
                        return;
                    }
                    showFeedback(false, msg || 'No se pudo completar la operación.');
                }).catch(function () {
                    showFeedback(false, 'Error de red al guardar el asistente.');
                });
            };

            if (prevBtn) {
                prevBtn.addEventListener('click', function () {
                    if (current > 0) {
                        current -= 1;
                        renderStep();
                    }
                });
            }
            if (nextBtn) {
                nextBtn.addEventListener('click', function () {
                    if (current < total - 1) {
                        current += 1;
                        renderStep();
                    }
                });
            }
            if (finishBtn) {
                finishBtn.addEventListener('click', function () {
                    postDecision('finish');
                });
            }
            if (dismissBtn) {
                dismissBtn.addEventListener('click', function () {
                    postDecision('dismiss');
                });
            }

            renderStep();
        })();

        (function () {
            const cfg = window.__crmGuidedOnboarding || {};
            if (!cfg.show) return;
            const modal = document.getElementById('crm-guided-onboarding-modal');
            const title = document.getElementById('crm-guided-onboarding-step-title');
            const text = document.getElementById('crm-guided-onboarding-step-text');
            const area = document.getElementById('crm-guided-onboarding-area');
            const progress = document.getElementById('crm-guided-onboarding-progress');
            const feedback = document.getElementById('crm-guided-onboarding-feedback');
            const next = document.getElementById('crm-guided-onboarding-next');
            const open = document.getElementById('crm-guided-onboarding-open');
            const dismiss = document.getElementById('crm-guided-onboarding-dismiss');
            if (!(modal instanceof HTMLElement)) return;
            let guides = [];
            let current = Math.max(0, Number(cfg.step) || 0);

            const save = function (status, step) {
                const body = new URLSearchParams({ status: status, step: String(Math.max(0, step)) });
                return fetch(String(cfg.endpoint || ''), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' }, body: body.toString() })
                    .then(function (response) { return response.json().then(function (data) { return response.ok && data && data.ok ? data : Promise.reject(data); }); });
            };
            const close = function () { if (window.CorePines) window.CorePines.closeModal(modal); };
            const showError = function () { if (feedback) { feedback.hidden = false; feedback.textContent = 'No se pudo guardar el progreso. Inténtalo de nuevo.'; } };
            const render = function () {
                if (current >= guides.length) {
                    save('completed', current).then(close).catch(showError);
                    return;
                }
                const guide = guides[current];
                if (area) area.textContent = 'Área ' + (current + 1);
                if (title) title.textContent = String(guide.title || 'Explora el CRM');
                if (text) text.textContent = 'Te llevaremos a esta pantalla y activaremos una guía contextual para mostrarte lo esencial.';
                if (progress) progress.textContent = (current + 1) + ' / ' + guides.length;
                if (next) next.textContent = current + 1 >= guides.length ? 'Finalizar' : 'Siguiente';
            };
            const resume = function () { if (window.CorePines) window.CorePines.openModal(modal); render(); };

            fetch(String(window.CRM_CONTEXT_GUIDES_ENDPOINT || 'router.php?view=context_guides'), { credentials: 'same-origin' })
                .then(function (response) { return response.ok ? response.json() : { guides: {} }; })
                .then(function (index) {
                    guides = Object.keys((index && index.guides) || {}).filter(function (id) { return !!index.guides[id].onboarding; }).map(function (id) { return Object.assign({ id: id }, index.guides[id]); });
                    if (guides.length === 0) { save('completed', 0).then(close).catch(showError); return; }
                    current = Math.min(current, guides.length - 1);
                    resume();
                }).catch(showError);
            next?.addEventListener('click', function () { current += 1; save(current >= guides.length ? 'completed' : 'active', current).then(render).catch(showError); });
            dismiss?.addEventListener('click', function () { save('dismissed', current).then(close).catch(showError); });
            open?.addEventListener('click', function () {
                const guide = guides[current];
                if (!guide || !window.CRMContextGuides || typeof window.CRMContextGuides.open !== 'function') return;
                close();
                window.CRMContextGuides.open(guide.id, { onDone: function () { current += 1; save(current >= guides.length ? 'completed' : 'active', current).then(function () { if (current < guides.length) resume(); }).catch(showError); } });
            });
        })();

        (function () {
            let topbarRefreshInFlight = false;
            let topbarRefreshQueued = false;
            let topbarRefreshTimer = null;

            const refreshTopbarIcons = function () {
                const container = document.getElementById('topbar-icons-container');
                if (!container) {
                    return;
                }
                if (topbarRefreshInFlight) {
                    topbarRefreshQueued = true;
                    return;
                }
                topbarRefreshInFlight = true;
                fetch('router.php?view=topbar_icons_fragment', {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'HX-Request': 'true',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }).then(function (response) {
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }
                    return response.text();
                }).then(function (html) {
                    container.innerHTML = html;
                    if (window.htmx && typeof window.htmx.process === 'function') {
                        window.htmx.process(container);
                    }
                    if (window.CoreIcons && typeof window.CoreIcons.mount === 'function') {
                        window.CoreIcons.mount(container);
                    }
                }).catch(function () {
                    // noop
                }).finally(function () {
                    topbarRefreshInFlight = false;
                    if (topbarRefreshQueued) {
                        topbarRefreshQueued = false;
                        refreshTopbarIcons();
                    }
                });
            };

            window.__refreshTopbarIcons = function () {
                if (topbarRefreshTimer) {
                    window.clearTimeout(topbarRefreshTimer);
                }
                topbarRefreshTimer = window.setTimeout(refreshTopbarIcons, 120);
            };

            const shouldHandleTimeTrackerAction = function (event) {
                if (!event || !event.detail) {
                    return false;
                }
                const requestConfig = event.detail.requestConfig || {};
                const path = String(requestConfig.path || '');
                if (path.indexOf('view=time_tracker_panel') === -1) {
                    return false;
                }
                return path.indexOf('action=start_timer') !== -1 || path.indexOf('action=stop_timer') !== -1;
            };

            const shouldCelebrateBusinessHit = function (path) {
                const raw = String(path || '').toLowerCase();
                if (raw === '') {
                    return false;
                }
                const isTicketClose = raw.indexOf('view=tickets') !== -1 && raw.indexOf('action=close') !== -1;
                const isProspectConvert = raw.indexOf('view=prospectos') !== -1 && raw.indexOf('action=convert') !== -1;
                return isTicketClose || isProspectConvert;
            };

            const isTimeTrackerPanelActive = function () {
                try {
                    const qs = new URLSearchParams(window.location.search || '');
                    if (String(qs.get('view') || '') === 'time_tracker_panel') {
                        return true;
                    }
                } catch (_) {}
                const main = document.getElementById('main-content');
                return !!(main && main.querySelector('#time-tracker-live-counter'));
            };

            const refreshTimeTrackerPanelIfVisible = function () {
                if (!window.htmx || !isTimeTrackerPanelActive()) {
                    return;
                }
                window.htmx.ajax('GET', 'router.php?view=time_tracker_panel', { target: '#main-content', swap: 'innerHTML' });
            };
            const shouldSkipGlobalHtmxToast = function (requestConfig, elt) {
                if (elt instanceof Element) {
                    if (elt.hasAttribute('data-toast-skip') || elt.closest('[data-toast-skip]')) {
                        return true;
                    }
                }
                const path = String((requestConfig && requestConfig.path) || '').toLowerCase();
                if (path === '') return false;
                if (path.indexOf('mark_read') !== -1 || path.indexOf('mark_all_read') !== -1) return true;
                if (path.indexOf('view=topbar_icons_fragment') !== -1) return true;
                if (path.indexOf('view=sidebar_menu_fragment') !== -1 || path.indexOf('view=sidebar_clickup_fragment') !== -1) return true;
                return false;
            };
            const isModuleCatalogLifecycleMutation = function (requestConfig) {
                const path = String((requestConfig && requestConfig.path) || '').toLowerCase();
                if (!/(?:^|[?&])view=(?:modulos|configuracion_modulos)(?:&|$)/.test(path)) {
                    return false;
                }
                const actionMatch = /(?:^|[?&])action=([^&]+)/.exec(path);
                const action = actionMatch ? actionMatch[1] : '';
                return ['install', 'install_zip', 'uninstall', 'toggle'].includes(action);
            };
            const shouldRefreshShellWidgets = function (requestConfig, elt) {
                const verb = String((requestConfig && requestConfig.verb) || '').toUpperCase();
                if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(verb)) return false;
                if (isModuleCatalogLifecycleMutation(requestConfig)) {
                    return true;
                }
                if (elt instanceof Element) {
                    if (elt.closest('[data-admin-settings-shell="1"], #config-seccion, [data-config-spa="1"]')) {
                        return false;
                    }
                    if (elt.hasAttribute('data-sidebar-refresh-skip') || elt.closest('[data-sidebar-refresh-skip]')) {
                        return false;
                    }
                }
                const path = String((requestConfig && requestConfig.path) || '').toLowerCase();
                if (path === '') return false;
                if (path.indexOf('view=configuracion') !== -1) return false;
                if (path.indexOf('view=topbar_icons_fragment') !== -1) return false;
                if (path.indexOf('view=sidebar_menu_fragment') !== -1 || path.indexOf('view=sidebar_clickup_fragment') !== -1) return false;
                if (path.indexOf('view=spotlight') !== -1) return false;
                if (path.indexOf('mark_read') !== -1 || path.indexOf('mark_all_read') !== -1) return false;
                return true;
            };
            const shouldRefreshMainContentAfterMutation = function (requestConfig, elt, targetId) {
                const verb = String((requestConfig && requestConfig.verb) || '').toUpperCase();
                if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(verb)) return false;
                if (targetId === 'main-content') return false;
                if (targetId === 'config-seccion') return false;
                if (elt instanceof Element) {
                    if (elt.closest('[data-admin-settings-shell="1"], #config-seccion, [data-config-spa="1"]')) {
                        return false;
                    }
                    if (elt.hasAttribute('data-main-refresh-skip') || elt.closest('[data-main-refresh-skip]')) {
                        return false;
                    }
                    if (elt.closest('#config-seccion')) {
                        return false;
                    }
                    if (elt.hasAttribute('data-main-refresh-force') || elt.closest('[data-main-refresh-force]')) {
                        return true;
                    }
                }
                const path = String((requestConfig && requestConfig.path) || '').toLowerCase();
                if (path === '') return false;
                if (path.indexOf('view=configuracion') !== -1) return false;
                if (path.indexOf('view=configuracion_modulos') !== -1) return false;
                if (path.indexOf('view=topbar_icons_fragment') !== -1) return false;
                if (path.indexOf('view=sidebar_menu_fragment') !== -1 || path.indexOf('view=sidebar_clickup_fragment') !== -1) return false;
                if (path.indexOf('view=spotlight') !== -1) return false;
                if (path.indexOf('view=time_tracker_panel') !== -1) return false;
                if (path.indexOf('mark_read') !== -1 || path.indexOf('mark_all_read') !== -1) return false;
                return true;
            };
            const maybeShowGlobalHtmxResultToast = function (event) {
                if (!window.crmNotify) return;
                const detail = event && event.detail ? event.detail : {};
                const requestConfig = detail.requestConfig || {};
                const verb = String(requestConfig.verb || '').toUpperCase();
                if (verb !== 'POST') return;
                const elt = detail.elt instanceof Element ? detail.elt : null;
                if (shouldSkipGlobalHtmxToast(requestConfig, elt)) return;
                const genericSuccessMessages = new Set([
                    'operacion ejecutada correctamente.',
                    'operación ejecutada correctamente.',
                    'operacion completada correctamente.',
                    'operación completada correctamente.',
                    'operacion completada.',
                    'operación completada.',
                    'cambios guardados.',
                    'guardado correctamente.',
                    'actualizado correctamente.'
                ]);
                const humanizeErrorMessage = function (raw) {
                    const source = String(raw || '').trim();
                    if (source === '') return 'No se pudo completar la operación.';
                    const txt = source.toLowerCase();
                    if (txt.indexOf('duplicate') !== -1 || txt.indexOf('duplicad') !== -1 || txt.indexOf('already exists') !== -1 || txt.indexOf('unique constraint') !== -1) {
                        return 'Ya existe un registro con esos datos.';
                    }
                    if (txt.indexOf('foreign key') !== -1 || txt.indexOf('constraint failed') !== -1) {
                        return 'No se puede completar la operación por dependencias relacionadas.';
                    }
                    if (txt.indexOf('permission denied') !== -1 || txt.indexOf('forbidden') !== -1 || txt.indexOf('unauthorized') !== -1 || txt.indexOf('acceso denegado') !== -1) {
                        return 'No tienes permisos para realizar esta acción.';
                    }
                    if (txt.indexOf('token') !== -1 && (txt.indexOf('invalid') !== -1 || txt.indexOf('expired') !== -1 || txt.indexOf('csrf') !== -1)) {
                        return 'La sesión de seguridad ha caducado. Recarga la página e inténtalo de nuevo.';
                    }
                    if (txt.indexOf('timeout') !== -1 || txt.indexOf('timed out') !== -1 || txt.indexOf('gateway timeout') !== -1) {
                        return 'La operación tardó demasiado. Inténtalo de nuevo.';
                    }
                    if (txt.indexOf('network') !== -1 || txt.indexOf('failed to fetch') !== -1 || txt.indexOf('connection') !== -1 || txt.indexOf('conexión') !== -1) {
                        return 'Error de conexión. Verifica la red e inténtalo de nuevo.';
                    }
                    if (txt.indexOf('syntax error') !== -1 || txt.indexOf('sqlstate') !== -1 || txt.indexOf('pdoexception') !== -1 || txt.indexOf('fatal error') !== -1 || txt.indexOf('exception') !== -1) {
                        return 'Se produjo un error interno al procesar la operación.';
                    }
                    if (txt.indexOf('required') !== -1 || txt.indexOf('obligatorio') !== -1 || txt.indexOf('faltan') !== -1 || txt.indexOf('missing') !== -1) {
                        return 'Faltan datos obligatorios para completar la acción.';
                    }
                    return source;
                };
                const inferSuccessMessage = function () {
                    const rawPath = String((requestConfig && requestConfig.path) || '');
                    if (rawPath === '') return 'Operación completada correctamente.';
                    let action = '';
                    let view = '';
                    try {
                        const abs = new URL(rawPath, window.location.origin);
                        action = String(abs.searchParams.get('action') || '').trim().toLowerCase();
                        view = String(abs.searchParams.get('view') || '').trim().toLowerCase();
                    } catch (_) {}
                    if (action === '') {
                        const m = rawPath.match(/[?&]action=([^&#]+)/i);
                        if (m && m[1]) action = decodeURIComponent(m[1]).trim().toLowerCase();
                    }
                    if (view === '') {
                        const m = rawPath.match(/[?&]view=([^&#]+)/i);
                        if (m && m[1]) view = decodeURIComponent(m[1]).trim().toLowerCase();
                    }
                    const actionMessageMap = {
                        add_note: 'Nota guardada correctamente.',
                        delete_note: 'Nota eliminada correctamente.',
                        add_task: 'Tarea creada correctamente.',
                        update_task: 'Tarea actualizada correctamente.',
                        toggle_task_status: 'Estado de tarea actualizado.',
                        create_subtask: 'Subtarea creada correctamente.',
                        update_subtask: 'Subtarea actualizada correctamente.',
                        delete_subtask: 'Subtarea eliminada correctamente.',
                        interaction_to_task: 'Interacción convertida en tarea.',
                        add_interaction: 'Interacción registrada correctamente.',
                        postpone_interaction: 'Seguimiento reprogramado correctamente.',
                        convert: 'Prospecto convertido correctamente.',
                        assign_tag: 'Etiqueta asignada correctamente.',
                        unassign_tag: 'Etiqueta retirada correctamente.',
                        create_tag: 'Etiqueta creada correctamente.',
                        update_tag: 'Etiqueta actualizada correctamente.',
                        delete_tag: 'Etiqueta eliminada correctamente.',
                        save_contract: 'Contrato guardado correctamente.',
                        send_signature_link: 'Enlace de firma enviado correctamente.',
                        delete_contract: 'Contrato eliminado correctamente.',
                        close: 'Ticket cerrado correctamente.',
                        reopen: 'Ticket reabierto correctamente.',
                        upsert_contact: 'Contacto vinculado correctamente.'
                    };
                    if (action && actionMessageMap[action]) return actionMessageMap[action];

                    if (action.indexOf('delete') !== -1 || action.indexOf('eliminar') !== -1 || action.indexOf('remove') !== -1) return 'Eliminado correctamente.';
                    if (action.indexOf('create') !== -1 || action.indexOf('crear') !== -1 || action.indexOf('add_') !== -1 || action.indexOf('save') !== -1) return 'Guardado correctamente.';
                    if (action.indexOf('update') !== -1 || action.indexOf('edit') !== -1 || action.indexOf('assign') !== -1 || action.indexOf('toggle') !== -1) return 'Actualizado correctamente.';
                    if (action.indexOf('send') !== -1 || action.indexOf('enviar') !== -1) return 'Enviado correctamente.';
                    if (action.indexOf('close') !== -1 || action.indexOf('cerrar') !== -1) return 'Cerrado correctamente.';
                    if (action.indexOf('reopen') !== -1 || action.indexOf('abrir') !== -1) return 'Reabierto correctamente.';
                    if (action.indexOf('convert') !== -1 || action.indexOf('convertir') !== -1) return 'Conversión completada.';
                    if (action.indexOf('restore') !== -1 || action.indexOf('revert') !== -1) return 'Restaurado correctamente.';

                    if (view === 'clientes') return 'Cliente actualizado correctamente.';
                    if (view === 'prospectos') return 'Prospecto actualizado correctamente.';
                    if (view === 'tareas') return 'Tarea actualizada correctamente.';
                    if (view === 'notas') return 'Nota actualizada correctamente.';
                    if (view === 'tickets') return 'Ticket actualizado correctamente.';
                    if (view.indexOf('contracts') !== -1) return 'Contrato actualizado correctamente.';
                    return 'Operación completada correctamente.';
                };
                const parseResponseFeedback = function (xhr) {
                    if (!xhr || typeof xhr.responseText !== 'string') return null;
                    const raw = xhr.responseText.trim();
                    if (raw === '') return null;
                    try {
                        const payload = JSON.parse(raw);
                        if (payload && typeof payload === 'object') {
                            if (typeof payload.error === 'string' && payload.error.trim() !== '') {
                                return { type: 'error', message: payload.error.trim() };
                            }
                            if (typeof payload.message === 'string' && payload.message.trim() !== '') {
                                return { type: 'success', message: payload.message.trim() };
                            }
                        }
                    } catch (_) {}
                    if (raw.indexOf('<') === -1 || raw.indexOf('>') === -1) return null;
                    const template = document.createElement('template');
                    template.innerHTML = raw;
                    const explicit = template.content.querySelector('[data-action-feedback="1"]');
                    if (explicit instanceof HTMLElement) {
                        const message = String(explicit.getAttribute('data-feedback-message') || explicit.textContent || '').trim();
                        const type = String(explicit.getAttribute('data-feedback-type') || 'success').trim().toLowerCase();
                        if (message !== '') {
                            return { type: type === 'error' ? 'error' : 'success', message };
                        }
                    }
                    const blocks = Array.from(template.content.querySelectorAll('div, section, article'));
                    for (const block of blocks) {
                        if (!(block instanceof HTMLElement)) continue;
                        const cls = String(block.className || '');
                        let type = '';
                        if (cls.indexOf('bg-red-500/10') !== -1 || cls.indexOf('border-red-500/30') !== -1) {
                            type = 'error';
                        } else if (cls.indexOf('bg-emerald-500/10') !== -1 || cls.indexOf('border-emerald-500/30') !== -1) {
                            type = 'success';
                        } else {
                            continue;
                        }
                        const textNode = block.querySelector('[data-feedback-text], .label-mono, p');
                        const message = String((textNode && textNode.textContent) || block.textContent || '').trim();
                        if (message !== '') {
                            return { type, message };
                        }
                    }
                    return null;
                };
                const isGenericSuccessMessage = function (message) {
                    const normalized = String(message || '').trim().toLowerCase();
                    if (normalized === '') return true;
                    return genericSuccessMessages.has(normalized);
                };

                const xhr = detail.xhr || null;
                const status = xhr && typeof xhr.status === 'number' ? xhr.status : 0;
                const ok = detail.successful !== false && status >= 200 && status < 300;
                const feedback = parseResponseFeedback(xhr);
                if (feedback && feedback.type === 'error') {
                    window.crmNotify(humanizeErrorMessage(feedback.message), 'error', 3400);
                    return;
                }
                if (ok) {
                    const successMessage = feedback && feedback.type === 'success' && !isGenericSuccessMessage(feedback.message)
                        ? feedback.message
                        : inferSuccessMessage();
                    window.crmNotify(successMessage, 'success', 2200);
                    return;
                }

                let message = 'No se pudo completar la operación.';
                if (feedback && feedback.message) {
                    message = feedback.message;
                }
                window.crmNotify(humanizeErrorMessage(message), 'error', 3400);
            };

            document.body.addEventListener('htmx:afterRequest', function (event) {
                if (!shouldHandleTimeTrackerAction(event)) {
                    const detail = event && event.detail ? event.detail : {};
                    const requestConfig = detail.requestConfig || {};
                    const path = String(requestConfig.path || '');
                    const xhr = detail.xhr || null;
                    const status = xhr && typeof xhr.status === 'number' ? xhr.status : 0;
                    const success = detail.successful !== false && status >= 200 && status < 300;
                    const elt = detail.elt instanceof Element ? detail.elt : null;
                    const targetId = String((detail.target && detail.target.id) || '');
                    maybeShowGlobalHtmxResultToast(event);
                    if (success && isModuleCatalogLifecycleMutation(requestConfig)) {
                        // Configuración omite la revalidación genérica del shell
                        // para no refrescarlo por cada ajuste. El catálogo de
                        // módulos es la excepción: instala, activa o retira
                        // entradas persistentes de navegación.
                        window.dispatchEvent(new Event('crm-sidebar-revalidate'));
                    } else if (success && shouldRefreshShellWidgets(requestConfig, elt)) {
                        document.body.dispatchEvent(new Event('sidebarActualizado'));
                    }
                    if (success && shouldRefreshMainContentAfterMutation(requestConfig, elt, targetId)) {
                        window.crmRequestMainContentRefresh({ delayMs: 90 });
                    }
                    if (success && shouldCelebrateBusinessHit(path) && window.CoreConfetti) {
                        window.CoreConfetti.success();
                    }
                    return;
                }
                const targetId = String((event.detail && event.detail.target && event.detail.target.id) || '');
                window.__refreshTopbarIcons();
                if (targetId !== 'main-content') {
                    refreshTimeTrackerPanelIfVisible();
                }
            });

            const unreadBadgeClasses = [
                'absolute', '-top-0.5', '-right-0.5', 'min-w-[16px]', 'h-4', 'px-1',
                'inline-flex', 'items-center', 'justify-center', 'rounded-full',
                'bg-tertiary', 'text-white', 'text-[9px]', 'font-bold'
            ];
            const notificationsCsrfToken = <?php echo json_encode($notifications_csrf_token, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const seenNotificationsStorageKey = 'crm_seen_notifications_v1';

            const typeMeta = {
                info: { label: 'Info', className: 'text-blue-700' },
                warning: { label: 'Aviso', className: 'text-amber-700' },
                success: { label: 'OK', className: 'text-emerald-700' },
                error: { label: 'Error', className: 'text-rose-700' },
                mention: { label: 'Chat', className: 'text-sky-700' }
            };
            const desktopNotifSeen = new Set();
            const desktopNotifEnabledKey = 'crm_desktop_notifications_enabled_v1';
            const canUseDesktopNotifications = function () {
                return typeof window !== 'undefined' && 'Notification' in window;
            };
            const requestDesktopNotificationsPermission = function () {
                if (!canUseDesktopNotifications()) {
                    return;
                }
                const configured = window.localStorage.getItem(desktopNotifEnabledKey);
                if (configured === '0') {
                    return;
                }
                if (window.Notification.permission === 'default') {
                    window.Notification.requestPermission().then(function (permission) {
                        window.localStorage.setItem(desktopNotifEnabledKey, permission === 'granted' ? '1' : '0');
                    }).catch(function () {
                        window.localStorage.setItem(desktopNotifEnabledKey, '0');
                    });
                }
            };
            const maybeShowDesktopNotification = function (payload) {
                if (!canUseDesktopNotifications()) {
                    return;
                }
                if (window.Notification.permission !== 'granted') {
                    return;
                }
                const id = parseInt(String(payload.id || 0), 10);
                if (Number.isFinite(id) && id > 0) {
                    if (desktopNotifSeen.has(id)) {
                        return;
                    }
                    desktopNotifSeen.add(id);
                }
                const title = String((typeMeta[String(payload.type || 'info')] || {}).label || 'Notificación CRM');
                const body = String(payload.message || '').trim();
                if (body === '') {
                    return;
                }
                const href = String(payload.href || '').trim();
                const notificationOptions = {
                    body: body,
                    tag: Number.isFinite(id) && id > 0 ? ('crm-notif-' + id) : undefined,
                    data: {
                        href: toAdminViewUrl(href)
                    }
                };
                const showNotificationFallback = function () {
                    try {
                        const notification = new window.Notification(title, notificationOptions);
                        notification.onclick = function () {
                            window.focus();
                            if (href !== '') {
                                openNotificationView(href);
                            }
                            notification.close();
                        };
                    } catch (_) {}
                };
                if (
                    typeof navigator !== 'undefined'
                    && navigator.serviceWorker
                    && navigator.serviceWorker.ready
                ) {
                    navigator.serviceWorker.ready.then(function (registration) {
                        if (registration && typeof registration.showNotification === 'function') {
                            return registration.showNotification(title, notificationOptions);
                        }
                    }).catch(function () {});
                    return;
                }
                showNotificationFallback();
            };
            const normalizeNotifType = function (rawType) {
                const t = String(rawType || 'info').trim().toLowerCase();
                if (t === 'success' || t === 'error' || t === 'warning' || t === 'info') {
                    return t;
                }
                if (t.indexOf('error') !== -1 || t.indexOf('fail') !== -1) return 'error';
                if (t.indexOf('warn') !== -1 || t.indexOf('aviso') !== -1) return 'warning';
                if (t.indexOf('ok') !== -1 || t.indexOf('success') !== -1 || t.indexOf('done') !== -1) return 'success';
                return 'info';
            };
            const isAssignmentNotification = function (payload) {
                const txt = (String(payload.message || '') + ' ' + String(payload.type || '')).toLowerCase();
                if (txt.indexOf('asign') === -1) return false;
                return txt.indexOf('ticket') !== -1 || txt.indexOf('nota') !== -1 || txt.indexOf('tarea') !== -1 || txt.indexOf('lead') !== -1 || txt.indexOf('cliente') !== -1;
            };
            const maybeShowRealtimeToast = function (payload) {
                if (!window.crmNotify) return;
                const message = String(payload.message || '').trim();
                if (message === '') return;
                const type = normalizeNotifType(payload.type);
                const isAssign = isAssignmentNotification(payload);
                window.crmNotify(message, type, {
                    duration: isAssign ? 4200 : 2600
                });
            };

            const getRefs = function () {
                return {
                    notifRoot: document.getElementById('notifications-root'),
                    notifMenu: document.getElementById('notifications-menu'),
                    notifList: document.getElementById('notifications-list'),
                    notifEmpty: document.getElementById('notifications-empty'),
                    notifPanelCount: document.getElementById('notif-count-panel'),
                    notifMarkAll: document.getElementById('notifications-mark-all'),
                    notifBadge: document.getElementById('notif-count-badge')
                };
            };

            const parseRealtimeNotificationPayload = function (raw) {
                if (typeof raw === 'string') {
                    try {
                        return JSON.parse(raw);
                    } catch (_) {
                        return {};
                    }
                }
                if (raw && typeof raw === 'object') {
                    return raw;
                }
                return {};
            };
            const readSeenNotificationIds = function () {
                try {
                    const raw = window.sessionStorage.getItem(seenNotificationsStorageKey) || '[]';
                    const parsed = JSON.parse(raw);
                    return Array.isArray(parsed) ? parsed.map(function (value) {
                        return parseInt(String(value || '0'), 10);
                    }).filter(function (value) {
                        return Number.isFinite(value) && value > 0;
                    }) : [];
                } catch (_) {
                    return [];
                }
            };
            const writeSeenNotificationIds = function (ids) {
                try {
                    const safe = ids.filter(function (value, idx, arr) {
                        return Number.isFinite(value) && value > 0 && arr.indexOf(value) === idx;
                    }).slice(-200);
                    window.sessionStorage.setItem(seenNotificationsStorageKey, JSON.stringify(safe));
                } catch (_) {}
            };
            const hasSeenNotificationId = function (notificationId) {
                if (!Number.isFinite(notificationId) || notificationId <= 0) {
                    return false;
                }
                return readSeenNotificationIds().indexOf(notificationId) !== -1;
            };
            const rememberSeenNotificationId = function (notificationId) {
                if (!Number.isFinite(notificationId) || notificationId <= 0) {
                    return;
                }
                const ids = readSeenNotificationIds();
                ids.push(notificationId);
                writeSeenNotificationIds(ids);
            };

            const getBadgeCount = function () {
                const refs = getRefs();
                if (!refs.notifBadge) {
                    return 0;
                }
                const raw = refs.notifBadge.getAttribute('data-count') || '0';
                const parsed = parseInt(raw, 10);
                return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
            };

            const setBadgeCount = function (count) {
                const refs = getRefs();
                if (!refs.notifBadge) {
                    return;
                }

                const safe = Math.max(0, parseInt(String(count), 10) || 0);
                refs.notifBadge.setAttribute('data-count', String(safe));
                refs.notifBadge.textContent = safe > 0 ? String(Math.min(99, safe)) : '';
                if (safe > 0) {
                    unreadBadgeClasses.forEach(function (cls) { refs.notifBadge.classList.add(cls); });
                } else {
                    unreadBadgeClasses.forEach(function (cls) { refs.notifBadge.classList.remove(cls); });
                }

                if (refs.notifPanelCount) {
                    refs.notifPanelCount.textContent = String(safe);
                }
                if (refs.notifMarkAll) {
                    refs.notifMarkAll.classList.toggle('hidden', safe <= 0);
                }
            };

            const setTicketUnreadBadges = function (count) {
                const safe = Math.max(0, parseInt(String(count), 10) || 0);
                window.crmTicketUnreadCount = safe;

                document.querySelectorAll('[data-ticket-unread-badge]').forEach(function (el) {
                    if (!(el instanceof HTMLElement)) {
                        return;
                    }
                    el.textContent = safe > 0 ? String(Math.min(99, safe)) : '';
                    el.classList.toggle('hidden', safe <= 0);
                });

                document.querySelectorAll('[data-sidebar-badge="tickets"]').forEach(function (el) {
                    if (!(el instanceof HTMLElement)) {
                        return;
                    }
                    el.textContent = safe > 0 ? String(Math.min(99, safe)) : '';
                    el.classList.toggle('hidden', safe <= 0);
                });
            };

            let pendingTicketUnreadRefresh = null;
            const refreshTicketUnreadBadges = function () {
                const endpoint = <?php echo json_encode(app_path('actions/tickets/unread_count.php')); ?>;
                if (pendingTicketUnreadRefresh) {
                    return pendingTicketUnreadRefresh;
                }
                pendingTicketUnreadRefresh = fetch(endpoint, {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (response) { return response.json(); })
                    .then(function (data) {
                        if (data && data.ok) {
                            setTicketUnreadBadges(data.unread || 0);
                        }
                    })
                    .catch(function () {})
                    .finally(function () {
                        pendingTicketUnreadRefresh = null;
                    });
                return pendingTicketUnreadRefresh;
            };
            window.crmSetTicketUnreadBadges = setTicketUnreadBadges;
            window.crmRefreshTicketUnreadBadges = refreshTicketUnreadBadges;

            const notificationLooksLikeTicket = function (payload) {
                const href = String(payload && payload.href ? payload.href : '').toLowerCase();
                const message = String(payload && payload.message ? payload.message : '').toLowerCase();
                if (href.indexOf('view=tickets') !== -1 || href.indexOf('preview_ticket') !== -1) {
                    return true;
                }
                return message.indexOf('ticket') !== -1;
            };

            const handleRealtimeNotificationPayload = function (rawPayload) {
                const refs = getRefs();
                const payload = parseRealtimeNotificationPayload(rawPayload);
                const notificationId = parseInt(String(payload.id || 0), 10);
                if (!refs.notifList || !Number.isFinite(notificationId) || notificationId <= 0) {
                    return;
                }

                const existing = refs.notifList.querySelector('[data-notification-item="1"][data-notification-id="' + notificationId + '"]');
                const hadExisting = !!existing;
                const alreadySeen = hasSeenNotificationId(notificationId);
                if (existing) {
                    existing.remove();
                }

                const itemNode = createNotificationItem({
                    id: notificationId,
                    type: String(payload.type || 'info').toLowerCase(),
                    message: String(payload.message || ''),
                    href: String(payload.href || '')
                });
                if (!(itemNode instanceof HTMLElement)) {
                    return;
                }
                refs.notifList.prepend(itemNode);

                const allItems = refs.notifList.querySelectorAll('[data-notification-item="1"]');
                if (allItems.length > 12) {
                    for (let i = 12; i < allItems.length; i += 1) {
                        allItems[i].remove();
                    }
                }

                ensureEmptyState();
                if (!hadExisting) {
                    setBadgeCount(getBadgeCount() + 1);
                }
                if (notificationLooksLikeTicket(payload)) {
                    refreshTicketUnreadBadges();
                }
                if (!hadExisting && !alreadySeen) {
                    maybeShowRealtimeToast(payload);
                    maybeShowDesktopNotification(payload);
                }
                rememberSeenNotificationId(notificationId);
            };

            const handleRealtimeNotificationSummary = function (rawPayload) {
                const payload = parseRealtimeNotificationPayload(rawPayload);
                const unread = Math.max(0, parseInt(String(payload.unread || 0), 10) || 0);
                const previous = getBadgeCount();
                setBadgeCount(unread);
                if (previous !== unread && typeof window.__refreshTopbarIcons === 'function') {
                    window.__refreshTopbarIcons();
                }
            };

            const connectNotificationEventSource = function () {
                if (typeof window.EventSource === 'undefined') {
                    return;
                }
                if (document.visibilityState === 'hidden') {
                    return;
                }
                if (window.crmNotificationEventSource instanceof EventSource) {
                    return;
                }
                try {
                    const sseUrl = <?php echo json_encode(app_path('sse.php')); ?>;
                    const source = new window.EventSource(sseUrl);
                    source.addEventListener('notification', function (event) {
                        handleRealtimeNotificationPayload(event ? event.data : null);
                    });
                    source.addEventListener('notification_summary', function (event) {
                        handleRealtimeNotificationSummary(event ? event.data : null);
                    });
                    source.addEventListener('auth', function () {
                        try { source.close(); } catch (_) {}
                        window.crmNotificationEventSource = null;
                    });
                    source.onerror = function () {
                        // EventSource reconecta solo; evitamos ruido.
                    };
                    window.crmNotificationEventSource = source;
                } catch (_) {
                    window.crmNotificationEventSource = null;
                }
            };

            const disconnectNotificationEventSource = function () {
                if (!(window.crmNotificationEventSource instanceof EventSource)) {
                    return;
                }
                try { window.crmNotificationEventSource.close(); } catch (_) {}
                window.crmNotificationEventSource = null;
            };

            const closeAllTopMenus = function () {
                const refs = getRefs();
                if (refs.notifMenu) {
                    refs.notifMenu.classList.add('hidden');
                }
            };
            window.crmCloseAllTopMenus = closeAllTopMenus;

            const removeDuplicateFloatingMenus = function (menu) {
                if (!(menu instanceof HTMLElement) || typeof menu.id !== 'string' || menu.id.trim() === '') {
                    return;
                }
                document.querySelectorAll('#' + menu.id).forEach(function (node) {
                    if (node !== menu && node instanceof HTMLElement) {
                        node.remove();
                    }
                });
            };

            const ensureFloatingMenuPortal = function (menu) {
                if (!(menu instanceof HTMLElement)) {
                    return;
                }
                removeDuplicateFloatingMenus(menu);
                if (menu.dataset.portalMounted === '1') {
                    if (menu.parentElement !== document.body) {
                        document.body.appendChild(menu);
                    }
                    return;
                }
                document.body.appendChild(menu);
                menu.dataset.portalMounted = '1';
            };

            const syncFloatingTopMenus = function () {
                const refs = getRefs();
                if (refs.notifMenu instanceof HTMLElement) {
                    ensureFloatingMenuPortal(refs.notifMenu);
                }
            };

            const positionFloatingTopMenu = function (toggle, menu) {
                if (!(toggle instanceof HTMLElement) || !(menu instanceof HTMLElement)) {
                    return;
                }
                ensureFloatingMenuPortal(menu);
                const rect = toggle.getBoundingClientRect();
                const viewportWidth = window.innerWidth || document.documentElement.clientWidth || 0;
                const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
                const menuWidth = menu.offsetWidth || parseFloat(window.getComputedStyle(menu).width) || 0;
                const menuHeight = menu.offsetHeight || parseFloat(window.getComputedStyle(menu).height) || 0;
                const gap = 10;
                const minInset = 12;

                let left = rect.right - menuWidth;
                if (!Number.isFinite(left)) {
                    left = rect.left;
                }
                left = Math.max(minInset, Math.min(left, Math.max(minInset, viewportWidth - menuWidth - minInset)));

                let top = rect.bottom + gap;
                const maxTop = viewportHeight - menuHeight - minInset;
                if (menuHeight > 0 && top > maxTop) {
                    top = Math.max(minInset, rect.top - menuHeight - gap);
                }

                menu.style.left = Math.round(left) + 'px';
                menu.style.top = Math.round(Math.max(minInset, top)) + 'px';
                menu.style.right = 'auto';
            };

            const setLaunchpadOpen = function (open) {
                const overlay = document.getElementById('launchpad-overlay');
                if (!(overlay instanceof HTMLElement)) {
                    return;
                }
                overlay.classList.toggle('hidden', !open);
                overlay.setAttribute('aria-hidden', open ? 'false' : 'true');
                overlay.setAttribute('data-open', open ? '1' : '0');
                if (open) {
                    const search = document.getElementById('launchpad-search');
                    if (search instanceof HTMLInputElement) {
                        search.value = '';
                        filterLaunchpad();
                        launchpadSetActiveIndex(0);
                        setTimeout(function () {
                            search.focus();
                            search.select();
                        }, 0);
                    }
                }
            };
            window.NXGSetLaunchpadOpen = setLaunchpadOpen;
            window.addEventListener('nxg:open-launchpad', function () {
                setLaunchpadOpen(true);
            });

            let launchpadActiveIndex = -1;

            const launchpadVisibleItems = function () {
                const grid = document.getElementById('launchpad-grid');
                if (!(grid instanceof HTMLElement)) {
                    return [];
                }
                return Array.from(grid.querySelectorAll('[data-launchpad-app]')).filter(function (el) {
                    return !el.classList.contains('hidden');
                });
            };

            const launchpadGridColumns = function () {
                const grid = document.getElementById('launchpad-grid');
                if (!(grid instanceof HTMLElement)) {
                    return 1;
                }
                const template = window.getComputedStyle(grid).gridTemplateColumns || '';
                const columns = template.split(' ').filter(function (part) { return part.trim() !== ''; }).length;
                return Math.max(1, columns);
            };

            const launchpadPaintActive = function () {
                const items = launchpadVisibleItems();
                items.forEach(function (item, idx) {
                    const isActive = idx === launchpadActiveIndex;
                    item.classList.toggle('launchpad-app-active', isActive);
                    if (isActive) {
                        item.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                    }
                });
            };

            const launchpadSetActiveIndex = function (idx) {
                const items = launchpadVisibleItems();
                if (items.length === 0) {
                    launchpadActiveIndex = -1;
                    return;
                }
                const max = items.length - 1;
                launchpadActiveIndex = Math.max(0, Math.min(max, idx));
                launchpadPaintActive();
            };

            const launchpadMove = function (delta, vertical) {
                const items = launchpadVisibleItems();
                if (items.length === 0) {
                    return;
                }
                if (launchpadActiveIndex < 0 || launchpadActiveIndex >= items.length) {
                    launchpadActiveIndex = 0;
                }
                const step = vertical ? launchpadGridColumns() : 1;
                launchpadSetActiveIndex(launchpadActiveIndex + (delta * step));
            };

            const launchpadOpenActive = function () {
                const items = launchpadVisibleItems();
                if (items.length === 0) {
                    return;
                }
                const active = items[Math.max(0, Math.min(items.length - 1, launchpadActiveIndex))];
                if (active instanceof HTMLElement) {
                    const view = (active.getAttribute('data-launchpad-app') || '').trim();
                    if (view !== '') {
                        setLaunchpadOpen(false);
                        openView('router.php?view=' + encodeURIComponent(view));
                    }
                }
            };

            const filterLaunchpad = function () {
                const search = document.getElementById('launchpad-search');
                const grid = document.getElementById('launchpad-grid');
                if (!(search instanceof HTMLInputElement) || !(grid instanceof HTMLElement)) {
                    return;
                }
                const term = search.value.trim().toLowerCase();
                const items = grid.querySelectorAll('[data-launchpad-app]');
                items.forEach(function (item) {
                    const title = (item.getAttribute('data-launchpad-title') || '').toLowerCase();
                    const show = term === '' || title.indexOf(term) !== -1;
                    item.classList.toggle('hidden', !show);
                });
                launchpadSetActiveIndex(0);
            };

            const applyLaunchpadStagger = function () {
                const grid = document.getElementById('launchpad-grid');
                if (!(grid instanceof HTMLElement)) {
                    return;
                }
                const items = Array.from(grid.querySelectorAll('.launchpad-app'));
                items.forEach(function (item, idx) {
                    item.style.transitionDelay = Math.min(idx * 18, 240) + 'ms';
                });
            };

            const appendFreshQueryParam = function (rawUrl) {
                const source = typeof rawUrl === 'string' ? rawUrl.trim() : '';
                if (source === '') {
                    return '';
                }
                try {
                    const abs = new URL(source, window.location.href);
                    abs.searchParams.set('_ts', String(Date.now()));
                    if (abs.origin === window.location.origin) {
                        return abs.pathname + abs.search + abs.hash;
                    }
                    return abs.toString();
                } catch (_) {
                    const joiner = source.indexOf('?') === -1 ? '?' : '&';
                    return source + joiner + '_ts=' + encodeURIComponent(String(Date.now()));
                }
            };
            const buildRouterUrlFromCurrentLocation = function () {
                try {
                    const current = new URL(window.location.href);
                    const params = new URLSearchParams(current.search);
                    if (!params.has('view')) {
                        const mainContent = document.getElementById('main-content');
                        const fallback = mainContent instanceof HTMLElement ? String(mainContent.getAttribute('hx-get') || '').trim() : '';
                        return appendFreshQueryParam(fallback);
                    }
                    return appendFreshQueryParam('router.php?' + params.toString());
                } catch (_) {
                    return appendFreshQueryParam('router.php');
                }
            };
            window.crmBuildFreshUrl = appendFreshQueryParam;
            window.crmBuildCurrentRouterUrl = buildRouterUrlFromCurrentLocation;

            (function bootstrapFloatingTopMenus() {
                syncFloatingTopMenus();
            })();

            const openView = function (url, callback) {
                closeAllTopMenus();
                if (typeof callback === 'function') {
                    const onceAfterSwap = function (evt) {
                        if (evt.target && evt.target.id === 'main-content') {
                            document.body.removeEventListener('htmx:afterSwap', onceAfterSwap);
                            callback();
                        }
                    };
                    document.body.addEventListener('htmx:afterSwap', onceAfterSwap);
                }
                return window.crmOpenView(url, {
                    target: '#main-content',
                    swap: 'innerHTML',
                    fresh: true
                });
            };
            const toAdminViewUrl = function (url) {
                const rawUrl = String(url || '').trim();
                if (rawUrl === '') {
                    return 'admin.php?view=dashboard';
                }
                try {
                    const abs = new URL(rawUrl, window.location.href);
                    if (/\/router\.php$/i.test(abs.pathname)) {
                        abs.pathname = abs.pathname.replace(/\/router\.php$/i, '/admin.php');
                    }
                    return abs.origin === window.location.origin
                        ? (abs.pathname + abs.search + abs.hash)
                        : abs.toString();
                } catch (_) {
                    return /^router\.php(\?|$)/i.test(rawUrl)
                        ? rawUrl.replace(/^router\.php/i, 'admin.php')
                        : rawUrl;
                }
            };
            const toRouterViewUrl = function (url) {
                const rawUrl = String(url || '').trim();
                if (rawUrl === '') {
                    return '';
                }
                try {
                    const abs = new URL(rawUrl, window.location.href);
                    if (abs.origin !== window.location.origin) {
                        return abs.toString();
                    }
                    if (/\/admin\.php$/i.test(abs.pathname)) {
                        abs.pathname = abs.pathname.replace(/\/admin\.php$/i, '/router.php');
                    }
                    return abs.pathname + abs.search + abs.hash;
                } catch (_) {
                    return /^admin\.php(\?|$)/i.test(rawUrl)
                        ? rawUrl.replace(/^admin\.php/i, 'router.php')
                        : rawUrl;
                }
            };
            const createProgrammaticHtmxSource = function (pushUrl, replaceUrl, indicator) {
                const historyUrl = typeof pushUrl === 'string' ? pushUrl.trim() : '';
                const replacementUrl = typeof replaceUrl === 'string' ? replaceUrl.trim() : '';
                const indicatorSelector = typeof indicator === 'string' ? indicator.trim() : '';
                if (historyUrl === '' && replacementUrl === '' && indicatorSelector === '') {
                    return null;
                }

                const source = document.createElement('a');
                source.hidden = true;
                source.tabIndex = -1;
                source.setAttribute('aria-hidden', 'true');
                if (historyUrl !== '') {
                    source.href = historyUrl;
                    source.setAttribute('hx-push-url', historyUrl);
                } else if (replacementUrl !== '') {
                    source.href = replacementUrl;
                    source.setAttribute('hx-replace-url', replacementUrl);
                }
                if (indicatorSelector !== '') {
                    source.setAttribute('hx-indicator', indicatorSelector);
                }
                document.body.appendChild(source);
                return source;
            };
            const openNotificationView = function (itemOrUrl) {
                closeAllTopMenus();
                if (itemOrUrl instanceof HTMLElement) {
                    const navLink = itemOrUrl.querySelector('[data-notification-nav-link="1"]');
                    if (navLink instanceof HTMLAnchorElement) {
                        if (typeof htmx !== 'undefined' && typeof htmx.process === 'function') {
                            const routerHref = toRouterViewUrl(itemOrUrl.getAttribute('data-notification-href'));
                            if (routerHref !== '') {
                                const adminHref = toAdminViewUrl(routerHref);
                                itemOrUrl.setAttribute('data-notification-href', routerHref);
                                navLink.href = adminHref;
                                navLink.setAttribute('hx-get', appendFreshQueryParam(routerHref));
                                navLink.setAttribute('hx-push-url', adminHref);
                            }
                            htmx.process(navLink);
                            navLink.click();
                            return;
                        }
                        window.location.href = navLink.href;
                        return;
                    }
                    const fallbackHref = String(itemOrUrl.getAttribute('data-notification-href') || '').trim();
                    if (fallbackHref !== '') {
                        window.location.href = toAdminViewUrl(fallbackHref);
                    }
                    return;
                }
                const rawUrl = String(itemOrUrl || '').trim();
                if (rawUrl === '') {
                    return;
                }
                window.location.href = toAdminViewUrl(rawUrl);
            };
            window.crmOpenView = function (url, options) {
                const opts = options && typeof options === 'object' ? options : {};
                const target = typeof opts.target === 'string' && opts.target.trim() !== '' ? opts.target.trim() : '#main-content';
                const swap = typeof opts.swap === 'string' && opts.swap.trim() !== '' ? opts.swap.trim() : 'innerHTML';
                const fresh = opts.fresh !== false;
                const routerUrl = typeof url === 'string' ? url.trim() : '';
                if (routerUrl === '') {
                    return false;
                }
                const replaceUrl = typeof opts.replaceUrl === 'string' ? opts.replaceUrl.trim() : '';
                const explicitPushUrl = typeof opts.pushUrl === 'string' ? opts.pushUrl.trim() : '';
                const pushUrl = replaceUrl === '' && opts.history !== 'none'
                    ? (explicitPushUrl !== '' ? explicitPushUrl : toAdminViewUrl(routerUrl))
                    : '';
                const fallbackUrl = typeof opts.fallbackUrl === 'string' && opts.fallbackUrl.trim() !== ''
                    ? opts.fallbackUrl.trim()
                    : (pushUrl !== '' ? pushUrl : (replaceUrl !== '' ? replaceUrl : toAdminViewUrl(routerUrl)));
                const indicator = typeof opts.indicator === 'string' ? opts.indicator.trim() : '';
                const requestUrl = fresh ? appendFreshQueryParam(routerUrl) : routerUrl;
                if (typeof htmx !== 'undefined' && typeof htmx.ajax === 'function') {
                    const targetElement = document.querySelector(target);
                    if (targetElement instanceof window.HTMLElement) {
                        htmx.trigger(targetElement, 'htmx:abort');
                    }
                    const source = createProgrammaticHtmxSource(pushUrl, replaceUrl, indicator);
                    const requestOptions = { target: target, swap: swap };
                    if (source) {
                        requestOptions.source = source;
                    }
                    const cleanup = function () {
                        if (source) {
                            source.remove();
                        }
                    };
                    try {
                        const request = htmx.ajax('GET', requestUrl, requestOptions);
                        if (request && typeof request.then === 'function') {
                            request.then(cleanup, cleanup);
                        } else {
                            cleanup();
                        }
                    } catch (error) {
                        cleanup();
                        throw error;
                    }
                    return true;
                }
                if (fallbackUrl !== '') {
                    window.location.href = fallbackUrl;
                    return true;
                }
                return false;
            };
            let pendingMainContentRefreshTimer = null;
            window.crmRequestMainContentRefresh = function (options) {
                const opts = options && typeof options === 'object' ? options : {};
                const delayMs = Number.isFinite(Number(opts.delayMs)) ? Math.max(0, Number(opts.delayMs)) : 120;
                const router = typeof opts.routerUrl === 'string' && opts.routerUrl.trim() !== ''
                    ? opts.routerUrl.trim()
                    : buildRouterUrlFromCurrentLocation();
                const adminFallback = typeof opts.adminFallbackUrl === 'string' ? opts.adminFallbackUrl.trim() : '';
                if (pendingMainContentRefreshTimer) {
                    clearTimeout(pendingMainContentRefreshTimer);
                    pendingMainContentRefreshTimer = null;
                }
                pendingMainContentRefreshTimer = window.setTimeout(function () {
                    pendingMainContentRefreshTimer = null;
                    if (typeof window.crmReloadMainContent === 'function') {
                        window.crmReloadMainContent(router, adminFallback);
                    }
                }, delayMs);
                return true;
            };
            window.crmReloadMainContent = function (routerUrl, adminFallbackUrl) {
                const router = typeof routerUrl === 'string' ? routerUrl.trim() : '';
                const adminFallback = typeof adminFallbackUrl === 'string' ? adminFallbackUrl.trim() : '';
                if (router !== '' && typeof window.crmOpenView === 'function') {
                    return window.crmOpenView(router, {
                        target: '#main-content',
                        swap: 'innerHTML',
                        fresh: true,
                        history: 'none',
                        fallbackUrl: adminFallback
                    });
                }
                if (adminFallback !== '') {
                    window.location.href = adminFallback;
                    return true;
                }
                window.location.reload();
                return true;
            };

            const markItemAsRead = function (item) {
                if (!(item instanceof HTMLElement)) {
                    return;
                }
                item.setAttribute('data-notification-read', '1');
                item.classList.remove('bg-neutral/40');
                const markBtn = item.querySelector('[data-notification-mark-read="1"]');
                if (markBtn) {
                    markBtn.classList.add('hidden');
                }
            };

            const markAllVisibleItemsAsRead = function () {
                document.querySelectorAll('[data-notification-item="1"]').forEach(function (item) {
                    markItemAsRead(item);
                });
            };

            const postJson = async function (url, payload) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': String(notificationsCsrfToken || '')
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload || {})
                });
                if (!response.ok) {
                    let detail = '';
                    try {
                        const data = await response.json();
                        detail = String((data && (data.error || data.message)) || '').trim();
                    } catch (_) {}
                    throw new Error(detail !== '' ? detail : ('HTTP ' + response.status));
                }
                return response.json();
            };

            const showNotificationReadError = function (error) {
                if (typeof window.crmNotify === 'function') {
                    window.crmNotify(String((error && error.message) || 'No se pudieron marcar las notificaciones.'), 'error');
                }
            };

            const markAllNotificationsRead = async function () {
                const refs = getRefs();
                if (!refs.notifRoot) {
                    return false;
                }
                const url = refs.notifRoot.getAttribute('data-mark-all-url') || '';
                if (url === '') {
                    return false;
                }
                try {
                    const data = await postJson(url, {});
                    markAllVisibleItemsAsRead();
                    setBadgeCount(parseInt(String((data && data.unread) || 0), 10) || 0);
                    return true;
                } catch (error) {
                    showNotificationReadError(error);
                    return false;
                }
            };

            const markNotificationRead = function (item) {
                const refs = getRefs();
                if (!refs.notifRoot || !(item instanceof HTMLElement)) {
                    return;
                }
                const idRaw = item.getAttribute('data-notification-id') || '0';
                const id = parseInt(idRaw, 10);
                const source = item.getAttribute('data-notification-source') || 'notifications';
                if (!Number.isFinite(id) || id <= 0) {
                    return;
                }

                const url = refs.notifRoot.getAttribute('data-mark-read-url') || '';
                if (url === '') {
                    return;
                }

                postJson(url, { id: id, source: source })
                    .then(function (data) {
                        markItemAsRead(item);
                        if (data && typeof data.unread !== 'undefined') {
                            setBadgeCount(parseInt(String(data.unread), 10) || 0);
                        }
                        if (data && data.purged) {
                            item.remove();
                            ensureEmptyState();
                        }
                    })
                    .catch(showNotificationReadError);
            };

            const snoozeNotification = function (item, minutes) {
                const refs = getRefs();
                if (!refs.notifRoot || !(item instanceof HTMLElement)) {
                    return;
                }
                const id = parseInt(item.getAttribute('data-notification-id') || '0', 10);
                const url = refs.notifRoot.getAttribute('data-snooze-url') || '';
                if (!Number.isFinite(id) || id <= 0 || url === '') {
                    return;
                }
                postJson(url, { id: id, minutes: minutes })
                    .then(function (data) {
                        item.remove();
                        ensureEmptyState();
                        if (data && typeof data.unread !== 'undefined') {
                            setBadgeCount(parseInt(String(data.unread), 10) || 0);
                        }
                    })
                    .catch(showNotificationReadError);
            };

            const ensureEmptyState = function () {
                const refs = getRefs();
                if (!refs.notifList || !refs.notifEmpty) {
                    return;
                }
                const count = refs.notifList.querySelectorAll('[data-notification-item="1"]').length;
                refs.notifEmpty.classList.toggle('hidden', count > 0);
            };
            const seedSeenNotificationsFromDom = function () {
                const refs = getRefs();
                if (!refs.notifList) {
                    return;
                }
                const ids = Array.from(refs.notifList.querySelectorAll('[data-notification-item="1"]'))
                    .map(function (item) {
                        return parseInt(String(item.getAttribute('data-notification-id') || '0'), 10);
                    })
                    .filter(function (value) {
                        return Number.isFinite(value) && value > 0;
                    });
                if (ids.length === 0) {
                    return;
                }
                const seen = readSeenNotificationIds().concat(ids);
                writeSeenNotificationIds(seen);
            };

            const createNotificationItem = function (payload) {
                const wrapper = document.createElement('div');
                wrapper.className = 'px-3 py-2 border-b border-secondary/10 last:border-b-0 hover:bg-neutral/40 transition-colors bg-neutral/40';
                wrapper.setAttribute('data-notification-item', '1');
                wrapper.setAttribute('data-notification-id', String(payload.id || 0));
                wrapper.setAttribute('data-notification-source', String(payload.source || 'notifications'));
                const routerHref = toRouterViewUrl(payload.href);
                if (routerHref === '') {
                    return null;
                }
                const adminHref = toAdminViewUrl(routerHref);
                wrapper.setAttribute('data-notification-href', routerHref);
                wrapper.setAttribute('data-notification-read', '0');
                wrapper.setAttribute('data-notification-attention', payload.attention ? '1' : '0');

                const row = document.createElement('div');
                row.className = 'flex items-start justify-between gap-3';

                const openButton = document.createElement('button');
                openButton.type = 'button';
                openButton.className = 'min-w-0 flex-1 text-left';
                openButton.setAttribute('data-notification-open', '1');

                const meta = typeMeta[payload.type] || { label: String(payload.type || 'Info').slice(0, 8).toUpperCase(), className: 'text-blue-700' };
                const label = document.createElement('p');
                label.className = 'label-mono text-[9px] ' + meta.className;
                label.textContent = meta.label;
                const message = document.createElement('p');
                message.className = 'text-xs text-primary font-semibold truncate';
                message.textContent = String(payload.message || '');
                openButton.appendChild(label);
                openButton.appendChild(message);

                const navLink = document.createElement('a');
                navLink.href = adminHref;
                navLink.className = 'hidden';
                navLink.tabIndex = -1;
                navLink.setAttribute('aria-hidden', 'true');
                navLink.setAttribute('data-notification-nav-link', '1');
                navLink.setAttribute('hx-get', routerHref);
                navLink.setAttribute('hx-target', '#main-content');
                navLink.setAttribute('hx-push-url', adminHref);

                const side = document.createElement('div');
                side.className = 'flex items-center gap-2 shrink-0';
                const time = document.createElement('span');
                time.className = 'label-mono text-[8px] text-secondary whitespace-nowrap';
                time.textContent = 'Ahora';
                if (payload.attention) {
                    const snoozeBtn = document.createElement('button');
                    snoozeBtn.type = 'button';
                    snoozeBtn.className = 'label-mono text-[8px] text-secondary hover:text-tertiary transition-colors';
                    snoozeBtn.setAttribute('data-notification-snooze', '1');
                    snoozeBtn.setAttribute('data-snooze-minutes', '1440');
                    snoozeBtn.textContent = 'Aplazar';
                    side.appendChild(snoozeBtn);
                }
                const markBtn = document.createElement('button');
                markBtn.type = 'button';
                markBtn.className = 'label-mono text-[8px] text-secondary hover:text-tertiary transition-colors';
                markBtn.setAttribute('data-notification-mark-read', '1');
                markBtn.textContent = 'Leída';
                side.appendChild(time);
                side.appendChild(markBtn);

                row.appendChild(openButton);
                row.appendChild(side);
                wrapper.appendChild(row);
                wrapper.appendChild(navLink);
                return wrapper;
            };

            const buildQuickCreateUrl = function (view, extraParams, alsoSetLegacyCreateFlag) {
                const params = new URLSearchParams();
                params.set('view', String(view || '').trim());
                params.set('modo', 'lista');
                params.set('open_create', '1');
                if (alsoSetLegacyCreateFlag) {
                    params.set('crear', '1');
                }
                if (extraParams && typeof extraParams === 'object') {
                    Object.keys(extraParams).forEach(function (key) {
                        const value = String(extraParams[key] || '').trim();
                        if (value !== '') {
                            params.set(key, value);
                        }
                    });
                }
                return 'router.php?' + params.toString();
            };
            const buildListViewUrl = function (view, extraParams) {
                const params = new URLSearchParams();
                params.set('view', String(view || '').trim());
                params.set('modo', 'lista');
                if (extraParams && typeof extraParams === 'object') {
                    Object.keys(extraParams).forEach(function (key) {
                        const value = String(extraParams[key] || '').trim();
                        if (value !== '') {
                            params.set(key, value);
                        }
                    });
                }
                return 'router.php?' + params.toString();
            };
            const dispatchQuickCreateIntent = function (entity, context, emitEvent) {
                try {
                    window.__crmQuickCreateIntent = {
                        entity: String(entity || '').trim().toLowerCase(),
                        context: context && typeof context === 'object' ? context : {},
                        ts: Date.now(),
                    };
                } catch (_) {}
                if (emitEvent === false) {
                    return;
                }
                try {
                    window.dispatchEvent(new CustomEvent('crm:quick-create', {
                        detail: {
                            entity: String(entity || '').trim().toLowerCase(),
                            context: context && typeof context === 'object' ? context : {},
                        },
                    }));
                } catch (_) {}
            };

            const handleQuickAction = function (action) {
                const rawAction = String(action || '').trim().toLowerCase();
                const normalizedActionMap = {
                    'tr-recepcion': 'tr_recepcion',
                    'prospecto': 'lead',
                    'prospect': 'lead',
                    'task': 'tarea',
                    'note': 'nota',
                    'whiteboard': 'pizarra',
                    'proposal': 'propuesta',
                    'budget': 'presupuesto',
                    'calendar': 'calendar_event',
                    'event': 'calendar_event',
                    'form': 'formulario',
                    'knowledge': 'knowledge_page',
                };
                const resolvedAction = normalizedActionMap[rawAction] || rawAction;

                if (resolvedAction === 'tr_recepcion') {
                    const canQuickTrRecepcion = <?php echo $can_quick_tr_recepcion ? 'true' : 'false'; ?>;
                    if (!canQuickTrRecepcion) {
                        return;
                    }
                    openView('router.php?view=tr_recepcion');
                    return;
                }
                if (resolvedAction === 'cliente') {
                    openView(buildQuickCreateUrl('clientes'));
                    return;
                }
                if (resolvedAction === 'lead') {
                    openView(buildQuickCreateUrl('prospectos'));
                    return;
                }
                if (resolvedAction === 'tarea') {
                    openView(buildListViewUrl('tareas'), function () {
                        dispatchQuickCreateIntent('tarea', {}, false);
                    });
                    return;
                }
                if (resolvedAction === 'nota') {
                    const current = new URL(window.location.href);
                    const params = current.searchParams;
                    const view = (params.get('view') || '').trim().toLowerCase();
                    const mode = (params.get('modo') || '').trim().toLowerCase();
                    const idRaw = (params.get('id') || '').trim();
                    const idNum = /^\d+$/.test(idRaw) ? parseInt(idRaw, 10) : 0;

                    const noteContext = {};

                    if ((view === 'cliente_ficha' || (view === 'clientes' && mode === 'detalle')) && idNum > 0) {
                        noteContext.client_id = String(idNum);
                    } else if ((view === 'prospecto_ficha' || (view === 'prospectos' && mode === 'detalle')) && idNum > 0) {
                        noteContext.prospect_id = String(idNum);
                    } else if (view === 'perfil') {
                        noteContext.assignee_id = String(<?php echo (string) (int) $current_user_id; ?>);
                    } else if (view === 'notas') {
                        ['search', 'category', 'origin', 'client_id', 'prospect_id', 'assignee_id'].forEach(function (key) {
                            const value = (params.get(key) || '').trim();
                            if (value !== '') {
                                noteContext[key] = value;
                            }
                        });
                    }

                    openView(buildListViewUrl('notas', noteContext), function () {
                        dispatchQuickCreateIntent('nota', noteContext, false);
                    });
                    return;
                }
                if (resolvedAction === 'pizarra') {
                    openView('router.php?view=whiteboards&modo=editor');
                    return;
                }
                if (resolvedAction === 'propuesta') {
                    openView('router.php?view=propuestas_presupuestos&open_create=proposal');
                    return;
                }
                if (resolvedAction === 'presupuesto') {
                    openView('router.php?view=propuestas_presupuestos&open_create=budget');
                    return;
                }
                if (resolvedAction === 'intranet_post') {
                    openView('router.php?view=intranet&open_create=1');
                    return;
                }
                if (resolvedAction === 'calendar_event') {
                    if (!<?php echo !empty($quick_create_allowed['calendar_event']) ? 'true' : 'false'; ?>) {
                        return;
                    }
                    openView('router.php?view=calendario&open_create=1');
                    return;
                }
                if (resolvedAction === 'formulario') {
                    if (!<?php echo !empty($quick_create_allowed['formulario']) ? 'true' : 'false'; ?>) {
                        return;
                    }
                    openView('router.php?view=formularios_builder');
                    return;
                }
                if (resolvedAction === 'knowledge_page') {
                    if (!<?php echo !empty($quick_create_allowed['knowledge_page']) ? 'true' : 'false'; ?>) {
                        return;
                    }
                    openView('router.php?view=knowledge&modo=paginas');
                    return;
                }
                if (resolvedAction === 'energia_contrato') {
                    const canQuickEnergiaContrato = <?php echo $can_quick_energia_contrato ? 'true' : 'false'; ?>;
                    if (!canQuickEnergiaContrato) {
                        return;
                    }
                    openView('router.php?view=energia_contrato_form&id=0');
                }
            };

            const campaignsTop = document.getElementById('email-campaigns-top');
            const openEmailCampaigns = function () {
                openView('router.php?view=mensajes');
            };
            campaignsTop?.addEventListener('click', openEmailCampaigns);

            document.addEventListener('click', function (event) {
                const target = event.target;
                if (!(target instanceof Element)) {
                    return;
                }

                const notifToggle = target.closest('#notifications-toggle');
                if (notifToggle) {
                    event.preventDefault();
                    event.stopPropagation();
                    const refs = getRefs();
                    if (!refs.notifMenu) {
                        return;
                    }
                    const willOpen = refs.notifMenu.classList.contains('hidden');
                    refs.notifMenu.classList.toggle('hidden');
                    if (willOpen) {
                        positionFloatingTopMenu(notifToggle, refs.notifMenu);
                        void markAllNotificationsRead();
                    }
                    return;
                }

                const markAllBtn = target.closest('#notifications-mark-all');
                if (markAllBtn) {
                    event.preventDefault();
                    markAllNotificationsRead();
                    return;
                }

                const markReadBtn = target.closest('[data-notification-mark-read="1"]');
                if (markReadBtn) {
                    event.preventDefault();
                    event.stopPropagation();
                    const item = markReadBtn.closest('[data-notification-item="1"]');
                    markNotificationRead(item);
                    return;
                }

                const notificationOpen = target.closest('[data-notification-open="1"]');
                if (notificationOpen) {
                    event.preventDefault();
                    const item = notificationOpen.closest('[data-notification-item="1"]');
                    if (!(item instanceof HTMLElement)) {
                        return;
                    }
                    const href = item.getAttribute('data-notification-href') || '';
                    const id = parseInt(item.getAttribute('data-notification-id') || '0', 10);
                    const source = item.getAttribute('data-notification-source') || 'notifications';
                    const refs = getRefs();
                    const url = refs.notifRoot ? (refs.notifRoot.getAttribute('data-mark-read-url') || '') : '';
                    if (!Number.isFinite(id) || id <= 0 || url === '') {
                        openNotificationView(item);
                        return;
                    }
                    postJson(url, { id: id, source: source })
                        .then(function (data) {
                            markItemAsRead(item);
                            if (data && typeof data.unread !== 'undefined') {
                                setBadgeCount(parseInt(String(data.unread), 10) || 0);
                            }
                            if (data && data.purged) {
                                item.remove();
                                ensureEmptyState();
                                return;
                            }
                            const resolvedHref = data && typeof data.href === 'string' && data.href.trim() !== ''
                                ? data.href.trim()
                                : href;
                            const routerHref = toRouterViewUrl(resolvedHref);
                            if (routerHref !== href) {
                                item.setAttribute('data-notification-href', routerHref);
                                const navLink = item.querySelector('[data-notification-nav-link="1"]');
                                if (navLink instanceof HTMLAnchorElement) {
                                    const adminHref = toAdminViewUrl(routerHref);
                                    navLink.href = adminHref;
                                    navLink.setAttribute('hx-get', routerHref);
                                    navLink.setAttribute('hx-push-url', adminHref);
                                }
                            }
                            openNotificationView(item);
                        })
                        .catch(function (error) {
                            showNotificationReadError(error);
                            openNotificationView(item);
                        });
                    return;
                }

                const snoozeBtn = target.closest('[data-notification-snooze="1"]');
                if (snoozeBtn) {
                    event.preventDefault();
                    event.stopPropagation();
                    const item = snoozeBtn.closest('[data-notification-item="1"]');
                    const minutes = parseInt(snoozeBtn.getAttribute('data-snooze-minutes') || '1440', 10);
                    snoozeNotification(item, Number.isFinite(minutes) ? minutes : 1440);
                    return;
                }

                const quickActionBtn = target.closest('[data-quick-create]');
                if (quickActionBtn) {
                    event.preventDefault();
                    const action = quickActionBtn.getAttribute('data-quick-create') || '';
                    handleQuickAction(action);
                    return;
                }

                const launchpadOpenBtn = target.closest('[data-launchpad-open="1"]');
                if (launchpadOpenBtn) {
                    event.preventDefault();
                    setLaunchpadOpen(true);
                    return;
                }

                const launchpadCloseBtn = target.closest('[data-launchpad-close="1"]');
                if (launchpadCloseBtn) {
                    event.preventDefault();
                    setLaunchpadOpen(false);
                    return;
                }

                const launchpadOverlay = document.getElementById('launchpad-overlay');
                const launchpadCard = document.getElementById('launchpad-card');
                if (
                    launchpadOverlay instanceof HTMLElement &&
                    launchpadCard instanceof HTMLElement &&
                    !launchpadOverlay.classList.contains('hidden') &&
                    launchpadOverlay.contains(target) &&
                    !launchpadCard.contains(target)
                ) {
                    event.preventDefault();
                    setLaunchpadOpen(false);
                    return;
                }

                const launchpadAppBtn = target.closest('[data-launchpad-app]');
                if (launchpadAppBtn) {
                    event.preventDefault();
                    const route = (launchpadAppBtn.getAttribute('data-launchpad-route') || '').trim();
                    const view = (launchpadAppBtn.getAttribute('data-launchpad-app') || '').trim();
                    const targetRoute = route !== '' ? route : (view !== '' ? ('router.php?view=' + encodeURIComponent(view)) : '');
                    if (targetRoute !== '') {
                        setLaunchpadOpen(false);
                        openView(targetRoute);
                    }
                    return;
                }

                const refs = getRefs();
                const nodeTarget = event.target;
                if (!(nodeTarget instanceof Node)) {
                    return;
                }
                const insideNotifRoot = refs.notifRoot instanceof HTMLElement && refs.notifRoot.contains(nodeTarget);
                const insideNotifMenu = refs.notifMenu instanceof HTMLElement && refs.notifMenu.contains(nodeTarget);
                if (!insideNotifRoot && !insideNotifMenu) {
                    closeAllTopMenus();
                }
            });

            document.addEventListener('keydown', function (event) {
                const launchpadOverlay = document.getElementById('launchpad-overlay');
                const launchpadOpen = launchpadOverlay instanceof HTMLElement && !launchpadOverlay.classList.contains('hidden');
                if (launchpadOpen) {
                    if (event.key === 'ArrowRight') {
                        event.preventDefault();
                        launchpadMove(1, false);
                        return;
                    }
                    if (event.key === 'ArrowLeft') {
                        event.preventDefault();
                        launchpadMove(-1, false);
                        return;
                    }
                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        launchpadMove(1, true);
                        return;
                    }
                    if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        launchpadMove(-1, true);
                        return;
                    }
                    if (event.key === 'Enter') {
                        const activeTag = String((event.target && event.target.tagName) || '').toUpperCase();
                        if (activeTag === 'INPUT' || activeTag === 'TEXTAREA' || activeTag === 'BUTTON') {
                            event.preventDefault();
                            launchpadOpenActive();
                            return;
                        }
                    }
                }
                if (event.key === 'Escape') {
                    closeAllTopMenus();
                    setLaunchpadOpen(false);
                }
            });

            window.addEventListener('resize', function () {
                const refs = getRefs();
                const notifToggle = document.getElementById('notifications-toggle');
                if (refs.notifMenu && !refs.notifMenu.classList.contains('hidden')) {
                    positionFloatingTopMenu(notifToggle, refs.notifMenu);
                }
            });

            window.addEventListener('scroll', function () {
                const refs = getRefs();
                const notifToggle = document.getElementById('notifications-toggle');
                if (refs.notifMenu && !refs.notifMenu.classList.contains('hidden')) {
                    positionFloatingTopMenu(notifToggle, refs.notifMenu);
                }
            }, true);

            const launchpadSearch = document.getElementById('launchpad-search');
            if (launchpadSearch instanceof HTMLInputElement) {
                launchpadSearch.addEventListener('input', filterLaunchpad);
            }
            document.body.addEventListener('htmx:afterSwap', function (event) {
                const target = event?.target;
                if (!(target instanceof HTMLElement) || target.id !== 'launchpad-catalog') {
                    return;
                }
                filterLaunchpad();
                applyLaunchpadStagger();
            });
            applyLaunchpadStagger();
            requestDesktopNotificationsPermission();
            seedSeenNotificationsFromDom();
            connectNotificationEventSource();

            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'hidden') {
                    disconnectNotificationEventSource();
                    return;
                }
                connectNotificationEventSource();
            });
            window.addEventListener('pagehide', disconnectNotificationEventSource, { once: true });

            document.body.addEventListener('htmx:sseMessage', function (event) {
                const evt = event?.detail?.event || '';
                if (evt === 'notification_summary') {
                    handleRealtimeNotificationSummary(event?.detail?.data ?? event?.detail?.message ?? null);
                    return;
                }
                if (evt !== 'notification') {
                    return;
                }
                handleRealtimeNotificationPayload(event?.detail?.data ?? event?.detail?.message ?? null);
            });

            document.body.addEventListener('htmx:sseError', function (event) {
                // SSE puede reconectar automáticamente tras cortes puntuales/red.
                // Evitamos ruido en consola para eventos no críticos.
                event.preventDefault();
            });

            window.addEventListener('crm:tickets-unread-updated', function (event) {
                const count = event && event.detail ? event.detail.count : 0;
                setTicketUnreadBadges(count);
            });
        })();

        (function () {
            const modal = document.getElementById('spotlight-modal');
            const input = document.getElementById('spotlight-input');
            const closeButton = document.getElementById('spotlight-close');
            const backdrop = document.getElementById('spotlight-backdrop');
            const panel = document.getElementById('spotlight-panel');
            const results = document.getElementById('spotlight-results');
            const suggestions = document.getElementById('spotlight-suggestions');
            const feedback = document.getElementById('spotlight-feedback');
            if (!modal || !input || !closeButton || !backdrop || !panel || !suggestions || !feedback) {
                return;
            }

            let activeIndex = -1;
            let resultItems = [];
            let commandSuggestionItems = [];
            let feedbackTimer = null;
            let spotlightOpen = false;
            let lastOpenTrigger = null;

            const commandTemplates = [
                { key: 'ir_panel', fill: '> ir panel', label: 'Ir a Panel', hint: 'Abrir dashboard principal' },
                { key: 'ir_clientes', fill: '> ir clientes', label: 'Ir a Clientes', hint: 'Lista de clientes' },
                { key: 'ir_leads', fill: '> ir leads', label: 'Ir a Leads', hint: 'Lista de leads' },
                { key: 'ir_tareas', fill: '> ir tareas', label: 'Ir a Tareas', hint: 'Lista de tareas' },
                { key: 'ir_notas', fill: '> ir notas', label: 'Ir a Notas', hint: 'Repositorio de notas' },
                { key: 'ir_tickets', fill: '> ir tickets', label: 'Ir a Tickets', hint: 'Soporte y seguimiento' },
                { key: 'ir_medios', fill: '> abrir medios', label: 'Abrir Medios', hint: 'Explorador de archivos' },
                { key: 'ir_intranet', fill: '> ir intranet', label: 'Ir a Intranet', hint: 'Noticias internas' },
                { key: 'ir_pizarras', fill: '> ir pizarras', label: 'Ir a Pizarras', hint: 'Pizarras colaborativas' },
                { key: 'ir_presupuestos', fill: '> ir presupuestos', label: 'Ir a Presupuestos', hint: 'Documentos comerciales' },
                { key: 'ir_reservas', fill: '> ir reservas', label: 'Ir a Reservas', hint: 'Agenda de reservas y citas' },
                { key: 'ir_campanas', fill: '> ir campañas', label: 'Ir a Campañas Email', hint: 'Campañas de correo' },
                { key: 'tc', fill: '> tc Llamar a cliente', label: 'Crear tarea rápida', hint: 'Alias corto para nueva tarea' },
                { key: 't_done', fill: '> t 891 done', label: 'Completar tarea por ID', hint: 'Marca tarea como realizada' },
                { key: 't_open', fill: '> t 891 open', label: 'Reabrir tarea por ID', hint: 'Vuelve tarea a por_hacer' },
                { key: 'c', fill: '> c 256', label: 'Abrir cliente por ID', hint: 'Alias cliente <id>' },
                { key: 'l', fill: '> l 120', label: 'Abrir lead por ID', hint: 'Alias lead <id>' },
                { key: 'cliente_nuevo', fill: '> cliente nuevo Acme SL', label: 'Alta rápida cliente', hint: 'Crear cliente desde spotlight' },
                { key: 'lead_nuevo', fill: '> lead nuevo Contacto web', label: 'Alta rápida lead', hint: 'Crear lead desde spotlight' },
            ];

            const normalizeText = function (value) {
                return String(value || '').trim().toLowerCase();
            };

            const showFeedback = function (kind, message) {
                const text = String(message || '').trim();
                if (text === '') {
                    feedback.classList.add('hidden');
                    feedback.textContent = '';
                    return;
                }
                feedback.classList.remove('hidden');
                feedback.classList.remove('border-emerald-500/30', 'bg-emerald-500/10', 'text-emerald-700', 'border-rose-500/30', 'bg-rose-500/10', 'text-rose-700');
                if (kind === 'error') {
                    feedback.classList.add('border-rose-500/30', 'bg-rose-500/10', 'text-rose-700');
                } else {
                    feedback.classList.add('border-emerald-500/30', 'bg-emerald-500/10', 'text-emerald-700');
                }
                feedback.textContent = text;
                if (feedbackTimer) {
                    clearTimeout(feedbackTimer);
                }
                feedbackTimer = setTimeout(function () {
                    feedback.classList.add('hidden');
                    feedback.textContent = '';
                }, 2200);
            };

            const renderCommandSuggestions = function () {
                const raw = String(input.value || '');
                const normalized = normalizeText(raw);
                if (!normalized.startsWith('>')) {
                    suggestions.classList.add('hidden');
                    suggestions.innerHTML = '';
                    commandSuggestionItems = [];
                    return;
                }

                const query = normalizeText(normalized.slice(1));
                const list = commandTemplates.filter(function (item) {
                    if (query === '') {
                        return true;
                    }
                    const haystack = normalizeText(item.fill + ' ' + item.label + ' ' + item.hint);
                    return haystack.includes(query);
                }).slice(0, 7);

                if (list.length === 0) {
                    suggestions.classList.add('hidden');
                    suggestions.innerHTML = '';
                    commandSuggestionItems = [];
                    return;
                }

                const html = list.map(function (item) {
                    return (
                        '<button type="button" class="w-full text-left px-3 py-2 hover:bg-neutral/40 transition-all" data-spotlight-command-fill="'
                        + item.fill.replace(/"/g, '&quot;')
                        + '" data-spotlight-nav=\"1\">'
                        + '<p class="text-sm font-semibold text-primary">' + item.label + '</p>'
                        + '<p class="label-mono text-[9px] text-secondary">' + item.fill + ' · ' + item.hint + '</p>'
                        + '</button>'
                    );
                }).join('');

                suggestions.innerHTML = '<div class="divide-y divide-secondary/10">' + html + '</div>';
                suggestions.classList.remove('hidden');
                commandSuggestionItems = Array.from(suggestions.querySelectorAll('[data-spotlight-command-fill]'));
            };

            const refreshResultItems = function (resetIndex) {
                if (!results) {
                    resultItems = [];
                    activeIndex = -1;
                    return;
                }
                resultItems = Array.from(suggestions.querySelectorAll('[data-spotlight-command-fill], [data-spotlight-go="1"]'))
                    .concat(Array.from(results.querySelectorAll('[data-spotlight-go="1"]')));
                if (resultItems.length === 0) {
                    activeIndex = -1;
                    return;
                }
                if (resetIndex) {
                    activeIndex = 0;
                } else if (activeIndex < 0 || activeIndex >= resultItems.length) {
                    activeIndex = 0;
                }
            };

            const paintActiveItem = function () {
                resultItems.forEach(function (item, idx) {
                    if (!(item instanceof HTMLElement)) {
                        return;
                    }
                    const isActive = idx === activeIndex;
                    // El estado es el atributo; la piel la pone `.ui-selectable` desde
                    // el CSS. La forma es `toggle` -la que NO repinta- porque cada
                    // resultado del buscador trae su propio color (accion rapida en
                    // verde, sugerencia en azul, entrada normal sin color) y aqui solo
                    // hace falta MARCAR cual esta bajo el cursor del teclado.
                    item.classList.add('ui-selectable', 'ui-selectable--toggle');
                    item.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });
                if (activeIndex >= 0 && resultItems[activeIndex] instanceof HTMLElement) {
                    resultItems[activeIndex].scrollIntoView({ block: 'nearest' });
                }
            };

            const moveActive = function (delta) {
                if (resultItems.length === 0) {
                    return;
                }
                if (activeIndex < 0) {
                    activeIndex = 0;
                } else {
                    activeIndex = (activeIndex + delta + resultItems.length) % resultItems.length;
                }
                paintActiveItem();
            };

            const triggerActive = function () {
                if (activeIndex < 0 || activeIndex >= resultItems.length) {
                    return false;
                }
                const target = resultItems[activeIndex];
                if (!(target instanceof HTMLElement)) {
                    return false;
                }
                const fillCommand = target.getAttribute('data-spotlight-command-fill');
                if (fillCommand) {
                    input.value = fillCommand;
                    renderCommandSuggestions();
                    if (window.htmx) {
                        htmx.ajax('GET', 'router.php?view=spotlight&q=' + encodeURIComponent(fillCommand), { target: '#spotlight-results', swap: 'innerHTML' });
                    }
                    return true;
                }
                target.click();
                return true;
            };

            const openSpotlight = function () {
                if (spotlightOpen) {
                    setTimeout(function () {
                        input.focus();
                        input.select();
                    }, 0);
                    return;
                }
                spotlightOpen = true;
                modal.classList.remove('hidden');
                modal.setAttribute('aria-hidden', 'false');
                if ('inert' in modal) {
                    modal.inert = false;
                }
                if (results) {
                    results.innerHTML = '';
                }
                setTimeout(function () {
                    input.focus();
                    input.select();
                }, 0);
                if (window.htmx) {
                    const query = String(input.value || '').trim();
                    const url = query !== ''
                        ? ('router.php?view=spotlight&q=' + encodeURIComponent(query))
                        : 'router.php?view=spotlight';
                    htmx.ajax('GET', url, { target: '#spotlight-results', swap: 'innerHTML' });
                }
                renderCommandSuggestions();
                refreshResultItems(true);
                paintActiveItem();
            };

            const closeSpotlight = function () {
                if (!spotlightOpen && modal.classList.contains('hidden')) {
                    return;
                }
                if (document.activeElement instanceof HTMLElement && modal.contains(document.activeElement)) {
                    document.activeElement.blur();
                }
                spotlightOpen = false;
                modal.classList.add('hidden');
                modal.setAttribute('aria-hidden', 'true');
                if ('inert' in modal) {
                    modal.inert = true;
                }
                if (lastOpenTrigger instanceof HTMLElement && document.body.contains(lastOpenTrigger)) {
                    lastOpenTrigger.focus();
                    return;
                }
                const mainContent = document.getElementById('main-content');
                if (mainContent instanceof HTMLElement) {
                    if (!mainContent.hasAttribute('tabindex')) {
                        mainContent.setAttribute('tabindex', '-1');
                    }
                    mainContent.focus();
                }
            };

            document.querySelectorAll('[data-spotlight-open="1"]').forEach(function (button) {
                button.addEventListener('click', function () {
                    lastOpenTrigger = button;
                    openSpotlight();
                });
            });

            closeButton.addEventListener('click', closeSpotlight);
            backdrop.addEventListener('click', closeSpotlight);
            input.addEventListener('input', function () {
                renderCommandSuggestions();
                refreshResultItems(true);
                paintActiveItem();
            });
            modal.addEventListener('click', function (event) {
                if (!panel.contains(event.target)) {
                    closeSpotlight();
                }
            });

            document.addEventListener('keydown', function (event) {
                const isCmdK = (event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k';
                if (isCmdK) {
                    event.preventDefault();
                    openSpotlight();
                    return;
                }

                if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                    event.preventDefault();
                    closeSpotlight();
                    return;
                }

                if (!modal.classList.contains('hidden')) {
                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        refreshResultItems(false);
                        moveActive(1);
                        return;
                    }
                    if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        refreshResultItems(false);
                        moveActive(-1);
                        return;
                    }
                    if (event.key === 'Enter') {
                        const targetTag = String((event.target && event.target.tagName) || '').toUpperCase();
                        if (targetTag === 'INPUT' || targetTag === 'TEXTAREA') {
                            refreshResultItems(false);
                            if (triggerActive()) {
                                event.preventDefault();
                            }
                        }
                    }
                }
            });

            document.body.addEventListener('click', function (event) {
                if (event.target.closest('[data-spotlight-go="1"]')) {
                    closeSpotlight();
                }
            });

            if (results) {
                suggestions.addEventListener('click', function (event) {
                    const item = event.target.closest('[data-spotlight-command-fill]');
                    if (!(item instanceof HTMLElement)) {
                        return;
                    }
                    input.value = String(item.getAttribute('data-spotlight-command-fill') || '');
                    renderCommandSuggestions();
                    if (window.htmx) {
                        htmx.ajax('GET', 'router.php?view=spotlight&q=' + encodeURIComponent(input.value), { target: '#spotlight-results', swap: 'innerHTML' });
                    }
                    refreshResultItems(true);
                    paintActiveItem();
                    input.focus();
                });

                results.addEventListener('mouseover', function (event) {
                    const item = event.target.closest('[data-spotlight-go="1"], [data-spotlight-command-fill]');
                    if (!(item instanceof HTMLElement)) {
                        return;
                    }
                    refreshResultItems(false);
                    const idx = resultItems.indexOf(item);
                    if (idx >= 0) {
                        activeIndex = idx;
                        paintActiveItem();
                    }
                });

                document.body.addEventListener('htmx:afterSwap', function (event) {
                    const target = event.target;
                    if (!(target instanceof HTMLElement)) {
                        return;
                    }
                    if (target.id !== 'spotlight-results') {
                        return;
                    }
                    refreshResultItems(true);
                    paintActiveItem();
                });

                document.body.addEventListener('htmx:afterRequest', function (event) {
                    const elt = event.detail && event.detail.elt ? event.detail.elt : null;
                    if (!(elt instanceof HTMLElement)) {
                        return;
                    }
                    if (!elt.closest('#spotlight-panel')) {
                        return;
                    }
                    const xhr = event.detail && event.detail.xhr ? event.detail.xhr : null;
                    if (!xhr) {
                        return;
                    }
                    const okHeader = String(xhr.getResponseHeader('X-Task-Status-Ok') || '').trim();
                    const errorRaw = String(xhr.getResponseHeader('X-Task-Status-Error') || '').trim();
                    const errorText = errorRaw ? decodeURIComponent(errorRaw) : '';
                    if (okHeader === '1') {
                        showFeedback('ok', 'Comando ejecutado correctamente.');
                        return;
                    }
                    if (okHeader === '0') {
                        showFeedback('error', errorText || 'No se pudo ejecutar el comando.');
                        return;
                    }
                    if (event.detail.failed) {
                        showFeedback('error', 'Error al ejecutar la acción.');
                    }
                });
            }
        })();

        (function () {
            window.crmOpenActivityQuickFromButton = async function (node) {
                if (!(node instanceof HTMLElement)) return;
                if (node.dataset.activityBusy === '1') return;
                const url = String(node.getAttribute('data-activity-url') || '').trim();
                if (url === '') return;
                if (!window.CorePines || typeof window.CorePines.openSlideover !== 'function') return;
                const title = String(node.getAttribute('data-activity-title') || 'Actividad rápida').trim();
                const key = String(node.getAttribute('data-activity-key') || '').trim();
                const entityId = String(node.getAttribute('data-activity-id') || '').trim();
                const prevLabel = node.innerHTML;
                node.dataset.activityBusy = '1';
                if (node instanceof HTMLButtonElement) {
                    node.disabled = true;
                    node.textContent = 'Cargando...';
                }
                window.CorePines.openSlideover({
                    title: title,
                    html: '<div class="p-3 label-mono text-[10px] text-secondary">Cargando actividad...</div>'
                });
                try {
                    const root = document.getElementById('core-pines-slideover-root');
                    if (root instanceof HTMLElement) {
                        if (key === 'client') {
                            root.dataset.clientActivityOpen = '1';
                            root.dataset.clientActivityId = entityId;
                        } else if (key === 'prospect') {
                            root.dataset.prospectActivityOpen = '1';
                            root.dataset.prospectActivityId = entityId;
                        }
                    }
                    const rsp = await fetch(url, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const html = await rsp.text();
                    const bodyNode = document.querySelector('#core-pines-slideover-root [data-core-pines-slideover-body="1"]');
                    if (bodyNode instanceof HTMLElement) {
                        bodyNode.innerHTML = html;
                        if (window.htmx && typeof window.htmx.process === 'function') {
                            window.htmx.process(bodyNode);
                        }
                    }
                } finally {
                    delete node.dataset.activityBusy;
                    if (node instanceof HTMLButtonElement) node.disabled = false;
                    node.innerHTML = prevLabel;
                }
            };
        })();

        /*
         * AQUI VIVIA EL CIERRE GLOBAL DE MODALES POR CLIC FUERA, y era el peor
         * de todos porque no preguntaba de quien era el modal: cualquier capa
         * `.fixed.inset-0.z-50` de cualquier vista se cerraba al pulsar el
         * fondo. Hacia dos daños:
         *
         *   1. Descartaba formularios a medio rellenar sin avisar.
         *   2. Cerraba AÑADIENDO LA CLASE `hidden` al nodo. En un modal de
         *      Alpine -`x-show="srvModal"`- eso deja el estado en `true` y la
         *      capa oculta por una clase que Alpine no gobierna: volver a
         *      pulsar el boton pone `srvModal = true`, que ya lo era, no
         *      dispara ningun efecto y el modal NO VUELVE A ABRIRSE hasta
         *      recargar. Es el fallo que se reporto en Agenda.
         *
         * Un modal se cierra con sus botones o con Escape. Lo vigila
         * `tests/modal_dismissal_contract_test.php`.
         */

        (function () {
            const hideTimers = new WeakMap();
            document.addEventListener('scroll', function (event) {
                const scroller = event.target;
                if (!(scroller instanceof HTMLElement)) {
                    return;
                }
                scroller.classList.add('nxg-scrollbar-active');
                clearTimeout(hideTimers.get(scroller));
                hideTimers.set(scroller, setTimeout(function () {
                    scroller.classList.remove('nxg-scrollbar-active');
                    hideTimers.delete(scroller);
                }, 900));
            }, { capture: true, passive: true });
        })();

        (function () {
            if (!window.htmx) {
                return;
            }
            const progressRoot = document.getElementById('nxg-progress');
            const progressBar = document.getElementById('nxg-progress-bar');
            const progressLabel = document.getElementById('nxg-progress-label');
            const noticeStack = document.getElementById('crm-notice-stack');
            let progressVisible = false;
            let progressValue = 0;
            let pendingMainRequests = 0;
            let progressTicker = null;
            let progressShowTimer = null;
            let progressLabelTimer = null;
            const debugHtmx = window.__CRM_DEBUG_HTMX === true;
            let noticeSeq = 0;

            const toText = function (value, fallback) {
                const text = (value === null || value === undefined) ? '' : String(value).trim();
                return text !== '' ? text : fallback;
            };
            const pushNotice = function (kind, message, ttlMs) {
                if (!(noticeStack instanceof HTMLElement)) {
                    return;
                }
                const level = kind === 'warn' ? 'warn' : (kind === 'ok' ? 'ok' : 'error');
                const notice = document.createElement('div');
                const noticeId = 'crm-notice-' + (++noticeSeq);
                notice.className = 'crm-notice crm-notice--' + (level === 'ok' ? 'warn' : level);
                notice.setAttribute('role', level === 'error' ? 'alert' : 'status');
                notice.setAttribute('data-notice-id', noticeId);
                const icon = level === 'error' ? '⚠' : (level === 'warn' ? '!' : 'i');
                notice.innerHTML = '<span class="crm-notice__icon">' + icon + '</span><span class="crm-notice__msg"></span><button type="button" class="crm-notice__close" aria-label="Cerrar">×</button>';
                const messageEl = notice.querySelector('.crm-notice__msg');
                if (messageEl instanceof HTMLElement) {
                    messageEl.textContent = toText(message, 'Operación completada con observaciones.');
                }
                const close = function () {
                    notice.classList.remove('is-visible');
                    window.setTimeout(function () {
                        notice.remove();
                    }, 180);
                };
                notice.querySelector('.crm-notice__close')?.addEventListener('click', close);
                noticeStack.appendChild(notice);
                while (noticeStack.children.length > 3) {
                    noticeStack.firstElementChild?.remove();
                }
                window.requestAnimationFrame(function () {
                    notice.classList.add('is-visible');
                });
                window.setTimeout(close, Math.max(2200, Number(ttlMs || 5200)));
            };
            window.crmNotify = function (kind, message, ttlMs) {
                const payload = {
                    type: String(kind || 'info'),
                    message: toText(message, ''),
                    duration: Number(ttlMs || 0) > 0 ? Number(ttlMs) : 5200
                };
                if (window.CorePines && typeof window.CorePines.toast === 'function') {
                    window.CorePines.toast(payload);
                    return;
                }
                pushNotice(payload.type, payload.message, payload.duration);
            };

            const ensureCorePinesRuntime = function () {
                if (window.CorePines && typeof window.CorePines.openSlideover === 'function' && typeof window.CorePines.openContextMenu === 'function') {
                    return;
                }
                const existing = document.querySelector('script[data-core-pines-recovery="1"]');
                if (existing) return;
                const script = document.createElement('script');
                script.src = <?php echo json_encode($core_pines_js_url_versioned, JSON_UNESCAPED_SLASHES); ?>;
                script.defer = false;
                script.async = false;
                script.setAttribute('data-core-pines-recovery', '1');
                script.onload = function () {
                    script.remove();
                };
                script.onerror = function () {
                    script.remove();
                };
                document.head.appendChild(script);
            };
            ensureCorePinesRuntime();
            document.body.addEventListener('htmx:afterSwap', function () {
                ensureCorePinesRuntime();
            });

            const markTracked = function (event) {
                const xhr = event && event.detail ? event.detail.xhr : null;
                if (xhr && typeof xhr === 'object') {
                    xhr.__nxgProgressTracked = true;
                }
            };
            const isTracked = function (event) {
                const xhr = event && event.detail ? event.detail.xhr : null;
                return !!(xhr && typeof xhr === 'object' && xhr.__nxgProgressTracked === true);
            };
            const setProgress = function (value) {
                if (!(progressBar instanceof HTMLElement)) {
                    return;
                }
                progressValue = Math.max(0, Math.min(100, value));
                progressBar.style.width = progressValue.toFixed(2) + '%';
            };
            const startProgressVisual = function () {
                if (!(progressRoot instanceof HTMLElement)) {
                    return;
                }
                if (progressVisible) {
                    return;
                }
                progressVisible = true;
                progressRoot.classList.add('is-active');
                setProgress(Math.max(10, progressValue));
                progressTicker = window.setInterval(function () {
                    if (!progressVisible) {
                        return;
                    }
                    if (progressValue < 85) {
                        setProgress(progressValue + (85 - progressValue) * 0.18);
                    }
                }, 120);
                if (progressLabelTimer) {
                    clearTimeout(progressLabelTimer);
                }
                progressLabelTimer = window.setTimeout(function () {
                    if (progressVisible && progressLabel instanceof HTMLElement) {
                        progressLabel.classList.add('is-active');
                    }
                }, 700);
            };
            const stopProgressVisual = function () {
                if (!progressVisible) {
                    return;
                }
                if (progressLabelTimer) {
                    clearTimeout(progressLabelTimer);
                    progressLabelTimer = null;
                }
                if (progressLabel instanceof HTMLElement) {
                    progressLabel.classList.remove('is-active');
                }
                if (progressTicker) {
                    clearInterval(progressTicker);
                    progressTicker = null;
                }
                setProgress(100);
                window.setTimeout(function () {
                    if (!(progressRoot instanceof HTMLElement)) {
                        return;
                    }
                    progressRoot.classList.remove('is-active');
                    progressVisible = false;
                    setProgress(0);
                }, 180);
            };
            const beginMainRequest = function () {
                pendingMainRequests += 1;
                if (progressShowTimer) {
                    return;
                }
                progressShowTimer = window.setTimeout(function () {
                    progressShowTimer = null;
                    if (pendingMainRequests > 0) {
                        startProgressVisual();
                    }
                }, 120);
            };
            const endMainRequest = function () {
                pendingMainRequests = Math.max(0, pendingMainRequests - 1);
                if (pendingMainRequests === 0) {
                    if (progressShowTimer) {
                        clearTimeout(progressShowTimer);
                        progressShowTimer = null;
                    }
                    stopProgressVisual();
                }
            };
            window.__crmReconcileMainRequestState = function () {
                if (pendingMainRequests <= 0 && !progressVisible && !progressShowTimer) {
                    return;
                }
                pendingMainRequests = 0;
                if (progressShowTimer) {
                    clearTimeout(progressShowTimer);
                    progressShowTimer = null;
                }
                stopProgressVisual();
            };

            const pick = function (event) {
                const detail = event && event.detail ? event.detail : {};
                const requestConfig = detail.requestConfig || {};
                const path = requestConfig.path || '';
                const target = detail.target && detail.target.id ? detail.target.id : '';
                return { path, target };
            };
        document.body.addEventListener('htmx:configRequest', function (event) {
            const detail = event && event.detail ? event.detail : {};
            const verb = String(detail.verb || 'get').toLowerCase();
            if (!['post', 'put', 'patch', 'delete'].includes(verb)) {
                return;
            }
            const params = detail.parameters || (detail.parameters = {});
            try {
                const current = new URL(window.location.href);
                const currentQuery = current.searchParams.toString();
                if (!params.return_view) {
                    params.return_view = current.searchParams.get('view') || '';
                }
                if (!params.return_modo) {
                    params.return_modo = current.searchParams.get('modo') || '';
                }
                if (!params.return_query) {
                    params.return_query = currentQuery;
                }
            } catch (_) {}
        });
        document.body.addEventListener('htmx:beforeRequest', function (event) {
            const data = pick(event);
            if (data.target === 'main-content' || data.target === 'config-seccion') {
                if (typeof window.crmCloseAllTopMenus === 'function') {
                    window.crmCloseAllTopMenus();
                }
            }
            if (data.target === 'main-content') {
                [
                    'note-modal',
                    'note-preview-modal',
                    'core-media-picker-modal',
                    'task-modal',
                    'task-labels-modal',
                    'task-flow-modal',
                    'spotlight-modal',
                    'accessibility-modal',
                    'launchpad-overlay'
                ].forEach(function (id) {
                    const node = document.getElementById(id);
                    if (node instanceof HTMLElement) {
                        if (document.activeElement instanceof HTMLElement && node.contains(document.activeElement)) {
                            document.activeElement.blur();
                        }
                        const isCorePinesModal = node.matches('[data-core-pines-modal-root="1"]');
                        if (isCorePinesModal && window.CorePines && typeof window.CorePines.closeModal === 'function') {
                            window.CorePines.closeModal(node);
                        } else if (isCorePinesModal) {
                            node.hidden = true;
                            node.classList.remove('is-open');
                            node.setAttribute('aria-hidden', 'true');
                        } else {
                            node.classList.add('hidden');
                        }
                        if (id === 'spotlight-modal') {
                            node.setAttribute('aria-hidden', 'true');
                            if ('inert' in node) {
                                node.inert = true;
                            }
                        } else {
                            node.setAttribute('aria-hidden', 'true');
                        }
                    }
                });
                document.body.classList.remove('crm-overlay-active');
            }
            if (data.target === 'main-content') {
                markTracked(event);
                beginMainRequest();
            }
        });
            document.body.addEventListener('htmx:afterRequest', function (event) {
                if (isTracked(event)) {
                    endMainRequest();
                }
            });
            document.body.addEventListener('htmx:sendAbort', function (event) {
                const data = pick(event);
                if (debugHtmx) {
                    console.warn('[HTMX sendAbort]', data.path, 'target=' + data.target);
                }
                if (isTracked(event)) {
                    endMainRequest();
                }
            });
            document.body.addEventListener('htmx:targetError', function (event) {
                const data = pick(event);
                if (debugHtmx) {
                    console.error('[HTMX targetError]', data.path, 'target=' + data.target, event.detail);
                }
                pushNotice('error', 'No se pudo renderizar la vista solicitada. Reintenta o recarga.', 7000);
                if (isTracked(event)) {
                    endMainRequest();
                }
            });
            document.body.addEventListener('htmx:swapError', function (event) {
                const data = pick(event);
                if (debugHtmx) {
                    console.error('[HTMX swapError]', data.path, 'target=' + data.target, event.detail);
                }
                pushNotice('error', 'Error al actualizar la pantalla. Se mantuvo la vista anterior.', 7000);
                if (isTracked(event)) {
                    endMainRequest();
                }
            });
            document.body.addEventListener('htmx:responseError', function (event) {
                const data = pick(event);
                if (debugHtmx) {
                    console.error('[HTMX responseError]', data.path, 'target=' + data.target, event.detail);
                }
                const xhr = event && event.detail ? event.detail.xhr : null;
                const status = xhr && typeof xhr.status === 'number' ? xhr.status : 0;
                const baseMsg = status >= 500
                    ? 'Error interno del servidor al cargar la vista.'
                    : status === 404
                        ? 'Recurso no encontrado (404).'
                        : 'La petición falló y no se pudo completar.';
                pushNotice('error', baseMsg, 7500);
                if (isTracked(event)) {
                    endMainRequest();
                }
            });
            document.body.addEventListener('invalid', function (event) {
                const target = event.target instanceof HTMLElement ? event.target : null;
                if (!target) {
                    return;
                }
                const input = target;
                const message = toText(input.validationMessage, 'Revisa los campos obligatorios.');
                pushNotice('warn', message, 6500);
                const isHidden = input.matches('[hidden], .hidden, [type="hidden"]');
                if (isHidden) {
                    const fieldName = input.getAttribute('name') || 'campo';
                    pushNotice('warn', 'El campo "' + fieldName + '" está oculto y bloquea el envío. Revísalo.', 7000);
                }
            }, true);
            window.addEventListener('error', function (event) {
                const msg = toText(event && event.message, '');
                const source = toText(event && event.filename, '').toLowerCase();
                const lower = msg.toLowerCase();
                if (lower === 'script error.' || lower === 'script error') {
                    // Error genérico cross-script/no accionable para usuario.
                    return;
                }
                if (lower.includes('resizeobserver loop limit exceeded')) {
                    return;
                }
                if (msg !== '') {
                    pushNotice('error', 'Error de interfaz: ' + msg, 6000);
                }
            });
            window.addEventListener('unhandledrejection', function (event) {
                const reason = event ? event.reason : null;
                if (reason && typeof reason === 'object' && reason.isFromCancelledTransition === true) {
                    event.preventDefault();
                    return;
                }
                const msg = toText((reason && reason.message) ? reason.message : reason, '');
                if (msg !== '') {
                    pushNotice('error', 'Error no controlado: ' + msg, 7000);
                } else {
                    pushNotice('error', 'Se detectó un error no controlado en la interfaz.', 7000);
                }
            });
        })();
    </script>
    <script>
        (function () {
            const storageKey = 'crm_accessibility_preferences_v1';
            const defaults = {
                wordSpacing: 0,
                lineHeight: 0,
                highContrast: false,
                focusVisible: false,
                underlinedLinks: false,
                reduceMotion: false,
                scale: 100
            };
            const modal = document.getElementById('accessibility-modal');
            if (!(modal instanceof HTMLElement)) return;

            const contrastInput = modal.querySelector('[data-a11y-high-contrast="1"]');
            const scaleInput = modal.querySelector('[data-a11y-scale="1"]');
            const spacingInput = modal.querySelector('[data-a11y-word-spacing="1"]');
            const lineHeightInput = modal.querySelector('[data-a11y-line-height="1"]');
            const focusInput = modal.querySelector('[data-a11y-focus-visible="1"]');
            const linksInput = modal.querySelector('[data-a11y-underlined-links="1"]');
            const motionInput = modal.querySelector('[data-a11y-reduce-motion="1"]');

            const readSettings = function () {
                try {
                    const raw = window.localStorage.getItem(storageKey);
                    const parsed = raw ? JSON.parse(raw) : {};
                    return Object.assign({}, defaults, parsed && typeof parsed === 'object' ? parsed : {});
                } catch (_) {
                    return Object.assign({}, defaults);
                }
            };
            let current = readSettings();

            const saveAndApply = function () {
                current.scale = [100, 112, 125, 140].includes(Number(current.scale)) ? Number(current.scale) : 100;
                current.wordSpacing = [0, 1, 2].includes(Number(current.wordSpacing)) ? Number(current.wordSpacing) : 0;
                current.lineHeight = [0, 1, 2].includes(Number(current.lineHeight)) ? Number(current.lineHeight) : 0;
                current.highContrast = Boolean(current.highContrast);
                current.focusVisible = Boolean(current.focusVisible);
                current.underlinedLinks = Boolean(current.underlinedLinks);
                current.reduceMotion = Boolean(current.reduceMotion);
                try { window.localStorage.setItem(storageKey, JSON.stringify(current)); } catch (_) {}
                document.documentElement.dataset.a11yScale = String(current.scale);
                document.documentElement.dataset.a11yReduceMotion = current.reduceMotion ? 'true' : 'false';
                document.body.dataset.a11yWordSpacing = String(current.wordSpacing);
                document.body.dataset.a11yLineHeight = String(current.lineHeight);
                document.body.classList.toggle('a11y-high-contrast', current.highContrast);
                document.body.classList.toggle('a11y-focus-visible', current.focusVisible);
                document.body.classList.toggle('a11y-underlined-links', current.underlinedLinks);
            };

            const syncControls = function () {
                if (contrastInput instanceof HTMLInputElement) contrastInput.checked = current.highContrast;
                if (scaleInput instanceof HTMLSelectElement) scaleInput.value = String(current.scale);
                if (spacingInput instanceof HTMLSelectElement) spacingInput.value = String(current.wordSpacing);
                if (lineHeightInput instanceof HTMLSelectElement) lineHeightInput.value = String(current.lineHeight);
                if (focusInput instanceof HTMLInputElement) focusInput.checked = current.focusVisible;
                if (linksInput instanceof HTMLInputElement) linksInput.checked = current.underlinedLinks;
                if (motionInput instanceof HTMLInputElement) motionInput.checked = current.reduceMotion;
            };
            const open = function () {
                syncControls();
                if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                    window.CorePines.openModal(modal, { initialFocus: '[data-a11y-high-contrast="1"]' });
                }
            };

            document.addEventListener('click', function (event) {
                const target = event.target instanceof Element ? event.target : null;
                const trigger = target ? target.closest('[data-accessibility-open="1"]') : null;
                if (trigger) open();
            });
            modal.addEventListener('click', function (event) {
                const target = event.target instanceof Element ? event.target : null;
                if (target && target.closest('[data-accessibility-reset="1"]')) {
                    current = Object.assign({}, defaults);
                    saveAndApply();
                    syncControls();
                }
            });
            modal.addEventListener('change', function (event) {
                const target = event.target;
                if (target === contrastInput && contrastInput instanceof HTMLInputElement) current.highContrast = contrastInput.checked;
                if (target === scaleInput && scaleInput instanceof HTMLSelectElement) current.scale = Number(scaleInput.value);
                if (target === spacingInput && spacingInput instanceof HTMLSelectElement) current.wordSpacing = Number(spacingInput.value);
                if (target === lineHeightInput && lineHeightInput instanceof HTMLSelectElement) current.lineHeight = Number(lineHeightInput.value);
                if (target === focusInput && focusInput instanceof HTMLInputElement) current.focusVisible = focusInput.checked;
                if (target === linksInput && linksInput instanceof HTMLInputElement) current.underlinedLinks = linksInput.checked;
                if (target === motionInput && motionInput instanceof HTMLInputElement) current.reduceMotion = motionInput.checked;
                saveAndApply();
            });

            saveAndApply();
        })();
    </script>
</body>
</html>


