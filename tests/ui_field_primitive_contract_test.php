<?php

declare(strict_types=1);

/**
 * CONTRATO DE LA PRIMITIVA DEL CAMPO — `ui_field_classes()`.
 *
 * ---------------------------------------------------------------------------
 * QUE FIJA Y POR QUE
 * ---------------------------------------------------------------------------
 * Esta prueba no mide pixeles: eso lo hacen las dos pruebas de navegador de
 * este lote. Fija el CONTRATO de la cadena, que es lo que un consumidor lee y
 * lo que la siguiente IA va a copiar:
 *
 *  - la escala no se ensancha: seis variantes y dos tamanos, ni uno mas;
 *  - las clases son LITERALES: una clase compuesta por interpolacion no la
 *    extrae Tailwind y el campo se queda sin piel, sin ningun error visible;
 *  - el color sale de los tokens del tema con doble respaldo, NUNCA de un
 *    matiz de la paleta de Tailwind;
 *  - ninguna propiedad se declara dos veces en la misma cadena, porque el
 *    ganador lo decidiria el orden de emision del CSS y no el autor.
 *
 * ---------------------------------------------------------------------------
 * POR QUE SEIS VARIANTES
 * ---------------------------------------------------------------------------
 * El censo del core encuentra 219 cadenas de clase distintas para 1.111
 * campos. No son 219 intenciones: son divergencia. Lo que cambia de verdad es
 * la CAJA, y la caja la decide el tipo de control. Seis tipos, dos tamanos.
 * Si esta prueba empieza a pedir una septima variante, la escala esta mal
 * planteada y hay que decidir antes de seguir migrando.
 */

require_once dirname(__DIR__) . '/helpers.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. La escala.
 * ---------------------------------------------------------------------- */

$variantes = array_keys(ui_field_geometry());
sort($variantes);
$assert(
    $variantes === ['choice', 'color', 'file', 'select', 'text', 'textarea'],
    'La escala declara exactamente seis variantes de tipo de control (' . implode(', ', $variantes) . ').'
);
$assert(
    count($variantes) <= 7,
    'La escala no se ha ensanchado por encima de siete variantes (' . count($variantes) . ').'
);

/*
 * LA ESCALA TIENE TRES ESCALONES, Y EL TERCERO ES UNA EXCEPCION CON NOMBRE.
 * `md` y `sm` son densidad -pagina y fila-; `node` NO: reproduce la geometria
 * heredada del constructor de disparadores para que sus campos adoptaran la
 * primitiva sin mover el lienzo. Se exige que sean exactamente estos tres: un
 * cuarto escalon sin motivo medido convierte la escala en un cajon.
 */
foreach (ui_field_geometry() as $variante => $tamanos) {
    $assert(
        array_keys($tamanos) === ['md', 'sm', 'node'],
        "{$variante}: declara exactamente los tres escalones de la escala, md, sm y node."
    );
}

$assert(ui_field_variant('TeXt') === 'text', 'La variante se normaliza sin distinguir mayusculas.');
$assert(ui_field_variant('  select ') === 'select', 'La variante se normaliza recortando espacios.');
$assert(
    ui_field_variant('inexistente') === 'text',
    'Una variante desconocida cae a `text`, la caja mas neutra: un valor mal escrito no debe convertir un campo en una casilla ni en una muestra de color.'
);
$assert(ui_field_size('SM') === 'sm', 'El tamano se normaliza sin distinguir mayusculas.');
$assert(ui_field_size('gigante') === 'md', 'Un tamano desconocido cae a `md`, el del formulario.');

/* -------------------------------------------------------------------------
 * 2. Clases literales, y ninguna propiedad declarada dos veces.
 * ---------------------------------------------------------------------- */

$fuente = (string) file_get_contents(dirname(__DIR__) . '/helpers.php');
$cuerpo = substr($fuente, (int) strpos($fuente, 'function ui_field_geometry'));
$cuerpo = substr($cuerpo, 0, (int) strpos($cuerpo, 'function app_base_path'));
$assert(
    preg_match('/[\'"]\s*\.\s*\$(?!extras|box|base)/', $cuerpo) === 0,
    'Ninguna clase se compone concatenando una variable dentro de la cadena: Tailwind no la extraeria y el campo se quedaria sin piel, sin ningun error.'
);

