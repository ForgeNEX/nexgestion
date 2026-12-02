<?php

declare(strict_types=1);

/**
 * GUARDA: ninguna hoja escrita dentro de una vista pinta una pildora nueva.
 *
 * ---------------------------------------------------------------------------
 * EL ESCONDITE QUE NINGUNA GUARDA MIRABA
 * ---------------------------------------------------------------------------
 * Las cuatro guardas de esta serie -boton, insignia, seleccionado y campo-
 * leen el atributo `class`. Un color escrito en un `<style>` de la propia
 * vista no esta ahi. Por eso la insignia de estado del listado de formularios
 * vivio la serie entera con sus tres `rgba()` a mano sin que nada la contara,
 * hasta que se migro a mano en el primer lote del barrido de insignias.
 *
 * Y es el peor escondite de los tres posibles, no uno mas: esa hoja NO ESTA EN
 * NINGUNA CAPA, asi que gana a `@layer components` -donde vive `.ui-field`- y
 * a `@layer utilities` -donde viven las clases que emiten las primitivas-. Un
 * marcado que adopte la primitiva con una regla asi encima queda adoptado en
 * el fichero y pisado en la pantalla. Adopcion falsa con la guarda en verde,
 * que es justo lo que esta serie persigue.
 *
 * ---------------------------------------------------------------------------
 * QUE MIDIO ESTE LOTE
 * ---------------------------------------------------------------------------
 * Doce pildoras pintadas por hoja local en `views/` y `mounts/`. Tres eran
 * dialecto puro y se cierran en este mismo lote:
 *
 *   `views/whiteboards.php` `.wb-chip`            2 usos, `rgba(148,163,184,.16)`
 *                                                 y `rgba(248,250,252,.95)` a mano
 *   `views/media_elfinder.php` `.media-dashboard-chip`
 *                                                 1 uso, `rgba(107,114,128,.2)`
 *   `views/notas.php` `.notes-chip`               CERO usos: regla muerta, se retira
 *
 * Las tres conservan su geometria en la hoja -radio, relleno, versalitas- y
 * toman el color de `ui_badge_skin_classes('neutral', 'soft')` en el marcado,
 * que es el criterio que la propia primitiva documenta: la geometria no entra.
 *
 * De las nueve restantes, SEIS se cerraron el 2026-09-19 cuando el usuario
 * decidio como tratar el editor oscuro: no repintarlo con la escala semantica
 * ni dejarlo, sino TOKENIZAR su superficie. Su paleta -pizarra con acento
 * naranja- se declara en `ThemeSchema` como `semantic.inverse`, la primitiva
 * gana los tonos `inverse` y `accent` que salen de esos tokens, y las
 * insignias del editor los piden con `ui_badge_skin_classes()`. Mismo pixel,
 * mismo color, otro origen: ahora sigue al tema publicado. Tres de esas seis
 * reglas ademas no tenian ni un sujeto en el marcado y se retiraron enteras.
 *
 * Quedan TRES, y ninguna es una insignia: dos son un enlace y un CTA con forma
 * de capsula -territorio de la primitiva de boton- y la tercera es el ordinal
 * de linea del formulario de operacion, que comunica posicion y no estado.
 *
 * ---------------------------------------------------------------------------
 * QUE SE EXIGE
 * ---------------------------------------------------------------------------
 *   1. El detector sigue viendo el censo: una guarda que solo prohibe se puede
 *      satisfacer cegando el detector.
 *   2. Ninguna pildora sin declarar. Una nueva falla con su fichero, su linea
 *      y su selector.
 *   3. Cada declaracion sigue existiendo. Se ancla al SELECTOR, no a la linea:
 *      una linea se mueve cada vez que alguien edita por encima.
 */

require_once __DIR__ . '/lib/ui_handwritten_criteria.php';

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$scanRoots = ['views', 'mounts'];

/**
 * DECLARADAS. Fichero => selector => motivo.
 */
$declaradas = [
    'views/partials/gestion_facturacion.php' => [
        '.billing-governed-link' => 'NO ES UNA INSIGNIA: es un ENLACE con forma de capsula dentro de la superficie oscura del editor. Su piel corresponde a la primitiva de boton, no a la de insignia, y su migracion es el lote de botones del editor.',
        '.billing-preview-print-cta' => 'NO ES UNA INSIGNIA: es la llamada a la accion de imprimir la vista previa, con forma de capsula. Territorio de `ui_button_classes()`, mismo lote que el enlace de arriba.',
    ],
    'views/partials/erp_operation_form_styles.php' => [
        '.erp-operation-line-card__badge' => 'CONTADOR, NO ESTADO. Es el ordinal de la linea dentro de la tarjeta de operacion: `min-width` de 1,75 rem y `height` fija para que todos los numeros ocupen lo mismo. La escala de la insignia comunica estado del dominio; aqui el dato es una posicion.',
    ],
];

