<?php
/**
 * Gestión contextual de permisos para un único grupo.
 *
 * Esta vista consume las mismas matrices y endpoints que la matriz global;
 * solo cambia la proyección visual para trabajar con un grupo concreto.
 */

require_once __DIR__ . '/permission_language.php';

$group_permissions_id = (int) ($group_permissions_id ?? ($_REQUEST['group_id'] ?? 0));
$group_permissions_rows = is_array($groups ?? null) ? $groups : [];
$group_permissions_group = null;
foreach ($group_permissions_rows as $group_permissions_candidate) {
    if ((int) ($group_permissions_candidate['id'] ?? 0) === $group_permissions_id) {
        $group_permissions_group = $group_permissions_candidate;
        break;
    }
}

$group_permissions_name = trim((string) ($group_permissions_group['name'] ?? ''));
$group_permissions_is_clients = strtolower($group_permissions_name) === 'clientes';
$group_permissions_is_protected_admin = isset($gestor_modulos) && method_exists($gestor_modulos, 'esGrupoAdministradorProtegido')
    ? $gestor_modulos->esGrupoAdministradorProtegido($group_permissions_id)
    : in_array(strtolower($group_permissions_name), ['administrador', 'admin', 'administrator'], true);
$group_permissions_is_hx = strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true';
$group_permissions_is_config = !empty($grupos_is_config_mode);
$group_permissions_target = (string) ($grupos_hx_target ?? ($group_permissions_is_config ? '#config-seccion' : '#main-content'));
$group_permissions_can_edit = !empty($canManageGroupPermissions) && !$group_permissions_is_clients && !$group_permissions_is_protected_admin;
$group_permissions_return_query = $group_permissions_is_config
    ? ['view' => 'configuracion', 'section' => 'configuracion_grupos']
    : ['view' => 'grupos'];

if ($group_permissions_id > 0) {
    $group_permissions_return_query['group_id'] = $group_permissions_id;
    $group_permissions_return_query['mode'] = 'permissions';
}

$group_permissions_selected_slug = strtolower(trim((string) ($_REQUEST['permission_module'] ?? 'crm_core')));
$group_permissions_selected_domain = 'all';

if ($group_permissions_is_hx && function_exists('app_path') && $group_permissions_group !== null) {
    $group_permissions_push_query = $group_permissions_return_query;
    if ($group_permissions_selected_slug !== '') {
        $group_permissions_push_query['permission_module'] = $group_permissions_selected_slug;
    }
    if ($group_permissions_selected_domain !== '' && $group_permissions_selected_domain !== 'all') {
        $group_permissions_push_query['permission_domain'] = $group_permissions_selected_domain;
    }
    header('HX-Push-Url: ' . app_path('admin.php?' . http_build_query($group_permissions_push_query)));
}

if ($group_permissions_group === null): ?>
    <div class="rounded-[1.5rem] border border-red-500/25 bg-red-500/5 p-6" role="alert">
        <p class="label-mono text-[10px] text-red-700">No se encontró el grupo solicitado.</p>
        <button
            type="button"
            hx-get="router.php?view=<?php echo urlencode($grupos_action_view); ?><?php echo $group_permissions_is_config ? '&section=configuracion_grupos' : ''; ?>"
            hx-target="<?php echo s($group_permissions_target); ?>"
            hx-swap="innerHTML"
            class="<?php echo ui_button_classes('secondary', 'sm'); ?> mt-4"
        >Volver a grupos</button>
    </div>
    <?php return; ?>
<?php endif;

if ($group_permissions_is_clients): ?>
    <div class="rounded-[1.5rem] border border-amber-500/25 bg-amber-500/5 p-6" role="alert">
        <p class="label-mono text-[10px] text-amber-700">El grupo Clientes es técnico y no admite gestión manual de permisos.</p>
        <button
            type="button"
            hx-get="router.php?view=<?php echo urlencode($grupos_action_view); ?><?php echo $group_permissions_is_config ? '&section=configuracion_grupos' : ''; ?>"
            hx-target="<?php echo s($group_permissions_target); ?>"
            hx-swap="innerHTML"
            class="<?php echo ui_button_classes('secondary', 'sm'); ?> mt-4"
        >Volver a grupos</button>
    </div>
    <?php return; ?>
