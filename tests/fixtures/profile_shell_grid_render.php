<?php

declare(strict_types=1);

/**
 * Fixture para renderizar la REJILLA REAL de la ficha de prospecto
 * (`#prospect-profile-shell`) y la de la ficha de cliente
 * (`#client-profile-shell`) fuera del orquestador, sin PDO y sin GestorModulos.
 *
 * Sirve a tests/profile_shell_grid_columns_render_test.js.
 *
 * El tramo se extrae del fichero de la vista por marcadores de texto -no por
 * número de línea-, de modo que lo que se mide es el marcado y el `<style>`
 * que escribe la vista, no una maqueta. Los widgets se pintan con datos
 * sintéticos; lo que importa aquí es CUÁNTOS hijos de rejilla hay y en qué
 * columna cae cada uno.
 *
 * Argumento 1: `page` para envolver en un documento con las hojas reales.
 * Argumento 2: `abierto` para montar el carril de contexto desplegado
 *              (`is-context-open`), que es el otro estado de la transición
 *              declarada sobre `grid-template-columns`.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';

/** Extrae un tramo real de un fichero de vista entre dos marcadores. */
$slice = static function (string $relativePath, string $startMarker, string $endMarker) use ($baseDir): string {
    $source = (string) file_get_contents($baseDir . '/' . $relativePath);
    $start = strpos($source, $startMarker);
    if ($start === false) {
        fwrite(STDERR, "No se localizó el inicio del tramo en {$relativePath}\n");
        exit(1);
    }
    $end = strpos($source, $endMarker, $start);
    if ($end === false) {
        fwrite(STDERR, "No se localizó el final del tramo en {$relativePath}\n");
        exit(1);
    }
    return substr($source, $start, $end - $start + strlen($endMarker));
};

$render = static function (string $code, array $scope): string {
    extract($scope, EXTR_SKIP);
    ob_start();
    eval('?>' . $code);
    return (string) ob_get_clean();
};

$noopChart = ['labels' => [], 'series' => [], 'datasets' => [], 'data' => []];
$commonScope = [
    'layoutIsHidden' => static fn (string $id): string => '',
    'layoutSpanAttr' => static fn (string $id): string => '',
    'layoutItems' => [],
    'layoutActiveIds' => [],
];

// --- Ficha de PROSPECTO ---------------------------------------------------
$prospectSlice = $slice(
    'views/prospectos.php',
    '            #prospect-profile-shell { display: grid;',
    "        </aside>\n        </div>"
);
// `__DIR__` dentro de eval() apuntaría a este directorio: reapuntar a views/.
$prospectSlice = str_replace('__DIR__', var_export($baseDir . '/views', true), $prospectSlice);
$prospectSlice = '<style>' . "\n" . $prospectSlice;

$prospectHtml = $render($prospectSlice, $commonScope + [
    'detail' => ['id' => 7, 'name' => 'Prospecto de prueba', 'phone' => '600111222', 'email' => 'p@example.test', 'dni' => 'X1234567Z', 'status' => 'nuevo', 'notes' => '', 'address' => '', 'city' => '', 'company' => ''],
    'detail_id' => 7,
    'detail_type' => 'empresa',
    'detail_status_class' => 'label-mono text-[10px]',
    'detail_status_text' => 'NUEVO',
    'detail_labels' => [],
    'detail_interactions' => [],
    'detail_followups' => [],
    'detailDocumentsHasAny' => false,
    'list_context_suffix' => '',
    'current_group_id' => 1,
    'prospect_profile_rating' => 3,
    'prospectSnapshots' => [],
    'prospectCompleteness' => ['score' => 60, 'missing' => []],
    'prospectPipelineChart' => $noopChart,
    'prospectHealthChart' => $noopChart,
    'prospectActivityChart' => $noopChart,
    'prospectActivityTrend' => [],
    'prospectTaskChart' => $noopChart,
    'prospectTaskChartHasData' => false,
    'prospectContactChart' => $noopChart,
    'prospectContactHasData' => false,
    'prospectFollowupChart' => $noopChart,
    'prospectFollowupChartHasData' => false,
    'prospectCampaignChart' => $noopChart,
    'prospectCampaignChartHasData' => false,
    'prospectMixHasData' => false,
    'prospectPulseHasData' => false,
    'prospect_action_result' => null,
    'entityDocumentsEntityType' => 'prospect',
    'entityDocumentsEntityId' => 7,
    'entityDocumentsGroupId' => 1,
    'entityDocumentsMailActionBase' => '',
]);

// --- Ficha de CLIENTE (misma estructura, ya con su envoltorio de cuerpo) ---
$clientEndMarker = "        </aside>\n";
$clientSlice = $slice(
    'views/partials/clientes/detalle.php',
    '            #client-profile-shell { display: grid;',
    $clientEndMarker . '        <script data-fragment-script="client-context-rail">'
);
$clientSlice = substr($clientSlice, 0, strrpos($clientSlice, $clientEndMarker) + strlen($clientEndMarker));
$clientSlice = str_replace('__DIR__', var_export($baseDir . '/views/partials/clientes', true), $clientSlice);
$clientSlice = '<style>' . "\n" . $clientSlice . '</div>';

