<?php

declare(strict_types=1);

/**
 * Contrato del shell persistente del CRM — prueba de caracterización.
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md
 * Lote: CRMUI-010 del plan
 * PROMPTS/planes/activos/plan-mini-dashboard-core-cuatro-bloques.md
 *
 * Fija los invariantes estructurales del shell (regiones, orden de inclusión,
 * lifecycle HTMX, guards de listener único y geometría) ANTES de rediseñar el
 * markup en CRMUI-020. No cubre catálogo/pines/flyouts: eso pertenece a
 * tests/sidebar_clickup_contract_test.php, ni la frontera escritorio/drawer,
 * que pertenece a tests/sidebar_responsive_configuration_contract_test.php.
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);

$admin = (string) file_get_contents($baseDir . '/admin.php');
$router = (string) file_get_contents($baseDir . '/router.php');
// CRMUI-020c: la salida del lateral vive en tres archivos (orquestador, rail y
// panel contextual). El "sidebar" del contrato es la superficie completa: los
// barridos de literales y de guards deben cubrir también los partials.
$sidebarOrchestrator = (string) file_get_contents($baseDir . '/views/sidebar_clickup.php');
$sidebarRailPath = $baseDir . '/views/partials/sidebar_clickup_rail.php';
$sidebarPanelPath = $baseDir . '/views/partials/sidebar_clickup_panel.php';
$sidebarRail = is_file($sidebarRailPath) ? (string) file_get_contents($sidebarRailPath) : '';
$sidebarPanel = is_file($sidebarPanelPath) ? (string) file_get_contents($sidebarPanelPath) : '';
$sidebar = $sidebarOrchestrator . "\n" . $sidebarRail . "\n" . $sidebarPanel;
$contextNav = (string) file_get_contents($baseDir . '/views/partials/core_workspace_context_nav.php');
$iconMotion = (string) file_get_contents($baseDir . '/assets/js/core-clickup-sidebar-icon-motion.js');
$shellCss = (string) file_get_contents($baseDir . '/assets/css/crm-compact-base.css');
$themeCss = (string) file_get_contents($baseDir . '/assets/css/theme-runtime-v2.css');
$schema = (string) file_get_contents($baseDir . '/src/Themes/ThemeSchema.php');
$catalogService = (string) file_get_contents($baseDir . '/src/UI/ClickupSidebarCatalog.php');
$contract = (string) file_get_contents($baseDir . '/PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md');

$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. Regiones del shell: identificadores que son contrato público.
 * ---------------------------------------------------------------------- */

$assert(
    str_contains($admin, 'id="app-shell"'),
    'El contenedor raíz del shell conserva el identificador #app-shell.'
);
$assert(
    str_contains($admin, 'id="workspace-main"'),
    'La columna de trabajo conserva el identificador #workspace-main.'
);
$assert(
    str_contains($admin, 'id="workspace-header"')
        && str_contains($admin, 'data-ds-component="app-topbar"'),
    'La topbar conserva #workspace-header y su componente Theme V2 app-topbar.'
);
$assert(
    str_contains($admin, 'id="workspace-mobile-header"')
        && str_contains($admin, 'id="mobile-sidebar-backdrop"'),
    'La cabecera móvil y el backdrop del drawer conservan sus identificadores.'
);
$assert(
    str_contains($admin, 'id="main-content"')
        && str_contains($admin, 'hx-history-elt')
        && str_contains($admin, 'hx-sync="this:replace"')
        && str_contains($admin, 'data-ds-page-root="1"'),
    'El lienzo #main-content conserva historial HTMX, sincronización de swaps y raíz de página Theme V2.'
);
$assert(
    str_contains($admin, 'data-ds-page="<?php echo s($default_view); ?>"')
        && str_contains($admin, 'data-ds-view-family='),
    'El lienzo publica la vista y la familia de vista que resuelve Theme V2.'
);
$assert(
    str_contains($admin, 'id="spotlight-modal"')
        && str_contains($admin, 'data-spotlight-open="1"')
        && str_contains($admin, 'id="accessibility-modal"')
        && str_contains($admin, 'id="launchpad-overlay"'),
    'Los overlays de nivel shell (Spotlight, accesibilidad y Launchpad) siguen colgando del shell y no de la vista.'
);

/* -------------------------------------------------------------------------
 * 2. El sidebar vive dentro de #sidebar-clickup-shell y es el target del refresco.
 * ---------------------------------------------------------------------- */