<?php endif;

$group_permissions_matrix = $gestor_modulos->obtenerMatrizPermisos();
$group_permissions_access_matrix = $gestor_modulos->obtenerMatrizAccesos();
$group_permissions_modules = is_array($group_permissions_matrix['modules'] ?? null) ? $group_permissions_matrix['modules'] : [];
$group_permissions_access_modules = is_array($group_permissions_access_matrix['modules'] ?? null) ? $group_permissions_access_matrix['modules'] : [];
$group_permissions_available_modules = array_values(array_filter($group_permissions_modules, static function (array $module): bool {
    return (bool) ($module['installed'] ?? false) || strtolower((string) ($module['slug'] ?? '')) === 'crm_core';
}));

$group_permissions_module_by_slug = [];
foreach ($group_permissions_available_modules as $group_permissions_module) {
    $group_permissions_module_by_slug[strtolower((string) ($group_permissions_module['slug'] ?? ''))] = $group_permissions_module;
}
if (!isset($group_permissions_module_by_slug[$group_permissions_selected_slug])) {
    $group_permissions_selected_slug = 'crm_core';
}
$group_permissions_selected_module = $group_permissions_module_by_slug[$group_permissions_selected_slug] ?? null;
$group_permissions_selected_installed = (bool) ($group_permissions_selected_module['installed'] ?? false);
$group_permissions_permission_rows = is_array($group_permissions_selected_module['permissions'] ?? null)
    ? $group_permissions_selected_module['permissions']
    : [];

$group_permissions_access_by_slug = [];
foreach ($group_permissions_access_modules as $group_permissions_access_module) {
    $group_permissions_access_by_slug[strtolower((string) ($group_permissions_access_module['slug'] ?? ''))] = $group_permissions_access_module;
}
$group_permissions_access_module = $group_permissions_access_by_slug[$group_permissions_selected_slug] ?? null;
$group_permissions_access_allowed = false;
foreach ((array) ($group_permissions_access_module['group_access'] ?? []) as $group_permissions_access_row) {
    if ((int) ($group_permissions_access_row['group_id'] ?? 0) === $group_permissions_id) {
        $group_permissions_access_allowed = (bool) ($group_permissions_access_row['can_access'] ?? false);
        break;
    }
}

$group_permissions_core_labels = [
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
    'mensajes' => 'Campañas',
    'perfil' => 'Perfil',
    'spotlight' => 'Spotlight',
    'configuracion' => 'Configuración',
    'configuracion_general' => 'Config. general',
    'configuracion_campos' => 'Campos',
    'configuracion_temas' => 'Temas',
    'configuracion_modulos' => 'Módulos',
    'configuracion_sidebar' => 'Sidebar',
    'configuracion_seguridad' => 'Seguridad',
    'configuracion_papelera' => 'Papelera',
    'configuracion_portal_clientes' => 'Portal clientes',
    'configuracion_auditoria' => 'Auditoría',
    'configuracion_usuarios' => 'Config. usuarios',
    'configuracion_grupos' => 'Config. grupos',
    'configuracion_prospectos_etiquetas' => 'Etiquetas leads',
    'configuracion_api' => 'API & Webhooks',
    'configuracion_triggers' => 'Automatizaciones',
    'configuracion_pagos' => 'Pagos',
    'payments' => 'Payments Core',
    'solicitudes_datos' => 'RGPD',
    'sidebar_menu' => 'Menú lateral',
    'topbar_icons' => 'Topbar',
];
$group_permissions_active_count = 0;
$group_permissions_domain_cards = [];
foreach ($group_permissions_permission_rows as $group_permissions_permission_row) {
    $group_permissions_key = strtolower(trim((string) ($group_permissions_permission_row['permission_key'] ?? '')));
    if ($group_permissions_key === '') {
        continue;
    }
    $group_permissions_dot = strpos($group_permissions_key, '.');
    $group_permissions_prefix = $group_permissions_dot === false ? $group_permissions_key : substr($group_permissions_key, 0, $group_permissions_dot);
    if (!isset($group_permissions_domain_cards[$group_permissions_prefix])) {
        $group_permissions_domain_cards[$group_permissions_prefix] = [
            'key' => $group_permissions_prefix,
            'label' => $group_permissions_selected_slug === 'crm_core'
                ? crm_permission_domain_label($group_permissions_prefix, $group_permissions_core_labels)
                : crm_permission_humanize($group_permissions_prefix),
            'total' => 0,
            'active' => 0,
            'search' => '',
        ];
    }
    $group_permissions_domain_cards[$group_permissions_prefix]['total']++;
    $group_permissions_domain_cards[$group_permissions_prefix]['search'] .= ' ' . $group_permissions_key;
    $group_permissions_allowed = false;
    foreach ((array) ($group_permissions_permission_row['groups'] ?? []) as $group_permissions_group_row) {
        if ((int) ($group_permissions_group_row['group_id'] ?? 0) === $group_permissions_id) {
            $group_permissions_allowed = (bool) ($group_permissions_group_row['is_allowed'] ?? false);
            break;
        }
    }
    if ($group_permissions_allowed) {
        $group_permissions_active_count++;
        if (isset($group_permissions_domain_cards[$group_permissions_prefix])) {
            $group_permissions_domain_cards[$group_permissions_prefix]['active']++;
        }
    }
}