/* -------------------------------------------------------------------------
 * Escaneo.
 * ---------------------------------------------------------------------- */

$files = [];
foreach ($scanRoots as $root) {
    $files = array_merge($files, ui_guard_collect($baseDir . '/' . $root, ['php']));
}
$assert($files !== [], 'El escaneo encuentra ficheros en el ambito vigilado (' . count($files) . ').');

$hojasVistas = 0;
$reglasVistas = 0;
$encontradas = [];
foreach ($files as $absolute) {
    $relative = ui_guard_relative($absolute, $baseDir);
    $contents = (string) file_get_contents($absolute);
    if (!str_contains($contents, '<style')) {
        continue;
    }
    $hojasVistas++;
    foreach (ui_guard_local_sheet_pill_rules($contents) as $regla) {
        $reglasVistas++;
        $encontradas[$relative][$regla['selector']] = $regla['linea'];
    }
}

/*
 * EL DETECTOR SIGUE VIENDO. Contra el arbol de este lote habia 12 pildoras
 * repartidas en 6 ficheros, y 18 vistas con hoja propia -contadas con
 * `grep -rl "<style" views/ mounts/`-. Una guarda que solo prohibe se puede
 * satisfacer cegando el detector: si un cambio de expresion regular dejara de
 * ver las hojas, todo saldria verde sin que nadie migrara nada.
 */
$assert(
    $hojasVistas >= 15,
    "El detector sigue viendo las hojas escritas dentro de las vistas: {$hojasVistas} (en este lote eran 18; minimo exigido 15)."
);

/* -------------------------------------------------------------------------
 * El trinquete.
 * ---------------------------------------------------------------------- */

$sinDeclarar = [];
foreach ($encontradas as $relative => $selectores) {
    foreach ($selectores as $selector => $linea) {
        if (isset($declaradas[$relative][$selector])) {
            continue;
        }
        $sinDeclarar[] = $relative . ':' . $linea . ' :: ' . $selector;
    }
}

$assert(
    $sinDeclarar === [],
    'Ninguna hoja escrita dentro de una vista pinta una pildora sin declarar.'
        . ($sinDeclarar === [] ? ' (' . $reglasVistas . ' declaradas)' : ' Encontradas ' . count($sinDeclarar) . ': '
            . implode(' | ', array_slice($sinDeclarar, 0, 8))
            . ' -- si es una insignia de estado, su color sale de `ui_badge_skin_classes()` y la hoja se queda la geometria.'),
);

$declaracionesPerdidas = [];
foreach ($declaradas as $relative => $selectores) {
    foreach ($selectores as $selector => $motivo) {
        if (!isset($encontradas[$relative][$selector])) {
            $declaracionesPerdidas[] = $relative . ' :: ' . $selector;
        }
    }
}

$assert(
    $declaracionesPerdidas === [],
    'Cada pildora declarada sigue existiendo donde dice su selector.'
        . ($declaracionesPerdidas === [] ? '' : ' Caducadas: ' . implode(', ', $declaracionesPerdidas)
            . ' -- si la regla se migro o se borro, retira su linea.'),
);

foreach ($declaradas as $relative => $selectores) {
    foreach ($selectores as $selector => $motivo) {
        $linea = $encontradas[$relative][$selector] ?? 0;
        echo '[DECLARADA] ' . $relative . ':' . $linea . ' ' . $selector . ' -- ' . $motivo . PHP_EOL;
    }
}

/* -------------------------------------------------------------------------
 * Las tres que cerro este lote no vuelven.
 * ---------------------------------------------------------------------- */

$cerradas = [
    'views/whiteboards.php' => '.wb-chip',
    'views/media_elfinder.php' => '.media-dashboard-chip',
];
foreach ($cerradas as $relative => $selector) {
    $contenido = (string) file_get_contents($baseDir . '/' . $relative);
    $assert(
        !isset($encontradas[$relative][$selector]),
        "{$relative}: `{$selector}` conserva su geometria en la hoja y ya no decide color."
    );
    $assert(
        str_contains($contenido, "ui_badge_skin_classes('neutral', 'soft')"),
        "{$relative}: el color de esa pildora lo pone la primitiva en el marcado."
    );
}

$assert(
    !str_contains((string) file_get_contents($baseDir . '/views/notas.php'), '.notes-chip'),
    'views/notas.php: la regla muerta `.notes-chip` -cero usos en el marcado- ya no esta.'
);

echo PHP_EOL . '[NOTA] ' . $reglasVistas . ' pildoras pintadas por hoja local, todas declaradas, en '
    . count($encontradas) . ' ficheros de ' . $hojasVistas . ' con hoja propia.' . PHP_EOL;

echo $failures === 0
    ? PHP_EOL . 'OK: ninguna hoja de vista pinta una pildora nueva.' . PHP_EOL
    : PHP_EOL . "FALLOS: {$failures}" . PHP_EOL;

exit($failures === 0 ? 0 : 1);
