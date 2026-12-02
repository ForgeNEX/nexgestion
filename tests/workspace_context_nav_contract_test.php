<?php

declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$contextNav = (string) file_get_contents($baseDir . '/views/partials/core_workspace_context_nav.php');
// CRMUI-020d: el catálogo de submenús y el mapa de permisos de alta rápida
// conservan un dueño único aunque, tras adoptar el breadcrumb, su superficie
// visible sea el panel contextual y no la topbar.
$menuCatalog = (string) file_get_contents($baseDir . '/src/UI/WorkspaceMenuCatalog.php');
$sidebar = (string) file_get_contents($baseDir . '/views/sidebar_clickup.php');
$breadcrumbRuntime = (string) file_get_contents($baseDir . '/assets/js/core-workspace-breadcrumb.js');
$admin = (string) file_get_contents($baseDir . '/admin.php');
$calendar = (string) file_get_contents($baseDir . '/views/calendario_fullcalendar.php');
$framework = (string) file_get_contents($baseDir . '/PROMPTS/arquitectura/FRAMEWORK.md');

$assert(
    str_contains($contextNav, 'obtenerContextosNavegacionVistas')
        && str_contains($contextNav, 'id="workspace-breadcrumb-catalog"'),
    'La topbar proyecta un catálogo de ubicaciones autorizado por GestorModulos.'
);
$assert(
    !str_contains($contextNav, 'topbar.module_menu')
        && !str_contains($contextNav, 'topbar.actions')
        && !str_contains($contextNav, 'NEXGestión'),
    'El breadcrumb sustituye la marca y los menús desplegables de la topbar.'
);
$assert(str_contains($sidebar, "obtenerMontajes('topbar.actions'"), 'Los mounts de acciones rápidas permanecen disponibles en el panel lateral.');
$assert(str_contains($menuCatalog, "'clientes' => [") && str_contains($menuCatalog, "'prospectos' => [") && str_contains($menuCatalog, "'tareas' => ["), 'CRM declara submenús fijos para sus áreas operativas principales.');
$assert(str_contains($menuCatalog, "'type' => 'quick', 'key' => 'cliente'"), 'Clientes declara su alta rápida dentro del submenú.');
$assert(str_contains($menuCatalog, "'type' => 'quick', 'key' => 'calendar_event'"), 'Agenda declara Nuevo evento dentro del submenú.');
$assert(str_contains($menuCatalog, "'type' => 'quick', 'key' => 'formulario'"), 'Formularios declara Nuevo formulario dentro del submenú.');
$assert(str_contains($menuCatalog, 'use ($quickCreateAllowed)'), 'Las entradas de creación del CRM se filtran por permisos antes de renderizarse.');
$assert(
    str_contains($sidebar, 'WorkspaceMenuCatalog::quickActionsForViews(')
        && str_contains($sidebar, 'WorkspaceMenuCatalog::actionShortcutsForViews(')
        && substr_count($menuCatalog, "'type' => 'quick'") >= 8,
    'El catálogo de acciones se declara una sola vez y el panel lateral lo consume.'
);
$assert(
    str_contains($contextNav, 'data-workspace-breadcrumb-root-link')
        && str_contains($contextNav, 'data-workspace-breadcrumb-ancestor-link')
        && str_contains($contextNav, 'hx-target="#main-content"')
        && str_contains($contextNav, 'hx-push-url='),
    'Los ancestros de la miga conservan navegación HTML y navegación HTMX con URL visible.'
);
$assert(
    str_contains($breadcrumbRuntime, 'window.__workspaceBreadcrumbRuntime')
        && str_contains($breadcrumbRuntime, "'htmx:afterSwap'")
        && str_contains($breadcrumbRuntime, "'popstate'"),
    'El breadcrumb se actualiza tras swaps y navegación del historial sin duplicar listeners.'
);
$assert(str_contains($menuCatalog, "'formulario' => ['module' => 'formularios', 'permission' => 'formularios_builder.crear']"), 'Formularios usa su módulo y permiso de creación propios.');
$assert(str_contains($menuCatalog, 'isModuleEnabled($module)') && str_contains($menuCatalog, 'puedeAccederModulo($module'), 'Las altas de módulos opcionales exigen módulo habilitado y acceso de grupo.');
$assert(
    str_contains($admin, 'WorkspaceMenuCatalog::resolveQuickCreateAllowed(')
        && !str_contains($admin, '$quick_create_permissions'),
    'admin.php consume el mapa de permisos de alta rápida en vez de declararlo: un dato, un dueño.'
);
$assert(str_contains($admin, "openView('router.php?view=calendario&open_create=1')"), 'La acción Nuevo evento reutiliza la ruta del calendario.');
$assert(str_contains($admin, "openView('router.php?view=formularios_builder')"), 'La acción Nuevo formulario reutiliza el constructor existente.');
$assert(str_contains($admin, "openView('router.php?view=knowledge&modo=paginas')"), 'La acción Nueva página reutiliza la superficie de Conocimiento.');
$assert(str_contains($calendar, "get('open_create') === '1'") && str_contains($calendar, 'openCreateForm(new Date()'), 'El calendario abre el formulario de evento cuando recibe la intención contextual.');
$assert(str_contains($framework, 'workspace-breadcrumb-catalog'), 'El breadcrumb y su catálogo quedan documentados en el contrato de framework.');
$compactCss = (string) file_get_contents($baseDir . '/assets/css/crm-compact-base.css');
$assert(
    str_contains($contextNav, '<ol id="workspace-breadcrumb"')
        && !str_contains($contextNav, 'aria-haspopup="menu"')
        && !str_contains($compactCss, '.workspace-breadcrumb__menu'),
    'La topbar usa una miga semántica sin desplegable flotante.'
);
$assert(str_contains($compactCss, '.workspace-breadcrumb__current') && str_contains($compactCss, 'text-overflow: ellipsis;'), 'La ubicación actual se trunca de forma segura en pantallas estrechas.');

