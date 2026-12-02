<?php

declare(strict_types=1);

/**
 * Las acciones del panel de Agenda no devuelven al usuario a otra pantalla.
 *
 * ---------------------------------------------------------------------------
 * QUE PASABA
 * ---------------------------------------------------------------------------
 * Cada accion del panel -guardar un servicio, borrarlo, crear un bloqueo,
 * eliminar una zona- recarga la vista ENTERA en `#main-content`. La pestaña
 * activa es estado de servidor (`booking_tab`), pero los formularios de
 * mutacion no la enviaban: la respuesta llegaba renderizada en «Agenda».
 *
 * El efecto para el usuario es que la accion parece fallar. Creas un servicio
 * y no aparece -estas en otra pestaña-; lo borras y tampoco ves el resultado.
 *
 * Y no basta con poner la pestaña en la URL: las pestañas las conmuta Alpine
 * sin ir al servidor, asi que `$_GET['booking_tab']` se queda con la de la
 * ultima carga. La pestaña VIVA solo la sabe el cliente, y por eso viaja en
 * el POST de cada formulario.
 */

$root = dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$ruta = $root . '/views/booking_panel.php';
$fuente = (string) file_get_contents($ruta);

$assert(
    str_contains($fuente, "\$bookingTab = strtolower(trim((string) (\$_POST['booking_tab'] ?? \$_GET['booking_tab'] ?? 'agenda')));"),
    'La pestaña activa la manda el POST de la accion, con la URL de respaldo.'
);

/**
 * Recorre las etiquetas `<form>` saltandose las islas PHP -un `=>` dentro de
 * un `<?php ... ?>` no cierra la etiqueta-.
 */
$formularios = static function (string $texto, int $desde): array {
    $encontrados = [];
    $i = $desde;
    while (($j = strpos($texto, '<form ', $i)) !== false) {
        $k = $j;
        $fin = null;
        while ($k < strlen($texto)) {
            if (substr($texto, $k, 5) === '<?php' || substr($texto, $k, 3) === '<?=') {
                $cierre = strpos($texto, '?>', $k);
                if ($cierre === false) {
                    break;
                }
                $k = $cierre + 2;
                continue;
            }
            if ($texto[$k] === '>') {
                $fin = $k;
                break;
            }
            $k++;
        }
        if ($fin === null) {
            break;
        }
        $encontrados[] = ['inicio' => $j, 'etiqueta' => substr($texto, $j, $fin - $j + 1), 'fin' => $fin];
        $i = $fin + 1;
    }

    return $encontrados;
};

$arbolAlpine = strpos($fuente, 'x-data="{');
$assert($arbolAlpine !== false, 'El panel conserva su arbol Alpine con las pestañas.');

$sinPestana = [];
$total = 0;
foreach ($formularios($fuente, (int) $arbolAlpine) as $form) {
    if (!str_contains($form['etiqueta'], 'hx-post=')) {
        continue;
    }
    $total++;
    $cuerpo = substr($fuente, $form['fin'], 400);
    if (!str_contains($cuerpo, '<input type="hidden" name="booking_tab" :value="tab">')) {
        $linea = substr_count(substr($fuente, 0, $form['inicio']), "\n") + 1;
        $sinPestana[] = 'linea ' . $linea;
    }
}

$assert($total >= 16, "Se inspeccionan todos los formularios de accion del panel ({$total}).");
$assert($sinPestana === [], 'Cada formulario de accion viaja con su pestaña (' . implode(', ', $sinPestana) . ').');

/* -------------------------------------------------------------------------
 * Nada de recargas duras
 * -------------------------------------------------------------------------
 * `router.php` devuelve el FRAGMENTO de la vista, sin shell. Un enlace o un
 * formulario que navegue el navegador hasta ahi no solo pierde el SPA:
 * aterriza en una pagina sin barra lateral ni cabecera. El panel tenia dos:
 * el boton «Abrir calendario» y el formulario del diario.
 */
// Las islas PHP cierran con la marca de fin de bloque, que corta una
// busqueda ingenua de la etiqueta: se sustituyen por un hueco antes de
// mirar los atributos. (Ojo: escribir esa marca en un comentario de una
// sola linea CIERRA el bloque PHP de verdad; por eso aqui va descrita.)
$sinIslas = (string) preg_replace('/<\?(?:php|=).*?\?>/s', 'ISLA', $fuente);
preg_match_all('/<a\b[^>]*>/s', $sinIslas, $enlaces);
$enlacesDuros = [];
foreach ($enlaces[0] as $enlace) {
    if (!preg_match('/href="router\.php\?view=/', $enlace)) {
        continue;
    }
    if (str_contains($enlace, 'hx-get=') || str_contains($enlace, 'action=download') || str_contains($enlace, 'export')) {
        continue;
    }
    $enlacesDuros[] = trim(substr($enlace, 0, 60));
}
$assert($enlacesDuros === [], 'Ningun enlace navega al fragmento pelado de router.php (' . implode(' | ', $enlacesDuros) . ').');

preg_match_all('/<form\b[^>]*>/s', $sinIslas, $todosLosForms);
$formulariosDuros = [];
foreach ($todosLosForms[0] as $form) {
    if (str_contains($form, 'hx-get=') || str_contains($form, 'hx-post=')) {
        continue;
    }
    $formulariosDuros[] = trim(substr($form, 0, 60));
}
$assert($formulariosDuros === [], 'Ningun formulario del panel se envia fuera de HTMX (' . implode(' | ', $formulariosDuros) . ').');
$assert(
    !preg_match('/<form[^>]*action="router\.php"/s', $sinIslas),
    'El respaldo sin JavaScript apunta a `admin.php`, que trae el shell, no al fragmento.'
);

/* -------------------------------------------------------------------------
 * Las acciones siguen apuntando a donde apuntaban
 * ---------------------------------------------------------------------- */

foreach ([
    'save_service',
    'delete_service',
    'save_schedule',
    'create_block',
    'delete_block',
    'save_group',
    'delete_group',
    'save_resource',
    'delete_resource',
    'assign_resource',
    'update_appointment',
    'delete_appointment',
    'move_appointment',
    'save_profile',
] as $accion) {
    $assert(str_contains($fuente, "'action' => '{$accion}'") || str_contains($fuente, "action={$accion}"), "La accion `{$accion}` sigue declarada en el panel.");
}

echo $failures === 0
    ? PHP_EOL . 'OK: actuar en Agenda deja al usuario donde estaba.' . PHP_EOL
    : PHP_EOL . "FALLOS: {$failures}" . PHP_EOL;

exit($failures === 0 ? 0 : 1);