$propiedadDe = static function (string $clase): ?string {
    foreach ([
        '#^-?p-#' => 'padding', '#^-?px-#' => 'padding-x', '#^-?py-#' => 'padding-y',
        '#^-?pl-#' => 'padding-left', '#^-?pr-#' => 'padding-right',
        '#^text-(xs|sm|base|lg|xl)$#' => 'font-size',
        '#^h-#' => 'height', '#^min-h-#' => 'min-height', '#^w-#' => 'width', '#^size-#' => 'size',
        '#^rounded#' => 'radius', '#^resize-#' => 'resize', '#^field-sizing-#' => 'field-sizing',
    ] as $pattern => $property) {
        if (preg_match($pattern, $clase) === 1) {
            return $property;
        }
    }
    return null;
};

foreach (ui_field_geometry() as $variante => $tamanos) {
    foreach (array_keys($tamanos) as $tamano) {
        $clases = ui_field_classes($variante, $tamano);
        $unidades = array_values(array_filter(explode(' ', $clases), static fn (string $u): bool => $u !== ''));

        $assert(
            count($unidades) === count(array_unique($unidades)),
            "{$variante}/{$tamano}: no repite ninguna clase."
        );

        $vistas = [];
        $repetidas = [];
        foreach ($unidades as $unidad) {
            // Sólo el estado en REPOSO: un `file:px-3` o un `focus-visible:*`
            // pinta otra cosa y no compite con la caja.
            if (str_contains($unidad, ':')) {
                continue;
            }
            $propiedad = $propiedadDe($unidad);
            if ($propiedad === null) {
                continue;
            }
            if (isset($vistas[$propiedad])) {
                $repetidas[] = $propiedad . ' (' . $vistas[$propiedad] . ' y ' . $unidad . ')';
            }
            $vistas[$propiedad] = $unidad;
        }
        $assert(
            $repetidas === [],
            "{$variante}/{$tamano}: ninguna propiedad de caja se declara dos veces; si lo hiciera, el ganador lo decidiria el orden de emision del CSS y no el autor."
                . ($repetidas === [] ? '' : ' Repetidas: ' . implode(', ', $repetidas))
        );

        $assert(
            str_contains($clases, 'ui-field'),
            "{$variante}/{$tamano}: emite el marcador `ui-field`, que es como la guarda distingue lo migrado y como `core-pines.css` aparta la piel heredada."
        );
        $assert(
            ($tamano === 'sm') === str_contains($clases, 'ui-field--sm'),
            "{$variante}/{$tamano}: el escalon denso se marca con `ui-field--sm` y solo el."
        );
    }
}

/* -------------------------------------------------------------------------
 * 3. El color sale de los tokens, con doble respaldo.
 *
 * `--ds-*` sólo se emite con Theme V2 activo. Sin el segundo escalon
 * (`--color-*`, que PHP escribe siempre) un tema legacy perderia el color.
 * ---------------------------------------------------------------------- */

$caja = ui_field_classes('text', 'md');
foreach ([
    ['fondo', 'bg-[var(--ds-component-input-background,var(--color-surface,#FFFFFF))]'],
    ['contenido', 'text-[var(--ds-component-input-content,var(--color-primary,#17191C))]'],
    ['borde', 'border-[var(--ds-component-input-border,var(--ds-semantic-border-strong,#6D7A91))]'],
    ['marcador de posicion', 'placeholder:text-[var(--ds-component-input-placeholder,var(--color-secondary,#636870))]'],
    ['radio', 'rounded-[var(--ds-component-input-radius,6px)]'],
] as [$papel, $aguja]) {
    $assert(
        str_contains($caja, $aguja),
        "text: el {$papel} sale del token component.input del tema con doble respaldo."
    );
}

$assert(
    str_contains(ui_field_classes('choice'), 'accent-[var(--ds-semantic-action-primary,var(--color-tertiary,#2F63D9))]'),
    'choice: la marca sale del token semantico de accion; `accent-color` es lo unico que colorea un control nativo sin quitarle la marca.'
);

/* Ni un matiz de la paleta de Tailwind en ninguna variante. */
$paleta = '#\b(?:bg|text|border|ring|accent|from|via|to|placeholder|file):?-?(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}\b#';
foreach (ui_field_geometry() as $variante => $tamanos) {
    foreach (array_keys($tamanos) as $tamano) {
        $clases = ui_field_classes($variante, $tamano);
        $assert(
            preg_match($paleta, $clases) !== 1,
            "{$variante}/{$tamano}: ni un matiz de la paleta de Tailwind; el color sale del tema."
        );
    }
}

