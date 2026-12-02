<?php

declare(strict_types=1);

/**
 * Fixture mínima para renderizar views/partials/clientes/lista.php FUERA del
 * orquestador, sin PDO y sin GestorModulos (mismo patrón que
 * tests/fixtures/sidebar_menu_rail_render.php).
 *
 * Sirve al recorrido de tests/clientes_tag_picker_journey_test.js: el markup y
 * el <script> que salen de aquí son los REALES de la vista, con sus llamadas
 * reales a las primitivas, para que la prueba pulse el botón de etiquetas de la
 * fila y no una maqueta suya.
 *
 * Argumento 1 -- catálogo de etiquetas:
 *   `empty` : $filter_tag_options = []  -> el inquilino sin etiquetas creadas,
 *             que es el caso reportado (todas las filas dicen "Sin etiquetas").
 *   `full`  : dos etiquetas, una asignada a la fila.
 *
 * El partial toma sus datos por variables, así que no necesita base de datos;
 * lo único que le falta del contenedor son las funciones de insight, que viven
 * en views/clientes.php dentro de un bloque `function_exists`. Se cargan de ese
 * fichero REAL -no se reescriben aquí- para que la fixture no pueda divergir de
 * la vista.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';

$clientesSource = (string) file_get_contents($baseDir . '/views/clientes.php');
$insightBlockStart = strpos($clientesSource, "if (!function_exists('client_build_insight_badges')) {");
if ($insightBlockStart === false) {
    fwrite(STDERR, "No se encontró el bloque de funciones de insight en views/clientes.php\n");
    exit(1);
}
$insightBlockEnd = strpos($clientesSource, "\n}\n", $insightBlockStart);
if ($insightBlockEnd === false) {
    fwrite(STDERR, "No se pudo delimitar el bloque de funciones de insight\n");
    exit(1);
}
eval(substr($clientesSource, $insightBlockStart, $insightBlockEnd - $insightBlockStart + 3));

$catalogMode = (string) ($argv[1] ?? 'full');
$filter_tag_options = $catalogMode === 'empty'
    ? []
    : [
        ['id' => 7, 'name' => 'VIP', 'color' => '#3B82F6', 'usage_total' => 1],
        ['id' => 9, 'name' => 'Moroso', 'color' => '#EF4444', 'usage_total' => 0],
    ];
$client_tag_map = $catalogMode === 'empty'
    ? []
    : [1 => [['id' => 7, 'name' => 'VIP', 'color' => '#3B82F6', 'assignment_id' => 55]]];

$_GET = ['view' => 'clientes', 'modo' => 'lista'];
$_POST = [];

$pdo = null;
$current_user_id = 1;
$current_user = ['id' => 1, 'name' => 'Equipo'];
$modo = 'lista';
$action_ok = null;
$action_error = '';
$action_message = '';
$canViewClientCustomFields = false;
$clientContextualCreate = false;
$client_custom_definitions = [];
$client_custom_values_map = [];
$client_health_map = [];
$client_last_interaction_map = [];
$client_portal_accounts_map = [];
$client_task_alert_map = [];
$representative_profile_map = [];
$representative_options = [];
$portal_actions_enabled = false;
$portal_accounts_available = false;
$portal_impersonation_enabled = false;
$search = '';
$query_search = '';
$query_per_page = 25;
$query_client_type = 'all';
$query_tag_id = 0;
$query_insight = 'all';
$client_type_filter = 'all';
$tag_filter_id = 0;
$insight_filter = 'all';
$insight_filter_options = [['id' => 'all', 'label' => 'Todos']];
$type_counts = ['all' => 1, 'empresa' => 0, 'persona' => 1];
$clients = [[
    'id' => 1, 'name' => 'Acme Norte', 'first_name' => 'Ana', 'last_name1' => 'Ruiz', 'last_name2' => '',
    'birth_date' => '', 'client_type' => 'persona', 'dni' => '00000000T', 'document_type' => 'dni',
    'nationality' => 'ES', 'iban' => '', 'email' => 'ana@example.test', 'phone' => '600000000',
    'address' => 'Calle 1', 'zip_code' => '28001', 'city' => 'Madrid', 'province' => 'Madrid',
    'country' => 'España', 'latitude' => '', 'longitude' => '', 'created_at' => '2026-08-01 10:00:00',
    'tax_id' => '', 'company_name' => '',
]];
$clientsGridView = [
    'sort' => 'created_desc',
    'columns' => ['nombre' => 1, 'dni' => 1, 'contacto' => 1, 'localizacion' => 1, 'etiquetas' => 1, 'acciones' => 1],
    'filters' => ['hide_incomplete_persona' => 0, 'hide_incomplete_empresa' => 0],
];
$clientsHasActiveFilters = false;
$clientsMiniCatalog = [];
$clientsMiniDefaults = [];
$page = 1;
$per_page_value = 25;
$prev_page = 1;
$has_next_page = false;
$has_prev_page = false;
$cursor_mode = false;
$cursor_next = '';
$cursor_prev = '';
$has_next_cursor = false;
$has_prev_cursor = false;
$show_all = false;
$client_created_from = '';
$client_created_to = '';
$client_list_badges = [];
$clientCreateActionUrl = 'router.php?view=clientes&action=create';
$total_clients = 1;
$total_pages = 1;
$address_suggestions = [];
$address_autofill_index = [];

ob_start();
include $baseDir . '/views/partials/clientes/lista.php';
$fragmentHtml = (string) ob_get_clean();

if ((string) ($argv[2] ?? '') !== 'page') {
    echo $fragmentHtml;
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
    'assets/css/intranet.css',
    'assets/css/core-pines.css',
    'assets/css/corechat.css',
    'assets/css/crm-help.css',
    'assets/css/compiled.css',
    'assets/css/theme-runtime-v2.css',
    'assets/css/crm-compact-base.css',
] as $sheet) {
    $links .= '<link rel="stylesheet" href="file://' . $baseDir . '/' . $sheet . '">' . "\n";
}
$scripts = '';
foreach (['assets/js/core-pines.js', 'assets/js/core-select.js', 'assets/js/core-list.js'] as $script) {
    $scripts .= '<script defer src="file://' . $baseDir . '/' . $script . '"></script>' . "\n";
}

echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="light"><head><meta charset="utf-8">' . "\n"
    . '<script>window.htmx={ajax:function(){},process:function(){},trigger:function(){},on:function(){}};'
    . 'window.fetch=function(){return Promise.resolve({ok:true,json:function(){return Promise.resolve({ok:true});}});};</script>' . "\n"
    . $links
    . '<style>' . $themeCss . '</style>' . "\n"
    . '<style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;'
    . '--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;'
    . '--font-label:monospace;--radius-sm:4px;--radius-md:6px;--radius-lg:10px}'
    . 'body{margin:0;background:var(--color-neutral)}</style>' . "\n"
    . $scripts
    . '</head><body><div id="main-content">' . $fragmentHtml . '</div>'
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>'
    . '</body></html>';
