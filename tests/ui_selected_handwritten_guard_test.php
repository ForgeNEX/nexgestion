<?php

declare(strict_types=1);

/**
 * GUARDA: prohibido escribir a mano la piel de un elemento SELECCIONADO.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ EXISTE
 * ---------------------------------------------------------------------------
 * `tests/ui_button_handwritten_guard_test.php` dejó escrito, en su propio
 * texto, que los estados activos de pestaña, filtro y conmutador quedaban
 * FUERA de su ámbito porque «no son botones, son "estás aquí", y necesitan su
 * propia primitiva de seleccionado». Esta es esa primitiva y ésta es su guarda.
 *
 * Antes de este lote, cada pestaña, chip de filtro, control segmentado, fila de
 * navegación y tarjeta seleccionable resolvía por su cuenta qué aspecto tiene
 * el hermano activo. La medida real: 87 sitios repartidos en tres familias
 * (57 servidor, 14 Alpine, 16 grupos de JavaScript), no los ~30 estimados.
 *
 * ---------------------------------------------------------------------------
 * QUÉ CUENTA COMO "SELECCIONADO ESCRITO A MANO"
 * ---------------------------------------------------------------------------
 * FORMA A — TERNARIO EN SERVIDOR. Un elemento de CONTROL cuyo atributo `class`
 * contiene una isla PHP con un ternario de primer nivel donde:
 *   1. la condición tiene forma de SELECCIÓN -una igualdad (`===`, `==`) o una
 *      bandera booleana cuyo nombre habla de activo/seleccionado/actual-, y
 *   2. las dos ramas difieren en tokens de PIEL EN REPOSO (fondo, color de
 *      texto, color de borde, anillo, sombra o peso tipográfico).
 *
 * La condición se mira porque un ternario en un `class` es carísimo de
 * clasificar de otro modo: el árbol tiene 270 y la inmensa mayoría son
 * visibilidad de columna (`!empty($grid['columns']['x']) ? '' : 'hidden'`),
 * severidad (`$fail > 0 ? rojo : verde`) o deshabilitado (`$page > 1 ? ... `).
 * Los operadores de comparación de magnitud (`<`, `>`, `<=`, `>=`) y
 * `empty()`/`count()` descartan justamente esas tres familias.
 *
 * Las ramas se miran EN REPOSO por la misma razón que en la guarda del botón:
 * un `hover:text-primary` no convierte a nadie en seleccionado.
 *
 * FORMA B — TERNARIO DE ALPINE. Igual, sobre `:class` / `x-bind:class`. Aquí
 * la condición es JavaScript (`tab === 'agenda'`, `activeId === item.id`), así
 * que la firma de selección se comprueba sobre el texto de la expresión.
 *
 * FORMA C — PINTURA DESDE JAVASCRIPT. `classList.add/remove/toggle` de una
 * clase de PIEL gobernada por una bandera de selección, y los ARRAYS de clases
 * (`const activeClasses = [...]`, `const idle = [...]`) que las vistas
 * declaran para aplicarlas en bucle. Esta forma es la que demuestra por qué la
 * primitiva NO puede ser una función que devuelva una cadena de clases:
 * `views/configuracion.php` escribía la piel activa DOS veces, una en el
 * ternario PHP y otra en `activeClasses`, y las dos podían divergir.
 *
 * FORMA E — PIEL GUARDADA EN UN ARRAY DE PHP. Una clave `active_class` /
 * `inactive_class` (o su equivalente) dentro de un array de opciones. No es un
 * ternario ni un `classList`, así que ninguna de las tres formas anteriores la
 * ve: se descubrió leyendo `views/clientes.php`, donde
 * `client_insight_filter_options()` guardaba la piel activa de cinco chips de
 * filtro. Se vigila por nombre de clave.
 *
 * ESA EXCEPCIÓN YA NO EXISTE, y por eso esta lista está vacía. Quedó declarada
 * mientras no hubo una primitiva de seleccionado CON EJE DE TONO: la fila
 * entera comparte lenguaje -el color ES la severidad del insight-, así que o
 * migraba completa o no migraba ninguna. Se cerró componiendo DOS primitivas
 * en vez de inventar una tercera: el tono lo pone la escala semántica de
 * insignia (`ui_badge_state_tone('cliente_insight', ...)`), la misma tabla que
 * pinta ese insight en la ficha del cliente, y la selección la pone la
 * primitiva por atributo en su forma `toggle`, que añade un anillo interior
 * sin tapar el tono. De paso arregla el contraste: antes el seleccionado
 * SUSTITUÍA el color y "Vence <24h" activo se quedaba en 4.19 -- por debajo de
 * AA; ahora el tono no cambia entre estados.
 *
 * La lista se deja en pie, vacía: si mañana vuelve a hacer falta declarar una
 * excepción de array, el mecanismo está y se ve.
 *
 * FORMA D — LA PRIMITIVA SE USA DE VERDAD. Una guarda que sólo prohíbe se
 * satisface borrando los controles: se exige un suelo de adopción.
 *
 * ---------------------------------------------------------------------------
 * QUÉ NO PUEDE VER ESTE DETECTOR
 * ---------------------------------------------------------------------------
 * 1. Una etiqueta cuyo NOMBRE se compone desde PHP (`<<?php echo $tag; ?> ...`).
 *    El caso hermano -una isla PHP ENTRE los atributos, cuyo `?>` cerraba la
 *    etiqueta antes de tiempo- SÍ está cubierto: véase `$shadowOf`, que nació
 *    de cuatro infractores reales en `views/modulos.php`. Para lo que ninguna
 *    expresión regular puede ver está la prueba de COMPORTAMIENTO,
 *    `tests/ui_selected_render_test.js`, que renderiza el contenedor real y
 *    afirma sobre TODOS sus hijos.
 * 2. Un `<span>` interior que hereda el color del padre seleccionado. No es un
 *    control y no se vigila; se migra a mano y la prueba de render lo cubre.
 * 3. El dialecto `is-active` de las pestañas (CorePines Tabs, CoreChat, panel
 *    de ClickUp). YA NO es un origen adyacente: era un SEGUNDO origen, y
 *    mientras existió, cambiar esta primitiva no cambiaba esas barras. El
 *    marcado del core consume ahora `ui_selectable_classes()` y la piel
 *    heredada quedó acotada con `:not(.ui-selectable)` para `modules/` y
 *    `views/modulos.php`, que este lote no toca. Quien lo vigila es
 *    `tests/ui_tab_bar_single_origin_guard_test.php`; aquí sólo se comprueba
 *    que la piel acotada SIGUE VIVA, porque acotar no es borrar.
 * 4. `modules/`: verticales externas con su propio ciclo, igual que en la
 *    guarda del botón.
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
 * Ámbito vigilado. El mismo que la guarda del botón.
 * ---------------------------------------------------------------------- */

