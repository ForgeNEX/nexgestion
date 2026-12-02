<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/sidebar_menu.php - Menú lateral dinámico por módulos activos/permisos

if (!isset($gestor_modulos)) {
    require_once __DIR__ . '/../db.php';
    $gestor_modulos = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__));
}

if (!isset($current_group_id)) {
    $current_group_id = isset($current_user['group_id']) ? (int) $current_user['group_id'] : null;
}

$menu_modular = $gestor_modulos->obtenerNavegacionMovil($current_group_id);
$sidebar_mounts = $gestor_modulos->obtenerMontajes('sidebar.main', $current_group_id);
$iconos_menu = $gestor_modulos->obtenerCatalogoIconosSidebar();
$default_icon = $iconos_menu['file'] ?? '';

$menu_modular = array_values(array_filter($menu_modular, static function (array $entry): bool {
    $viewId = strtolower(trim((string) ($entry['view'] ?? '')));
    $title = strtolower(trim((string) ($entry['title'] ?? '')));
    $url = strtolower(trim((string) ($entry['url'] ?? '')));

    if ($viewId === 'labs' || $viewId === 'laboratorios') {
        return false;
    }

    if ($title === 'laboratorios' || $title === 'laboratorio') {
        return false;
    }

    if (str_contains($url, 'view=labs') || str_contains($url, 'view=laboratorios')) {
        return false;
    }

    return true;
}));

// CRMUI-061: "oculto" es ORGANIZACION DE MENU, no un permiso. La entrada deja
// de pintarse en el lateral, pero su ruta, su permiso y su acceso por URL
// siguen exactamente igual. Una configuracion guardada antes de este campo no
// trae la clave, asi que sigue siendo visible.
$menu_modular = array_values(array_filter($menu_modular, static function (array $entry): bool {
    return empty($entry['hidden']);
}));

$sidebar_mounts = array_values(array_filter($sidebar_mounts, static function (array $mount): bool {
    $mountId = strtolower(trim((string) ($mount['id'] ?? '')));
    $title = strtolower(trim((string) ($mount['title'] ?? '')));
    $path = strtolower(trim((string) ($mount['path'] ?? '')));

    if ($mountId === 'labs' || $mountId === 'laboratorios') {
        return false;
    }

    if ($title === 'laboratorios' || $title === 'laboratorio') {
        return false;
    }

    if (str_contains($path, '\\labs\\') || str_contains($path, '/labs/') || str_contains($path, '\\laboratorios\\') || str_contains($path, '/laboratorios/')) {
        return false;
    }

    return true;
}));

$config_permission_keys = [
    'configuracion_general.ver',
    'configuracion_campos.ver',
    'configuracion_temas.ver',
    'configuracion_modulos.ver',
    'configuracion_sidebar.ver',
    'configuracion_seguridad.ver',
    'configuracion_papelera.ver',
    'configuracion_portal_clientes.ver',
    'configuracion_auditoria.ver',
    'configuracion_usuarios.ver',
    'configuracion_grupos.ver',
    'configuracion_api.ver',
    'configuracion_api.ver_general',
    'configuracion_api.ver_keys',
    'configuracion_api.ver_webhooks',
    'configuracion_api.ver_inbound',
    'configuracion_api.ver_salud',
    'configuracion_api.ver_referencia',
    'configuracion_pagos.ver',
    'configuracion_triggers.ver',
    'solicitudes_datos.ver',
];
$can_view_config = false;
$can_view_modules_config = false;
$can_view_extractions = false;
if (method_exists($gestor_modulos, 'tienePermiso')) {
    foreach ($config_permission_keys as $permKey) {
        if ($gestor_modulos->tienePermiso('crm_core', $permKey, $current_group_id)) {
            $can_view_config = true;
            break;
        }
    }
    $can_view_modules_config = $gestor_modulos->tienePermiso('crm_core', 'configuracion_modulos.ver', $current_group_id);
}
if (method_exists($gestor_modulos, 'tienePermisoVista')) {
    $can_view_extractions = $gestor_modulos->tienePermisoVista('extracciones', $current_group_id);
}
$sidebar_core_default_order = [
    'dashboard' => 10,
    'clientes' => 20,
    'prospectos' => 30,
    'extracciones' => 35,
    'calendario' => 40,
    'tareas' => 50,
    'knowledge' => 55,
    'formularios_submissions' => 57,
    'notas' => 60,
    'correo' => 65,
    'whiteboards' => 70,
    'tickets' => 80,
    'media' => 90,
    'intranet' => 100,
    'gestion' => 110,
    'propuestas_presupuestos' => 111,
];

