<?php
declare(strict_types=1);

function dashboard_gridstack_pilot_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$dashboard = (string) file_get_contents($root . '/views/dashboard.php');
$dashboardStatsSource = (string) file_get_contents($root . '/actions/dashboard/stats.php');
$whiteboards = (string) file_get_contents($root . '/views/whiteboards.php');
$notes = (string) file_get_contents($root . '/views/notas.php');
$tickets = (string) file_get_contents($root . '/views/tickets.php');
$gestion = (string) file_get_contents($root . '/views/gestion.php');
$propuestas = (string) file_get_contents($root . '/views/propuestas_presupuestos.php');
$gastos = (string) file_get_contents($root . '/views/partials/gestion_gastos.php');
$clients = (string) file_get_contents($root . '/views/clientes.php');
$clientsList = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$clientDetail = (string) file_get_contents($root . '/views/partials/clientes/detalle.php');
$billing = (string) file_get_contents($root . '/views/partials/gestion_facturacion.php');
$media = (string) file_get_contents($root . '/views/media_elfinder.php');
$prospects = (string) file_get_contents($root . '/views/prospectos.php');
$prospectQuickAction = (string) file_get_contents($root . '/actions/prospectos/activity_quick.php');
$prospectQuickPanel = (string) file_get_contents($root . '/views/partials/prospect_activity_quick.php');
$erpDashboard = (string) file_get_contents($root . '/modules/erp_logistica_ventas/views/dashboard.php');
$workReportsDashboard = (string) file_get_contents($root . '/modules/work_reports/views/dashboard.php');
$imprentaDashboard = (string) file_get_contents($root . '/modules/imprenta_ops/views/dashboard.php');
$intranet = (string) file_get_contents($root . '/views/intranet.php');
$extractions = (string) file_get_contents($root . '/views/extracciones.php');
$runtime = (string) file_get_contents($root . '/assets/js/core-dashboard-grid.js');
$gridEditor = (string) file_get_contents($root . '/views/partials/core_dashboard_grid_editor.php');
$resetConfirmPartial = (string) file_get_contents($root . '/views/partials/core_dashboard_grid_reset_confirm.php');
$loader = (string) file_get_contents($root . '/assets/js/core-asset-loader.js');
$engine = (string) file_get_contents($root . '/src/Layout/LayoutEngine.php');
$router = (string) file_get_contents($root . '/router.php');
$gridContract = (string) file_get_contents($root . '/docs/DASHBOARD_GRIDSTACK_CONTRACT.md');
$themeCss = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');
$coreKpiCard = (string) file_get_contents($root . '/views/partials/core_kpi_card.php');
$coreEcharts = (string) file_get_contents($root . '/assets/js/core-echarts.js');
$moduleHero = (string) file_get_contents($root . '/views/partials/module_hero.php');
$informes = (string) file_get_contents($root . '/views/informes.php');
$coreStatePartial = (string) file_get_contents($root . '/views/partials/core_state.php');
$retiredEditorPath = $root . '/views/partials/' . 'layout_' . 'profile_editor.php';
$retiredClientsPanelPath = $root . '/views/partials/clientes/panel.php';