$scanRoots = ['views', 'src', 'mounts', 'assets/js'];
$scanFiles = ['router.php', 'admin.php'];
$scanExtensions = ['php', 'js'];

/**
 * EXCEPCIONES DECLARADAS.
 *
 * ruta => [fragmento literal normalizado => motivo]. Igualdad exacta contra lo
 * que encuentra el detector, para que la excepción no se ensanche sola.
 */
$declaredExceptions = [
    'views/modulos.php' => [
        "\$enabled ? 'bg-red-500/10 border-red-500/30 text-red-700 hover:bg-red-500/20' : 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 hover:bg-emerald-500/20';" =>
            'NO ES SELECCION: es el boton de habilitar/deshabilitar un modulo y su color describe la ACCION que hara al pulsarlo (rojo = vas a desactivar, verde = vas a activar), no en cual de los hermanos estas. Pintarlo con la piel de seleccionado borraria la advertencia',
    ],
    'views/configuracion_triggers.php' => [
        "\$isActive ? 'text-amber-700' : 'text-emerald-700';" =>
            'NO ES SELECCION: mismo caso, el enlace de activar/desactivar una automatizacion pinta la accion que va a ejecutar. Aparece dos veces, una por cada tabla de automatizaciones',
    ],
    'views/prospectos.php' => [
        "\$prospect_type_row === 'empresa' ? 'text-indigo-700' : (\$prospect_type_row === 'autonomo' ? 'text-teal-700' : 'text-sky-700');" =>
            'NO ES SELECCION: es el INDICADOR DE TIPO del prospecto (empresa / autonomo / particular) en su fila. No tiene hermanos entre los que elegir: es un dato de negocio pintado con color, territorio de la insignia',
    ],
];

