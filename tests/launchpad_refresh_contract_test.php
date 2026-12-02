<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$admin = (string) file_get_contents($baseDir . '/admin.php');
$router = (string) file_get_contents($baseDir . '/router.php');
$catalog = (string) file_get_contents($baseDir . '/views/partials/launchpad_catalog.php');
$contextNav = (string) file_get_contents($baseDir . '/views/partials/core_workspace_context_nav.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    str_contains($admin, "include __DIR__ . '/views/partials/launchpad_catalog.php'"),
    'El shell inicial reutiliza el catálogo canónico del Launchpad.'
);
$assert(
    str_contains($router, "\$view === 'launchpad_fragment'")
        && str_contains($router, "tienePermiso('crm_core', 'apps.ver', \$current_group_id)")
        && str_contains($router, "include __DIR__ . '/views/partials/launchpad_catalog.php'"),
    'El fragmento del Launchpad exige apps.ver y reutiliza el mismo catálogo.'
);
$assert(
    str_contains($admin, "'router.php?view=launchpad_fragment'")
        && str_contains($admin, "target: '#launchpad-catalog', swap: 'innerHTML', select: '#launchpad-catalog > *'"),
    'sidebarActualizado actualiza el catálogo dentro de una raíz estable sin recargar la página.'
);
$assert(
    str_contains($admin, "target.id !== 'launchpad-catalog'")
        && str_contains($admin, 'filterLaunchpad();')
        && str_contains($admin, 'applyLaunchpadStagger();'),
    'Tras el swap se restauran filtro, navegación activa y transición visual.'
);
$assert(
    str_contains($catalog, 'obtenerNavegacionModular($current_group_id)')
        && str_contains($catalog, "obtenerMontajes('sidebar.main', \$current_group_id)"),
    'El catálogo se reconstruye desde navegación y mounts autorizados del grupo actual.'
);
$assert(
    !str_contains($admin, '$launchpad_apps = []')
        && substr_count($catalog, 'id="launchpad-catalog"') === 1,
    'No queda una segunda construcción estática del catálogo en admin.php.'
);
$assert(
    !str_contains($contextNav, 'data-launchpad-open="1"')
        && !str_contains($contextNav, '>Launchpad</span>'),
    'Acciones no duplica el Launchpad, que conserva su botón dedicado del topbar.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
