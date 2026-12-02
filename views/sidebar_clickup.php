<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/sidebar_clickup.php - Menú lateral compacto estilo ClickUp
require_once __DIR__ . '/../src/Tickets/ticket_reads.php';
require_once __DIR__ . '/../src/UI/ClickupSidebarCatalog.php';
require_once __DIR__ . '/../src/UI/LineMdSidebarIcons.php';
require_once __DIR__ . '/../src/UI/WorkspaceMenuCatalog.php';

use App\UI\ClickupSidebarCatalog;
use App\UI\LineMdSidebarIcons;
use App\UI\WorkspaceMenuCatalog;

if (!isset($gestor_modulos)) {
    require_once __DIR__ . '/../db.php';
    $gestor_modulos = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__));
}

if (!isset($current_group_id)) {
    $current_group_id = isset($current_user['group_id']) ? (int) $current_user['group_id'] : null;
}
if (!isset($current_user_id) || (int) $current_user_id <= 0) {
    $current_user_id = (int) ($current_user['id'] ?? 0);
}

if (!isset($current_user_name) || trim((string) $current_user_name) === '') {
    $current_user_name = (string) ($current_user['name'] ?? 'Usuario');
}
if (!isset($current_group_name) || trim((string) $current_group_name) === '') {
    $current_group_name = (string) ($current_user['group_name'] ?? 'Sin grupo');
}
if (!isset($current_user_avatar_url) || trim((string) $current_user_avatar_url) === '') {
    $avatarStyle = (string) ($current_user['avatar_style'] ?? 'initials');
    $avatarSeed = (string) ($current_user['avatar_seed'] ?? $current_user_name);
    if (function_exists('user_avatar_url')) {
        $current_user_avatar_url = (string) user_avatar_url($avatarStyle, $avatarSeed, 64);
    } else {
        $current_user_avatar_url = app_path('assets/logo.svg');
    }
}

$menu_modular = $gestor_modulos->obtenerNavegacionModular($current_group_id);
// Lote "panel del CRM base" (2026-09): «En el menú» de
// admin.php?view=configuracion&section=configuracion_sidebar es lo ÚNICO de
// esa pantalla que gobierna también el escritorio. Orden, título, URL,
// jerarquía e icono siguen siendo estructura del cajón móvil
// (GestorModulos::obtenerNavegacionMovil()): el rail y el panel derivan su
// taxonomía del catálogo y de los permisos, no de una preferencia guardada.
// Ocultar NO es un permiso -la ruta y el permiso de la vista siguen intactos-,
// así que el filtro va aquí, al pintar, y no en tienePermisoVista().
$sidebar_hidden_views = $gestor_modulos->obtenerVistasOcultasSidebar();
if ($sidebar_hidden_views !== []) {
    $menu_modular = array_values(array_filter(
        $menu_modular,
        static function ($entry) use ($sidebar_hidden_views): bool {
            $entryViewId = strtolower(trim((string) (($entry['view'] ?? ''))));

            return $entryViewId === '' || !isset($sidebar_hidden_views[$entryViewId]);
        }
    ));
}
$sidebar_mounts = $gestor_modulos->obtenerMontajes('sidebar.main', $current_group_id);
// Un montaje sidebar.main se renderiza por inclusión directa de su archivo
// (igual que topbar.actions), no por URL: sólo sobreviven aquí los que
// resuelven a una ruta real, para que ClickupSidebarCatalog::buildContextSections
// pueda contarlos y el panel pueda incluirlos sin comprobarlo de nuevo.
$sidebar_mounts = array_values(array_filter($sidebar_mounts, static function ($mount): bool {
    if (!is_array($mount)) {
        return false;
    }
    $mountId = trim((string) ($mount['id'] ?? ''));
    $mountPath = trim((string) ($mount['path'] ?? ''));

    return $mountId !== '' && $mountPath !== '' && is_file($mountPath);
}));
$iconos_menu = $gestor_modulos->obtenerCatalogoIconosSidebar();
$default_icon = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>'; // default to generic bars if missing
$sidebarConfigPermissions = [
    'configuracion_general.ver', 'configuracion_campos.ver', 'configuracion_temas.ver',
    'configuracion_modulos.ver', 'configuracion_sidebar.ver', 'configuracion_seguridad.ver',
    'configuracion_papelera.ver', 'configuracion_portal_clientes.ver', 'configuracion_auditoria.ver',
    'configuracion_usuarios.ver', 'configuracion_grupos.ver', 'configuracion_api.ver',
    'configuracion_pagos.ver', 'configuracion_triggers.ver', 'solicitudes_datos.ver',
];
$canClickupConfig = false;
foreach ($sidebarConfigPermissions as $permissionKey) {
    if ($gestor_modulos->tienePermiso('crm_core', $permissionKey, $current_group_id)) {
        $canClickupConfig = true;
        break;
    }
}
$canClickupModules = $gestor_modulos->tienePermiso('crm_core', 'configuracion_modulos.ver', $current_group_id);
$canClickupApps = $gestor_modulos->tienePermiso('crm_core', 'apps.ver', $current_group_id);

$sidebar_core_default_order = [
    'dashboard' => 10,
    'clientes' => 30,
    'prospectos' => 40,
    'calendario' => 50,
    'booking_panel' => 45,
    'tareas' => 50,
    'notas' => 60,
    'whiteboards' => 70,
    'tickets' => 80,
    'media' => 90,
    'intranet' => 100,
    'knowledge' => 105,
    'formularios_submissions' => 108,
    'gestion' => 110,
];

// Vistas que ocupan el rail, por detrás de Dashboard. Es una declaración de
// CATÁLOGO, no una preferencia: buildNavigation() se queda con las que estén
// instaladas y visibles para el grupo y manda el resto a "Más".
// MD4-500: `espacios` desapareció con su vista contenedora; lo sustituye
// `tareas`, la primera área operativa que alojaba, para que el rail siga
// arrancando con ocho accesos y no pierda la superficie de trabajo.
$sidebar_core_main_views = [
    'tareas',
    'clientes',
    'prospectos',
    'calendario',
    'booking_panel',
    'tickets',
    'media',
    'gestion',
];