/** Arrays de clases en JS que no son seleccion. */
$declaredJsExceptions = [
    'views/usuarios.php' => [
        "classList.remove('border-red-500')" =>
            'VALIDACION DE FORMULARIO: marca en rojo el campo de contrasena que no cumple. No hay hermanos entre los que elegir; es un error de entrada',
        "classList.remove('text-red-700')" => 'VALIDACION DE FORMULARIO: mismo control',
        "classList.add('text-secondary')" => 'VALIDACION DE FORMULARIO: mismo control',
        "classList.add('border-red-500')" => 'VALIDACION DE FORMULARIO: mismo control',
    ],
    'views/tareas.php' => [
        "columnActiveClass = ['ring-2', 'ring-tertiary/40']" =>
            'NO ES SELECCION: es el resalte de la columna kanban BAJO EL PUNTERO mientras se arrastra una tarjeta. Es una diana de soltar, dura lo que dura el arrastre y no sobrevive al soltar',
    ],
    'views/partials/grupo_permiso_editor.php' => [
        "selectedClasses = ['border-emerald-500/40', 'bg-emerald-500/10', 'text-emerald-700']" =>
            'PAR SI/NO CON SEMANTICA DE PERMISO: el par permitido/denegado usa verde y rojo porque el color ES el dato (que puede hacer un grupo), no un "estas aqui". Migrarlo a la piel neutra dejaria las dos mitades indistinguibles de un vistazo en una rejilla de cientos de permisos',
        "idleClasses = ['border-secondary/15', 'bg-surface', 'text-secondary']" =>
            'PAR SI/NO CON SEMANTICA DE PERMISO: la mitad en reposo del mismo control',
    ],
];

/* -------------------------------------------------------------------------
 * Detector.
 * ---------------------------------------------------------------------- */

/*
 * EL CRITERIO NO VIVE AQUI. La lectura del marcado -incluida la SOMBRA que
 * nació en este mismo fichero- y los clasificadores que las cuatro guardas de
 * la serie tenIan copiados viven ahora una sola vez en
 * `tests/lib/ui_handwritten_criteria.php`; los consumen también las otras tres
 * guardas y `scripts/audit_module_ui_primitives.php`, el informe por módulo.
 * Aquí queda lo que SOLO es de esta guarda: su ámbito, sus excepciones
 * declaradas y sus afirmaciones.
 */

/** Un token de PIEL: cambia el aspecto, no la visibilidad ni la caja. */
$isSkinToken = static fn (string $u): bool => ui_guard_is_skin_token($u);

/** La condición tiene forma de SELECCIÓN. */
$looksLikeSelection = static fn (string $cond): bool => ui_guard_looks_like_selection($cond);

/** Parte un ternario de primer nivel `cond ? a : b`; null si no lo hay. */
$splitTernary = static fn (string $expr): ?array => ui_guard_split_ternary($expr);

/** Los literales de clase que hay dentro de una rama. */
$branchTokens = static fn (string $branch): array => ui_guard_branch_tokens($branch);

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

$tagPattern = ui_guard_tag_pattern();

/**
 * SOMBRA DEL FUENTE, para que el detector vea las etiquetas que abren con una
 * isla PHP dentro.
 *
 * Éste era un hueco REAL y se descubrió con un infractor de carne y hueso: las
 * cuatro pestañas de sección de `views/modulos.php` llevan
 * `<?php if (...): ?>hx-push-url="..."<?php endif; ?>` ENTRE sus atributos. El
 * `?>` de esa isla es un `>` como cualquier otro para una expresión regular de
 * etiquetas, así que la etiqueta se daba por cerrada antes de llegar al
 * atributo `class` y su ternario nunca se miraba. Es el mismo hueco que la
 * guarda del botón documentó con CoreAction.
 *
 * Se arregla sin perder información: se construye una copia del fuente donde
 * los caracteres `< > " '` DE LAS ISLAS PHP se sustituyen por `-`. La longitud
 * no cambia, así que los desplazamientos siguen valiendo y el texto real del
 * atributo se lee del fuente ORIGINAL, con sus islas intactas.
 */
