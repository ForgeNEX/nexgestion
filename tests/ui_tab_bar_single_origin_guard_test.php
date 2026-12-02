<?php

declare(strict_types=1);

/**
 * UN SOLO ORIGEN PARA LA PIEL DE PESTAÑA.
 *
 * QUÉ VIGILA. Que ninguna barra de pestañas del core vuelva a pintar su propio
 * seleccionado. La tesis de la serie -"si cambiamos la primitiva cambia todo"-
 * sólo es cierta mientras no exista un segundo origen, y las pestañas tenían
 * tres:
 *
 *   1. `core-pines-tabs` (assets/css/core-pines.css): pintaba el activo con
 *      `.is-active` / `[aria-selected="true"]` en paralelo a `.ui-selectable`.
 *      Cinco barras del core dependían de esa piel.
 *   2. `.clickup-context-panel__tab.is-active` (views/sidebar_clickup.php).
 *   3. `.corechat-filter-chip.is-active` (assets/css/corechat.css), que además
 *      no tenía NI UN atributo ARIA: el estado sólo existía como clase.
 *
 * QUÉ EXIGE.
 *   A) Todo elemento con `role="tab"` en `views/` consume la primitiva.
 *   B) Ninguna hoja del proyecto -ni un `<style>` de vista- pinta el
 *      seleccionado de un disparador de pestaña registrado sin acotarlo con
 *      `:not(.ui-selectable)`, que es el precedente de `:not(.ui-btn)`.
 *
 * POR QUÉ `:not(.ui-selectable)` Y NO BORRAR. `modules/` y `views/modulos.php`
 * sostienen marcado que este lote no toca. Acotar deja su piel viva EXACTAMENTE
 * igual y la apaga sola en cuanto migren.
 *
 * C) LA PISTA TAMBIÉN TIENE UN SOLO ORIGEN. `.ui-selectable-track`
 *    (assets/css/src/app.css) declara el fondo hundido sobre el que `segment`
 *    recorta lo seleccionado. Antes era un `bg-neutral` repetido a mano en
 *    veintiún contenedores; repetido no es compartido, y once de esos
 *    veintiuno estaban pintados de blanco. Ningún contenedor de una barra
 *    `segment` puede volver a escribir su fondo a mano.
 *
 * LO QUE ESTA GUARDA NO PUEDE VER, declarado. Un conmutador escrito a mano que
 * no declare `role="tab"` ni use una clase registrada es invisible para un
 * detector de texto. Es el caso de las píldoras de alcance de CoreChat: se
 * cubren por COMPORTAMIENTO en
 * `tests/ui_selectable_segment_bars_render_test.js`, que mide su piel y exige
 * su atributo de estado.
 *
 * Uso: php tests/ui_tab_bar_single_origin_guard_test.php [directorio-base]
 * El argumento permite correr la misma guarda contra un árbol distinto -por
 * ejemplo una copia de HEAD- y comprobar que VE a los infractores.
 */

$baseDir = rtrim((string) ($argv[1] ?? dirname(__DIR__)), '/');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * Clases registradas como DISPARADOR DE PESTAÑA. Son las que alguna vez
 * tuvieron piel propia; la guarda las vigila por nombre.
 * ---------------------------------------------------------------------- */
$disparadores = [
    'core-pines-tabs__trigger',
    'clickup-context-panel__tab',
    'corechat-filter-chip',
];

/* -------------------------------------------------------------------------
 * Excepciones declaradas. Una excepción vale; una omisión silenciosa no.
 * ---------------------------------------------------------------------- */