// Catálogo, jerarquía y reparto rail/"Más". El cálculo vive en
// src/UI/ClickupSidebarCatalog.php para que el rail y el panel contextual
// consuman exactamente el mismo resultado, sin duplicar catálogo, permisos
// ni consultas (PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md §5 y §7).
// Las dos asignaciones siguientes declaran la superficie de datos que el
// contrato obliga a conservar en la vista; extract() la rellena con el
// resultado real del servicio.
// La membresía del rail la fija $sidebar_core_main_views -catálogo
// instalado y permisos del grupo-, no una preferencia por usuario: la
// personalización del sidebar (pines, arrastre, orden por usuario y
// "aplicar a todos") se retiró por completo.
$main_items = [];
$more_items = [];
extract(ClickupSidebarCatalog::buildNavigation(
    $menu_modular,
    $sidebar_core_default_order,
    $sidebar_core_main_views
), EXTR_OVERWRITE);

$activeViewParam = trim((string) ($_GET['active_view'] ?? ''));
if ($activeViewParam === '') {
    $activeViewParam = trim((string) ($_GET['view'] ?? 'dashboard'));
}
$active_view = strtolower($activeViewParam);
// Icons remain monochrome unless the active Theme V2 explicitly opts into a
// per-module palette. Restrained themes therefore keep a neutral sidebar.
$sidebar_default_accent = '#cbd5e1';
$accent_by_view = [];
if (isset($theme_v2_active, $theme_v2_tokens) && $theme_v2_active) {
    $v2_sidebar = is_array($theme_v2_tokens['component']['sidebar'] ?? null)
        ? $theme_v2_tokens['component']['sidebar']
        : [];
    $v2_icon_color = $v2_sidebar['iconColor']
        ?? $v2_sidebar['muted']
        ?? $v2_sidebar['buttonContent']
        ?? $v2_sidebar['content']
        ?? null;
    if (is_string($v2_icon_color) && trim($v2_icon_color) !== '') {
        $sidebar_default_accent = trim($v2_icon_color);
    }

    $v2_icon_mode = strtolower(trim((string) ($v2_sidebar['iconColorMode'] ?? 'monochrome')));
    $v2_palette = $v2_sidebar['iconPalette'] ?? null;
    if ($v2_icon_mode === 'palette' && is_array($v2_palette)) {
        $v2_default = is_string($v2_palette['default'] ?? null) ? trim($v2_palette['default']) : '';
        if ($v2_default !== '') {
            $sidebar_default_accent = $v2_default;
        }
        foreach ($v2_palette as $paletteView => $paletteColor) {
            if ($paletteView === 'default') {
                continue;
            }
            if (is_string($paletteColor) && trim($paletteColor) !== '') {
                $accent_by_view[$paletteView] = trim($paletteColor);
            }
        }
    }
}
// Contadores, recientes y badges reales del sidebar. El cálculo (lectura de
// caché, ~13 bloques de consultas y reescritura de caché) vive en
// ClickupSidebarCatalog::loadMetrics. La caché no cambia al extraerse: dentro
// del servicio sigue siendo
// $sidebarMetricsCacheKey = 'sidebar_clickup:metrics:v2:group:' . gid, TTL 15 s.
// Las dos asignaciones siguientes declaran la superficie de datos que el
// contrato obliga a conservar en la vista; extract() la rellena con el
// resultado real del servicio.
$kpis_reales = [];
$sidebar_badges = [];
extract(ClickupSidebarCatalog::loadMetrics(
    $pdo,
    $current_group_id,
    $current_user_id
), EXTR_OVERWRITE);

// Reparto del catálogo ya resuelto en las secciones del panel contextual. El
// mapa vista → sección vive UNA sola vez en el servicio; el markup no inventa
// taxonomía ni vuelve a leer catálogo, permisos o contadores. $module_names
// sólo etiquea el botón propio de un módulo con 2+ entradas (reutiliza el
// manifiesto ya memoizado por obtenerNavegacionModular/obtenerMontajes: no es
// una consulta nueva).
$module_names = $gestor_modulos->obtenerNombresModulos();
// Icono declarado por cada módulo en su propio manifiesto (campo `icon` a
// nivel de módulo). Misma fuente memoizada que $module_names, sin consulta
// nueva: sólo trae los slugs que DECLARAN el campo, así que un módulo de
// terceros sin él conserva el reparto anterior.
$module_icons = $gestor_modulos->obtenerIconosModulos();
// CRMUI-020h: $iconos_menu ya está calculado más arriba (línea ~64) para el
// render de iconos; se reutiliza aquí sólo para que el servicio sepa si un
// icono deseado resuelve fuera de la familia Line MD, sin una segunda
// consulta ni un segundo catálogo.
$context_sections = ClickupSidebarCatalog::buildContextSections(
    $main_items,
    $more_items,
    $sidebar_mounts,
    $kpis_reales,
    $sidebar_badges,
    $module_names,
    $iconos_menu,
    $module_icons
);

// Destino de una entrada del catálogo: FUENTE ÚNICA compartida por el rail
// ($renderItem) y el panel contextual (views/partials/sidebar_clickup_panel.php).
// Ninguna de las dos piezas vuelve a derivar la URL, el push-url, el modo de
// apertura flotante ni la exclusión de HTMX.
$clickupEntryLink = function (array $entry): array {
    $viewId = (string) ($entry['view'] ?? '');
    $title = (string) ($entry['title'] ?? $viewId);
    $entryUrl = trim((string) ($entry['url'] ?? ''));
    if ($entryUrl === '') {
        $entryUrl = 'router.php?view=' . urlencode($viewId);
    }
    $fullPageUrl = trim((string) ($entry['_full_page_url'] ?? ''));
    $entryPushUrl = $fullPageUrl !== '' ? $fullPageUrl : ('admin.php?view=' . urlencode($viewId));
    if ($viewId === 'tareas') {
        $entryUrl = 'router.php?view=tareas&modo=lista&reset_view=1';
        $entryPushUrl = 'admin.php?view=tareas&modo=lista&reset_view=1';
    }
    if ($viewId === 'whiteboards') {
        $entryUrl = 'router.php?view=whiteboards&modo=dashboard';
        $entryPushUrl = 'admin.php?view=whiteboards&modo=dashboard';
    }
    $presentation = is_array($entry['presentation'] ?? null) ? $entry['presentation'] : [];

    return [
        'url' => $entryUrl,
        'push_url' => $entryPushUrl,
        'skip_htmx' => !empty($entry['_skip_htmx']),
        'opens_floating' => (($presentation['open'] ?? '') === 'floating_modal'),
        'floating_title' => trim((string) ($presentation['modal_title'] ?? $title)),
    ];
};

