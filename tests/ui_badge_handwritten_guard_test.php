<?php

declare(strict_types=1);

/**
 * GUARDA: prohibido escribir una insignia a mano en las superficies migradas.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ EXISTE
 * ---------------------------------------------------------------------------
 * `ui_badge_classes()` llevaba tiempo en `helpers.php` y sólo 78 de las 321
 * insignias del core pasaban por ella. Alguien escribió la primitiva y el resto
 * del CRM siguió escribiendo píldoras a mano, hasta acumular cuatro dialectos
 * que no se parecían entre sí. Sin una guarda, en tres meses vuelve a haber
 * cinco.
 *
 * Modelo: `tests/fontawesome_retirement_contract_test.php`, que hace lo mismo
 * para FontAwesome y ya demostró que el punto ciego de una guarda es lo que
 * acaba entrando por la puerta de atrás.
 *
 * ---------------------------------------------------------------------------
 * QUÉ CUENTA COMO "INSIGNIA ESCRITA A MANO"
 * ---------------------------------------------------------------------------
 * Dos formas, porque el marcado del CRM usa las dos:
 *
 *   A) PALETA: una cadena PHP/JS compuesta SÓLO por utilidades de color de
 *      Tailwind, con un par de tono real (`bg-<matiz>-<n>[/a]` junto a
 *      `text-<mismo matiz>-<n>`). Es la forma de los mapas de estado:
 *      `'bg-blue-500/10 text-blue-700'`. El `class=""` que la consume vive en
 *      otra línea, así que un patrón que sólo mire atributos NO la ve.
 *
 *   B) CHIP: un atributo `class=""` con forma de píldora —radio, tipografía
 *      micro (`label-mono` o `text-[8..11px]`), relleno horizontal— y el mismo
 *      par de tono escrito literal.
 *
 * Ese par de tono es la firma que comparten los cuatro dialectos: da igual si
 * la opacidad era `/10`, `/15` o `/25`, si el radio era `xs`, `md` o `full` y
 * si el texto iba a 8 o a 10 píxeles. Por eso el patrón se apoya en él y no en
 * la geometría, que era justo lo que cambiaba de un dialecto a otro.
 *
 * Comprobado contra el estado anterior al lote: este mismo detector encontraba
 * 243 sitios en 30 ficheros del core (`views/`, `src/`, `mounts/`), que son los
 * que el lote migró.
 *
 * ---------------------------------------------------------------------------
 * FUERA DE ÁMBITO — NO ES UN OLVIDO
 * ---------------------------------------------------------------------------
 * `modules/` NO se vigila. Las verticales externas tienen su propio ciclo y su
 * propia documentación (`modules/<slug>/`), y meterlas aquí convertiría este
 * lote en un refactor de treinta módulos. Cuando se migren, se añaden a
 * `$scanRoots` y esta guarda las cubre sin tocar nada más.
 *
 * El CUARTO dialecto —etiquetas con hexadecimal crudo de BASE DE DATOS pintado
 * con `style="background-color: …"`— SÍ se vigila (Forma C, más abajo), pero
 * sólo en las superficies que leen `prospect_labels`/`task_labels`
 * (`views/prospectos.php`, `views/prospectos_etiquetas.php`,
 * `views/tareas.php`): son las que verificó `rg` y las que migró este lote a
 * `ui_label_dot_classes()`/`ui_label_dot_style()` (helpers.php). El mismo
 * antipatrón existe hoy en etiquetas de cliente y de ticket
 * (`views/partials/clientes/{detalle,lista}.php`, `views/tickets_view.php`,
 * sobre `client_tags`/`ticket_tags`) y en categorías de notas
 * (`views/notas.php`, sobre `note_categories`); son datos de usuario igual de
 * legítimos para conservar como identidad, pero NINGUNA de esas tres tablas
 * estaba en el alcance de este lote (`prospect_labels`/`task_labels`, dado por
 * el usuario) y `rg` no las hizo aparecer al buscar esas dos tablas, así que
 * quedan fuera a propósito, no por descuido. Ampliar la Forma C a esas
 * superficies es un lote aparte.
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

/* -------------------------------------------------------------------------
 * Ámbito vigilado.
 * ---------------------------------------------------------------------- */