$shellOpen = strpos($admin, 'id="sidebar-clickup-shell"');
$sidebarInclude = strpos($admin, "include __DIR__ . '/views/sidebar_clickup.php'");
$assert(
    $shellOpen !== false && $sidebarInclude !== false && $shellOpen < $sidebarInclude,
    '#sidebar-clickup-shell envuelve el include de views/sidebar_clickup.php.'
);
$assert(
    str_contains($admin, ':class="sidebarExpanded ? \'is-expanded\' : \'\'"'),
    'El estado expandido se proyecta al DOM mediante la clase .is-expanded.'
);
// Lote «panel del CRM base» (2026-09): el refresco apunta a una capa SIN
// estado dentro del shell, nunca al nodo que guarda el x-data.
//
// Origen: un modulo externo registro un `htmx:beforeSwap` global que hacia
// Alpine.destroyTree(e.detail.target). Con el shell como objetivo, cada
// refresco del sidebar -uno por navegacion- destruia su componente: htmx
// repoblaba el interior, Alpine montaba los hijos nuevos, pero el envoltorio
// se quedaba sin efectos, dejaba de proyectar .is-expanded y el lateral no
// volvia a abrirse. El core no puede impedir ese gancho; si puede no ofrecerle
// un objetivo con estado.
$surfaceOpen = strpos($admin, 'id="sidebar-clickup-surface"');
$assert(
    $surfaceOpen !== false && $shellOpen < $surfaceOpen && $surfaceOpen < $sidebarInclude,
    'Una capa sin estado, #sidebar-clickup-surface, envuelve el include dentro del shell.'
);
$assert(
    str_contains($admin, "window.htmx.ajax('GET', 'router.php?view=sidebar_clickup_fragment&' + currentSidebarContext, { target: '#sidebar-clickup-surface', swap: 'innerHTML' })")
        && !str_contains($admin, "{ target: '#sidebar-clickup-shell', swap:"),
    'El refresco del sidebar reemplaza el interior de la capa sin estado, nunca el nodo del x-data.'
);
$assert(
    substr_count($admin, "target.id !== 'sidebar-clickup-surface'") === 2
        && !str_contains($admin, "target.id !== 'sidebar-clickup-shell'"),
    'Los manejadores del refresco reconocen el objetivo por la capa, no por el shell.'
);
$assert(
    preg_match('/#sidebar-clickup-surface\s*\{\s*display:\s*contents;/', $admin) === 1,
    'La capa no participa en la caja: display:contents mantiene rail y panel como hijos del shell.'
);
$assert(
    str_contains($router, "\$view === 'sidebar_clickup_fragment'")
        && str_contains($router, "include __DIR__ . '/views/sidebar_clickup.php';"),
    'router.php expone sidebar_clickup_fragment y re-renderiza la vista completa del sidebar.'
);
$assert(
    str_contains($admin, "'router.php?view=sidebar_menu_fragment&'")
        && str_contains($admin, "'router.php?view=topbar_icons_fragment'")
        && str_contains($admin, "'router.php?view=launchpad_fragment'"),
    'El ciclo sidebarActualizado refresca drawer móvil, utilidades de topbar y catálogo del Launchpad.'
);
$assert(
    str_contains($admin, 'window.__sidebarClickupRefreshing')
        && str_contains($admin, 'window.__sidebarClickupRefreshQueued')
        && str_contains($admin, "document.body.dispatchEvent(new Event('sidebarActualizado'))"),
    'Los eventos sidebarActualizado concurrentes se serializan en una única revalidación.'
);
$assert(
    str_contains($admin, 'isModuleCatalogLifecycleMutation')
        && str_contains($admin, "window.dispatchEvent(new Event('crm-sidebar-revalidate'))")
        && str_contains($router, 'HX-Trigger: {"crm-sidebar-revalidate": true}'),
    'El ciclo de módulos revalida el shell incluso desde Configuración y usa la compuerta deduplicada del sidebar.'
);
// CRMUI-020d: ya no hay flyout que restaurar. Lo que debe sobrevivir al swap es
// el grupo abierto del panel, y sobrevive porque su x-data cuelga del
// contenedor, cuyo innerHTML se reemplaza sin reemplazar el nodo.
$assert(
    !str_contains($admin, 'data-restore-flyout')
        && !str_contains($admin, 'crm-sidebar-open-flyout')
        && str_contains($admin, 'requestAnimationFrame(finishSidebarSwap)'),
    'El swap del shell no reabre ningún flyout y sigue cerrando su ciclo en el frame siguiente.'
);
$assert(
    // Lo que importa es que el x-data siga viviendo EN el shell; entre medias
    // puede haber otros atributos (hoy `data-scroll-allow-top`).
    preg_match('/id="sidebar-clickup-shell"[^>]*\sx-data="\{/s', $admin) === 1
        && str_contains($admin, "localStorage.getItem('sideshell_panel_group')")
        && str_contains($admin, "localStorage.setItem('sideshell_panel_group'"),
    'El grupo abierto vive en el x-data de #sidebar-clickup-shell (que el swap no reemplaza) y se persiste en localStorage.'
);

/* -------------------------------------------------------------------------
 * 3. Superficies principales del shell y catálogo del breadcrumb.
 * ---------------------------------------------------------------------- */

$contextNavInclude = strpos($admin, "include __DIR__ . '/views/partials/core_workspace_context_nav.php'");
$assert(
    $sidebarInclude !== false && $contextNavInclude !== false,
    'El shell conserva el sidebar y la navegación contextual como superficies independientes.'
);
$assert(
    str_contains($admin, '$menu_modular = $gestor_modulos->obtenerNavegacionModular($current_group_id);'),
    'admin.php resuelve $menu_modular una sola vez desde GestorModulos.'
);
$assert(
    str_contains($contextNav, 'obtenerContextosNavegacionVistas')
        && str_contains($contextNav, 'id="workspace-breadcrumb-catalog"')
        && str_contains($contextNav, 'id="workspace-context-nav"'),
    'La navegación contextual publica #workspace-context-nav con su catálogo autorizado de ubicaciones.'
);

/* -------------------------------------------------------------------------
 * 4. Listeners únicos y ausencia de remontaje manual de Alpine.
 * ---------------------------------------------------------------------- */

$assert(str_contains($sidebar, 'window.__clickupSidebarActiveState'), 'Guard de montaje único: __clickupSidebarActiveState.');
$assert(str_contains($sidebar, 'window.__clickupSidebarNavigationBindingsAttached'), 'Guard de montaje único: __clickupSidebarNavigationBindingsAttached.');
// La personalización del sidebar se retiró por completo: los guards
// __clickupPinContextMenu, __clickupSidebarSortRuntime, clickupTransferBound y
// clickupSortLifecycleBound desaparecen con sus runtimes. Un guard superviviente
// sin su runtime rompería en el primer refresco, así que se comprueba su
// ausencia en vez de su montaje único.
$assert(
    !str_contains($sidebar, '__clickupPinContextMenu')
        && !str_contains($sidebar, '__clickupSidebarSortRuntime')
        && !str_contains($sidebar, 'clickupTransferBound')
        && !str_contains($sidebar, 'clickupSortLifecycleBound'),
    'Los guards de los runtimes de personalización retirados no sobreviven a su runtime.'
);
$assert(
    str_contains($iconMotion, 'dataset.clickupIconMotionBound')
        && str_contains($iconMotion, "SHELL_SELECTOR = '#sidebar-clickup-shell'"),
    'Guard de montaje único: dataset.clickupIconMotionBound, anclado a #sidebar-clickup-shell.'
);
$assert(
    !str_contains($admin, 'Alpine.initTree'),
    'El ciclo de refresco del shell no llama a Alpine.initTree: el montaje lo resuelve el observer de Alpine 3.'
);