// Destino de un atajo operativo de ACCIONES
// (WorkspaceMenuCatalog::actionShortcutsForViews): llega con su URL YA
// construida, filtro incluido (router.php?view=X&filtro=Y). No puede pasar
// por $clickupEntryLink de arriba porque ésa reescribe a un estado limpio por
// defecto para vistas concretas (tareas, whiteboards) — justo lo contrario de
// lo que un atajo de ACCIONES necesita: conservar su filtro. Sigue siendo el
// orquestador quien resuelve el destino, nunca el panel; sólo adapta nombres
// de campo, sin construir ninguna URL nueva.
$clickupActionLink = function (array $entry): array {
    $url = (string) ($entry['url'] ?? '');
    $fullPageUrl = (string) ($entry['_full_page_url'] ?? '');

    return [
        'url' => $url,
        'push_url' => $fullPageUrl !== '' ? $fullPageUrl : $url,
        'skip_htmx' => false,
    ];
};

// Grupos del shell (CRMUI-020d): cada grupo pinta UN botón del rail y UN menú
// del panel, con sus dos secciones. La navegación llega ya repartida de
// ClickupSidebarCatalog::buildContextSections() y las acciones de
// WorkspaceMenuCatalog. Ni el rail ni el panel declaran grupos, destinos o
// permisos; la topbar ya no duplica este catálogo.
if (!isset($quick_create_allowed) || !is_array($quick_create_allowed)) {
    // El fragmento router.php?view=sidebar_clickup_fragment no pasa por
    // admin.php: resuelve los mismos permisos desde su dueño único.
    $quick_create_allowed = WorkspaceMenuCatalog::resolveQuickCreateAllowed(
        $gestor_modulos,
        $current_group_id
    );
}

$topbar_action_mounts = [];
foreach ($gestor_modulos->obtenerMontajes('topbar.actions', $current_group_id) as $actionMount) {
    if (!is_array($actionMount)) {
        continue;
    }
    $actionMountPath = trim((string) ($actionMount['path'] ?? ''));
    if ($actionMountPath === '' || !is_file($actionMountPath)) {
        continue;
    }
    $topbar_action_mounts[] = $actionMount;
}

$sidebar_mount_slug_by_view = [];
foreach ($sidebar_mounts as $mountEntry) {
    $mountViewId = strtolower(trim((string) ($mountEntry['id'] ?? '')));
    $mountSlug = strtolower(trim((string) ($mountEntry['slug'] ?? '')));
    if ($mountViewId !== '' && $mountSlug !== '') {
        $sidebar_mount_slug_by_view[$mountViewId] = $mountSlug;
    }
}

$context_groups = [];
$context_group_slugs = [];
foreach ($context_sections as $section) {
    $groupViews = [];
    $groupViewLabels = [];
    $groupSlugs = [];
    foreach ($section['items'] as $groupItem) {
        $groupItemView = strtolower(trim((string) ($groupItem['view'] ?? '')));
        if ($groupItemView === '') {
            continue;
        }
        $groupViews[$groupItemView] = true;
        // Etiqueta de ACCIONES agrupadas por vista afectada (más abajo): la
        // MISMA que ya pinta NAVEGACIÓN para esa vista -no se inventa una
        // taxonomía nueva-. Primera aparición gana; una vista con más de una
        // entrada de catálogo (no ocurre hoy) no cambiaría de encabezado a
        // medio grupo.
        if (!isset($groupViewLabels[$groupItemView])) {
            $groupViewLabels[$groupItemView] = trim((string) ($groupItem['title'] ?? $groupItemView));
        }
        $groupItemSlug = strtolower(trim((string) (
            $groupItem['slug'] ?? ($sidebar_mount_slug_by_view[$groupItemView] ?? '')
        )));
        if ($groupItemSlug !== '') {
            $groupSlugs[$groupItemSlug] = true;
        }
    }
    $context_group_slugs[(string) $section['key']] = $groupSlugs;

    // ACCIONES concentra toda la acción rápida del grupo (CRMUI-053): las
    // altas rápidas (`quick`) y, además, los atajos `link` con un filtro o
    // estado concreto (criterio y reparto documentados en
    // WorkspaceMenuCatalog::actionShortcutsForViews() y en
    // PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md). Un destino plano sin
    // filtro no se duplica aquí: ya lo lista NAVEGACIÓN.
    //
    // Encargo "agrupar ACCIONES por módulo" (2026-09): un grupo del rail como
    // `crm` reúne quince vistas de stock, así que su pestaña ACCIONES mezclaba
    // sin encabezado las altas y los atajos de todas ellas -"Nueva tarea",
    // "Nuevo cliente", "Mis tareas", "Recientes"... en una sola lista plana-.
    // Cada entrada de WorkspaceMenuCatalog::quickActionsForViews() y
    // ::actionShortcutsForViews() ya trae `view` (la vista de origen que la
    // declaró en WorkspaceMenuCatalog::coreSubmenus()); aquí se reparten por
    // esa vista, EN EL MISMO ORDEN en que esa vista aparece en NAVEGACIÓN
    // (array_keys($groupViews), construido arriba en orden de $section['items'])
    // -así el usuario encuentra la acción donde ya tiene el destino-, y se
    // etiqueta cada acción con `_panel_subgroup` = la etiqueta de esa vista:
    // MISMO mecanismo que ya usa "Más" para separar módulos sueltos
    // (self::CONTEXT_SECTION_GROUP_ICON no aplica aquí; ver
    // views/partials/sidebar_clickup_panel.php, $panelLastSubgroup), no uno
    // nuevo. Una acción cuya `view` no apareciera entre las vistas de
    // NAVEGACIÓN del grupo (no ocurre con el catálogo actual: toda acción sale
    // de una vista pasada como argumento) se añade igualmente al final, para
    // no perderla, agrupada bajo su propio id de vista en vez de inventarle
    // un grupo.
    $groupActionsFlat = array_merge(
        WorkspaceMenuCatalog::quickActionsForViews(
            array_keys($groupViews),
            $quick_create_allowed,
            (int) $current_user_id
        ),
        WorkspaceMenuCatalog::actionShortcutsForViews(
            array_keys($groupViews),
            $quick_create_allowed,
            (int) $current_user_id
        )
    );
    $groupActionsByView = [];
    foreach ($groupActionsFlat as $groupActionItem) {
        $groupActionsByView[strtolower(trim((string) ($groupActionItem['view'] ?? '')))][] = $groupActionItem;
    }
    $groupActionViewOrder = array_unique(array_merge(array_keys($groupViews), array_keys($groupActionsByView)));
    $groupActions = [];
    foreach ($groupActionViewOrder as $groupActionsViewId) {
        foreach ($groupActionsByView[$groupActionsViewId] ?? [] as $groupActionItem) {
            $groupActionItem['_panel_subgroup'] = $groupViewLabels[$groupActionsViewId] ?? $groupActionsViewId;
            $groupActions[] = $groupActionItem;
        }
    }

    $context_groups[] = [
        'key' => (string) $section['key'],
        'label' => (string) $section['label'],
        'icon' => (string) $section['icon'],
        'family' => (string) ($section['family'] ?? 'core'),
        'divider_before' => (bool) ($section['divider_before'] ?? false),
        'items' => $section['items'],
        'actions' => $groupActions,
        'action_mounts' => [],
    ];
}

