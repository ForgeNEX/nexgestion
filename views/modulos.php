<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/modulos.php - Gestión de activación y carga ZIP de módulos.

if (!function_exists('crm_config_ui_tooltip')) {
    require_once __DIR__ . '/partials/config_ui.php';
}
require_once __DIR__ . '/partials/permission_language.php';

if (!isset($gestor_modulos)) {
    require_once __DIR__ . '/../db.php';
    $gestor_modulos = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__));
}

$modulos_hx_target = $modulos_hx_target ?? '#main-content';
$modulos_action_view = $modulos_action_view ?? 'modulos';
$modulos_show_intro = isset($modulos_show_intro) ? (bool) $modulos_show_intro : true;
$modulos_show_lifecycle = isset($modulos_show_lifecycle) ? (bool) $modulos_show_lifecycle : true;
$modulos_show_access = isset($modulos_show_access) ? (bool) $modulos_show_access : true;
$modulos_show_permissions = isset($modulos_show_permissions) ? (bool) $modulos_show_permissions : true;
$modulos_show_public_routes = isset($modulos_show_public_routes) ? (bool) $modulos_show_public_routes : $modulos_show_lifecycle;
$modulos_in_config_shell = $modulos_action_view === 'configuracion_modulos';
$modulos_fast_permission_toggle = in_array($modulos_action_view, ['configuracion_modulos', 'configuracion_seguridad'], true);
$requested_shell_section = strtolower(trim((string) ($_REQUEST['section'] ?? '')));
$requested_section = strtolower(trim((string) ($_REQUEST['modules_section'] ?? ($_REQUEST['section'] ?? 'catalogo'))));
if (!in_array($requested_section, ['catalogo', 'rutas'], true)) {
    $requested_section = 'catalogo';
}
if (!$modulos_show_public_routes && $requested_section === 'rutas') {
    $requested_section = 'catalogo';
}
$modulos = $gestor_modulos->obtenerModulos();
$modulos_catalogo = array_values(array_filter($modulos, static function (array $m): bool {
    $slug = strtolower(trim((string) ($m['slug'] ?? '')));
    $isCore = (bool) ($m['is_core'] ?? false);
    // UX: el núcleo del sistema no se muestra en el catálogo operativo.
    if ($isCore || $slug === 'crm_core') {
        return false;
    }
    return true;
}));
$modulos_por_slug = [];
foreach ($modulos as $m) {
    $modSlug = strtolower(trim((string) ($m['slug'] ?? '')));
    if ($modSlug !== '') {
        $modulos_por_slug[$modSlug] = $m;
    }
}
$matriz = $gestor_modulos->obtenerMatrizAccesos();
$groups = is_array($matriz['groups'] ?? null) ? $matriz['groups'] : [];
$configurablePermissionGroups = array_values(array_filter($groups, static function (array $group): bool {
    return strtolower(trim((string) ($group['name'] ?? ''))) !== 'clientes';
}));
$protectedAdminGroupIds = array_values(array_filter(array_map(static fn (array $group): int => (int) ($group['id'] ?? 0), $configurablePermissionGroups), static fn (int $id): bool => $id > 0 && $gestor_modulos->esGrupoAdministradorProtegido($id)));
$editablePermissionGroups = array_values(array_filter($configurablePermissionGroups, static fn (array $group): bool => !in_array((int) ($group['id'] ?? 0), $protectedAdminGroupIds, true)));
$permissionGroupIds = array_fill_keys(array_map(static fn (array $group): int => (int) ($group['id'] ?? 0), $configurablePermissionGroups), true);
$modules_with_access = is_array($matriz['modules'] ?? null) ? $matriz['modules'] : [];
$matriz_permisos = $gestor_modulos->obtenerMatrizPermisos();
$modules_with_permissions = is_array($matriz_permisos['modules'] ?? null) ? $matriz_permisos['modules'] : [];
$permission_bulk_templates = $gestor_modulos->obtenerPlantillasPermisosMasivos();
$permission_bulk_group_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_REQUEST['group_ids'] ?? [])), static fn (int $id): bool => $id > 0)));
$permission_bulk_template = strtolower(trim((string) ($_REQUEST['permission_template'] ?? 'operacion')));
$permission_bulk_source_group_id = (int) ($_REQUEST['source_group_id'] ?? 0);
$public_routes = $gestor_modulos->obtenerExposicionesPublicas();
$public_legacy_issues = $gestor_modulos->obtenerDiagnosticoExposicionesLegacy();
$current_group_id = isset($current_group_id) ? (int) $current_group_id : (isset($current_user['group_id']) ? (int) $current_user['group_id'] : null);
$can_manage_modules = $gestor_modulos->tienePermiso('crm_core', 'modulos.activar', $current_group_id);
$can_promote_module_zip = $can_manage_modules;
$can_view_labs_workspace = false;

$requested_q = trim((string) ($_REQUEST['q'] ?? ''));
$requested_status = strtolower(trim((string) ($_REQUEST['status'] ?? 'todos')));
if (!in_array($requested_status, ['todos', 'activados', 'desactivados'], true)) {
    $requested_status = 'todos';
}
$requested_page = (int) ($_REQUEST['page'] ?? 1);
if ($requested_page < 1) {
    $requested_page = 1;
}
$requested_per_page = (int) ($_REQUEST['per_page'] ?? 10);
if (!in_array($requested_per_page, [5, 10, 20, 50], true)) {
    $requested_per_page = 10;
}

$modulos_filtrados = array_values(array_filter($modulos_catalogo, static function (array $modulo) use ($requested_q, $requested_status): bool {
    $slug = strtolower(trim((string) ($modulo['slug'] ?? '')));
    $name = strtolower(trim((string) ($modulo['name'] ?? $slug)));
    $enabled = (bool) ($modulo['enabled'] ?? false);

    if ($requested_q !== '') {
        $needle = strtolower($requested_q);
        if (!str_contains($slug, $needle) && !str_contains($name, $needle)) {
            return false;
        }
    }

    if ($requested_status === 'activados' && !$enabled) {
        return false;
    }
    if ($requested_status === 'desactivados' && $enabled) {
        return false;
    }

    return true;
}));

$total_modulos_filtrados = count($modulos_filtrados);
$total_paginas = max(1, (int) ceil($total_modulos_filtrados / $requested_per_page));
if ($requested_page > $total_paginas) {
    $requested_page = $total_paginas;
}
$offset_modulos = ($requested_page - 1) * $requested_per_page;
$modulos_pagina = array_slice($modulos_filtrados, $offset_modulos, $requested_per_page);

$build_modules_query = static function (array $overrides = []) use ($modulos_action_view, $requested_q, $requested_status, $requested_page, $requested_per_page, $requested_section, $modulos_in_config_shell, $requested_shell_section): string {
    $params = [
        'view' => $modulos_action_view,
        'q' => $requested_q,
        'status' => $requested_status,
        'page' => $requested_page,
        'per_page' => $requested_per_page,
    ];

    if ($modulos_in_config_shell) {
        $params['section'] = $requested_shell_section !== '' ? $requested_shell_section : 'configuracion_modulos';
        $params['modules_section'] = $requested_section;
    } else {
        $params['section'] = $requested_section;
    }

    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }

    if ((string) ($params['q'] ?? '') === '') {
        unset($params['q']);
    }

    return 'router.php?' . http_build_query($params);
};

$public_route_q = trim((string) ($_REQUEST['public_q'] ?? ''));
$public_route_page = (int) ($_REQUEST['public_page'] ?? 1);
if ($public_route_page < 1) {
    $public_route_page = 1;
}
$public_route_per_page = (int) ($_REQUEST['public_per_page'] ?? 10);
if (!in_array($public_route_per_page, [10, 25, 50], true)) {
    $public_route_per_page = 10;
}

$public_routes_filtered = array_values(array_filter($public_routes, static function (array $route) use ($public_route_q): bool {
    if ($public_route_q === '') {
        return true;
    }
    $needle = strtolower($public_route_q);
    $module = strtolower((string) ($route['module_name'] ?? ''));
    $title = strtolower((string) ($route['title'] ?? ''));
    $alias = strtolower((string) ($route['alias_path'] ?? ''));
    return str_contains($module, $needle) || str_contains($title, $needle) || str_contains($alias, $needle);
}));

$public_routes_total = count($public_routes_filtered);
$public_routes_pages = max(1, (int) ceil($public_routes_total / $public_route_per_page));
if ($public_route_page > $public_routes_pages) {
    $public_route_page = $public_routes_pages;
}
$public_routes_offset = ($public_route_page - 1) * $public_route_per_page;
$public_routes_page = array_slice($public_routes_filtered, $public_routes_offset, $public_route_per_page);

$build_public_query = static function (array $overrides = []) use (
    $modulos_action_view,
    $requested_section,
    $requested_shell_section,
    $modulos_in_config_shell,
    $requested_q,
    $requested_status,
    $requested_page,
    $requested_per_page,
    $public_route_q,
    $public_route_page,
    $public_route_per_page
): string {
    $params = [
        'view' => $modulos_action_view,
        'q' => $requested_q,
        'status' => $requested_status,
        'page' => $requested_page,
        'per_page' => $requested_per_page,
        'public_q' => $public_route_q,
        'public_page' => $public_route_page,
        'public_per_page' => $public_route_per_page,
    ];

    if ($modulos_in_config_shell) {
        $params['section'] = $requested_shell_section !== '' ? $requested_shell_section : 'configuracion_modulos';
        $params['modules_section'] = $requested_section;
    } else {
        $params['section'] = $requested_section;
    }

    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }

    if ((string) ($params['q'] ?? '') === '') {
        unset($params['q']);
    }
    if ((string) ($params['public_q'] ?? '') === '') {
        unset($params['public_q']);
    }

    return 'router.php?' . http_build_query($params);
};

$build_modules_admin_url = static function (array $overrides = []) use (
    $modulos_in_config_shell,
    $requested_section,
    $requested_q,
    $requested_status,
    $requested_page,
    $requested_per_page,
    $public_route_q,
    $public_route_page,
    $public_route_per_page
): string {
    if (!$modulos_in_config_shell) {
        return '';
    }

    $params = [
        'view' => 'configuracion',
        'section' => 'configuracion_modulos',
        'modules_section' => $requested_section,
        'q' => $requested_q,
        'status' => $requested_status,
        'page' => $requested_page,
        'per_page' => $requested_per_page,
        'public_q' => $public_route_q,
        'public_page' => $public_route_page,
        'public_per_page' => $public_route_per_page,
    ];

    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }

    return 'admin.php?' . http_build_query($params);
};

$render_section_state_inputs = static function () use ($modulos_in_config_shell, $requested_section): string {
    if ($modulos_in_config_shell) {
        return '<input type="hidden" name="section" value="configuracion_modulos">' . "\n"
            . '<input type="hidden" name="modules_section" value="' . s($requested_section) . '">';
    }
    return '<input type="hidden" name="section" value="' . s($requested_section) . '">';
};

$scheme = (!empty($_SERVER['HTTPS']) && (string) $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$baseDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['PHP_SELF'] ?? '/'))), '/');
$baseUrl = $scheme . '://' . $host . ($baseDir !== '' && $baseDir !== '.' ? $baseDir : '');