$excepcionesMarcado = [
    // `views/modulos.php` queda fuera del alcance de este lote por acuerdo de
    // trabajo (lo lleva otro agente). Sus dos disparadores siguen con la piel
    // heredada de core-pines, que sigue viva porque está acotada, no borrada.
    'views/modulos.php' => 'fuera de alcance de este lote; conserva la piel heredada acotada',
];
$excepcionesRegistro = [
    // Una sola opción: no hay barra que medir. `views/knowledge.php` imprime un
    // único enlace `segment` ("Lista") que está siempre activo, sin hermanas de
    // las que distinguirse. Registrarlo sería medir el contraste de algo que no
    // compite con nada. Queda declarado; si algún día crece a dos opciones, hay
    // que darle pista y registrarlo.
    'views/knowledge.php' => 'barra de una sola opción: no hay nada de lo que distinguirse',
];
$excepcionesCss = [
    // FullCalendar pinta sus propias vistas con `.fc-button-active`. Es CSS de
    // una librería de terceros sobre marcado que genera ella misma: no hay un
    // `class` nuestro donde poner la primitiva, y forzarlo obligaría a
    // reimplementar su barra. Se declara y se deja.
    'fc-button-active' => 'barra de vistas de FullCalendar: marcado de la librería, no del CRM',
];

/* -------------------------------------------------------------------------
 * A) Marcado: todo `role="tab"` consume la primitiva.
 * ---------------------------------------------------------------------- */
$vistas = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($baseDir . '/views', FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $vistas[] = $file->getPathname();
    }
}
sort($vistas);
$assert($vistas !== [], 'La guarda encuentra las vistas del core que debe recorrer.');

$sinPrimitiva = [];
$conPrimitiva = 0;
foreach ($vistas as $ruta) {
    $rel = ltrim(str_replace($baseDir, '', $ruta), '/');
    $source = (string) file_get_contents($ruta);
    /*
     * Un bloque `<?php ... ?>` dentro del atributo `class` lleva sus propios
     * `>`, y sin neutralizarlos la etiqueta se corta ANTES de la llamada a la
     * primitiva: la guarda daría rojo sobre marcado ya migrado. Se sustituyen
     * por un carácter que no cierra etiqueta, conservando el texto del bloque.
     */
    $source = (string) preg_replace_callback(
        '#<\?php.*?\?>#s',
        static fn (array $m): string => str_replace('>', "\x01", $m[0]),
        $source
    );
    // Cada etiqueta de apertura completa que declare role="tab".
    if (preg_match_all('#<(?:button|a|div|span|li)\b[^>]*\brole="tab"[^>]*>#s', $source, $m) < 1) {
        continue;
    }
    foreach ($m[0] as $tag) {
        if (str_contains($tag, 'ui_selectable_classes(') || str_contains($tag, 'ui-selectable')) {
            $conPrimitiva++;
            continue;
        }
        if (isset($excepcionesMarcado[$rel])) {
            continue;
        }
        $sinPrimitiva[] = $rel . ': ' . preg_replace('#\s+#', ' ', str_replace("\x01", '>', substr($tag, 0, 110)));
    }
}

$assert($conPrimitiva > 0, "Hay disparadores `role=\"tab\"` que ya consumen la primitiva (obtenido: {$conPrimitiva}).");
$assert(
    $sinPrimitiva === [],
    'NINGÚN `role="tab"` del core se pinta a mano: todos consumen `ui_selectable_classes()`.'
        . ($sinPrimitiva === [] ? '' : "\n        - " . implode("\n        - ", $sinPrimitiva))
);

/* -------------------------------------------------------------------------
 * B) CSS: la piel del seleccionado de un disparador registrado, o no existe
 *    fuera de app.css, o está acotada con `:not(.ui-selectable)`.
 * ---------------------------------------------------------------------- */
$hojas = glob($baseDir . '/assets/css/*.css') ?: [];
$fuentes = [];
foreach ($hojas as $hoja) {
    if (basename($hoja) === 'compiled.css') {
        continue; // Es la salida de app.css, no un origen.
    }
    $fuentes[ltrim(str_replace($baseDir, '', $hoja), '/')] = (string) file_get_contents($hoja);
}
// Los `<style>` de las vistas son origen igual que una hoja.
foreach ($vistas as $ruta) {
    $rel = ltrim(str_replace($baseDir, '', $ruta), '/');
    $source = (string) file_get_contents($ruta);
    if (preg_match_all('#<style\b[^>]*>(.*?)</style>#s', $source, $m) >= 1) {
        $fuentes[$rel . ' (<style>)'] = implode("\n", $m[1]);
    }
}
$assert($fuentes !== [], 'La guarda encuentra los orígenes de CSS que debe auditar.');

