<?php
declare(strict_types=1);

/**
 * Lote 1 de PROMPTS/planes/activos/plan-frontera-hero-toolbar.md:
 *  1) generalizar `hero-canvas` a las vistas Core que componen module_hero.php,
 *     salvo la excepción declarada (views/informes.php);
 *  2) Personalizar (edición de rejilla) reducido a icono, fuera del hero, sobre
 *     el contenedor que edita;
 *  3) retirar el disparador "?" de los títulos de widget del Dashboard global.
 *
 * Aserciones de texto: rápidas y ciegas al render. Las propiedades que
 * dependen de cómo Theme V2 posiciona o pinta el DOM viven en
 * tests/hero_canvas_personalizar_render_test.js, no aquí.
 */

function hero_frontier_lote1_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$read = static fn (string $relative): string => (string) file_get_contents($root . '/' . $relative);

/* -------------------------------------------------------------------------
 * 1. hero-canvas: 31 de los 32 consumidores de module_hero.php declaran
 *    $moduleHeroOnCanvas = true antes de incluirlo; informes.php es la única
 *    excepción y no debe declararlo.
 * ---------------------------------------------------------------------- */

$canvasAdoptedFiles = [
    'views/configuracion_auditoria.php',
    'views/configuracion_general.php',
    'views/knowledge.php',
    'views/dashboard.php',
    'views/configuracion_portal_clientes.php',
    'views/tareas.php',
    'views/intranet.php',
    'views/propuestas_presupuestos.php',
    'views/notas.php',
    'views/configuracion_seguridad.php',
    'views/calendario_fullcalendar.php',
    'views/configuracion_temas.php',
    'views/extracciones.php',
    'views/usuarios.php',
    'views/tickets_view.php',
    'views/grupos.php',
    'views/configuracion_sidebar.php',
    'views/perfil.php',
    'views/configuracion_campos.php',
    'views/booking_panel.php',
    'views/whiteboards.php',
    'views/configuracion_papelera.php',
    'views/media_elfinder.php',
    'views/tickets.php',
    'views/configuracion_modulos.php',
    'views/prospectos.php',
    'views/partials/gestion_gastos.php',
    'views/partials/campaigns_email_dashboard.php',
    'views/partials/gestion_facturacion.php',
    'views/partials/clientes/detalle.php',
    'views/partials/clientes/lista.php',
];

foreach ($canvasAdoptedFiles as $relativePath) {
    $absolute = $root . '/' . $relativePath;
    hero_frontier_lote1_assert(is_file($absolute), "Vista esperada de la frontera hero/toolbar no existe: {$relativePath}.");
    $source = (string) file_get_contents($absolute);
    hero_frontier_lote1_assert(
        str_contains($source, '$moduleHeroOnCanvas = true;'),
        "{$relativePath} debe adoptar la variante hero-canvas (\$moduleHeroOnCanvas = true) salvo la excepción declarada de Informes."
    );
}

// prospectos.php compone module_hero.php tres veces (seguimiento, ficha,
// lista): las tres deben declarar la variante, no sólo una.
$prospects = $read('views/prospectos.php');
hero_frontier_lote1_assert(
    substr_count($prospects, '$moduleHeroOnCanvas = true;') === 3,
    'views/prospectos.php debe declarar hero-canvas en sus tres modos con hero (seguimiento, ficha, lista).'
);

// Excepción declarada: Informes conserva la variante `hero` estándar.
$informes = $read('views/informes.php');
hero_frontier_lote1_assert(
    !str_contains($informes, 'moduleHeroOnCanvas'),
    'views/informes.php es la excepción razonada de hero-canvas: no debe declarar $moduleHeroOnCanvas.'
);

/* -------------------------------------------------------------------------
 * 2. Restos de Espacios: `space-module-nav` y las variables embebidas ya no
 *    son API viva del partial (MD4-500 retiró Espacios).
 * ---------------------------------------------------------------------- */