/* Y esos tokens existen de verdad en el esquema de temas. */
$schema = (string) file_get_contents(dirname(__DIR__) . '/src/Themes/ThemeSchema.php');
$assert(
    str_contains($schema, "'input' => [")
        && str_contains($schema, "'borderFocus' => '{semantic.border.interactive}'")
        && str_contains($schema, "'placeholder' => '{semantic.content.secondary}'"),
    'ThemeSchema declara component.input, asi que el tema puede mandar sobre el campo.'
);
/*
 * EL PENDIENTE DECLARADO DE ESTE BLOQUE YA ESTA RESUELTO. Decia: el arreglo
 * duradero es repuntar `component.input.border` a `{semantic.border.strong}`
 * en `ThemeSchema.php`, y entonces el borde de los 1.093 campos que aquel lote
 * no migro tambien pasaria el 3:1. Hecho, en las dos mitades que hacian falta:
 *
 *   - `ThemeSchema.php` declara el escalon `strong` en la escala semantica y
 *     hace que `component.input.border` salga de el. El escalon tiene que
 *     existir en el esquema: `ThemeResolver` LANZA ante una referencia v2 que
 *     no resuelve, asi que apuntar ahi sin declararlo romperia cualquier tema
 *     que no lo trajera.
 *   - `themes/nexo-foundation.json` repite la clave y por tanto MANDA sobre el
 *     esquema (`ThemeResolver::merge` deja ganar al tema). Cambiar solo el
 *     esquema no habria movido nada en esta instalacion.
 *
 * El literal de respaldo de la primitiva sigue siendo necesario y se sigue
 * comprobando: fuera del tema compilado no hay variable que resolver.
 */
/*
 * SE LEE EL TOKEN, NO LOS BYTES. Esta comprobacion se escribio como
 * `str_contains($temaPublicado, '"border":"{semantic.border.strong}"')`, y el
 * dia que el tema se reindento -misma referencia, un espacio detras de los dos
 * puntos- se puso roja sin que nada del contorno hubiera cambiado. Lo que la
 * afirmacion dice es que el TEMA hace salir el borde del campo de
 * `semantic.border.strong`; eso es una ruta de tokens, y se comprueba
 * resolviendo el JSON.
 */
$temaPublicado = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/themes/nexo-foundation.json'),
    true
);
$tokensDelTema = is_array($temaPublicado) ? ($temaPublicado['tokens'] ?? []) : [];
$assert(
    isset($tokensDelTema['semantic']['border']['strong']),
    'El tema publicado declara semantic.border.strong, el token del que sale el borde en reposo del campo.'
);
$assert(
    ($tokensDelTema['component']['input']['border'] ?? null) === '{semantic.border.strong}',
    'El tema publicado hace salir el borde del campo de semantic.border.strong; el tema pisa al esquema, asi que sin esto el arreglo no llegaria a esta instalacion.'
);
$assert(
    str_contains($schema, "'strong' => '{primitive.colors.secondary}'"),
    'ThemeSchema declara el escalon semantic.border.strong: el resolutor lanza ante una referencia v2 que no resuelve, asi que el token al que apunta el campo tiene que existir en el esquema.'
);
$assert(
    str_contains($schema, "'border' => '{semantic.border.strong}'"),
    'ThemeSchema hace salir component.input.border de semantic.border.strong, no de border.default: default es decorativo (1.54:1 sobre la tarjeta) y 1.4.11 exige 3:1 al contorno del control.'
);
$assert(
    str_contains($caja, 'var(--ds-semantic-border-strong,#6D7A91)'),
    'La primitiva lleva literal de respaldo del borde: fuera del tema compilado no hay variable que resolver, asi que sin el literal el campo se quedaria sin contorno.'
);

/* -------------------------------------------------------------------------
 * 3 bis. EL ESCALON DEL NODO.
 *
 * `node` no es densidad: es la geometria heredada del constructor de
 * disparadores, que no cabia en ninguno de los dos escalones -8 px de relleno,
 * 12 px de cuerpo, 38 px de alto frente a 40/14 y 32/12-. Existe para que esos
 * campos adopten la primitiva SIN mover un lienzo que el usuario arrastra, asi
 * que lo que se afirma aqui es justamente que reproduce esa caja.
 * ---------------------------------------------------------------------- */