$shadowOf = static fn (string $source): string => ui_guard_shadow_of($source);

$serverOffenders = [];
$alpineOffenders = [];
$jsOffenders = [];
$exceptionsSeen = [];
$jsExceptionsSeen = [];

foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    if ($contents === '') {
        continue;
    }
    $allowed = $declaredExceptions[$relative] ?? [];
    $allowedJs = $declaredJsExceptions[$relative] ?? [];

    /* ---- FORMAS A y B: el atributo de un control -------------------- */
    $shadow = $shadowOf($contents);
    if (preg_match_all($tagPattern, $shadow, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
        foreach ($matches as $set) {
            $tag = strtolower($set[1][0]);
            // La sombra dice DÓNDE están los atributos; el texto se lee del
            // fuente real, con sus islas PHP intactas.
            $attributes = substr($contents, $set[2][1], strlen($set[2][0]));
            $line = substr_count(substr($contents, 0, $set[0][1]), "\n") + 1;

            $isControl = ui_guard_selected_is_control($tag, $attributes);
            if (!$isControl) {
                continue;
            }

            // A) ternario PHP dentro de `class`.
            if (preg_match('#\bclass=(?:"([^"]*)"|\'([^\']*)\')#s', $attributes, $classMatch) === 1) {
                $value = ($classMatch[1] ?? '') !== '' ? $classMatch[1] : ($classMatch[2] ?? '');
                if (preg_match_all(ui_guard_php_island_pattern(), $value, $islands, PREG_SET_ORDER) > 0) {
                    foreach ($islands as $island) {
                        $expression = trim((string) preg_replace('/\s+/', ' ', $island[1]));
                        $parts = $splitTernary($expression);
                        if ($parts === null) {
                            continue;
                        }
                        [$condition, $whenTrue, $whenFalse] = $parts;
                        if (!$looksLikeSelection($condition)) {
                            continue;
                        }
                        $tokensTrue = $branchTokens($whenTrue);
                        $tokensFalse = $branchTokens($whenFalse);
                        if ($tokensTrue === [] && $tokensFalse === []) {
                            continue;
                        }
                        if ($tokensTrue === $tokensFalse) {
                            continue;
                        }
                        if (isset($allowed[$expression])) {
                            $exceptionsSeen[$relative][$expression] = true;
                            continue;
                        }
                        $serverOffenders[] = $relative . ':' . $line . ' <' . $tag . '> ' . $expression;
                    }
                }
            }

            // B) ternario de Alpine.
            if (preg_match(ui_guard_alpine_class_pattern(), $attributes, $alpineMatch) === 1) {
                $value = trim((string) preg_replace('/\s+/', ' ', ($alpineMatch[1] ?? '') !== '' ? $alpineMatch[1] : ($alpineMatch[2] ?? '')));
                $parts = $splitTernary($value);
                if ($parts !== null) {
                    [$condition, $whenTrue, $whenFalse] = $parts;
                    if ($looksLikeSelection($condition)) {
                        $tokensTrue = $branchTokens($whenTrue);
                        $tokensFalse = $branchTokens($whenFalse);
                        if (($tokensTrue !== [] || $tokensFalse !== []) && $tokensTrue !== $tokensFalse) {
                            if (isset($allowed[$value])) {
                                $exceptionsSeen[$relative][$value] = true;
                            } else {
                                $alpineOffenders[] = $relative . ':' . $line . ' <' . $tag . '> ' . $value;
                            }
                        }
                    }
                }
            }
        }
    }

    /* ---- FORMA C: pintura desde JavaScript --------------------------- */
    if (preg_match_all(
        ui_guard_selected_classlist_pattern(),
        $contents,
        $jsMatches,
        PREG_OFFSET_CAPTURE | PREG_SET_ORDER
    ) > 0) {
        foreach ($jsMatches as $set) {
            $className = $set[2][0];
            $flag = trim((string) ($set[3][0] ?? ''));
            if (!$isSkinToken($className)) {
                continue;
            }
            $offset = $set[0][1];
            $context = substr($contents, max(0, $offset - 400), 600);
            if (preg_match(ui_guard_selected_flag_pattern(), $flag . ' ' . $context) !== 1) {
                continue;
            }
            $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
            $signature = 'classList.' . $set[1][0] . "('" . $className . "'" . ($flag !== '' ? ', ' . $flag : '') . ')';
            if (isset($allowedJs[$signature])) {
                $jsExceptionsSeen[$relative][$signature] = true;
                continue;
            }
            $jsOffenders[] = $relative . ':' . $line . ' ' . $signature;
        }
    }

    if (preg_match_all(
        ui_guard_selected_class_array_pattern(),
        $contents,
        $arrayMatches,
        PREG_OFFSET_CAPTURE | PREG_SET_ORDER
    ) > 0) {
        foreach ($arrayMatches as $set) {
            $body = trim((string) preg_replace('/\s+/', ' ', $set[2][0]));
            if (preg_match('#[\'"](?:bg-|text-|border|ring-|shadow|font-)#', $body) !== 1) {
                continue;
            }
            $line = substr_count(substr($contents, 0, $set[0][1]), "\n") + 1;
            $signature = $set[1][0] . ' = [' . $body . ']';
            if (isset($allowedJs[$signature])) {
                $jsExceptionsSeen[$relative][$signature] = true;
                continue;
            }
            $jsOffenders[] = $relative . ':' . $line . ' ' . $signature;
        }
    }
}

