<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$GLOBALS['pdo'] = new PDO('sqlite::memory:');
$GLOBALS['nexgestion_db_bootstrapped'] = true;
require $root . '/modules/crm_gestion_obras/includes/ui.php';

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$renderKpis = static function (array $cards, string $target = '#main-content', string $swap = 'innerHTML'): string {
    return go_kpis($cards, $target, $swap);
};
$kpis = $renderKpis([
    ['label' => 'En cartera', 'value' => '12', 'color' => 'red', 'icon' => 'users', 'sub' => '4 activos', 'url' => 'router.php?view=obras_demo&est=activo'],
    ['label' => 'Total', 'value' => '<script>alert(1)</script>', 'color' => 'blue', 'icon' => 'euro'],
]);
$assert(substr_count($kpis, 'data-core-kpi-card="1"') === 2, 'go_kpis debe delegar cada tarjeta en CoreKpiCard.');
$assert(str_contains($kpis, 'data-core-kpi-card-region="hint"') && str_contains($kpis, '4 activos'), 'El subtexto debe llegar al hint oficial.');
$assert(str_contains($kpis, 'href="router.php?view=obras_demo&amp;est=activo"') && str_contains($kpis, 'hx-get="router.php?view=obras_demo&amp;est=activo"'), 'La ruta debe conservar HTMX y proporcionar fallback de enlace.');
$assert(str_contains($kpis, 'hx-target="#main-content"') && str_contains($kpis, 'hx-swap="innerHTML"') && str_contains($kpis, 'hx-push-url="true"'), 'La navegación KPI debe conservar target, swap y push URL.');
$assert(!str_contains($kpis, 'data-lucide="users"') && !str_contains($kpis, 'text-red-600') && !str_contains($kpis, 'text-blue-600'), 'Iconos y colores decorativos heredados no deben sustituir el tono semántico CoreKpiCard.');
$assert(str_contains($kpis, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'CoreKpiCard debe escapar valores provenientes de las vistas.');
$assert(str_contains($renderKpis([['label' => 'Región', 'value' => '5', 'url' => 'router.php?partial=1']], '#region', 'outerHTML'), 'hx-swap="outerHTML"')
    && !str_contains($renderKpis([['label' => 'Región', 'value' => '5', 'url' => 'router.php?partial=1']], '#region', 'outerHTML'), 'hx-push-url='), 'Las actualizaciones parciales no deben empujar historial.');
preg_match_all('/data-core-kpi-card-id="([^"]+)"/', $kpis, $kpiIds);
$assert(count($kpiIds[1]) === 2 && count(array_unique($kpiIds[1])) === 2, 'Cada KPI debe tener identificador CoreKpiCard único.');

$tabs = go_tabs([
    'active' => ['label' => 'Activos', 'url' => 'router.php?view=obras_demo&tab=active'],
    'all' => ['label' => 'Todos', 'url' => 'router.php?view=obras_demo&tab=all'],
], 'active', '#region', 'outerHTML');
$assert(str_contains($tabs, 'aria-current="page"') && str_contains($tabs, 'hx-target="#region"') && str_contains($tabs, 'hx-swap="outerHTML"'), 'La pestaña seleccionada debe usar la primitive selectable sin alterar navegación parcial.');
$assert(!str_contains($tabs, 'role="tablist"') && !str_contains($tabs, 'hx-push-url='), 'Tabs de navegación server-side no deben anunciar semántica de widget ni empujar historial en partial.');

$pagination = go_pagination(40, 2, 4, 10, 10, static fn (array $over, array $remove): string => 'router.php?' . http_build_query($over), '#tabla');
$assert(str_contains($pagination, 'aria-current="page"') && str_contains($pagination, 'data-selected="true"'), 'Paginación y tamaño de página deben distinguir página actual y filtro seleccionado.');
$assert(str_contains($pagination, 'hx-target="#tabla"') && str_contains($pagination, 'hx-swap="outerHTML"'), 'Paginación debe preservar el contrato de actualización de tabla.');

$chips = go_chips([['k' => 'estado', 'label' => 'Activo']], static fn (array $over, array $remove): string => 'router.php?' . http_build_query($over + ['remove' => implode(',', $remove)]), '#tabla', 'router.php?view=obras_demo');
$assert(str_contains($chips, 'data-ds-component="badge"') && str_contains($chips, 'aria-label="Quitar filtro Activo"'), 'Filtro activo y affordance de borrado deben usar primitives accesibles.');
$assert(str_contains($chips, 'hx-target="#tabla"') && str_contains($chips, 'hx-swap="outerHTML"'), 'Quitar filtro debe mantener el target y swap previos.');

$assert(str_contains(go_field_error(['nombre' => 'Requerido'], 'nombre'), 'data-ds-accent="danger" data-ds-accent-role="text" role="alert"'), 'El error de campo debe declarar el acento semántico y anunciarse.');
$assert(str_contains(go_label('Nombre', true), 'data-ds-accent="danger" data-ds-accent-role="text"'), 'El marcador de requerido debe usar acento semántico.');
$assert(str_contains(go_empty(3), 'text-tertiary') && str_contains(go_integration_panel('crm_obras', 'plug', 'Panel', ''), 'data-ds-accent="primary" data-ds-accent-role="text"'), 'Estados y paneles deben usar tokens secundarios y acento semántico.');
$assert(go_color_classes('red')['text'] === 'text-red-600', 'La paleta de dominio debe conservar su contrato para etapas/categorías.');

if ($failures !== []) {
    fwrite(STDERR, "ui_primitives_contract_test: FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "ui_primitives_contract_test: OK\n";
