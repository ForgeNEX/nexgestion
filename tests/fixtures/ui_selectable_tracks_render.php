<?php

declare(strict_types=1);

/**
 * Fixture que mide LA PISTA de cada barra `segment` del core.
 *
 * POR QUÉ EXISTE. `.ui-selectable--segment` marca lo seleccionado pintándolo de
 * `--ds-semantic-surface-card` -blanco- y elevándolo. Eso sólo se lee si el
 * CONTENEDOR es una pista HUNDIDA. Un contenedor pintado de blanco
 * (`bg-white`, `bg-surface`, `admin-soft-panel`...) deja blanco sobre blanco:
 * la barra parece migrada y no se distingue nada. Es el mismo fallo que
 * `chip` sin geometría, movido un escalón.
 *
 * QUÉ RENDERIZA. Para cada barra, el CONTENEDOR REAL -su atributo `class`
 * extraído literalmente del fichero de la vista por un marcador único- con dos
 * botones de la primitiva dentro. No se maqueta nada: lo que decide el
 * contraste es exactamente ese par (clases del contenedor, piel de la
 * primitiva), y es lo único que se monta.
 *
 * Si un marcador deja de encontrarse, la fixture aborta: la vista cambió y hay
 * que volver a mirarla, no dar verde por omisión.
 *
 * Argumento 1: `page` para envolver en un documento con las hojas reales.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';

/**
 * Barras `segment` del core y el marcador que localiza su contenedor.
 * El marcador es una expresión regular con UN grupo: el atributo `class` del
 * contenedor que envuelve a los botones.
 */
$barras = [
    // --- precedentes que ya estaban bien -------------------------------
    'notas'            => ['views/notas.php', '~<div class="(ui-selectable-track inline-flex h-10 items-center gap-1 rounded-md p-1 align-middle)">~'],
    'tareas'           => ['views/tareas.php', '~<div data-tasks-mode-switcher="hero" class="([^"]+)">~'],
    'prospectos360'    => ['views/prospectos.php', '~<div class="(ui-selectable-track inline-flex min-h-10 max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle)">~'],
    'clientes360'      => ['views/partials/clientes/detalle.php', '~<div class="(ui-selectable-track inline-flex min-h-10 max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle)">~'],
    'pagos'            => ['views/configuracion_pagos.php', '~<div class="(ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-full p-1)">~'],
    'triggers'         => ['views/configuracion_triggers.php', '~<nav class="(ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1)" aria-label="Secciones de automatiz~u'],
    'calendario'       => ['views/calendario_fullcalendar.php', '~<div class="(ui-selectable-track inline-flex rounded-md border border-secondary/20 p-1 gap-1)">~'],

    // --- el resto del censo --------------------------------------------
    'ayuda'            => ['views/ayuda.php', '~<div class="(ui-selectable-track inline-flex items-center gap-1 rounded-2xl border border-tertiary/15 [^"]+)">~'],
    'auditoria'        => ['views/configuracion_auditoria.php', '~<div class="(ui-selectable-track inline-flex flex-wrap items-center gap-1 rounded-2xl border border-secondary/10 p-1\.5)">~'],
    'facturacion'      => ['views/configuracion_facturacion.php', '~<div class="([^"]*)" role="tablist">~'],
    'general'          => ['views/configuracion_general.php', '~<div class="(ui-selectable-track flex flex-wrap items-center gap-1 rounded-2xl p-1)">~'],
    'temas'            => ['views/configuracion_temas.php', '~<div class="(ui-selectable-track mb-5 inline-flex[^"]+)">~'],
    'apiDominios'      => ['views/configuracion_api.php', '~<div class="(ui-selectable-track flex flex-wrap items-center gap-1 rounded-2xl p-1)">~'],
    'apiSubmenu'       => ['views/configuracion_api.php', '~<div id="api-submenu" class="([^"]+)"~'],
    // --- barras que eran `chip` y resultaron ser de SELECCION UNICA --------
    // El criterio no es el nombre ("filtro" o "pestana") sino si son
    // mutuamente excluyentes. Todas estas escriben UN parametro con varios
    // valores, o encienden uno y apagan el resto desde JavaScript.
    'clientesTipo'     => ['views/partials/clientes/lista.php', '~<div class="(ui-selectable-track mt-3 mb-6 [^"]+)">~'],
    // El popover de Clientes ya no escribe su contenedor a mano: lo DECLARA
    // (`container_class`) y lo pinta `core_table_filter_groups.php`. Se mide la
    // declaracion, que es lo que de verdad se renderiza; el `<div>` literal que
    // queda mas arriba en el fichero es el popover heredado, oculto y sin un
    // solo consumidor.
    'clientesTipoPop'  => ['views/partials/clientes/lista.php', "~'container_class' => '(ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1)',~"],
    'submissions'      => ['views/formularios/submissions.php', '~<div class="(ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1)">~'],
    'perfilActividad'  => ['views/partials/profile_activity_hub.php', '~<div class="(ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1)">~'],
    'prospectosAds'    => ['views/prospectos.php', '~<div class="(ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1)">~'],
    'clickupPanel'     => ['views/partials/sidebar_clickup_panel.php', '~<div class="(clickup-context-panel__tabs ui-selectable-track)" role="tablist"~'],
    'corechatAlcance'  => ['views/corechat.php', '~<div class="(corechat-topic-tags__scopes ui-selectable-track[^"]*)">~'],
    'seguridad'        => ['views/configuracion_seguridad.php', '~<nav class="(core-pines-tabs__list [^"]+)" role="tablist"~'],
    'agentes'          => ['views/configuracion_agentes.php', '~<div class="(core-pines-tabs__list [^"]+)" role="tablist"~'],
    'extracciones'     => ['views/extracciones.php', '~<nav aria-label="Vista de extracciones" class="([^"]+)">~'],
    'gestion'          => ['views/gestion.php', '~<div class="(ui-selectable-track flex min-w-max items-center gap-1 overflow-x-auto rounded-full p-1)">~'],
    'propuestas'       => ['views/propuestas_presupuestos.php', '~<div class="(ui-selectable-track flex min-w-max items-center gap-1 overflow-x-auto rounded-full p-1)">~'],
    'knowledgeManage'  => ['views/partials/knowledge/_manage.php', '~<div class="(ui-selectable-track flex rounded-2xl p-1)">~'],
    'mensajes'         => ['views/mensajes.php', '~<div class="(ui-selectable-track inline-flex items-center gap-1 rounded-md border border-secondary/20 p-1)">~'],
];