$render = static function (array $offenders, int $limit = 20): string {
    return ' Encontrados ' . count($offenders) . ': '
        . implode(' | ', array_slice($offenders, 0, $limit))
        . (count($offenders) > $limit ? ' …' : '');
};

$assert(
    $serverOffenders === [],
    'FORMA A — ninguna vista resuelve en servidor la piel de un seleccionado con un ternario propio.'
        . ($serverOffenders === [] ? '' : $render($serverOffenders)),
);

$assert(
    $alpineOffenders === [],
    'FORMA B — ningún `:class` de Alpine pinta a mano la piel de un seleccionado.'
        . ($alpineOffenders === [] ? '' : $render($alpineOffenders)),
);

$assert(
    $jsOffenders === [],
    'FORMA C — ningún JavaScript pinta a mano la piel de un seleccionado con `classList` ni con arrays de clases.'
        . ($jsOffenders === [] ? '' : $render($jsOffenders)),
);

/* -------------------------------------------------------------------------
 * FORMA E: la piel guardada en un array de PHP.
 * ---------------------------------------------------------------------- */

/**
 * ruta => [fragmento normalizado => motivo].
 */
$declaredArrayExceptions = [
    // Vacía a propósito: la única que hubo (`client_insight_filter_options()`
    // en `views/clientes.php`) se cerró migrando la fila entera a la escala
    // semántica de insignia más la forma `toggle` de la primitiva. Ver arriba.
];

$arrayOffenders = [];
$arrayExceptionsSeen = [];
foreach ($files as $absolute) {
    if (!str_ends_with($absolute, '.php')) {
        continue;
    }
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    if (preg_match_all(
        ui_guard_selected_array_key_pattern(),
        $contents,
        $matches,
        PREG_OFFSET_CAPTURE | PREG_SET_ORDER
    ) === 0) {
        continue;
    }
    $allowedArray = $declaredArrayExceptions[$relative] ?? [];
    foreach ($matches as $set) {
        $fragment = trim((string) preg_replace('/\s+/', ' ', $set[0][0]));
        $line = substr_count(substr($contents, 0, $set[0][1]), "\n") + 1;
        if (isset($allowedArray[$fragment])) {
            $arrayExceptionsSeen[$relative][$fragment] = true;
            continue;
        }
        $arrayOffenders[] = $relative . ':' . $line . ' ' . $fragment;
    }
}

$assert(
    $arrayOffenders === [],
    'FORMA E — ningún array de PHP guarda la piel de un seleccionado en una clave `active_class`/`inactive_class`.'
        . ($arrayOffenders === [] ? '' : $render($arrayOffenders)),
);

foreach ($declaredArrayExceptions as $path => $entries) {
    foreach ($entries as $fragment => $reason) {
        $assert(
            isset($arrayExceptionsSeen[$path][$fragment]),
            'La excepción declarada de array sigue presente: ' . $path . ' :: ' . substr($reason, 0, 90) . '…'
        );
    }
}