dashboard_gridstack_pilot_assert(str_contains($dashboard, 'data-core-dashboard-grid-editor="1"') && str_contains($dashboard, 'data-dashboard-layout-mode="selection"'), 'El Dashboard principal debe reutilizar el editor core en modo selección.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "resolveSelection(\n            'dashboard_main'") && str_contains($engine, 'public function resolveSelection(') && str_contains($dashboard, '$isWidgetVisible = in_array($widgetId, $activeWidgetIds, true);') && str_contains($dashboard, "? '' : ' hidden'"), 'La visibilidad debe resolverse en servidor con LayoutEngine para evitar flashes antes del montaje.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function mountSelection(options)') && str_contains($runtime, 'core-dashboard-selection__remove') && str_contains($runtime, 'core-dashboard-selection__replace') && str_contains($runtime, 'var allowReplace = !replaceOnly && options.allowReplace === true;') && str_contains($runtime, "breakpoint: 'desktop'") && str_contains($runtime, 'saveChain = saveChain.catch'), 'El modo selección debe quitar, añadir o intercambiar y persistir la visibilidad en una cola estable.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'var editControls = new Map();') && str_contains($runtime, 'editControls.clear();') && !str_contains($runtime, 'removeButtons'), 'El desmontaje de selección libera los controles de edición sin conservar referencias del contrato anterior.');
// CRMUI-030: la fila KPI del Dashboard global es un ribbon de columnas fijas
// (2 / 2 / 4) declarado en Theme V2 para el panel CRM. Ya no reparte el ancho
// sobrante de la última fila, así que no declara `data-dashboard-kpi-tail`; el
// reequilibrio del runtime sigue existiendo para cualquier layout abierto que lo
// necesite.
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function balanceKpiTail()') && str_contains($dashboard, 'data-dashboard-kpi-columns="4"') && str_contains($themeCss, '#dashboard-layout[data-dashboard-kpi-columns="4"] [data-dashboard-layout-group="kpi"]') && str_contains($themeCss, 'grid-template-columns: repeat(4, minmax(0, 1fr));') && !str_contains($dashboard, 'data-dashboard-kpi-tail'), 'El panel CRM declara un ribbon KPI de 2/2/4 columnas sin deformar otras superficies.');
dashboard_gridstack_pilot_assert(!is_file($retiredEditorPath), 'El editor anterior no debe existir en tiempo de ejecución.');
dashboard_gridstack_pilot_assert(str_contains($gridContract, 'CoreDashboardGrid') && str_contains($gridContract, 'core_dashboard_grid_editor.php') && str_contains($gridContract, 'core_layouts'), 'El contrato canónico debe documentar runtime, editor y persistencia GridStack.');
// MD4-300: Pizarras y Notas pierden su dashboard GridStack dedicado
// (`whiteboards_dashboard`, `notes_dashboard`). Su vista operativa es la
// lista con el mini dashboard de cuatro bloques encima; `modo=dashboard` /
// `modo=panel` son alias compatibles y `modo=cuadricula` (Notas) y
// `modo=editor` (Pizarras) conservan su propia rama porque son modos
// operativos reales, no dashboards.
dashboard_gridstack_pilot_assert(!str_contains($whiteboards, "scope: 'whiteboards_dashboard'") && !str_contains($whiteboards, 'grid-stack') && !str_contains($whiteboards, "assets/vendor/gridstack/") && !str_contains($whiteboards, 'core_dashboard_grid_reset_confirm.php') && !str_contains($whiteboards, 'whiteboards-dashboard-layout'), 'Pizarras no debe montar GridStack ni conservar su contenedor geométrico.');
dashboard_gridstack_pilot_assert(str_contains($whiteboards, "'scope' => 'whiteboards_mini'") && str_contains($whiteboards, "'capacity' => 4") && str_contains($whiteboards, "include __DIR__ . '/partials/core_mini_dashboard.php'"), 'Pizarras debe componer el mini dashboard de cuatro slots sobre un scope propio.');
dashboard_gridstack_pilot_assert(!str_contains($notes, "scope: 'notes_dashboard'") && !str_contains($notes, 'notesDashboardGridDefaults') && !str_contains($notes, "assets/vendor/gridstack/") && !str_contains($notes, 'core_dashboard_grid_reset_confirm.php') && !str_contains($notes, 'notes-dashboard-layout'), 'Notas no debe montar GridStack de dashboard ni conservar sus ocho widgets: `cuadricula` conserva su propio GridStack de disposición de tarjetas, que no usa esos identificadores.');
dashboard_gridstack_pilot_assert(str_contains($notes, "'scope' => 'notes_mini'") && str_contains($notes, "'capacity' => 4") && str_contains($notes, "include __DIR__ . '/partials/core_mini_dashboard.php'"), 'Notas debe componer el mini dashboard de cuatro slots sobre un scope propio.');
// CRMUI-100 / MD4-100: Tickets ya no tiene dashboard dedicado. Su vista
// operativa es la lista con el mini dashboard de cuatro bloques encima, así que
// deja de montar GridStack, deja de declarar widgets geométricos y deja de
// ramificar por `modo`. El scope de persistencia cambia a `tickets_mini` para no
// heredar la geometría ni los ids de widget de las filas `tickets_dashboard`
// guardadas en `core_layouts`.
dashboard_gridstack_pilot_assert(!str_contains($tickets, "scope: 'tickets_dashboard'") && !str_contains($tickets, 'grid-stack') && !str_contains($tickets, 'assets/vendor/gridstack/') && !str_contains($tickets, 'CoreDashboardGrid.mount(') && !str_contains($tickets, 'data-dashboard-grid-') && !str_contains($tickets, 'tickets-dashboard-layout'), 'Tickets no debe montar GridStack ni conservar su contenedor geométrico.');
dashboard_gridstack_pilot_assert(str_contains($tickets, "'scope' => 'tickets_mini'") && str_contains($tickets, "'capacity' => 4") && str_contains($tickets, "include __DIR__ . '/partials/core_mini_dashboard.php'") && !str_contains($tickets, "\$ticketMode === 'dashboard'") && !str_contains($tickets, 'data-ds-widget-kind="kpi_group"') && !str_contains($tickets, "'heightMode' => 'content'"), 'Tickets debe componer el mini dashboard de cuatro slots sobre un scope propio, sin widgets geométricos ni rama de dashboard.');
// MD4-400: Gestión comercial pierde su dashboard GridStack dedicado
// (`gestion_dashboard` v4, 6 grupos y 6 KPI). `views/gestion.php` ya no
// renderiza nada por sí mismo para `section=resumen` (el valor por defecto):
// sólo alias-incluye la vista operativa real, `views/propuestas_presupuestos.php`,
// que es donde vive el mini dashboard nuevo.
dashboard_gridstack_pilot_assert(!str_contains($gestion, "scope: 'gestion_dashboard'") && !str_contains($gestion, 'gestion-dashboard-layout') && !str_contains($propuestas, "scope: 'gestion_dashboard'") && !str_contains($propuestas, 'gestion-dashboard-layout'), 'Gestión comercial no debe montar GridStack ni conservar su contenedor geométrico en ninguno de los dos ficheros.');
dashboard_gridstack_pilot_assert(str_contains($propuestas, "'scope' => 'management_mini'") && str_contains($propuestas, "'capacity' => 4") && str_contains($propuestas, "include __DIR__ . '/partials/core_mini_dashboard.php'"), 'Gestión comercial debe componer el mini dashboard de cuatro slots sobre un scope propio, en su vista operativa real.');
// MD4-500 retiró Espacios como contenedor: views/espacios.php ya no existe y,
// con él, desapareció su dashboard propio (scope `espacios_dashboard`) y su
// mount GridStack condicionado por área (`espaciosGridDefaults`). La
// propiedad a proteger ya no es que Espacios use GridStack sólo para su
// dashboard, sino que ese dashboard —y su mount— no dejaron ningún resto:
// ni el fichero, ni el scope, ni los defaults sobreviven en ninguna vista
// del programa GridStack.
dashboard_gridstack_pilot_assert(!is_file($root . '/views/espacios.php'), 'Espacios ya no existe como contenedor: views/espacios.php no debe existir en tiempo de ejecución.');
foreach ([$dashboard, $whiteboards, $notes, $tickets, $gestion, $clients, $clientsList, $clientDetail, $billing, $media, $prospects, $intranet, $extractions, $runtime, $gridEditor, $engine, $router, $moduleHero] as $dashboardGridSource) {
    dashboard_gridstack_pilot_assert(!str_contains($dashboardGridSource, "'espacios_dashboard'") && !str_contains($dashboardGridSource, 'espaciosGridDefaults'), 'Ninguna superficie del programa GridStack conserva el scope `espacios_dashboard` ni su mount `espaciosGridDefaults`.');
}
// MD4-200: Clientes repite el modelo aprobado en el piloto de Tickets. Ya no
// tiene panel dedicado: su vista operativa es la lista con el mini dashboard de
// cuatro bloques encima, así que no monta GridStack ni declara widgets
// geométricos. La persistencia estrena `clients_mini` para no heredar la
// geometría ni los ids de widget de las filas `clients_dashboard` guardadas en
// `core_layouts`, que quedan intactas.
dashboard_gridstack_pilot_assert(!is_file($retiredClientsPanelPath), 'El panel dedicado de Clientes no debe existir en tiempo de ejecución.');
dashboard_gridstack_pilot_assert(!str_contains($clients, "scope: 'clients_dashboard'") && !str_contains($clientsList, "scope: 'clients_dashboard'") && !str_contains($clientsList, "'scope' => 'clients_dashboard'") && !str_contains($clientsList, 'grid-stack') && !str_contains($clientsList, 'CoreDashboardGrid.mount(') && !str_contains($clientsList, 'data-dashboard-grid-') && !str_contains($clientsList, 'clients-dashboard-layout') && !str_contains($clientsList, 'data-ds-widget-kind="kpi_group"'), 'Clientes no debe montar GridStack ni conservar su contenedor geométrico.');
dashboard_gridstack_pilot_assert(str_contains($clientsList, "'scope' => 'clients_mini'") && str_contains($clientsList, "'capacity' => 4") && str_contains($clientsList, "include __DIR__ . '/../core_mini_dashboard.php'") && !str_contains($clients, "\$modo === 'panel'"), 'Clientes debe componer el mini dashboard de cuatro slots sobre un scope propio y sin rama de panel.');
// MD4-400: Facturación pierde su dashboard GridStack dedicado
// (`billing_dashboard` v2, 10 widgets). `mode=dashboard` es un alias
// compatible hacia `list`; `composer` y `traceability` siguen siendo modos
// operativos reales, no dashboards, y conservan su propia rama.
dashboard_gridstack_pilot_assert(!str_contains($billing, "scope: 'billing_dashboard'") && !str_contains($billing, 'billingGridDefaults') && !str_contains($billing, 'billing-dashboard-layout'), 'Facturación no debe montar GridStack ni conservar sus widgets fiscales geométricos.');
dashboard_gridstack_pilot_assert(str_contains($billing, "'scope' => 'billing_mini'") && str_contains($billing, "'capacity' => 4") && str_contains($billing, "include __DIR__ . '/core_mini_dashboard.php'") && str_contains($billing, "if (\$billingViewMode === 'composer'):") && str_contains($billing, "elseif (\$billingViewMode === 'traceability'): ?>"), 'Facturación debe componer el mini dashboard de cuatro slots sobre un scope propio, conservando `composer` y `traceability`.');

// MD4-400: Extracciones pierde su dashboard GridStack dedicado
// (`extracciones_dashboard_v1`, 5 grupos). `modo=panel` es un alias
// compatible hacia `modo=lista&scope=records`; la descarga del ejecutable
// pasa de KPI del panel a acción de la cabecera.
dashboard_gridstack_pilot_assert(!str_contains($extractions, "scope:'extracciones_dashboard'") && !str_contains($extractions, 'extracciones-dashboard-layout') && !str_contains($extractions, 'core_dashboard_grid_editor.php'), 'Extracciones no debe montar GridStack ni conservar su contenedor geométrico.');
dashboard_gridstack_pilot_assert(str_contains($extractions, "'scope' => 'extractions_mini'") && str_contains($extractions, "'capacity' => 4") && str_contains($extractions, "include __DIR__ . '/partials/core_mini_dashboard.php'"), 'Extracciones debe componer el mini dashboard de cuatro slots sobre un scope propio.');

// MD4-400: Gastos pierde su dashboard GridStack dedicado (`gastos_dashboard`,
// 4 grupos). `mode=dashboard` es un alias compatible hacia `list`.
dashboard_gridstack_pilot_assert(!str_contains($gastos, "scope:'gastos_dashboard'") && !str_contains($gastos, 'gastos-dashboard-layout') && !str_contains($gastos, 'core_dashboard_grid_editor.php'), 'Gastos no debe montar GridStack ni conservar su contenedor geométrico.');
dashboard_gridstack_pilot_assert(str_contains($gastos, "'scope' => 'expenses_mini'") && str_contains($gastos, "'capacity' => 4") && str_contains($gastos, "include __DIR__ . '/core_mini_dashboard.php'"), 'Gastos debe componer el mini dashboard de cuatro slots sobre un scope propio.');
// MD4-300: Medios pierde su dashboard GridStack dedicado (`media_dashboard`,
// 5 grupos). Su vista operativa es «archivos»; `modo=dashboard` es un alias
// compatible y el mini dashboard de cuatro bloques vive sobre el explorador,
// sin contenedor CoreList porque Medios es un iframe elFinder.
dashboard_gridstack_pilot_assert(!str_contains($media, "scope:'media_dashboard'") && !str_contains($media, 'data-ds-widget-kind="kpi_group"') && !str_contains($media, 'grid-stack') && !str_contains($media, 'core_dashboard_grid_editor.php') && !str_contains($media, 'media-dashboard-layout'), 'Medios no debe montar GridStack ni conservar su contenedor geométrico.');
dashboard_gridstack_pilot_assert(str_contains($media, "'scope' => 'media_mini'") && str_contains($media, "'capacity' => 4") && str_contains($media, "include __DIR__ . '/partials/core_mini_dashboard.php'"), 'Medios debe componer el mini dashboard de cuatro slots sobre un scope propio.');
// MD4-200: Prospectos pierde su dashboard de área por la misma vía. `panel` es
// un alias hacia la lista y sólo la ficha por entidad (`prospect_profile`)
// conserva GridStack, que queda fuera de este programa.
dashboard_gridstack_pilot_assert(!str_contains($prospects, "scope: 'prospects_dashboard'") && !str_contains($prospects, 'prospects-dashboard-layout') && !str_contains($prospects, 'data-ds-widget-kind="kpi_group"') && !str_contains($prospects, '$prospectsGridDefaults') && !str_contains($prospects, "\$modo === 'panel'"), 'Prospectos no debe conservar el dashboard de área ni su contenedor geométrico.');
dashboard_gridstack_pilot_assert(str_contains($prospects, "'scope' => 'prospects_mini'") && str_contains($prospects, "'capacity' => 4") && str_contains($prospects, "include __DIR__ . '/partials/core_mini_dashboard.php'"), 'Prospectos debe componer el mini dashboard de cuatro slots sobre un scope propio.');