/* -------------------------------------------------------------------------
 * 5. Drawer móvil legacy: un único sidebar por debajo de 1024 px.
 * ---------------------------------------------------------------------- */

$assert(
    str_contains($admin, 'hidden h-full min-h-0 shrink-0 overflow-visible lg:flex'),
    'El shell ClickUp sólo se pinta en escritorio (lg:flex).'
);
$assert(
    str_contains($admin, '<div class="lg:hidden">')
        && str_contains($admin, 'id="sidebar-menu-container"'),
    'Por debajo de 1024 px sigue existiendo un único drawer con #sidebar-menu-container.'
);
$assert(
    str_contains($admin, "include __DIR__ . '/views/sidebar_menu.php'")
        && str_contains($admin, "include __DIR__ . '/views/sidebar_admin_menu.php'"),
    'El drawer móvil conserva sus dos includes según contexto (CRM y Configuración).'
);
$assert(
    str_contains($admin, 'id="workspace-mobile-header" class="lg:hidden'),
    'La cabecera móvil no se pinta en escritorio.'
);
// CRMUI-062: el escritorio vuelve al shell ClickUp tras probar el árbol legacy
// en vivo. Lo que el contrato protege NO es cuál de los dos gana -ya cambió dos
// veces-, sino que la elección tenga un único dueño y que encender uno no
// desmonte el otro: el shell ClickUp se conserva entero en su rama.
$assert(
    str_contains($admin, "\$sidebar_style = 'clickup';")
        && substr_count($admin, '$sidebar_style = ') === 1
        && substr_count($admin, "\$sidebar_style === 'clickup'") === 1,
    'Una sola constante elige shell de escritorio y hoy vale clickup: $sidebar_style.'
);
$assert(
    str_contains($admin, 'id="sidebar-clickup-shell"')
        && str_contains($admin, "include __DIR__ . '/views/sidebar_clickup.php'")
        && is_file($baseDir . '/views/sidebar_clickup.php')
        && is_file($baseDir . '/src/UI/ClickupSidebarCatalog.php'),
    'El shell ClickUp sigue intacto en su rama: encender el legacy no lo retira.'
);
$assert(
    str_contains($admin, 'data-sidebar-rail="<?php echo $sidebar_colapsado')
        && str_contains($admin, ":data-sidebar-rail=\"sidebarCollapsed ? 'collapsed' : 'expanded'\"")
        && str_contains($shellCss, '.nxg-rail[data-sidebar-rail="collapsed"]'),
    'El carril legacy declara su estado en data-sidebar-rail y lo proyecta el CSS, no un x-show por etiqueta.'
);

/* -------------------------------------------------------------------------
 * 6. Estado expandido/colapsado: fuente de verdad por dispositivo.
 * ---------------------------------------------------------------------- */

$assert(
    substr_count($admin, "localStorage.getItem('crm_sidebar_clickup_expanded_v2')") === 2
        && str_contains($admin, "localStorage.setItem('crm_sidebar_clickup_expanded_v2'"),
    'El estado expandido del sidebar vive en localStorage por dispositivo bajo crm_sidebar_clickup_expanded_v2.'
);

// CRMUI-020c: el destino aprobado es un shell de DOS niveles en escritorio, asi
// que la ausencia de preferencia debe abrir el panel contextual. Si el valor por
// defecto vuelve a ser colapsado, el rediseno queda invisible para todo usuario
// que no haya tocado nunca el toggle.
$assert(
    str_contains($admin, 'storedExpanded === null ? true : storedExpanded === ')
        && str_contains($admin, 'stored === null ? true : stored === '),
    'Sin preferencia guardada el shell arranca expandido (rail + panel), tanto en el pre-paint como en Alpine.'
);
$assert(
    str_contains($admin, "key: 'sidebar_colapsado'"),
    'sidebarCollapsed sigue siendo preferencia de servidor y no la fuente de verdad del rail de escritorio.'
);

/* -------------------------------------------------------------------------
 * 7. Geometría: una medida, una definición (CRMUI-020b).
 *
 * CRMUI-010 caracterizó la duplicación 52/172 en cuatro sitios. CRMUI-020b la
 * sustituye por token Theme V2 + una única variable CSS derivada. Estas
 * aserciones exigen fuente única y cero literales: si vuelve a aparecer un
 * literal de ancho o alto fuera del bloque de definición, deben fallar, nunca
 * relajarse.
 * ---------------------------------------------------------------------- */

// 7.1 Tokens de anchura en el schema, con los nombres del contrato.
$assert(
    str_contains($schema, "'railWidth' => '56px',")
        && str_contains($schema, "'panelWidth' => '224px',"),
    'component.sidebar declara railWidth (56px) y panelWidth (224px) en src/Themes/ThemeSchema.php.'
);
$sidebarSchemaBlock = (string) (preg_match(
    "/'sidebar' => \[(.*?)\n {20}\],/s",
    $schema,
    $sidebarSchemaMatch
) === 1 ? $sidebarSchemaMatch[1] : '');
$assert(
    $sidebarSchemaBlock !== ''
        && !str_contains($sidebarSchemaBlock, "'width' =>")
        && !str_contains($sidebarSchemaBlock, "'collapsedWidth' =>"),
    'El schema NO registra width/collapsedWidth en component.sidebar: eran tokens huérfanos (248px/72px) de los temas retirados y registrarlos rompería el shell en silencio.'
);
$installedThemes = glob($baseDir . '/themes/*.json') ?: [];
$orphanWidthThemes = [];
foreach ($installedThemes as $themeFile) {
    $themeTokens = json_decode((string) file_get_contents($themeFile), true);
    $themeSidebar = $themeTokens['tokens']['component']['sidebar'] ?? [];
    if (isset($themeSidebar['width']) || isset($themeSidebar['collapsedWidth'])) {
        $orphanWidthThemes[] = basename($themeFile);
    }
}
$assert(
    $orphanWidthThemes === [],
    'Ningún tema instalado declara los tokens huérfanos component.sidebar.width/collapsedWidth. Con ellos: ' . implode(', ', $orphanWidthThemes) . '.'
);