/**
 * Contenedores que NO son pista propia porque la pinta su tarjeta padre: se
 * miden con el padre alrededor, que es como se ven en pantalla.
 */
$padres = [
    'facturacion' => 'rounded-[24px] border border-neutral bg-white/90 p-3 shadow-xs',
    'general'     => 'rounded-[1.5rem] border border-secondary/10 bg-white/80 p-3',
    'gestion'     => 'mb-6 rounded-[1.5rem] border border-secondary/10 bg-surface/90 p-3 shadow-[0_20px_50px_-35px_rgba(15,23,42,0.28)]',
];

$claseBoton = ui_selectable_classes('segment') . ' inline-flex h-8 shrink-0 items-center justify-center rounded-md px-4 text-sm';

$body = '';
foreach ($barras as $clave => [$relativePath, $pattern]) {
    $source = (string) file_get_contents($baseDir . '/' . $relativePath);
    if (preg_match($pattern, $source, $m) !== 1) {
        fwrite(STDERR, "No se localizó el contenedor de la barra `{$clave}` en {$relativePath}\n");
        exit(1);
    }
    $inner = '<div data-pista="1" class="' . $m[1] . '">'
        . '<button ' . ui_selected_attribute(true, 'pressed') . ' class="' . $claseBoton . '">Activa</button>'
        . '<button ' . ui_selected_attribute(false, 'pressed') . ' class="' . $claseBoton . '">Otra</button>'
        . '</div>';
    if (isset($padres[$clave])) {
        $inner = '<div data-padre="1" class="' . $padres[$clave] . '">' . $inner . '</div>';
    }
    $body .= '<div data-barra="' . $clave . '" class="p-4">' . $inner . '</div>';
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

/*
 * `admin-soft-panel` y `admin-shell-card` los pinta `admin.php` en una hoja en
 * linea, no en un `.css`: se copian aqui SOLO para poder medirlos, tomados de
 * `admin.php`. Si alli cambian, esta copia deja de representarlos, asi que la
 * prueba lo dice en su mensaje.
 */
$adminPanels = <<<CSS
body.admin-workspace .admin-shell-card { border: 1px solid color-mix(in srgb, var(--color-tertiary) 18%, rgba(148,163,184,.18)); background: linear-gradient(180deg, color-mix(in srgb, var(--color-surface) 94%, white 6%) 0%, color-mix(in srgb, var(--color-surface) 90%, var(--color-tertiary) 10%) 100%); }
body.admin-workspace .admin-soft-panel { border: 1px solid color-mix(in srgb, var(--color-tertiary) 14%, rgba(148,163,184,.16)); background: linear-gradient(180deg, color-mix(in srgb, white 84%, var(--color-surface) 16%) 0%, color-mix(in srgb, var(--color-surface) 94%, var(--color-tertiary) 6%) 100%); }
CSS;

echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="light"><head><meta charset="utf-8">' . "\n"
    . $links
    . '<style>' . $themeCss . '</style>' . "\n"
    . '<style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;'
    . '--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;'
    . '--font-label:monospace;--radius-sm:4px;--radius-md:6px;--radius-lg:10px}'
    . 'body{margin:0;padding:12px;background:var(--color-neutral)}</style>' . "\n"
    . '<style>' . $adminPanels . '</style>' . "\n"
    . '</head><body class="admin-workspace"><div id="main-content">' . $body . '</div>'
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>'
    . '</body></html>';