$scanRoots = ['views', 'src', 'mounts'];
$scanFiles = ['router.php'];
$scanExtensions = ['php', 'js'];

/**
 * EXCEPCIONES DECLARADAS.
 *
 * Cada entrada es ruta => [fragmento literal => motivo]. El fragmento se compara
 * por igualdad exacta con la cadena que el detector encuentra, de modo que la
 * excepción no se puede ensanchar sin querer al editar el fichero.
 *
 * Prefiero cinco excepciones declaradas que cinco insignias mintiendo.
 */
$declaredExceptions = [
    'views/prospectos.php' => [
        'bg-amber-400 text-amber-950' =>
            'cabecera de columna del kanban: pinta la columna entera, no una insignia de estado',
        'bg-amber-950/10 text-amber-950' =>
            'contador dentro de esa cabecera de columna; hereda su color, no el del estado',
    ],
    'views/tareas.php' => [
        'bg-amber-400 text-amber-950' =>
            'cabecera de columna del kanban (estados por defecto y pasos configurables)',
        'bg-amber-950/10 text-amber-950' =>
            'contador dentro de esa cabecera de columna',
    ],
    // `views/clientes.php` YA NO declara ninguna: el estado activo de los cinco
    // botones de filtro insight se pintaba a mano (`bg-amber-500/25`,
    // `text-amber-900`, `bg-red-600`) y ahora lo componen dos primitivas -- el
    // tono sale de `ui_badge_state_tone('cliente_insight', ...)` y la selección
    // de `ui_selectable_classes('toggle')`.
];

/* -------------------------------------------------------------------------
 * Detector.
 * ---------------------------------------------------------------------- */

/*
 * EL CRITERIO NO VIVE AQUI. Lo que las cuatro guardas de esta serie tenian
 * copiado cuatro veces -el recorrido, la lectura del marcado con sus cuatro
 * cegueras, y cada clasificador- vive ahora una sola vez en
 * `tests/lib/ui_handwritten_criteria.php`, y lo consumen tambien las otras
 * tres guardas y `scripts/audit_module_ui_primitives.php`, el informe por
 * modulo. En este fichero queda lo que SOLO es de esta guarda: su ambito, sus
 * excepciones declaradas, su trinquete y sus afirmaciones.
 */

$hues = ui_guard_hues();

/** Utilidades que pueden aparecer en una cadena que es SÓLO paleta. */
$paletteToken = ui_guard_palette_token_pattern();

/** ¿La cadena lleva un par de tono real (fondo y texto del mismo matiz)? */
$hasTonePair = static fn (string $value): bool => ui_guard_has_tone_pair($value);

/** Forma A: cadena entrecomillada que es SÓLO paleta de insignia. */
$isHandWrittenPalette = static fn (string $value): bool => ui_guard_is_handwritten_palette($value);

/** Forma B: atributo class con forma de píldora y color literal. */
$isHandWrittenChip = static fn (string $classValue): bool => ui_guard_is_handwritten_chip($classValue);

/* -------------------------------------------------------------------------
 * Recorrido.
 * ---------------------------------------------------------------------- */

/* Descartes propios de esta guarda: solo `node_modules`, a diferencia de la
 * del campo. Se conserva tal cual para no mover su censo. */
$collect = static fn (string $absoluteRoot): array
    => ui_guard_collect($absoluteRoot, $scanExtensions, ['/node_modules/']);

$files = [];
foreach ($scanRoots as $root) {
    $files = array_merge($files, $collect($baseDir . '/' . $root));
}
foreach ($scanFiles as $file) {
    if (is_file($baseDir . '/' . $file)) {
        $files[] = str_replace('\\', '/', $baseDir . '/' . $file);
    }
}

$assert($files !== [], 'El escaneo encuentra ficheros en el ámbito vigilado (' . count($files) . ').');

/**
 * SOMBRA DEL FUENTE: neutraliza `< > " '` DENTRO de las islas PHP conservando
 * la longitud, de modo que los desplazamientos siguen valiendo y el texto se
 * lee del original. Tomada tal cual de
 * `tests/ui_selected_handwritten_guard_test.php`, donde nacio de cuatro
 * infractores reales de `views/modulos.php`: un `<?php if (...): ?>` ENTRE los
 * atributos cerraba la etiqueta antes de llegar al `class`.
 */