// 7.2 Una sola definición por medida, en assets/css/theme-runtime-v2.css.
$assert(
    substr_count($themeCss, '--sidebar-clickup-rail-width: var(--ds-component-sidebar-railwidth, 56px);') === 1
        && substr_count($themeCss, '--sidebar-clickup-panel-width: var(--ds-component-sidebar-panelwidth, 224px);') === 1
        && substr_count($themeCss, '--sidebar-clickup-collapsed-width: var(--sidebar-clickup-rail-width);') === 1
        && substr_count($themeCss, '--sidebar-clickup-expanded-width: calc(var(--sidebar-clickup-rail-width) + var(--sidebar-clickup-panel-width));') === 1,
    'La anchura del lateral se define UNA sola vez, derivada de los tokens Theme V2: rail, panel, colapsado (= rail) y expandido (= rail + panel).'
);
$assert(
    substr_count($themeCss, '--nxg-topbar-height: var(--ds-component-topbar-height, 44px);') === 1,
    'La altura de la topbar se define UNA sola vez, derivada de component.topbar.height.'
);
$assert(
    substr_count($themeCss, '--nxg-canvas-padding: 1rem;') === 1
        && substr_count($themeCss, '--nxg-canvas-padding: 1.25rem;') === 1
        && str_contains($themeCss, '@media (min-width: 768px)'),
    'El padding del lienzo se define UNA sola vez (16 px, 20 px desde 768 px). Se recorto desde los 24/32 px de la referencia a peticion del usuario: el hueco hacia el sidebar era el triple que la separacion entre widgets.'
);

// 7.3 Cero literales concurrentes en los consumidores.
$geometryLiterals = [];
// 2.65rem no entra en el barrido: .nx-store-card__icon lo usa para su propio
// icono y no es geometría del shell. Se comprueba aparte por declaración.
foreach (['52px', '172px', '4.25rem', 'min-height: 2.65rem'] as $literal) {
    $count = substr_count($sidebar, $literal)
        + substr_count($admin, $literal)
        + substr_count($shellCss, $literal)
        + substr_count($themeCss, $literal);
    if ($count > 0) {
        $geometryLiterals[] = $literal . '×' . $count;
    }
}
$assert(
    $geometryLiterals === [],
    'Ni la vista, ni admin.php, ni las dos hojas del shell repiten ya los literales de geometría retirados. Encontrados: ' . implode(', ', $geometryLiterals) . '.'
);
$assert(
    !str_contains($admin, 'min-height: 3rem;'),
    'admin.php ya no declara min-height: 3rem para #workspace-header: la altura la fija el token.'
);
$assert(
    !str_contains($themeCss, 'padding: clamp(1rem, 1.4vw, 1.5rem)')
        && !str_contains($admin, 'p-4 md:p-5 xl:p-6'),
    'El lienzo ya no compite entre clases Tailwind y el clamp() de Theme V2.'
);

// 7.4 Los consumidores leen la variable sin fallback literal propio.
// CRMUI-020d: los `left` de los flyouts eran los otros dos consumidores de la
// variable en crm-compact-base.css y desaparecieron con los flyouts. Los que
// quedan siguen leyéndola sin fallback literal propio.
$assert(
    str_contains($admin, 'width: var(--sidebar-clickup-collapsed-width) !important;')
        && str_contains($admin, 'width: var(--sidebar-clickup-expanded-width) !important;')
        && str_contains($sidebar, 'width: var(--sidebar-clickup-collapsed-width) !important;')
        && !str_contains($shellCss, 'core-pines-navmenu--flyout'),
    'Shell y aside consumen la variable de anchura sin repetir ningún literal como fallback, y la hoja del shell ya no ancla flyouts.'
);
$assert(
    str_contains($admin, 'min-height: var(--nxg-topbar-height);')
        && str_contains($themeCss, 'min-height: var(--nxg-topbar-height);')
        && str_contains($admin, 'padding: var(--nxg-canvas-padding);'),
    'Cabecera y lienzo consumen la altura y el padding únicos por variable.'
);
$assert(
    !str_contains($sidebar, '--sidebar-clickup-collapsed-width:')
        && !str_contains($sidebar, '--sidebar-clickup-expanded-width:'),
    'views/sidebar_clickup.php ya no define la anchura: sólo la consume.'
);

// 7.5 La cabecera vuelve al flujo: sin dock flotante ni compensaciones.
$assert(
    !str_contains($shellCss, 'body:not(.admin-workspace):has(#sidebar-clickup-shell.is-expanded) #workspace-header')
        && !str_contains($shellCss, 'padding-top: 4.25rem !important;'),
    'Al salir del dock desaparecen sus dos consumidores de anchura: el left de .is-expanded y el padding-top compensatorio del lienzo.'
);
$dockBlock = (string) (preg_match(
    '/body:not\(\.admin-workspace\) #workspace-header \{(.*?)\n {4}\}/s',
    $shellCss,
    $dockMatch
) === 1 ? $dockMatch[1] : '');
$assert(
    $dockBlock !== ''
        && !str_contains($dockBlock, 'position: fixed')
        && !str_contains($dockBlock, 'border-radius: .8rem')
        && !str_contains($dockBlock, 'backdrop-filter: blur')
        && str_contains($dockBlock, 'border-bottom: 1px solid'),
    'La cabecera de escritorio está en flujo: sin position fixed, sin radio, sin sombra ni backdrop-filter, y con border-bottom sutil.'
);
$assert(
    !str_contains($admin, 'backdrop-blur-md z-[170]')
        && str_contains($admin, 'id="workspace-header" data-ds-component="app-topbar"')
        && str_contains($admin, 'id="topbar-icons-container"')
        && str_contains($admin, 'data-spotlight-open="1"')
        && str_contains($admin, 'data-launchpad-open'),
    'La cabecera pierde el desenfoque pero conserva íntegro su contenido: navegación contextual, utilidades, Spotlight y Launchpad.'
);

