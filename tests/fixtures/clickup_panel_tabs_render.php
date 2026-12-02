<?php

declare(strict_types=1);

/**
 * Fixture de las pestañas NAVEGACIÓN/ACCIONES del panel contextual del rail.
 *
 * POR QUÉ TIENE FIXTURE PROPIA. Estas pestañas no se pintan con los tokens
 * generales: el panel declara su PALETA PROPIA
 * (`--clickup-panel-*`) en `assets/css/theme-runtime-v2.css`, dentro de
 * `#sidebar-clickup-shell .clickup-context-panel`. Medirlas fuera de esa
 * cadena -como hacía la fixture compartida, que inyectaba valores fijos- mide
 * un decorado, no la pantalla: con los tokens reales la pista y la
 * seleccionada salían al revés que en el resto del core.
 *
 * QUÉ MONTA. El marcado real de `views/partials/sidebar_clickup_panel.php`
 * dentro del ancestro real (`#sidebar-clickup-shell` > `.clickup-context-panel`)
 * y con la hoja real del panel (`views/sidebar_clickup.php`), de modo que la
 * cadena de tokens es la de producción.
 *
 * Argumento 1: `claro` (por defecto) u `oscuro`. El modo oscuro no viene en un
 * tema del repositorio -sólo se envía `nexo-foundation`, que es claro-, así
 * que se simula VOLTEANDO LOS PRIMITIVOS de superficie y contenido, que es lo
 * que hace un tema oscuro. Sirve para lo único que hay que comprobar aquí: que
 * la relación pista/seleccionada sobrevive al volteo, en vez de depender de
 * que el fondo sea claro.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';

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

// Hoja real del panel: geometría de la pista y de la pestaña.
$panelCss = $slice('views/sidebar_clickup.php', '.clickup-context-panel__tabs {', "\n}");
$panelTabCss = $slice('views/sidebar_clickup.php', '.clickup-context-panel__tab {', "\n}");

$tabsHtml = $render(
    $slice('views/partials/sidebar_clickup_panel.php', '<div class="clickup-context-panel__tabs ui-selectable-track" role="tablist"', '</div>'),
    [
        'panelGroup' => ['label' => 'Ventas'],
        'panelNavKey' => 'ventas-nav',
        'panelActionsKey' => 'ventas-actions',
        'panelGroupExprValue' => "'ventas'",
    ]
);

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

$modo = (string) ($argv[1] ?? 'claro');
$volteo = $modo === 'oscuro'
    ? ':root{--ds-semantic-surface-canvas:#0B0E14;--ds-semantic-surface-card:#161B22;'
      . '--ds-semantic-surface-sunken:#0F141B;--ds-semantic-surface-selected:#1F2630;'
      . '--ds-semantic-content-primary:#E6EDF3;--ds-semantic-content-secondary:#9DA7B3;'
      . '--ds-semantic-content-tertiary:#6E7A88;--ds-semantic-border-subtle:#232B36;'
      . '--ds-semantic-border-default:#30363D;--color-surface:#161B22;--color-neutral:#0F141B;'
      . '--color-primary:#E6EDF3;--color-secondary:#9DA7B3}'
    : '';

echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="' . ($modo === 'oscuro' ? 'dark' : 'light') . '"><head><meta charset="utf-8">' . "\n"
    . $links
    . '<style>' . $themeCss . '</style>' . "\n"
    . '<style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;'
    . '--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;'
    . '--font-label:monospace}</style>' . "\n"
    . '<style>' . $volteo . '</style>' . "\n"
    . '<style>' . $panelCss . "\n" . $panelTabCss . '</style>' . "\n"
    . '<style>body{margin:0;padding:20px;background:var(--ds-semantic-surface-canvas)}'
    . '#sidebar-clickup-shell{width:320px}'
    . '.clickup-context-panel{padding:12px;background:var(--clickup-panel-bg);color:var(--clickup-panel-content)}</style>' . "\n"
    . '</head><body><div id="sidebar-clickup-shell"><div class="clickup-context-panel">'
    . $tabsHtml
    . '</div></div><pre id="probe-out" style="position:fixed;left:-9999px"></pre></body></html>';