$group_permissions_total_count = count($group_permissions_permission_rows);
$group_permissions_show_domain_overview = true;
$group_permissions_module_name = (string) ($group_permissions_selected_module['name'] ?? $group_permissions_selected_slug);
$group_permissions_module_is_ready = $group_permissions_selected_slug === 'crm_core' || $group_permissions_selected_installed;
$group_permissions_router_base = 'router.php?view=configuracion_modulos';
$group_permissions_back_url = 'router.php?view=' . urlencode($grupos_action_view) . ($group_permissions_is_config ? '&section=configuracion_grupos' : '');
$group_permissions_filter_section = $group_permissions_is_config ? '&section=configuracion_grupos' : '';
$group_permissions_refresh_query = [
    'view' => $grupos_action_view,
    'group_id' => $group_permissions_id,
    'mode' => 'permissions',
    'permission_module' => $group_permissions_selected_slug,
];
if ($group_permissions_is_config) {
    $group_permissions_refresh_query['section'] = 'configuracion_grupos';
}
$group_permissions_refresh_url = 'router.php?' . http_build_query($group_permissions_refresh_query);
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500" data-group-permissions-view="1" data-group-id="<?php echo $group_permissions_id; ?>" data-group-permissions-refresh-url="<?php echo s($group_permissions_refresh_url); ?>" data-group-permissions-target="<?php echo s($group_permissions_target); ?>">
    <?php if (isset($group_action_result) && is_array($group_action_result) && !empty($group_action_result['ok'])): ?>
        <div class="mb-5 rounded-xl border border-emerald-500/25 bg-emerald-500/5 px-4 py-3" data-action-feedback="1" data-feedback-type="success" aria-live="polite">
            <p class="label-mono text-[10px] text-emerald-700"><?php echo !empty($group_action_result['source_group_name']) ? 'Permisos restablecidos a la configuración inicial de ' . s((string) $group_action_result['source_group_name']) . '.' : 'Grupo creado correctamente. Revisa ahora sus permisos.'; ?></p>
        </div>
    <?php elseif (isset($group_action_result) && is_array($group_action_result) && !empty($group_action_result['error'])): ?>
        <div class="mb-5 rounded-xl border border-red-500/25 bg-red-500/5 px-4 py-3" data-action-feedback="1" data-feedback-type="error" aria-live="assertive">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $group_action_result['error']); ?></p>
        </div>
    <?php endif; ?>

    <div class="admin-shell-card mb-5 rounded-[1.75rem] border border-tertiary/15 bg-surface/95 p-6 shadow-[0_18px_48px_-32px_rgba(15,23,42,0.32)]">
        <div class="flex flex-col gap-5 xl:flex-row xl:items-end xl:justify-between">
        <div>
            <button
                type="button"
                hx-get="<?php echo s($group_permissions_back_url); ?>"
                hx-target="<?php echo s($group_permissions_target); ?>"
                hx-swap="innerHTML"
                hx-push-url="<?php echo s($group_permissions_is_config ? 'admin.php?view=configuracion&section=configuracion_grupos' : 'admin.php?view=grupos'); ?>"
                class="<?php echo ui_button_classes('secondary', 'sm'); ?> mb-3"
            >← Volver a grupos</button>
            <p class="label-mono text-[10px] text-tertiary">Gestión contextual de permisos</p>
            <h2 class="mt-1 text-3xl font-display font-bold tracking-tight text-primary uppercase"><?php echo s($group_permissions_name); ?></h2>
            <p class="mt-2 max-w-2xl text-sm text-secondary"><?php echo $group_permissions_is_protected_admin ? 'Plantilla protegida del sistema: acceso total y solo lectura. Puedes usarla como origen al crear otros grupos.' : 'Configura este grupo sin recorrer la matriz completa. Los cambios se reflejan también en la matriz comparativa.'; ?></p>
        </div>
        <div class="flex flex-col gap-3 xl:min-w-[25rem] xl:items-end">
            <?php if ($group_permissions_is_protected_admin): ?>
                <span class="<?php echo ui_badge_classes('amber', 'soft', 'sm', true); ?>">Acceso total · solo lectura</span>
            <?php elseif ($group_permissions_can_edit): ?>
                <form
                    hx-post="router.php?view=<?php echo urlencode($grupos_action_view); ?><?php echo $group_permissions_is_config ? '&section=configuracion_grupos' : ''; ?>&action=reset_permissions"
                    hx-target="<?php echo s($group_permissions_target); ?>"
                    hx-swap="innerHTML"
                    hx-confirm="¿Restablecer los permisos de este grupo a su configuración inicial? Se perderán los cambios actuales."
                    class="inline-flex"
                >
                    <input type="hidden" name="id" value="<?php echo $group_permissions_id; ?>">
                    <input type="hidden" name="return_to_permissions" value="1">
                    <input type="hidden" name="permission_module" value="<?php echo s($group_permissions_selected_slug); ?>">
                    <input type="hidden" name="permission_domain" value="<?php echo s($group_permissions_selected_domain); ?>">
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Restablecer permisos iniciales</button>
                </form>
            <?php endif; ?>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <div class="rounded-xl border border-secondary/10 bg-surface px-3 py-2">
                <p class="label-mono text-[9px] text-secondary">Módulo</p>
                <p class="mt-1 text-sm font-semibold text-primary"><?php echo s($group_permissions_module_name); ?></p>
            </div>
            <div class="rounded-xl border border-secondary/10 bg-surface px-3 py-2">
                <p class="label-mono text-[9px] text-secondary">Activos</p>
                <p class="mt-1 text-sm font-semibold text-primary tabular-nums"><?php echo $group_permissions_active_count; ?>/<?php echo $group_permissions_total_count; ?></p>
            </div>
            <div class="rounded-xl border border-secondary/10 bg-surface px-3 py-2 col-span-2 sm:col-span-1">
                <p class="label-mono text-[9px] text-secondary">Grupo</p>
                <p class="mt-1 truncate text-sm font-semibold text-primary"><?php echo s($group_permissions_name); ?></p>
            </div>
        </div>
        </div>
        </div>
    </div>

    <form
        method="get"
        hx-get="router.php?view=<?php echo urlencode($grupos_action_view); ?><?php echo $group_permissions_filter_section; ?>&mode=permissions&group_id=<?php echo $group_permissions_id; ?>"
        hx-trigger="change"
        hx-target="<?php echo s($group_permissions_target); ?>"
        hx-swap="innerHTML"
        hx-push-url="true"
        class="mb-5 rounded-[1.5rem] border border-tertiary/20 bg-tertiary/[0.04] p-4"
        aria-label="Filtros de permisos del grupo"
    >
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-12 lg:items-end">
            <label class="block min-w-0 md:col-span-4">
                <span class="label-mono text-[9px] text-secondary">Módulo</span>
                <select name="permission_module" data-core-select data-core-select-search="false" data-core-select-placeholder="Módulo" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <optgroup label="Núcleo CRM">
                        <?php foreach ($group_permissions_available_modules as $group_permissions_option_module): ?>
                            <?php if (strtolower((string) ($group_permissions_option_module['slug'] ?? '')) !== 'crm_core') { continue; } ?>
                            <option value="crm_core"<?php echo $group_permissions_selected_slug === 'crm_core' ? ' selected' : ''; ?>>Núcleo CRM</option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="Módulos instalados">
                        <?php foreach ($group_permissions_available_modules as $group_permissions_option_module): ?>
                            <?php $group_permissions_option_slug = strtolower((string) ($group_permissions_option_module['slug'] ?? '')); ?>
                            <?php if ($group_permissions_option_slug === 'crm_core') { continue; } ?>
                            <option value="<?php echo s($group_permissions_option_slug); ?>"<?php echo $group_permissions_selected_slug === $group_permissions_option_slug ? ' selected' : ''; ?>><?php echo s((string) ($group_permissions_option_module['name'] ?? $group_permissions_option_slug)); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </label>
            <label class="block min-w-0 md:col-span-4">
                <span class="label-mono text-[9px] text-secondary">Buscar acción</span>
                <input type="search" data-group-permissions-search name="permission_search" autocomplete="off" placeholder="Buscar acción…" class="mt-1 <?php echo ui_field_classes('text'); ?>">
            </label>
            <div class="flex min-h-[2.75rem] items-center rounded-xl border border-secondary/10 bg-surface/70 px-3 py-2.5 md:col-span-4">
                <p class="text-xs leading-5 text-secondary">Selecciona una tarjeta de área para abrir todos sus permisos.</p>
            </div>
        </div>
    </form>

    <section class="mb-5 rounded-[1.25rem] border border-secondary/10 bg-surface p-5 shadow-[0_20px_50px_-34px_rgba(15,23,42,0.25)]" aria-labelledby="group-module-access-title">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="label-mono text-[10px] text-tertiary">Acceso al módulo</p>
                <h3 id="group-module-access-title" class="mt-1 text-lg font-semibold text-primary"><?php echo s($group_permissions_module_name); ?></h3>
            </div>
            <?php if ($group_permissions_module_is_ready && $group_permissions_access_module !== null && $group_permissions_can_edit): ?>
                <form
                    hx-post="<?php echo s($group_permissions_router_base); ?>&action=toggle_access"
                    hx-target="this"
                    hx-swap="outerHTML"
                    hx-indicator="#hx-global-loading"
                    data-config-spa-action="1"
                    data-permission-toggle-fast="1"
                    class="inline"
                >
                    <input type="hidden" name="slug" value="<?php echo s($group_permissions_selected_slug); ?>">
                    <input type="hidden" name="group_id" value="<?php echo $group_permissions_id; ?>">
                    <input type="hidden" name="can_access" value="<?php echo $group_permissions_access_allowed ? '0' : '1'; ?>">
                    <button type="submit" data-permission-toggle-button="1" data-permission-toggle-next-label="<?php echo s($group_permissions_access_allowed ? 'Bloqueado' : 'Permitido'); ?>" data-permission-toggle-current-class="<?php echo s(ui_badge_classes($group_permissions_access_allowed ? 'emerald' : 'red', 'soft', 'sm')); ?>" data-permission-toggle-next-class="<?php echo s(ui_badge_classes($group_permissions_access_allowed ? 'red' : 'emerald', 'soft', 'sm')); ?>" class="transition-all <?php echo s(ui_badge_classes($group_permissions_access_allowed ? 'emerald' : 'red', 'soft', 'sm')); ?>">
                        <?php echo $group_permissions_access_allowed ? 'Permitido' : 'Bloqueado'; ?>
                    </button>
                </form>
            <?php elseif ($group_permissions_module_is_ready && $group_permissions_access_module !== null): ?>
                <span class="rounded-xl px-3 py-2 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Solo lectura</span>
            <?php else: ?>
                <span class="rounded-xl px-3 py-2 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Módulo no instalado</span>
            <?php endif; ?>
        </div>
    </section>

    <section class="overflow-hidden rounded-[1.25rem] border border-secondary/10 bg-surface shadow-[0_20px_50px_-34px_rgba(15,23,42,0.25)]" aria-labelledby="group-actions-title">
        <div class="flex flex-col gap-2 border-b border-secondary/10 bg-neutral/20 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="label-mono text-[10px] text-secondary">Permisos por acción</p>
                <h3 id="group-actions-title" class="mt-1 text-lg font-semibold text-primary"><?php echo $group_permissions_show_domain_overview ? 'Elige un área para gestionar' : 'Acciones de ' . s($group_permissions_name); ?></h3>
            </div>
            <span class="label-mono text-[9px] text-secondary"><?php echo $group_permissions_show_domain_overview ? 'Selecciona un área para editar sus permisos' : 'Pulsa una acción para editar el área completa'; ?></span>
        </div>
        <?php if (!$group_permissions_module_is_ready): ?>
            <div class="p-6"><p class="text-sm text-secondary">Este módulo todavía no está instalado.</p></div>
        <?php else: ?>
            <div class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2 xl:grid-cols-3">
                <?php foreach ($group_permissions_domain_cards as $group_permissions_domain_card): ?>
                    <?php
                    $group_permissions_domain_query = [
                        'view' => $grupos_action_view,
                        'modal' => 'permission_editor',
                        'group_id' => $group_permissions_id,
                        'permission_module' => $group_permissions_selected_slug,
                        'permission_domain' => $group_permissions_domain_card['key'],
                    ];
                    if ($group_permissions_is_config) {
                        $group_permissions_domain_query['section'] = 'configuracion_grupos';
                    }
                    $group_permissions_domain_router_url = 'router.php?' . http_build_query($group_permissions_domain_query);
                    ?>
                    <button
                        type="button"
                        data-group-permission-domain-card="1"
                        data-permission-search="<?php echo s($group_permissions_domain_card['label'] . ' ' . $group_permissions_domain_card['search']); ?>"
                        hx-get="<?php echo s($group_permissions_domain_router_url); ?>"
                        hx-target="#group-permission-modal-container"
                        hx-swap="innerHTML"
                        hx-indicator="#hx-global-loading"
                        class="group flex min-h-[7.5rem] flex-col justify-between rounded-2xl border border-secondary/10 bg-neutral/20 p-4 text-left transition hover:border-tertiary/35 hover:bg-tertiary/[0.04] focus-visible:ring-2 focus-visible:ring-tertiary"
                    >
                        <span class="flex items-start justify-between gap-3">
                            <span class="text-base font-semibold text-primary"><?php echo s($group_permissions_domain_card['label']); ?></span>
                            <span class="rounded-full px-2 py-1 label-mono text-[9px] tabular-nums <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo (int) $group_permissions_domain_card['total']; ?></span>
                        </span>
                        <span class="mt-4 flex items-center justify-between gap-2">
                            <span class="text-xs text-secondary"><?php echo (int) $group_permissions_domain_card['active']; ?> activas</span>
                            <span class="label-mono text-[9px] font-semibold text-tertiary">Editar permisos →</span>
                        </span>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<script data-fragment-script="grupo-permisos-filtros">