// 7.6 Estado del lateral resuelto antes del primer pintado.
$headEnd = strpos($admin, '</head>');
$prepaintAt = strpos($admin, 'window.__nxgShellPrepaint');
$assert(
    $headEnd !== false && $prepaintAt !== false && $prepaintAt < $headEnd,
    'El script que resuelve el estado del lateral es inline y vive en el <head>, antes del primer pintado.'
);
$assert(
    str_contains($admin, "root.setAttribute('data-sidebar-expanded', expanded ? '1' : '0');")
        && str_contains($admin, "root.classList.add('nxg-no-transitions');")
        && str_contains($admin, 'html[data-sidebar-expanded="1"] #sidebar-clickup-shell,')
        && str_contains($admin, 'html.nxg-no-transitions #sidebar-clickup-shell *'),
    'El estado se publica en <html> y el CSS lo proyecta al shell con las transiciones desactivadas hasta el relevo.'
);
$assert(
    str_contains($admin, "document.addEventListener('alpine:initialized'")
        && str_contains($admin, "root.removeAttribute('data-sidebar-expanded');")
        && substr_count($admin, "localStorage.getItem('crm_sidebar_clickup_expanded_v2')") === 2,
    'El puente se retira en cuanto Alpine proyecta .is-expanded y no aparece una tercera vía de persistencia.'
);

// 7.7 Limpieza del lote de temas: los selectores por tema retirado no existen.
$assert(
    !str_contains($themeCss, 'data-ds-theme="ai-labs"')
        && !str_contains($themeCss, 'data-ds-theme="atlas-command"'),
    'assets/css/theme-runtime-v2.css no conserva bloques de temas desinstalados que ya no pueden coincidir.'
);

$assert(
    str_contains($admin, 'body.admin-workspace #sidebar-clickup-shell,')
        && str_contains($admin, 'body.admin-workspace #legacy-sidebar-shell'),
    'Modo Admin oculta el sidebar en escritorio: decisión declarada abierta en el contrato del shell.'
);

/* -------------------------------------------------------------------------
 * 8. Datos del sidebar que no pueden perderse al separar rail y panel.
 *
 * CRMUI-010 buscaba estos nombres como texto dentro de la vista. Tras
 * CRMUI-020a el cálculo vive en src/UI/ClickupSidebarCatalog.php, así que
 * comprobar el literal en la vista sólo verificaba un comentario o una
 * inicialización vacía. Estas aserciones comprueban la propiedad real: el
 * servicio produce la superficie de datos y la vista la recibe en scope.
 * ---------------------------------------------------------------------- */

require_once $baseDir . '/src/UI/ClickupSidebarCatalog.php';
$catalogClass = \App\UI\ClickupSidebarCatalog::class;

$navigationDoc = (new ReflectionMethod($catalogClass, 'buildNavigation'))->getDocComment() ?: '';
$metricsDoc = (new ReflectionMethod($catalogClass, 'loadMetrics'))->getDocComment() ?: '';

$assert(
    str_contains($catalogService, "'main_items' => \$main_items,")
        && str_contains($navigationDoc, 'main_items:')
        && str_contains($sidebar, 'extract(ClickupSidebarCatalog::buildNavigation('),
    'El catálogo principal $main_items lo produce ClickupSidebarCatalog::buildNavigation() y la vista lo recibe por extract().'
);
$assert(
    str_contains($catalogService, "'more_items' => \$more_items,")
        && str_contains($navigationDoc, 'more_items:'),
    'El catálogo secundario $more_items lo produce ClickupSidebarCatalog::buildNavigation().'
);
$assert(
    str_contains($catalogService, "'kpis_reales' => \$kpis_reales,")
        && str_contains($metricsDoc, 'kpis_reales:')
        && str_contains($sidebar, 'extract(ClickupSidebarCatalog::loadMetrics('),
    'Los contadores $kpis_reales los produce ClickupSidebarCatalog::loadMetrics() y la vista los recibe por extract().'
);
$assert(
    str_contains($catalogService, "'sidebar_badges' => \$sidebar_badges,")
        && str_contains($metricsDoc, 'sidebar_badges:'),
    'Los badges $sidebar_badges los produce ClickupSidebarCatalog::loadMetrics().'
);
$assert(
    substr_count($catalogService, "\$sidebarMetricsCacheKey = 'sidebar_clickup:metrics:v2:group:'") === 1
        && str_contains($catalogService, 'app_cache()->set($sidebarMetricsCacheKey')
        && !preg_match('/^(?!\s*\/\/).*\$sidebarMetricsCacheKey\s*=/m', $sidebar),
    'La clave de caché de contadores se calcula una sola vez, dentro del servicio, y no reaparece como código en la vista.'
);
// La membresía del rail dejó de ser una preferencia del usuario: el servicio
// la deriva del catálogo declarado ($sidebar_core_main_views, ya filtrado por
// módulos instalados y permisos del grupo), sin servicio de pines ni consulta
// a user_settings. La vista sólo declara la lista y llama al servicio.
$assert(
    !str_contains($sidebar, 'ClickupSidebarPins')
        && !str_contains($catalogService, 'ClickupSidebarPins')
        && !str_contains($sidebar, '->resolvePins(')
        && !str_contains($catalogService, '->resolvePins(')
        && str_contains($sidebar, 'extract(ClickupSidebarCatalog::buildNavigation(')
        && str_contains($catalogService, '$rail_views[] = $candidate;'),
    'La membresía del rail sale del catálogo dentro de buildNavigation(): no queda servicio de pines ni resolvePins() en la vista ni en el servicio.'
);

/* -------------------------------------------------------------------------
 * 9. Rail primario + panel contextual (CRMUI-020c).
 *
 * La salida del lateral se parte en dos piezas DENTRO de
 * #sidebar-clickup-shell. El rail deja de crecer: quien pasa de 56 a 280 px es
 * el contenedor, porque el panel contextual aporta sus 224 px. Colapsado no
 * puede quedar ni superposición ni reserva vacía.
 * ---------------------------------------------------------------------- */