// Un mount topbar.actions aterriza en el grupo del módulo que lo declara; si
// ese módulo no aporta ninguna vista visible, cae en `crm` -el único grupo
// núcleo desde el lote "un solo pin de CRM"; misma reserva que usa
// ClickupSidebarCatalog para una vista Core sin mapa propio desde que
// CRMUI-053 retiró el grupo Colateral- y, si tampoco existe (catálogo sin
// vistas Core sueltas), en el último grupo del rail — "Más" cuando hay
// desbordamiento—. Nunca inventa un grupo nuevo.
foreach ($topbar_action_mounts as $actionMount) {
    $actionMountSlug = strtolower(trim((string) ($actionMount['slug'] ?? '')));
    $actionMountTarget = null;
    foreach ($context_groups as $groupIndex => $group) {
        if ($actionMountSlug !== '' && isset($context_group_slugs[$group['key']][$actionMountSlug])) {
            $actionMountTarget = $groupIndex;
            break;
        }
    }
    if ($actionMountTarget === null) {
        foreach ($context_groups as $groupIndex => $group) {
            if ($group['key'] === 'crm') {
                $actionMountTarget = $groupIndex;
                break;
            }
        }
    }
    if ($actionMountTarget === null && $context_groups !== []) {
        $actionMountTarget = count($context_groups) - 1;
    }
    if ($actionMountTarget === null) {
        continue;
    }
    $context_groups[$actionMountTarget]['action_mounts'][] = $actionMount;
}

// Acento de un grupo: si el tema declara paleta por vista, el botón toma el
// acento de la primera vista del grupo que la declare; si no, el fallback
// monocromo del tema. Es la MISMA regla y el MISMO fallback que aplicaba el
// rail cuando sus botones eran vistas (tests/themes_contract_test.php).
$clickupGroupAccent = function (array $groupItems) use ($accent_by_view, $sidebar_default_accent): string {
    foreach ($groupItems as $groupItem) {
        $viewId = strtolower(trim((string) ($groupItem['view'] ?? '')));
        if ($viewId === '') {
            continue;
        }
        $groupAccent = $accent_by_view[$viewId] ?? $sidebar_default_accent;
        if ($groupAccent !== $sidebar_default_accent) {
            return $groupAccent;
        }
    }

    return $sidebar_default_accent;
};

// Icono de un grupo: la MISMA resolución que cualquier entrada del sidebar
// (Line MD primero, catálogo obtenerCatalogoIconosSidebar() después). El grupo
// sólo elige una clave en el mapa de grupos; nunca dibuja un SVG propio.
$clickupGroupIcon = function (string $iconKey) use ($iconos_menu, $default_icon): string {
    $icon = LineMdSidebarIcons::forView($iconKey);
    if ($icon !== null) {
        return $icon;
    }
    $rawIcon = $iconos_menu[strtolower(trim($iconKey))] ?? $default_icon;

    return stripos($rawIcon, '<svg') !== false
        ? $rawIcon
        : ('<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">' . $rawIcon . '</svg>');
};

// Icono de una entrada del catálogo: MISMA resolución que $clickupGroupIcon,
// keyed por icon_key de la propia entrada en vez de una clave de grupo. Lo usaba
// la franja de accesos directos del rail, retirada en CRMUI-020g; desde
// entonces no tiene consumidor -el panel resuelve su icono con
// LineMdSidebarIcons::forView()-, y su limpieza queda fuera de este lote.
$clickupEntryIcon = function (array $entry) use ($iconos_menu, $default_icon): string {
    $viewId = strtolower(trim((string) ($entry['view'] ?? '')));
    $icon = LineMdSidebarIcons::forView($viewId);
    if ($icon !== null) {
        return $icon;
    }
    $rawIcon = $iconos_menu[strtolower(trim((string) ($entry['icon_key'] ?? '')))] ?? $default_icon;

    return stripos($rawIcon, '<svg') !== false
        ? $rawIcon
        : ('<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">' . $rawIcon . '</svg>');
};
?>

<style>
/* La anchura ya NO se define aquí: la fuente única es el bloque :root de
   assets/css/theme-runtime-v2.css, derivado de los tokens Theme V2
   component.sidebar.railWidth / panelWidth
   (PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md §2). Esta vista sólo la consume. */