$moduleHero = $read('views/partials/module_hero.php');
hero_frontier_lote1_assert(
    !str_contains($moduleHero, 'space-module-nav') && !str_contains($moduleHero, 'espaciosEmbedded') && !str_contains($moduleHero, 'espaciosDashboardEmbedding'),
    'module_hero.php no debe conservar la variante embebida de Espacios ni sus variables retiradas.'
);

/* -------------------------------------------------------------------------
 * 3. Personalizar: icono sin texto, geometría compartida vía
 *    .core-icon-trigger, y nunca dentro de $moduleHeroActionsHtml.
 * ---------------------------------------------------------------------- */

$gridEditor = $read('views/partials/core_dashboard_grid_editor.php');
$gridEditorUnlimited = $read('views/partials/core_dashboard_grid_editor_unlimited.php');
$miniDashboard = $read('views/partials/core_mini_dashboard.php');
$themeCss = $read('assets/css/theme-runtime-v2.css');
$compactBaseCss = $read('assets/css/crm-compact-base.css');
$contextGuidesJs = $read('assets/js/context-guides.js');

foreach ([
    'views/partials/core_dashboard_grid_editor.php' => $gridEditor,
    'views/partials/core_dashboard_grid_editor_unlimited.php' => $gridEditorUnlimited,
    'views/partials/core_mini_dashboard.php' => $miniDashboard,
] as $path => $source) {
    hero_frontier_lote1_assert(
        str_contains($source, 'data-dashboard-grid-toggle="1"') && str_contains($source, 'core-icon-trigger'),
        "{$path} debe reducir el disparador de Personalizar a .core-icon-trigger."
    );
    hero_frontier_lote1_assert(
        !str_contains($source, '>Personalizar<') && !preg_match('/data-dashboard-grid-toggle="1"[^>]*>\s*<span[^>]*>\s*Personalizar/s', $source),
        "{$path} no debe mostrar la etiqueta de texto «Personalizar» junto al disparador."
    );
    hero_frontier_lote1_assert(
        preg_match('/data-dashboard-grid-toggle="1"[^>]*(?:title|aria-label)="[^"]+"/s', $source) === 1,
        "{$path} debe conservar un nombre accesible (title/aria-label) en el disparador de Personalizar."
    );
}

hero_frontier_lote1_assert(
    str_contains($themeCss, '.core-icon-trigger {') && !str_contains($themeCss, '.core-mini-dashboard__toggle {'),
    'theme-runtime-v2.css debe definir .core-icon-trigger como forma única y no conservar la regla huérfana .core-mini-dashboard__toggle.'
);
hero_frontier_lote1_assert(
    str_contains($contextGuidesJs, 'core-icon-trigger'),
    'context-guides.js debe aplicar .core-icon-trigger al disparador de guía contextual para compartir forma con Personalizar.'
);
hero_frontier_lote1_assert(
    !preg_match('/\.crm-context-guide-trigger\s*\{[^}]*(border-radius|inline-size|block-size)/s', $compactBaseCss),
    'crm-compact-base.css no debe volver a declarar la geometría del disparador de guía: vive sólo en .core-icon-trigger.'
);

// Las dos fichas y el Dashboard global: Personalizar fuera de
// $moduleHeroActionsHtml, sobre el contenedor de su propia rejilla.
$clientDetail = $read('views/partials/clientes/detalle.php');
$prospectsSrc = $prospects;
$dashboard = $read('views/dashboard.php');

$heroActionsFeedsGridToggle = static function (string $source): bool {
    return (bool) preg_match('/ob_start\(\);.*?data-dashboard-grid-toggle="1".*?ob_get_clean\(\)\);/s', $source);
};