$assert(
    $sidebarRail !== '' && $sidebarPanel !== '',
    'Existen los dos partials de la salida lateral: rail y panel contextual.'
);
$railInclude = strpos($sidebarOrchestrator, "include __DIR__ . '/partials/sidebar_clickup_rail.php'");
$panelInclude = strpos($sidebarOrchestrator, "include __DIR__ . '/partials/sidebar_clickup_panel.php'");
$assert(
    $railInclude !== false && $panelInclude !== false && $railInclude < $panelInclude,
    'views/sidebar_clickup.php orquesta: incluye primero el rail y después el panel, ambos dentro de #sidebar-clickup-shell.'
);
$assert(
    str_contains($sidebarRail, 'class="clickup-shell hidden lg:flex')
        && str_contains($sidebarRail, 'id="sidebar-menu-container"')
        && str_contains($sidebarRail, 'x-ref="navViewport"')
        && str_contains($sidebarRail, 'clickup-nav-track')
        && str_contains($sidebarRail, 'Cerrar sesión'),
    'El rail conserva .clickup-shell, #sidebar-menu-container, navViewport, la pista de botones y el bloque de perfil con sus accesos.'
);
$assert(
    !str_contains($sidebarOrchestrator, 'clickup-pin-menu')
        && !str_contains($sidebarRail, 'clickup-pin-menu')
        && !str_contains($sidebarPanel, 'clickup-pin-menu'),
    'El menú contextual de pines desaparece de las tres piezas del lateral: ni el orquestador ni el rail ni el panel lo declaran.'
);

// 9.1 El rail ya no cambia de anchura: sólo el contenedor.
$assert(
    !preg_match('/\.clickup-shell\.is-expanded\s*\{[^}]*width:/', $sidebar)
        && !str_contains($admin, '#sidebar-clickup-shell .clickup-shell,'),
    'El rail mide siempre lo mismo: ni la vista ni admin.php le aplican ya la anchura expandida.'
);
$assert(
    str_contains($sidebarRail, ":class=\"sidebarExpanded ? 'is-expanded' : ''\""),
    'El rail sigue proyectando .is-expanded (orienta el chevron del toggle) sin volver a ser la fuente de la anchura.'
);
$assert(
    !preg_match('/\.clickup-shell\.is-expanded\s+\.clickup-main-item__label\s*\{/', $sidebar)
        && !str_contains($sidebar, 'max-width: 112px;'),
    'Al expandir desaparece el hueco de las etiquetas del rail: la tope de 112 px pensada para 172 px ya no existe y el texto vive en el panel.'
);

// 9.2 Geometría del panel por token único.
$assert(
    str_contains($sidebar, 'width: var(--sidebar-clickup-panel-width);')
        && str_contains($sidebar, 'height: var(--nxg-topbar-height);'),
    'El panel toma su anchura de --sidebar-clickup-panel-width y su cabecera de --nxg-topbar-height: ningún literal propio.'
);
$assert(
    !preg_match('/(?<![-\w])(224px|56px|280px)/', $sidebarRail . "\n" . $sidebarPanel),
    'Los partials no repiten ningún literal de la geometría del shell.'
);

// 9.3 Colapsado deja exactamente el rail, y el panel es sólo de escritorio.
$panelDisplayBlock = (string) (preg_match(
    '/\.clickup-context-panel \{(.*?)\n\}/s',
    $sidebar,
    $panelDisplayMatch
) === 1 ? $panelDisplayMatch[1] : '');
$assert(
    $panelDisplayBlock !== '' && str_contains($panelDisplayBlock, 'display: none;'),
    'El panel no se pinta por defecto: colapsado el shell queda exactamente en el rail, sin superposición ni reserva vacía.'
);
$assert(
    preg_match(
        '/@media \(min-width: 1024px\) \{\s*html\[data-sidebar-expanded="1"\] #sidebar-clickup-shell \.clickup-context-panel,\s*#sidebar-clickup-shell\.is-expanded \.clickup-context-panel \{\s*display: flex;/',
        $sidebar
    ) === 1,
    'El panel sólo aparece con el estado ya existente (.is-expanded y el puente de primer pintado) y sólo por encima de 1024 px: ni tercera persistencia ni doble sidebar en móvil.'
);
$assert(
    substr_count($sidebar, "localStorage.getItem('crm_sidebar_clickup_expanded_v2')") === 0
        && !str_contains($sidebar, 'sidebar_colapsado'),
    'La salida lateral no introduce una tercera vía de persistencia del colapso ni toca la preferencia de servidor.'
);

// 9.4 El panel renderiza, no decide: taxonomía, destinos y activo vienen del servicio.
$assert(
    str_contains($catalogService, 'CONTEXT_SECTION_BY_VIEW')
        && str_contains($catalogService, 'CONTEXT_SECTION_GROUPS')
        && str_contains($catalogService, 'buildContextSections')
        && str_contains($sidebarOrchestrator, 'ClickupSidebarCatalog::buildContextSections(')
        && str_contains($sidebarPanel, '$context_groups')
        && str_contains($sidebarRail, '$context_groups'),
    'El mapa de grupos vive UNA sola vez en el servicio y rail y panel sólo consumen $context_groups.'
);
$hardcodedSections = [];
foreach (['Fijados', 'Espacios', 'Comercial', 'Finanzas', 'Soporte', 'Módulos', 'General'] as $sectionLabel) {
    if (str_contains($sidebarPanel, '>' . $sectionLabel . '<')) {
        $hardcodedSections[] = $sectionLabel;
    }
}
$assert(
    $hardcodedSections === [],
    'El panel no escribe ninguna sección en el markup. Encontradas: ' . implode(', ', $hardcodedSections) . '.'
);
$assert(
    !preg_match('/(href|hx-get|hx-push-url)="(router|admin)\.php/', $sidebarPanel)
        && str_contains($sidebarPanel, '$clickupEntryLink($panelEntry)'),
    'El panel no escribe ningún destino: los resuelve con el mismo closure compartido que el rail.'
);
// CRMUI-020g: retirada la franja de pines, el panel marca activo por vista y
// el rail marca area abierta (isSidebarGroup) para sus botones de grupo -son
// estados distintos y mezclarlos fue justo lo que producia dos indicadores a
// la vez-. El logo del rail llego a navegar al Dashboard mientras Panel era un
// pin aparte; al plegarse Panel dentro del pin del CRM ese destino ya vive en
// la lista de NAVEGACION y el enlace se retiro. Asi que el rail vuelve a no
// tener NINGUN destino navegable propio: no usa la regla de activo por vista.
$assert(
    substr_count($sidebarPanel, 'ClickupSidebarCatalog::isActiveView($panelViewId') === 1
        && substr_count($sidebarRail, 'ClickupSidebarCatalog::isActiveView(') === 0,
    'La regla de activo por vista vive en un unico metodo y solo la usa el panel: el rail no tiene destinos propios, solo conmuta grupos.'
);
$assert(
    !str_contains($sidebarPanel, '$pdo')
        && !str_contains($sidebarPanel, 'loadMetrics')
        && str_contains($sidebarPanel, '_panel_badge')
        && str_contains($sidebarPanel, '_panel_count'),
    'Los contadores del panel salen de loadMetrics() ya calculado: ni una consulta nueva.'
);

