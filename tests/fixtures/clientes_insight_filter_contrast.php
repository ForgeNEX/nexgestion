<?php

declare(strict_types=1);

/**
 * Fixture de contraste de los CINCO chips de insight de Clientes.
 *
 * No se copia ni un color ni una lista: el catalogo de ids se extrae del
 * fichero real (`views/clientes.php`), el tono lo resuelve la escala semantica
 * de insignia (`ui_badge_state_tone()`), la piel la da `ui_badge_skin_classes()`
 * y la marca de seleccion la da `ui_selectable_classes('toggle')` mas
 * `ui_selected_attribute()`. Exactamente las mismas tres llamadas que hace
 * `views/partials/clientes/lista.php` a traves del vocabulario de filtros.
 *
 * Si la lista de ids deja de encontrarse en la vista, la fixture aborta: la
 * vista cambio y hay que volver a mirarla, no dar verde por omision.
 *
 * Argumento 1: `page` para envolver en un documento con las hojas reales.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';

$clientesSource = (string) file_get_contents($baseDir . '/views/clientes.php');
if (preg_match("#foreach \(\[('[a-z_0-9]+'(?:,\s*'[a-z_0-9]+')*)\] as \\\$id\) \{#", $clientesSource, $m) !== 1) {
    fwrite(STDERR, "No se localizo la lista de insights de filtro en views/clientes.php\n");
    exit(1);
}
$insightIds = [];
if (preg_match_all("#'([a-z_0-9]+)'#", $m[1], $ids) > 0) {
    $insightIds = $ids[1];
}
if (count($insightIds) !== 4) {
    fwrite(STDERR, 'Se esperaban cuatro insights de riesgo y se encontraron ' . count($insightIds) . "\n");
    exit(1);
}

// La geometria es la que declara el grupo en la vista; se extrae igual.
if (preg_match("#'option_shape' => 'toggle',\s*'option_class' => '([^']+)',#", (string) file_get_contents($baseDir . '/views/partials/clientes/lista.php'), $g) !== 1) {
    fwrite(STDERR, "No se localizo la geometria del grupo de insight en views/partials/clientes/lista.php\n");
    exit(1);
}
$optionClass = $g[1];

$chips = [['id' => 'all', 'tone' => 'neutral']];
foreach ($insightIds as $insightId) {
    $chips[] = ['id' => $insightId, 'tone' => ui_badge_state_tone('cliente_insight', $insightId)];
}

$body = '';
foreach ($chips as $chip) {
    foreach ([true, false] as $selected) {
        $classes = ui_selectable_classes('toggle') . ' ' . $optionClass . ' ' . ui_badge_skin_classes($chip['tone'], 'soft');
        $body .= '<div data-chip="' . $chip['id'] . '" data-estado="' . ($selected ? 'on' : 'off') . '" class="p-3">'
            . '<button ' . ui_selected_attribute($selected, 'pressed') . ' class="' . $classes . '">' . s($chip['id']) . '</button>'
            . '</div>';
    }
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
    // El popover de filtros es una tarjeta blanca: es el fondo real de estos chips.
    . 'body{margin:0;padding:12px;background:var(--color-surface)}</style>' . "\n"
    . '</head><body class="admin-workspace"><div id="main-content">' . $body . '</div>'
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>'
    . '</body></html>';