/* -------------------------------------------------------------------------
 * Encargo "agrupar ACCIONES por módulo" (2026-09, panel contextual del
 * shell ClickUp): quickActionsForViews() y actionShortcutsForViews()
 * etiquetan cada entrada con `view` -la vista de self::coreSubmenus() que la
 * originó-, dato que views/sidebar_clickup.php usa para repartir la pestaña
 * ACCIONES por módulo en vez de una lista plana
 * (views/partials/sidebar_clickup_panel.php, `_panel_subgroup`). Comprobado
 * sobre la salida REAL de las dos funciones, no sobre cadenas del fichero:
 * dos acciones de vistas distintas caen en `view` distinto (agrupables por
 * separado) y, si una vista aportara más de una acción del mismo tipo, caen
 * en el mismo `view` (mismo grupo).
 * ---------------------------------------------------------------------- */
require_once $baseDir . '/src/UI/WorkspaceMenuCatalog.php';
$quickCreateAllowedFixture = array_fill_keys(
    array_keys(\App\UI\WorkspaceMenuCatalog::QUICK_CREATE_PERMISSIONS),
    true
);

$groupedQuickActions = \App\UI\WorkspaceMenuCatalog::quickActionsForViews(
    ['clientes', 'tareas'],
    $quickCreateAllowedFixture,
    1
);
$quickActionsByView = [];
foreach ($groupedQuickActions as $quickActionItem) {
    $quickActionsByView[(string) ($quickActionItem['view'] ?? '')][] = (string) ($quickActionItem['key'] ?? '');
}
$assert(
    ($quickActionsByView['clientes'] ?? []) === ['cliente']
        && ($quickActionsByView['tareas'] ?? []) === ['tarea']
        && count($quickActionsByView) === 2,
    'quickActionsForViews() etiqueta cada acción con su vista de origen (`view`): "Nuevo cliente" y "Nueva tarea" -de vistas distintas- caen en cubos distintos, listos para agruparse por separado en el panel. Obtenido: ' . json_encode($quickActionsByView) . '.'
);

$groupedShortcuts = \App\UI\WorkspaceMenuCatalog::actionShortcutsForViews(
    ['clientes', 'tareas'],
    $quickCreateAllowedFixture,
    1
);
$shortcutsByView = [];
foreach ($groupedShortcuts as $shortcutItem) {
    $shortcutsByView[(string) ($shortcutItem['view'] ?? '')][] = (string) ($shortcutItem['title'] ?? '');
}
$assert(
    count($shortcutsByView['clientes'] ?? []) >= 2
        && count($shortcutsByView['tareas'] ?? []) >= 2
        && array_intersect($shortcutsByView['clientes'] ?? [], $shortcutsByView['tareas'] ?? []) === [],
    'actionShortcutsForViews() ya traía `view`: los atajos de Clientes ("Recientes", "Sin contacto 14 días"...) y los de Tareas ("Vencidas", "Para hoy"...) quedan en cubos por vista distintos, sin mezclarse en una lista plana. Obtenido: ' . json_encode($shortcutsByView) . '.'
);

// Dos acciones de la MISMA vista caen en el MISMO cubo: clientes aporta su
// alta rápida (quick) y varios atajos (link), todos con `view` === 'clientes'.
$clientesOnlyQuick = \App\UI\WorkspaceMenuCatalog::quickActionsForViews(['clientes'], $quickCreateAllowedFixture, 1);
$clientesOnlyShortcuts = \App\UI\WorkspaceMenuCatalog::actionShortcutsForViews(['clientes'], $quickCreateAllowedFixture, 1);
$clientesViews = array_unique(array_merge(
    array_column($clientesOnlyQuick, 'view'),
    array_column($clientesOnlyShortcuts, 'view')
));
$assert(
    $clientesViews === ['clientes']
        && count($clientesOnlyShortcuts) >= 2,
    'Varias acciones de la MISMA vista (el alta rápida y sus atajos de Clientes) comparten el mismo `view`, así que el panel las agrupa bajo un único encabezado. Obtenido: ' . implode(', ', $clientesViews) . '.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
