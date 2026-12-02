<?php

declare(strict_types=1);

/**
 * Fixture mínima para renderizar BARRAS DE PESTAÑAS REALES fuera del
 * orquestador, sin PDO y sin GestorModulos.
 *
 * Sirve a tests/ui_selectable_tabs_render_test.js. Cada barra se extrae del
 * fichero de su vista por marcadores de texto -no por número de línea- y se
 * ejecuta con datos sintéticos, de modo que lo que se mide es el marcado que
 * escribe la vista y la piel que pone la primitiva, no una maqueta.
 *
 * Las barras cubren los dos patrones que quedan y el precedente:
 *   `segment` sobre pista : views/gestion.php   -- migrada desde `tab`.
 *   `segment` de referencia: views/notas.php    -- el precedente.
 *   `segment` del 360      : views/prospectos.php.
 *   `tab` sobre línea base : views/booking_panel.php y views/informes.php,
 *                            que son los dos sitios que sí quieren subrayado.
 *
 * Argumento 1: `page` para envolver en un documento con las hojas reales.
 * Argumento 2: pestaña activa del 360 de Prospectos (por defecto `actividad`).
 * Argumento 3: sección activa de la barra de Gestión (por defecto `facturacion`).
 *              Ambos permiten conmutar y comprobar que sólo queda una activa.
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

// --- `tab`: barra de secciones de Gestión --------------------------------
$gestionSlice = $slice(
    'views/gestion.php',
    '$renderGestionTabs = static function (string $active): void {',
    "    <?php\n};"
);
ob_start();
$gestionActive = (string) ($argv[3] ?? 'facturacion');
eval($gestionSlice . ' $renderGestionTabs($gestionActive);');
$tabBarHtml = (string) ob_get_clean();

// --- `chip`: pestañas del 360 de Prospectos ------------------------------
$prospectSlice = $slice(
    'views/prospectos.php',
    '<section id="prospect-360-tabs"',
    "            <?php endif; ?>\n        </section>"
);
$prospectActiveTab = (string) ($argv[2] ?? 'actividad');
$prospectHtml = $render($prospectSlice, [
    'prospect_tabs' => ['resumen' => 'Resumen', 'actividad' => 'Actividad', 'documentos' => 'Documentos'],
    'prospect_tab' => $prospectActiveTab,
    'detail_id' => 7,
    'list_context_suffix' => '',
]);

// --- `segment`: selector de modo de Notas (el precedente) -----------------
$notasSlice = $slice(
    'views/notas.php',
    '<div class="ui-selectable-track inline-flex h-10 items-center gap-1 rounded-md p-1 align-middle">',
    "Cuadrícula</button>\n        </div>"
);
$notasHtml = $render($notasSlice, ['mode' => 'lista']);

// --- `tab` sobre línea base: barra de Reservas ----------------------------
$bookingSlice = $slice(
    'views/booking_panel.php',
    '<div class="flex flex-wrap border-b border-secondary/10 gap-6">',
    "</button>\n        </div>"
);
$bookingHtml = $render($bookingSlice, [
    'isRestaurantProfile' => false,
    'activeCapabilities' => [],
    'capabilities' => ['ui' => []],
]);

// --- `tab` sobre línea base: navegación de Informes -----------------------
$informesSlice = $slice(
    'views/informes.php',
    // Marcador corto a propósito: tiene que localizar la barra TAMBIÉN cuando el
    // `pb-2` sigue en el contenedor, que es la versión sin arreglar; si no, la
    // prueba explotaría en vez de dar rojo donde toca.
    '<nav class="mb-4 flex min-w-0 items-center gap-2 overflow-x-auto border-b border-secondary/10',
    '</nav>'
);
$reportStub = static fn (string $id, string $title): object => new class ($id, $title) {
    public function __construct(private string $id, private string $title) {}
    public function id(): string { return $this->id; }
    public function title(): string { return $this->title; }
    public function icon(): string { return 'file-text'; }
};
$informesHtml = $render($informesSlice, [
    'activeFamily' => ['label' => 'Comercial', 'reports' => [$reportStub('ventas', 'Ventas'), $reportStub('embudo', 'Embudo')]],
    'reportDefinition' => $reportStub('embudo', 'Embudo'),
    'reportPushUrl' => static fn (string $id): string => 'admin.php?view=informes&report=' . $id,
    'reportRouterUrl' => static fn (string $id): string => 'router.php?view=informes&report=' . $id,
]);

// --- `segment` recién migrados: barras que NO habían elegido patrón ------
//
// `configuracion_pagos.php` y `configuracion_triggers.php` usaban la forma
// `tab` sobre un contenedor sin línea base ni pista: el filete inferior caía
// dentro de una píldora y no tocaba nada. Pasan a `segment` con pista en el
// contenedor. Sus barras nacen con todas las pestañas en `aria-selected=false`
// y es el JavaScript de la vista quien activa una; ese JavaScript sólo escribe
// el ATRIBUTO -la piel la pone `.ui-selectable`-, así que la prueba conmuta
// escribiendo el mismo atributo.
$pagosSlice = $slice(
    'views/configuracion_pagos.php',
    '<div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-full p-1">',
    "PayPal\n                    </button>\n                </div>"
);
$pagosHtml = $render($pagosSlice, []);

$triggersSlice = $slice(
    'views/configuracion_triggers.php',
    '<nav class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1"',
    '</nav>'
);
$triggersHtml = $render($triggersSlice, []);

// --- `segment`: pestañas del 360 de Clientes ------------------------------
// Gemela de la del 360 de Prospectos. Aquí sí es el SERVIDOR quien marca la
// activa, así que se puede conmutar volviendo a renderizar.
$clienteSlice = $slice(
    'views/partials/clientes/detalle.php',
    '<div class="ui-selectable-track inline-flex min-h-10 max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle">',
    '<?php endforeach; ?>'
) . "\n</div>";

$clienteHtml = $render($clienteSlice, [
    'detalle_tabs' => ['vista_general' => 'Vista general', 'actividad' => 'Actividad', 'documentos' => 'Documentos'],
    'detalle_tab' => (string) ($argv[4] ?? 'vista_general'),
    'client_id' => 3,
    'detalle_month_input' => '2026-01',
]);

// --- `segment` heredado de `core-pines-tabs` -----------------------------
//
// `views/configuracion_seguridad.php` usaba la piel paralela de
// `core-pines-tabs`. Ahora el disparador consume la primitiva y el contenedor
// -variante `buttons`, sin linea base- pinta la pista.
$seguridadSlice = $slice(
    'views/configuracion_seguridad.php',
    '<div data-core-pines-tabs="1" data-core-pines-tabs-variant="buttons" class="core-pines-tabs" aria-label="Secciones de seguridad">',
    '</nav>'
) . '</div>';
$seguridadHtml = $render($seguridadSlice, [
    'isAdminGroup' => true,
    'defaultSecurityTab' => (string) ($argv[5] ?? 'sessions'),
]);

// --- `segment` del panel de ClickUp --------------------------------------
//
// Tenia CSS propio (`.clickup-context-panel__tab.is-active`). Su hoja vive en
// `views/sidebar_clickup.php`, asi que se inyecta con el tramo: es la que
// aporta la pista y la geometria, y ahora tambien PARAMETRIZA la primitiva.
$clickupCss = $slice('views/sidebar_clickup.php', '.clickup-context-panel__tabs {', '--ui-selectable-on-content: var(--clickup-panel-content);
}');
$clickupSlice = $slice(
    'views/partials/sidebar_clickup_panel.php',
    '<div class="clickup-context-panel__tabs ui-selectable-track" role="tablist"',
    '</div>'
);
$clickupHtml = '<style>:root{--clickup-panel-bg:#FFFFFF;--clickup-panel-content:#17191C;--clickup-panel-muted:#8A9099;--clickup-panel-tab-track:#E3E7EC}'
    . $clickupCss . '</style>'
    . $render($clickupSlice, [
        'panelGroup' => ['label' => 'Ventas'],
        'panelNavKey' => 'ventas-nav',
        'panelActionsKey' => 'ventas-actions',
        'panelGroupExprValue' => "'ventas'",
    ]);

// --- `chip`: alcance del filtro de CoreChat ------------------------------
//
// Es la barra que NINGUNA guarda de texto puede ver -no declara `role="tab"`-,
// asi que se cubre aqui por comportamiento, como dice su propia guarda.
$corechatCss = (string) file_get_contents($baseDir . '/assets/css/corechat.css');
$corechatSlice = $slice('views/corechat.php', '<div class="corechat-topic-tags__scopes ui-selectable-track', '</div>');
$corechatHtml = '<style>' . $corechatCss . '</style>' . $render($corechatSlice, []);

// --- `segment`: contadores TODOS / EMPRESAS / PERSONAS de la lista de Clientes
//
// Es la barra de la captura del usuario. Estaba en `chip` porque se clasifico
// por su nombre -"contadores"- en vez de por su comportamiento: los tres
// escriben el MISMO parametro `client_type` y el activo sale de comparar UNA
// variable, asi que son mutuamente excluyentes.
$clientesTipoSlice = $slice(
    'views/partials/clientes/lista.php',
    '<div class="ui-selectable-track mt-3 mb-6',
    '<?php if ($tag_filter_id > 0): ?>'
);
// Los tres botones y nada mas: el resto de la fila -la etiqueta activa- no es
// parte de la barra.
$clientesTipoSlice = substr($clientesTipoSlice, 0, strrpos($clientesTipoSlice, '</button>') + 9) . '</div>';
$clientesTipoHtml = $render($clientesTipoSlice, [
    'query_search' => '', 'query_per_page' => 25, 'query_tag_id' => 0, 'query_insight' => '',
    'client_type_filter' => (string) ($argv[6] ?? 'all'),
    'type_counts' => ['all' => 43, 'empresa' => 4, 'persona' => 34],
]);

$body = '<div data-barra="tab">' . $tabBarHtml . '</div>'
    . '<div data-barra="chip">' . $prospectHtml . '</div>'
    . '<div data-barra="segment">' . $notasHtml . '</div>'
    . '<div data-barra="subrayado-booking" class="bg-surface p-3">' . $bookingHtml . '</div>'
    . '<div data-barra="subrayado-informes" class="bg-surface p-3">' . $informesHtml . '</div>'
    . '<div data-barra="segmento-pagos" class="bg-surface p-3">' . $pagosHtml . '</div>'
    . '<div data-barra="segmento-triggers" class="bg-surface p-3">' . $triggersHtml . '</div>'
    . '<div data-barra="segmento-cliente360" class="bg-surface p-3">' . $clienteHtml . '</div>'
    . '<div data-barra="segmento-seguridad" class="bg-surface p-3">' . $seguridadHtml . '</div>'
    . '<div data-barra="segmento-clickup" class="bg-surface p-3">' . $clickupHtml . '</div>'
    . '<div data-barra="chip-corechat" class="bg-surface p-3">' . $corechatHtml . '</div>'
    . '<div data-barra="segmento-clientes-tipo" class="bg-surface p-3">' . $clientesTipoHtml . '</div>';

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