.clickup-shell {
    width: var(--sidebar-clickup-collapsed-width) !important;
    background: var(--sidebar-clickup-bg, #070e1a) !important;
    backdrop-filter: blur(24px) saturate(160%);
    -webkit-backdrop-filter: blur(24px) saturate(160%);
    /* Sin borde derecho: era una costura de cuando el rail y el panel eran
       dos rectangulos pegados. Con el panel encajandose por su esquina
       superior, esa linea de 1px se lee como un defecto -se ve como una
       raya clara sobre el rail oscuro- y no separa nada que no separe ya
       el cambio de superficie. */
    overflow: visible !important;
    isolation: isolate;
    align-items: stretch !important;
    transition: width 0.18s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.18s cubic-bezier(0.16, 1, 0.3, 1);
}
/* El rail mide SIEMPRE lo mismo (CRMUI-020c): quien crece al expandir es
   #sidebar-clickup-shell, que suma el panel contextual a su derecha. La clase
   .is-expanded sigue proyectándose sobre el rail (orienta el chevron del
   toggle del panel), ya no para un chevron propio (CRMUI-020e retiró el
   toggle del rail) ni para un botón de expandir (CRMUI-053 lo retiró: pulsar
   cualquier botón de grupo estando colapsado ya expandía, así que el botón
   dedicado era redundante). CRMUI-053 retiró también el `z-index: 70
   !important` que llevaba este selector: sin flyouts que sostener, el rail no
   necesita quedar elevado sobre el lienzo en escritorio (CONTRATO_CORE_SHELL
   §2, "Superficie compartida"). */
.clickup-main-item {
    color: var(--sidebar-clickup-button-content, rgba(255, 255, 255, 0.45)) !important; 
    transition: background .16s ease, color .16s ease, border-color .16s ease !important;
    position: relative;
    z-index: 1;
    min-height: 40px;
    justify-content: center;
    gap: 0 !important;
    padding: 4px 6px;
    /* Los badges se sitúan parcialmente fuera del icono. El texto ya limita
       su propio desborde, así que el contenedor no debe recortarlos. */
    overflow: visible;
}
.clickup-main-item > span:first-child { opacity: 0; transition: all .2s ease; }
.clickup-main-item__icon {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
}
/* CRMUI-020c: las etiquetas viven en el panel contextual, no en el rail. Aquí
   se conservan sólo como texto accesible del icono (el lector de pantalla las
   sigue anunciando), nunca visibles, así que no queda hueco al expandir. */
.clickup-main-item__label {
    display: inline-flex;
    align-items: center;
    min-width: 0;
    max-width: 0;
    overflow: hidden;
    white-space: nowrap;
    opacity: 0;
    transform: translateX(-6px);
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.01em;
    pointer-events: none;
}
.clickup-shell.is-compact-footer .clickup-nav-viewport {
    flex: 1 1 auto;
}
.clickup-shell__body {
    flex: 1 1 0;
    min-height: 0;
    width: 100%;
    display: flex;
    flex-direction: column;
}
.clickup-nav-viewport {
    position: relative;
    flex: 1 1 auto;
    min-height: 0;
    width: 100%;
    overflow: visible;
}
.clickup-nav-track {
    width: 100%;
    will-change: transform;
}
.clickup-shell__top,
.clickup-shell__footer-wrap {
    position: relative;
    z-index: 20;
    background: var(--sidebar-clickup-bg, #070e1a) !important;
}
.clickup-shell__top {
    min-height: 2rem;
    padding-top: 0.25rem;
    padding-bottom: 0.25rem;
    display: flex;
    align-items: center;
    justify-content: center;
}
.clickup-shell__top,
.clickup-shell__footer-wrap,
.clickup-nav-viewport {
    padding-left: 0.25rem !important;
    padding-right: 0.25rem !important;
}
.clickup-shell__footer-wrap {
    margin-top: auto;
    padding-top: 0.25rem;
    padding-bottom: 0.5rem;
}
.clickup-shell.is-compact-footer .clickup-shell__footer-wrap {
    margin-top: auto;
}
/* Logo de marca del rail (lote "un solo pin de CRM", 2026-09): dejó de ser
   decorativo y ahora es un <a> real al Dashboard
   (views/partials/sidebar_clickup_rail.php). El wrapper sólo aporta el
   feedback de foco/hover/activo -mismo lenguaje visual que .clickup-main-item
   más abajo (acento del tema, glow al activo)-; .crm-brand-logo en sí no
   cambia (admin.php la comparte con la cabecera móvil y el rail legacy). */
.clickup-brand-link {
    display: inline-flex;
    border-radius: 10px;
    outline: none;
    transition: box-shadow .16s ease, background .16s ease;
}
.clickup-brand-link:hover,
.clickup-brand-link:focus-visible {
    background: var(--sidebar-clickup-button-hover-bg, rgba(255, 255, 255, 0.06));
}
.clickup-brand-link.is-active {
    box-shadow: 0 0 0 2px var(--sidebar-clickup-active-accent, var(--color-tertiary, #4169d8));
}
/* Separador del rail: único pin de CRM (lote "un solo pin de CRM") arriba,
   grupos de administrador/módulos externos/"Más" debajo. Puramente visual:
   el dato que decide dónde pintarlo (`divider_before`) vive en
   src/UI/ClickupSidebarCatalog::buildContextSections(), nunca en el partial. */
.clickup-rail-divider {
    flex: 0 0 auto;
    height: 1px;
    margin: 0.375rem 0.5rem;
    background: var(--sidebar-clickup-divider, rgba(255, 255, 255, 0.08));
}
.clickup-footer-stack {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    margin-top: 0.25rem;
    padding-top: 0.375rem;
    position: relative;
    z-index: 10;
}
.clickup-profile-avatar {
    width: 1.875rem;
    height: 1.875rem;
    border-radius: 9999px;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: rgba(255, 255, 255, 0.08);
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.08);
}
/* ---------------------------------------------------------------------------
   Panel contextual (CRMUI-020c, conmutado por grupos en CRMUI-020d).
   Geometría por token único: la anchura sale de --sidebar-clickup-panel-width y
   la cabecera de --nxg-topbar-height (assets/css/theme-runtime-v2.css :root,
   CONTRATO_CORE_SHELL §2). El color se resuelve por tokens Theme V2: el panel
   pertenece a la paleta del lienzo, no a la del rail, igual que en
   referencias/dashboard.html. Ningún literal de color vive aquí.
   Colapsado el panel no se pinta: el shell queda exactamente en el rail, sin
   superposición ni reserva vacía.
--------------------------------------------------------------------------- */
.clickup-context-panel {
    /* Fallback sin tema Theme V2 (data-ds-v2="0"): antes --color-surface
       (blanco), ahora un paso recesado frente a él -misma relación que el
       puente V2 aplica más abajo con semantic.surface.sunken mezclado con
       semantic.content.tertiary frente a semantic.surface.card- para que el
       panel siga leyéndose como una superficie distinta del lienzo
       (--color-neutral) incluso sin tema, y perceptible sin el border-right
       que este selector ya no declara (lote "integración superior",
       2026-09; CONTRATO_CORE_SHELL.md §2). */
    --clickup-panel-bg: color-mix(in srgb, var(--color-surface) 88%, var(--color-secondary) 12%);
    --clickup-panel-content: var(--color-primary);
    --clickup-panel-muted: color-mix(in srgb, var(--color-secondary) 62%, transparent);
    /* Mismo tono que el border-b de #workspace-header (Tailwind
       border-secondary/10): el borde del panel coincide con el de la topbar,
       no compite con un segundo valor (CRMUI-053, "mismo plano"). Theme V2
       lo puentea directamente a --ds-component-topbar-border más abajo. */
    --clickup-panel-border: color-mix(in srgb, var(--color-secondary) 10%, transparent);
    --clickup-panel-hover: color-mix(in srgb, var(--color-secondary) 8%, transparent);
    --clickup-panel-accent: var(--color-tertiary);
    --clickup-panel-active-bg: color-mix(in srgb, var(--color-tertiary) 10%, transparent);
    /* Pista de las pestañas NAVEGACIÓN/ACCIONES (CRMUI-053): un paso más
       recesado que la superficie del panel, como el bg-slate-100 de
       referencias/dashboard.html. Theme V2 la puentea a semantic.surface.sunken. */
    --clickup-panel-tab-track: color-mix(in srgb, var(--color-secondary) 10%, transparent);
    display: none;
    width: var(--sidebar-clickup-panel-width);
    flex: 0 0 var(--sidebar-clickup-panel-width);
    min-width: 0;
    flex-direction: column;
    height: 100%;
    min-height: 0;
    overflow: hidden;
    background: var(--clickup-panel-bg);
    color: var(--clickup-panel-content);
    /* Encaje de esquina (lote "integración superior", 2026-09): la esquina
       superior izquierda se redondea para que el rail asome por detrás en
       ese ángulo -.clickup-context-panel es hijo de #sidebar-clickup-shell,
       que ya pinta el fondo oscuro del rail en toda su caja (ver más abajo),
       así que basta con recortar el propio fondo del panel; no hace falta
       tocar overflow-. Radio único: --nxg-shell-corner-radius
       (assets/css/theme-runtime-v2.css :root, CONTRATO_CORE_SHELL §2). El
       overflow: hidden de arriba (para el scroll interno del panel) no
       interfiere: border-radius recorta el fondo propio del elemento con
       independencia del valor de overflow.
       El border-right que separaba el panel de #workspace-main desaparece
       aquí a propósito (mismo lote): con el encaje redondeado y el color
       propio del panel, la costura recta que esa línea dibujaba quedaba
       fuera de lugar -competía con el radio en vez de leerse como parte de
       él-. Lo que separa ahora al panel del lienzo es el cambio de
       superficie (--clickup-panel-bg, arriba) y el propio radio, no un
       trazo. --clickup-panel-border sigue vivo para el borde inferior de la
       cabecera del panel (.clickup-context-panel__header, más abajo) y para
       el acento izquierdo de los ítems activos: sólo se retira aquí, en el
       borde exterior. */
    border-top-left-radius: var(--nxg-shell-corner-radius, 24px);
}
/* El panel permanece en el flujo mientras el shell cambia de ancho. Ocultarlo
   con display:none al colapsar dejaba 224 px de fondo oscuro al descubierto
   durante la transición. Su propia caja se estrecha y recorta el contenido;
   visibility se retira al terminar para que no quede accesible al teclado.
   Por debajo de 1024 px sigue mandando el drawer móvil. */
@media (min-width: 1024px) {
    #sidebar-clickup-shell .clickup-context-panel {
        display: flex;
        width: auto;
        flex: 1 1 0;
        visibility: hidden;
        transition: visibility 0s linear 0.18s;
    }
    #sidebar-clickup-shell .clickup-context-panel > * {
        width: var(--sidebar-clickup-panel-width);
    }
    html[data-sidebar-expanded="1"] #sidebar-clickup-shell .clickup-context-panel,
    #sidebar-clickup-shell.is-expanded .clickup-context-panel {
        visibility: visible;
        transition-delay: 0s;
    }
}
@media (min-width: 1024px) and (prefers-reduced-motion: reduce) {
    #sidebar-clickup-shell .clickup-context-panel {
        transition: none;
    }
}
/* Conmutación de grupos: sólo el grupo activo pinta su cabecera y su menú. El
   servidor marca el primero y Alpine corrige al restaurar el grupo guardado, así
   que un fallo de Alpine deja el panel usable en vez de vacío. */