(function () {
    const root = document.querySelector('[data-group-permissions-view="1"]');
    if (!root) return;
    if (document.body.dataset.groupPermissionsUpdatedBound !== '1') {
        document.body.dataset.groupPermissionsUpdatedBound = '1';
        document.body.addEventListener('groupPermissionsUpdated', function () {
            const currentRoot = document.querySelector('[data-group-permissions-view="1"]');
            const refreshUrl = currentRoot?.dataset.groupPermissionsRefreshUrl;
            const target = currentRoot?.dataset.groupPermissionsTarget;
            if (!refreshUrl || !target || !window.htmx) return;
            window.htmx.ajax('GET', refreshUrl, { target, swap: 'innerHTML' });
        });
    }
    if (root.dataset.groupPermissionsBound === '1') return;
    root.dataset.groupPermissionsBound = '1';
    const input = root.querySelector('[data-group-permissions-search]');
    const domainCards = Array.from(root.querySelectorAll('[data-group-permission-domain-card="1"]'));
    if (!input || !domainCards.length) return;
    input.addEventListener('input', function () {
        const query = String(input.value || '').trim().toLowerCase();
        domainCards.forEach(function (card) {
            const haystack = String(card.getAttribute('data-permission-search') || '').toLowerCase();
            card.classList.toggle('hidden', query !== '' && !haystack.includes(query));
        });
    });
})();
</script>