$shadowOf = static fn (string $source): string => ui_guard_shadow_of($source);

$tagPattern = ui_guard_tag_pattern();

/**
 * Dos mapas de rangos por fichero:
 *   - `span`: el VALOR del atributo `class` de cada `<span>`.
 *   - `tag`:  el bloque de atributos de CUALQUIER etiqueta.
 *
 * Sirven para que la Forma A distinga una paleta que vive en el `class` de una
 * insignia de otra que vive en el `class` de un BANNER. Sin esto, arreglar la
 * paridad de comillas hacia aflorar 23 avisos de flash (`<div>` de
 * `$flash['ok'] ? verde : rojo`) que no son insignias: es el mismo criterio que
 * ya obligo a atar la Forma B al `<span>`.
 */
$rangesOf = static fn (string $source): array => ui_guard_badge_ranges_of($source);

$within = static fn (int $position, array $ranges): bool => ui_guard_within($position, $ranges);

$offenders = [];
$exceptionsSeen = [];

foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    if ($contents === '') {
        continue;
    }
    $allowed = $declaredExceptions[$relative] ?? [];
    $ranges = $rangesOf($contents);

    foreach (explode("\n", $contents) as $index => $line) {
        $lineNumber = $index + 1;
        $lineOffset = $index === 0 ? 0 : strlen(implode("\n", array_slice(explode("\n", $contents), 0, $index))) + 1;

        // A) paletas sueltas.
        //
        // DOS BARRIDOS, UNO POR TIPO DE COMILLA. El extractor anterior era
        // `#['\"]([^'\"\n]*)['\"]#`: emparejaba comillas de izquierda a
        // derecha SIN distinguir `'` de `\"`. En una linea como la 680 de
        // `views/configuracion_agentes.php` -donde el `\"` que abre `class=` y
        // el `'` que abre `$profile['is_active']` caen en la misma pareja- la
        // paridad quedaba desplazada un puesto y, a partir de ahi, los
        // CONTENIDOS pasaban a ser delimitadores y los SEPARADORES pasaban a
        // ser capturas. Las dos paletas de esa insignia no se capturaban nunca:
        // no las rechazaba el clasificador, es que no se las llegaban a dar.
        //
        // Cada barrido es correcto dentro de su propio tipo de comilla, asi que
        // una comilla del otro tipo dentro de una cadena ya no descoloca nada.
        $quoted = ui_guard_quoted_strings($line);
        if ($quoted !== []) {
            foreach ($quoted as $candidate) {
                $value = trim($candidate);
                if (!$isHandWrittenPalette($value)) {
                    continue;
                }
                // Una paleta dentro del `class` de una etiqueta SOLO cuenta si
                // esa etiqueta es un `<span>`. En cualquier otra (el `<div>` de
                // un aviso de flash, un `<button>`, un `<a>`) la misma cadena
                // pinta una superficie que no es una insignia. Fuera de toda
                // etiqueta -un mapa de estados en PHP o JS- sigue contando, que
                // es el caso para el que nacio la Forma A.
                $valuePosition = strpos($line, $candidate);
                if ($valuePosition !== false) {
                    $absolutePosition = $lineOffset + $valuePosition;
                    if ($within($absolutePosition, $ranges['tag']) && !$within($absolutePosition, $ranges['span'])) {
                        continue;
                    }
                }
                if (isset($allowed[$value])) {
                    $exceptionsSeen[$relative][$value] = true;
                    continue;
                }
                $offenders[] = $relative . ':' . $lineNumber . ' [paleta] ' . $value;
            }
        }

        // B) atributos class con forma de píldora, EN UN <span>.
        //
        // Restringido a `<span>` a propósito (lote `views/modulos.php`,
        // UIX-71x): el radio y el `py` se ampliaron para ver insignias reales
        // con `rounded-xl`/`rounded-2xl`/`py-2` (ver `$isHandWrittenChip`),
        // pero esa misma combinación también la usan un `<button>` de acción
        // oculto (`views/calendario_fullcalendar.php`) y un `<div>` de
        // aviso/alerta (`views/configuracion_papelera.php`) que no son
        // insignias. La definición del lote es explícita: el patrón vive
        // "dentro de un <span>", así que atar el escaneo al tag es lo que
        // separa la insignia real del botón o el banner con la misma forma.
        if (preg_match_all('#<span\b[^>]*?\bclass="([^"]*)"#', $line, $classMatches) === 1 || $classMatches[1] !== []) {
            foreach ($classMatches[1] as $classValue) {
                if (!$isHandWrittenChip($classValue)) {
                    continue;
                }
                $normalized = trim($classValue);
                if (isset($allowed[$normalized])) {
                    $exceptionsSeen[$relative][$normalized] = true;
                    continue;
                }
                $offenders[] = $relative . ':' . $lineNumber . ' [chip] ' . $normalized;
            }
        }
    }
}