.clickup-context-panel__group,
.clickup-context-panel__title {
    display: none;
}
.clickup-context-panel__group.is-active {
    display: block;
}
/* Pestañas NAVEGACIÓN/ACCIONES (CRMUI-053, reemplaza las dos secciones
   apiladas con acordeón). Una sola pestaña activa por vez, pintada por clase
   igual que el resto del estado del panel -nunca x-show-, para que no
   parpadee tras un swap. Si sólo hay una pestaña con contenido, se pinta
   directa (is-active estático, sin binding) y no aparece .clickup-context-panel__tabs. */
.clickup-context-panel__pane {
    display: none;
}
.clickup-context-panel__pane.is-active {
    display: block;
}
/* Geometría calcada de referencias/dashboard.html (contenedor bg-slate-100
   p-0.5 rounded-lg text-xs, pestaña activa bg-white rounded-md shadow-xs,
   ~32px de alto), con tokens Theme V2 en vez de sus colores. */
/* La PISTA la pinta `.ui-selectable-track` desde el marcado, como en las otras
   veintisiete barras del core; aqui solo queda su caja. `--clickup-panel-tab-track`
   resolvia exactamente al mismo token (`--ds-semantic-surface-sunken`), asi que
   el color no cambia: lo que cambia es que deja de haber un segundo sitio donde
   se decide. */