/* -------------------------------------------------------------------------
 * FORMA D: la primitiva se usa de verdad.
 * ---------------------------------------------------------------------- */

$adopted = 0;
$adoptedFiles = [];
foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    $hits = preg_match_all('/\bui_selectable_classes\s*\(/', $contents);
    if ($hits > 0) {
        $adopted += $hits;
        $adoptedFiles[] = $relative;
    }
}

$assert(
    $adopted >= 70,
    "FORMA D — la primitiva se usa de verdad: {$adopted} llamadas en " . count($adoptedFiles) . ' ficheros (mínimo exigido: 70).'
);

/* -------------------------------------------------------------------------
 * Las excepciones declaradas siguen siendo reales.
 * ---------------------------------------------------------------------- */

foreach ($declaredExceptions as $path => $entries) {
    foreach ($entries as $fragment => $reason) {
        $assert(
            isset($exceptionsSeen[$path][$fragment]),
            'La excepción declarada sigue presente: ' . $path . ' :: ' . substr($reason, 0, 90) . '…'
        );
    }
}
foreach ($declaredJsExceptions as $path => $entries) {
    foreach ($entries as $fragment => $reason) {
        $assert(
            isset($jsExceptionsSeen[$path][$fragment]),
            'La excepción declarada de JavaScript sigue presente: ' . $path . ' :: ' . substr($reason, 0, 90) . '…'
        );
    }
}

/* -------------------------------------------------------------------------
 * La primitiva sigue teniendo un solo origen.
 * ---------------------------------------------------------------------- */

$helpers = (string) file_get_contents($baseDir . '/helpers.php');
$assert(
    str_contains($helpers, 'function ui_selectable_classes(')
        && str_contains($helpers, 'function ui_selectable_shape(')
        && str_contains($helpers, 'function ui_selectable_shapes(')
        && str_contains($helpers, 'function ui_selected_attribute(')
        && str_contains($helpers, 'function ui_selected_attributes('),
    'helpers.php publica la primitiva completa: clases de forma, normalizador, catálogo de formas y emisión del atributo de estado.'
);

$appCss = (string) file_get_contents($baseDir . '/assets/css/src/app.css');
$assert(
    str_contains($appCss, '.ui-selectable')
        && preg_match('#@layer\s+components#', $appCss) === 1,
    'assets/css/src/app.css declara la piel del seleccionado en `@layer components`, capa anterior a `utilities`.'
);

// El estado se lee del ATRIBUTO. Si alguien reintroduce una clase de estado en
// el selector, vuelve a haber dos formas de decir "seleccionado".
$assert(
    preg_match('#\.ui-selectable\s*\.\s*(?:is-active|selected|active)\b#', $appCss) !== 1,
    'La piel del seleccionado se acciona SÓLO por atributo: ninguna clase de estado entra en su selector.'
);

// La primitiva no escribe matices de la paleta de Tailwind.
$selectableCss = '';
if (preg_match('#/\* --- INICIO PIEL SELECCIONADO[^\n]*\n(.*?)/\* --- FIN PIEL SELECCIONADO#s', $appCss, $cssMatch) === 1) {
    $selectableCss = $cssMatch[1];
}
$assert($selectableCss !== '', 'La piel del seleccionado está delimitada en app.css y se puede auditar sola.');
$assert(
    preg_match('#\b(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}\b#', $selectableCss) !== 1,
    'La piel del seleccionado sale de los tokens del tema: no escribe ningún matiz de la paleta de Tailwind.'
);

/* -------------------------------------------------------------------------
 * La piel heredada de CorePines Tabs quedó ACOTADA, no borrada.
 *
 * `core-pines-tabs` era el segundo origen de la piel de pestaña. El marcado del
 * core ya consume la primitiva, pero `modules/` -energía, taller- y
 * `views/modulos.php` siguen sosteniendo el marcado antiguo, así que la piel
 * vieja se acotó con `:not(.ui-selectable)` en vez de borrarla: para ellos
 * sigue viva EXACTAMENTE igual y se apaga sola en cuanto migren. Es el mismo
 * precedente que `:not(.ui-btn)` en los pies de modal.
 *
 * Aquí se comprueba lo que la guarda de pestañas no comprueba: que esa piel
 * sigue existiendo. Si alguien la "limpiara", los módulos se quedarían sin
 * pestañas sin que nada lo dijera.
 * ---------------------------------------------------------------------- */