$action_ok = null;
$action_error = null;
$action_message = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $action_ok = $module_action_result['ok'] ?? false;
    $action_error = $module_action_result['error'] ?? null;
    $action_message = (string) ($module_action_result['message'] ?? '');
}
$tenantBillingSummary = is_array($tenantBillingSummary ?? null) ? $tenantBillingSummary : null;
$tenantBillingLines = is_array($tenantBillingSummary['billing_lines'] ?? null) ? $tenantBillingSummary['billing_lines'] : [];
$tenantDirectPurchases = is_array($tenantBillingSummary['direct_purchases'] ?? null) ? $tenantBillingSummary['direct_purchases'] : [];
$tenantInvoiceEvents = is_array($tenantBillingSummary['invoice_events'] ?? null) ? $tenantBillingSummary['invoice_events'] : [];
$modulesGridViewDefaults = [
    'sort' => 'name_asc',
    'columns' => [
        'modulo' => true,
        'version' => true,
        'migraciones' => true,
        'tipo' => false,
        'estado' => true,
        'acciones' => true,
    ],
];
$modulesGridView = $modulesGridViewDefaults;
if (isset($current_user_id) && (int) $current_user_id > 0) {
    try {
        $gridStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $gridStmt->execute([
            ':user_id' => (int) $current_user_id,
            ':setting_key' => 'modules_catalog_grid_view_v1',
        ]);
        $gridRaw = (string) ($gridStmt->fetchColumn() ?: '');
        if ($gridRaw !== '') {
            $decoded = json_decode($gridRaw, true);
            if (is_array($decoded)) {
                $sort = strtolower(trim((string) ($decoded['sort'] ?? '')));
                if (in_array($sort, ['name_asc', 'status_asc', 'version_desc'], true)) {
                    $modulesGridView['sort'] = $sort;
                }
                $cols = isset($decoded['columns']) && is_array($decoded['columns']) ? $decoded['columns'] : [];
                foreach (array_keys($modulesGridViewDefaults['columns']) as $colKey) {
                    if (array_key_exists($colKey, $cols)) {
                        $modulesGridView['columns'][$colKey] = (bool) $cols[$colKey];
                    }
                }
                // UX: en catálogo operativo ocultamos "Tipo" de forma permanente.
                $modulesGridView['columns']['tipo'] = false;
            }
        }
    } catch (Throwable $e) {
        $modulesGridView = $modulesGridViewDefaults;
    }
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500" data-modules-admin-url="<?php echo s($build_modules_admin_url()); ?>"<?php echo $modulos_in_config_shell ? ' data-config-spa="1"' : ''; ?>>
    <?php if ($action_ok === true): ?>
        <div class="mb-6 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 shadow-[0_18px_40px_-34px_rgba(16,185,129,0.45)]" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($action_message !== '' ? $action_message : 'Estado del módulo actualizado correctamente.'); ?>">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($action_message !== '' ? $action_message : 'Estado del módulo actualizado correctamente.'); ?></p>
        </div>
    <?php elseif ($action_error): ?>
        <div class="mb-6 rounded-2xl border border-red-500/30 bg-red-500/10 px-4 py-3 shadow-[0_18px_40px_-34px_rgba(239,68,68,0.35)]" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $action_error); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s($action_error); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($modulos_show_intro): ?>
    <div class="mb-10 rounded-[1.75rem] border border-tertiary/15 bg-[color:color-mix(in_srgb,var(--color-surface)_94%,var(--color-tertiary)_6%)] p-6 shadow-[0_20px_60px_-40px_rgba(15,23,42,0.35)]">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-6">
        <div>
            <p class="label-mono text-secondary mb-1">
                <?php echo $modulos_show_lifecycle ? 'Orquestación modular' : 'Seguridad de acceso'; ?>
            </p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">
                <?php echo $modulos_show_lifecycle ? 'Gestión de Módulos' : 'Permisos'; ?>
            </h2>
            <div class="mt-2">
                <?php
                echo crm_config_ui_tooltip(
                    'Workspace modular',
                    'Panel operativo para instalar, exponer, securizar y mantener módulos externos sin salir del shell de Configuración.'
                );
                ?>
            </div>
        </div>
        <div class="rounded-2xl border border-secondary/15 bg-surface px-4 py-2 shadow-[0_18px_36px_-28px_rgba(15,23,42,0.25)]">
            <?php
            echo crm_config_ui_tooltip(
                $modulos_show_lifecycle ? 'Arquitectura operativa' : 'Control por grupos',
                $modulos_show_lifecycle
                    ? 'El catálogo administra extensiones instalables, sus migraciones, exposición pública y despliegue operacional sin tocar el núcleo.'
                    : 'La matriz de permisos gobierna accesos y acciones por grupo sin duplicar configuración en cada módulo.'
            );
            ?>
        </div>
    </div>
    </div>
    <?php endif; ?>

    <?php if ($modulos_show_lifecycle && $modulos_show_public_routes): ?>
    <div class="admin-soft-panel mb-6 inline-flex items-center gap-2 rounded-2xl p-1.5">
        <button
            type="button"
            hx-get="<?php echo s($build_modules_query(['modules_section' => 'catalogo', 'page' => 1])); ?>"
            hx-target="<?php echo s($modulos_hx_target); ?>"
            hx-swap="innerHTML"
            <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'catalogo', 'page' => 1, 'public_page' => 1])); ?>"<?php endif; ?>
            <?php echo ui_selected_attribute($requested_section === 'catalogo', 'current'); ?>
            class="<?php echo ui_selectable_classes('segment'); ?> px-3.5 py-2.5 rounded-xl label-mono text-[10px] transition-all"
        >
            Instalar módulos
        </button>
        <?php if ($can_view_labs_workspace): ?>
        <button
            type="button"
            hx-get="<?php echo s($build_modules_query(['modules_section' => 'laboratorio', 'page' => 1, 'public_page' => 1])); ?>"
            hx-target="<?php echo s($modulos_hx_target); ?>"
            hx-swap="innerHTML"
            <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'laboratorio', 'page' => 1, 'public_page' => 1])); ?>"<?php endif; ?>
            <?php echo ui_selected_attribute($requested_section === 'laboratorio', 'current'); ?>
            class="<?php echo ui_selectable_classes('segment'); ?> px-3.5 py-2.5 rounded-xl label-mono text-[10px] transition-all"
        >
            Laboratorio
        </button>
        <?php endif; ?>
        <button
            type="button"
            hx-get="<?php echo s($build_public_query(['modules_section' => 'rutas', 'public_page' => 1])); ?>"
            hx-target="<?php echo s($modulos_hx_target); ?>"
            hx-swap="innerHTML"
            <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'rutas', 'public_page' => 1, 'page' => 1])); ?>"<?php endif; ?>
            <?php echo ui_selected_attribute($requested_section === 'rutas', 'current'); ?>
            class="<?php echo ui_selectable_classes('segment'); ?> px-3.5 py-2.5 rounded-xl label-mono text-[10px] transition-all"
        >
            Rutas públicas y embebidos
        </button>
    </div>
    <?php endif; ?>

    <?php if ($can_view_labs_workspace && $requested_section === 'laboratorio'): ?>
    <div class="mb-6 rounded-[1.5rem] border border-tertiary/15 bg-white/90 px-5 py-4 shadow-[0_18px_45px_-34px_rgba(15,23,42,0.22)]">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="label-mono text-secondary">Laboratorio core</p>
                    <span class="<?php echo ui_badge_classes('emerald', 'soft', 'md'); ?>">No activable</span>
                    <?php echo crm_config_ui_tooltip('Laboratorio del tenant', 'Capacidad nativa del core para abrir Labs, invitar colaboradores externos y publicar hacia modules_custom sin exponer el núcleo del CRM.'); ?>
                </div>
                <h3 class="mt-2 text-xl font-display font-bold text-primary uppercase">Workspace del tenant</h3>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if ($can_open_labs): ?>
                    <a href="<?php echo s($labs_sso_url); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex <?php echo !$labs_connection_ready ? 'opacity-70' : ''; ?>">
                        Abrir laboratorio
                    </a>
                <?php endif; ?>
                <?php if ($can_invite_labs): ?>
                    <button
                        type="button"
                        data-labs-invite-open
                        <?php echo !$labs_connection_ready ? 'disabled aria-disabled="true"' : ''; ?>
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex <?php echo !$labs_connection_ready ? 'opacity-60 cursor-not-allowed' : ''; ?>"
                        title="<?php echo !$labs_connection_ready ? 'Disponible cuando el tenant tenga CRM y Labs conectados.' : 'Gestionar accesos externos'; ?>"
                    >
                        Gestionar accesos externos
                    </button>
                <?php endif; ?>
                <?php if ($labs_public_sandbox_enabled && $labs_public_entry_url !== ''): ?>
                    <a href="<?php echo s($labs_public_entry_url); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                        Abrir sandbox público
                    </a>
                <?php endif; ?>
                <?php if ($can_publish_labs): ?>
                    <button
                        type="button"
                        data-labs-promotion-open
                        <?php echo !$labs_connection_ready ? 'disabled aria-disabled="true"' : ''; ?>
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex <?php echo !$labs_connection_ready ? 'opacity-60 cursor-not-allowed' : ''; ?>"
                        title="<?php echo !$labs_connection_ready ? 'Disponible cuando el tenant tenga CRM y Labs conectados.' : 'Generar enlace de promoción'; ?>"
                    >
                        Generar enlace de promoción
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <div class="mt-5 rounded-2xl border <?php echo !empty($labs_diagnostics['configured']) ? 'border-emerald-500/20 bg-emerald-500/5' : 'border-amber-500/20 bg-amber-500/5'; ?> px-4 py-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="label-mono text-secondary">Estado del tenant</p>
                        <?php echo crm_config_ui_tooltip('Estado de conexión', 'Muestra si el tenant tiene SSO, URL pública de Labs y variables mínimas de puente CRM -> Labs correctamente resueltas.'); ?>
                    </div>
                    <h4 class="mt-2 text-lg font-display font-bold text-primary uppercase">
                        <?php echo !empty($labs_diagnostics['configured']) ? 'Labs configurado' : 'Labs pendiente de configurar'; ?>
                    </h4>
                    <div class="mt-3 flex flex-wrap gap-2 text-[11px] text-secondary">
                        <span>Tenant: <?php echo s((string) ($labs_diagnostics['tenant_slug'] ?: 'sin_slug')); ?></span>
                        <span>Dominio CRM: <?php echo s((string) ($labs_diagnostics['tenant_domain'] ?: 'sin_dominio')); ?></span>
                        <span>URL CRM: <?php echo s((string) ($labs_diagnostics['tenant_app_url'] ?: 'sin_app_url')); ?></span>
                        <span>URL Labs: <?php echo s((string) ($labs_diagnostics['public_base_url'] ?: 'sin_labs_url')); ?></span>
                        <?php if ($labs_public_sandbox_enabled): ?>
                        <span>Entrada sandbox: <?php echo s((string) ($labs_public_entry_url !== '' ? $labs_public_entry_url : 'sin_sandbox_url')); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes(!empty($labs_diagnostics['configured']) ? 'success' : 'warning'); ?>">
                    <?php echo !empty($labs_diagnostics['configured']) ? 'SSO listo' : 'Faltan variables'; ?>
                </span>
            </div>
            <?php if (empty($labs_diagnostics['configured'])): ?>
                <div class="mt-3 rounded-2xl border border-amber-500/15 bg-white px-4 py-3">
                    <p class="label-mono text-[10px] text-amber-700">Conexión del tenant pendiente</p>
                    <p class="mt-2 text-xs text-secondary">
                        Este CRM todavía no tiene completo el puente con Labs. El usuario no necesita ver variables técnicas: basta con terminar la conexión entre la URL pública del CRM, la URL pública del laboratorio y la firma segura del tenant.
                    </p>
                    <?php if (!empty($labs_missing_descriptions)): ?>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <?php foreach ($labs_missing_descriptions as $labsMissingDescription): ?>
                            <span class="<?php echo ui_badge_classes('amber', 'soft', 'md'); ?>"><?php echo s($labsMissingDescription); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="mt-4 rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="label-mono text-secondary">Modelo de acceso</p>
                        <?php echo crm_config_ui_tooltip('Rutas válidas', $labs_public_sandbox_enabled
                            ? '1) usuario interno por SSO, 2) colaborador externo por invitación temporal y 3) sandbox independiente para desarrolladores sin CRM o sin tenant activo.'
                            : '1) usuario interno por SSO y 2) colaborador externo por invitación temporal. El sandbox público está desactivado en este runtime.'
                        ); ?>
                    </div>
                    <h4 class="mt-2 text-lg font-display font-bold text-primary uppercase">Quién entra y desde dónde</h4>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes($can_open_labs ? 'success' : 'neutral'); ?>">
                        <?php echo $can_open_labs ? 'Abrir Labs: sí' : 'Abrir Labs: no'; ?>
                    </span>
                    <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes($can_invite_labs ? 'success' : 'neutral'); ?>">
                        <?php echo $can_invite_labs ? 'Invitar externos: sí' : 'Invitar externos: no'; ?>
                    </span>
                    <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes($can_publish_labs ? 'success' : 'neutral'); ?>">
                        <?php echo $can_publish_labs ? 'Publicar módulos: sí' : 'Publicar módulos: no'; ?>
                    </span>
                </div>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full text-left">
                    <thead>
                        <tr class="label-mono text-[10px] uppercase tracking-[0.22em] text-secondary">
                            <th class="px-3 py-2">Escenario</th>
                            <th class="px-3 py-2">Entrada</th>
                            <th class="px-3 py-2">Qué ve</th>
                            <th class="px-3 py-2">Permisos mínimos</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm text-primary">
                        <tr class="border-t border-secondary/10">
                            <td class="px-3 py-3 align-top">
                                <p class="font-semibold">Interno del tenant</p>
                                <p class="mt-1 text-xs text-secondary">Empleado o partner con usuario CRM.</p>
                            </td>
                            <td class="px-3 py-3 align-top text-secondary">`labs_sso.php` desde CRM</td>
                            <td class="px-3 py-3 align-top text-secondary">Workspace del tenant en Labs, nunca el core.</td>
                            <td class="px-3 py-3 align-top text-secondary">`configuracion_modulos.abrir_laboratorio`</td>
                        </tr>
                        <tr class="border-t border-secondary/10">
                            <td class="px-3 py-3 align-top">
                                <p class="font-semibold">Externo sin CRM</p>
                                <p class="mt-1 text-xs text-secondary">Freelance o agencia sin acceso al panel.</p>
                            </td>
                            <td class="px-3 py-3 align-top text-secondary">`labs_invite.php?token=...`</td>
                            <td class="px-3 py-3 align-top text-secondary">Sesión limitada al tenant invitante, sin sesión CRM.</td>
                            <td class="px-3 py-3 align-top text-secondary">Solo que alguien interno tenga `configuracion_modulos.invitar_laboratorio`</td>
                        </tr>
                        <tr class="border-t border-secondary/10">
                            <td class="px-3 py-3 align-top">
                                <p class="font-semibold">Sandbox independiente</p>
                                <p class="mt-1 text-xs text-secondary">Dev sin tenant propio, incubando módulos.</p>
                            </td>
                            <td class="px-3 py-3 align-top text-secondary">Labs standalone</td>
                            <td class="px-3 py-3 align-top text-secondary">Workspace aislado, exportable a un cliente después.</td>
                            <td class="px-3 py-3 align-top text-secondary">Sin CRM. Acceso directo por Google/GitHub en Labs.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-5 grid gap-4 xl:grid-cols-3">
            <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                <p class="label-mono text-secondary mb-1">Ruta A</p>
                <h4 class="text-lg font-display font-bold text-primary uppercase">Equipo interno</h4>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.abrir_laboratorio</span>
                    <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.invitar_laboratorio</span>
                    <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.publicar_laboratorio</span>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <?php if ($modulos_in_config_shell): ?>
                        <button
                            type="button"
                            hx-get="<?php echo s($labs_groups_router_url); ?>"
                            hx-target="#config-seccion"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($labs_groups_admin_url); ?>"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                        >
                            Abrir grupos
                        </button>
                        <button
                            type="button"
                            hx-get="<?php echo s($labs_users_router_url); ?>"
                            hx-target="#config-seccion"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($labs_users_admin_url); ?>"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                        >
                            Abrir usuarios
                        </button>
                    <?php else: ?>
                        <a href="<?php echo s($labs_groups_admin_url); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                            Abrir grupos
                        </a>
                        <a href="<?php echo s($labs_users_admin_url); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                            Abrir usuarios
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                <p class="label-mono text-secondary mb-1">Ruta B</p>
                <h4 class="text-lg font-display font-bold text-primary uppercase">Colaborador externo</h4>
                <div class="mt-3 space-y-2 text-[11px] text-secondary">
                    <p>El enlace entra por el CRM, consume el token, crea sesión limitada en Labs y nunca concede acceso al core.</p>
                    <p>Si el enlace se pierde, revoca la invitación y emite una nueva. El token completo se muestra solo al generarlo.</p>
                </div>
                <div class="mt-4 rounded-2xl border border-secondary/10 bg-white px-3 py-3">
                    <p class="label-mono text-[10px] text-secondary mb-2">Casos donde conviene</p>
                    <div class="space-y-2 text-xs text-secondary">
                        <p>Cliente que no quiere abrir el CRM completo al desarrollador.</p>
                        <p>Desarrollador que aún no tiene usuario del tenant.</p>
                        <p>Colaborador puntual para revisar o publicar un único módulo.</p>
                    </div>
                </div>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                <p class="label-mono text-secondary mb-1">Workspace</p>
                <h4 class="text-lg font-display font-bold text-primary uppercase">Aislamiento real</h4>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="<?php echo ui_badge_classes('emerald', 'soft', 'md'); ?>">workspace:read</span>
                    <span class="<?php echo ui_badge_classes('emerald', 'soft', 'md'); ?>">workspace:write</span>
                    <span class="<?php echo ui_badge_classes('emerald', 'soft', 'md'); ?>">modules:export</span>
                    <span class="<?php echo ui_badge_classes('emerald', 'soft', 'md'); ?>">modules:publish</span>
                </div>
                <?php if ($can_publish_labs): ?>
                <div class="mt-4 rounded-2xl border border-secondary/10 bg-white px-3 py-3">
                    <p class="label-mono text-[10px] text-secondary mb-2">Promoción sandbox → tenant</p>
                    <div class="space-y-2 text-xs text-secondary">
                        <p>El sandbox no toca tenants reales por defecto. La promoción debe hacerse con un enlace firmado y temporal emitido por este tenant.</p>
                        <p>Ese enlace se pega en Labs para mover el módulo a <span class="font-semibold text-primary">modules_custom</span> sin abrir el backoffice completo.</p>
                    </div>
                    <button
                        type="button"
                        data-labs-promotion-open
                        <?php echo $labs_connection_ready ? '' : 'disabled aria-disabled="true"'; ?>
                        title="<?php echo $labs_connection_ready ? 'Preparar publicación segura del módulo' : 'Completa la conexión con Labs para preparar publicaciones'; ?>"
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex mt-3 <?php echo $labs_connection_ready ? '' : 'opacity-50 cursor-not-allowed'; ?>"
                    >
                        Preparar publicación segura
                    </button>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="mt-4 rounded-2xl border border-secondary/10 bg-white px-4 py-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="label-mono text-secondary">Decisión operativa</p>
                        <?php echo crm_config_ui_tooltip('Qué ruta usar', 'Interno del tenant si ya pertenece al CRM, invitación temporal si el cliente no quiere abrir el panel y sandbox cuando el desarrollador aún no tiene cliente o tenant activo.'); ?>
                    </div>
                    <h4 class="mt-2 text-lg font-display font-bold text-primary uppercase">Qué ruta usar en cada caso</h4>
                </div>
                <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                    Tenant mode + sandbox mode
                </span>
            </div>
            <div class="mt-4 grid gap-3 xl:grid-cols-3">
                <div class="rounded-2xl border border-emerald-500/15 bg-emerald-500/5 px-4 py-4">
                    <p class="label-mono text-[10px] text-emerald-700 mb-2">Usa Ruta A</p>
                    <div class="space-y-2 text-sm text-secondary">
                        <p>Cuando el desarrollador ya pertenece al tenant o el cliente sí acepta crearle usuario interno.</p>
                        <p>La ventaja es que toda la auditoría queda ligada a un usuario real del CRM.</p>
                    </div>
                </div>
                <div class="rounded-2xl border border-amber-500/15 bg-amber-500/5 px-4 py-4">
                    <p class="label-mono text-[10px] text-amber-700 mb-2">Usa Ruta B</p>
                    <div class="space-y-2 text-sm text-secondary">
                        <p>Cuando el cliente no quiere abrir el CRM completo o el colaborador solo debe entrar a desarrollar/publicar un módulo concreto.</p>
                        <p>La sesión nace ya limitada al tenant y se puede revocar sin tocar usuarios del CRM.</p>
                    </div>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                    <p class="label-mono text-[10px] text-secondary mb-2">Usa Ruta C</p>
                    <div class="space-y-2 text-sm text-secondary">
                        <p>Cuando el desarrollador aún no tiene cliente, quiere prototipar por su cuenta o preparar un módulo antes de que un tenant lo adopte.</p>
                        <p>Ese modo no toca tenants reales hasta una promoción o importación explícita posterior.</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="mt-4 rounded-2xl border border-dashed border-secondary/15 bg-[color:color-mix(in_srgb,var(--color-surface)_92%,var(--color-secondary)_8%)] px-4 py-4">
            <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <p class="label-mono text-secondary mb-1">Ruta C</p>
                    <h4 class="text-lg font-display font-bold text-primary uppercase">Sandbox independiente</h4>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('success'); ?>">
                        Operativo en Labs
                    </span>
                    <?php if ($labs_public_entry_url !== ''): ?>
                        <a href="<?php echo s($labs_public_entry_url); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                            Abrir entrada pública
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="mt-4 rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between mb-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="label-mono text-secondary">Permisos recomendados</p>
                        <?php echo crm_config_ui_tooltip('Roles mínimos', 'Permisos sugeridos para abrir Labs, invitar colaboradores o publicar módulos sin entregar administración global del CRM.'); ?>
                    </div>
                    <h4 class="mt-2 text-lg font-display font-bold text-primary uppercase">Roles mínimos para operar Labs</h4>
                </div>
                <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                    Sin admin global
                </span>
            </div>
            <div class="grid gap-3 xl:grid-cols-3">
                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                    <p class="label-mono text-secondary mb-1">Rol 1</p>
                    <h5 class="text-base font-display font-bold text-primary uppercase">Editor de módulos</h5>
                    <p class="mt-2 text-sm text-secondary">
                        Usuario interno que solo debe abrir Labs y trabajar sobre módulos del tenant.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.ver</span>
                        <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.abrir_laboratorio</span>
                    </div>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                    <p class="label-mono text-secondary mb-1">Rol 2</p>
                    <h5 class="text-base font-display font-bold text-primary uppercase">Coordinador externo</h5>
                    <p class="mt-2 text-sm text-secondary">
                        Responsable que debe invitar o revocar accesos delegados sin abrir el CRM completo a terceros.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.ver</span>
                        <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.abrir_laboratorio</span>
                        <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.invitar_laboratorio</span>
                    </div>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                    <p class="label-mono text-secondary mb-1">Rol 3</p>
                    <h5 class="text-base font-display font-bold text-primary uppercase">Publicador técnico</h5>
                    <p class="mt-2 text-sm text-secondary">
                        Perfil que además puede promover módulos desde Labs hacia <span class="font-semibold text-primary">modules_custom</span> del tenant.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.ver</span>
                        <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.abrir_laboratorio</span>
                        <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">configuracion_modulos.publicar_laboratorio</span>
                    </div>
                </div>
            </div>
        </div>
        <?php if ($can_invite_labs): ?>
        <div class="mt-4 rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="label-mono text-secondary">Operativa externa</p>
                        <?php echo crm_config_ui_tooltip('Gestor de invitaciones', 'Crea, regenera y revoca accesos delegados a Labs para colaboradores externos sin darles entrada al CRM.'); ?>
                    </div>
                    <h4 class="mt-2 text-lg font-display font-bold text-primary uppercase">Invitaciones y accesos delegados</h4>
                </div>
                <button
                    type="button"
                    data-labs-invite-open
                    class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                >
                    Abrir gestor de invitaciones
                </button>
            </div>
        </div>
        <?php endif; ?>
        <div class="mt-4 rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between mb-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="label-mono text-secondary">Actividad Labs</p>
                        <?php echo crm_config_ui_tooltip('Trazabilidad reciente', 'Audita aperturas SSO, invitaciones creadas, consumidas y revocadas dentro del core del tenant.'); ?>
                    </div>
                    <h4 class="mt-2 text-lg font-display font-bold text-primary uppercase">Trazabilidad reciente</h4>
                </div>
                <?php if ($can_view_labs_audit): ?>
                    <?php if ($modulos_in_config_shell): ?>
                        <button
                            type="button"
                            hx-get="<?php echo s($labs_audit_router_url); ?>"
                            hx-target="#config-seccion"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($labs_audit_admin_url); ?>"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                        >
                            Abrir auditoría Labs
                        </button>
                    <?php else: ?>
                        <a href="<?php echo s($labs_audit_admin_url); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                            Abrir auditoría Labs
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4 mb-4">
                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary">SSO abierto 30d</p>
                    <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo (int) ($labs_activity_stats['opened'] ?? 0); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary">Invitaciones creadas</p>
                    <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo (int) ($labs_activity_stats['created'] ?? 0); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary">Invitaciones consumidas</p>
                    <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo (int) ($labs_activity_stats['consumed'] ?? 0); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary">Invitaciones revocadas</p>
                    <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo (int) ($labs_activity_stats['revoked'] ?? 0); ?></p>
                </div>
            </div>
            <?php if ($labs_activity_error !== ''): ?>
                <div class="rounded-2xl border border-amber-500/15 bg-amber-500/5 px-4 py-3">
                    <p class="label-mono text-[10px] text-amber-700"><?php echo s($labs_activity_error); ?></p>
                </div>
            <?php elseif (empty($labs_recent_activity)): ?>
                <div class="rounded-2xl border border-dashed border-secondary/15 bg-white/70 px-4 py-4">
                    <p class="label-mono text-[10px] text-secondary">Todavía no hay actividad Labs registrada en este tenant.</p>
                </div>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($labs_recent_activity as $labsActivityRow): ?>
                        <?php
                        $labsEventName = trim((string) ($labsActivityRow['event_name'] ?? ''));
                        $labsActorType = trim((string) ($labsActivityRow['actor_type'] ?? ''));
                        $labsActorLabel = trim((string) ($labsActivityRow['actor_label'] ?? ''));
                        $labsMeta = json_decode((string) ($labsActivityRow['metadata'] ?? '{}'), true);
                        if (!is_array($labsMeta)) {
                            $labsMeta = [];
                        }
                        $labsEventLabel = match ($labsEventName) {
                            'labs.sso.open' => 'Apertura SSO',
                            'labs.invitation.created' => 'Invitación creada',
                            'labs.invitation.consumed' => 'Invitación consumida',
                            'labs.invitation.revoked' => 'Invitación revocada',
                            default => $labsEventName !== '' ? $labsEventName : 'Evento Labs',
                        };
                        $labsEventTone = match ($labsEventName) {
                            'labs.sso.open' => ui_badge_classes('info', 'soft', 'md'),
                            'labs.invitation.created' => ui_badge_classes('success', 'soft', 'md'),
                            'labs.invitation.consumed' => ui_badge_classes('neutral', 'soft', 'md'),
                            'labs.invitation.revoked' => ui_badge_classes('warning', 'soft', 'md'),
                            default => ui_badge_classes('neutral', 'soft', 'md'),
                        };
                        $labsMetaSummary = [];
                        if (!empty($labsMeta['tenant_slug'])) {
                            $labsMetaSummary[] = 'Tenant: ' . (string) $labsMeta['tenant_slug'];
                        }
                        if (!empty($labsMeta['invited_email'])) {
                            $labsMetaSummary[] = 'Invitado: ' . (string) $labsMeta['invited_email'];
                        }
                        if (!empty($labsMeta['consumed_by_ip'])) {
                            $labsMetaSummary[] = 'IP: ' . (string) $labsMeta['consumed_by_ip'];
                        }
                        if (!empty($labsMeta['next'])) {
                            $labsMetaSummary[] = 'Next: ' . (string) $labsMeta['next'];
                        }
                        ?>
                        <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-primary truncate"><?php echo s($labsEventLabel); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1">
                                        <?php echo s($labsActorType . ($labsActorLabel !== '' ? ' · ' . $labsActorLabel : '')); ?>
                                    </p>
                                </div>
                                <span class="<?php echo s($labsEventTone); ?>">
                                    <?php echo s($labsEventLabel); ?>
                                </span>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-2 text-[11px] text-secondary">
                                <span><?php echo s((string) ($labsActivityRow['created_at'] ?? '')); ?></span>
                                <?php foreach ($labsMetaSummary as $labsMetaItem): ?>
                                    <span><?php echo s($labsMetaItem); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($can_invite_labs): ?>
    <div id="labs-invite-modal" class="<?php echo $labs_invite_modal_open ? '' : 'hidden '; ?>fixed inset-0 z-[80]">
        <div id="labs-invite-modal-backdrop" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
        <div class="relative h-full w-full flex items-end md:items-center justify-center p-0 md:p-4 overflow-y-auto">
            <div class="w-full max-w-none md:max-w-6xl h-[100dvh] md:h-auto md:max-h-[92vh] bg-surface border border-secondary/20 rounded-none md:rounded-xl shadow-xl my-0 md:my-8 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-secondary/10 flex items-center justify-between gap-3">
                    <div>
                        <p class="label-mono text-secondary mb-1">Operativa externa</p>
                        <h3 class="text-lg font-display font-bold tracking-tight text-primary uppercase">Gestor de invitaciones Labs</h3>
                        <p class="mt-0.5 text-[11px] text-secondary">Acceso delegado sin abrir el CRM al colaborador.</p>
                    </div>
                    <button type="button" id="labs-invite-modal-close" aria-label="Cerrar" class="<?php echo ui_button_classes('secondary', 'md', true); ?>">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                <div class="p-4 md:p-5 grid grid-cols-1 xl:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)] gap-4 h-[calc(100dvh-69px)] md:h-auto md:max-h-[calc(92vh-69px)] overflow-y-auto">
                    <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                        <div class="flex items-center justify-between gap-3 mb-3">
                            <div>
                                <p class="label-mono text-secondary mb-1">Invitación externa</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Acceso one-shot a Labs</h4>
                            </div>
                            <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                Sin acceso al CRM
                            </span>
                        </div>
                        <form
                            hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=create_labs_invite"
                            hx-target="<?php echo s($modulos_hx_target); ?>"
                            hx-swap="innerHTML"
                            class="grid gap-3 md:grid-cols-2"
                        >
                            <?php echo $render_section_state_inputs(); ?>
                            <label class="flex flex-col gap-2 md:col-span-1">
                                <span class="label-mono text-[10px] text-secondary">Nombre visible</span>
                                <input type="text" name="invited_name" class="<?php echo ui_field_classes('text'); ?>" placeholder="Colaborador externo">
                            </label>
                            <label class="flex flex-col gap-2 md:col-span-1">
                                <span class="label-mono text-[10px] text-secondary">Email informativo</span>
                                <input type="email" name="invited_email" class="<?php echo ui_field_classes('text'); ?>" placeholder="dev@cliente.com">
                            </label>
                            <label class="flex flex-col gap-2">
                                <span class="label-mono text-[10px] text-secondary">Perfil de acceso</span>
                                <select name="scope_preset" data-core-select data-core-select-engine="native" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="editor">Editor del workspace</option>
                                    <option value="publisher">Editor + exportación/publicación</option>
                                    <option value="readonly">Solo lectura</option>
                                </select>
                            </label>
                            <label class="flex flex-col gap-2">
                                <span class="label-mono text-[10px] text-secondary">Caducidad</span>
                                <select name="ttl_hours" data-core-select data-core-select-engine="native" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="24">24 horas</option>
                                    <option value="72" selected>72 horas</option>
                                    <option value="168">7 días</option>
                                    <option value="720">30 días</option>
                                </select>
                            </label>
                            <label class="flex flex-col gap-2">
                                <span class="label-mono text-[10px] text-secondary">Límite de usos</span>
                                <select name="max_uses" data-core-select data-core-select-engine="native" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="1" selected>1 uso</option>
                                    <option value="3">3 usos</option>
                                    <option value="5">5 usos</option>
                                    <option value="10">10 usos</option>
                                </select>
                            </label>
                            <label class="flex flex-col gap-2">
                                <span class="label-mono text-[10px] text-secondary">Pantalla inicial</span>
                                <select name="next" data-core-select data-core-select-engine="native" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="/dashboard" selected>Dashboard</option>
                                </select>
                            </label>
                            <input type="hidden" name="role_name" value="developer">
                            <div class="md:col-span-2 rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                <p class="label-mono text-[10px] text-secondary mb-2">Buenas prácticas de invitación</p>
                                <div class="grid gap-2 md:grid-cols-3 text-xs text-secondary">
                                    <p>Usa `1 uso` y `24/72h` para trabajo puntual.</p>
                                    <p>Usa `publisher` solo si esa persona debe exportar o publicar al tenant.</p>
                                    <p>Si el cliente no quiere dar acceso al CRM, esta es la vía correcta.</p>
                                </div>
                            </div>
                            <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-3 pt-1">
                                <p class="text-xs text-secondary max-w-2xl">
                                    El enlace autentica directamente en Labs con sesión limitada al tenant. No concede acceso al CRM ni al core.
                                </p>
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                                    Generar invitación
                                </button>
                            </div>
                        </form>
                        <?php if ($labsInviteResult): ?>
                        <?php
                        $labsInviteCopyMessage = trim(implode("\n", array_filter([
                            'Acceso al laboratorio de módulos del tenant',
                            !empty($labsInviteResult['invited_name']) ? ('Invitado: ' . (string) $labsInviteResult['invited_name']) : '',
                            !empty($labsInviteResult['invited_email']) ? ('Email: ' . (string) $labsInviteResult['invited_email']) : '',
                            'Enlace: ' . (string) ($labsInviteResult['url'] ?? ''),
                            !empty($labsInviteResult['expires_at']) ? ('Caduca: ' . (string) $labsInviteResult['expires_at']) : '',
                            'Usos permitidos: ' . (int) ($labsInviteResult['max_uses'] ?? 1),
                            !empty($labsInviteResult['scopes']) ? ('Scopes: ' . implode(', ', (array) ($labsInviteResult['scopes'] ?? []))) : '',
                            'Este enlace abre Labs directamente y no da acceso al CRM.',
                        ])));
                        ?>
                        <div class="mt-4 rounded-2xl border border-emerald-500/20 bg-emerald-500/5 px-4 py-4">
                            <div class="flex flex-col gap-2">
                                <p class="label-mono text-[10px] text-emerald-700">Enlace listo</p>
                                <div class="rounded-2xl border border-emerald-500/15 bg-white px-3 py-3 text-sm text-primary break-all"><?php echo s((string) ($labsInviteResult['url'] ?? '')); ?></div>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        data-labs-copy-link="<?php echo s((string) ($labsInviteResult['url'] ?? '')); ?>"
                                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                                    >
                                        Copiar enlace
                                    </button>
                                    <button
                                        type="button"
                                        data-labs-copy-text="<?php echo s($labsInviteCopyMessage); ?>"
                                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                                    >
                                        Copiar mensaje
                                    </button>
                                    <a
                                        href="<?php echo s((string) ($labsInviteResult['url'] ?? '')); ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                                    >
                                        Abrir enlace
                                    </a>
                                </div>
                                <div class="flex flex-wrap gap-2 text-[11px] text-secondary">
                                    <span>Caduca: <?php echo s((string) ($labsInviteResult['expires_at'] ?? '')); ?></span>
                                    <span>Usos: <?php echo (int) ($labsInviteResult['max_uses'] ?? 1); ?></span>
                                    <span>Scopes: <?php echo s(implode(', ', (array) ($labsInviteResult['scopes'] ?? []))); ?></span>
                                </div>
                                <div class="mt-2 rounded-2xl border border-emerald-500/10 bg-white px-3 py-3">
                                    <p class="label-mono text-[10px] text-secondary mb-2">Mensaje listo para reenviar</p>
                                    <textarea readonly class="min-h-[108px] <?php echo ui_field_classes('textarea'); ?>"><?php echo s($labsInviteCopyMessage); ?></textarea>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                        <div class="flex items-center justify-between gap-3 mb-3">
                            <div>
                                <p class="label-mono text-secondary mb-1">Histórico</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Invitaciones recientes</h4>
                            </div>
                            <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                Tenant actual
                            </span>
                        </div>
                        <div class="space-y-3">
                            <?php if (empty($labs_recent_invites)): ?>
                                <div class="rounded-2xl border border-dashed border-secondary/15 bg-white/70 px-4 py-4">
                                    <p class="label-mono text-[10px] text-secondary">Sin invitaciones registradas todavía.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($labs_recent_invites as $recentInvite): ?>
                                    <?php
                                    $recentInviteStatus = 'Activa';
                                    if ((string) ($recentInvite['revoked_at'] ?? '') !== '') {
                                        $recentInviteStatus = 'Revocada';
                                    } elseif ((int) ($recentInvite['uses_count'] ?? 0) >= (int) ($recentInvite['max_uses'] ?? 1)) {
                                        $recentInviteStatus = 'Consumida';
                                    } elseif (trim((string) ($recentInvite['expires_at'] ?? '')) !== '' && strtotime((string) $recentInvite['expires_at']) !== false && strtotime((string) $recentInvite['expires_at']) < time()) {
                                        $recentInviteStatus = 'Caducada';
                                    }
                                    ?>
                                    <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold text-primary truncate">
                                                    <?php echo s((string) ($recentInvite['invited_name'] ?: ($recentInvite['invited_email'] ?: 'Colaborador externo'))); ?>
                                                </p>
                                                <p class="label-mono text-[10px] text-secondary mt-1">
                                                    <?php echo s((string) ($recentInvite['invited_email'] ?? 'Sin email asociado')); ?>
                                                </p>
                                            </div>
                                            <span class="inline-flex items-center rounded-xl px-2.5 py-1.5 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                                <?php echo s($recentInviteStatus); ?>
                                            </span>
                                        </div>
                                        <div class="mt-3 flex flex-wrap gap-2 text-[11px] text-secondary">
                                            <span>Usos: <?php echo (int) ($recentInvite['uses_count'] ?? 0); ?>/<?php echo (int) ($recentInvite['max_uses'] ?? 1); ?></span>
                                            <span>Caduca: <?php echo s((string) ($recentInvite['expires_at'] ?? '')); ?></span>
                                        </div>
                                        <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
                                            <form
                                                hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=reissue_labs_invite"
                                                hx-target="<?php echo s($modulos_hx_target); ?>"
                                                hx-swap="<?php echo $modulos_fast_permission_toggle ? 'none' : 'innerHTML'; ?>"
                                                hx-indicator="#hx-global-loading"
                                                <?php if ($modulos_fast_permission_toggle): ?>data-config-spa-action="1" data-permission-toggle-fast="1"<?php endif; ?>
                                                class="inline-flex"
                                            >
                                                <?php echo $render_section_state_inputs(); ?>
                                                <input type="hidden" name="invite_id" value="<?php echo (int) ($recentInvite['id'] ?? 0); ?>">
                                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                                                    Regenerar enlace
                                                </button>
                                            </form>
                                            <?php if ($recentInviteStatus === 'Activa'): ?>
                                            <form
                                                hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=revoke_labs_invite"
                                                hx-target="<?php echo s($modulos_hx_target); ?>"
                                                hx-swap="innerHTML"
                                                class="inline-flex"
                                            >
                                                <?php echo $render_section_state_inputs(); ?>
                                                <input type="hidden" name="invite_id" value="<?php echo (int) ($recentInvite['id'] ?? 0); ?>">
                                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                                                    Revocar acceso
                                                </button>
                                            </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($can_publish_labs): ?>
    <div id="labs-promotion-modal" class="<?php echo $labs_promotion_modal_open ? '' : 'hidden '; ?>fixed inset-0 z-[80]">
        <div id="labs-promotion-modal-backdrop" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
        <div class="relative h-full w-full flex items-end md:items-center justify-center p-0 md:p-4 overflow-y-auto">
            <div class="w-full max-w-none md:max-w-4xl h-[100dvh] md:h-auto md:max-h-[92vh] bg-surface border border-secondary/20 rounded-none md:rounded-xl shadow-xl my-0 md:my-8 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-secondary/10 flex items-center justify-between gap-3">
                    <div>
                        <p class="label-mono text-secondary mb-1">Promoción controlada</p>
                        <h3 class="text-lg font-display font-bold tracking-tight text-primary uppercase">Enlace sandbox → tenant</h3>
                        <p class="mt-0.5 text-[11px] text-secondary">Genera un enlace firmado para pegarlo en Labs y publicar un módulo al tenant.</p>
                    </div>
                    <button type="button" id="labs-promotion-modal-close" aria-label="Cerrar" class="<?php echo ui_button_classes('secondary', 'md', true); ?>">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                <div class="p-4 md:p-5 grid grid-cols-1 xl:grid-cols-[minmax(0,0.95fr)_minmax(0,1.05fr)] gap-4 h-[calc(100dvh-69px)] md:h-auto md:max-h-[calc(92vh-69px)] overflow-y-auto">
                    <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                        <div class="flex items-center justify-between gap-3 mb-3">
                            <div>
                                <p class="label-mono text-secondary mb-1">Grant temporal</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Publicación firmada</h4>
                            </div>
                            <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                Solo modules_custom
                            </span>
                        </div>
                        <form
                            hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=create_labs_promotion_grant"
                            hx-target="<?php echo s($modulos_hx_target); ?>"
                            hx-swap="innerHTML"
                            class="grid gap-3"
                        >
                            <?php echo $render_section_state_inputs(); ?>
                            <label class="flex flex-col gap-2">
                                <span class="label-mono text-[10px] text-secondary">Caducidad del enlace</span>
                                <select name="ttl_hours" data-core-select data-core-select-engine="native" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="1">1 hora</option>
                                    <option value="6">6 horas</option>
                                    <option value="24" selected>24 horas</option>
                                    <option value="72">72 horas</option>
                                </select>
                            </label>
                            <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                <p class="label-mono text-[10px] text-secondary mb-2">Qué permite este enlace</p>
                                <div class="grid gap-2 text-xs text-secondary">
                                    <p>Autoriza una promoción explícita desde Labs hacia este tenant.</p>
                                    <p>No concede acceso al CRM ni al resto del runtime.</p>
                                    <p>La instalación termina siempre en <span class="font-semibold text-primary">modules_custom</span> y queda auditada. Si el slug ya existe, el ZIP actualizará el módulo con reemplazo limpio y runner interno.</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                                <p class="text-xs text-secondary max-w-2xl">
                                    Usa este enlace cuando quieras adoptar un módulo incubado en sandbox o publicar desde un colaborador sin backoffice.
                                </p>
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                                    Generar enlace
                                </button>
                            </div>
                        </form>
                    </div>
                    <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-4">
                        <div class="flex items-center justify-between gap-3 mb-3">
                            <div>
                                <p class="label-mono text-secondary mb-1">Uso en Labs</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Pegar y promover</h4>
                            </div>
                            <span class="inline-flex items-center rounded-xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                Flujo explícito
                            </span>
                        </div>
                        <div class="space-y-3 text-sm text-secondary">
                            <p>1. Abre el sandbox o el workspace del colaborador en Labs.</p>
                            <p>2. Pulsa el botón de promoción en la cabecera del módulo.</p>
                            <p>3. Pega el enlace firmado generado aquí.</p>
                            <p>4. Labs enviará el ZIP del módulo a este tenant y el CRM lo instalará o actualizará en <span class="font-semibold text-primary">modules_custom</span>.</p>
                        </div>
                        <?php if ($labsPromotionGrant): ?>
                        <?php
                        $labsPromotionCopyMessage = trim(implode("\n", array_filter([
                            'Promoción de módulo hacia tenant CRM',
                            'Tenant destino: ' . (string) ($labsPromotionGrant['tenant_slug'] ?? ''),
                            'Enlace de promoción: ' . (string) ($labsPromotionGrant['url'] ?? ''),
                            !empty($labsPromotionGrant['expires_at']) ? ('Caduca: ' . (string) $labsPromotionGrant['expires_at']) : '',
                            'Pasos:',
                            '1. Abre el módulo en Labs.',
                            '2. Pulsa el botón Promover.',
                            '3. Pega este enlace firmado.',
                            '4. El CRM instalará o actualizará el ZIP en modules_custom y registrará auditoría.',
                        ])));
                        ?>
                        <div class="mt-4 rounded-2xl border border-emerald-500/20 bg-emerald-500/5 px-4 py-4">
                            <div class="flex flex-col gap-2">
                                <p class="label-mono text-[10px] text-emerald-700">Enlace listo para Labs</p>
                                <div class="rounded-2xl border border-emerald-500/15 bg-white px-3 py-3 text-sm text-primary break-all"><?php echo s((string) ($labsPromotionGrant['url'] ?? '')); ?></div>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        data-labs-copy-link="<?php echo s((string) ($labsPromotionGrant['url'] ?? '')); ?>"
                                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                                    >
                                        Copiar enlace
                                    </button>
                                    <button
                                        type="button"
                                        data-labs-copy-text="<?php echo s($labsPromotionCopyMessage); ?>"
                                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                                    >
                                        Copiar briefing
                                    </button>
                                    <a
                                        href="<?php echo s((string) ($labsPromotionGrant['publish_url'] ?? '')); ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex"
                                    >
                                        Ver endpoint
                                    </a>
                                </div>
                                <div class="flex flex-wrap gap-2 text-[11px] text-secondary">
                                    <span>Caduca: <?php echo s((string) ($labsPromotionGrant['expires_at'] ?? '')); ?></span>
                                    <span>Tenant: <?php echo s((string) ($labsPromotionGrant['tenant_slug'] ?? '')); ?></span>
                                </div>
                                <div class="mt-2 rounded-2xl border border-emerald-500/10 bg-white px-3 py-3">
                                    <p class="label-mono text-[10px] text-secondary mb-2">Instrucciones listas para pegar en Labs o compartir</p>
                                    <textarea readonly class="min-h-[132px] <?php echo ui_field_classes('textarea'); ?>"><?php echo s($labsPromotionCopyMessage); ?></textarea>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="mt-4 rounded-2xl border border-dashed border-secondary/15 bg-white/70 px-4 py-4">
                            <p class="label-mono text-[10px] text-secondary">Genera el enlace y pégalo en Labs desde el botón de promoción del módulo.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