$compuesto = ui_field_classes('text', 'node');
$assert(str_contains($compuesto, 'ui-field--node'), 'El escalon node marca su clase, que es donde vive su alto.');
$assert(str_contains($compuesto, 'px-2 py-2 text-xs'), 'El escalon node reproduce 8 px de relleno y 12 px de cuerpo.');
$assert(
    ui_field_size('node') === 'node' && ui_field_size('NODE') === 'node' && ui_field_size('gigante') === 'md',
    'La escala acepta node y sigue cayendo a md ante un tamano inventado.'
);
foreach (array_keys(ui_field_geometry()) as $varianteNodo) {
    $assert(
        isset(ui_field_geometry()[$varianteNodo]['node']),
        "La variante {$varianteNodo} declara su geometria en el escalon node: un tamano a medias lanzaria al pedirlo."
    );
}
$hojaFuente = (string) file_get_contents(dirname(__DIR__) . '/assets/css/src/app.css');
$assert(
    str_contains($hojaFuente, '.ui-field--node {') && str_contains($hojaFuente, '--ds-component-input-height: 2.375rem;'),
    'La hoja declara el alto del escalon node en 2,375 rem -38 px-, que es el que tenia el nodo.'
);
$compilada = (string) file_get_contents(dirname(__DIR__) . '/assets/css/compiled.css');
$assert(
    str_contains($compilada, 'ui-field--node'),
    'El escalon node esta COMPILADO: una clase que solo existe en el fuente no pinta nada.'
);

/* -------------------------------------------------------------------------
 * 4. Lo que la primitiva NO declara.
 *
 * Se aplica a marcado que YA existe: si declarase atributos, migrar 1.111
 * campos exigiria reescribirlos, que es justo lo que dejo el partial
 * declarativo en 6 usos.
 * ---------------------------------------------------------------------- */

foreach (ui_field_geometry() as $variante => $tamanos) {
    $clases = ui_field_classes($variante, 'md');
    foreach (['type=', 'name=', 'id=', 'required', 'rows=', 'multiple', '<', '>'] as $prohibido) {
        $assert(
            !str_contains($clases, $prohibido),
            "{$variante}: la primitiva devuelve SOLO clases; no declara `{$prohibido}`."
        );
    }
}

$assert(
    !str_contains(ui_field_classes('choice'), 'w-full'),
    'choice: la casilla no ocupa el ancho del formulario; no es una caja de texto.'
);

/* -------------------------------------------------------------------------
 * 4 bis. EL EJE DE ANCHO.
 *
 * 257 de los 1.093 campos escritos a mano que faltan por migrar NO son de
 * ancho completo: son controles en linea de una fila de tabla o de una barra
 * de filtros. Y `w-full` GANA a `w-24` en el CSS compilado -lo decide el orden
 * de emision de Tailwind, no el atributo-, asi que anadir el ancho original al
 * lado del `w-full` de la primitiva no lo arregla. De ahi el eje.
 *
 * Lo que aqui se fija es que el eje no cambie NADA MAS que el ancho, y que su
 * valor por defecto devuelva exactamente lo de siempre: si no, este eje
 * reescribiria en silencio los 21 campos ya migrados.
 * ---------------------------------------------------------------------- */

foreach (ui_field_geometry() as $variante => $tamanos) {
    foreach (array_keys($tamanos) as $tamano) {
        $assert(
            ui_field_classes($variante, $tamano) === ui_field_classes($variante, $tamano, 'block'),
            "{$variante}/{$tamano}: el ancho por defecto es `block`; las llamadas ya escritas no cambian."
        );
        $assert(
            ui_field_classes($variante, $tamano, 'lo-que-sea') === ui_field_classes($variante, $tamano, 'block'),
            "{$variante}/{$tamano}: un ancho desconocido cae a `block`, no deja el campo sin caja."
        );

        $ancho = ui_field_classes($variante, $tamano, 'auto');
        $assert(
            !in_array('w-full', explode(' ', $ancho), true),
            "{$variante}/{$tamano}: con `auto` la primitiva NO impone `w-full`."
        );

        $sinAncho = static fn (string $clases): array => array_values(array_filter(
            explode(' ', $clases),
            static fn (string $u): bool => $u !== '' && $u !== 'w-full'
        ));
        $assert(
            $sinAncho(ui_field_classes($variante, $tamano, 'block')) === $sinAncho($ancho),
            "{$variante}/{$tamano}: el eje de ancho SOLO quita el ancho; ni borde, ni relleno, ni color, ni `ui-field`."
        );
    }
}