hero_frontier_lote1_assert(
    !$heroActionsFeedsGridToggle($clientDetail),
    'views/partials/clientes/detalle.php no debe alimentar $moduleHeroActionsHtml con el disparador de Personalizar.'
);
hero_frontier_lote1_assert(
    !$heroActionsFeedsGridToggle($prospectsSrc),
    'views/prospectos.php no debe alimentar $moduleHeroActionsHtml con el disparador de Personalizar en la ficha.'
);
hero_frontier_lote1_assert(
    !$heroActionsFeedsGridToggle($dashboard),
    'views/dashboard.php no debe alimentar $moduleHeroActionsHtml con el disparador de Personalizar.'
);

hero_frontier_lote1_assert(
    str_contains($clientDetail, "include __DIR__ . '/../core_dashboard_grid_editor_unlimited.php';")
        && strpos($clientDetail, "include __DIR__ . '/../core_dashboard_grid_editor_unlimited.php';") > strpos($clientDetail, 'client-profile-hero'),
    'La ficha de Clientes debe incluir el editor de rejilla después del hero, junto a #client-profile-layout.'
);
hero_frontier_lote1_assert(
    strpos($clientDetail, "include __DIR__ . '/../core_dashboard_grid_editor_unlimited.php';") < strpos($clientDetail, 'id="client-profile-layout"'),
    'El editor de rejilla de Clientes debe vivir antes de #client-profile-layout (inmediatamente encima de la rejilla que edita).'
);
hero_frontier_lote1_assert(
    strpos($prospectsSrc, "include __DIR__ . '/partials/core_dashboard_grid_editor_unlimited.php';") < strpos($prospectsSrc, 'id="prospect-profile-layout"'),
    'El editor de rejilla de Prospectos debe vivir antes de #prospect-profile-layout (inmediatamente encima de la rejilla que edita).'
);
hero_frontier_lote1_assert(
    strpos($dashboard, 'data-core-dashboard-grid-editor="1"') < strpos($dashboard, 'id="dashboard-layout"'),
    'El editor de rejilla del Dashboard global debe vivir antes de #dashboard-layout (inmediatamente encima de la rejilla que edita).'
);

/* -------------------------------------------------------------------------
 * 4. Retirar el "?" de los títulos de widget del Dashboard: función, mapa y
 *    los once disparadores por título quedan retirados sin dejar código
 *    muerto en dashboard.php.
 * ---------------------------------------------------------------------- */

hero_frontier_lote1_assert(
    !str_contains($dashboard, 'dashboard_tooltip_trigger') && !str_contains($dashboard, 'dashboardTooltipMap'),
    'views/dashboard.php no debe conservar la función dashboard_tooltip_trigger() ni $dashboardTooltipMap tras retirar el "?" de los widgets.'
);
hero_frontier_lote1_assert(
    !preg_match('/nxg-widget__title">[^<]*<\?php echo dashboard_tooltip_trigger/', $dashboard),
    'Ningún título de widget del Dashboard debe invocar un disparador de tooltip.'
);
hero_frontier_lote1_assert(
    substr_count($dashboard, 'core-pines-tooltip-trigger') === 0,
    'views/dashboard.php no debe conservar ningún nodo core-pines-tooltip-trigger en los títulos de widget.'
);

/* -------------------------------------------------------------------------
 * 5. Housekeeping del lote 0 (bloqueante para la aserción de render "un solo
 *    hero visible" de Pizarras): un único include de module_hero.php dentro
 *    de la rama $isWhiteboardsList, sin la acción muerta "Ver dashboard".
 * ---------------------------------------------------------------------- */

$whiteboards = $read('views/whiteboards.php');
hero_frontier_lote1_assert(
    substr_count($whiteboards, "include __DIR__ . '/partials/module_hero.php';") === 1,
    'views/whiteboards.php no debe incluir module_hero.php más de una vez en su rama de listado.'
);
hero_frontier_lote1_assert(
    !str_contains($whiteboards, '>Ver dashboard<') && !str_contains($whiteboards, 'view=whiteboards&modo=dashboard'),
    'views/whiteboards.php no debe conservar la acción muerta "Ver dashboard" (modo retirado por MD4-500).'
);

echo "hero frontier lote 1 contract: OK\n";
