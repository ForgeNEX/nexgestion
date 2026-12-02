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

$admin = (string) file_get_contents($baseDir . '/admin.php');
$scroll = (string) file_get_contents($baseDir . '/assets/js/core-scroll-preservation.js');
$entityNavigation = (string) file_get_contents($baseDir . '/assets/js/core-entity-navigation.js');
$pines = (string) file_get_contents($baseDir . '/assets/js/core-pines.js');
$prospects = (string) file_get_contents($baseDir . '/views/prospectos.php');
$clientsList = (string) file_get_contents($baseDir . '/views/partials/clientes/lista.php');
$configSpa = (string) file_get_contents($baseDir . '/assets/js/core-config-spa.js');
$router = (string) file_get_contents($baseDir . '/router.php');
$themeStudio = (string) file_get_contents($baseDir . '/views/partials/theme_studio.php');
$themeCatalog = (string) file_get_contents($baseDir . '/views/partials/theme_catalog.php');
$sidebar = (string) file_get_contents($baseDir . '/views/sidebar_clickup.php');

$assert(str_contains($admin, 'assets/js/core-scroll-preservation.js'), 'El shell carga la primitive global de preservación de scroll.');
$assert(str_contains($scroll, 'htmx:beforeRequest') && str_contains($scroll, 'htmx:afterSettle'), 'La primitive captura y restaura entre petición y settle.');
$assert(str_contains($scroll, 'show:window:top'), 'La primitive neutraliza el modificador heredado show:window:top.');
$assert(!str_contains($admin, 'resetMainContentScrollPosition'), 'El shell ya no tiene el reset global a scroll 0.');
$assert(!str_contains($admin, 'shouldResetShellScrollForTarget'), 'El shell ya no registra el reset de scroll tras cada swap.');
$assert(!str_contains($entityNavigation, 'innerHTML show:window:top'), 'La navegación de entidades no solicita volver al top por defecto.');
$assert(!str_contains($pines, 'innerHTML show:window:top'), 'CorePines no solicita volver al top por defecto.');
$assert(!str_contains($prospects, 'window.scrollTo({ top: 0'), 'Prospectos no fuerza scroll al top al abrir detalle.');
$assert(!str_contains($clientsList, 'window.scrollTo({ top: 0'), 'Clientes no fuerza scroll al top al abrir detalle.');
$assert(str_contains($configSpa, 'reloadCurrentSection') && str_contains($configSpa, "view', 'configuracion"), 'La primitive de configuración puede recargar la sección actual por SPA.');
$assert(str_contains($themeStudio, 'CoreConfigSpa.reloadCurrentSection') && str_contains($themeCatalog, 'CoreConfigSpa.reloadCurrentSection'), 'Las acciones de temas recargan la sección sin navegación completa.');
// El ciclo `sidebarActualizado` dejo de vivir en la vista del sidebar con
// `7a56e67` (el catalogo pasa a ser el unico dueno de la composicion): hoy lo
// emite el router por cabecera y lo consume el shell. La asercion seguia
// mirando el fichero antiguo, asi que estaba en rojo por mudanza, no por
// perdida. Mira ahora a los dos duenos reales.
$assert(
    str_contains($router, 'HX-Trigger: {"sidebarActualizado": true}')
        && str_contains($admin, "document.body.addEventListener('sidebarActualizado'"),
    'Las transferencias del sidebar actualizan sus fragmentos por SPA.'
);
$assert(str_contains($router, 'HX-Retarget: #main-content') && str_contains($router, 'HX-Push-Url: admin.php'), 'Los cambios de contexto internos del router usan retarget y push de URL SPA.');
$assert(!str_contains($router, "header('HX-Redirect: admin.php?view=clientes&modo=detalle&id='"), 'La conversión de prospecto no fuerza redirección completa.');
$assert(!str_contains($router, 'header(\'HX-Redirect: admin.php?\' . http_build_query($entityDetailQuery)'), 'El detalle desde Espacios no fuerza redirección completa.');

/* -------------------------------------------------------------------------
 * Navegar empieza por el principio
 * -------------------------------------------------------------------------
 * Preservar el scroll es lo correcto cuando la pantalla se refresca sobre si
 * misma. Cuando se CAMBIA de pantalla no: el menu de la izquierda dejaba al
 * usuario a mitad de la vista siguiente, a la altura desde la que habia
 * pulsado. Las superficies de navegacion se marcan, y la primitive lleva el
 * contenedor al principio en vez de restaurar.
 */
$configuracion = (string) file_get_contents($baseDir . '/views/configuracion.php');

$assert(str_contains($scroll, 'function resetToTop'), 'La primitive sabe llevar el contenedor al principio.');
$assert(
    (bool) preg_match('/if \(snapshot\.allowTop\) \{\s*resetToTop\(\);/', $scroll),
    'Una navegacion marcada empieza arriba en vez de restaurar la posicion anterior.'
);
$assert(
    (bool) preg_match('/id="sidebar-clickup-shell"\s+data-scroll-allow-top="1"/', $admin),
    'El shell de la barra lateral se declara superficie de navegacion.'
);
$assert(
    str_contains($admin, 'id="sidebar-menu-container" data-scroll-allow-top="1"'),
    'El menu lateral clasico tambien se declara superficie de navegacion.'
);
$assert(
    str_contains($configuracion, 'data-admin-settings-nav="1" data-scroll-allow-top="1"'),
    'El indice de Configuracion se declara superficie de navegacion.'
);

// La marca cubre el sidebar ENTERO, asi que solo es segura mientras todo lo
// que sale de ahi sea un cambio de pantalla completo.
$superficiesMenu = [
    '/views/sidebar_clickup.php',
    '/views/partials/sidebar_clickup_panel.php',
    '/views/partials/sidebar_clickup_rail.php',
    '/views/sidebar_menu.php',
    '/views/sidebar_admin_menu.php',
];
$destinos = [];
foreach ($superficiesMenu as $ruta) {
    $fichero = $baseDir . $ruta;
    if (!is_file($fichero)) {
        continue;
    }
    preg_match_all('/hx-target="([^"]+)"/', (string) file_get_contents($fichero), $m);
    foreach ($m[1] as $destino) {
        $destinos[$destino] = true;
    }
}
$assert(
    array_keys($destinos) === ['#main-content'],
    'Todo lo que pide el menu lateral reemplaza la pantalla entera (' . implode(', ', array_keys($destinos)) . ').'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