$assert(
    str_contains(ui_field_classes('text', 'md', 'auto'), 'ui-field ')
        && str_contains(ui_field_classes('text', 'md', 'auto'), 'border-[var(--ds-component-input-border'),
    'auto: el campo en linea sigue siendo `ui-field` y sigue tomando el borde del token; si no, la guarda dejaria de verlo y perderia el contraste.'
);

/* -------------------------------------------------------------------------
 * 4 ter. EL EJE DE FAMILIA.
 *
 * El problema SIMETRICO del de `.label-mono`, y con la misma forma que el de
 * ancho. 18 campos ya migrados escribian `font-mono` al lado de la primitiva
 * -claves de API, tokens, IBAN, NIF, identificadores de incrustacion, la URL
 * de un QR- y NO la recibian, porque `.font-sans` se emite despues de
 * `.font-mono`. Intencion legitima, declarada, e inerte desde que se migro.
 *
 * Lo que aqui se fija es lo mismo que se fijo para el ancho: que el eje NO
 * cambie nada mas que la familia, y que su valor por defecto devuelva
 * EXACTAMENTE la cadena de siempre. Un eje que moviera un byte reescribiria
 * en silencio los mil campos ya migrados.
 * ---------------------------------------------------------------------- */

foreach (ui_field_geometry() as $variante => $tamanos) {
    foreach (array_keys($tamanos) as $tamano) {
        foreach (['block', 'auto'] as $anchoEje) {
            $porDefecto = ui_field_classes($variante, $tamano, $anchoEje);
            $assert(
                $porDefecto === ui_field_classes($variante, $tamano, $anchoEje, 'body'),
                "{$variante}/{$tamano}/{$anchoEje}: la familia por defecto es `body`; las llamadas ya escritas no cambian ni un byte."
            );
            $assert(
                ui_field_classes($variante, $tamano, $anchoEje, 'Helvetica') === $porDefecto,
                "{$variante}/{$tamano}/{$anchoEje}: una familia desconocida cae a `body`, no deja el campo sin familia."
            );

            $mono = ui_field_classes($variante, $tamano, $anchoEje, 'mono');
            $assert(
                in_array('font-mono', explode(' ', $mono), true)
                    && !in_array('font-sans', explode(' ', $mono), true),
                "{$variante}/{$tamano}/{$anchoEje}: con `mono` la primitiva EMITE `font-mono` y RETIRA `font-sans`. Emitir las dos dejaria que ganase el orden de Tailwind, que es el defecto que este eje cierra."
            );
            $assert(
                in_array('ui-field--mono', explode(' ', $mono), true)
                    && !in_array('ui-field--mono', explode(' ', $porDefecto), true),
                "{$variante}/{$tamano}/{$anchoEje}: `mono` deja el MARCADOR `ui-field--mono`. Sin el, una medida en el navegador no puede distinguir la familia que emite la primitiva de la que un autor escribio al lado y se ignora: en el pixel son la misma."
            );

            $sinFamilia = static fn (string $clases): array => array_values(array_filter(
                explode(' ', $clases),
                static fn (string $u): bool => $u !== ''
                    && $u !== 'font-sans' && $u !== 'font-mono' && $u !== 'ui-field--mono'
            ));
            $assert(
                $sinFamilia($porDefecto) === $sinFamilia($mono),
                "{$variante}/{$tamano}/{$anchoEje}: el eje de familia SOLO cambia la familia; ni cuerpo, ni interletraje, ni versalitas, ni caja."
            );
        }
    }
}

/*
 * Y NO ARRASTRA LA PIEL DE ETIQUETA. Lo que hace de `.label-mono` un dialecto
 * de etiqueta no es la familia: son el cuerpo de 0,72rem, el interletraje de
 * 0,08em y las VERSALITAS que declara al lado. Un IBAN quiere cifras de ancho
 * fijo, no la tipografia de una cabecera. `font-mono` no trae ninguna de las
 * otras tres, y esto lo fija: si alguien resolviera el eje con `label-mono`
 * -que es la otra familia que el tema declara- por comodidad, aqui se veria.
 */