// Propiedades que son PIEL. La geometría puede seguir donde está.
$piel = '(?:background|background-color|color|border-color|box-shadow|font-weight)\s*:';
$accionador = '(?:\.is-active|\[aria-selected="?true|\[aria-pressed="?true|\[aria-current)';

$rivales = [];
foreach ($fuentes as $nombre => $css) {
    // Regla a regla: selector + cuerpo.
    if (preg_match_all('#([^{}]+)\{([^{}]*)\}#s', $css, $m, PREG_SET_ORDER) < 1) {
        continue;
    }
    foreach ($m as [$todo, $selector, $cuerpo]) {
        $selector = trim($selector);
        if ($selector === '' || !preg_match('#' . $accionador . '#', $selector)) {
            continue;
        }
        $tocaDisparador = false;
        foreach ($disparadores as $clase) {
            if (str_contains($selector, '.' . $clase)) {
                $tocaDisparador = true;
                break;
            }
        }
        if (!$tocaDisparador) {
            continue;
        }
        if (preg_match('#' . $piel . '#', $cuerpo) !== 1) {
            continue; // Sólo geometría: no compite con la primitiva.
        }
        // Acotada = cada rama del selector se aparta del marcado que ya
        // consume la primitiva.
        $ramas = array_filter(array_map('trim', explode(',', $selector)));
        $acotadas = 0;
        foreach ($ramas as $rama) {
            if (str_contains($rama, ':not(.ui-selectable)')) {
                $acotadas++;
            }
        }
        if ($acotadas === count($ramas)) {
            continue;
        }
        $rivales[] = $nombre . ': ' . preg_replace('#\s+#', ' ', substr($selector, 0, 140));
    }
}

$assert(
    $rivales === [],
    'NINGUNA hoja pinta el seleccionado de un disparador de pestaña sin acotarlo con `:not(.ui-selectable)`.'
        . ($rivales === [] ? '' : "\n        - " . implode("\n        - ", $rivales))
);

/* -------------------------------------------------------------------------
 * C) La piel acotada SIGUE VIVA para el marcado que no ha migrado.
 *
 * Acotar no es borrar. Si alguien "limpiara" core-pines.css, `modules/` y
 * `views/modulos.php` se quedarían sin piel de pestaña sin que nada lo dijera.
 * ---------------------------------------------------------------------- */
$corePines = (string) file_get_contents($baseDir . '/assets/css/core-pines.css');
$assert(
    substr_count($corePines, '.core-pines-tabs__trigger:not(.ui-selectable)') >= 4,
    'La piel heredada de CorePines Tabs sigue existiendo, acotada, para el marcado que aún no migró.'
);
$assert(
    str_contains($corePines, '.core-pines-tabs__list { display: flex;'),
    'La GEOMETRÍA de CorePines Tabs se queda en su hoja: acotar la piel no desmonta la caja.'
);
$assert(
    str_contains($corePines, '[data-core-pines-tabs-panel="1"][hidden] { display: none !important; }'),
    'El ocultado de paneles sigue en pie: es comportamiento, no piel.'
);

/* -------------------------------------------------------------------------
 * C) La PISTA tiene un solo origen: `.ui-selectable-track`.
 *
 * El registro de contenedores vive en la fixture de contraste, que es la que
 * los mide; aquí se comprueba que ninguno pinta su fondo a mano y que el
 * registro sigue cubriendo todas las vistas con barras `segment`.
 * ---------------------------------------------------------------------- */

$appCss = (string) file_get_contents($baseDir . '/assets/css/src/app.css');
$assert(
    preg_match('#\.ui-selectable-track\s*\{[^}]*background-color:#s', $appCss) === 1,
    'La pista tiene una clase propia (`.ui-selectable-track`) que declara el fondo hundido.'
);
$assert(
    preg_match('#\.ui-selectable-track\s*\{([^}]*)\}#s', $appCss, $trackBody) === 1
        && preg_match('#(?:padding|border-radius|display|gap|flex)\s*:#', $trackBody[1]) !== 1,
    'La pista declara SÓLO el fondo: la caja -disposición, relleno, radio- se queda en el marcado.'
);

