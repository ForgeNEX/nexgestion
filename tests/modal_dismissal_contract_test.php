<?php

declare(strict_types=1);

/**
 * NINGUN MODAL DEL CRM SE DESCARTA HACIENDO CLIC FUERA.
 *
 * ---------------------------------------------------------------------------
 * POR QUE
 * ---------------------------------------------------------------------------
 * Medio modal es fondo. Un clic perdido -al ir a por un dato de la pantalla de
 * detras, al soltar el raton fuera del dialogo tras seleccionar texto- borraba
 * un formulario a medio rellenar sin preguntar. Peor: en los modales de Alpine
 * el mismo clic que ABRE el modal llega tambien al oyente de `click.away` con
 * el dialogo ya visible, asi que el boton parecia no funcionar y el modal se
 * quedaba "oculto" sin poder reabrirse.
 *
 * A partir de aqui un modal se cierra con sus botones -X, Cancelar, Cerrar- o
 * con Escape, que son gestos deliberados.
 *
 * ---------------------------------------------------------------------------
 * QUE VIGILA
 * ---------------------------------------------------------------------------
 *   1. CorePines -el motor de modales del core y de los modulos que lo usan-
 *      no engancha ningun cierre al backdrop ni al viewport, ni en el modal
 *      ni en el slideover.
 *   2. Ninguna CAPA de modal del core (`fixed inset-0`) lleva `@click.self`,
 *      `@click.away` ni `@click.outside`.
 *   3. Los cierres por clic fuera que quedan en el core son de MENUS y
 *      POPOVERS -un desplegable de cuenta, un selector de fecha-, donde
 *      cerrar al pulsar fuera es lo que el usuario espera y no hay nada que
 *      perder. Van declarados uno a uno: uno nuevo sin declarar pone esto en
 *      rojo para que alguien decida si es menu o es modal.
 */

$root = dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. El motor
 * ---------------------------------------------------------------------- */

$pines = (string) file_get_contents($root . '/assets/js/core-pines.js');
$assert(!str_contains($pines, 'dismissFromOverlay'), 'CorePines ya no descarta un modal por clic en el overlay.');
$assert(
    !preg_match('/modal-backdrop="1"\'\)\s*\.addEventListener\("click"/', $pines)
        && !preg_match('/slideover-backdrop="1"\'\)\.addEventListener\("click"/', $pines),
    'Ni el backdrop del modal ni el del slideover tienen oyente de cierre.'
);
$assert(str_contains($pines, 'canDismissModal'), 'Escape sigue gobernado por `data-core-pines-modal-dismissible`.');

/* -------------------------------------------------------------------------
 * 2 y 3. Las vistas del core
 * ---------------------------------------------------------------------- */

/** Menus y popovers donde cerrar al pulsar fuera es lo esperado. */
$popoversDeclarados = [
    'admin.php' => ['cuentaMenuAbierto = false'],
    'views/partials/sidebar_clickup_rail.php' => ['openUser = false'],
    'views/corechat.php' => ['closeSearchPanel()'],
    'views/propuestas_presupuestos.php' => ['datePickerOpen=false'],
    'public/booking_form.php' => ['closeDatePicker()'],
];

$ficheros = [];
$directorios = [$root . '/views', $root . '/mounts', $root . '/public'];
foreach ($directorios as $directorio) {
    if (!is_dir($directorio)) {
        continue;
    }
    $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directorio, FilesystemIterator::SKIP_DOTS));
    foreach ($iterador as $fichero) {
        if ($fichero->isFile() && strtolower($fichero->getExtension()) === 'php') {
            $ficheros[] = $fichero->getPathname();
        }
    }
}
$ficheros[] = $root . '/admin.php';
sort($ficheros);