$assert(
    $offenders === [],
    'Ninguna superficie migrada escribe una insignia a mano.'
        . ($offenders === []
            ? ''
            : ' Encontradas ' . count($offenders) . ': ' . implode(' | ', array_slice($offenders, 0, 20))
                . (count($offenders) > 20 ? ' …' : '')),
);

/* -------------------------------------------------------------------------
 * FORMA D: LA PILDORA GRIS.
 *
 * ---------------------------------------------------------------------------
 * POR QUE HIZO FALTA
 * ---------------------------------------------------------------------------
 * Las Formas A y B se apoyan, las dos, en un PAR DE TONO DE TAILWIND
 * (`bg-<matiz>-<n>` junto a `text-<mismo matiz>-<n>`). El encabezado de este
 * fichero lo dice: «ese par de tono es la firma que comparten los cuatro
 * dialectos».
 *
 * Pero el arbol dejo de escribir insignias con matices de Tailwind. Las escribe
 * con TOKENS DEL TEMA -`bg-neutral text-secondary`, `border-secondary/10
 * bg-white`, `bg-surface text-primary`-, que no contienen ni un matiz. Las dos
 * formas anteriores las rechazan POR CONSTRUCCION, no por un fallo.
 *
 * Y eso es consecuencia directa de la regla de esta misma serie: «gris por
 * defecto; color solo donde informa». Las insignias BIEN escritas eran
 * precisamente las que la guarda no podia ver. Medido contra HEAD: 124 en 48
 * ficheros, frente a las 8 que las Formas A y B alcanzaban.
 *
 * ---------------------------------------------------------------------------
 * LA FIRMA: FORMA, NO COLOR. Y TRES DISCRIMINANTES.
 * ---------------------------------------------------------------------------
 * Una insignia es un `<span>` con GEOMETRIA DE PILDORA: radio, relleno
 * horizontal, relleno vertical (o altura fija) y micro-tipografia. Aflojar
 * hasta ahi y parar seria un desastre: al medirlo sin discriminantes salian 19
 * controles (`<button>`, `<a>`, un `<input>`) y 5 tooltips con exactamente esa
 * misma geometria. Por eso, ademas:
 *
 *   1. NO ES UN CONTROL. Fuera `role="button|tab|option|switch|menuitem"`,
 *      `@click`, `x-on:`, `hx-get|post|put|delete|patch`, `tabindex`,
 *      `onclick`. Un control seleccionable tiene su propia primitiva desde
 *      `d29d582`; pintarlo de insignia borraria su estado.
 *      Ejemplo real: los dos botones permitido/denegado de
 *      `views/partials/grupo_permiso_editor.php`.
 *   2. NO ES UN TOOLTIP NI UN POPOVER. Fuera `absolute`, `fixed`,
 *      `pointer-events-none`, `group-hover:block`, `group-focus-within:block`,
 *      `peer-hover:`, `invisible`, y los atributos `data-tooltip`, `popover`,
 *      `x-tooltip`, `title=`.
 *      Ejemplo real: `views/notas.php:1819` y `views/calendario_fullcalendar.php:193`,
 *      globos de ayuda con radio, relleno y texto de 10px.
 *   3. NO ES UN CONTENEDOR DE BLOQUE. Fuera `w-full`, `block`, `grid`,
 *      `flex-col`, `space-y-`, `divide-y`, `overflow-auto`, `overflow-y`,
 *      `max-h-`, `min-h-`. Una insignia envuelve una etiqueta corta, no
 *      maqueta.
 *
 * Las etiquetas se leen sobre la SOMBRA de islas PHP, asi que un
 * `<?php if (...): ?>` entre los atributos ya no cierra la etiqueta antes de
 * tiempo.
 *
 * ---------------------------------------------------------------------------
 * QUE SIGUE SIN PODER VER ESTE DETECTOR
 * ---------------------------------------------------------------------------
 * 1. Una insignia cuyo COLOR se compone desde una variable PHP dentro del
 *    `class` (`<?php echo s($statusColor); ?>`). El detector lee texto; no
 *    puede resolver que clase acaba imprimiendo la variable.
 * 2. Una insignia cuya piel la pinta JavaScript en runtime (`data-sla-badge`).
 * 3. Una etiqueta cuyo NOMBRE se compone desde PHP (`<<?php echo $tag; ?> ...`).
 * 4. `modules/`, fuera de ambito igual que en las demas guardas.
 *
 * Los cuatro huecos se cubren con la prueba de COMPORTAMIENTO,
 * `tests/ui_badge_render_test.js`, que renderiza el contenedor real y afirma
 * sobre TODOS sus hijos, no con mas expresiones regulares.
 *
 * ---------------------------------------------------------------------------
 * TRINQUETE, NO EXCEPCION MUDA
 * ---------------------------------------------------------------------------
 * Lo que hoy no encaja se registra con su fichero, su cadena exacta, cuantas
 * veces aparece y su motivo. La guarda pasa mientras el conjunto NO CREZCA y
 * falla en cuanto aparece uno nuevo o se repite uno mas de las veces
 * declaradas. Asi la lista se vacia en lotes posteriores sin esconder deuda, y
 * nadie puede colar una insignia nueva a mano aprovechando el hueco.
 * ---------------------------------------------------------------------- */

