<?php

declare(strict_types=1);

/**
 * Contrato de la zona de acciones irreversibles en Configuracion.
 *
 * ---------------------------------------------------------------------------
 * QUE VIGILA
 * ---------------------------------------------------------------------------
 * En Auditoria, Papelera, Automatizaciones y API convivian, con el mismo
 * aspecto y el mismo tamano de boton, dos cosas que no se parecen en nada:
 * filtros que solo miran y formularios que borran para siempre. Papelera
 * llegaba a ofrecer «Vaciar todo» en la cabecera, al lado de «Exportar CSV».
 *
 * A partir de aqui, TODO borrado masivo vive dentro de
 * `crm_config_ui_danger_zone()`, que se anuncia con una insignia de la
 * primitiva y nace cerrado. Esta prueba fija las dos mitades del contrato:
 *
 *   1. El bloque se pinta como se acordo: insignia `danger` de la primitiva,
 *      `<details>` CERRADO, aviso visible y cuerpo del dominio intacto.
 *      Sin cuerpo no se pinta nada: una zona de peligro vacia es ruido.
 *   2. Cada accion de purga del inventario esta DENTRO de una zona. Sacar un
 *      formulario de purga de su bloque -o anadir uno nuevo suelto- pone la
 *      prueba en rojo.
 */

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/views/partials/config_ui.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. Como se pinta
 * ---------------------------------------------------------------------- */

$html = crm_config_ui_danger_zone(
    'Borrar <historial>',
    'No se puede "deshacer".',
    '<form data-cuerpo="1">x</form>'
);

$assert(str_contains($html, 'data-config-danger-zone="1"'), 'La zona se marca con un ancla estable para el CSS y las pruebas.');
$assert((bool) preg_match('/<details\b/', $html), 'La zona se pliega: una accion irreversible no esta a un clic de un filtro.');
$assert(!preg_match('/<details[^>]*\sopen/i', $html), 'Nada abre la zona por defecto.');
$assert(str_contains($html, ui_badge_classes('danger', 'soft', 'sm')), 'La insignia de aviso sale de la primitiva, no de clases a mano.');
$assert(str_contains($html, '<form data-cuerpo="1">x</form>'), 'El cuerpo del dominio llega entero: aqui no viven rutas ni formularios.');
$assert(str_contains($html, 'Borrar &lt;historial&gt;') && str_contains($html, '&quot;deshacer&quot;'), 'Titulo y aviso se escapan.');
$assert(crm_config_ui_danger_zone('T', 'A', '   ') === '', 'Sin cuerpo no se pinta una cabecera de peligro vacia.');
$assert(!str_contains($html, 'text-red-') && !str_contains($html, 'bg-red-'), 'El rojo viene de los tokens de la primitiva, no de la paleta escrita a mano.');

/* -------------------------------------------------------------------------
 * 2. Que borrados masivos estan dentro
 * ---------------------------------------------------------------------- */

$inventario = [
    'views/configuracion_auditoria.php' => ['purge_audit_range', 'purge_audit_keep_latest'],
    'views/configuracion_papelera.php' => ['action=purge_range', 'action=purge_all'],
    'views/configuracion_triggers.php' => ['purge_run_history_range', 'purge_run_history_keep_latest'],
    'views/configuracion_api.php' => [
        'purge_inbound_logs_range',
        'purge_inbound_logs_keep_latest',
        'purge_webhook_deliveries_range',
        'purge_webhook_deliveries_keep_latest',
    ],
];

/**
 * Devuelve los tramos [inicio, fin] que van de un `ob_start()` a la llamada a
 * la zona de peligro que lo cierra. Un `ob_start()` que no acaba en una zona
 * -la cabecera de Papelera, por ejemplo- no cuenta como tramo protegido.
 */
$tramosProtegidos = static function (string $fuente): array {
    $tramos = [];
    $offset = 0;
    while (($fin = strpos($fuente, 'crm_config_ui_danger_zone(', $offset)) !== false) {
        $inicio = strrpos(substr($fuente, 0, $fin), 'ob_start()');
        if ($inicio !== false) {
            $tramos[] = [$inicio, $fin];
        }
        $offset = $fin + 1;
    }

    return $tramos;
};

foreach ($inventario as $ruta => $acciones) {
    $absoluta = dirname(__DIR__) . '/' . $ruta;
    $fuente = (string) file_get_contents($absoluta);
    $tramos = $tramosProtegidos($fuente);
    $assert($tramos !== [], basename($ruta) . ': la pantalla declara al menos una zona de borrado.');

    foreach ($acciones as $accion) {
        // El nombre de la accion tambien aparece arriba, en el manejador POST;
        // lo que importa es que el FORMULARIO que la ofrece este en la zona.
        $dentro = false;
        $offset = 0;
        while (($posicion = strpos($fuente, $accion, $offset)) !== false) {
            foreach ($tramos as [$inicio, $fin]) {
                if ($posicion > $inicio && $posicion < $fin) {
                    $dentro = true;
                    break 2;
                }
            }
            $offset = $posicion + 1;
        }
        $assert($dentro, basename($ruta) . ": «{$accion}» se ofrece dentro de la zona de borrado.");
    }
}

echo $failures === 0
    ? PHP_EOL . 'OK: los borrados masivos de Configuracion viven agrupados y plegados.' . PHP_EOL
    : PHP_EOL . "FALLOS: {$failures}" . PHP_EOL;

exit($failures === 0 ? 0 : 1);