.clickup-context-panel__tabs {
    display: flex;
    gap: 2px;
    margin: 0 0 0.75rem;
    padding: 2px;
    border-radius: 0.5rem;
}
/* Geometria de la pestana, y lo UNICO que este panel parametriza: su tono de
 * texto.
 *
 * QUE SE RETIRO Y POR QUE. Este bloque alimentaba `--ui-selectable-on-background`
 * con `--clickup-panel-bg`, que es el fondo DEL PANEL. Conservaba el aspecto
 * anterior, pero medido con la cadena de tokens real el seleccionado salia
 * exactamente del color del panel que hay detras de la pista: en claro,
 * rgb(221,226,235) sobre una pista rgb(233,238,245), es decir HUNDIDO, justo al
 * reves que las otras veintisiete barras, donde el seleccionado se ELEVA. Eso es
 * lo que se reportaba como "a este panel le falta el diseno nuevo".
 *
 * Ahora el fondo y la marca del seleccionado los pone `.ui-selectable--segment`
 * con los tokens semanticos (`surface-card` sobre `surface-sunken`), que es una
 * RELACION -elevado sobre hundido-, no un color: sobrevive al volteo de un tema
 * oscuro, y por eso se mide en los dos modos.
 *
 * Se conserva solo el tono del TEXTO, que si es propio del panel. */
