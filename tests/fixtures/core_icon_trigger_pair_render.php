<?php

declare(strict_types=1);

/**
 * Fixture mínima para renderizar el par lápiz de Personalizar + slot de la
 * guía contextual (`data-context-guide-slot`) tal y como lo emiten de verdad
 * views/dashboard.php, views/partials/clientes/detalle.php y
 * views/prospectos.php, SIN bootstrap de PDO/GestorModulos.
 *
 * No reescribe el markup: localiza por bytes el bloque real
 * `<div class="flex items-center justify-end gap-2 mb-3">...</div>` en el
 * fichero fuente pedido por argv[1] ('dashboard'|'clientes'|'prospectos') y
 * lo EJECUTA con eval('?>' . $snippet) para que el `<?php include
 * .../core_dashboard_grid_editor_unlimited.php; ?>` (clientes/prospectos) o
 * el `<?php echo function_exists('core_icon_attrs') ? ... ?>` inline
 * (dashboard) corran de verdad. El HTML de salida es byte a byte el mismo
 * que ve el navegador para ese fragmento.
 *
 * Usado por tests/hero_canvas_personalizar_render_test.js.
 */

$root = dirname(__DIR__, 2);
require_once $root . '/helpers.php';

$scenario = $argv[1] ?? 'dashboard';

$sources = [
    'dashboard' => [
        'file' => $root . '/views/dashboard.php',
        'end' => '<div id="dashboard-layout"',
    ],
    'clientes' => [
        'file' => $root . '/views/partials/clientes/detalle.php',
        'end' => '<div id="client-profile-layout"',
    ],
    'prospectos' => [
        'file' => $root . '/views/prospectos.php',
        'end' => '<div id="prospect-profile-layout"',
    ],
];

if (!isset($sources[$scenario])) {
    fwrite(STDERR, "Escenario desconocido: {$scenario}\n");
    exit(1);
}

$file = $sources[$scenario]['file'];
$endNeedle = $sources[$scenario]['end'];
$source = (string) file_get_contents($file);
// El wrapper se localiza por el atributo que lo IDENTIFICA, no por su cadena
// de clases: la primera version buscaba `... gap-2 mb-3">` literal y se rompio
// en cuanto un lote de espaciado cambio ese margen a `-mb-1`. La clase de
// separacion es presentacion y cambia; `data-context-guide-slot` es el
// contrato de este bloque y no.
$slotPos = strpos($source, 'data-context-guide-slot');
$openPos = $slotPos === false ? false : strrpos(substr($source, 0, $slotPos), '<div class="flex');
if ($openPos === false) {
    fwrite(STDERR, "No se encontró el wrapper del par lápiz/guía en {$scenario} ({$file}).\n");
    exit(1);
}
$endPos = strpos($source, $endNeedle, $openPos);
if ($endPos === false) {
    fwrite(STDERR, "No se encontró el cierre del wrapper del par lápiz/guía en {$scenario} ({$file}).\n");
    exit(1);
}

$snippet = substr($source, $openPos, $endPos - $openPos);

// eval() ejecuta el snippet en el contexto de ESTE fichero (tests/fixtures/),
// así que __DIR__ dentro del snippet extraído ya no apunta a views/ ni a
// views/partials/clientes/: se sustituye por la ruta real del fichero fuente
// para que el include real (con __DIR__) resuelva igual que en el navegador.
// Es el único byte que se toca; el resto del snippet es texto tal cual salió
// del fichero fuente.
$snippet = str_replace('__DIR__', var_export(dirname($file), true), $snippet);

ob_start();
eval('?>' . $snippet);
echo ob_get_clean();