<script data-fragment-script="labs-invite-copy">
(function () {
    const root = document.getElementById('main-content');
    if (!(root instanceof HTMLElement) || root.dataset.labsInviteCopyBound === '1') {
        return;
    }
    root.dataset.labsInviteCopyBound = '1';

    root.addEventListener('click', async function (event) {
        const trigger = event.target instanceof Element ? event.target.closest('[data-labs-copy-link]') : null;
        const textTrigger = event.target instanceof Element ? event.target.closest('[data-labs-copy-text]') : null;
        const activeTrigger = trigger instanceof HTMLElement ? trigger : (textTrigger instanceof HTMLElement ? textTrigger : null);
        if (!(activeTrigger instanceof HTMLElement)) return;
        event.preventDefault();
        const value = trigger instanceof HTMLElement
            ? String(trigger.getAttribute('data-labs-copy-link') || '').trim()
            : String(textTrigger?.getAttribute('data-labs-copy-text') || '').trim();
        if (!value) return;
        try {
            await navigator.clipboard.writeText(value);
            const original = activeTrigger.textContent;
            activeTrigger.textContent = 'Copiado';
            window.setTimeout(function () {
                activeTrigger.textContent = original;
            }, 1600);
        } catch (_) {
            window.prompt('Copia manualmente el enlace:', value);
        }
    });
})();
</script>