// 9.5 El panel es superficie nueva: su color se resuelve por tokens, sin literales.
$panelColorLiterals = [];
if (preg_match_all('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $sidebarPanel, $panelColorMatches) === 1 || !empty($panelColorMatches[0])) {
    $panelColorLiterals = $panelColorMatches[0];
}
$assert(
    $panelColorLiterals === [],
    'views/partials/sidebar_clickup_panel.php no contiene un solo literal de color. Encontrados: ' . implode(', ', $panelColorLiterals) . '.'
);
// Toda declaracion de la superficie del panel en el tema tiene que apoyarse en
// un token semantic y ninguna puede traer un color suelto; el valor concreto lo
// decide la receta, no esta prueba.
preg_match_all('/--clickup-panel-bg:\s*([^;]+);/', $themeCss, $panelBgMatch);
$panelBgDeclaraciones = $panelBgMatch[1] ?? [];
$panelBgSoloSemantic = true;
foreach ($panelBgDeclaraciones as $declaracion) {
    if (!str_contains($declaracion, 'var(--ds-semantic-') || preg_match('/#[0-9a-fA-F]{3,8}\b/', $declaracion) === 1) {
        $panelBgSoloSemantic = false;
    }
}

$panelStyleBlock = (string) (preg_match(
    '/\.clickup-context-panel \{(.*?)--clickup-panel-active-bg:[^;]+;/s',
    $sidebar,
    $panelStyleMatch
) === 1 ? $panelStyleMatch[0] : '');
$assert(
    $panelStyleBlock !== ''
        && preg_match('/#[0-9a-fA-F]{3,8}\b/', $panelStyleBlock) !== 1
        && str_contains($themeCss, 'html[data-ds-v2="1"] #sidebar-clickup-shell .clickup-context-panel {')
        // El lote "integración superior" llevó el panel a una mezcla de
        // semantic.surface.sunken; `f5df547` (Checkpoint theme oscuro) lo
        // devolvió a semantic.surface.card a propósito, y el propio §2 lo
        // recoge: "el panel puede ser más claro que el lienzo cuando la
        // receta del tema lo decida". La aserción se quedó pidiendo la
        // mezcla y llevaba semanas en rojo pidiendo algo que nadie quería.
        // Lo que sí es contrato es que la superficie salga de un token
        // semantic, no de un color suelto.
        && $panelBgDeclaraciones !== []
        && $panelBgSoloSemantic,
    'Las superficies del panel se declaran por variable y Theme V2 las puentea desde un token semantic: ningún hex en la vista, '
        . 'ningún color suelto en el tema. Hoy es semantic.surface.card (`f5df547`); la receta del tema puede cambiarlo, pero no '
        . 'saltarse el puente (CONTRATO_CORE_SHELL.md §2).'
);

// 9.6 Sin listeners globales nuevos: el estado del panel se restaura como el flyout.
$assert(
    !str_contains($sidebarPanel, 'window.addEventListener')
        && !str_contains($sidebarPanel, 'document.addEventListener')
        && !str_contains($sidebarPanel, 'Alpine.initTree')
        && !str_contains($sidebarPanel, '.window='),
    'El panel no registra ningún listener global ni remonta Alpine: se re-monta con el observer nativo tras cada swap.'
);
$assert(
    str_contains($sidebarPanel, "localStorage.getItem('sideshell_panel_sections')")
        && str_contains($sidebarPanel, "localStorage.getItem('sideshell_panel_scroll')")
        && str_contains($admin, "localStorage.getItem('sideshell_panel_group')")
        && !str_contains($sidebar, 'Alpine.store('),
    'Grupo abierto, sección plegada y scroll del panel sobreviven al refresco con el mismo patrón localStorage, sin un store nuevo.'
);

/* -------------------------------------------------------------------------
 * 9.7 Rail conmutador de grupos y panel con NAVEGACIÓN + ACCIONES (CRMUI-020d).
 *
 * El modelo de interacción cambió: pulsar un botón del rail NO navega, abre el
 * menú de su grupo en el panel. Un icono, un comportamiento.
 * ---------------------------------------------------------------------- */

$railTrack = (string) (preg_match(
    '/class="clickup-nav-track(.*?)<\/nav>/s',
    $sidebarRail,
    $railTrackMatch
) === 1 ? $railTrackMatch[1] : '');
$assert(
    $railTrack !== ''
        && str_contains($railTrack, 'data-clickup-rail-group=')
        && str_contains($railTrack, '<button type="button"')
        && str_contains($railTrack, 'setSidebarGroup(')
        && !str_contains($railTrack, 'href=')
        && !str_contains($railTrack, 'hx-get'),
    'Los botones del rail son <button type="button"> que conmutan grupo: ni un href ni un hx-get en la pista de grupos.'
);

/* CRMUI-020g: el rail es UNA sola lista de areas, como referencias/dashboard.html.
 * La franja de pines se retira: desde que el rail dejo de navegar, un pin y un
 * boton de grupo hacian lo mismo, y varios pines apuntaban al mismo grupo, de
 * modo que el rail mostraba botones repetidos que no anadian destino alguno. */
$assert(
    !str_contains($sidebarRail, 'clickup-pin-strip')
        && !str_contains($sidebarRail, 'data-clickup-rail-pin'),
    'El rail no duplica destinos: no hay franja de pines ademas de la lista de areas.'
);
$assert(
    substr_count($sidebarRail, 'data-clickup-rail-group=') === 1,
    'Un unico punto declara los botones de area del rail.'
);
$assert(
    !str_contains($sidebarRail, 'href=') || !str_contains($railTrack, 'href='),
    'La lista de areas del rail no navega.'
);

// Lote "panel del CRM base" (2026-09): invierte el contrato anterior
// (CRMUI-020f, "pulsar el area ya abierta la colapsa"). Un boton de area ABRE
// su menu y nunca lo cierra; colapsar vive en su propio boton de la cabecera
// del panel. Con un solo pin de nucleo el atajo anterior convertia el boton
// mas usado del shell en un interruptor ciego.
$assert(
    !str_contains($admin, 'if (this.sidebarExpanded && this.resolvedSidebarGroup() === next)')
        && str_contains($admin, 'if (!this.sidebarExpanded) { this.toggleSidebarExpanded(); }'),
    'Pulsar un area del rail abre su menu y nunca lo colapsa.'
);
$assert(
    str_contains($sidebarPanel, 'class="clickup-context-panel__collapse"')
        && str_contains($sidebarPanel, '@click="toggleSidebarExpanded()"'),
    'Colapsar el panel conserva su boton propio y explicito en la cabecera.'
);
// Sin Alpine el rail es inerte (sus areas son <button @click> y nada mas), asi
// que el puente de prepintado no puede dejar el lateral congelado en colapsado:
// en modo degradado se fuerza expandido y el usuario conserva la navegacion.
$assert(
    str_contains($admin, "root.setAttribute('data-sidebar-expanded', '1');")
        && str_contains($admin, 'if (!alpineTookOver) {'),
    'Si Alpine no arranca, el puente de prepintado deja el panel abierto en vez de congelado.'
);
$assert(
    substr_count($sidebarRail, 'foreach ($context_groups as $railGroupIndex => $railGroup)') === 1
        && str_contains($sidebarRail, "isSidebarGroup(<?php echo \$railGroupJs; ?>)"),
    'El rail pinta exactamente un botón por grupo devuelto y marca activo el grupo abierto.'
);
$assert(
    str_contains($sidebarPanel, '>Navegación</span>')
        && str_contains($sidebarPanel, '>Acciones</span>')
        && str_contains($sidebarPanel, "\$panelGroup['items'] !== []")
        && str_contains($sidebarPanel, '$panelHasActions'),
    'El panel pinta las dos secciones del grupo activo y omite la que quede vacía.'
);
$assert(
    str_contains($sidebarPanel, 'data-quick-create="<?php echo s((string) $panelAction[\'key\']); ?>"')
        && str_contains($sidebarOrchestrator, 'WorkspaceMenuCatalog::quickActionsForViews(')
        && !str_contains($sidebarPanel, 'quick_create_allowed'),
    'Las ACCIONES del panel salen del catálogo compartido y su filtrado por permisos no se repite en el markup.'
);
$assert(
    str_contains($sidebarOrchestrator, 'WorkspaceMenuCatalog::resolveQuickCreateAllowed(')
        && str_contains($admin, 'WorkspaceMenuCatalog::resolveQuickCreateAllowed(')
        && !str_contains($admin, '$quick_create_permissions'),
    'El mapa de permisos de alta rápida tiene un solo dueño: admin.php y el fragmento del sidebar lo consultan, no lo repiten.'
);

// Cero restos de flyout: markup, runtime y CSS.
$flyoutRemnants = [];
foreach ([
    'core-pines-navmenu--flyout', 'is-flyout-open', 'activeFlyout', 'openFlyout', 'closeFlyout',
    'queueCloseFlyout', 'syncFlyoutLayer', 'flyoutStyle', 'flyoutCloseDelay',
    'crm-sidebar-open-flyout', 'crm-sidebar-close-flyouts', 'crmCloseSidebarFlyouts',
    '__sidebarClickupDesiredFlyout', 'data-restore-flyout', 'data-sidebar-flyout-wrapper',
] as $needle) {
    foreach (['sidebar' => $sidebar, 'admin.php' => $admin, 'crm-compact-base.css' => $shellCss, 'theme-runtime-v2.css' => $themeCss] as $where => $haystack) {
        if (str_contains($haystack, $needle)) {
            $flyoutRemnants[] = $needle . ' (' . $where . ')';
        }
    }
}
$assert(
    $flyoutRemnants === [],
    'No queda ni un resto de los flyouts del rail en markup, JS ni CSS. Encontrados: ' . implode(', ', $flyoutRemnants) . '.'
);

/* -------------------------------------------------------------------------
 * 10. El contrato documental existe y sigue siendo el dueño único.
 * ---------------------------------------------------------------------- */

$assert(
    str_contains($contract, '# CoreShell')
        && str_contains($contract, 'Estado actual vs destino'),
    'PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md existe y declara el criterio de aceptación de CRMUI-020.'
);
$assert(
    str_contains((string) file_get_contents($baseDir . '/PROMPTS/INDICE.md'), 'arquitectura/CONTRATO_CORE_SHELL.md'),
    'El índice de fuentes de verdad enlaza el contrato del shell.'
);
$assert(
    str_contains($contract, 'CRMUI-020h')
        && str_contains($contract, 'assignUniqueAreaIcons')
        && str_contains($contract, 'reservedAreaGlyphs')
        && str_contains($contract, 'fallbackIconPool'),
    'El contrato documenta el icono único por área de CRMUI-020h: glifos reservados a un grupo núcleo y reserva de reparto, no sólo el estado de CRMUI-020e.'
);
// La reordenación del rail que CRMUI-020h había añadido se retiró con el resto
// de la personalización del sidebar: el contrato debe contarlo con su razón,
// no limitarse a borrar el apartado.
$assert(
    str_contains($contract, 'Retirada de la personalización del rail')
        && str_contains($contract, 'La MEMBRESÍA del rail')
        && str_contains($contract, 'rail_views')
        && !str_contains($contract, 'AREA_SETTING_KEY'),
    'El contrato documenta la retirada de la personalización del sidebar y el cambio de contrato de buildNavigation(), y ya no describe el namespace de orden de áreas como vigente.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