// CRMUI-050: la ficha de Cliente y la de Prospecto abandonan GridStack y
// pasan a `mountSelection()` sin `capacity` (modo ilimitado, como el
// Dashboard global). Comparten un único scope `entity_profile` con
// `scopeEntityId: 0` en vez de una composición geométrica aislada por
// entidad: un prospecto es un cliente futuro y, al convertirlo, su ficha no
// debe cambiar de forma. Las filas antiguas `client_profile`/`prospect_profile`
// quedan huérfanas a propósito: no se leen ni se migran, y no se borran.
$entityCatalog = (string) file_get_contents($root . '/src/Layout/EntityProfileWidgetCatalog.php');
dashboard_gridstack_pilot_assert(str_contains($clientDetail, "scope: 'entity_profile'") && str_contains($clientDetail, 'scopeEntityId: 0,') && str_contains($clientDetail, 'mountSelection({') && !str_contains($clientDetail, "scope: 'client_profile'") && !str_contains($clientDetail, 'CoreDashboardGrid.mount('), 'La ficha de Cliente debe usar mountSelection() con el scope compartido `entity_profile` y `scopeEntityId: 0`, sin GridStack.');
dashboard_gridstack_pilot_assert(str_contains($prospects, "scope: 'entity_profile'") && str_contains($prospects, 'scopeEntityId: 0,') && str_contains($prospects, 'mountSelection({') && !str_contains($prospects, "scope: 'prospect_profile'") && !str_contains($prospects, 'CoreDashboardGrid.mount('), 'La ficha de Prospecto debe usar mountSelection() con el scope compartido `entity_profile` y `scopeEntityId: 0`, sin GridStack.');
dashboard_gridstack_pilot_assert(!str_contains($clientDetail, 'initialBreakpoint') && !str_contains($clientDetail, 'widgets: <?php echo json_encode($clientGridDefaults') && !str_contains($prospects, 'initialBreakpoint') && !str_contains($prospects, 'widgets: <?php echo json_encode($prospectGridDefaults'), 'Ninguna de las dos fichas debe declarar geometría GridStack (`initialBreakpoint`, anchos/altos por widget).');
dashboard_gridstack_pilot_assert(is_file($root . '/src/Layout/EntityProfileWidgetCatalog.php') && str_contains($entityCatalog, "'change_history' => ['label' => 'Historial de cambios', 'entityTypes' => [self::ENTITY_CLIENT, self::ENTITY_PROSPECT]]"), 'El catálogo unión debe declarar `change_history` una sola vez para ambos tipos de entidad, no duplicado por ficha.');
dashboard_gridstack_pilot_assert(str_contains($clientDetail, 'EntityProfileWidgetCatalog::labelsFor($layoutEntityType)') && str_contains($prospects, 'EntityProfileWidgetCatalog::labelsFor($layoutEntityType)'), 'Ambas fichas deben construir su catálogo visible desde el servicio compartido, no desde un array local duplicado.');
dashboard_gridstack_pilot_assert(!str_contains($clientDetail, "'profile_base' => 'Perfil base'") && !str_contains($clientDetail, "'tags' => 'Etiquetas'") && !str_contains($clientDetail, "'calendario_operativo' => 'Calendario operativo'") && !str_contains($clientDetail, "'interactions' => 'Registro de interacciones'") && !str_contains($clientDetail, "'staff_asignado' => 'Staff asignado'") && !str_contains($clientDetail, "'empresas_representa' => 'Empresas/Representantes'"), 'La ficha de Cliente no debe duplicar en el catálogo los bloques que ya resuelve el sidebar o el contexto.');
dashboard_gridstack_pilot_assert(str_contains($clientDetail, 'id="client-profile-base-mobile"') && str_contains($clientDetail, 'data-client-profile-support="interactions"'), 'El perfil base debe seguir disponible en móvil y las acciones internas deben conservar su soporte oculto.');
dashboard_gridstack_pilot_assert(!str_contains($prospects, "'mail_threads' => 'Correos'") && !str_contains($prospects, "'notes' => 'Notas comerciales'") && !str_contains($prospects, 'data-layout-item="mail_threads"') && !str_contains($prospects, 'data-layout-item="notes"'), 'La Vista General del Prospecto no debe duplicar Correos ni Notas, ya disponibles en las pestañas superiores.');
dashboard_gridstack_pilot_assert(str_contains($clientDetail, 'data-layout-item="change_history"') && str_contains($clientDetail, 'data-ds-layout-profile="panel"') && str_contains($prospects, 'data-layout-item="change_history"') && str_contains($prospects, 'data-ds-layout-profile="panel"'), 'El historial de cambios de ambas fichas debe declararse como panel de selección, no como widget geométrico.');
dashboard_gridstack_pilot_assert(!str_contains($prospects, "'tasks' => 'Tareas vinculadas'") && !str_contains($prospects, "'calendar' => 'Calendario'") && !str_contains($prospects, "'interactions' => 'Registro de interacciones'") && !str_contains($prospects, "'campaigns' => 'Campanas incluyentes'") && !str_contains($prospects, "'labels' => 'Etiquetas'"), 'El perfil de Prospecto no debe duplicar tareas, calendario, interacciones, campañas ni etiquetas ya disponibles fuera de la cuadrícula.');
dashboard_gridstack_pilot_assert(str_contains($prospectQuickAction, "'campaigns' => \$campaigns") && str_contains($prospectQuickPanel, 'Campañas incluyentes'), 'Las campañas incluyentes del Prospecto deben vivir en Datos adicionales.');
// Una selección guardada bajo el scope compartido puede contener un widget
// que no aplique al tipo de entidad actual (catálogo filtrado por tipo);
// LayoutEngine::resolveSelection() ya descarta cualquier id fuera de
// `$catalogIds`, así que la ficha nunca intenta pintar un bloque ajeno.
dashboard_gridstack_pilot_assert(str_contains($engine, 'isset($catalog[$widgetId])') && str_contains($clientDetail, 'array_keys($layoutItems),') && str_contains($prospects, 'array_keys($layoutItems),'), 'resolveSelection() debe filtrar por el catálogo de la ficha actual para que un widget del otro tipo de entidad degrade sin romper.');
dashboard_gridstack_pilot_assert(str_contains($clientDetail, "include __DIR__ . '/../core_dashboard_grid_editor_unlimited.php'") && str_contains($prospects, "include __DIR__ . '/partials/core_dashboard_grid_editor_unlimited.php'") && str_contains($clientDetail, 'allowReplace: true') && str_contains($prospects, 'allowReplace: true') && !str_contains($clientDetail, "core_dashboard_grid_editor.php'") && !str_contains($prospects, "core_dashboard_grid_editor.php'"), 'Ambas fichas deben usar el editor de selección ilimitada con quitar, añadir e intercambiar, no el editor geométrico de GridStack.');
dashboard_gridstack_pilot_assert(str_contains($erpDashboard, "scope: 'erp_dashboard_main'") && str_contains($erpDashboard, 'erpDashboardGridDefaults'), 'El dashboard de ERP debe usar GridStack y migrar su composición heredada.');
dashboard_gridstack_pilot_assert(str_contains($workReportsDashboard, "scope: 'work_reports_dashboard'") && str_contains($workReportsDashboard, 'workReportsGridDefaults'), 'El dashboard de Partes de trabajo debe usar GridStack y migrar su composición heredada.');
dashboard_gridstack_pilot_assert(str_contains($imprentaDashboard, "scope: 'imprenta_ops_dashboard_main'") && str_contains($imprentaDashboard, 'imprentaGridDefaults'), 'El dashboard de Imprenta debe usar GridStack y migrar su composición heredada.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, 'layoutVersion: 4'), 'El Dashboard global de selección debe declarar su revisión de composición de forma explícita.');
// MD4-300: Pizarras, Notas e Intranet retiran su dashboard GridStack (y con
// él, su `layoutVersion` en JS); sus mini dashboards declaran la revisión
// como clave PHP del array de configuración (`'layout_version' => 1`), no
// como opción del runtime GridStack.
// MD4-400: Extracciones, Gestión comercial, Facturación y Gastos repiten el
// mismo retiro: ninguno de los cuatro declara ya `layoutVersion:` en JS.
dashboard_gridstack_pilot_assert(!str_contains($whiteboards, 'layoutVersion:') && !str_contains($intranet, 'layoutVersion:') && !str_contains($notes, 'layoutVersion:') && !str_contains($extractions, 'layoutVersion:') && !str_contains($propuestas, 'layoutVersion:') && !str_contains($billing, 'layoutVersion:') && !str_contains($gastos, 'layoutVersion:'), 'Pizarras, Intranet, Notas, Extracciones, Gestión comercial, Facturación y Gastos no deben declarar ninguna revisión de layout GridStack: su dashboard de área ya no existe.');
dashboard_gridstack_pilot_assert(str_contains($whiteboards, "'layout_version' => 1") && str_contains($intranet, "'layout_version' => 1") && str_contains($notes, "'layout_version' => 1") && str_contains($extractions, "'layout_version' => 1") && str_contains($propuestas, "'layout_version' => 1") && str_contains($billing, "'layout_version' => 1") && str_contains($gastos, "'layout_version' => 1"), 'Pizarras, Intranet, Notas, Extracciones, Gestión comercial, Facturación y Gastos declaran la revisión de su mini dashboard como configuración del partial compartido.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'window.removeEventListener(\'resize\', resizeHandler);') && str_contains($runtime, 'window.__coreDashboardGridInstances') && str_contains($runtime, 'instanceDestroy();'), 'El runtime GridStack debe desmontar instancias y listeners al reemplazar el contenido HTMX.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'var layoutLoadSequence = 0;') && str_contains($runtime, 'requestSequence === layoutLoadSequence') && str_contains($runtime, 'activeBreakpoint === requestedBreakpoint') && str_contains($runtime, 'layoutLoadSequence += 1;'), 'Cada carga de layout debe pertenecer a una instancia y breakpoint vigentes antes de renderizar o persistir.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function releaseMountMarker()') && str_contains($runtime, 'delete container.dataset.coreDashboardGridMounted;') && str_contains($runtime, 'window.GridStack.init({'), 'Un fallo síncrono al inicializar GridStack debe liberar el marcador para permitir un reintento.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'destroy.container = container;') && str_contains($runtime, "htmx:beforeCleanupElement") && str_contains($runtime, 'target.contains(instanceContainer)'), 'El desmontaje debe cubrir tanto swaps globales como regiones HTMX embebidas.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function restoreEditorPanel()') && str_contains($runtime, 'restoreOriginalMarkup();') && str_contains($runtime, 'HTMX puede capturar el fragmento'), 'El desmontaje debe devolver panel y widgets al fragmento antes de que el historial HTMX capture un snapshot.');
// Tickets sale de esta lista con MD4-100: su runtime pasa a ser el del mini
// dashboard (`v=20`, modo selección), no el de GridStack.
// MD4-300: Notas y Pizarras ya no exigen el runtime GridStack de dashboard
// (`v=18`): su mini dashboard exige `v=20` (modo selección), igual que
// Tickets desde MD4-100. El GridStack de disposición de tarjetas que conserva
// `cuadricula` en Notas se carga vía `CRMAssetLoader.load('gridstack')`, sin
// fijar una revisión `v=18` propia.
dashboard_gridstack_pilot_assert(!str_contains($notes, 'v=18') && !str_contains($whiteboards, 'v=18') && !str_contains($tickets, 'v=18'), 'Notas, Pizarras y Tickets no deben exigir el runtime GridStack de dashboard `v=18`.');
dashboard_gridstack_pilot_assert(str_contains($erpDashboard, "'hero_metrics'") === false && str_contains($erpDashboard, 'data-layout-item="hero_metrics"') === false, 'ERP no debe declarar un widget sin representación HTML.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, 'version || 0) < 23') && str_contains($dashboard, "'v=23'") && str_contains($dashboard, "typeof window.CoreDashboardGrid.mountSelection !== 'function'"), 'El Dashboard principal debe exigir el runtime con modo selección.');
// MD4-400 retiró el dashboard GridStack de Extracciones: ya no carga
// `CRMAssetLoader` para GridStack, así que sale de este perímetro.
foreach ([$intranet, $erpDashboard, $workReportsDashboard, $imprentaDashboard] as $dashboardSource) {
    dashboard_gridstack_pilot_assert(str_contains($dashboardSource, "window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function'") || str_contains($dashboardSource, "window.CRMAssetLoader&&typeof window.CRMAssetLoader.load==='function'"), 'Los dashboards con GridStack deben arrancar aunque el cargador diferido todavía no esté disponible.');
}
dashboard_gridstack_pilot_assert(!str_contains($dashboard, "CRMAssetLoader.load('gridstack')") && !str_contains($dashboard, 'assets/vendor/gridstack/'), 'El Dashboard principal no debe cargar GridStack en modo selección.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "loadScript(versioned('assets/js/core-dashboard-grid.js')"), 'El Dashboard debe poder cargar el runtime de selección aunque el asset loader no esté disponible.');
dashboard_gridstack_pilot_assert(str_contains($loader, 'function hasLoadedStyle(url)') && str_contains($loader, 'function hasRuntime(name)') && str_contains($loader, "(asset.styles || []).every(hasLoadedStyle)"), 'El asset loader no debe considerar GridStack listo hasta que su runtime y sus hojas de estilo estén aplicados.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "window.CRMAssetLoader.load('dashboardGrid')") && str_contains($dashboard, 'window.__CRMMainDashboardSelectionInitialization') && str_contains($dashboard, 'initializationState.promise'), 'El Dashboard debe deduplicar el montaje del selector durante la navegación SPA.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "loadScript(versioned('assets/js/core-dashboard-grid.js'), runtimeReady)"), 'El Dashboard debe actualizar el runtime exigido aunque el asset loader de la SPA conserve una revisión anterior.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, 'class="hidden fixed z-[2500] nxg-dashboard-editor__panel"') && str_contains($themeCss, '.nxg-dashboard-editor__panel {') && str_contains($themeCss, 'width: min(400px, calc(100vw - 2rem));') && str_contains($themeCss, 'max-height: calc(100vh - 6rem);'), 'El panel de personalización debe tener superficie opaca y dimensiones explícitas declaradas en Theme V2.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'window.CoreDashboardGrid = { version: 23, mount: mount, mountSelection: mountSelection }') && str_contains($runtime, 'var GRID_POLICY_VERSION = 5;'), 'El runtime reutilizable debe exponer GridStack y el modo de selección sin romper la política existente.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'var HEIGHT_POLICY_VERSION = 3;') && str_contains($runtime, "key + 'ByBreakpoint'") && str_contains($runtime, 'height_policy_version: HEIGHT_POLICY_VERSION') && str_contains($runtime, 'rollbackImplicitContentHeight'), 'El runtime debe restaurar la altura contractual tras la política implícita anterior y persistir su revisión.');
dashboard_gridstack_pilot_assert(str_contains($runtime, "spec, 'maxH', breakpoint, 8") && str_contains($runtime, 'requiresHeightNormalization') && str_contains($runtime, 'requiresHeightMigration') && !str_contains($runtime, 'legacy || !hasStored || layoutOutdated || requiresHeightMigration'), 'La migración de altura debe limitar valores fuera de contrato sin reordenar layouts manuales.');
dashboard_gridstack_pilot_assert(str_contains($engine, "'height_policy_version' => \$heightPolicyVersion"), 'El motor de persistencia debe conservar la revisión de la política de altura.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function restoreFactoryLayout()') && str_contains($runtime, 'layouts[activeBreakpoint] = adaptiveNodes(activeBreakpoint);'), 'Restablecer debe reconstruir la composición de fábrica antes de medirla.');
dashboard_gridstack_pilot_assert(str_contains($runtime, "setStatus('Restablecido. Pulsa «Guardar» para persistirlo.')") && str_contains($runtime, "panel.classList.remove('hidden')") && str_contains($runtime, 'syncNodesFromGrid(); renderWidgetList(); refreshCharts(container); return true;'), 'Aceptar debe restaurar en memoria y mantener abierto el editor para guardar explícitamente la composición restablecida.');
dashboard_gridstack_pilot_assert(str_contains($gridEditor, "core_dashboard_grid_reset_confirm.php") && str_contains($resetConfirmPartial, 'data-dashboard-grid-reset-confirm="1"') && str_contains($runtime, 'function setResetConfirmation(visible)'), 'Restablecer debe confirmar dentro del editor sin depender de un modal nativo que cierre el contexto de guardado.');
// MD4-300: Pizarras y Notas retiran su editor GridStack de dashboard (y con
// él, el confirm de reset asociado). Ningún mini dashboard —Tickets, Clientes,
// Prospectos, Pizarras, Notas, Intranet, Medios o Tareas— expone reset porque
// `replaceOnly: true` no reorganiza nada que restablecer.
dashboard_gridstack_pilot_assert(str_contains($resetConfirmPartial, 'data-dashboard-grid-reset-confirm-action="1"') && !str_contains($dashboard, "core_dashboard_grid_reset_confirm.php") && !str_contains($whiteboards, "core_dashboard_grid_reset_confirm.php") && !str_contains($notes, "core_dashboard_grid_reset_confirm.php") && !str_contains($tickets, "core_dashboard_grid_reset_confirm.php") && !str_contains($media, "core_dashboard_grid_reset_confirm.php") && !str_contains($intranet, "core_dashboard_grid_reset_confirm.php"), 'Los layouts geométricos restantes conservan el reset; ningún mini dashboard de selección debe exponerlo.');
dashboard_gridstack_pilot_assert(strpos($runtime, 'layouts[activeBreakpoint] = defaultNodes(activeBreakpoint);\n        renderGrid();') < strpos($runtime, 'loadBreakpoint(activeBreakpoint).then') && str_contains($runtime, 'animate: false') && str_contains($runtime, 'window.requestAnimationFrame(function () {'), 'El dashboard debe preparar la composición inicial sin animarla y revelar el contenedor después del layout estable.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'x: node.x || 0') && str_contains($runtime, 'h: node.h'), 'El guardado debe conservar coordenadas y altura reales.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'var visibleNodes = currentNodes()') && str_contains($runtime, 'Number(a.y || 0) - Number(b.y || 0)') && str_contains($runtime, 'var batched = grid && typeof grid.batchUpdate === \'function\';'), 'La hidratación debe insertar los widgets en orden espacial y dentro de un batch para conservar la composición persistida.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'isLegacyLayout') && str_contains($runtime, 'legacyColumns'), 'Los layouts antiguos deben migrarse visualmente.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'storedColumns === 0 && layoutVersion < 2 && visible.length > 2'), 'Un layout GridStack versionado o con coordenadas de 12/8 columnas en una sola columna no debe confundirse con una composición previa.');
$replaceWidgetPosition = strpos($runtime, 'container.replaceChild(item, article);');
$moveWidgetPosition = strpos($runtime, 'content.appendChild(article);');
dashboard_gridstack_pilot_assert($replaceWidgetPosition !== false && $moveWidgetPosition !== false && $replaceWidgetPosition < $moveWidgetPosition, 'El widget debe sustituirse en el DOM antes de moverlo dentro de GridStack.');
dashboard_gridstack_pilot_assert(str_contains($runtime, "article.classList.remove('hidden');") && str_contains($runtime, 'la única fuente de verdad es `node.visible`'), 'Los widgets heredados ocultos deben recuperar su contenido cuando el GridStack los muestra.');
dashboard_gridstack_pilot_assert(str_contains($runtime, "draggable: { handle: '.core-dashboard-grid__content' }") && str_contains($runtime, "content.classList.toggle('core-dashboard-grid__drag-surface', editMode)"), 'En modo edición toda la superficie del widget debe servir como zona de arrastre.');
dashboard_gridstack_pilot_assert(str_contains($runtime, "document.body.appendChild(panel);") && str_contains($runtime, "panel.style.zIndex = '10000';"), 'El panel debe portalizarse fuera del stacking context del dashboard.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function resolveThemeGridGap(container, options)') && str_contains($runtime, "getPropertyValue('--ds-component-dashboardgrid-gap')") && str_contains($runtime, 'margin: gridGap') && str_contains($runtime, "'HX-Request': 'true'"), 'La cuadrícula debe tomar su separación del tema sin cambiar el contexto de guardado del editor.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function refreshCharts(container)') && str_contains($runtime, 'window.CRMECharts.autoMount(container);'), 'Los gráficos deben remontarse después de que GridStack reubique sus nodos.');
dashboard_gridstack_pilot_assert(str_contains($themeCss, ':is(#dashboard-layout, #client-profile-layout, #prospect-profile-layout) [data-layout-item] {') && str_contains($themeCss, 'overflow: clip;') && !str_contains($dashboard, 'overflow: auto; overscroll-behavior: contain;'), 'Los widgets del Dashboard principal deben crecer por contenido sin scroll interno.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "? 'kpi'") && str_contains($dashboard, "? 'external' : 'panel'") && str_contains($dashboard, "['kpi', 'panel', 'external']") && str_contains($dashboard, 'data-dashboard-layout-group=') && str_contains($themeCss, ':is(#dashboard-layout, #client-profile-layout, #prospect-profile-layout) [data-dashboard-layout-group="panel"] {') && str_contains($themeCss, 'columns: 2;') && str_contains($themeCss, 'break-inside: avoid;'), 'El Dashboard debe separar KPI, paneles y módulos, y componer los paneles en columnas naturales sin huecos de fila.');
dashboard_gridstack_pilot_assert(str_contains($runtime, "container.querySelectorAll('[data-layout-item]')"), 'El modo selección debe encontrar los widgets dentro de sus grupos visuales sin cambiar el catálogo persistido.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'var MAX_GRID_ROWS = 100;') && str_contains($engine, 'private const MAX_GRID_ROWS = 100;'), 'Los dashboards geométricos restantes deben conservar sus límites verticales.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, 'data-dashboard-grid-show-all="1"') && str_contains($dashboard, 'Bloques ocultos') && str_contains($dashboard, 'allowReplace: true') && !str_contains($dashboard, 'data-dashboard-grid-compact="1"') && !str_contains($dashboard, 'resizeHandles'), 'La personalización del Dashboard permite quitar, añadir e intercambiar sin resize ni movimiento.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, 'layoutVersion: 4') && str_contains($dashboard, 'mountSelection') && !str_contains($dashboard, 'snapToWidthPresets'), 'El Dashboard usa modo selección sin resize ni movimiento.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function widgetSizingPolicy(spec)') && str_contains($runtime, 'sizeToContent: sizing.contentSized') && str_contains($runtime, 'noResize: !sizing.resizable'), 'El runtime debe traducir el contrato de altura natural a las opciones nativas de GridStack.');
dashboard_gridstack_pilot_assert(str_contains($runtime, "spec.heightMode === 'content'") && str_contains($runtime, "spec.sizeToContent === true") && str_contains($runtime, 'var contentSized = !!spec'), 'La altura natural debe ser un opt-in explícito para que GridStack conserve los shells contractuales.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'new window.ResizeObserver') && str_contains($runtime, 'grid.resizeToContent(candidate)') && str_contains($runtime, 'contentResizeObserver.disconnect()'), 'Los widgets de contenido deben reajustarse ante cambios internos y liberar su observador al desmontarse.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'anchors.sort(function (a, b)') && str_contains($runtime, 'grid.update(anchor.item, { x: anchor.x, y: anchor.y })'), 'El ajuste de altura por contenido debe conservar el ancla del widget y desplazar los widgets posteriores.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function adaptiveNodes(breakpoint)') && str_contains($runtime, 'visible: isVisibleByDefault(spec, breakpoint)') && str_contains($runtime, 'function packByFactoryGroup(nodes, columns, stretchRows)'), 'La composición de fábrica debe respetar visibilidad y agrupar perfiles contractuales, no alturas DOM tardías.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function snapWidgetWidth(item)') && str_contains($runtime, "grid.on('resizestop'") && str_contains($runtime, 'snapToWidthPresets'), 'El runtime debe ajustar el resize horizontal al preset más cercano solo cuando la vista lo solicita.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'function compactLayout()') && str_contains($runtime, "grid.compact('compact')"), 'Compactar debe reutilizar el algoritmo oficial de GridStack y persistir el resultado.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'scope_entity_id: String(scopeEntityId)') && str_contains($runtime, 'var scopeEntityId = Math.max(0, Number(options.scopeEntityId || 0));'), 'El runtime debe persistir layouts separados por entidad.');
dashboard_gridstack_pilot_assert(str_contains($runtime, "if (kind === 'kpi_group') return current;") && str_contains($runtime, 'grid_policy_version: GRID_POLICY_VERSION'), 'La política común debe respetar la altura declarada por cada grupo de KPI.');
dashboard_gridstack_pilot_assert(str_contains($runtime, 'if (!hasStored) return defaultNodes(breakpoint);') && str_contains($runtime, 'if (legacy || layoutOutdated) {') && str_contains($runtime, '{ visible: stored.visible !== false }') && str_contains($runtime, 'var requiresLayoutMigration = storedLayout.length === 0') && str_contains($runtime, 'grid_policy_version || 0) < GRID_POLICY_VERSION'), 'Una cuenta nueva y una migración deben conservar la visibilidad elegida; solo el reset recupera widgets ocultos.');
dashboard_gridstack_pilot_assert(!str_contains($runtime, 'function compactManualLayout()') && !str_contains($runtime, "grid.on('dragstop resizestop'"), 'Mover o redimensionar debe conservar la composición manual sin reflujo automático.');
dashboard_gridstack_pilot_assert(str_contains($loader, 'dashboardGrid') && str_contains($loader, 'core-dashboard-grid.js?v=23') && str_contains($loader, 'CoreDashboardGrid.version || 0) >= 23'), 'El asset loader debe publicar y exigir la revisión que incluye selección estática.');
dashboard_gridstack_pilot_assert(str_contains($engine, 'min(12, (int) $columnsRaw)'), 'El motor debe aceptar la cuadrícula de 12 columnas.');
dashboard_gridstack_pilot_assert(str_contains($engine, "'layout_version' => \$layoutVersion"), 'El motor debe preservar la revisión del layout para no remigrar posiciones guardadas.');
dashboard_gridstack_pilot_assert(str_contains($engine, "'grid_policy_version' => \$gridPolicyVersion"), 'El motor debe preservar la revisión de política para normalizar alturas una única vez.');
dashboard_gridstack_pilot_assert(str_contains($router, "configuracion_general.gestionar") && str_contains($router, 'save_global_default'), 'Guardar layouts globales debe requerir permiso de configuración.');