$fixtureTracks = $baseDir . '/tests/fixtures/ui_selectable_tracks_render.php';
$registro = file_exists($fixtureTracks) ? (string) file_get_contents($fixtureTracks) : '';
$assert($registro !== '', 'Existe el registro de contenedores de barra `segment` que mide el contraste.');

// Cada contenedor registrado se localiza por una expresión regular que captura
// su `class` real. Ninguna de esas capturas puede traer un fondo a mano.
$fondosAMano = '#\b(bg-neutral|bg-white|bg-surface|bg-slate-\d+|bg-gray-\d+|admin-soft-panel|admin-shell-card)\b#';
$pistasAMano = [];
if (preg_match_all("#=> \['([^']+)', '(~.*?~u?)'\]#", $registro, $mm, PREG_SET_ORDER) >= 1) {
    foreach ($mm as [$todo, $vista, $patron]) {
        $fuente = (string) @file_get_contents($baseDir . '/' . $vista);
        if ($fuente === '' || preg_match($patron, $fuente, $capt) !== 1) {
            $pistasAMano[] = $vista . ': el registro ya no localiza su contenedor';
            continue;
        }
        if (!str_contains($capt[1], 'ui-selectable-track')) {
            $pistasAMano[] = $vista . ': su contenedor no declara `ui-selectable-track` -> ' . $capt[1];
            continue;
        }
        if (preg_match($fondosAMano, $capt[1], $m2) === 1) {
            $pistasAMano[] = $vista . ': su contenedor pinta el fondo a mano (`' . $m2[1] . '`) -> ' . $capt[1];
        }
    }
}
$assert(
    $pistasAMano === [],
    'NINGUNA barra `segment` pinta su pista a mano: todas la piden a `.ui-selectable-track`.'
        . ($pistasAMano === [] ? '' : "\n        - " . implode("\n        - ", $pistasAMano))
);

// El registro tiene que seguir cubriendo TODA vista con barras `segment`; si no,
// una barra nueva podría colarse sin que nadie mida su pista.
$conSegmento = [];
foreach ($vistas as $ruta) {
    $rel = ltrim(str_replace($baseDir, '', $ruta), '/');
    if (isset($excepcionesMarcado[$rel])) {
        continue;
    }
    // Sólo cuentan las llamadas REALES: una mención en un comentario no monta
    // ninguna barra, y hacerla fallar obligaría a registrar ficheros sin barras.
    $lineas = preg_split('#\R#', (string) file_get_contents($ruta)) ?: [];
    foreach ($lineas as $linea) {
        $limpia = ltrim($linea);
        if ($limpia === '' || str_starts_with($limpia, '*') || str_starts_with($limpia, '//') || str_starts_with($limpia, '/*')) {
            continue;
        }
        if (str_contains($linea, "ui_selectable_classes('segment')")) {
            $conSegmento[] = $rel;
            break;
        }
    }
}
$sinRegistrar = array_values(array_filter(
    $conSegmento,
    static fn (string $rel): bool => !isset($excepcionesRegistro[$rel]) && !str_contains($registro, "'" . $rel . "'")
));
$assert(
    $sinRegistrar === [],
    'TODA vista con una barra `segment` está en el registro que mide su contraste.'
        . ($sinRegistrar === [] ? '' : "\n        - " . implode("\n        - ", $sinRegistrar))
);

/* -------------------------------------------------------------------------
 * D) Excepciones declaradas: que sigan siendo lo que dicen ser.
 * ---------------------------------------------------------------------- */
foreach ($excepcionesCss as $clase => $motivo) {
    $vista = 0;
    foreach ($fuentes as $css) {
        $vista += substr_count($css, $clase);
    }
    $assert($vista > 0, "La excepción declarada `{$clase}` sigue existiendo ({$motivo}); si desaparece, se retira de la lista.");
}

echo "\n";
echo $failures === 0
    ? "OK: la piel de pestaña del core tiene un solo origen.\n"
    : "Failures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