<script data-fragment-script="labs-promotion-modal">
(function () {
    const root = document.getElementById('main-content');
    if (!(root instanceof HTMLElement)) {
        return;
    }

    const modal = document.getElementById('labs-promotion-modal');
    if (!(modal instanceof HTMLElement)) {
        return;
    }
    if (root.dataset.labsPromotionModalBound === '1') {
        return;
    }
    root.dataset.labsPromotionModalBound = '1';

    const open = () => {
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    };
    const close = () => {
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    };

    root.addEventListener('click', function (event) {
        const openTrigger = event.target instanceof Element ? event.target.closest('[data-labs-promotion-open]') : null;
        if (openTrigger instanceof HTMLElement) {
            if (openTrigger.hasAttribute('disabled') || openTrigger.getAttribute('aria-disabled') === 'true') {
                event.preventDefault();
                return;
            }
            event.preventDefault();
            open();
            return;
        }
        const closeTrigger = event.target instanceof Element ? event.target.closest('#labs-promotion-modal-close') : null;
        if (closeTrigger instanceof HTMLElement) {
            event.preventDefault();
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            close();
        }
    });

    document.body.addEventListener('htmx:beforeSwap', function (event) {
        const target = event && event.target ? event.target : null;
        if (!(target instanceof HTMLElement)) return;
        if (target.id === 'main-content' || target.closest('#main-content')) {
            document.body.classList.remove('overflow-hidden');
        }
    });

    if (!modal.classList.contains('hidden')) {
        document.body.classList.add('overflow-hidden');
    }
})();
</script>