$clientHtml = $render($clientSlice, $commonScope + [
    'layoutWidgetMounts' => [],
    'client' => ['id' => 3, 'name' => 'Cliente de prueba', 'phone' => '600111222', 'email' => 'c@example.test', 'dni' => 'B12345678', 'address' => '', 'city' => '', 'notes' => '', 'status' => 'activo', 'company' => ''],
    'client_id' => 3,
    'client_type' => 'empresa',
    'client_icon' => '',
    'client_tags' => [],
    'clientKnownTags' => [],
    'client_custom_definitions' => [],
    'client_custom_values' => [],
    'client_followups' => [],
    'client_interactions' => [],
    'client_notes' => [],
    'client_profile_badges' => [],
    'client_profile_rating' => 3,
    'client_action_result' => null,
    'clientSnapshots' => [],
    'clientActivity30dHasData' => false,
    'clientCalendarHasUpcoming' => false,
    'clientCampaignHasDeliveries' => false,
    'clientHealthHasData' => false,
    'clientKnowledgeMapHasData' => false,
    'clientNotesTimeHasData' => false,
    'clientTasksMixHasData' => false,
    'clientTicketsHasData' => false,
    'clientTimeInvestmentHasData' => false,
    'clientTimelineHasData' => false,
    'chartCalendarLineConfig' => $noopChart,
    'chartCampaignsDonutConfig' => $noopChart,
    'chartClientHealthConfig' => $noopChart,
    'chartEngagementConfig' => $noopChart,
    'chartKnowledgeTreemapConfig' => $noopChart,
    'chartNotesTimeConfig' => $noopChart,
    'chartTasksRadarConfig' => $noopChart,
    'chartTicketPolarConfig' => $noopChart,
    'chartTimeBarsConfig' => $noopChart,
    'chartTimelineHeatmapConfig' => $noopChart,
    'all_available_tags' => [],
    'all_users' => [],
    'staff_assignments' => [],
    'representatives' => [],
    'represented_companies' => [],
    'prospect_conversions' => [],
    'milestones' => [],
    'tasks' => [],
    'task_summary' => ['total' => 0],
    'relatedEntityCount' => 0,
    'healthAvg' => 0,
    'ticketMessageAvg' => 0,
    'interactionTypeSeries' => [],
    'taskStatusSeries' => [],
    'coreNoteCategoryCounts' => [],
    'calendarWindowDays' => 30,
    'calendar_mode' => 'mes',
    'calendar_month' => date('Y-m'),
    'calendar_scope' => 'cliente',
    'calendar_scope_id' => 3,
    'calendar_sources' => [],
    'calendar_title' => 'Agenda',
    'calendar_week' => date('Y-\WW'),
    'detalle_month_input' => date('Y-m'),
    'now' => date('Y-m-d H:i:s'),
    'now_ts' => time(),
]);

$body = '<div data-ficha="prospecto">' . $prospectHtml . '</div>'
    . '<div data-ficha="cliente">' . $clientHtml . '</div>';

// Segundo estado de la transición declarada sobre `grid-template-columns`: el
// carril de contexto desplegado. Se activa con la misma clase que pone el
// script de la vista, sin tocar el marcado extraído.
if ((string) ($argv[2] ?? '') === 'abierto') {
    $body = str_replace(
        ['<div id="prospect-profile-shell">', '<div id="client-profile-shell" class="'],
        ['<div id="prospect-profile-shell" class="is-context-open">', '<div id="client-profile-shell" class="is-context-open '],
        $body
    );
}

if ((string) ($argv[1] ?? '') !== 'page') {
    echo $body;
    return;
}

require_once $baseDir . '/src/Themes/ThemeSchema.php';
require_once $baseDir . '/src/Themes/ThemeResolver.php';
require_once $baseDir . '/src/Themes/ThemeCompiler.php';
$themeDefinition = json_decode((string) file_get_contents($baseDir . '/themes/nexo-foundation.json'), true);
$resolvedTheme = (new \App\Themes\ThemeResolver())->resolve(is_array($themeDefinition) ? $themeDefinition : []);
$themeCss = (new \App\Themes\ThemeCompiler())->compileCss($resolvedTheme['tokens'], ':root');

$links = '';
foreach ([
    'assets/css/core-pines.css',
    'assets/css/compiled.css',
    'assets/css/theme-runtime-v2.css',
    'assets/css/crm-compact-base.css',
] as $sheet) {
    $links .= '<link rel="stylesheet" href="file://' . $baseDir . '/' . $sheet . '">' . "\n";
}

echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="light"><head><meta charset="utf-8">' . "\n"
    . $links
    . '<style>' . $themeCss . '</style>' . "\n"
    . '<style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;'
    . '--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;'
    . '--font-label:monospace;--radius-sm:4px;--radius-md:6px;--radius-lg:10px}'
    . 'body{margin:0;padding:24px;background:var(--color-neutral)}</style>' . "\n"
    . '</head><body><div id="main-content">' . $body . '</div>'
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>'
    . '</body></html>';