$assert(
    !str_contains(ui_field_classes('text', 'md', 'block', 'mono'), 'label-mono')
        && !str_contains(ui_field_classes('text', 'md', 'block', 'mono'), 'uppercase')
        && !str_contains(ui_field_classes('text', 'md', 'block', 'mono'), 'tracking-'),
    'mono: el eje toma la FAMILIA de ancho fijo y nada mas; no arrastra las versalitas ni el interletraje del dialecto de etiqueta.'
);
$assert(
    str_contains(ui_field_classes('textarea'), 'field-sizing-content')
        && str_contains(ui_field_classes('textarea'), 'ui-field--area'),
    'textarea: crece con el contenido y retira el alto fijo del campo; era el area que ocupaba 220px vacios.'
);
$assert(
    str_contains(ui_field_classes('select'), 'pr-8') && !str_contains(ui_field_classes('select'), 'appearance-none'),
    'select: deja hueco para la flecha NATIVA y no la retira; quitarla exigiria pintar una de fondo, y `theme-runtime-v2.css` pisa `background` con la forma corta.'
);

/* -------------------------------------------------------------------------
 * 5. La piel de componente existe y esta en `@layer components`.
 * ---------------------------------------------------------------------- */

$appCss = (string) file_get_contents(dirname(__DIR__) . '/assets/css/src/app.css');
$componentes = substr($appCss, (int) strpos($appCss, '@layer components'));
foreach (['.ui-field {', '.ui-field--sm {', '.ui-field--area {', '.ui-field--choice {'] as $regla) {
    $assert(
        str_contains($componentes, $regla),
        "`{$regla}` se declara dentro de `@layer components`, para que cualquier utilidad del consumidor gane por orden de capa."
    );
}
$assert(
    str_contains($componentes, '--ds-component-input-border: var(--ds-semantic-border-strong'),
    'La piel alimenta el borde del campo desde `semantic.border.strong`: `semantic.border.default` daba 1.54:1 contra la tarjeta blanca y WCAG 1.4.11 exige 3:1.'
);
$assert(
    str_contains($componentes, '.ui-field:focus,')
        && str_contains($componentes, '--ds-component-input-border: var(--ds-component-input-borderfocus'),
    'El color aparece SOLO al enfocar: el foco realimenta el mismo token en vez de subir especificidad o redeclarar la regla global.'
);

$compiled = (string) file_get_contents(dirname(__DIR__) . '/assets/css/compiled.css');
foreach (['.ui-field', '.ui-field--sm', '.ui-field--area', '.ui-field--choice', '.field-sizing-content'] as $clase) {
    $assert(
        str_contains($compiled, $clase),
        "`{$clase}` llego al CSS compilado; sin `npm run css:build` el campo se quedaria sin piel y sin error."
    );
}

/* -------------------------------------------------------------------------
 * 5 bis. EL AUTOR PUEDE AJUSTAR EL CUERPO DE TEXTO SIN PELEARSE CON LA CAJA.
 *
 * La primitiva emite `text-sm` en el escalon `md`. Hay campos cuyo contenido
 * pide otro cuerpo -las areas de JSON de `configuracion_api.php` bajan a
 * `text-xs` porque muestran codigo, no prosa-, y la forma de migrarlos sin
 * inventar una septima variante es dejar la caja de la primitiva y anadir el
 * cuerpo al lado.
 *
 * EL CUERPO SI, LA FAMILIA NO, y la diferencia es el orden de emision. Este
 * mismo comentario decia antes `text-xs font-mono` y daba las dos por buenas;
 * medido, solo llegaba el cuerpo. La familia de esos campos ya no se anade al
 * lado: la declara el eje, y se comprueba mas abajo.
 *
 * Eso solo funciona si la utilidad del autor GANA a la de la primitiva, y quien
 * lo decide no es el orden del atributo `class` sino el ORDEN DE EMISION del
 * CSS compilado. Se comprueba aqui, medido sobre el fichero real: si una
 * version de Tailwind invirtiera ese orden, ocho areas de codigo volverian a
 * 14px en silencio y nadie se enteraria.
 * ---------------------------------------------------------------------- */

$posicionDe = static function (string $selector) use ($compiled): int {
    return strpos($compiled, $selector) === false ? -1 : (int) strpos($compiled, $selector);
};