<script data-fragment-script="labs-invite-modal">
(function () {
    const root = document.getElementById('main-content');
    if (!(root instanceof HTMLElement)) {
        return;
    }

    const modal = document.getElementById('labs-invite-modal');
    if (!(modal instanceof HTMLElement)) {
        return;
    }
    if (root.dataset.labsInviteModalBound === '1') {
        return;
    }
    root.dataset.labsInviteModalBound = '1';

    const open = () => {
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    };
    const close = () => {
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    };

    root.addEventListener('click', function (event) {
        const openTrigger = event.target instanceof Element ? event.target.closest('[data-labs-invite-open]') : null;
        if (openTrigger instanceof HTMLElement) {
            if (openTrigger.hasAttribute('disabled') || openTrigger.getAttribute('aria-disabled') === 'true') {
                event.preventDefault();
                return;
            }
            event.preventDefault();
            open();
            return;
        }
        const closeTrigger = event.target instanceof Element ? event.target.closest('#labs-invite-modal-close') : null;
        if (closeTrigger instanceof HTMLElement) {
            event.preventDefault();
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            close();
        }
    });

    document.body.addEventListener('htmx:beforeSwap', function (event) {
        const target = event && event.target ? event.target : null;
        if (!(target instanceof HTMLElement)) return;
        if (target.id === 'main-content' || target.closest('#main-content')) {
            document.body.classList.remove('overflow-hidden');
        }
    });

    if (!modal.classList.contains('hidden')) {
        document.body.classList.add('overflow-hidden');
    }
})();
</script>

    <?php if ($modulos_show_lifecycle && $requested_section === 'catalogo'): ?>
    <div data-modules-catalog="1" class="admin-shell-card rounded-[1.5rem] overflow-hidden">
        <div class="px-4 sm:px-6 py-5 border-b border-secondary/10 bg-[color:color-mix(in_srgb,var(--color-surface)_88%,var(--color-tertiary)_12%)] space-y-4 min-w-0">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <select id="modules-grid-sort" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Orden" class="crm-mobile-fill label-mono <?php echo ui_field_classes('select', 'sm', 'auto'); ?> sm:min-w-[14rem]">
                    <option value="name_asc" <?php echo ($modulesGridView['sort'] ?? 'name_asc') === 'name_asc' ? 'selected' : ''; ?>>Orden: módulo A-Z</option>
                    <option value="status_asc" <?php echo ($modulesGridView['sort'] ?? 'name_asc') === 'status_asc' ? 'selected' : ''; ?>>Orden: estado</option>
                    <option value="version_desc" <?php echo ($modulesGridView['sort'] ?? 'name_asc') === 'version_desc' ? 'selected' : ''; ?>>Orden: versión</option>
                </select>
                <button type="button" id="modules-grid-columns" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex crm-mobile-fill">Columnas</button>
            </div>
            <div id="modules-columns-panel" class="admin-soft-panel hidden rounded-2xl p-4">
                <p class="label-mono text-[10px] text-secondary mb-3">Columnas visibles</p>
                <div class="flex flex-wrap gap-3">
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-2 rounded-xl border border-secondary/10 bg-white/70 px-3 py-2"><input type="checkbox" class="<?php echo ui_field_classes('choice', 'sm'); ?>" data-col-toggle="modulo" <?php echo !empty($modulesGridView['columns']['modulo']) ? 'checked' : ''; ?>> Módulo</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-2 rounded-xl border border-secondary/10 bg-white/70 px-3 py-2"><input type="checkbox" class="<?php echo ui_field_classes('choice', 'sm'); ?>" data-col-toggle="version" <?php echo !empty($modulesGridView['columns']['version']) ? 'checked' : ''; ?>> Versión</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-2 rounded-xl border border-secondary/10 bg-white/70 px-3 py-2"><input type="checkbox" class="<?php echo ui_field_classes('choice', 'sm'); ?>" data-col-toggle="migraciones" <?php echo !empty($modulesGridView['columns']['migraciones']) ? 'checked' : ''; ?>> Migraciones</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-2 rounded-xl border border-secondary/10 bg-white/70 px-3 py-2"><input type="checkbox" class="<?php echo ui_field_classes('choice', 'sm'); ?>" data-col-toggle="estado" <?php echo !empty($modulesGridView['columns']['estado']) ? 'checked' : ''; ?>> Estado</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-2 rounded-xl border border-secondary/10 bg-white/70 px-3 py-2"><input type="checkbox" class="<?php echo ui_field_classes('choice', 'sm'); ?>" data-col-toggle="acciones" <?php echo !empty($modulesGridView['columns']['acciones']) ? 'checked' : ''; ?>> Acciones</label>
                </div>
            </div>
            <form
                hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=migrate_installed"
                hx-target="<?php echo s($modulos_hx_target); ?>"
                hx-swap="innerHTML"
                <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url()); ?>"<?php endif; ?>
                class="admin-soft-panel flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-2xl p-4"
            >
                <div>
                    <p class="label-mono text-[10px] text-secondary">Actualización en caliente</p>
                    <p class="text-xs text-primary">Ejecuta migraciones internas de los módulos externos ya instalados.</p>
                </div>
                <div class="flex crm-mobile-row gap-2 w-full crm-mobile-fill">
                    <?php echo $render_section_state_inputs(); ?>
                    <input type="hidden" name="q" value="<?php echo s($requested_q); ?>">
                    <input type="hidden" name="status" value="<?php echo s($requested_status); ?>">
                    <input type="hidden" name="page" value="<?php echo (int) $requested_page; ?>">
                    <input type="hidden" name="per_page" value="<?php echo (int) $requested_per_page; ?>">
                    <input type="hidden" name="public_q" value="<?php echo s($public_route_q); ?>">
                    <input type="hidden" name="public_page" value="<?php echo (int) $public_route_page; ?>">
                    <input type="hidden" name="public_per_page" value="<?php echo (int) $public_route_per_page; ?>">
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?> inline-flex">
                        Actualizar módulos instalados
                    </button>
                </div>
            </form>

            <?php if ($can_promote_module_zip): ?>
                <form
                    hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=install_zip"
                    hx-target="<?php echo s($modulos_hx_target); ?>"
                    hx-swap="innerHTML"
                    hx-encoding="multipart/form-data"
                    <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url()); ?>"<?php endif; ?>
                    method="post"
                    enctype="multipart/form-data"
                    class="grid grid-cols-1 md:grid-cols-[1fr_auto] gap-3 items-end min-w-0"
                >
                    <div>
                        <label class="label-mono text-[10px] text-secondary mb-2 block">Cargar ZIP de módulo</label>
                        <input type="file" name="module_zip" accept=".zip,application/zip,application/x-zip-compressed,application/x-zip,application/octet-stream" required data-core-filepond data-core-filepond-accepted=".zip,application/zip,application/x-zip-compressed,application/x-zip,application/octet-stream" data-core-filepond-allow-image-preview="false" data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="64MB" data-core-filepond-label-idle="Arrastra el ZIP exportado desde Labs o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" data-core-filepond-expected-types="Solo ZIP de módulos" class="admin-file text-xs text-primary">
                        <p class="mt-2 text-xs text-secondary">Los ZIP creados fuera del CRM deben incluir una atestación global vigente. Créala localmente mediante el MCP y súbela aquí; esta acción no concede acceso al host ni activa el módulo automáticamente.</p>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full md:w-auto">
                        <?php echo $render_section_state_inputs(); ?>
                        <input type="hidden" name="q" value="<?php echo s($requested_q); ?>">
                        <input type="hidden" name="status" value="<?php echo s($requested_status); ?>">
                        <input type="hidden" name="page" value="<?php echo (int) $requested_page; ?>">
                        <input type="hidden" name="per_page" value="<?php echo (int) $requested_per_page; ?>">
                        <input type="hidden" name="public_q" value="<?php echo s($public_route_q); ?>">
                        <input type="hidden" name="public_page" value="<?php echo (int) $public_route_page; ?>">
                        <input type="hidden" name="public_per_page" value="<?php echo (int) $public_route_per_page; ?>">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?> inline-flex">
                            Cargar ZIP
                        </button>
                    </div>
                </form>
            <?php endif; ?>

            <form
                hx-get="router.php"
                hx-target="<?php echo s($modulos_hx_target); ?>"
                hx-swap="innerHTML"
                <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url()); ?>"<?php endif; ?>
                data-modules-filters-form="1"
                class="grid grid-cols-1 md:grid-cols-[1fr_auto_auto_auto] gap-3 items-end min-w-0"
            >
                <input type="hidden" name="view" value="<?php echo s($modulos_action_view); ?>">
                <?php echo $render_section_state_inputs(); ?>
                <input type="hidden" name="page" value="1">
                <div>
                    <label class="label-mono text-[10px] text-secondary mb-2 block">Buscar por nombre o slug</label>
                    <input type="text" name="q" value="<?php echo s($requested_q); ?>" placeholder="Ej: fichador" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary mb-2 block">Estado</label>
                    <select name="status" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select', 'sm'); ?>">
                        <option value="todos" <?php echo $requested_status === 'todos' ? 'selected' : ''; ?>>Todos</option>
                        <option value="activados" <?php echo $requested_status === 'activados' ? 'selected' : ''; ?>>Activados</option>
                        <option value="desactivados" <?php echo $requested_status === 'desactivados' ? 'selected' : ''; ?>>Desactivados</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary mb-2 block">Por página</label>
                    <select name="per_page" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Por página" class="<?php echo ui_field_classes('select', 'sm'); ?>">
                        <option value="5" <?php echo $requested_per_page === 5 ? 'selected' : ''; ?>>5</option>
                        <option value="10" <?php echo $requested_per_page === 10 ? 'selected' : ''; ?>>10</option>
                        <option value="20" <?php echo $requested_per_page === 20 ? 'selected' : ''; ?>>20</option>
                        <option value="50" <?php echo $requested_per_page === 50 ? 'selected' : ''; ?>>50</option>
                    </select>
                </div>
                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex crm-mobile-fill">
                    Aplicar
                </button>
            </form>
        </div>

        <div class="min-w-0 overflow-x-auto">
            <table class="w-full min-w-[1080px] text-left border-collapse">
                <thead>
                    <tr class="bg-neutral/50 border-b border-secondary/10">
                        <th data-grid-col="modulo" class="px-6 py-4 label-mono text-secondary <?php echo !empty($modulesGridView['columns']['modulo']) ? '' : 'hidden'; ?>">Módulo</th>
                        <th data-grid-col="version" class="px-6 py-4 label-mono text-secondary <?php echo !empty($modulesGridView['columns']['version']) ? '' : 'hidden'; ?>">Versión</th>
                        <th data-grid-col="migraciones" class="px-6 py-4 label-mono text-secondary <?php echo !empty($modulesGridView['columns']['migraciones']) ? '' : 'hidden'; ?>">Migraciones</th>
                        <th data-grid-col="tipo" class="px-6 py-4 label-mono text-secondary <?php echo !empty($modulesGridView['columns']['tipo']) ? '' : 'hidden'; ?>">Tipo</th>
                        <th data-grid-col="estado" class="px-6 py-4 label-mono text-secondary <?php echo !empty($modulesGridView['columns']['estado']) ? '' : 'hidden'; ?>">Estado</th>
                        <th data-grid-col="acciones" class="px-6 py-4 label-mono text-secondary text-right <?php echo !empty($modulesGridView['columns']['acciones']) ? '' : 'hidden'; ?>">Acciones</th>
                    </tr>
                </thead>
                <tbody id="modules-grid-body" class="divide-y divide-secondary/10">
                    <?php if (empty($modulos_pagina)): ?>
                        <tr>
                            <td colspan="6" class="px-6 py-16 text-center">
                                <p class="label-mono text-[10px] text-secondary">No hay módulos para los filtros aplicados.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($modulos_pagina as $modulo): ?>
                            <?php
                            $slug = (string) ($modulo['slug'] ?? '');
                            $is_core = (bool) ($modulo['is_core'] ?? false);
                            $installed = $is_core || (bool) ($modulo['installed'] ?? false);
                            $enabled = (bool) ($modulo['enabled'] ?? false);
                            $metadata = is_array($modulo['metadata'] ?? null) ? $modulo['metadata'] : [];
                            $commercialLicensed = false;
                            $migrationStatus = is_array($modulo['migration_status'] ?? null) ? $modulo['migration_status'] : [];
                            $migrationTotal = (int) ($migrationStatus['total'] ?? 0);
                            $migrationApplied = (int) ($migrationStatus['applied'] ?? 0);
                            $migrationPending = (int) ($migrationStatus['pending'] ?? 0);
                            $migrationLastFile = (string) ($migrationStatus['last_filename'] ?? '');
                            $migrationLastAt = (string) ($migrationStatus['last_executed_at'] ?? '');
                            $views = is_array($metadata['views'] ?? null) ? $metadata['views'] : [];
                            $dependsOn = array_values(array_filter(array_map(static fn ($v): string => strtolower(trim((string) $v)), is_array($metadata['depends_on'] ?? null) ? $metadata['depends_on'] : []), static fn (string $v): bool => $v !== ''));
                            $suggests = array_values(array_filter(array_map(static fn ($v): string => strtolower(trim((string) $v)), is_array($metadata['suggests'] ?? null) ? $metadata['suggests'] : []), static fn (string $v): bool => $v !== ''));
                            $consumes = array_values(array_filter(array_map(static fn ($v): string => strtolower(trim((string) $v)), is_array($metadata['consumes'] ?? null) ? $metadata['consumes'] : []), static fn (string $v): bool => $v !== ''));
                            $compatibleInstalledNames = [];
                            foreach ($modulos_por_slug as $relatedSlug => $relatedModule) {
                                if ($relatedSlug === $slug) {
                                    continue;
                                }
                                $relatedIsCore = (bool) ($relatedModule['is_core'] ?? false);
                                $relatedInstalled = $relatedIsCore || (bool) ($relatedModule['installed'] ?? false);
                                $relatedEnabled = (bool) ($relatedModule['enabled'] ?? false);
                                if (!$relatedInstalled || !$relatedEnabled) {
                                    continue;
                                }
                                $relatedMeta = is_array($relatedModule['metadata'] ?? null) ? $relatedModule['metadata'] : [];
                                $relatedSuggests = array_values(array_filter(array_map(static fn ($v): string => strtolower(trim((string) $v)), is_array($relatedMeta['suggests'] ?? null) ? $relatedMeta['suggests'] : []), static fn (string $v): bool => $v !== ''));
                                $relatedProvides = array_values(array_filter(array_map(static fn ($v): string => strtolower(trim((string) $v)), is_array($relatedMeta['provides'] ?? null) ? $relatedMeta['provides'] : []), static fn (string $v): bool => $v !== ''));
                                $isCompatible = in_array($relatedSlug, $suggests, true)
                                    || in_array($slug, $relatedSuggests, true)
                                    || count(array_intersect($consumes, $relatedProvides)) > 0;
                                if (!$isCompatible) {
                                    continue;
                                }
                                $compatibleInstalledNames[] = (string) ($relatedModule['name'] ?? $relatedSlug);
                            }
                            sort($compatibleInstalledNames);
                            $compatibleInstalledNames = array_values(array_unique($compatibleInstalledNames));
                            $firstView = '';
                            if (!empty($views) && isset($views[0]['id'])) {
                                $firstView = (string) $views[0]['id'];
                            }
                            ?>
                            <tr class="hover:bg-neutral/30 transition-all duration-200"
                                data-sort-name="<?php echo s(mb_strtolower((string) ($modulo['name'] ?? $slug), 'UTF-8')); ?>"
                                data-sort-status="<?php echo $enabled ? '1' : '0'; ?>"
                                data-sort-version="<?php echo s((string) ($modulo['version'] ?? '')); ?>"
                            >
                                <td data-grid-col="modulo" class="px-6 py-4 <?php echo !empty($modulesGridView['columns']['modulo']) ? '' : 'hidden'; ?>">
                                    <p class="font-bold text-primary"><?php echo s($modulo['name'] ?? $slug); ?></p>
                                    <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s($slug); ?></p>
                                    <p class="text-xs text-secondary mt-2"><?php echo s($modulo['description'] ?? 'Sin descripción'); ?></p>
                                    <?php if (!$installed): ?>
                                        <?php if (!empty($dependsOn)): ?>
                                            <p class="label-mono text-[9px] text-amber-700 mt-2">Requiere: <?php echo s(implode(', ', $dependsOn)); ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($compatibleInstalledNames)): ?>
                                            <p class="label-mono text-[9px] text-emerald-700 mt-1">Compatible con activos: <?php echo s(implode(', ', $compatibleInstalledNames)); ?></p>
                                        <?php elseif (!empty($suggests)): ?>
                                            <p class="label-mono text-[9px] text-secondary mt-1">Complementa con: <?php echo s(implode(', ', $suggests)); ?></p>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td data-grid-col="version" class="px-6 py-4 <?php echo !empty($modulesGridView['columns']['version']) ? '' : 'hidden'; ?>">
                                    <span class="label-mono text-[10px] text-primary"><?php echo s($modulo['version'] ?? '1.0.0'); ?></span>
                                </td>
                                <td data-grid-col="migraciones" class="px-6 py-4 <?php echo !empty($modulesGridView['columns']['migraciones']) ? '' : 'hidden'; ?>">
                                    <?php if ($is_core): ?>
                                        <span class="label-mono text-[9px] text-secondary">Core</span>
                                    <?php elseif (!$installed): ?>
                                        <span class="label-mono text-[9px] text-secondary">No instalado</span>
                                    <?php elseif ($migrationTotal === 0): ?>
                                        <span class="label-mono text-[9px] text-secondary">Sin migraciones</span>
                                    <?php else: ?>
                                        <p class="label-mono text-[9px] <?php echo $migrationPending > 0 ? 'text-amber-700' : 'text-emerald-700'; ?>">
                                            <?php echo $migrationApplied; ?>/<?php echo $migrationTotal; ?> aplicadas
                                        </p>
                                        <p class="label-mono text-[9px] text-secondary mt-1">
                                            Pendientes: <?php echo $migrationPending; ?>
                                        </p>
                                        <?php if ($migrationLastFile !== ''): ?>
                                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s($migrationLastFile); ?></p>
                                        <?php endif; ?>
                                        <?php if ($migrationLastAt !== ''): ?>
                                            <p class="label-mono text-[9px] text-secondary"><?php echo s($migrationLastAt); ?></p>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td data-grid-col="tipo" class="px-6 py-4 <?php echo !empty($modulesGridView['columns']['tipo']) ? '' : 'hidden'; ?>">
                                    <span class="inline-flex px-2 py-1 label-mono text-[9px] rounded-xs <?php echo ui_badge_skin_classes('neutral'); ?>">
                                        <?php echo $is_core ? 'Núcleo' : 'Extensión'; ?>
                                    </span>
                                </td>
                                <td data-grid-col="estado" class="px-6 py-4 <?php echo !empty($modulesGridView['columns']['estado']) ? '' : 'hidden'; ?>">
                                    <span class="<?php echo ui_badge_classes($installed ? ($enabled ? 'emerald' : 'amber') : 'slate', 'soft', 'sm'); ?>">
                                        <?php echo $installed ? ($enabled ? 'Activo' : 'Instalado (inactivo)') : 'No instalado'; ?>
                                    </span>
                                </td>
                                <td data-grid-col="acciones" class="px-6 py-4 text-right <?php echo !empty($modulesGridView['columns']['acciones']) ? '' : 'hidden'; ?>">
                                    <div class="inline-flex items-center gap-2">
                                        <?php if ($firstView !== '' && $enabled && $installed): ?>
                                            <button
                                                hx-get="router.php?view=<?php echo urlencode($firstView); ?>"
                                                hx-target="<?php echo s($modulos_hx_target); ?>"
                                                hx-push-url="admin.php?view=<?php echo urlencode($firstView); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                                            >
                                                Abrir
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($is_core): ?>
                                            <span class="px-3 py-1 rounded-xs label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Protegido</span>
                                        <?php else: ?>
                                            <?php if (!$installed): ?>
                                                <form
                                                    hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=install"
                                                    hx-target="<?php echo s($modulos_hx_target); ?>"
                                                    hx-swap="innerHTML"
                                                    <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url()); ?>"<?php endif; ?>
                                                    class="inline"
                                                >
                                                    <input type="hidden" name="slug" value="<?php echo s($slug); ?>">
                                                    <input type="hidden" name="enable" value="1">
                                                    <?php echo $render_section_state_inputs(); ?>
                                                    <input type="hidden" name="q" value="<?php echo s($requested_q); ?>">
                                                    <input type="hidden" name="status" value="<?php echo s($requested_status); ?>">
                                                    <input type="hidden" name="page" value="<?php echo (int) $requested_page; ?>">
                                                    <input type="hidden" name="per_page" value="<?php echo (int) $requested_per_page; ?>">
                                                    <input type="hidden" name="public_q" value="<?php echo s($public_route_q); ?>">
                                                    <input type="hidden" name="public_page" value="<?php echo (int) $public_route_page; ?>">
                                                    <input type="hidden" name="public_per_page" value="<?php echo (int) $public_route_per_page; ?>">
                                                    <button type="submit" class="px-3 py-1 rounded-xs label-mono text-[9px] border transition-all bg-emerald-500/10 border-emerald-500/30 text-emerald-700 hover:bg-emerald-500/20">
                                                        <?php echo $commercialLicensed ? 'Reinstalar y activar' : 'Instalar y activar'; ?>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form
                                                    hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=toggle"
                                                    hx-target="<?php echo s($modulos_hx_target); ?>"
                                                    hx-swap="innerHTML"
                                                    <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url()); ?>"<?php endif; ?>
                                                    class="inline"
                                                >
                                                    <input type="hidden" name="slug" value="<?php echo s($slug); ?>">
                                                    <input type="hidden" name="enabled" value="<?php echo $enabled ? '0' : '1'; ?>">
                                                    <?php echo $render_section_state_inputs(); ?>
                                                    <input type="hidden" name="q" value="<?php echo s($requested_q); ?>">
                                                    <input type="hidden" name="status" value="<?php echo s($requested_status); ?>">
                                                    <input type="hidden" name="page" value="<?php echo (int) $requested_page; ?>">
                                                    <input type="hidden" name="per_page" value="<?php echo (int) $requested_per_page; ?>">
                                                    <input type="hidden" name="public_q" value="<?php echo s($public_route_q); ?>">
                                                    <input type="hidden" name="public_page" value="<?php echo (int) $public_route_page; ?>">
                                                    <input type="hidden" name="public_per_page" value="<?php echo (int) $public_route_per_page; ?>">
                                                    <button type="submit" class="transition-all <?php echo $enabled ? 'bg-red-500/10 border-red-500/30 text-red-700 hover:bg-red-500/20' : 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 hover:bg-emerald-500/20'; ?>">
                                                        <?php echo $enabled ? 'Desactivar' : 'Activar'; ?>
                                                    </button>
                                                </form>
                                                <form
                                                    hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=uninstall"
                                                    hx-target="<?php echo s($modulos_hx_target); ?>"
                                                    hx-swap="innerHTML"
                                                    <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url()); ?>"<?php endif; ?>
                                                    hx-confirm="¿Desinstalar el módulo? Con «Eliminar sus datos» marcado se borran sus tablas y sus campos personalizados CON los valores que tengan dentro. Sin marcar, esos campos quedan desactivados y conservan los valores: reinstalar los recupera."
                                                    class="inline-flex items-center gap-2"
                                                >
                                                    <input type="hidden" name="slug" value="<?php echo s($slug); ?>">
                                                    <?php
                                                    /*
                                                     * OCULTO A 0 + CASILLA A 1, EN ESE ORDEN.
                                                     *
                                                     * Una casilla sin marcar NO se envía, y
                                                     * `actions/modulos/uninstall.php:16` interpreta la
                                                     * AUSENCIA de `purge_data` como «purgar» -es su
                                                     * defecto histórico, y lo conservan los llamadores
                                                     * que no manden el campo-. Sin el oculto delante,
                                                     * desmarcar la casilla purgaría igual. Con él el
                                                     * POST lleva siempre `purge_data` y PHP se queda
                                                     * con el último valor del cuerpo, que es el de la
                                                     * casilla cuando está marcada. La acción no cambia
                                                     * ni una línea.
                                                     *
                                                     * Marcada por defecto: era el único comportamiento
                                                     * posible hasta ahora, y el botón no debe cambiar
                                                     * de significado sin que nadie lo pida.
                                                     */
                                                    ?>
                                                    <input type="hidden" name="purge_data" value="0">
                                                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1.5 whitespace-nowrap">
                                                        <input type="checkbox" name="purge_data" value="1" class="<?php echo ui_field_classes('choice', 'sm'); ?>" checked>
                                                        Eliminar sus datos
                                                    </label>
                                                    <?php echo $render_section_state_inputs(); ?>
                                                    <input type="hidden" name="q" value="<?php echo s($requested_q); ?>">
                                                    <input type="hidden" name="status" value="<?php echo s($requested_status); ?>">
                                                    <input type="hidden" name="page" value="<?php echo (int) $requested_page; ?>">
                                                    <input type="hidden" name="per_page" value="<?php echo (int) $requested_per_page; ?>">
                                                    <input type="hidden" name="public_q" value="<?php echo s($public_route_q); ?>">
                                                    <input type="hidden" name="public_page" value="<?php echo (int) $public_route_page; ?>">
                                                    <input type="hidden" name="public_per_page" value="<?php echo (int) $public_route_per_page; ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
                                                        Desinstalar
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4 border-t border-secondary/10 bg-neutral/20 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <p class="label-mono text-[10px] text-secondary">
                Mostrando <?php echo $total_modulos_filtrados > 0 ? ($offset_modulos + 1) : 0; ?>-<?php echo min($offset_modulos + $requested_per_page, $total_modulos_filtrados); ?>
                de <?php echo $total_modulos_filtrados; ?> módulos
            </p>
            <div class="inline-flex items-center gap-2">
                <button
                    type="button"
                    <?php if ($requested_page > 1): ?>
                        hx-get="<?php echo s($build_modules_query(['page' => $requested_page - 1])); ?>"
                        hx-target="<?php echo s($modulos_hx_target); ?>"
                        hx-swap="innerHTML"
                        <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['page' => $requested_page - 1])); ?>"<?php endif; ?>
                    <?php else: ?>
                        disabled
                    <?php endif; ?>
                    class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary disabled:text-secondary disabled:opacity-60 hover:bg-neutral transition-all"
                >
                    Anterior
                </button>
                <span class="label-mono text-[9px] text-secondary px-2">Página <?php echo $requested_page; ?> / <?php echo $total_paginas; ?></span>
                <button
                    type="button"
                    <?php if ($requested_page < $total_paginas): ?>
                        hx-get="<?php echo s($build_modules_query(['page' => $requested_page + 1])); ?>"
                        hx-target="<?php echo s($modulos_hx_target); ?>"
                        hx-swap="innerHTML"
                        <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['page' => $requested_page + 1])); ?>"<?php endif; ?>
                    <?php else: ?>
                        disabled
                    <?php endif; ?>
                    class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary disabled:text-secondary disabled:opacity-60 hover:bg-neutral transition-all"
                >
                    Siguiente
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($modulos_show_public_routes && $requested_section === 'rutas'): ?>
    <div class="admin-shell-card rounded-[1.5rem] overflow-hidden mt-8">
        <div class="px-6 py-5 border-b border-secondary/10 bg-[color:color-mix(in_srgb,var(--color-surface)_88%,var(--color-tertiary)_12%)] space-y-4">
            <div>
                <div class="flex items-center gap-2">
                    <p class="label-mono text-[10px] text-secondary">Rutas públicas y embebidos</p>
                    <?php
                    echo crm_config_ui_tooltip(
                        'Alias y publicación',
                        'Los alias públicos nacen desde public_endpoints.suggested_alias en cada manifest. Aquí solo se auditan y prueban las exposiciones generadas por el sistema.'
                    );
                    ?>
                </div>
            </div>
            <form
                hx-get="router.php"
                hx-target="<?php echo s($modulos_hx_target); ?>"
                hx-swap="innerHTML"
                <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'rutas'])); ?>"<?php endif; ?>
                class="grid grid-cols-1 md:grid-cols-[1fr_auto_auto] gap-3 items-end"
            >
                <input type="hidden" name="view" value="<?php echo s($modulos_action_view); ?>">
                <?php echo $render_section_state_inputs(); ?>
                <input type="hidden" name="q" value="<?php echo s($requested_q); ?>">
                <input type="hidden" name="status" value="<?php echo s($requested_status); ?>">
                <input type="hidden" name="page" value="<?php echo (int) $requested_page; ?>">
                <input type="hidden" name="per_page" value="<?php echo (int) $requested_per_page; ?>">
                <input type="hidden" name="public_page" value="1">
                <div>
                    <label class="label-mono text-[10px] text-secondary mb-2 block">Filtrar exposiciones</label>
                    <input type="text" name="public_q" value="<?php echo s($public_route_q); ?>" placeholder="Módulo, endpoint o alias" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary mb-2 block">Por página</label>
                    <select name="public_per_page" data-core-select data-core-select-engine="native" class="<?php echo ui_field_classes('select', 'sm'); ?>">
                        <option value="10" <?php echo $public_route_per_page === 10 ? 'selected' : ''; ?>>10</option>
                        <option value="25" <?php echo $public_route_per_page === 25 ? 'selected' : ''; ?>>25</option>
                        <option value="50" <?php echo $public_route_per_page === 50 ? 'selected' : ''; ?>>50</option>
                    </select>
                </div>
                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">
                    Aplicar
                </button>
            </form>
            <div class="admin-soft-panel rounded-2xl px-4 py-3 flex items-center justify-between gap-3">
                <p class="label-mono text-[10px] text-secondary">Exposición sincronizada desde los manifests del catálogo.</p>
                <?php
                echo crm_config_ui_tooltip(
                    'Solo lectura',
                    'La publicación de alias y embebidos se resuelve desde el manifest del módulo. Esta vista sirve para inventario, auditoría y prueba rápida.'
                );
                ?>
            </div>
        </div>

        <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[1100px]">
                    <thead>
                        <tr class="bg-neutral/40 border-b border-secondary/10">
                            <th class="px-6 py-4 label-mono text-secondary">Endpoint</th>
                            <th class="px-6 py-4 label-mono text-secondary">Publicación</th>
                            <th class="px-6 py-4 label-mono text-secondary">Métodos</th>
                            <th class="px-6 py-4 label-mono text-secondary">URLs</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (empty($public_routes_page)): ?>
                            <tr>
                                <td colspan="4" class="px-6 py-12 text-center">
                                    <p class="label-mono text-[10px] text-secondary">No hay endpoints públicos detectados para los filtros aplicados.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($public_routes_page as $routeIndex => $route): ?>
                                <?php
                                $routeModuleSlug = (string) ($route['module_slug'] ?? '');
                                $routeEndpointId = (string) ($route['endpoint_id'] ?? '');
                                $routeAliasPath = (string) ($route['alias_path'] ?? '');
                                $routeEnabled = (bool) ($route['is_enabled'] ?? false);
                                $routeIframeEnabled = (bool) ($route['is_iframe_enabled'] ?? false);
                                $routeIframeHeight = max(280, (int) ($route['iframe_height'] ?? 820));
                                $routeMethods = is_array($route['methods'] ?? null) ? $route['methods'] : [];
                                $routeMethodsLabel = implode(', ', $routeMethods);
                                $publicUrlFallback = $routeAliasPath !== '' ? ($baseUrl . '/router.php?public_alias=' . rawurlencode($routeAliasPath)) : '';
                                $iframeSrc = $publicUrlFallback !== '' ? ($publicUrlFallback . '&embed=1') : '';
                                $iframeCode = $iframeSrc !== ''
                                    ? '<iframe src="' . $iframeSrc . '" style="width:100%;height:' . $routeIframeHeight . 'px;border:0;" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>'
                                    : '';
                                ?>
                                <tr class="hover:bg-neutral/20 transition-all">
                                    <td class="px-6 py-4 align-top">
                                        <p class="font-semibold text-primary"><?php echo s((string) ($route['module_name'] ?? $routeModuleSlug)); ?></p>
                                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s($routeModuleSlug . '::' . $routeEndpointId); ?></p>
                                        <p class="text-xs text-secondary mt-2"><?php echo s((string) ($route['title'] ?? 'Endpoint público')); ?></p>
                                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($route['legacy_path'] ?? '')); ?></p>
                                        <p class="label-mono text-[9px] mt-2 <?php echo ((bool) ($route['module_installed'] ?? false) && (bool) ($route['module_enabled'] ?? false)) ? 'text-emerald-700' : 'text-amber-700'; ?>">
                                            <?php echo ((bool) ($route['module_installed'] ?? false) && (bool) ($route['module_enabled'] ?? false)) ? 'Módulo activo' : 'Módulo no activo'; ?>
                                        </p>
                                    </td>
                                    <td class="px-6 py-4 align-top">
                                        <div class="space-y-2">
                                            <div>
                                                <p class="label-mono text-[9px] text-secondary">Alias</p>
                                                <p class="text-xs text-primary break-all"><?php echo s($routeAliasPath !== '' ? $routeAliasPath : (string) ($route['suggested_alias'] ?? '')); ?></p>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="<?php echo ui_badge_classes($routeEnabled ? 'emerald' : 'slate', 'soft', 'sm'); ?>">
                                                    <?php echo $routeEnabled ? 'Publicado' : 'No publicado'; ?>
                                                </span>
                                                <span class="<?php echo ui_badge_classes($routeIframeEnabled ? 'indigo' : 'slate', 'soft', 'sm'); ?>">
                                                    <?php echo $routeIframeEnabled ? 'Embebible' : 'Sin iframe'; ?>
                                                </span>
                                                <span class="inline-flex rounded-xl px-2.5 py-1.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                                    Alto iframe: <?php echo $routeIframeHeight; ?>px
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 align-top">
                                        <span class="label-mono text-[10px] text-secondary"><?php echo s($routeMethodsLabel !== '' ? $routeMethodsLabel : 'GET'); ?></span>
                                    </td>
                                    <td class="px-6 py-4 align-top">
                                        <?php if ($routeAliasPath === ''): ?>
                                            <p class="label-mono text-[10px] text-secondary">Sin alias configurado.</p>
                                        <?php else: ?>
                                            <p class="label-mono text-[9px] text-secondary">URL pública</p>
                                            <p class="text-xs text-primary break-all"><?php echo s($publicUrlFallback); ?></p>
                                            <?php if ($routeEnabled && $routeIframeEnabled && $iframeCode !== ''): ?>
                                                <p class="label-mono text-[9px] text-secondary mt-2">Código iframe</p>
                                                <textarea readonly class="mt-1 h-24 <?php echo ui_field_classes('textarea'); ?>"><?php echo s($iframeCode); ?></textarea>
                                            <?php endif; ?>
                                            <div class="mt-2">
                                                <a href="<?php echo s($publicUrlFallback); ?>" target="_blank" rel="noopener" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
                                                    Probar ruta
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
        </div>

        <?php if (!empty($public_legacy_issues)): ?>
        <div class="px-6 py-4 border-t border-amber-500/20 bg-amber-500/5">
            <p class="label-mono text-[10px] text-amber-700 mb-2">Diagnóstico legacy: hay endpoints públicos en archivos sin declarar en <code>public_endpoints</code>.</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-xs">
                    <thead>
                        <tr class="border-b border-amber-500/20">
                            <th class="py-2 pr-3">Módulo</th>
                            <th class="py-2 pr-3">Archivo</th>
                            <th class="py-2 pr-3">Problema</th>
                            <th class="py-2 pr-3">Sugerencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($public_legacy_issues as $issue): ?>
                            <tr class="border-b border-secondary/10">
                                <td class="py-2 pr-3"><?php echo s((string) ($issue['module_name'] ?? $issue['module_slug'] ?? '')); ?></td>
                                <td class="py-2 pr-3"><code><?php echo s((string) ($issue['file'] ?? '')); ?></code></td>
                                <td class="py-2 pr-3"><?php echo s((string) ($issue['issue'] ?? '')); ?></td>
                                <td class="py-2 pr-3"><?php echo s((string) ($issue['suggestion'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        <div class="px-6 py-4 border-t border-secondary/10 bg-neutral/20 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <p class="label-mono text-[10px] text-secondary">
                Mostrando <?php echo $public_routes_total > 0 ? ($public_routes_offset + 1) : 0; ?>-<?php echo min($public_routes_offset + $public_route_per_page, $public_routes_total); ?>
                de <?php echo $public_routes_total; ?> endpoints públicos
            </p>
            <div class="inline-flex items-center gap-2">
                <button
                    type="button"
                    <?php if ($public_route_page > 1): ?>
                        hx-get="<?php echo s($build_public_query(['public_page' => $public_route_page - 1])); ?>"
                        hx-target="<?php echo s($modulos_hx_target); ?>"
                        hx-swap="innerHTML"
                        <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'rutas', 'public_page' => $public_route_page - 1])); ?>"<?php endif; ?>
                    <?php else: ?>
                        disabled
                    <?php endif; ?>
                    class="rounded-xl border border-secondary/20 px-3 py-1.5 label-mono text-[9px] text-primary transition-all hover:bg-neutral disabled:text-secondary disabled:opacity-60"
                >
                    Anterior
                </button>
                <span class="label-mono text-[9px] text-secondary px-2">Página <?php echo $public_route_page; ?> / <?php echo $public_routes_pages; ?></span>
                <button
                    type="button"
                    <?php if ($public_route_page < $public_routes_pages): ?>
                        hx-get="<?php echo s($build_public_query(['public_page' => $public_route_page + 1])); ?>"
                        hx-target="<?php echo s($modulos_hx_target); ?>"
                        hx-swap="innerHTML"
                        <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'rutas', 'public_page' => $public_route_page + 1])); ?>"<?php endif; ?>
                    <?php else: ?>
                        disabled
                    <?php endif; ?>
                    class="rounded-xl border border-secondary/20 px-3 py-1.5 label-mono text-[9px] text-primary transition-all hover:bg-neutral disabled:text-secondary disabled:opacity-60"
                >
                    Siguiente
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($modulos_show_access && $modulos_show_permissions): ?>
    <div data-core-pines-tabs="1" data-core-pines-tabs-variant="buttons" class="core-pines-tabs mt-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="core-pines-tabs min-w-0">
            <div class="core-pines-tabs__list flex-wrap" role="tablist" aria-label="Administración de permisos">
            <button
                type="button"
                id="modules-security-tab-access"
                role="tab"
                aria-controls="modules-security-panel-access"
                aria-selected="true"
                data-core-pines-tab-trigger="1"
                class="core-pines-tabs__trigger is-active"
            >
                Permisos por grupo y módulo
            </button>
            <button
                type="button"
                id="modules-security-tab-actions"
                role="tab"
                aria-controls="modules-security-panel-actions"
                aria-selected="false"
                tabindex="-1"
                data-core-pines-tab-trigger="1"
                class="core-pines-tabs__trigger"
            >
                Permisos por acción
            </button>
            </div>
        </div>
        <label class="inline-flex items-center gap-2 rounded-2xl border border-secondary/20 bg-surface px-3 py-2">
            <input id="security-show-not-installed" type="checkbox" class="<?php echo ui_field_classes('choice', 'sm'); ?>">
            <span class="label-mono text-[10px] text-secondary">Mostrar no instalados</span>
        </label>
        </div>
    <?php endif; ?>

    <?php if ($modulos_show_lifecycle && $requested_section === 'tienda'): ?>
    <div class="overflow-hidden rounded-[1.5rem] border border-secondary/10 bg-surface p-6 shadow-[0_20px_50px_-34px_rgba(15,23,42,0.25)]">
        <?php if (defined('MODULE_STORE_ENABLED') && MODULE_STORE_ENABLED && !$storeCatalogRequested): ?>
            <form
                hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=store_catalog"
                hx-target="<?php echo s($modulos_hx_target); ?>"
                hx-swap="innerHTML"
                hx-trigger="load delay:120ms"
                hx-indicator="#hx-global-loading"
                <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'tienda'])); ?>"<?php endif; ?>
                class="hidden"
                aria-hidden="true"
            >
                <?php echo $render_section_state_inputs(); ?>
                <input type="hidden" name="q" value="<?php echo s($requested_q); ?>">
                <input type="hidden" name="status" value="<?php echo s($requested_status); ?>">
                <input type="hidden" name="page" value="<?php echo (int) $requested_page; ?>">
                <input type="hidden" name="per_page" value="<?php echo (int) $requested_per_page; ?>">
                <input type="hidden" name="public_q" value="<?php echo s($public_route_q); ?>">
                <input type="hidden" name="public_page" value="<?php echo (int) $public_route_page; ?>">
                <input type="hidden" name="public_per_page" value="<?php echo (int) $public_route_per_page; ?>">
            </form>
        <?php endif; ?>
        <div class="mb-4 flex flex-col md:flex-row md:items-center md:justify-between gap-2 min-w-0">
            <p class="label-mono text-[10px] text-secondary">Instala desde tienda y usa tu biblioteca (incluye compras).</p>
            <div class="flex crm-mobile-row gap-2 w-full crm-mobile-fill">
                <?php if ($storeSsoUrl !== null): ?>
                    <a href="<?php echo s($storeSsoUrl); ?>" target="_blank" rel="noopener noreferrer"
                       class="<?php echo ui_button_classes('primary', 'sm'); ?>">
                        Abrir tienda (SSO)
                    </a>
                <?php endif; ?>
                <form
                    hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=store_catalog"
                    hx-target="<?php echo s($modulos_hx_target); ?>"
                    hx-swap="innerHTML"
                    hx-indicator="#hx-global-loading"
                    <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'tienda'])); ?>"<?php endif; ?>
                    class="inline-flex crm-mobile-fill"
                >
                    <?php echo $render_section_state_inputs(); ?>
                    <input type="hidden" name="q" value="<?php echo s($requested_q); ?>">
                    <input type="hidden" name="status" value="<?php echo s($requested_status); ?>">
                    <input type="hidden" name="page" value="<?php echo (int) $requested_page; ?>">
                    <input type="hidden" name="per_page" value="<?php echo (int) $requested_per_page; ?>">
                    <input type="hidden" name="public_q" value="<?php echo s($public_route_q); ?>">
                    <input type="hidden" name="public_page" value="<?php echo (int) $public_route_page; ?>">
                    <input type="hidden" name="public_per_page" value="<?php echo (int) $public_route_per_page; ?>">
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">
                        Recargar catálogo
                    </button>
                </form>
            </div>
        </div>
        <div class="mb-6 inline-flex items-center gap-2 rounded-2xl border border-secondary/10 bg-white p-1">
            <button
                type="button"
                hx-get="<?php echo s($build_modules_query(['modules_section' => 'tienda', 'store_view' => 'catalogo', 'page' => 1])); ?>"
                hx-target="<?php echo s($modulos_hx_target); ?>"
                hx-swap="innerHTML"
                <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'tienda', 'store_view' => 'catalogo', 'page' => 1])); ?>"<?php endif; ?>
                <?php echo ui_selected_attribute($store_view === 'catalogo', 'current'); ?>
                class="<?php echo ui_selectable_classes('segment'); ?> rounded-xl border px-3.5 py-2.5 label-mono text-[10px] transition-all"
            >
                Catálogo
            </button>
            <button
                type="button"
                hx-get="<?php echo s($build_modules_query(['modules_section' => 'tienda', 'store_view' => 'gastos', 'page' => 1])); ?>"
                hx-target="<?php echo s($modulos_hx_target); ?>"
                hx-swap="innerHTML"
                <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'tienda', 'store_view' => 'gastos', 'page' => 1])); ?>"<?php endif; ?>
                <?php echo ui_selected_attribute($store_view === 'gastos', 'current'); ?>
                class="<?php echo ui_selectable_classes('segment'); ?> rounded-xl border px-3.5 py-2.5 label-mono text-[10px] transition-all"
            >
                Mis gastos
            </button>
        </div>
        <?php if ($storeSsoError !== null): ?>
            <div class="mb-4 rounded-2xl border border-amber-500/30 bg-amber-500/10 p-3">
                <p class="label-mono text-[10px] text-amber-700"><?php echo s($storeSsoError); ?></p>
            </div>
        <?php endif; ?>
        <?php if ($store_view === 'gastos' && $tenantBillingSummary !== null): ?>
            <div class="mb-6 rounded-[1.25rem] border border-secondary/10 bg-neutral/20 p-4">
                <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Resumen económico del tenant</p>
                        <h3 class="mt-1 text-lg font-display font-bold text-primary uppercase">Lo que ya pertenece a este CRM</h3>
                        <p class="mt-2 text-sm text-secondary">El control plane consolida la cuota del tenant, módulos oficiales recurrentes y compras únicas ya activas.</p>
                    </div>
                    <span class="inline-flex items-center rounded-2xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                        Estado: <?php echo s((string) ($tenantBillingSummary['billing_status_label'] ?? 'Sin facturación')); ?>
                    </span>
                </div>
                <div class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                        <p class="label-mono text-[10px] text-secondary">Mensual total</p>
                        <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo s((string) ($tenantBillingSummary['monthly_total_label'] ?? '0,00 €')); ?></p>
                        <p class="mt-1 text-xs text-secondary">Base CRM + módulos recurrentes activos.</p>
                    </div>
                    <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                        <p class="label-mono text-[10px] text-secondary">Contrato del tenant</p>
                        <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo s((string) ($tenantBillingSummary['contract_monthly_label'] ?? '0,00 €')); ?></p>
                        <p class="mt-1 text-xs text-secondary">Suscripción principal y módulos en la misma cuota.</p>
                    </div>
                    <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                        <p class="label-mono text-[10px] text-secondary">Compras únicas</p>
                        <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo s((string) ($tenantBillingSummary['one_time_total_label'] ?? '0,00 €')); ?></p>
                        <p class="mt-1 text-xs text-secondary">Módulos ya adquiridos como pago único.</p>
                    </div>
                </div>

                <?php if (!empty($tenantBillingLines) || !empty($tenantDirectPurchases)): ?>
                    <div class="mt-4 grid grid-cols-1 xl:grid-cols-2 gap-4">
                        <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                            <div class="flex items-center justify-between gap-3 mb-3">
                                <div>
                                    <p class="label-mono text-[10px] text-secondary">Recurrencia vigente</p>
                                    <h4 class="text-sm font-semibold text-primary uppercase">Líneas en cuota</h4>
                                </div>
                                <span class="label-mono text-[10px] text-secondary"><?php echo count($tenantBillingLines); ?> líneas</span>
                            </div>
                            <div class="space-y-3">
                                <?php if (empty($tenantBillingLines)): ?>
                                    <p class="label-mono text-[10px] text-secondary">Sin líneas recurrentes en el contrato.</p>
                                <?php else: ?>
                                    <?php foreach ($tenantBillingLines as $billingLine): ?>
                                        <?php
                                        $billingType = strtolower(trim((string) ($billingLine['billing_type'] ?? 'one_time')));
                                        $lineAmount = (int) ($billingLine['net_amount_cents'] ?? 0);
                                        ?>
                                        <div class="rounded-2xl border border-secondary/10 bg-surface px-3 py-3">
                                            <div class="flex items-start justify-between gap-3">
                                                <div class="min-w-0">
                                                    <p class="text-sm font-semibold text-primary"><?php echo s((string) ($billingLine['label'] ?? $billingLine['module_slug'] ?? 'Servicio')); ?></p>
                                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($billingLine['status_label'] ?? '')); ?></p>
                                                </div>
                                                <span class="label-mono text-[10px] text-primary whitespace-nowrap"><?php echo s($format_billing_amount($lineAmount, $billingType)); ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                            <div class="flex items-center justify-between gap-3 mb-3">
                                <div>
                                    <p class="label-mono text-[10px] text-secondary">Historial del tenant</p>
                                    <h4 class="text-sm font-semibold text-primary uppercase">Compras oficiales</h4>
                                </div>
                                <span class="label-mono text-[10px] text-secondary"><?php echo count($tenantDirectPurchases); ?> módulos</span>
                            </div>
                            <div class="space-y-3">
                                <?php if (empty($tenantDirectPurchases)): ?>
                                    <p class="label-mono text-[10px] text-secondary">Todavía no hay compras directas registradas desde este CRM.</p>
                                <?php else: ?>
                                    <?php foreach ($tenantDirectPurchases as $directPurchase): ?>
                                        <?php $directBillingType = strtolower(trim((string) ($directPurchase['billing_type'] ?? 'one_time'))); ?>
                                        <div class="rounded-2xl border border-secondary/10 bg-surface px-3 py-3">
                                            <div class="flex items-start justify-between gap-3">
                                                <div class="min-w-0">
                                                    <p class="text-sm font-semibold text-primary"><?php echo s((string) ($directPurchase['module_name'] ?? $directPurchase['module_slug'] ?? 'Módulo')); ?></p>
                                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($directPurchase['status_label'] ?? 'Activo')); ?></p>
                                                </div>
                                                <span class="label-mono text-[10px] text-primary whitespace-nowrap"><?php echo s($format_billing_amount((int) ($directPurchase['amount_cents'] ?? 0), $directBillingType)); ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($tenantInvoiceEvents)): ?>
                    <div class="mt-4 rounded-2xl border border-secondary/10 bg-white px-4 py-4">
                        <div class="flex items-center justify-between gap-3 mb-3">
                            <div>
                                <p class="label-mono text-[10px] text-secondary">Actividad reciente</p>
                                <h4 class="text-sm font-semibold text-primary uppercase">Últimos cobros</h4>
                            </div>
                        </div>
                        <div class="space-y-3">
                            <?php foreach (array_slice($tenantInvoiceEvents, 0, 4) as $invoiceEvent): ?>
                                <div class="rounded-2xl border border-secondary/10 bg-surface px-3 py-3 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-primary"><?php echo s((string) ($invoiceEvent['event_type_label'] ?? 'Evento Stripe')); ?></p>
                                        <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($invoiceEvent['created_at'] ?? '')); ?></p>
                                    </div>
                                    <span class="label-mono text-[10px] text-primary whitespace-nowrap"><?php echo s(number_format(((int) ($invoiceEvent['amount_cents'] ?? 0)) / 100, 2, ',', '.') . ' €'); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif ($store_view === 'gastos' && $tenantBillingError !== null && $tenantBillingError !== ''): ?>
            <div class="mb-4 rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4">
                <p class="label-mono text-[10px] text-amber-700">No se pudo cargar el resumen económico central: <?php echo s($tenantBillingError); ?></p>
            </div>
        <?php endif; ?>
        <?php if ($store_view === 'catalogo' && !(defined('MODULE_STORE_ENABLED') && MODULE_STORE_ENABLED)): ?>
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4">
                <p class="label-mono text-[10px] text-amber-700">Tienda deshabilitada en este entorno (`MODULE_STORE_ENABLED=0`).</p>
            </div>
        <?php elseif ($store_view === 'catalogo' && $storeError !== null): ?>
            <div class="rounded-2xl border border-red-500/30 bg-red-500/10 p-4">
                <p class="label-mono text-[10px] text-red-700"><?php echo s($storeError); ?></p>
            </div>
        <?php elseif ($store_view === 'catalogo' && !$storeCatalogLoaded): ?>
            <div class="rounded-2xl border border-secondary/20 bg-neutral/30 p-4">
                <p class="label-mono text-[10px] text-secondary">Cargando catálogo de tienda...</p>
            </div>
        <?php elseif ($store_view === 'catalogo' && empty($storeModules)): ?>
            <div class="rounded-2xl border border-secondary/20 bg-neutral/30 p-4">
                <p class="label-mono text-[10px] text-secondary">No hay módulos publicados para esta versión de CRM/PHP.</p>
            </div>
        <?php elseif ($store_view === 'catalogo'): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <?php foreach ($storeModules as $sm): ?>
                    <?php
                    $sSlug = strtolower(trim((string) ($sm['slug'] ?? '')));
                    $sName = trim((string) ($sm['name'] ?? $sSlug));
                    $sVersion = trim((string) ($sm['version'] ?? ''));
                    $sDesc = trim((string) ($sm['description'] ?? ''));
                    $sCover = trim((string) ($sm['cover_image_url'] ?? ''));
                    $installedLocal = isset($modulos_por_slug[$sSlug]) ? (bool) ($modulos_por_slug[$sSlug]['installed'] ?? false) : false;
                    $localVersion = isset($modulos_por_slug[$sSlug]) ? trim((string) ($modulos_por_slug[$sSlug]['version'] ?? '')) : '';
                    $hasUpdate = $installedLocal && $sVersion !== '' && $localVersion !== '' && version_compare($sVersion, $localVersion, '>');
                    ?>
                    <div class="overflow-hidden rounded-[1.25rem] border border-secondary/15 bg-neutral/20">
                        <?php if ($sCover !== ''): ?>
                            <img src="<?php echo s($sCover); ?>" alt="<?php echo s($sName); ?>" class="w-full h-40 object-cover">
                        <?php endif; ?>
                        <div class="p-4">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="text-base font-display font-bold text-primary uppercase"><?php echo s($sName); ?></h3>
                                <span class="label-mono text-[10px] text-secondary"><?php echo s($sVersion !== '' ? $sVersion : 'n/a'); ?></span>
                            </div>
                            <p class="mt-2 text-sm text-secondary"><?php echo s($sDesc); ?></p>
                            <div class="mt-4 flex items-center justify-between gap-2">
                                <span class="label-mono text-[10px] <?php echo $installedLocal ? ($hasUpdate ? 'text-amber-700' : 'text-emerald-700') : 'text-secondary'; ?>">
                                    <?php
                                    if (!$installedLocal) {
                                        echo 'DISPONIBLE';
                                    } elseif ($hasUpdate) {
                                        echo 'ACTUALIZACIÓN DISPONIBLE';
                                    } else {
                                        echo 'INSTALADO (AL DÍA)';
                                    }
                                    ?>
                                </span>
                                <?php if (!$installedLocal || $hasUpdate): ?>
                                    <form hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=install_from_store"
                                          hx-target="<?php echo s($modulos_hx_target); ?>"
                                          hx-swap="innerHTML"
                                          <?php if ($modulos_in_config_shell): ?>hx-push-url="<?php echo s($build_modules_admin_url(['modules_section' => 'tienda'])); ?>"<?php endif; ?>
                                          hx-indicator="#hx-global-loading">
                                        <input type="hidden" name="slug" value="<?php echo s($sSlug); ?>">
                                        <input type="hidden" name="version" value="<?php echo s($sVersion); ?>">
                                        <?php echo $render_section_state_inputs(); ?>
                                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">
                                            <?php echo $hasUpdate ? 'Actualizar' : 'Instalar'; ?>
                                        </button>
                                    </form>
                                <?php elseif ($installedLocal): ?>
                                    <span class="<?php echo ui_badge_classes('emerald', 'soft', 'md'); ?>">
                                        v<?php echo s($localVersion !== '' ? $localVersion : 'n/a'); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php elseif ($tenantBillingSummary === null && ($tenantBillingError === null || $tenantBillingError === '')): ?>
            <div class="rounded-2xl border border-secondary/20 bg-neutral/30 p-4">
                <p class="label-mono text-[10px] text-secondary">Todavía no hay resumen económico disponible para este tenant.</p>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($modulos_show_access): ?>
    <div id="modules-security-panel-access" role="tabpanel" aria-labelledby="modules-security-tab-access" data-core-pines-tabs-panel="1" data-security-panel="access" class="mt-8 overflow-hidden rounded-[1.5rem] border border-secondary/10 bg-surface shadow-[0_20px_50px_-34px_rgba(15,23,42,0.25)]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary">Módulo</th>
                        <?php foreach ($configurablePermissionGroups as $group): ?>
                            <?php $headerGroupId = (int) ($group['id'] ?? 0); ?>
                            <th class="px-4 py-4 label-mono text-secondary text-center"><?php echo s($group['name'] ?? 'Grupo'); ?><?php echo in_array($headerGroupId, $protectedAdminGroupIds, true) ? ' · protegido' : ''; ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($modules_with_access)): ?>
                        <tr>
                            <td colspan="<?php echo 1 + count($configurablePermissionGroups); ?>" class="px-6 py-10 text-center">
                                <p class="label-mono text-[10px] text-secondary">Sin datos de permisos.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($modules_with_access as $modulo): ?>
                            <?php
                            $slug = (string) ($modulo['slug'] ?? '');
                            $is_core = (bool) ($modulo['is_core'] ?? false);
                            $is_installed = $is_core || (bool) ($modulo['installed'] ?? false);
                            $group_access = is_array($modulo['group_access'] ?? null) ? $modulo['group_access'] : [];
                            ?>
                            <tr class="hover:bg-neutral/20 transition-all" data-security-installed="<?php echo $is_installed ? '1' : '0'; ?>">
                                <td class="px-6 py-4">
                                    <p class="font-semibold text-primary"><?php echo s($modulo['name'] ?? $slug); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s($slug); ?></p>
                                </td>
                                <?php foreach ($group_access as $access): ?>
                                    <?php
                                    $can_access = (bool) ($access['can_access'] ?? false);
                                    $group_id = (int) ($access['group_id'] ?? 0);
                                    ?>
                                    <?php if (!isset($permissionGroupIds[$group_id])): continue; endif; ?>
                                    <td class="px-4 py-4 text-center">
                                        <?php if (in_array($group_id, $protectedAdminGroupIds, true)): ?>
                                            <span class="<?php echo ui_badge_classes('amber', 'soft', 'sm'); ?>">Siempre permitido</span>
                                        <?php elseif ($is_core): ?>
                                            <span class="inline-flex rounded-xl px-2.5 py-1.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Fijo</span>
                                        <?php elseif (!$is_installed): ?>
                                            <span class="inline-flex rounded-xl px-2.5 py-1.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">No instalado</span>
                                        <?php else: ?>
                                            <form
                                                hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=toggle_access"
                                                hx-target="<?php echo $modulos_fast_permission_toggle ? 'this' : s($modulos_hx_target); ?>"
                                                hx-swap="<?php echo $modulos_fast_permission_toggle ? 'outerHTML' : 'innerHTML'; ?>"
                                                hx-indicator="#hx-global-loading"
                                                <?php if ($modulos_fast_permission_toggle): ?>data-config-spa-action="1" data-permission-toggle-fast="1"<?php elseif ($modulos_in_config_shell): ?>hx-sync="#config-seccion:replace" data-config-spa-action="1"<?php endif; ?>
                                                class="inline"
                                            >
                                                <input type="hidden" name="slug" value="<?php echo s($slug); ?>">
                                                <input type="hidden" name="group_id" value="<?php echo $group_id; ?>">
                                                <input type="hidden" name="can_access" value="<?php echo $can_access ? '0' : '1'; ?>">
                                                <button type="submit" data-permission-toggle-button="1" data-permission-toggle-next-label="<?php echo s($can_access ? 'Bloqueado' : 'Permitido'); ?>" data-permission-toggle-current-class="<?php echo s(ui_badge_classes($can_access ? 'emerald' : 'red', 'soft', 'sm')); ?>" data-permission-toggle-next-class="<?php echo s(ui_badge_classes($can_access ? 'red' : 'emerald', 'soft', 'sm')); ?>" class="transition-all <?php echo ui_badge_classes($can_access ? 'emerald' : 'red', 'soft', 'sm'); ?>">
                                                    <?php echo $can_access ? 'Permitido' : 'Bloqueado'; ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($modulos_show_permissions): ?>
    <div id="modules-security-panel-actions" role="tabpanel" aria-labelledby="modules-security-tab-actions" data-core-pines-tabs-panel="1" data-security-panel="actions" hidden class="mt-8 overflow-hidden rounded-[1.5rem] border border-secondary/10 bg-surface shadow-[0_20px_50px_-34px_rgba(15,23,42,0.25)]">
        <div class="p-6 space-y-6">
            <section class="rounded-[1.25rem] border border-tertiary/20 bg-tertiary/[0.04] p-4" aria-labelledby="permission-bulk-title">
                <div class="flex flex-col gap-2 md:flex-row md:items-start md:justify-between">
                    <div>
                        <p class="label-mono text-[10px] text-tertiary">Configuración rápida</p>
                        <h3 id="permission-bulk-title" class="mt-1 text-sm font-semibold text-primary">Aplicar permisos correctos a varios grupos</h3>
                        <p class="mt-1 text-xs text-secondary">Previsualiza el impacto antes de guardar; el detalle granular permanece disponible debajo.</p>
                    </div>
                </div>
                <form id="permission-bulk-form" method="post" hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=apply_permission_template" hx-target="<?php echo s($modulos_hx_target); ?>" hx-swap="innerHTML" hx-indicator="#hx-global-loading" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('permission-bulk-confirm-modal')"<?php if ($modulos_in_config_shell): ?> hx-sync="#config-seccion:replace" data-config-spa-action="1"<?php endif; ?> class="mt-4 grid grid-cols-1 gap-3 lg:grid-cols-4" data-permission-bulk-form>
                    <label class="block min-w-0">
                        <span class="label-mono text-[9px] text-secondary">Grupos destino</span>
                        <select name="group_ids[]" multiple size="4" data-core-select data-core-select-engine="native" class="mt-1 <?php echo ui_field_classes('select'); ?>" aria-label="Grupos destino">
                            <?php foreach ($editablePermissionGroups as $group): ?>
                                <?php $bulkGroupId = (int) ($group['id'] ?? 0); ?>
                                <option value="<?php echo $bulkGroupId; ?>" <?php echo in_array($bulkGroupId, $permission_bulk_group_ids, true) ? 'selected' : ''; ?>><?php echo s((string) ($group['name'] ?? 'Grupo')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="block min-w-0">
                        <span class="label-mono text-[9px] text-secondary">Plantilla</span>
                        <select name="permission_template" data-core-select data-core-select-engine="native" class="mt-1 <?php echo ui_field_classes('select'); ?>" data-permission-template>
                            <?php foreach ($permission_bulk_templates as $templateKey => $template): ?>
                                <option value="<?php echo s($templateKey); ?>" <?php echo $permission_bulk_template === $templateKey ? 'selected' : ''; ?>><?php echo s($template['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-[10px] text-secondary" data-permission-template-description></p>
                    </label>
                    <label class="block min-w-0" data-permission-source>
                        <span class="label-mono text-[9px] text-secondary">Grupo de origen</span>
                        <select name="source_group_id" data-core-select data-core-select-engine="native" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                            <option value="">Selecciona un grupo…</option>
                            <?php foreach ($configurablePermissionGroups as $group): ?>
                                <?php $sourceId = (int) ($group['id'] ?? 0); ?>
                                <option value="<?php echo $sourceId; ?>" <?php echo $permission_bulk_source_group_id === $sourceId ? 'selected' : ''; ?>><?php echo s((string) ($group['name'] ?? 'Grupo')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="flex items-end gap-2">
                        <button type="submit" name="bulk_mode" value="preview" class="inline-flex h-10 items-center justify-center rounded-xl border border-tertiary/35 bg-surface px-3 label-mono text-[10px] text-tertiary transition-colors hover:bg-tertiary/10 focus-visible:ring-2 focus-visible:ring-tertiary">Previsualizar</button>
                        <button type="button" class="<?php echo ui_button_classes('primary', 'md'); ?>" data-permission-apply-open>Aplicar</button>
                    </div>
                </form>
                <div id="permission-bulk-confirm-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="confirmation" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--confirmation">
                    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
                    <div class="core-pines-modal__viewport">
                        <section role="dialog" aria-modal="true" aria-labelledby="permission-bulk-confirm-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                            <header class="core-pines-modal__header">
                                <div>
                                    <p class="core-pines-modal__eyebrow">Seguridad · Permisos</p>
                                    <h3 id="permission-bulk-confirm-title" class="core-pines-modal__title">Confirmar aplicación masiva</h3>
                                    <p class="core-pines-modal__description">Revisa el alcance antes de cambiar los permisos actuales.</p>
                                </div>
                                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar confirmación">×</button>
                            </header>
                            <div class="core-pines-modal__body">
                                <p id="permission-bulk-confirm-message" class="text-sm text-primary">La plantilla seleccionada modificará los grupos indicados.</p>
                            </div>
                            <footer class="core-pines-modal__footer">
                                <button type="button" data-core-pines-modal-close="1" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                                <button type="submit" form="permission-bulk-form" name="bulk_mode" value="apply" class="<?php echo ui_button_classes('primary', 'md'); ?>">Confirmar aplicación</button>
                            </footer>
                        </section>
                    </div>
                </div>
                <?php if (isset($module_action_result) && is_array($module_action_result) && (array_key_exists('changes', $module_action_result) || !empty($module_action_result['error']))): ?>
                    <div class="mt-4 rounded-xl border <?php echo !empty($module_action_result['ok']) ? 'border-emerald-500/25 bg-emerald-500/5' : 'border-red-500/25 bg-red-500/5'; ?> p-3" aria-live="polite">
                        <p class="text-xs font-medium text-primary"><?php echo s((string) ($module_action_result['message'] ?? $module_action_result['error'] ?? 'Vista previa de permisos')); ?></p>
                        <?php foreach ((array) ($module_action_result['changes'] ?? []) as $change): ?>
                            <p class="mt-1 label-mono text-[10px] text-secondary"><?php echo s((string) ($change['group_name'] ?? 'Grupo')); ?>: +<?php echo (int) ($change['grant'] ?? 0); ?> / −<?php echo (int) ($change['revoke'] ?? 0); ?> acciones; +<?php echo (int) ($change['access_grant'] ?? 0); ?> / −<?php echo (int) ($change['access_revoke'] ?? 0); ?> módulos.</p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <nav class="rounded-[1.25rem] border border-neutral p-3 bg-surface">
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($modules_with_permissions as $modulePerm): ?>
                        <?php
                        $permSlug = (string) ($modulePerm['slug'] ?? '');
                        $permName = (string) ($modulePerm['name'] ?? $permSlug);
                        $permInstalled = (bool) ($modulePerm['installed'] ?? false);
                        ?>
                        <button type="button" data-perm-menu="<?php echo s($permSlug); ?>" data-security-installed="<?php echo $permInstalled || $permSlug === 'crm_core' ? '1' : '0'; ?>" aria-pressed="false" class="<?php echo ui_selectable_classes('row'); ?> rounded-xl border px-3 py-2 text-xs transition-all">
                            <?php echo s($permName); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </nav>

            <?php foreach ($modules_with_permissions as $modulePerm): ?>
                <?php
                $permSlug = (string) ($modulePerm['slug'] ?? '');
                $permName = (string) ($modulePerm['name'] ?? $permSlug);
                $permInstalled = (bool) ($modulePerm['installed'] ?? false);
                $permRows = is_array($modulePerm['permissions'] ?? null) ? $modulePerm['permissions'] : [];
                $corePermGroups = [];
                $corePermLabels = [
                    'dashboard' => 'Panel',
                    'clientes' => 'Clientes',
                    'prospectos' => 'Leads',
                    'tareas' => 'Tareas',
                    'calendario' => 'Calendario',
                    'notas' => 'Notas',
                    'tickets' => 'Tickets',
                    'usuarios' => 'Usuarios',
                    'grupos' => 'Grupos',
                    'media' => 'Medios',
                    'mensajes' => 'Campanas',
                    'perfil' => 'Perfil',
                    'spotlight' => 'Spotlight',
                    'configuracion' => 'Configuracion',
                    'configuracion_general' => 'Config. General',
                    'configuracion_campos' => 'Campos',
                    'configuracion_temas' => 'Temas',
                    'configuracion_modulos' => 'Modulos',
                    'configuracion_sidebar' => 'Sidebar',
                    'configuracion_seguridad' => 'Seguridad',
                    'configuracion_papelera' => 'Papelera',
                    'configuracion_portal_clientes' => 'Portal Clientes',
                    'configuracion_auditoria' => 'Auditoria',
                    'configuracion_usuarios' => 'Config. Usuarios',
                    'configuracion_grupos' => 'Config. Grupos',
                    'configuracion_prospectos_etiquetas' => 'Etiquetas Leads',
                    'configuracion_api' => 'API & Webhooks',
                    'configuracion_triggers' => 'Triggers',
                    'configuracion_pagos' => 'Pagos',
                    'payments' => 'Payments Core',
                    'solicitudes_datos' => 'RGPD',
                    'sidebar_menu' => 'Menu lateral',
                    'topbar_icons' => 'Topbar',
                ];
                if ($permSlug === 'crm_core') {
                    foreach ($permRows as $permRowForGroup) {
                        $rawKey = strtolower(trim((string) ($permRowForGroup['permission_key'] ?? '')));
                        if ($rawKey === '') {
                            continue;
                        }
                        $prefix = $rawKey;
                        $dotPos = strpos($rawKey, '.');
                        if ($dotPos !== false) {
                            $prefix = substr($rawKey, 0, $dotPos);
                        }
                        if (!isset($corePermGroups[$prefix])) {
                            $corePermGroups[$prefix] = 0;
                        }
                        $corePermGroups[$prefix]++;
                    }
                }
                ?>
                <div data-perm-section="<?php echo s($permSlug); ?>" data-security-installed="<?php echo $permInstalled || $permSlug === 'crm_core' ? '1' : '0'; ?>" class="overflow-hidden rounded-[1.25rem] border border-secondary/10">
                    <div class="px-4 py-3 bg-neutral/30 border-b border-secondary/10 flex items-center justify-between">
                        <p class="font-semibold text-primary"><?php echo s($permName); ?></p>
                        <span class="label-mono text-[9px] text-secondary"><?php echo s($permSlug); ?></span>
                    </div>
                    <?php if ($permSlug === 'crm_core' && !empty($corePermGroups)): ?>
                        <div class="px-4 py-3 border-b border-secondary/10 bg-neutral/10">
                            <p class="label-mono text-[9px] text-secondary mb-2">Dominios de permisos (core)</p>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach ($corePermGroups as $coreGroupKey => $coreGroupCount): ?>
                                    <?php $groupLabel = (string) ($corePermLabels[$coreGroupKey] ?? $coreGroupKey); ?>
                                    <button
                                        type="button"
                                        data-core-perm-menu="<?php echo s($coreGroupKey); ?>"
                                        aria-pressed="false"
                                        class="<?php echo ui_selectable_classes('chip'); ?> px-2.5 py-1 text-[10px] rounded border label-mono"
                                    >
                                        <?php echo s($groupLabel); ?> (<?php echo (int) $coreGroupCount; ?>)
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse min-w-[700px]">
                            <thead>
                                <tr class="bg-neutral/20 border-b border-secondary/10">
                                    <th class="px-4 py-3 label-mono text-secondary">Permiso</th>
                                    <?php foreach ($configurablePermissionGroups as $group): ?>
                                        <th class="px-3 py-3 label-mono text-secondary text-center"><?php echo s($group['name'] ?? 'Grupo'); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-secondary/10">
                                <?php if (empty($permRows)): ?>
                                    <tr>
                                        <td colspan="<?php echo 1 + count($configurablePermissionGroups); ?>" class="px-4 py-4">
                                            <span class="label-mono text-[9px] text-secondary">Sin permisos definidos.</span>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($permRows as $permRow): ?>
                                        <?php
                                        $permissionKey = (string) ($permRow['permission_key'] ?? '');
                                        $permissionGroupsForRow = is_array($permRow['groups'] ?? null) ? $permRow['groups'] : [];
                                        $permissionPrefix = strtolower(trim($permissionKey));
                                        $permissionDotPos = strpos($permissionPrefix, '.');
                                        if ($permissionDotPos !== false) {
                                            $permissionPrefix = substr($permissionPrefix, 0, $permissionDotPos);
                                        }
                                        $permissionActionKey = $permissionDotPos === false ? $permissionKey : substr($permissionKey, $permissionDotPos + 1);
                                        $permissionFriendlyLabel = crm_permission_action_label($permissionActionKey);
                                        $permissionDomainLabel = crm_permission_domain_label($permissionPrefix, $corePermLabels);
                                        ?>
                                        <tr <?php if ($permSlug === 'crm_core'): ?>data-core-perm-row="<?php echo s($permissionPrefix); ?>"<?php endif; ?>>
                                            <td class="px-4 py-3">
                                                <div class="flex flex-col gap-1">
                                                    <span class="text-sm font-medium text-primary"><?php echo s($permissionFriendlyLabel); ?> <span class="text-secondary">· <?php echo s($permissionDomainLabel); ?></span></span>
                                                    <span class="label-mono text-[9px] text-secondary" translate="no"><?php echo s($permissionKey); ?></span>
                                                </div>
                                            </td>
                                            <?php foreach ($permissionGroupsForRow as $permGroup): ?>
                                                <?php
                                                $groupId = (int) ($permGroup['group_id'] ?? 0);
                                                $allowed = (bool) ($permGroup['is_allowed'] ?? false);
                                                ?>
                                                <?php if (!isset($permissionGroupIds[$groupId])): continue; endif; ?>
                                                <td class="px-3 py-3 text-center">
                                                <?php if (in_array($groupId, $protectedAdminGroupIds, true)): ?>
                                                    <span class="<?php echo ui_badge_classes('amber', 'soft', 'sm'); ?>">Siempre permitido</span>
                                                <?php elseif (!$permInstalled && $permSlug !== 'crm_core'): ?>
                                                        <span class="inline-flex rounded-xl px-2.5 py-1.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">No instalado</span>
                                                    <?php else: ?>
                                                        <form
                                                            hx-post="router.php?view=<?php echo urlencode($modulos_action_view); ?>&action=toggle_permission"
                                                            hx-target="<?php echo $modulos_fast_permission_toggle ? 'this' : s($modulos_hx_target); ?>"
                                                            hx-swap="<?php echo $modulos_fast_permission_toggle ? 'outerHTML' : 'innerHTML'; ?>"
                                                            hx-indicator="#hx-global-loading"
                                                            <?php if ($modulos_fast_permission_toggle): ?>data-config-spa-action="1" data-permission-toggle-fast="1"<?php endif; ?>
                                                            class="inline"
                                                        >
                                                            <input type="hidden" name="slug" value="<?php echo s($permSlug); ?>">
                                                            <input type="hidden" name="group_id" value="<?php echo $groupId; ?>">
                                                            <input type="hidden" name="permission_key" value="<?php echo s($permissionKey); ?>">
                                                            <input type="hidden" name="is_allowed" value="<?php echo $allowed ? '0' : '1'; ?>">
                                                            <button type="submit" data-permission-toggle-button="1" data-permission-toggle-next-label="<?php echo s($allowed ? 'No' : 'Sí'); ?>" data-permission-toggle-current-class="<?php echo s(ui_badge_classes($allowed ? 'emerald' : 'red', 'soft', 'sm')); ?>" data-permission-toggle-next-class="<?php echo s(ui_badge_classes($allowed ? 'red' : 'emerald', 'soft', 'sm')); ?>" class="transition-all <?php echo ui_badge_classes($allowed ? 'emerald' : 'red', 'soft', 'sm'); ?>">
                                                                <?php echo $allowed ? 'Sí' : 'No'; ?>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($modulos_show_access && $modulos_show_permissions): ?>
    </div>
    <?php endif; ?>
</div>

<script>
(function () {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.requestAnimationFrame(() => window.CoreSelect.mount(document));
    }
    if (window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
        window.requestAnimationFrame(() => window.CoreFilePond.mount(document));
    }
    const showNotInstalledToggle = document.getElementById('security-show-not-installed');
    const showNotInstalledStorageKey = 'modulos_security_show_not_installed_v1';
    const applyNotInstalledVisibility = (showNotInstalled) => {
        const accessRows = Array.from(document.querySelectorAll('[data-security-panel="access"] [data-security-installed]'));
        const permMenus = Array.from(document.querySelectorAll('[data-perm-menu][data-security-installed]'));
        const permSections = Array.from(document.querySelectorAll('[data-perm-section][data-security-installed]'));
        accessRows.forEach((node) => {
            const installed = String(node.getAttribute('data-security-installed') || '1') === '1';
            node.classList.toggle('hidden-by-install', !installed && !showNotInstalled);
            node.classList.toggle('hidden', !installed && !showNotInstalled);
        });
        permMenus.forEach((node) => {
            const installed = String(node.getAttribute('data-security-installed') || '1') === '1';
            node.classList.toggle('hidden-by-install', !installed && !showNotInstalled);
            node.classList.toggle('hidden', !installed && !showNotInstalled);
        });
        permSections.forEach((node) => {
            const installed = String(node.getAttribute('data-security-installed') || '1') === '1';
            node.classList.toggle('hidden-by-install', !installed && !showNotInstalled);
            node.classList.toggle('hidden', !installed && !showNotInstalled);
        });
    };

    const permButtons = Array.from(document.querySelectorAll('[data-perm-menu]'));
    const permPanels = Array.from(document.querySelectorAll('[data-perm-section]'));
    const permStorageKey = 'modulos_permissions_section_v1';
    const showPermSection = (slug) => {
        if (!permPanels.length || !permButtons.length) return;
        const valid = permPanels
            .filter((node) => !node.classList.contains('hidden-by-install'))
            .map((node) => String(node.getAttribute('data-perm-section') || ''));
        if (!valid.length) return;
        const target = valid.includes(slug) ? slug : valid[0];
        permPanels.forEach((node) => {
            const own = String(node.getAttribute('data-perm-section') || '');
            const hiddenByInstall = node.classList.contains('hidden-by-install');
            node.classList.toggle('hidden', hiddenByInstall || own !== target);
        });
        permButtons.forEach((btn) => {
            const active = String(btn.getAttribute('data-perm-menu') || '') === target;
            // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        try { localStorage.setItem(permStorageKey, target); } catch (e) {}
    };
    permButtons.forEach((btn) => {
        btn.addEventListener('click', () => showPermSection(String(btn.getAttribute('data-perm-menu') || '')));
    });
    if (permPanels.length && permButtons.length) {
        let initialPermSection = String(permPanels[0].getAttribute('data-perm-section') || '');
        try {
            const saved = localStorage.getItem(permStorageKey);
            if (saved) initialPermSection = saved;
        } catch (e) {}
        showPermSection(initialPermSection);
    }

    if (showNotInstalledToggle) {
        let showNotInstalled = false;
        try {
            showNotInstalled = localStorage.getItem(showNotInstalledStorageKey) === '1';
        } catch (e) {}
        showNotInstalledToggle.checked = showNotInstalled;
        applyNotInstalledVisibility(showNotInstalled);
        showPermSection(String((localStorage.getItem(permStorageKey) || '')));
        showNotInstalledToggle.addEventListener('change', () => {
            const next = !!showNotInstalledToggle.checked;
            applyNotInstalledVisibility(next);
            showPermSection(String((localStorage.getItem(permStorageKey) || '')));
            try { localStorage.setItem(showNotInstalledStorageKey, next ? '1' : '0'); } catch (e) {}
        });
    } else {
        applyNotInstalledVisibility(false);
    }

    const corePermMenuButtons = Array.from(document.querySelectorAll('[data-core-perm-menu]'));
    const corePermRows = Array.from(document.querySelectorAll('[data-core-perm-row]'));
    const corePermStorageKey = 'modulos_core_permission_group_v1';
    const showCorePermGroup = (groupKey) => {
        if (!corePermMenuButtons.length || !corePermRows.length) return;
        const valid = Array.from(new Set(corePermRows.map((row) => String(row.getAttribute('data-core-perm-row') || ''))));
        const target = valid.includes(groupKey) ? groupKey : valid[0];
        corePermRows.forEach((row) => {
            const own = String(row.getAttribute('data-core-perm-row') || '');
            row.classList.toggle('hidden', own !== target);
        });
        corePermMenuButtons.forEach((btn) => {
            const active = String(btn.getAttribute('data-core-perm-menu') || '') === target;
            // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        try { localStorage.setItem(corePermStorageKey, target); } catch (e) {}
    };
    corePermMenuButtons.forEach((btn) => {
        btn.addEventListener('click', () => showCorePermGroup(String(btn.getAttribute('data-core-perm-menu') || '')));
    });
    if (corePermMenuButtons.length && corePermRows.length) {
        let initialCoreGroup = String(corePermRows[0].getAttribute('data-core-perm-row') || '');
        try {
            const savedCore = localStorage.getItem(corePermStorageKey);
            if (savedCore) initialCoreGroup = savedCore;
        } catch (e) {}
        showCorePermGroup(initialCoreGroup);
    }

    const permissionBulkForm = document.querySelector('[data-permission-bulk-form]');
    if (permissionBulkForm) {
        const templateSelect = permissionBulkForm.querySelector('[data-permission-template]');
        const sourceField = permissionBulkForm.querySelector('[data-permission-source]');
        const description = permissionBulkForm.querySelector('[data-permission-template-description]');
        const openConfirmButton = permissionBulkForm.querySelector('[data-permission-apply-open]');
        const confirmMessage = document.getElementById('permission-bulk-confirm-message');
        const templates = <?php echo json_encode($permission_bulk_templates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const updateBulkTemplate = () => {
            const key = String(templateSelect?.value || '');
            const template = templates[key] || {};
            if (description) description.textContent = String(template.description || '');
            if (sourceField) sourceField.classList.toggle('hidden', key !== 'copiar');
        };
        templateSelect?.addEventListener('change', updateBulkTemplate);
        updateBulkTemplate();
        openConfirmButton?.addEventListener('click', () => {
            const selected = permissionBulkForm.querySelectorAll('select[name="group_ids[]"] option:checked').length;
            if (!selected) {
                window.CorePines?.toast?.({ type: 'warning', message: 'Selecciona al menos un grupo destino.' });
                return;
            }
            if (confirmMessage) confirmMessage.textContent = `Se aplicará esta plantilla a ${selected} grupo(s). Los permisos actuales cambiarán.`;
            window.CorePines?.openModal?.('permission-bulk-confirm-modal', { initialFocus: '#permission-bulk-confirm-title' });
        });
    }

    const gridSortSelect = document.getElementById('modules-grid-sort');
    const gridColumnsBtn = document.getElementById('modules-grid-columns');
    const gridColumnsPanel = document.getElementById('modules-columns-panel');
    const gridBody = document.getElementById('modules-grid-body');
    const gridColToggles = Array.from(document.querySelectorAll('#modules-columns-panel [data-col-toggle]'));
    const gridViewSettingKey = 'modules_catalog_grid_view_v1';
    let gridPrefSaveTimer = null;
    if (!gridBody) return;

    const saveGridPrefs = () => {
        if (!window.fetch || !gridSortSelect) return;
        const payload = { sort: String(gridSortSelect.value || 'name_asc'), columns: {} };
        gridColToggles.forEach((checkbox) => {
            const key = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!key) return;
            payload.columns[key] = !!checkbox.checked;
        });
        fetch('actions/usuarios/save_setting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json; charset=UTF-8' },
            body: JSON.stringify({ key: gridViewSettingKey, value: JSON.stringify(payload) })
        }).catch(() => {});
    };
    const queueSaveGridPrefs = () => {
        if (gridPrefSaveTimer) window.clearTimeout(gridPrefSaveTimer);
        gridPrefSaveTimer = window.setTimeout(saveGridPrefs, 180);
    };
    const applyGridColumns = () => {
        gridColToggles.forEach((checkbox) => {
            const col = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!col) return;
            document.querySelectorAll(`[data-grid-col="${col}"]`).forEach((node) => node.classList.toggle('hidden', !checkbox.checked));
        });
    };
    const versionScore = (v) => {
        const m = String(v || '').match(/\d+/g);
        if (!m) return 0;
        const parts = m.slice(0, 4).map((x) => parseInt(x, 10) || 0);
        while (parts.length < 4) parts.push(0);
        return (parts[0] * 1e9) + (parts[1] * 1e6) + (parts[2] * 1e3) + parts[3];
    };
    const applyGridSort = () => {
        if (!gridSortSelect) return;
        const rows = Array.from(gridBody.querySelectorAll('tr[data-sort-name]'));
        const mode = String(gridSortSelect.value || 'name_asc');
        rows.sort((a, b) => {
            if (mode === 'status_asc') {
                const byStatus = String(a.dataset.sortStatus || '').localeCompare(String(b.dataset.sortStatus || ''));
                if (byStatus !== 0) return byStatus;
                return String(a.dataset.sortName || '').localeCompare(String(b.dataset.sortName || ''));
            }
            if (mode === 'version_desc') {
                const byVersion = versionScore(String(b.dataset.sortVersion || '')) - versionScore(String(a.dataset.sortVersion || ''));
                if (byVersion !== 0) return byVersion;
                return String(a.dataset.sortName || '').localeCompare(String(b.dataset.sortName || ''));
            }
            return String(a.dataset.sortName || '').localeCompare(String(b.dataset.sortName || ''));
        });
        rows.forEach((row) => gridBody.appendChild(row));
    };

    gridColumnsBtn?.addEventListener('click', () => gridColumnsPanel?.classList.toggle('hidden'));
    gridSortSelect?.addEventListener('change', () => { applyGridSort(); queueSaveGridPrefs(); });
    gridColToggles.forEach((checkbox) => checkbox.addEventListener('change', () => { applyGridColumns(); queueSaveGridPrefs(); }));
    applyGridColumns();
    applyGridSort();
})();
</script>
<script data-fragment-script="permission-toggle-fast-feedback">
(function () {
    if (!document.body || document.body.dataset.permissionToggleFastBound === '1') {
        return;
    }
    document.body.dataset.permissionToggleFastBound = '1';

    const getToggleForm = (element) => {
        if (!(element instanceof Element)) return null;
        const form = element.closest('form[data-permission-toggle-fast="1"]');
        return form instanceof HTMLFormElement ? form : null;
    };

    document.body.addEventListener('htmx:beforeRequest', (event) => {
        const form = getToggleForm(event && event.detail ? event.detail.elt : null);
        if (!form) return;
        const button = form.querySelector('[data-permission-toggle-button="1"]');
        if (!(button instanceof HTMLButtonElement)) return;
        button.dataset.permissionTogglePreviousLabel = String(button.textContent || '').trim();
        button.dataset.permissionTogglePreviousClass = String(button.className || '');
        const nextLabel = String(button.getAttribute('data-permission-toggle-next-label') || '').trim();
        const nextClass = String(button.getAttribute('data-permission-toggle-next-class') || '').trim();
        if (nextLabel !== '') button.textContent = nextLabel;
        if (nextClass !== '') button.className = 'transition-all ' + nextClass;
        button.disabled = true;
        form.dataset.permissionTogglePending = '1';
    });

    document.body.addEventListener('htmx:afterRequest', (event) => {
        const form = getToggleForm(event && event.detail ? event.detail.elt : null);
        if (!form) return;
        const button = form.querySelector('[data-permission-toggle-button="1"]');
        if (!(button instanceof HTMLButtonElement)) return;
        const detail = event && event.detail ? event.detail : {};
        const status = detail.xhr && typeof detail.xhr.status === 'number' ? detail.xhr.status : 200;
        const successful = detail.successful !== false && status >= 200 && status < 300;
        if (!successful) {
            const previousLabel = String(button.dataset.permissionTogglePreviousLabel || '').trim();
            const previousClass = String(button.dataset.permissionTogglePreviousClass || '').trim();
            if (previousLabel !== '') button.textContent = previousLabel;
            if (previousClass !== '') button.className = previousClass;
        } else {
            const previousLabel = String(button.dataset.permissionTogglePreviousLabel || '').trim();
            const currentClass = String(button.getAttribute('data-permission-toggle-current-class') || '').trim();
            const nextClass = String(button.getAttribute('data-permission-toggle-next-class') || '').trim();
            if (previousLabel !== '') button.setAttribute('data-permission-toggle-next-label', previousLabel);
            if (nextClass !== '') button.setAttribute('data-permission-toggle-current-class', nextClass);
            if (currentClass !== '') button.setAttribute('data-permission-toggle-next-class', currentClass);
        }
        button.disabled = false;
        delete button.dataset.permissionTogglePreviousLabel;
        delete button.dataset.permissionTogglePreviousClass;
        delete form.dataset.permissionTogglePending;
    });
})();
</script>
<script data-fragment-script="modules-config-url-sync">
(function () {
    const syncUrl = function (scope) {
        const root = scope instanceof HTMLElement
            ? (scope.matches('[data-modules-admin-url]') ? scope : scope.querySelector('[data-modules-admin-url]'))
            : document.querySelector('[data-modules-admin-url]');
        if (!(root instanceof HTMLElement)) {
            return;
        }
        const nextUrl = String(root.getAttribute('data-modules-admin-url') || '').trim();
        if (nextUrl === '' || !window.history || typeof window.history.replaceState !== 'function') {
            return;
        }
        const currentPath = window.location.pathname + window.location.search;
        if (currentPath === nextUrl) {
            return;
        }
        window.history.replaceState({}, '', nextUrl);
    };

    syncUrl(document);

    if (document.body.dataset.modulesConfigUrlSyncBound === '1') {
        return;
    }
    document.body.dataset.modulesConfigUrlSyncBound = '1';

    document.body.addEventListener('htmx:afterSwap', function (event) {
        const target = event && event.target ? event.target : null;
        if (!(target instanceof HTMLElement)) {
            return;
        }
        if (target.id !== 'config-seccion' && target.id !== 'main-content' && !target.querySelector('[data-modules-admin-url]')) {
            return;
        }
        syncUrl(target);
    });
})();
</script>
