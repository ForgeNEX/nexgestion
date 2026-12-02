<?php
/**
 * Navegación compartida del espacio de configuración.
 *
 * Expone únicamente las secciones administrativas a las que el grupo actual
 * tiene acceso, tanto para el rail de escritorio como para el drawer móvil.
 */

$admin_settings_config_mounts = [];
if (isset($gestor_modulos) && method_exists($gestor_modulos, 'obtenerMontajes')) {
    $admin_settings_config_mounts = $gestor_modulos->obtenerMontajes('admin.settings.modules', isset($current_group_id) ? (int) $current_group_id : null);
}

$admin_settings_modules_access = false;
$admin_settings_agents_access = false;
$admin_settings_api_access = false;
if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
    $admin_settings_modules_access = $gestor_modulos->tienePermiso('crm_core', 'configuracion_modulos.ver', isset($current_group_id) ? (int) $current_group_id : null);
    $admin_settings_agents_access =
        $gestor_modulos->tienePermiso('crm_core', 'configuracion_agentes.ver', isset($current_group_id) ? (int) $current_group_id : null)
        || $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver', isset($current_group_id) ? (int) $current_group_id : null);
    foreach (['ver', 'ver_general', 'ver_keys', 'ver_webhooks', 'ver_inbound', 'ver_salud', 'ver_referencia'] as $api_permission) {
        if ($gestor_modulos->tienePermiso('crm_core', 'configuracion_api.' . $api_permission, isset($current_group_id) ? (int) $current_group_id : null)) {
            $admin_settings_api_access = true;
            break;
        }
    }
}

require_once __DIR__ . '/../../src/UI/AdminSettingsCatalog.php';

/*
 * Las secciones ya no se declaran aqui: viven en `AdminSettingsCatalog`, que
 * ademas les pone grupo, icono, resumen y palabras de busqueda. Este partial
 * conserva lo suyo -resolver permisos y publicar la lista visible-, y la
 * forma de `$admin_settings_entries_visibles` no cambia, de modo que
 * `views/sidebar_admin_menu.php` sigue leyendola igual.
 */
$admin_settings_entries = \App\UI\AdminSettingsCatalog::entries();
$admin_settings_hidden_views = [];
if (isset($gestor_modulos) && method_exists($gestor_modulos, 'obtenerVistasOcultasSidebar')) {
    $admin_settings_hidden_views = $gestor_modulos->obtenerVistasOcultasSidebar();
}

$admin_settings_entries_visibles = [];
foreach ($admin_settings_entries as $entry) {
    $entryView = strtolower(trim((string) ($entry['view'] ?? '')));
    if ($entryView !== '' && isset($admin_settings_hidden_views[$entryView])) {
        continue;
    }
    $canView = true;
    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
        if ((string) ($entry['view'] ?? '') === 'configuracion_modulos') {
            $canView = $admin_settings_modules_access;
        } elseif ((string) ($entry['view'] ?? '') === 'configuracion_agentes') {
            $canView = $admin_settings_agents_access;
        } elseif ((string) ($entry['view'] ?? '') === 'configuracion_api') {
            $canView = $admin_settings_api_access;
        } else {
            $canView = $gestor_modulos->tienePermiso('crm_core', (string) ($entry['permission'] ?? ''), isset($current_group_id) ? (int) $current_group_id : null);
        }
    }
    if ($canView) {
        $admin_settings_entries_visibles[] = $entry;
    }
}

// Los mismos datos, agrupados para el hub. El menu del sidebar sigue usando la
// lista plana: agrupar es una decision de RENDER, no del catalogo.
$admin_settings_groups_visibles = \App\UI\AdminSettingsCatalog::groupVisible($admin_settings_entries_visibles);