$declaredShapeRatchet = [
    'mounts/booking_client_panel.php' => [
        'profile-collection-badge shrink-0 self-start rounded-md border px-2 py-0.5 label-mono text-[9px] uppercase font-bold md:self-center' => ['veces' => 1, 'motivo' => 'COLOR DE IDENTIDAD del usuario: .profile-collection-badge toma su color de --profile-collection-color, elegido a mano. Territorio de ui_label_dot_classes(), no de la escala semantica. Migrarlo borraria la eleccion del usuario.'],
    ],
    'mounts/booking_dashboard.php' => [
        'inline-flex px-1.5 py-0.5 rounded border label-mono text-[8px] <?php echo s($statusColor); ?> uppercase' => ['veces' => 1, 'motivo' => 'COLOR COMPUESTO DESDE UNA VARIABLE dentro del class. El detector lee TEXTO: no puede resolver que clase acaba imprimiendo la variable. Hueco declarado, cubierto por la prueba de comportamiento.'],
    ],
    'views/configuracion_seguridad.php' => [
        'inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-semibold' => ['veces' => 2, 'motivo' => 'COMPONENTE DEL DESIGN SYSTEM: la piel la resuelve data-ds-accent en runtime, no la cadena de clases. Es OTRO origen unico, no una insignia a mano.'],
    ],
    'views/formularios/submissions.php' => [
        'inline-flex rounded-xs border px-2 py-1 label-mono text-[9px]' => ['veces' => 1, 'motivo' => 'PINTADA DESDE JAVASCRIPT: data-sla-badge, el color lo pone el cliente segun el SLA. Un detector de texto no puede saber que color acaba teniendo.'],
    ],
    'views/notas.php' => [
        'px-2 py-0.5 rounded-md border <?php echo s($chipSurfaceClass); ?> label-mono text-[9px]' => ['veces' => 1, 'motivo' => 'COLOR COMPUESTO DESDE UNA VARIABLE dentro del class. El detector lee TEXTO: no puede resolver que clase acaba imprimiendo la variable. Hueco declarado, cubierto por la prueba de comportamiento.'],
    ],
    'views/partials/profile_activity_hub.php' => [
        'profile-collection-badge rounded-md border px-2 py-0.5 label-mono text-[9px] uppercase' => ['veces' => 1, 'motivo' => 'COLOR DE IDENTIDAD del usuario: .profile-collection-badge toma su color de --profile-collection-color, elegido a mano. Territorio de ui_label_dot_classes(), no de la escala semantica. Migrarlo borraria la eleccion del usuario.'],
    ],
    'views/prospectos.php' => [
        'inline-flex px-2 py-0.5 rounded-xs label-mono text-[10px] <?php echo s($palette[\'count\']); ?>' => ['veces' => 1, 'motivo' => 'COLOR COMPUESTO DESDE UNA VARIABLE dentro del class. El detector lee TEXTO: no puede resolver que clase acaba imprimiendo la variable. Hueco declarado, cubierto por la prueba de comportamiento.'],
        'profile-collection-badge shrink-0 rounded-md border px-2 py-0.5 label-mono text-[9px]' => ['veces' => 1, 'motivo' => 'COLOR DE IDENTIDAD del usuario: .profile-collection-badge toma su color de --profile-collection-color, elegido a mano. Territorio de ui_label_dot_classes(), no de la escala semantica. Migrarlo borraria la eleccion del usuario.'],
        'profile-collection-badge shrink-0 self-start rounded-md border px-2 py-0.5 label-mono text-[9px] md:self-center' => ['veces' => 1, 'motivo' => 'COLOR DE IDENTIDAD del usuario: .profile-collection-badge toma su color de --profile-collection-color, elegido a mano. Territorio de ui_label_dot_classes(), no de la escala semantica. Migrarlo borraria la eleccion del usuario.'],
    ],
    'views/tareas.php' => [
        'inline-flex px-2 py-0.5 rounded-xs label-mono text-[10px] <?php echo s($meta[\'count\'] ?? \'bg-white/20\'); ?>' => ['veces' => 1, 'motivo' => 'COLOR COMPUESTO DESDE UNA VARIABLE dentro del class. El detector lee TEXTO: no puede resolver que clase acaba imprimiendo la variable. Hueco declarado, cubierto por la prueba de comportamiento.'],
    ],
];

