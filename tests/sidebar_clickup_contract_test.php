<?php

declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
// CRMUI-020c: la salida del lateral son tres archivos (orquestador + rail +
// panel contextual). El contrato se comprueba sobre la superficie completa; su
// reparto interno lo fija tests/core_shell_contract_test.php §9.
$sidebar = implode("\n", array_map(
    static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '',
    [
        $baseDir . '/views/sidebar_clickup.php',
        $baseDir . '/views/partials/sidebar_clickup_rail.php',
        $baseDir . '/views/partials/sidebar_clickup_panel.php',
    ]
));
$shellCss = (string) file_get_contents($baseDir . '/assets/css/crm-compact-base.css');
$themeCss = (string) file_get_contents($baseDir . '/assets/css/theme-runtime-v2.css');
$admin = (string) file_get_contents($baseDir . '/admin.php');
$iconMotion = (string) file_get_contents($baseDir . '/assets/js/core-clickup-sidebar-icon-motion.js');
$lineMdIcons = (string) file_get_contents($baseDir . '/src/UI/LineMdSidebarIcons.php');
$httpGate = (string) file_get_contents($baseDir . '/actions/_http_gate.php');
$router = (string) file_get_contents($baseDir . '/router.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

// CRMUI-020d: los CTAs "Crear" y los enlaces hijo vivían en los flyouts. Los
// destinos del shell son ahora los del panel, derivados del closure compartido,
// y las altas rápidas son botones data-quick-create del catálogo de acciones.
$assert(
    str_contains($sidebar, "hx-push-url=\"<?php echo s(\$panelLink['push_url']); ?>\"")
        && str_contains($sidebar, '$panelLink = $clickupEntryLink($panelEntry);'),
    'Los destinos del panel conservan URL e historial HTMX y salen del closure compartido, no del markup.'
);
$assert(
    str_contains($sidebar, 'data-quick-create="<?php echo s((string) $panelAction[\'key\']); ?>"')
        && str_contains($sidebar, 'WorkspaceMenuCatalog::quickActionsForViews('),
    'Las altas rápidas del panel reutilizan el disparador global data-quick-create y el catálogo compartido de acciones.'
);
$assert(str_contains($sidebar, 'window.__clickupSidebarActiveState'), 'El estado activo del sidebar se monta globalmente una sola vez.');
$assert(str_contains($sidebar, 'window.__clickupSidebarNavigationBindingsAttached'), 'Los listeners de navegación no se duplican tras swaps.');
$assert(str_contains($sidebar, '@click.outside="openUser = false"'), 'El menú de perfil del rail se cierra al pulsar fuera.');
// El modelo nuevo (CRMUI-020d): el rail conmuta grupos y el panel muestra el
// grupo activo con sus dos secciones. No hay capa flotante que sincronizar.
$assert(
    str_contains($sidebar, 'data-clickup-rail-group="<?php echo s($railGroupKey); ?>"')
        && str_contains($sidebar, 'setSidebarGroup(<?php echo $railGroupJs; ?>)')
        && !preg_match('/data-clickup-rail-group[^>]*(href=|hx-get)/s', $sidebar),
    'Cada grupo pinta un botón del rail que conmuta el panel en vez de navegar.'
);
$assert(
    str_contains($sidebar, 'data-clickup-panel-group="<?php echo s($panelGroupKey); ?>"')
        && str_contains($sidebar, 'data-clickup-panel-group-title="<?php echo s((string) $panelHeaderGroup[\'key\']); ?>"')
        && str_contains($sidebar, '.clickup-context-panel__group.is-active'),
    'El panel muestra el menú del grupo activo, con su nombre en la cabecera, conmutado por clase y no por x-show.'
);
$assert(
    str_contains($sidebar, '>Navegación</span>') && str_contains($sidebar, '>Acciones</span>'),
    'El menú del grupo se divide en NAVEGACIÓN y ACCIONES.'
);
$assert(
    !str_contains($shellCss, 'is-flyout-open')
        && !str_contains($shellCss, 'var(--nxg-z-shell) + 20')
        && !str_contains($shellCss, 'clickup-pin-menu'),
    'Sin flyouts ni menú de pines no queda capa elevada permanente para ninguno de los dos en el contrato de capas del shell.'
);
// El bloque "Más" desapareció con los flyouts: sus módulos secundarios viven
// ahora en el grupo que les corresponde dentro del panel.
$assert(
    !str_contains($sidebar, 'clickup-more-panel')
        && !str_contains($sidebar, 'clickup-more-grid')
        && !str_contains($sidebar, 'clickup-more-item')
        && !str_contains($sidebar, 'clickup-more-search')
        && !str_contains($themeCss, 'clickup-more-'),
    'No quedan restos del lanzador "Más" en el markup, su CSS local ni el puente Theme V2.'
);
$assert(
    str_contains($sidebar, '.clickup-panel-item {') && str_contains($sidebar, 'min-height: 32px;')
        && str_contains($sidebar, 'font-size: 11px;') && str_contains($sidebar, 'letter-spacing: 0.05em;')
        && str_contains($sidebar, 'border-left: 2px solid transparent;'),
    'La geometría del menú sigue la referencia: secciones de 11 px en mayúsculas con tracking-wider, ítems de 32 px y activo con borde izquierdo de acento.'
);
$assert(
    !str_contains($admin, 'window.Alpine.initTree(target)')
        && !str_contains($admin, "el.getAttribute('data-alpine-inited')"),
    'El swap del sidebar delega un único montaje en el observer nativo de Alpine 3.'
);
$assert(
    str_contains($admin, 'requestAnimationFrame(finishSidebarSwap)')
        && !str_contains($admin, "new CustomEvent('crm-sidebar-open-flyout'")
        && !str_contains($admin, 'crmCloseSidebarFlyouts'),
    'El cierre del swap sigue esperando al montaje Alpine y ya no reabre ni cierra flyouts.'
);
$assert(
    str_contains($admin, 'window.__sidebarClickupRefreshQueued = true')
        && str_contains($admin, 'finishSidebarClickupRefresh()'),
    'Los eventos sidebarActualizado concurrentes se serializan en una única revalidación pendiente.'
);
// Antes hacía falta una ventana de intención de puntero porque el menú se abría
// al pasar el ratón. Con el panel el menú se abre al pulsar, así que la
// propiedad que hay que fijar es la contraria: ni hover ni temporizadores.
$assert(
    !str_contains($sidebar, 'flyoutCloseDelay')
        && !str_contains($sidebar, 'handleFlyoutEnter')
        && !str_contains($sidebar, '@mouseenter')
        && !str_contains($sidebar, 'setTimeout'),
    'El menú de un grupo se abre al pulsar: no queda apertura por hover ni temporizador de cierre.'
);
$assert(
    str_contains($themeCss, '#sidebar-clickup-shell .core-pines-navmenu')
        && str_contains($themeCss, '--ds-component-sidebar-background')
        && str_contains($themeCss, '#sidebar-clickup-shell .clickup-context-panel')
        && !str_contains($themeCss, 'clickup-pin-menu'),
    'Theme V2 cubre las superficies vivas del sidebar ClickUp -panel contextual y menú de perfil del rail- y ya no arrastra reglas del menú de pines retirado.'
);
$assert(
    str_contains($sidebar, 'LineMdSidebarIcons::forView($panelViewId)')
        && str_contains($sidebar, 'LineMdSidebarIcons::forView($iconKey)')
        && str_contains($lineMdIcons, "'dashboard' => 'home'")
        && str_contains($lineMdIcons, "'gestion' => 'briefcase'")
        && str_contains($lineMdIcons, '--ds-component-sidebar-animatediconbackground'),
    'El icono de un grupo y el de una entrada del panel salen de la familia Line MD local, con semántica por vista y fondo Theme V2.'
);
$assert(
    str_contains($admin, 'assets/js/core-clickup-sidebar-icon-motion.js')
        && str_contains($iconMotion, 'getTotalLength')
        && str_contains($iconMotion, "dataset.clickupIconMotionBound")
        && str_contains($lineMdIcons, 'clickup-line-md-stroke')
        && str_contains($lineMdIcons, 'pathLength="1"')
        && str_contains($lineMdIcons, '--clickup-line-md-duration:')
        && str_contains($lineMdIcons, '--clickup-line-md-stagger:')
        && str_contains($sidebar, 'var(--clickup-line-md-duration, .3s)')
        && str_contains($sidebar, 'calc(var(--clickup-line-md-order, 0) * var(--clickup-line-md-stagger, .2s))')
        && str_contains($sidebar, '.clickup-main-item:hover')
        && str_contains($admin, '$clickup_icon_motion_js_url_versioned')
        && str_contains($iconMotion, 'prefers-reduced-motion'),
    'Line MD usa construcción CSS secuencial y los iconos externos conservan el runtime delegado con alternativa sin movimiento.'
);

/* -------------------------------------------------------------------------
 * Retirada completa de la personalización del sidebar: ni pines, ni arrastre,
 * ni menú contextual, ni orden por usuario, ni "aplicar a todos". El rail lo
 * determinan el catálogo de módulos instalados y los permisos del grupo.
 * ---------------------------------------------------------------------- */

$assert(
    !str_contains($sidebar, '.clickup-pin-strip {')
        && !str_contains($sidebar, '.clickup-pin-strip__track {')
        && !str_contains($sidebar, 'clickup-pin-menu'),
    'No queda CSS ni markup del menú de pines ni de la franja de accesos directos retirada en CRMUI-020g.'
);
$assert(
    !str_contains($sidebar, 'data-clickup-sort-track')
        && !str_contains($sidebar, 'data-clickup-sortable')
        && !str_contains($sidebar, 'data-clickup-pin-target')
        && !str_contains($sidebar, 'data-clickup-pinned')
        && !str_contains($sidebar, 'data-view-title'),
    'El markup del rail y del panel ya no declara atributos de arrastre ni de fijado.'
);
$assert(
    !str_contains($sidebar, '__clickupPinContextMenu')
        && !str_contains($sidebar, '__clickupSidebarSortRuntime')
        && !str_contains($sidebar, 'clickupTransferBound')
        && !str_contains($sidebar, 'clickupSortLifecycleBound'),
    'Los guards de los runtimes retirados desaparecen: ninguno queda colgando para romper en el primer refresco tras el despliegue.'
);
$assert(
    !is_file($baseDir . '/src/UI/ClickupSidebarPins.php')
        && !is_file($baseDir . '/actions/usuarios/sidebar_clickup_pin.php')
        && !is_file($baseDir . '/actions/modulos/save_sidebar_desktop_defaults.php'),
    'El servicio de pines y sus dos endpoints se borran: no queda superficie que escriba una preferencia que ya nadie lee.'
);
$assert(
    !str_contains($httpGate, 'sidebar_clickup_pin.php')
        && !str_contains($router, 'save_sidebar_desktop_defaults'),
    'Las rutas de los endpoints retirados se limpian del gate HTTP y del router: no queda una ruta viva sin fichero.'
);
// La NAVEGACIÓN por grupos no es personalización y sobrevive intacta, igual
// que los dos atributos que lee __clickupSidebarActiveState en el panel.
$assert(
    str_contains($sidebar, 'data-clickup-rail-group="<?php echo s($railGroupKey); ?>"')
        && str_contains($sidebar, 'data-clickup-main-item="1"')
        && str_contains($sidebar, 'data-view-id="<?php echo s($panelViewId); ?>"'),
    'El conmutador de grupos del rail y el marcado de vista activa del panel se conservan.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