$corePines = (string) file_get_contents($baseDir . '/assets/css/core-pines.css');
$assert(
    substr_count($corePines, '.core-pines-tabs__trigger:not(.ui-selectable).is-active') === 3
        && str_contains($corePines, '.core-pines-tabs__trigger:not(.ui-selectable)[aria-selected="true"]'),
    'La piel heredada de CorePines Tabs sigue viva para `modules/`, acotada con `:not(.ui-selectable)` y accionada por el mismo contrato de atributo.'
);
$assert(
    !str_contains($corePines, '.core-pines-tabs__trigger.is-active')
        && !str_contains($corePines, '.core-pines-tabs__trigger[aria-selected="true"]'),
    'Y no queda ni una rama SIN acotar: donde el marcado pide la primitiva, manda la primitiva.'
);

/* -------------------------------------------------------------------------
 * CONTRATO DE LA PRIMITIVA.
 *
 * Lo que la guarda prohíbe sólo tiene sentido si lo que ofrece a cambio
 * FUNCIONA. Se comprueba aquí, en el mismo fichero, para no repartir la verdad
 * de la primitiva entre dos pruebas.
 * ---------------------------------------------------------------------- */

require_once $baseDir . '/helpers.php';

$compiled = (string) file_get_contents($baseDir . '/assets/css/compiled.css');

foreach (ui_selectable_shapes() as $shape => $modifier) {
    $emitted = ui_selectable_classes($shape);
    $assert(
        $emitted === 'ui-selectable ' . $modifier,
        "La forma `{$shape}` emite su gancho y su modificador: {$emitted}"
    );
    $assert(
        str_contains($compiled, '.' . $modifier . '{') || str_contains($compiled, '.' . $modifier . ','),
        "La forma `{$shape}` tiene regla propia en el CSS compilado (`.{$modifier}`)."
    );
}

$assert(
    ui_selectable_classes('no-existe') === ui_selectable_classes('chip'),
    'Una forma desconocida cae en `chip`, la más neutra: un valor mal escrito no convierte un control en la pestaña de una barra.'
);

$expectedAttributes = [
    ['selected', true, 'aria-selected="true"'],
    ['selected', false, 'aria-selected="false"'],
    ['pressed', true, 'aria-pressed="true"'],
    ['pressed', false, 'aria-pressed="false"'],
    ['current', true, 'aria-current="page"'],
    ['current', false, 'aria-current="false"'],
    ['data', true, 'data-selected="true"'],
    ['data', false, 'data-selected="false"'],
    ['inventada', true, 'aria-pressed="true"'],
];
foreach ($expectedAttributes as [$semantics, $on, $expected]) {
    $actual = ui_selected_attribute($on, $semantics);
    $assert(
        $actual === $expected,
        "`{$semantics}` " . ($on ? 'activo' : 'inactivo') . " emite {$actual}"
    );
}

// El atributo se emite SIEMPRE, también en falso: el JavaScript y Alpine
// conmutan un atributo que ya existe, y una prueba puede afirmar que
// exactamente uno vale `true` sin distinguir «false» de «ausente».
$assert(
    ui_selected_attribute(false, 'selected') !== '',
    'El atributo de estado se emite también cuando el control NO está seleccionado.'
);

// Los cuatro accionadores comparten selector: si alguno se cae, una familia
// entera se queda sin piel sin ningún error visible.
foreach (['data-selected="true"', 'aria-selected="true"', 'aria-pressed="true"', 'aria-current'] as $trigger) {
    $needle = str_replace('"', '', $trigger);
    $assert(
        str_contains($compiled, $needle),
        "El CSS compilado acciona la piel con `{$trigger}`."
    );
}

echo PHP_EOL . ($failures === 0
    ? 'OK: la piel del seleccionado tiene un solo origen.'
    : "FALLOS: {$failures}") . PHP_EOL;

exit($failures === 0 ? 0 : 1);