$shapeGeometry = static fn (string $classValue): bool => ui_guard_badge_shape_geometry($classValue);

$isControl = static fn (string $attributes): bool => ui_guard_badge_is_control($attributes);

$assert(
    $isControl('class="<?= htmlspecialchars(ui_selectable_classes(\'chip\'), ENT_QUOTES) ?>" :data-selected="selected"'),
    'Un chip con ui-selectable/data-selected es una elección interactiva, no una insignia escrita a mano.'
);

$isOverlay = static fn (string $classValue, string $attributes): bool
    => ui_guard_badge_is_overlay($classValue, $attributes);

$isBlockContainer = static fn (string $classValue): bool => ui_guard_badge_is_block_container($classValue);

$shapeOffenders = [];
$ratchetSeen = [];

foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    if ($contents === '') {
        continue;
    }
    $shadow = $shadowOf($contents);
    if (preg_match_all($tagPattern, $shadow, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
        continue;
    }
    foreach ($matches as $set) {
        if (strtolower($set[1][0]) !== 'span') {
            continue;
        }
        $attributes = substr($contents, $set[2][1], strlen($set[2][0]));
        $line = substr_count(substr($contents, 0, $set[0][1]), "\n") + 1;
        if (preg_match('#\bclass=(?:"([^"]*)"|\'([^\']*)\')#s', $attributes, $classMatch) !== 1) {
            continue;
        }
        $classValue = ($classMatch[1] ?? '') !== '' ? $classMatch[1] : ($classMatch[2] ?? '');

        // Ya delega el color en la primitiva: nada que vigilar.
        if (str_contains($classValue, 'ui_badge_') || str_contains($classValue, 'ui_label_dot_')) {
            continue;
        }
        if (!$shapeGeometry($classValue)) {
            continue;
        }
        if ($isControl($attributes) || $isOverlay($classValue, $attributes) || $isBlockContainer($classValue)) {
            continue;
        }

        $normalized = trim((string) preg_replace('/\s+/', ' ', $classValue));
        if (isset($declaredShapeRatchet[$relative][$normalized])) {
            $ratchetSeen[$relative][$normalized] = ($ratchetSeen[$relative][$normalized] ?? 0) + 1;
            continue;
        }
        $shapeOffenders[] = $relative . ':' . $line . ' ' . $normalized;
    }
}