$posSm = $posicionDe('.text-sm{');
$posXs = $posicionDe('.text-xs{');
$assert(
    $posSm > 0 && $posXs > 0,
    'El CSS compilado trae `.text-sm` y `.text-xs` (posiciones ' . $posSm . ' y ' . $posXs . ').'
);
$assert(
    $posXs > $posSm,
    'El cuerpo que anade el autor GANA al de la primitiva: `.text-xs` se emite despues de `.text-sm`, asi que `ui_field_classes(\'textarea\') . \' text-xs\'` deja el area de codigo en 12px. Si esto se invirtiera, esas areas volverian a 14px sin ningun error.'
);

/*
 * Y el reves: NO se puede reducir el relleno anadiendo una utilidad al lado,
 * porque `px-3`/`py-2` se emiten DESPUES de `px-2`/`py-1`. Es la razon por la
 * que el escalon denso es un TAMANO de la primitiva y no un parche del autor.
 */
$assert(
    $posicionDe('.px-3{') > $posicionDe('.px-2{') && $posicionDe('.py-2{') > $posicionDe('.py-1{'),
    'El relleno NO se puede bajar anadiendo una utilidad al lado: `px-3`/`py-2` ganan. Por eso la densidad es el tamano `sm` de la primitiva, no un parche en el marcado.'
);

/*
 * Y el ancho tampoco: `w-full` se emite despues de todo `w-<n>`, asi que
 * anadir `w-24` al lado del `w-full` de la primitiva NO estrecha el campo. Es
 * exactamente lo que justifica el eje de ancho.
 */
$assert(
    $posicionDe('.w-full{') > $posicionDe('.w-24{'),
    'El ancho NO se puede bajar anadiendo una utilidad al lado: `w-full` gana a `w-24`. Por eso el control en linea pide `ui_field_classes(..., \'auto\')` y no un parche.'
);

/*
 * Y LA FAMILIA TAMPOCO, QUE ES LA MEDIDA QUE JUSTIFICA EL EJE DE FAMILIA.
 *
 * `.font-sans` se emite DESPUES de `.font-mono`, asi que los 18 campos que
 * escribian `font-mono` al lado de la primitiva NO la recibian. Es exactamente
 * la misma forma que el ancho, y por eso la salida es la misma: un eje, no un
 * parche en el marcado. Si un dia Tailwind invirtiera este orden el eje
 * seguiria siendo correcto -la primitiva declara UNA sola familia y no compite
 * consigo misma-, pero esta linea es la que documenta por que hizo falta.
 */
$assert(
    $posicionDe('.font-sans{') > $posicionDe('.font-mono{'),
    'La familia NO se puede cambiar anadiendo una utilidad al lado: `.font-sans` se emite despues de `.font-mono` (posiciones '
        . $posicionDe('.font-sans{') . ' y ' . $posicionDe('.font-mono{')
        . '). Por eso el campo de codigo, de token o de IBAN pide `ui_field_classes(..., \'mono\')` y no `font-mono` al lado.'
);
$assert(
    str_contains($compiled, '.font-mono{'),
    '`.font-mono` llego al CSS compilado; sin ella el eje de familia no pintaria nada y el campo se quedaria con la del navegador sin ningun error.'
);

/* -------------------------------------------------------------------------
 * 6. La piel heredada queda ACOTADA, no borrada.
 * ---------------------------------------------------------------------- */

$pines = (string) file_get_contents(dirname(__DIR__) . '/assets/css/core-pines.css');
$assert(
    str_contains($pines, '.core-form-control:not(.ui-field),'),
    'La gramatica heredada de CoreForm queda acotada con `:not(.ui-field)`.'
);
$assert(
    substr_count($pines, '.core-pines-modal__input:not(.ui-field)') >= 8,
    'El alias `core-pines-modal__input` queda acotado en todas sus reglas: `modules/` lo usa 52 veces y borrarlo dejaria esos campos sin piel EN SILENCIO.'
);
$assert(
    str_contains($pines, 'min-height: var(--ds-component-input-height'),
    'La piel heredada SIGUE VIVA para el marcado no migrado: acotar no es borrar.'
);

echo $failures === 0
    ? 'OK: seis variantes, dos tamanos, clases literales, color del tema y piel heredada acotada.' . PHP_EOL
    : 'Failures: ' . $failures . PHP_EOL;
exit($failures === 0 ? 0 : 1);