// ---------------------------------------------------------------------------
// MD4-020: contención. Ningún widget del catálogo Core del Dashboard global
// puede abrir scroll interno ni reservar un ancho mínimo mayor que su celda.
// La regla es absoluta: una visual que no se pueda compactar se retira del
// catálogo. La guarda vive aquí para que la corrección quede protegida.
// ---------------------------------------------------------------------------
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'overflow:auto', 'min-w-[', 'min-width:'] as $scrollNeedle) {
    dashboard_gridstack_pilot_assert(!str_contains($dashboard, $scrollNeedle), 'Ningún widget del Dashboard global puede declarar «' . $scrollNeedle . '»: el scroll interno está prohibido por contrato.');
}
dashboard_gridstack_pilot_assert(!str_contains($dashboard, '<table') && !str_contains($dashboard, '<thead'), 'Las tablas anchas del Dashboard global se compactan en resúmenes de altura natural.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "\$widgetId === 'table_user_workload'") && str_contains($dashboard, 'nxg-widget__summary') && str_contains($dashboard, 'assignee_id=') && str_contains($dashboard, 'Ver todas las tareas'), 'Carga por usuario debe ser un resumen compacto que abre el listado de Tareas filtrado por responsable.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "\$widgetId === 'conversion_attribution'") && str_contains($dashboard, '$attrSummaryRows') && str_contains($dashboard, '$attrRouteMap[$sourceTypeRaw]') && str_contains($dashboard, 'Ver conversiones'), 'Atribución de conversión debe ser un resumen compacto que abre el destino declarado por fuente.');
dashboard_gridstack_pilot_assert(!str_contains($dashboard, '<style'), 'La geometría del Dashboard global vive en Theme V2, no en un <style> por vista.');