$assert(
    $shapeOffenders === [],
    'Ninguna superficie migrada escribe una pildora gris a mano (Forma D).'
        . ($shapeOffenders === []
            ? ''
            : ' Encontradas ' . count($shapeOffenders) . ': ' . implode(' | ', array_slice($shapeOffenders, 0, 20))
                . (count($shapeOffenders) > 20 ? ' ...' : '')),
);

/* El trinquete no crece y no miente: cada entrada declarada sigue existiendo
 * y aparece EXACTAMENTE las veces declaradas. */
foreach ($declaredShapeRatchet as $path => $entries) {
    foreach ($entries as $fragment => $meta) {
        $seen = $ratchetSeen[$path][$fragment] ?? 0;
        $assert(
            $seen === $meta['veces'],
            'El trinquete sigue cuadrando en ' . $path . ' (' . $meta['veces'] . ' esperadas, ' . $seen . ' encontradas): '
                . substr($meta['motivo'], 0, 80)
        );
    }
}

/* -------------------------------------------------------------------------
 * 2.5. Forma C: hexadecimal crudo de `prospect_labels`/`task_labels` en un
 *      atributo `style`.
 *
 * El cuarto dialecto: `style="background-color: <?php echo s($color); ?>…"`
 * pintando directamente el hexadecimal que guarda la fila. Se detecta por la
 * FORMA del atributo —`style="background-color:` seguido de una etiqueta PHP
 * que hace `echo`— y sólo en las tres superficies que leen esas dos tablas
 * (ver comentario superior). Ese texto ya no debería aparecer: el color de
 * identidad vive en `--ui-label-dot-color` (`ui_label_dot_style()`), nunca en
 * `background-color`/`color` sueltos.
 * ---------------------------------------------------------------------- */

$labelColorSurfaces = [
    'views/prospectos.php',
    'views/prospectos_etiquetas.php',
    'views/tareas.php',
];

$rawLabelColorPattern = '#style="\s*(?:background-color|color)\s*:\s*<\?php\s+echo\b#i';

$labelColorOffenders = [];
foreach ($labelColorSurfaces as $relative) {
    $absolute = $baseDir . '/' . $relative;
    if (!is_file($absolute)) {
        continue;
    }
    $contents = (string) file_get_contents($absolute);
    foreach (explode("\n", $contents) as $index => $line) {
        if (preg_match($rawLabelColorPattern, $line) !== 1) {
            continue;
        }
        $labelColorOffenders[] = $relative . ':' . ($index + 1) . ' ' . trim($line);
    }
}

$assert(
    $labelColorSurfaces !== [],
    'Hay superficies declaradas para vigilar el hexadecimal crudo de etiquetas de prospecto/tarea.'
);
$assert(
    $labelColorOffenders === [],
    'Ninguna vista de prospect_labels/task_labels escribe el color de una etiqueta en un atributo `style`.'
        . ($labelColorOffenders === [] ? '' : ' Encontradas: ' . implode(' | ', $labelColorOffenders)),
);

/* -------------------------------------------------------------------------
 * 3. La primitiva es PHP: dentro de un <script> tiene que resolverla PHP.
 *
 * Este defecto llego a produccion en este mismo lote y es de otra clase que el
 * de arriba: una insignia escrita a mano se ve mal, pero una llamada a
 * `ui_badge_classes(...)` que se cuela SIN etiqueta PHP dentro de un bloque
 * `<script>` viaja literal al navegador, que la evalua como JavaScript y lanza
 * `ReferenceError: ui_badge_classes is not defined`. Eso no estropea una
 * insignia: revienta el arranque de la vista entera.
 *
 * Es el mismo patron que ya mordio con FontAwesome (familia literal y nombre
 * puesto por PHP detras): dos contextos de plantilla mezclados.
 *
 * Se vigilan las dos formas de mezclarlos:
 *
 *   A) La llamada aparece en el HTML crudo de un `<script>`, es decir PHP nunca
 *      la ejecuta.
 *   B) La llamada SI va en su etiqueta PHP, pero se emite entre COMILLAS
 *      SIMPLES y la variante puede devolver un apostrofo. La variante de punto
 *      lleva `before:content-['']`, asi que cierra la cadena de JavaScript a
 *      media clase y rompe el script igual de fuerte.
 * ---------------------------------------------------------------------- */