$menu_by_parent = [];
$menu_index = [];
foreach ($menu_modular as $idx => $entry) {
    $viewId = (string) ($entry['view'] ?? '');
    if ($viewId === '') {
        continue;
    }
    $menu_modular[$idx]['_seq'] = $idx;
    $menu_index[$viewId] = true;
}

foreach ($menu_modular as $entry) {
    $viewId = (string) ($entry['view'] ?? '');
    if ($viewId === '') {
        continue;
    }
    $parentView = strtolower(trim((string) ($entry['parent_view'] ?? '')));
    if ($parentView === '' || !isset($menu_index[$parentView]) || $parentView === $viewId) {
        $parentView = '';
    }
    if (!isset($menu_by_parent[$parentView])) {
        $menu_by_parent[$parentView] = [];
    }
    $menu_by_parent[$parentView][] = $entry;
}

$renderSidebarNodes = function (string $parentView = '', int $level = 0) use (&$renderSidebarNodes, $menu_by_parent, $iconos_menu, $default_icon, $sidebar_core_default_order): void {
    $entries = $menu_by_parent[$parentView] ?? [];
    if ($level === 0 && !empty($entries)) {
        usort($entries, static function (array $a, array $b) use ($sidebar_core_default_order): int {
            $va = (string) ($a['view'] ?? '');
            $vb = (string) ($b['view'] ?? '');
            $ra = $sidebar_core_default_order[$va] ?? null;
            $rb = $sidebar_core_default_order[$vb] ?? null;
            if ($ra !== null && $rb !== null) return $ra <=> $rb;
            if ($ra !== null) return -1;
            if ($rb !== null) return 1;
            return ((int) ($a['_seq'] ?? 0)) <=> ((int) ($b['_seq'] ?? 0));
        });
    }
    foreach ($entries as $entry) {
        $viewId = (string) ($entry['view'] ?? '');
        $title = (string) ($entry['title'] ?? $viewId);
        if ($viewId === '') {
            continue;
        }
        $entryUrl = trim((string) ($entry['url'] ?? ''));
        if ($entryUrl === '') {
            $entryUrl = 'router.php?view=' . urlencode($viewId);
        }
        $presentation = is_array($entry['presentation'] ?? null) ? $entry['presentation'] : [];
        $opensFloatingView = (($presentation['open'] ?? '') === 'floating_modal');
        $floatingTitle = trim((string) ($presentation['modal_title'] ?? $title));
        $children = $menu_by_parent[$viewId] ?? [];
        $hasChildren = !empty($children);
        $iconKey = strtolower(trim((string) ($entry['icon_key'] ?? '')));
        $icon = $iconos_menu[$iconKey] ?? $default_icon;
        $extraIndentPx = $level > 0 ? $level * 12 : 0;
        ?>
        <div x-data="{ openGroup: true }" class="nxg-rail__node space-y-1">
            <div class="nxg-rail__row flex items-center gap-1">
                <a
                    <?php if ($opensFloatingView): ?>
                    href="<?php echo s(str_starts_with($entryUrl, 'router.php?') ? ('admin.php?' . substr($entryUrl, strlen('router.php?'))) : $entryUrl); ?>"
                    <?php endif; ?>
                    hx-get="<?php echo s($entryUrl); ?>"
                    hx-target="#main-content"
                    hx-sync="#main-content:replace"
                    hx-push-url="<?php echo $entryUrl === '#' ? 'false' : s(str_starts_with($entryUrl, 'router.php?') ? ('admin.php?' . substr($entryUrl, strlen('router.php?'))) : $entryUrl); ?>"
                    @click="sidebarOpen = false"
                    data-view-id="<?php echo s($viewId); ?>"
                    data-view-title="<?php echo s($title); ?>"
                    title="<?php echo s($title); ?>"
                    <?php if ($opensFloatingView): ?>
                    data-core-floating-view
                    data-core-floating-view-url="<?php echo s($entryUrl . (str_contains($entryUrl, '?') ? '&' : '?') . 'modal=1'); ?>"
                    data-core-floating-view-title="<?php echo s($floatingTitle); ?>"
                    <?php endif; ?>
                    class="nxg-rail__link group flex items-center gap-3 px-3 py-2 rounded-md hover:bg-neutral text-primary font-medium cursor-pointer transition-all border border-transparent hover:border-secondary/10 flex-1"
                    <?php if ($entryUrl === '#'): ?>
                    <?php /* Nodo organizador sin destino propio. Con el carril colapsado
                       no hay sitio para desplegar hijos en 96 px, asi que pulsarlo
                       EXPANDE el carril y su grupo -abierto por defecto- queda a la
                       vista. El guardia de anchura evita que el cajon movil, que
                       comparte este markup, toque la preferencia de escritorio. */ ?>
                    @click.prevent="(window.innerWidth >= 1024 && sidebarCollapsed) ? toggleSidebarCollapse() : (openGroup = !openGroup)"
                    <?php endif; ?>
                    <?php if ($extraIndentPx > 0): ?>
                    style="padding-left: calc(0.75rem + <?php echo $extraIndentPx; ?>px);"
                    <?php endif; ?>
                >
                    <svg class="nxg-rail__icon w-5 h-5 text-secondary group-hover:text-tertiary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><?php echo $icon; ?></svg>
                    <span class="nxg-rail__label"><?php echo s($title); ?></span>
                </a>

                <?php if ($hasChildren): ?>
                    <button
                        type="button"
                        @click.stop="openGroup = !openGroup"
                        class="<?php echo ui_button_classes('ghost', 'sm', true); ?> nxg-rail__chevron shrink-0"
                        :title="openGroup ? 'Colapsar' : 'Expandir'"
                    >
                        <svg class="w-4 h-4 transition-transform" :class="openGroup ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($hasChildren): ?>
                <div class="nxg-rail__children">
                    <div x-show="openGroup" class="space-y-1">
                        <?php $renderSidebarNodes($viewId, $level + 1); ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
};
?>

<nav class="flex-1 space-y-1">
    <p class="nxg-rail__section px-2 label-mono text-secondary mb-4">Consola del sistema</p>
    <?php $renderSidebarNodes('', 0); ?>
    <div class="space-y-1">
        <?php if ($can_view_config): ?>
        <a
            hx-get="router.php?view=correo"
            hx-target="#main-content"
            hx-sync="#main-content:replace"
            hx-push-url="admin.php?view=correo"
            @click="sidebarOpen = false"
            data-view-id="correo"
            data-view-title="Correo"
            title="Correo"
            class="nxg-rail__link group flex items-center gap-3 px-3 py-2 rounded-md hover:bg-neutral text-primary font-medium cursor-pointer transition-all border border-transparent hover:border-secondary/10"
        >
            <svg class="nxg-rail__icon w-5 h-5 text-secondary group-hover:text-tertiary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
            </svg>
            <span class="nxg-rail__label">Correo</span>
        </a>
        <?php if ($can_view_extractions): ?>
        <a
            hx-get="router.php?view=extracciones&modo=panel"
            hx-target="#main-content"
            hx-sync="#main-content:replace"
            hx-push-url="admin.php?view=extracciones&modo=panel"
            @click="sidebarOpen = false"
            data-view-id="extracciones"
            data-view-title="Dashboard de extracciones"
            title="Dashboard extracciones"
            class="nxg-rail__link group flex items-center gap-3 px-3 py-2 rounded-md hover:bg-neutral text-primary font-medium cursor-pointer transition-all border border-transparent hover:border-secondary/10"
        >
            <svg class="nxg-rail__icon w-5 h-5 text-secondary group-hover:text-tertiary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7h18M6 12h12M10 17h4"></path>
            </svg>
            <span class="nxg-rail__label">Dashboard extracciones</span>
        </a>
        <a
            hx-get="router.php?view=extracciones&modo=lista"
            hx-target="#main-content"
            hx-sync="#main-content:replace"
            hx-push-url="admin.php?view=extracciones&modo=lista"
            @click="sidebarOpen = false"
            data-view-id="extracciones_lista"
            data-view-title="Tabla de extracciones"
            title="Tabla extracciones"
            class="nxg-rail__link group flex items-center gap-3 px-3 py-2 rounded-md hover:bg-neutral text-primary font-medium cursor-pointer transition-all border border-transparent hover:border-secondary/10"
        >
            <svg class="nxg-rail__icon w-5 h-5 text-secondary group-hover:text-tertiary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
            </svg>
            <span class="nxg-rail__label">Tabla extracciones</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php foreach ($sidebar_mounts as $mount): ?>
        <?php
        $module_mount = $mount;
        $module_mount_point = 'sidebar.main';
        $module_mount_target = '#main-content';
        $module_mount_swap = 'innerHTML';
        // El colapso del carril lo resuelve el CSS (.nxg-rail[data-sidebar-rail]),
        // no Alpine: la etiqueta de un montaje externo se oculta por posicion
        // -segundo <span> del enlace- sin pedirle nada al modulo.
        $module_mount_sidebar_collapsed_expr = 'false';
        $module_mount_view_id = (string) ($mount['id'] ?? '');
        $module_mount_title = (string) ($mount['title'] ?? $module_mount_view_id);
        $module_mount_icon_svg_path = $default_icon;
        $module_mount_path = (string) ($mount['path'] ?? '');
        if ($module_mount_path === '' || !is_file($module_mount_path)) {
            continue;
        }
        include $module_mount_path;
        ?>
    <?php endforeach; ?>

    <div class="mt-4 pt-4 border-t border-secondary/10 space-y-1">
        <p class="nxg-rail__section px-2 label-mono text-secondary mb-2">Cuenta y ajustes</p>
        <a
            hx-get="router.php?view=perfil"
            hx-target="#main-content"
            hx-sync="#main-content:replace"
            hx-push-url="admin.php?view=perfil"
            @click="sidebarOpen = false"
            data-view-id="perfil"
            data-view-title="Mi perfil"
            title="Mi perfil"
            class="nxg-rail__link group flex items-center gap-3 px-3 py-2 rounded-md hover:bg-neutral text-primary font-medium cursor-pointer transition-all border border-transparent hover:border-secondary/10"
        >
            <svg class="nxg-rail__icon w-5 h-5 text-secondary group-hover:text-tertiary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                <circle cx="12" cy="7" r="4"></circle>
            </svg>
            <span class="nxg-rail__label">Mi perfil</span>
        </a>

        <?php if ($can_view_config): ?>
        <a
            hx-get="router.php?view=configuracion"
            hx-target="#main-content"
            hx-sync="#main-content:replace"
            hx-push-url="admin.php?view=configuracion"
            @click="sidebarOpen = false"
            data-view-id="configuracion"
            data-view-title="Configuración"
            title="Configuración"
            class="nxg-rail__link group flex items-center gap-3 px-3 py-2 rounded-md hover:bg-neutral text-primary font-medium cursor-pointer transition-all border border-transparent hover:border-secondary/10"
        >
            <svg class="nxg-rail__icon w-5 h-5 text-secondary group-hover:text-tertiary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317a1 1 0 011.35-.936l1.63.653a1 1 0 00.95-.086l1.458-.972a1 1 0 011.304.147l1.154 1.154a1 1 0 01.147 1.304l-.972 1.458a1 1 0 00-.086.95l.653 1.63a1 1 0 01-.936 1.35h-1.63a1 1 0 00-.95.69l-.49 1.47a1 1 0 01-1.23.64l-1.58-.4a1 1 0 00-.99.26l-1.18 1.18a1 1 0 01-1.41 0l-1.18-1.18a1 1 0 00-.99-.26l-1.58.4a1 1 0 01-1.23-.64l-.49-1.47a1 1 0 00-.95-.69H2.98a1 1 0 01-.936-1.35l.653-1.63a1 1 0 00-.086-.95L1.64 6.54a1 1 0 01.147-1.304L2.94 4.082a1 1 0 011.304-.147l1.458.972a1 1 0 00.95.086l1.63-.653a1 1 0 011.35.936l.193 1.543a1 1 0 00.588.79l1.402.601a1 1 0 01.57 1.31l-.53 1.41a1 1 0 00.21 1.02l1.09 1.09a1 1 0 010 1.41l-1.09 1.09a1 1 0 00-.21 1.02l.53 1.41a1 1 0 01-.57 1.31l-1.402.601a1 1 0 00-.588.79l-.193 1.543z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            </svg>
            <span class="nxg-rail__label">Configuración</span>
        </a>
        <?php endif; ?>

        <?php if ($can_view_modules_config): ?>
        <a
            hx-get="router.php?view=configuracion&section=configuracion_modulos"
            hx-target="#main-content"
            hx-sync="#main-content:replace"
            hx-push-url="admin.php?view=configuracion&section=configuracion_modulos"
            @click="sidebarOpen = false"
            data-view-id="configuracion_modulos"
            data-view-title="Módulos"
            title="Módulos"
            class="nxg-rail__link group flex items-center gap-3 px-3 py-2 rounded-md hover:bg-neutral text-primary font-medium cursor-pointer transition-all border border-transparent hover:border-secondary/10"
        >
            <svg class="nxg-rail__icon w-5 h-5 text-secondary group-hover:text-tertiary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3h6v4h4v6h-4v4H9v-4H5V7h4V3z"></path>
            </svg>
            <span class="nxg-rail__label">Módulos</span>
        </a>
        <?php endif; ?>

    </div>
</nav>