.clickup-context-panel__tab {
    flex: 1 1 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 28px;
    padding: 0 0.5rem;
    border: 0;
    border-radius: 0.375rem;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.05em;
    cursor: pointer;

    --ui-selectable-content: var(--clickup-panel-muted);
    --ui-selectable-hover-content: var(--clickup-panel-content);
    --ui-selectable-hover-background: transparent;
    --ui-selectable-on-content: var(--clickup-panel-content);
}
.clickup-context-panel__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex: 0 0 auto;
    height: var(--nxg-topbar-height);
    padding: 0 1rem;
    border-bottom: 1px solid var(--clickup-panel-border);
}
.clickup-context-panel__title.is-active {
    display: block;
    flex: 1 1 auto;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--clickup-panel-content);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.clickup-context-panel__collapse {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 1.5rem;
    height: 1.5rem;
    border: 0;
    border-radius: 0.375rem;
    background: transparent;
    color: var(--clickup-panel-muted);
    cursor: pointer;
    transition: background .16s ease, color .16s ease;
}
.clickup-context-panel__collapse:hover,
.clickup-context-panel__collapse:focus-visible {
    background: var(--clickup-panel-hover);
    color: var(--clickup-panel-content);
    outline: none;
}
.clickup-context-panel__collapse svg {
    width: 0.875rem;
    height: 0.875rem;
}
.clickup-context-panel__body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    padding: 0.75rem 0.75rem 1rem;
}
.clickup-context-panel__list {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
/* Subcabecera compartida por NAVEGACIÓN y ACCIONES. En NAVEGACIÓN, dentro del
   grupo "Más" (CRMUI-020e): separa un módulo externo de una sola entrada de
   otro, y un grupo del núcleo desbordado del siguiente, sin fundirlos en una
   sola lista. En ACCIONES (encargo "agrupar por módulo"), separa las
   altas/atajos de una vista de los de la siguiente cuando el grupo del rail
   reúne varias -p.ej. `crm`, que agrupa las quince vistas de stock-. Mismo
   marcado en los dos casos: sólo aparece cuando la entrada trae
   `_panel_subgroup` (views/sidebar_clickup.php o
   src/UI/ClickupSidebarCatalog::buildContextSections()).
   Tipografía en caja normal, sin mayúsculas ni tracking decorativo (criterio
   "el color comunica", eea8bb5: la mayoría neutra crea el contraste; una
   subcabecera de lista no es una de las dos excepciones -alarma o
   dirección- que sí llevan tratamiento propio). */
.clickup-context-panel__subgroup {
    padding: 0.5rem 0.5rem 0.25rem;
    font-size: 11px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0;
    color: var(--clickup-panel-muted);
}
.clickup-context-panel__subgroup:first-child {
    padding-top: 0;
}
.clickup-panel-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.625rem;
    width: 100%;
    min-height: 32px;
    padding: 0.375rem 0.625rem;
    border: 0;
    border-radius: 0.5rem;
    border-left: 2px solid transparent;
    background: transparent;
    font-size: 13px;
    line-height: 1.15;
    text-align: left;
    color: var(--clickup-panel-muted);
    transition: background .16s ease, color .16s ease;
}
.clickup-panel-item--action {
    cursor: pointer;
}
.clickup-panel-item:hover,
.clickup-panel-item:focus-visible {
    background: var(--clickup-panel-hover);
    color: var(--clickup-panel-content);
    outline: none;
}
.clickup-panel-item.is-active {
    background: var(--clickup-panel-active-bg);
    border-left-color: var(--clickup-panel-accent);
    color: var(--clickup-panel-content);
    font-weight: 600;
}
.clickup-panel-item__main {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    min-width: 0;
}
.clickup-panel-item__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
    color: currentColor;
}
.clickup-panel-item__icon svg {
    width: 1rem;
    height: 1rem;
}
.clickup-panel-item.is-active .clickup-panel-item__icon {
    color: var(--clickup-panel-accent);
}
.clickup-panel-item__label {
    min-width: 0;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.clickup-panel-item__count {
    flex-shrink: 0;
    font-size: 12px;
    font-weight: 500;
    color: var(--clickup-panel-muted);
}
.clickup-panel-item__count--badge {
    color: var(--clickup-panel-accent);
    font-weight: 700;
}
.clickup-context-panel__mount {
    padding: 0.125rem 0;
}
/* Un montaje sidebar.main dibuja su propio destino y sus propias clases
   (CRMUI-020e activa por primera vez su render real en este panel: hasta
   ahora exigían `url`, un campo que ningún manifiesto declara, así que nunca
   pintaban nada aquí). Los mounts existentes se autorizaron para la superficie
   oscura del ClickUp original; el panel es una superficie clara del lienzo.
   Se normaliza sólo el color, igual que ya hace Theme V2 con .core-pines-navmenu
   más abajo, sin tocar layout ni destino del módulo. */
.clickup-context-panel__mount,
.clickup-context-panel__mount a {
    color: var(--clickup-panel-muted) !important;
}
.clickup-context-panel__mount a:hover,
.clickup-context-panel__mount a:focus-visible {
    color: var(--clickup-panel-content) !important;
    background: var(--clickup-panel-hover);
}
.clickup-context-panel__empty {
    padding: 0.75rem 0.5rem;
    font-size: 12px;
    color: var(--clickup-panel-muted);
}
.clickup-main-item.is-active {
    color: var(--sidebar-clickup-button-active-content, #ffffff) !important;
    background: var(--sidebar-clickup-button-active-bg, rgba(255, 255, 255, 0.08)) !important;
    border: 1px solid var(--sidebar-clickup-active-accent, var(--accent));
}
.clickup-main-item.is-active > span:first-child { 
    opacity: 1; 
    background: var(--sidebar-clickup-active-accent, var(--accent)) !important;
    box-shadow: 0 0 15px var(--sidebar-clickup-active-accent, var(--accent));
}
.clickup-main-item.is-active svg {
    color: var(--sidebar-clickup-button-active-content, #ffffff) !important;
    filter: drop-shadow(0 0 5px color-mix(in srgb, var(--sidebar-clickup-active-accent, var(--accent)) 64%, transparent));
}
.clickup-main-item:hover { 
    background: var(--sidebar-clickup-button-hover-bg, rgba(255, 255, 255, 0.06)) !important; 
    color: var(--sidebar-clickup-button-hover-content, #ffffff) !important; 
}
.clickup-main-item:hover svg {
    color: var(--sidebar-clickup-button-hover-content, #ffffff) !important;
}

.clickup-main-item span { color: inherit !important; }

/* Menu de perfil del rail: donde se abre.
   Se posicionaba con `left: calc(100% + .75rem)` en linea, es decir a la
   derecha de su boton. Eso valia cuando el rail era la unica superficie; con
   el panel contextual de 224px pegado a su derecha, el menu aterrizaba ENCIMA
   de la lista de navegacion y la tapaba entera. Ahora esquiva el panel cuando
   esta desplegado, y como es CSS y no estilo en linea, el estado del shell
   puede gobernarlo. */
/* El menu de perfil se sale del ancho del sidebar a proposito -para no tapar
   la navegacion-, y al hacerlo entraba en el area de <main>. <main> es un
   hermano POSTERIOR con `position: relative`, asi que pintaba por encima del
   shell y del menu: solo asomaba su sombra. El z-index 421 del menu no podia
   ayudar, porque .clickup-shell declara `isolation: isolate` y lo encierra en
   su propio contexto de apilamiento. Se eleva el shell entero, que es quien
   compite con <main>. El 60 queda por encima del lienzo y por debajo de la
   cabecera (170) y de cualquier capa superpuesta. */
#sidebar-clickup-shell {
    position: relative;
    z-index: 60;
}

/* El menu de cuenta se abre SIEMPRE junto a su avatar, aunque quede por
   encima del panel contextual: pertenece a su boton, no a un hueco libre
   de la pantalla. Hubo aqui una segunda regla que lo desplazaba para
   esquivar el panel cuando el shell estaba expandido, y dependia de que el
   shell llevase su marca de estado; cuando no la llevaba, caia a esta
   posicion y aterrizaba DENTRO del panel. Una sola posicion, sin estados,
   no puede fallar de esa manera. */
#sidebar-clickup-shell .core-pines-navmenu {
    left: calc(100% + 0.75rem);
    bottom: calc(100% + 0.5rem);
}

.core-pines-navmenu {
    background: #121212 !important; /* Casi sólido */
    backdrop-filter: blur(16px) saturate(140%) !important;
    -webkit-backdrop-filter: blur(16px) saturate(140%) !important;
    border: 1px solid rgba(255, 255, 255, 0.08) !important;
    box-shadow: 0 20px 60px -10px rgba(0, 0, 0, 0.7), 0 0 0 1px rgba(255, 255, 255, 0.05) !important;
    border-radius: 12px;
    overflow: hidden;
}

.core-pines-navmenu__item {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 9px 10px;
    border-radius: 10px;
    color: #cbd5e1;
    font-size: 12px;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
}
.core-pines-navmenu__item:hover {
    background: rgba(255,255,255,.06);
    color: #fff;
    transform: translateX(4px);
}

/* Line MD remains complete at rest. Hover/focus replays the same sequential
   path construction as the original pilot without depending on JavaScript. */
@keyframes clickup-line-md-draw {
    from {
        stroke-dasharray: 1;
        stroke-dashoffset: 1;
    }
    to {
        stroke-dasharray: 1;
        stroke-dashoffset: 0;
    }
}
@media (prefers-reduced-motion: no-preference) {
    html:not([data-a11y-reduce-motion="true"]) #sidebar-clickup-shell :is(
        .clickup-main-item:hover,
        .clickup-main-item:focus-visible
    ) .clickup-line-md-stroke {
        animation: clickup-line-md-draw var(--clickup-line-md-duration, .3s) ease-out
            calc(var(--clickup-line-md-order, 0) * var(--clickup-line-md-stagger, .2s)) both;
    }
}
</style>

<script>
(function () {
    var activeState = window.__clickupSidebarActiveState;
    if (!activeState) {
        activeState = {
            bound: false,
            update: function () {
                var view = 'dashboard';
                try {
                    var qs = new URLSearchParams(window.location.search || '');
                    view = String(qs.get('view') || 'dashboard').toLowerCase();
                } catch (_) {}
                document.querySelectorAll('[data-clickup-main-item="1"][data-view-id]').forEach(function (el) {
                    var id = String(el.getAttribute('data-view-id') || '').toLowerCase();
                    var active = (id === view)
                        || (id === 'gestion' && (view === 'gestion' || view === 'propuestas_presupuestos'))
                        || (id === 'formularios_submissions' && (view === 'formularios_submissions' || view === 'formularios_manage' || view === 'formularios_builder'));
                    el.classList.toggle('is-active', active);
                });
            },
            bind: function () {
                if (this.bound) return;
                this.bound = true;
                var self = this;
                document.addEventListener('DOMContentLoaded', function () { self.update(); });
                document.body.addEventListener('htmx:afterSwap', function (evt) {
                    if (evt && evt.target && evt.target.id === 'main-content') self.update();
                });
                window.addEventListener('popstate', function () { self.update(); });
            }
        };
        window.__clickupSidebarActiveState = activeState;
    }
    activeState.bind();
    window.requestAnimationFrame(function () { activeState.update(); });
})();
</script>

<?php include __DIR__ . '/partials/sidebar_clickup_rail.php'; ?>
<?php include __DIR__ . '/partials/sidebar_clickup_panel.php'; ?>