/** Tramos [inicio, fin] del fuente que son HTML crudo dentro de un <script>. */
$rawScriptRanges = static fn (string $source): array => ui_guard_raw_script_ranges($source);

$lineOf = static fn (string $source, int $position): int => ui_guard_line_of($source, $position);

$unresolvedInScript = [];
$quoteBreaking = [];

foreach ($files as $absolute) {
    if (!str_ends_with($absolute, '.php')) {
        continue;
    }
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $source = (string) file_get_contents($absolute);
    if ($source === '') {
        continue;
    }

    // A) llamada en HTML crudo dentro de <script>: PHP no la ejecuta nunca.
    foreach ($rawScriptRanges($source) as [$from, $to]) {
        $chunk = substr($source, $from, $to - $from);
        if (preg_match_all('/\bui_badge_[a-z_]*\s*\(/', $chunk, $matches, PREG_OFFSET_CAPTURE) === 0) {
            continue;
        }
        foreach ($matches[0] as $match) {
            $unresolvedInScript[] = $relative . ':' . $lineOf($source, $from + $match[1]) . ' ' . trim($match[0]) . ')';
        }
    }

    // B) la variante de punto emitida entre comillas simples.
    $emitted = '/\'\s*<\?(?:php\s+echo|=)\s+([^?]*?\bui_badge_[a-z_]*\s*\([^?]*?)\?>\s*\'/s';
    if (preg_match_all($emitted, $source, $matches, PREG_OFFSET_CAPTURE) > 0) {
        foreach ($matches[1] as $index => $match) {
            $call = $match[0];
            $isDot = str_contains($call, "'dot'") || str_contains($call, '"dot"');
            // Una variante puesta por variable tampoco se puede descartar.
            $isDynamic = preg_match('/ui_badge_(?:state_)?classes\s*\(\s*[^,)]+,\s*\$/', $call) === 1;
            if (!$isDot && !$isDynamic) {
                continue;
            }
            $quoteBreaking[] = $relative . ':' . $lineOf($source, (int) $matches[0][$index][1]) . ' ' . trim($call);
        }
    }
}

$assert(
    $unresolvedInScript === [],
    'Ninguna llamada a la primitiva viaja sin resolver dentro de un <script>.'
        . ($unresolvedInScript === [] ? '' : ' Encontradas: ' . implode(' | ', $unresolvedInScript)),
);

$assert(
    $quoteBreaking === [],
    'Ninguna insignia de punto se emite entre comillas simples: su before:content-[\'\'] cerraria la cadena de JavaScript.'
        . ($quoteBreaking === [] ? '' : ' Encontradas: ' . implode(' | ', $quoteBreaking)),
);

/* -------------------------------------------------------------------------
 * Las excepciones declaradas siguen siendo reales.
 *
 * Si alguien migra una y no la borra de aquí, la lista se queda mintiendo; si
 * alguien borra la línea, la excepción sobra. En los dos casos, que se note.
 * ---------------------------------------------------------------------- */

foreach ($declaredExceptions as $path => $entries) {
    foreach ($entries as $fragment => $reason) {
        $assert(
            isset($exceptionsSeen[$path][$fragment]),
            'La excepción declarada sigue presente (' . $reason . '): ' . $path . ' :: ' . $fragment
        );
    }
}

/* -------------------------------------------------------------------------
 * La primitiva sigue siendo el único sitio donde se decide el color.
 * ---------------------------------------------------------------------- */

$helpers = (string) file_get_contents($baseDir . '/helpers.php');

$assert(
    str_contains($helpers, 'function ui_badge_classes(')
        && str_contains($helpers, 'function ui_badge_tone_classes(')
        && str_contains($helpers, 'function ui_badge_state_scale(')
        && str_contains($helpers, 'function ui_badge_state_tone(')
        && str_contains($helpers, 'function ui_badge_state_classes('),
    'helpers.php publica la primitiva completa: clases, tonos y escala de estado.'
);

$assert(
    !preg_match('#\bbg-(?:' . $hues . ')-\d{2,3}(?:/\d{1,3})?\b#', $helpers),
    'La primitiva ya no usa matices de la paleta de Tailwind: el color sale de los tokens del tema.'
);

echo PHP_EOL . ($failures === 0
    ? 'OK: una sola insignia, y se escribe desde la primitiva.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