$sinDeclarar = [];
$capasQueCierran = [];
foreach ($ficheros as $ruta) {
    $relativa = ltrim(str_replace($root, '', $ruta), '/');
    $fuente = (string) file_get_contents($ruta);

    // 2. Una capa de modal no puede cerrar por clic.
    preg_match_all('/<div[^>]*fixed inset-0[^>]*>/', $fuente, $capas);
    foreach ($capas[0] as $capa) {
        if (preg_match('/@click\.(self|away|outside)|x-on:click\.(self|away|outside)/', $capa) === 1) {
            $capasQueCierran[] = $relativa;
        }
    }

    // 3. Todo cierre por clic fuera que quede tiene que estar declarado.
    preg_match_all('/(?:@|x-on:)click\.(?:away|outside)="([^"]*)"/', $fuente, $cierres);
    foreach ($cierres[1] as $expresion) {
        if (!in_array($expresion, $popoversDeclarados[$relativa] ?? [], true)) {
            $sinDeclarar[] = $relativa . ' => ' . $expresion;
        }
    }
}

$assert($capasQueCierran === [], 'Ninguna capa de modal se cierra al pulsar sobre ella (' . implode(', ', array_unique($capasQueCierran)) . ').');
$assert($sinDeclarar === [], 'Todo cierre por clic fuera del core esta declarado como menu o popover (' . implode(' | ', $sinDeclarar) . ').');

/* -------------------------------------------------------------------------
 * 4. El cierre por backdrop escrito a mano
 * -------------------------------------------------------------------------
 * Antes de esto, `admin.php` cerraba por su cuenta CUALQUIER capa
 * `.fixed.inset-0.z-50` de cualquier vista al pulsar el fondo, y lo hacia
 * añadiendo la clase `hidden`. En un modal de Alpine eso deja el estado en
 * `true` y la capa oculta por una clase que Alpine no gobierna: el boton de
 * abrir ya no dispara nada y el modal no vuelve hasta recargar la pagina.
 * Aparte, ocho vistas enganchaban su propio oyente al backdrop.
 */
$cierresBackdrop = [];
foreach ($ficheros as $ruta) {
    $relativa = ltrim(str_replace($root, '', $ruta), '/');
    foreach (file($ruta) ?: [] as $numero => $linea) {
        if (stripos($linea, 'backdrop') === false) {
            continue;
        }
        $engancha = preg_match('/addEventListener\(\s*[\x27"]click|@click\.self|onclick=/i', $linea) === 1;
        if (!$engancha) {
            continue;
        }
        // El buscador global (Spotlight) no es un modal: es una paleta de
        // comandos sin nada que perder, y cerrarla al pulsar fuera es lo que
        // el usuario espera.
        if ($relativa === 'admin.php' && str_contains($linea, 'closeSpotlight')) {
            continue;
        }
        $cierresBackdrop[] = $relativa . ':' . ($numero + 1);
    }
}
$assert($cierresBackdrop === [], 'Ninguna vista cierra un modal desde su backdrop (' . implode(', ', $cierresBackdrop) . ').');
$assert(
    !str_contains((string) file_get_contents($root . '/admin.php'), 'closeModalContainer'),
    'El shell no vuelve a cerrar capas ajenas por su cuenta: hacerlo con la clase `hidden` dejaba los modales de Alpine irrecuperables.'
);

/* -------------------------------------------------------------------------
 * Los modales que perdieron el clic fuera conservan su salida
 * ---------------------------------------------------------------------- */

$booking = (string) file_get_contents($root . '/views/booking_panel.php');
foreach (['srvModal', 'groupModal', 'resourceModal'] as $modal) {
    $assert(
        substr_count($booking, '@click="' . $modal . ' = false"') >= 2
            && str_contains($booking, '@keydown.escape.window="' . $modal . ' = false"'),
        "El modal `{$modal}` de Agenda se cierra con su X, con Cancelar y con Escape."
    );
}

echo $failures === 0
    ? PHP_EOL . 'OK: los modales del CRM solo se cierran a proposito.' . PHP_EOL
    : PHP_EOL . "FALLOS: {$failures}" . PHP_EOL;

exit($failures === 0 ? 0 : 1);