// ---------------------------------------------------------------------------
// CRMUI-030: recomposición sobre el lienzo.
// ---------------------------------------------------------------------------
dashboard_gridstack_pilot_assert(str_contains($dashboard, '$moduleHeroOnCanvas = true;') && str_contains($moduleHero, "\$moduleHeroCanvas ? 'hero-canvas' : 'hero'") && str_contains($moduleHero, "'module-hero--canvas min-w-0'") && str_contains($themeCss, '[data-ds-component="module-hero"][data-ds-surface="hero-canvas"] {') && str_contains($themeCss, 'background: transparent;'), 'El título del Dashboard vive sobre el lienzo mediante la variante `hero-canvas` de CoreHero, sin banda blanca de ancho completo.');
// MD4-500 retiró Espacios y con él la variante embebida `space-module-nav`
// ($moduleHeroEmbedded) que CoreHero exponía para su navegación interna. La
// propiedad a proteger es que ambas variantes comparten una piel limpia de
// CoreHero y que no queda ningún resto del embebido retirado.
dashboard_gridstack_pilot_assert(str_contains($moduleHero, "'module-hero min-w-0'") && str_contains($themeCss, '--core-hero-next-surface-gap:') && str_contains($themeCss, 'background: transparent !important;') && !str_contains($moduleHero, '$moduleHeroEmbedded') && !str_contains($moduleHero, 'space-module-nav'), 'Las variantes de CoreHero comparten lienzo transparente y no queda resto de la variante embebida `space-module-nav` que retiró Espacios.');
dashboard_gridstack_pilot_assert(str_contains($themeCss, '--module-hero-canvas-accent-width: .375rem;') && str_contains($themeCss, '--module-hero-canvas-accent-height: 2rem;') && str_contains($themeCss, '--module-hero-canvas-title-size: 1.5rem;'), 'La cabecera sobre lienzo declara barra de acento 6x32 y título de 24 px por tokens.');
dashboard_gridstack_pilot_assert(str_contains($themeCss, '--nxg-dashboard-ribbon-padding: .875rem;') && str_contains($themeCss, '--nxg-dashboard-ribbon-radius: .75rem;') && str_contains($themeCss, '--nxg-dashboard-ribbon-label-size: .6875rem;') && str_contains($themeCss, '--nxg-dashboard-ribbon-value-size: 1.5rem;') && str_contains($themeCss, '--nxg-dashboard-ribbon-footer-size: .625rem;') && str_contains($themeCss, 'grid-template-columns: repeat(4, minmax(0, 1fr));'), 'El ribbon KPI declara sus columnas y su tipografía (label 11 px, valor 24 px, pie 10 px) por tokens Theme V2.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "'series' => \$values") && str_contains($dashboard, '$dashboardRateSeries') && str_contains($dashboard, "'type' => 'sparkline'") === false && str_contains($coreKpiCard, "'type' => 'sparkline'") && str_contains($coreEcharts, "type === 'sparkline'"), 'La fila ribbon publica sólo series reales del dominio; CoreKpiCard las resuelve como sparkline CoreECharts sin convertir el Dashboard en una colección de gráficos grandes.');
dashboard_gridstack_pilot_assert(str_contains($themeCss, '--nxg-dashboard-panel-radius: 1rem;') && str_contains($themeCss, '--nxg-dashboard-panel-padding: 1.25rem;') && str_contains($themeCss, ':is(#dashboard-layout, #client-profile-layout, #prospect-profile-layout) .nxg-widget__title {') && str_contains($themeCss, 'text-transform: uppercase;') && str_contains($themeCss, 'border-block-end: 1px solid var(--nxg-dashboard-widget-separator);'), 'Los paneles editoriales declaran radio 16, padding 20 y una cabecera de 12 px en mayúsculas con separador.');
dashboard_gridstack_pilot_assert(str_contains($themeCss, ':is(#dashboard-layout, #client-profile-layout, #prospect-profile-layout) [data-dashboard-layout-group="panel"] {') && str_contains($themeCss, "columns: 1;") && str_contains($themeCss, '@media (min-width: 1024px) {'), 'Los paneles del Dashboard global refluyen en dos columnas independientes en escritorio y en una sola por debajo de 1024 px.');
// CRMUI-051: la ficha de entidad deja de reutilizar el masonry de dos
// columnas del Dashboard (CRMUI-050) porque con bloques de altura dispar deja
// huecos; pasa a una rejilla compacta propia de 2/1 columnas (2 en tablet y
// escritorio, 1 en móvil) con altura uniforme por fila. Una rejilla de 3/4
// columnas se probó y se descartó: con sólo dos columnas ya cabía media
// gráfica ilegible y aun así sobraba espacio; la densidad real la da el
// `span` por catálogo, no más columnas. El selector compartido con
// `columns`/`break-inside` sigue existiendo para el Dashboard (assert
// anterior) y queda inerte para las dos fichas porque esta regla, de igual
// especificidad, llega después.
$profilePanelGridBlock = '';
if (preg_match('/:is\(#client-profile-layout, #prospect-profile-layout\) \[data-dashboard-layout-group="panel"\] \{.*?\}/s', $themeCss, $profilePanelGridMatch) === 1) {
    $profilePanelGridBlock = $profilePanelGridMatch[0];
}
dashboard_gridstack_pilot_assert($profilePanelGridBlock !== '' && str_contains($profilePanelGridBlock, 'display: grid;') && str_contains($profilePanelGridBlock, 'grid-template-columns: repeat(1, minmax(0, 1fr));'), 'La ficha de entidad declara su propia rejilla compacta (1 columna base) en vez del masonry del Dashboard.');
dashboard_gridstack_pilot_assert(str_contains($themeCss, '--nxg-profile-card-min-height') && str_contains($themeCss, '[data-ds-widget-span="wide"]'), 'La ficha de entidad declara un suelo de altura por token y una excepción de span.');
$profilePanelTwoColBlock = '';
if (preg_match('/@media \(min-width: 640px\) \{.*?:is\(#client-profile-layout, #prospect-profile-layout\) \[data-dashboard-layout-group="panel"\] \{[^}]*\}/s', $themeCss, $profilePanelTwoColMatch) === 1) {
    $profilePanelTwoColBlock = $profilePanelTwoColMatch[0];
}
dashboard_gridstack_pilot_assert(str_contains($profilePanelTwoColBlock, 'grid-template-columns: repeat(2, minmax(0, 1fr));'), 'La ficha de entidad pasa a 2 columnas a partir de 640 px, y nunca a 3 ni 4: la densidad la da el span por catálogo, no más columnas.');
$profilePanelWideCols = preg_match_all('/:is\(#client-profile-layout, #prospect-profile-layout\) \[data-dashboard-layout-group="panel"\] \{[^}]*grid-template-columns: repeat\((3|4), minmax\(0, 1fr\)\);/s', $themeCss);
dashboard_gridstack_pilot_assert($profilePanelWideCols === 0, 'La rejilla de la ficha de entidad no debe escalar a 3 ni 4 columnas: se probó y se descartó por gráficas ilegibles y espacio sobrante.');
dashboard_gridstack_pilot_assert(!str_contains($dashboard, 'grid-stack') && !str_contains($dashboard, 'GridStack') && !str_contains($dashboard, 'data-dashboard-grid-compact') && !str_contains($dashboard, 'resizeHandles'), 'El Dashboard global no monta GridStack ni expone drag o resize.');
dashboard_gridstack_pilot_assert(str_contains($dashboard, "'kpi_conversion_rate_30d' => 'router.php?view=prospectos&modo=lista&f_created_from='") && str_contains($dashboard, "'target' => '#main-content'"), 'Cada KPI conserva su hx-get hacia el listado filtrado tras la recomposición.');

// CRMUI-050b: la regla de portadores de rejilla vacia con !important cualquier
// [data-layout-item] que no declare superficie. Los widgets de ficha la
// necesitan porque ELLOS son la tarjeta: sin esto pierden fondo, borde y sombra,
// que es exactamente lo que le paso al mini dashboard en CRMUI-100.
$profileDetalle = (string) file_get_contents(dirname(__DIR__) . '/views/partials/clientes/detalle.php');
$profileProspect = (string) file_get_contents(dirname(__DIR__) . '/views/prospectos.php');
dashboard_gridstack_pilot_assert(
    substr_count($profileDetalle, 'data-layout-item=') === substr_count($profileDetalle, 'data-ds-surface="card"')
        && substr_count($profileProspect, 'data-layout-item=') === substr_count($profileProspect, 'data-ds-surface="card"'),
    'Cada widget de ficha declara que el es la superficie: si no, la receta elevated lo deja transparente.'
);

// ---------------------------------------------------------------------------
// CRMUI-051: densidad y curaduría de la ficha de entidad.
// ---------------------------------------------------------------------------
dashboard_gridstack_pilot_assert(
    str_contains($themeCss, '@media (min-width: 640px)')
        && str_contains($themeCss, '--nxg-profile-panel-gap: var(--ds-component-dashboardgrid-gap, 1rem);'),
    'La rejilla de la ficha de entidad pasa de 1 a 2 columnas en el corte 640 px con un gap por token (ver asserts de rejilla compacta más arriba).'
);
dashboard_gridstack_pilot_assert(
    str_contains($themeCss, '--nxg-profile-card-min-height: 15rem;')
        && str_contains($themeCss, 'min-height: var(--nxg-profile-card-min-height);')
        && substr_count($themeCss, '--nxg-profile-card-min-height') >= 2,
    'La altura compacta de la ficha de entidad debe salir de un único token, no de una clase suelta por vista.'
);
$entityCatalogSource = (string) file_get_contents($root . '/src/Layout/EntityProfileWidgetCatalog.php');
require_once $root . '/src/Layout/EntityProfileWidgetCatalog.php';
$clientDefaultVisible = \App\Layout\EntityProfileWidgetCatalog::defaultVisibleIdsFor(\App\Layout\EntityProfileWidgetCatalog::ENTITY_CLIENT);
$prospectDefaultVisible = \App\Layout\EntityProfileWidgetCatalog::defaultVisibleIdsFor(\App\Layout\EntityProfileWidgetCatalog::ENTITY_PROSPECT);
dashboard_gridstack_pilot_assert(
    count($clientDefaultVisible) > 0 && count($clientDefaultVisible) <= 8 && count($prospectDefaultVisible) > 0 && count($prospectDefaultVisible) <= 8,
    'El conjunto visible por defecto de cada ficha debe quedar acotado (<= 8 widgets), el resto recuperable desde Personalizar.'
);
dashboard_gridstack_pilot_assert(
    str_contains($entityCatalogSource, "public static function spanFor(string \$id): ?string"),
    'El catálogo debe exponer la excepción de span para el widget que necesite más ancho/alto, en vez de improvisarlo en el markup.'
);
foreach (['w_knowledge_map', 'w_timeline_heatmap', 'conversion_activity', 'documents'] as $wideWidgetId) {
    dashboard_gridstack_pilot_assert(
        str_contains($entityCatalogSource, "'" . $wideWidgetId . "' => ") && preg_match("/'" . $wideWidgetId . "' => \[[^\n]*'span' => 'wide'/", $entityCatalogSource) === 1,
        'La excepción de span debe declararse en el catálogo, no en el markup de la vista: ' . $wideWidgetId
    );
}
function crmui051_widget_sections(string $source): array
{
    preg_match_all('/<section data-layout-item="([a-z0-9_]+)"[^>]*>(.*?)<\/section>/s', $source, $matches, PREG_SET_ORDER);
    $sections = [];
    foreach ($matches as $match) {
        $sections[$match[1]] = $match[2];
    }
    return $sections;
}
$clientWidgetSections = crmui051_widget_sections($profileDetalle);
$prospectWidgetSections = crmui051_widget_sections($profileProspect);
dashboard_gridstack_pilot_assert(count($clientWidgetSections) > 10 && count($prospectWidgetSections) > 5, 'Los widgets de ambas fichas deben ser localizables individualmente para auditar cada uno.');
foreach (['overflow-x-auto', 'overflow-y-auto', 'overflow-auto', 'overflow: auto', 'overflow:auto', 'min-w-[', '<style'] as $forbiddenNeedle) {
    foreach ($clientWidgetSections as $widgetId => $widgetHtml) {
        dashboard_gridstack_pilot_assert(!str_contains($widgetHtml, $forbiddenNeedle), 'El widget «' . $widgetId . '» de la ficha de Cliente no puede declarar «' . $forbiddenNeedle . '»: scroll interno y ancho mínimo local están prohibidos por contrato.');
    }
    foreach ($prospectWidgetSections as $widgetId => $widgetHtml) {
        dashboard_gridstack_pilot_assert(!str_contains($widgetHtml, $forbiddenNeedle), 'El widget «' . $widgetId . '» de la ficha de Prospecto no puede declarar «' . $forbiddenNeedle . '»: scroll interno y ancho mínimo local están prohibidos por contrato.');
    }
}
dashboard_gridstack_pilot_assert(
    str_contains($profileDetalle, "'kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline'") && str_contains($profileDetalle, "include __DIR__ . '/../core_state.php';"),
    'Un widget de gráfica sin datos reales debe sustituirse por el estado vacío compartido (CoreStates), no por una serie de relleno a altura completa.'
);
dashboard_gridstack_pilot_assert(
    str_contains($profileProspect, "'kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline'") && str_contains($profileProspect, "include __DIR__ . '/partials/core_state.php';"),
    'La ficha de Prospecto también sustituye sus gráficas sin datos reales por el estado vacío compartido (CoreStates).'
);

// El usuario pidió explícitamente que `change_history` ("el historial
// minimalista") sea el primer bloque visible de la ficha, en Cliente y en
// Prospecto. mountSelection() en modo abierto no reordena el DOM (sólo
// alterna `hidden`), así que el orden visual es el orden de aparición en el
// markup: `change_history` debe ser el primer `data-layout-item` dentro del
// primer `data-dashboard-layout-group="panel"` de cada ficha.
foreach (['profileDetalle' => $profileDetalle, 'profileProspect' => $profileProspect] as $sourceLabel => $source) {
    preg_match_all('/data-layout-item="([a-z0-9_]+)"/', $source, $orderMatches);
    $firstWidgetId = $orderMatches[1][0] ?? null;
    dashboard_gridstack_pilot_assert($firstWidgetId === 'change_history', "El primer data-layout-item de $sourceLabel debe ser change_history (el historial minimalista va el primero), no '" . ($firstWidgetId ?? 'NINGUNO') . "'.");
}

// ---------------------------------------------------------------------------
// DASHVIS-045: el resumen inicial prioriza ocho KPI operativos 4×2, sin
// duplicar la conversión total que queda disponible desde Personalizar.
// ---------------------------------------------------------------------------
$dashboardDefaultBlock = '';
if (preg_match('/\$defaultWidgetIds = \[(.*?)\];/s', $dashboard, $dashboardDefaultMatch) === 1) {
    $dashboardDefaultBlock = $dashboardDefaultMatch[1];
}
preg_match_all("/'([a-z0-9_]+)'/", $dashboardDefaultBlock, $dashboardDefaultIdsMatch);
$dashboardDefaultIds = $dashboardDefaultIdsMatch[1] ?? [];
dashboard_gridstack_pilot_assert(
    count($dashboardDefaultIds) === 11 && count(array_filter($dashboardDefaultIds, static fn (string $id): bool => str_starts_with($id, 'kpi_'))) === 8,
    'El conjunto inicial reúne ocho KPI operativos 4×2 y las tres bandejas de trabajo.'
);
foreach (['health_ops', 'lead_response_latency', 'top_clients_interactions', 'list_upcoming_tasks', 'funnel_conversion', 'lead_evolution'] as $retiredDefaultId) {
    dashboard_gridstack_pilot_assert(
        !in_array($retiredDefaultId, $dashboardDefaultIds, true),
        'El widget «' . $retiredDefaultId . '» no responde una pregunta operativa con datos reales de esta instalación (cobertura medida) y no debe quedar visible por defecto; sigue en catálogo, recuperable desde Personalizar.'
    );
}
dashboard_gridstack_pilot_assert(
    !in_array('kpi_conversion_rate_total', $dashboardDefaultIds, true)
        && in_array('kpi_conversion_rate_30d', $dashboardDefaultIds, true)
        && str_contains($dashboard, "['kpi_conversion_rate_total']")
        && str_contains($dashboard, 'layoutVersion: 4'),
    'Conversión total sale de la composición inicial y de preferencias anteriores, pero sigue disponible en el catálogo.'
);
foreach (['list_recent_tasks', 'list_recent_tickets', 'list_recent_leads'] as $operationalDefaultId) {
    dashboard_gridstack_pilot_assert(
        in_array($operationalDefaultId, $dashboardDefaultIds, true),
        'La bandeja inicial debe incluir «' . $operationalDefaultId . '» cuando el catálogo autorizado lo permita.'
    );
}
dashboard_gridstack_pilot_assert(
    !in_array('quick_actions', $dashboardDefaultIds, true),
    'Acciones rápidas es opcional y debe nacer oculta; el usuario puede añadirla desde Personalizar.'
);
dashboard_gridstack_pilot_assert(
    str_contains($dashboard, 'data-dashboard-widget-menu-panel hidden') && str_contains($dashboard, 'data-dashboard-widget-menu-trigger') && str_contains($dashboard, 'data-dashboard-widget-menu-clear'),
    'El submenú de filtros de Leads declara el contrato reactivo de menú de widget, en el flujo de la tarjeta y con limpieza explícita.'
);
dashboard_gridstack_pilot_assert(
    str_contains($runtime, 'function mountWidgetMenus(container)') && str_contains($runtime, "document.addEventListener('pointerdown', onDocumentPointerDown)") && str_contains($runtime, "event.key !== 'Escape'") && str_contains($runtime, 'destroyWidgetMenus();'),
    'CoreDashboardGrid centraliza el cierre de menús de widget por clic fuera/Escape y limpia sus listeners al desmontar tras HTMX.'
);
dashboard_gridstack_pilot_assert(
    str_contains($dashboard, "ui_badge_state_classes('ticket', \$ticketStatus, 'dot', 'xs')") && str_contains($dashboard, "ui_badge_state_classes('ticket_priority', \$ticketPriority, 'dot', 'xs')") && !str_contains($dashboard, '$ticketPriorityTone'),
    'Tickets recientes debe usar puntos minimalistas del contrato para estado y prioridad, sin tonos ni clases locales.'
);
dashboard_gridstack_pilot_assert(
    str_contains($dashboard, '$dashboardWidgetContextTones')
        && str_contains($dashboard, 'data-ds-surface="contextual"')
        && str_contains($dashboard, 'data-dashboard-context-row')
        && str_contains($dashboard, '$ticketRowTone')
        && str_contains($dashboard, '$workloadRowTone')
        && str_contains($dashboard, "ui_badge_classes(\$taskDueTone, 'dot', 'xs')")
        && str_contains($dashboardStatsSource, "'due_tone' =>"),
    'Tareas, Tickets, Leads y carga de trabajo señalan cada fila desde su propia condición real; la fecha de tarea conserva su indicador mínimo.'
);

// Ningún widget dibuja una serie de relleno cuando no hay datos reales: el
// array_fill(0, 30, 0.0) que fingía 30 días de respuesta con aspecto de dato
// real (el mismo antipatrón que las fichas de entidad) queda retirado.
dashboard_gridstack_pilot_assert(
    !str_contains($dashboard, '$dailyPoints = array_fill') && !str_contains($dashboard, '$dailyLabels = array_fill'),
    'El Dashboard global no debe rellenar una serie con array_fill para simular una gráfica con datos: sin muestras reales se usa el estado vacío compartido.'
);
dashboard_gridstack_pilot_assert(
    str_contains($dashboard, '$leadResponseHasData = $responseSamples > 0;') && str_contains($dashboard, '$healthOpsHasData = $workerLastRun !== \'\' || $clientsTotal > 0;'),
    'Respuesta de leads y Salud operativa deben comprobar una condición real de datos antes de dibujar su gráfica o su grid de cifras.'
);

// Los vacíos usan el partial de estado compartido (CoreStates), no un <p>
// suelto por widget: ocho puntos de "sin datos" en el catálogo (carga por
// usuario, respuesta de leads, salud operativa, atribución, clientes por
// tipo, interacciones, próximas tareas y leads recientes) pasan por
// views/partials/core_state.php con la misma firma que ya usan las fichas.
$dashboardEmptyStateUsages = substr_count($dashboard, "include __DIR__ . '/partials/core_state.php';");
dashboard_gridstack_pilot_assert(
    $dashboardEmptyStateUsages >= 10,
    'Los estados vacíos del Dashboard global deben delegar en el partial compartido views/partials/core_state.php, no en un <p> suelto por widget (encontrados: ' . $dashboardEmptyStateUsages . ').'
);
dashboard_gridstack_pilot_assert(
    str_contains($coreStatePartial, "kind = strtolower(trim((string) (\$state['kind'] ?? 'empty')))"),
    'El partial compartido de estados debe seguir existiendo con su contrato de kind/tone/region.'
);

// Informes declara su CoreHero de forma incondicional: antes sólo se incluía
// en la rama del directorio y, como un informe se autoselecciona al entrar,
// la vista casi siempre se veía sin hero. Usa la variante estándar `hero`
// (no `hero-canvas`): compone paneles blancos propios (bg-surface, bordes),
// no un lienzo continuo como el Dashboard.
$informesHeroPos = strpos($informes, "include __DIR__ . '/partials/module_hero.php';");
$informesDirectoryBranchPos = strpos($informes, "if (!\$reportDefinition instanceof ReportDefinition): ?>");
dashboard_gridstack_pilot_assert(
    $informesHeroPos !== false && $informesDirectoryBranchPos !== false && $informesHeroPos < $informesDirectoryBranchPos,
    'El hero de Informes debe renderizarse antes de la rama condicional del directorio, no dentro de ella: así se ve también con un informe auto-seleccionado.'
);
dashboard_gridstack_pilot_assert(
    !str_contains($informes, '$moduleHeroOnCanvas'),
    'Informes usa la variante estándar `hero`, no `hero-canvas`: compone paneles blancos propios en vez de un lienzo continuo.'
);

echo "OK dashboard GridStack pilot contract\n";
