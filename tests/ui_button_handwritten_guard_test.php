<?php

declare(strict_types=1);

/**
 * GUARDA: prohibido escribir un botón PRIMARIO a mano en las superficies
 * migradas.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ EXISTE
 * ---------------------------------------------------------------------------
 * Hay precedente exacto y reciente: `ui_badge_classes()` llevaba tiempo escrita
 * en `helpers.php` y sólo 78 de las 348 insignias del core pasaban por ella. Una
 * primitiva sin guarda no consolida nada; simplemente añade un dialecto más.
 *
 * Modelo: `tests/ui_badge_handwritten_guard_test.php`, que ya demostró que el
 * punto ciego de un detector es justo lo que entra por la puerta de atrás.
 *
 * ---------------------------------------------------------------------------
 * QUÉ CUENTA COMO "BOTÓN PRIMARIO ESCRITO A MANO"
 * ---------------------------------------------------------------------------
 * FORMA A — PINTURA DE VARIANTE LITERAL. Un elemento cuyo atributo `class`
 * declara, FUERA de cualquier isla PHP y en estado de REPOSO, el par de tono de
 * una de las cuatro variantes. Cada variante tiene su propia firma, y las
 * cuatro se comprobaron sobre el árbol sin migrar antes de tocar nada:
 *
 *   primary   RELLENO OSCURO + CONTENIDO CLARO en un `<button>` o `<a>`:
 *             `text-white` sobre `bg-tertiary` (el par exacto que ya vigilaba
 *             la fase 1, en CUALQUIER elemento) o sobre cualquier tono de la
 *             FAMILIA OSCURA -`bg-primary` (en este tema es el casi-negro de
 *             `--color-primary`, NO la marca), `bg-black`, o
 *             `bg-slate|gray|zinc|neutral|stone-700|800|900|950`-. La fase 3
 *             amplió la firma porque el botón negro que la disparó no pintaba
 *             `bg-tertiary`: pintaba `bg-slate-900` o `bg-primary`, dos
 *             rellenos oscuros que el detector de la fase 1/2 no veía. La
 *             familia ampliada se restringe a `<button>`/`<a>` -a diferencia
 *             del par exacto `bg-tertiary`+`text-white`, que se mira en
 *             cualquier elemento porque ese color es inequívoco- porque
 *             `bg-primary` también pinta tarjetas resumen, fichas de fecha,
 *             burbujas de tooltip, chips y cajas de icono: sin la
 *             restricción a botón/enlace, la guarda arrastraría esas piezas
 *             decorativas, que no son botones.
 *   danger    tono destructivo en REPOSO: `text-red-NNN` / `text-rose-NNN`, o
 *             el relleno `bg-red-NNN` con `text-white`. En este CRM el botón
 *             destructivo casi siempre era de trazo, no macizo: de 52 sitios,
 *             UNO solo estaba relleno. El rojo que sólo vive en `hover:` NO
 *             cuenta: ése es un botón secundario con un aviso, y así se migra.
 *   secondary el par neutro enmarcado: un color de borde neutro
 *             -`border-secondary/N`, `border-neutral`, `border-slate-200|300`,
 *             `border-gray-200|300`- junto a un tono de contenido neutro
 *             -`text-primary`, `text-secondary`, `text-slate-600|700`-.
 *   ghost     sin fondo y sin borde en reposo, `text-secondary`, y un `hover:`
 *             que lo levanta a `text-primary` o `text-tertiary`.
 *
 * Y CUATRO EXCLUSIONES, que no son olvidos sino la definición de "botón":
 *
 *   - sin CAJA -ni relleno ni tamaño declarado- es un ENLACE DE TEXTO;
 *   - `underline` es un ENLACE, no un botón;
 *   - un filete lateral -`border-t|b|l|r` sin `border`- SEPARA, no enmarca;
 *   - `text-left` o `justify-between` es una FILA DE LISTA O DE MENÚ, y
 *     `border-dashed` o `flex-col` es una ZONA o una TARJETA.
 *
 * Sin estas exclusiones el detector arrastraba enlaces «volver», renglones de
 * menú desplegable, índices de contenido y zonas de soltar archivos, que no
 * son botones y no tienen nada que hacer en la primitiva.
 *
 * POR QUÉ SE QUITAN LAS ISLAS PHP ANTES DE MIRAR. `bg-tertiary text-white`
 * dentro de un `<?php echo $activo ? … ?>` no es un botón primario: es el
 * ESTADO ACTIVO de una pestaña, un filtro o una entrada de navegación, que se
 * pinta con el color de acción para decir "estás aquí". Eso es otro problema y
 * otro lote. Sin quitar las islas, la guarda arrastraría decenas de esos y
 * obligaría a llenarla de excepciones falsas.
 *
 * Comprobado contra el estado ANTERIOR a cada migración. En la fase 1 este
 * detector encontraba 106 elementos en 34 ficheros del core (99 `<button>`, 3
 * `<a>` y 4 `<span>`); 100 se migraron y 6 quedaron declarados.
 *
 * En la fase 2, con las tres firmas nuevas, encontraba 492 elementos más:
 * 431 secundarios (235 cadenas distintas, 63 ficheros, 15 alturas efectivas
 * entre 16 y 48 px), 52 destructivos (43 cadenas, 28 ficheros, 11 alturas) y
 * 9 discretos (8 cadenas, 5 ficheros, 3 alturas). Y uno primario más, en
 * `admin.php`, que la fase 1 no veía porque `admin.php` no estaba en el
 * ámbito: se añade aquí. Total 474 infractores; los 474 se migraron y quedan
 * 19 declarados abajo con su motivo.
 *
 * En la fase 3, con la firma primaria ampliada a la familia oscura completa
 * (arriba), encontraba 19 elementos `<button>`/`<a>` más -las dos parejas
 * `bg-tertiary`+`text-white` ya declaradas (`notas.php`, `tareas.php`) no
 * cambian de estado-: 15 eran acciones principales pintadas a mano en
 * `bg-primary` o `bg-slate-900|950` (`views/booking_panel.php` x3,
 * `views/formularios/manage.php`, `views/formularios/submissions.php` x3,
 * `views/formularios/builder.php`, `views/modulos.php`,
 * `views/partials/calendar_client_preview.php`,
 * `views/partials/calendar_note_preview.php`,
 * `views/partials/calendar_prospect_preview.php`,
 * `views/partials/calendar_task_preview.php`,
 * `views/partials/calendar_ticket_preview.php` y
 * `views/partials/campaigns_email_dashboard.php`); las 15 se migraron. Las 2
 * restantes se declaran abajo: el disparador flotante de
 * `views/partials/knowledge/_reader.php` (forma de FAB, no de botón de
 * página) y la insignia de Google Play de `views/partials/_tenant_qr.php`
 * (convención de tienda de apps, negro a propósito).
 *
 * FORMA D — ALIAS DE PIEL HEREDADA SIN PRIMITIVA. Un `<button>`/`<a>` cuyo
 * atributo `class` declara uno de los nombres que tienen -o tenían- piel propia
 * en `assets/css/core-pines.css`, sin pasar además por la primitiva:
 *
 *   `core-action`, `core-action--*`                        (CoreAction)
 *   `core-pines-modal__{primary,secondary,danger}-action`   (pie de modal)
 *
 * ÉSTE ERA EL PUNTO CIEGO. Las formas A y B miran utilidades escritas a mano;
 * estos botones no llevaban NINGUNA utilidad, porque su piel entera vivía en una
 * hoja que Tailwind no lee y que `admin.php` enlaza aparte. Eran 50 acciones de
 * pie de modal en 10 ficheros del core que habrían seguido exactamente igual
 * después de cualquier cambio de la primitiva: dos cascadas paralelas, y ya
 * divergidas. Las 50 se migran en este lote y el detector las sigue viendo.
 *
 * Se considera que un botón PASA por la primitiva si su atributo `class` -en
 * crudo, sin quitar las islas PHP- contiene una llamada a `ui_button_classes(`
 * o la clase de componente `ui-btn` que ésa emite. Los nombres heredados se
 * conservan como GANCHO: siguen siendo el selector estable de la acción de pie
 * de modal -el indicador de envío de HTMX cuelga de él- y de CoreAction.
 *
 * QUÉ NO CUBRE ESTA FORMA, y no es un olvido: CoreAction no se consume
 * escribiendo `<button class="core-action …">` sino incluyendo un partial, y su
 * marcado sale de una etiqueta abierta con una isla PHP (`<<?php echo $element; ?>`)
 * que ningún detector de etiquetas puede leer. Que CoreAction delegue la piel lo
 * fija `tests/ui_button_core_action_delegation_test.php`, comparando cadena
 * contra cadena. El nombre `core-action` se vigila igualmente aquí para el caso
 * de que alguien copie ese marcado a mano en una vista.
 *
 * `modules/` sigue fuera de ámbito, así que los modales de las verticales
 * externas conservan su piel heredada; por eso las reglas acotadas con
 * `:not(.ui-btn)` siguen en `core-pines.css` en lugar de borrarse.
 *
 * FORMA B — TOKEN DE BOTÓN ESCRITO A MANO. Una vista que escriba
 * `--ds-component-button-*` directamente en un atributo `class` se estaría
 * saltando la primitiva por el otro lado: mismo color, misma deriva, sólo que
 * con el nombre nuevo. El único sitio donde ese token puede aparecer en una
 * clase es `helpers.php`.
 *
 * FORMA C — CONTEXTO DE PLANTILLA. Una llamada a la primitiva que se cuela sin
 * etiqueta PHP dentro de un bloque `<script>` viaja literal al navegador y
 * lanza `ReferenceError: ui_button_classes is not defined`. Eso no estropea un
 * botón: revienta el arranque de la vista entera. Es el mismo defecto que ya
 * mordió con la insignia y con FontAwesome.
 *
 * ---------------------------------------------------------------------------
 * FUERA DE ÁMBITO — NO ES UN OLVIDO
 * ---------------------------------------------------------------------------
 * `modules/` NO se vigila: las verticales externas tienen su propio ciclo y su
 * propia documentación. Cuando se migren, se añaden a `$scanRoots`.
 *
 * Los ESTADOS ACTIVOS de pestaña, filtro y conmutador tampoco se vigilan: no
 * son botones, son «estás aquí», y ya tienen su propia primitiva,
 * `ui_selectable_classes()`, vigilada por
 * `tests/ui_selected_handwritten_guard_test.php`. El mecanismo que los separa es retirar las islas PHP antes de
 * mirar, porque es dentro de un ternario donde vive ese estado; no lo toques
 * sin sustituirlo por otro que distinga igual de bien.
 *
 * Los `<span>` y los `<label>` no se miran como botones: un contador de pasos
 * o de tickets sin leer es territorio de la insignia, y las 108 píldoras
 * enmarcadas del core que comparten el par neutro son etiquetas, no controles.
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
$scanFiles = ['router.php', 'admin.php'];
$scanExtensions = ['php', 'js'];

/**
 * EXCEPCIONES DECLARADAS.
 *
 * ruta => [fragmento literal de la clase => motivo]. El fragmento se compara
 * por igualdad exacta con la cadena normalizada que encuentra el detector, de
 * modo que la excepción no se ensancha sin querer al editar el fichero.
 *
 * Prefiero seis excepciones declaradas que seis botones rotos.
 */
$declaredExceptions = [
    'views/mensajes.php' => [
        'inline-flex h-6 w-6 items-center justify-center rounded-full bg-tertiary text-xs font-bold text-white' =>
            'NO es un botón: es el número de paso (1, 2, 3) de las instrucciones de Brevo, un <span> redondo de 24px. Pintarlo con la primitiva de botón lo convertiría en un control que se puede pulsar; su sitio natural es la primitiva de insignia, y eso es otro lote',
    ],
    'views/partials/launchpad_catalog.php' => [
        '<?php echo ((string) ($app[\'view\'] ?? \'\') === \'tickets\' && (int) ($app[\'badge\'] ?? 0) > 0) ? \'\' : \'hidden\'; ?> absolute -top-1 -right-1 min-w-[14px] h-[14px] px-0.5 rounded-full bg-tertiary text-white text-[9px] font-bold inline-flex items-center justify-center z-20' =>
            'NO es un botón: es el contador de tickets sin leer, un <span> de 14px posicionado sobre el icono de la aplicación. Territorio de la insignia, no del botón',
    ],
    'views/notas.php' => [
        'h-[46px] px-4 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight' =>
            'ALTURA FUERA DE LA ESCALA POR UNA RAZÓN REAL: comparte fila de rejilla con un <input type="color" class="w-full h-[46px]"> y su altura la dicta ese control nativo, no el botón. Bajarlo a 40px lo dejaría descuadrado contra un campo que este lote no toca',
    ],
    'views/tareas.php' => [
        'h-[46px] px-4 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight' =>
            'ALTURA FUERA DE LA ESCALA POR UNA RAZÓN REAL: mismo caso que views/notas.php, comparte fila con un <input type="color" class="w-full h-[46px]">',
    ],
];

/**
 * EXCEPCIONES DE LA FASE 2 — secundarios, discretos y destructivos.
 *
 * Se declaran aparte para que se lean juntas y se puedan retirar juntas cuando
 * desaparezca su motivo. El formato es el mismo y se fusionan más abajo.
 */
$declaredExceptionsPhase2 = [
    'views/calendario_fullcalendar.php' => [
        'inline-flex items-center justify-center w-4 h-4 rounded-full border border-secondary/20 bg-surface text-[9px] font-bold text-secondary hover:text-primary hover:border-secondary/40 transition-colors' =>
            'POR DEBAJO DE LA ESCALA: mide 16px (`w-4 h-4`) porque es el disparador de ayuda incrustado en una etiqueta de texto. El escalon mas bajo de la escala son 32px y lo duplicaria',
    ],
    'views/configuracion_auditoria.php' => [
        'px-4 h-10 inline-flex items-center rounded-md border border-secondary/20 label-mono text-[10px] text-primary \' . ($filterPage <= 1 ? \'pointer-events-none opacity-40\' : \'hover:bg-neutral\') . \'' =>
            'PAGINADOR CON ESTADO: la clase se compone por concatenacion PHP y cambia con la pagina actual. No es un boton de accion, es un estado de navegacion',
        'px-4 h-10 inline-flex items-center rounded-md border border-secondary/20 label-mono text-[10px] text-primary \' . ($filterPage >= $auditPages ? \'pointer-events-none opacity-40\' : \'hover:bg-neutral\') . \'' =>
            'PAGINADOR CON ESTADO: mismo caso',
    ],
    'views/configuracion_triggers.php' => [
        'px-4 h-10 inline-flex items-center rounded-md border border-secondary/20 label-mono text-[10px] text-primary \' . ($triggerRunsPage <= 1 ? \'pointer-events-none opacity-40\' : \'hover:bg-neutral\') . \'' =>
            'PAGINADOR CON ESTADO: mismo caso',
        'px-4 h-10 inline-flex items-center rounded-md border border-secondary/20 label-mono text-[10px] text-primary \' . ($triggerRunsPage >= $triggerRunsPages ? \'pointer-events-none opacity-40\' : \'hover:bg-neutral\') . \'' =>
            'PAGINADOR CON ESTADO: mismo caso',
    ],
    'views/notas.php' => [
        'block px-2 py-2 rounded border border-secondary/15 label-mono text-[9px] text-secondary truncate' =>
            'FILA DE LISTA DE ADJUNTOS: renglon de un listado construido en JavaScript, no un boton de accion',
    ],
    'views/partials/clientes/lista.php' => [
        'absolute inset-y-0 right-0 w-10 inline-flex items-center justify-center text-secondary hover:text-primary transition-colors' =>
            'ADORNO DENTRO DEL CAMPO: se estira con `absolute inset-y-0` a la altura del input que lo contiene. La altura fija de la escala lo descuadraria contra un control que este lote no toca',
    ],
    'views/partials/sidebar_clickup_rail.php' => [
        'core-pines-navmenu__item px-3 py-2 text-xs rounded-lg hover:bg-rose-500/10 text-rose-500 transition-colors flex items-center gap-2' =>
            'ENTRADA DE MENU DE NAVEGACION: la pinta `core-pines-navmenu__item` desde core-pines.css. Dos pieles sobre el mismo elemento',
    ],
    'admin.php' => [
        'hidden lg:flex w-full items-center rounded-md border border-secondary/20 px-3 py-2 text-secondary hover:text-primary hover:border-secondary/40 transition-all' =>
            'REPARTO HORIZONTAL ALTERNO: es el conmutador de colapso del rail y su fila se reparte con `:class="sidebarCollapsed ? justify-center : justify-between"`. La primitiva declara el centrado de forma fija y en compiled.css `.justify-between` se emite ANTES que `.justify-center`, asi que al migrarlo el reparto de Alpine perderia SIEMPRE y la etiqueta y la flecha quedarian pegadas. El choque de `hidden` que motivaba esta excepcion en la fase 2 SI esta resuelto',
        'block px-3 py-2 label-mono text-[10px] text-red-700 hover:bg-red-500/10 transition-colors' =>
            'ENTRADA DE MENU DESPLEGABLE: fila del menu de cuenta, hermana de un `block w-full text-left`. Es un renglon de menu, no un boton',
    ],
];

foreach ($declaredExceptionsPhase2 as $path => $entries) {
    $declaredExceptions[$path] = array_merge($declaredExceptions[$path] ?? [], $entries);
}

/**
 * EXCEPCIONES DE LA FASE 3 — familia oscura ampliada (`bg-primary`,
 * `bg-slate|gray|zinc|neutral|stone-700|800|900|950`) en `<button>`/`<a>`.
 */
$declaredExceptionsPhase3 = [
    'views/partials/knowledge/_reader.php' => [
        'fixed bottom-24 right-6 z-40 inline-flex h-14 items-center gap-3 rounded-full bg-primary px-5 text-white shadow-xl transition hover:brightness-110 xl:right-8' =>
            'NO ES UN BOTON DE PAGINA: es el disparador flotante (FAB) que abre el indice del articulo, fijo en la esquina con `fixed`. Su forma -h-14 fuera de la escala 32/40px, `rounded-full`- es la de un FAB, no la de CoreAction; aplanarlo a la primitiva le quitaria la forma de disparador flotante, un cambio de silueta que este lote no pide',
    ],
    'views/partials/_tenant_qr.php' => [
        'inline-flex items-center justify-center gap-2 rounded-lg bg-slate-950 px-4 py-3 text-sm font-semibold text-white hover:bg-slate-800' =>
            'NEGRO A PROPOSITO: es el enlace de descarga de Google Play, junto a sus hermanos "App para Windows"/"macOS" que si usan la primitiva secondary. La insignia de tienda de apps es convencionalmente oscura -mismo patron que "Descarga en App Store"- y pintarla de azul de marca la haria parecer una accion nativa del CRM en vez de un enlace a una tienda externa',
    ],
];

foreach ($declaredExceptionsPhase3 as $path => $entries) {
    $declaredExceptions[$path] = array_merge($declaredExceptions[$path] ?? [], $entries);
}

/**
 * EXCEPCIONES DE LA FORMA D — alias de piel heredada sin primitiva.
 *
 * Mismo formato: ruta => [fragmento literal normalizado => motivo].
 */
$declaredAliasExceptions = [];

/*
 * EL CRITERIO NO VIVE AQUI. Las cuatro guardas de esta serie compartian la
 * misma lectura del marcado y la misma deteccion copiada cuatro veces; ahora
 * vive una sola vez en `tests/lib/ui_handwritten_criteria.php` y la consumen
 * tambien las otras tres guardas y `scripts/audit_module_ui_primitives.php`,
 * el informe por modulo. Lo que queda en este fichero es lo que SOLO es de
 * esta guarda: el ambito, las excepciones declaradas y las afirmaciones.
 */

/** Los nombres que tienen -o tenian- piel propia en la hoja escrita a mano. */
$legacySkinAliasPattern = ui_guard_button_legacy_alias_pattern();

/** Un atributo `class` que ya pasa por la primitiva. */
$adoptsPrimitivePattern = ui_guard_button_adopts_pattern();

/** Qué elementos se miran como botones. */
$isButtonElement = static fn (string $tag): bool => ui_guard_is_button_element($tag);

/** Forma A: la variante que el marcado ya declara, o null si eso no es un botón. */
$handWrittenVariant = static fn (string $classValue, string $tag): ?string
    => ui_guard_handwritten_variant($classValue, $tag);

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
$classPattern = ui_guard_class_pattern();

$offenders = [];
$variantCount = [];
$tokenOffenders = [];
$aliasOffenders = [];
$aliasSeen = 0;
$aliasExceptionsSeen = [];
$exceptionsSeen = [];
$seenCount = 0;

foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    if ($contents === '') {
        continue;
    }
    $allowed = $declaredExceptions[$relative] ?? [];

    if (preg_match_all($tagPattern, $contents, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
        continue;
    }
    foreach ($matches as $set) {
        $tag = strtolower($set[1][0]);
        $attributes = $set[2][0];
        if (preg_match($classPattern, $attributes, $classMatch) !== 1) {
            continue;
        }
        $classValue = ($classMatch[1] ?? '') !== '' ? $classMatch[1] : ($classMatch[2] ?? '');
        $normalized = trim((string) preg_replace('/\s+/', ' ', $classValue));
        $line = substr_count(substr($contents, 0, $set[0][1]), "\n") + 1;

        // B) el token de botón, escrito a mano en una vista.
        if (str_contains($classValue, '--ds-component-button-')) {
            $tokenOffenders[] = $relative . ':' . $line . ' ' . $normalized;
        }

        // D) alias de piel heredada sin primitiva. Se mira el atributo EN CRUDO,
        // sin quitar las islas PHP: la adopción llega precisamente por una isla.
        if ($isButtonElement($tag) && preg_match($legacySkinAliasPattern, $classValue) === 1) {
            $aliasSeen++;
            if (preg_match($adoptsPrimitivePattern, $classValue) !== 1) {
                $allowedAlias = $declaredAliasExceptions[$relative] ?? [];
                if (isset($allowedAlias[$normalized])) {
                    $aliasExceptionsSeen[$relative][$normalized] = true;
                } else {
                    $aliasOffenders[] = $relative . ':' . $line . ' <' . $tag . '> ' . $normalized;
                }
            }
        }

        // A) pintura de variante literal.
        $variant = $handWrittenVariant($classValue, $tag);
        if ($variant === null || ($variant !== 'primary' && !$isButtonElement($tag))) {
            continue;
        }
        $seenCount++;
        $variantCount[$variant] = ($variantCount[$variant] ?? 0) + 1;
        if (isset($allowed[$normalized])) {
            $exceptionsSeen[$relative][$normalized] = true;
            continue;
        }
        $offenders[] = $relative . ':' . $line . ' <' . $tag . '> [' . $variant . '] ' . $normalized;
    }
}

ksort($variantCount);
$assert(
    $offenders === [],
    'Ninguna superficie migrada pinta a mano un botón de ninguna de las cuatro variantes.'
        . ($offenders === []
            ? ''
            : ' Encontrados ' . count($offenders) . ': ' . implode(' | ', array_slice($offenders, 0, 25))
                . (count($offenders) > 25 ? ' …' : '')),
);

$assert(
    $aliasOffenders === [],
    'Ningún botón con un alias de piel heredada (`core-action--*`, `core-pines-modal__*-action`) se salta la primitiva.'
        . ($aliasOffenders === []
            ? ' Vistos ' . $aliasSeen . ', todos delegan.'
            : ' Encontrados ' . count($aliasOffenders) . ' de ' . $aliasSeen . ': '
                . implode(' | ', array_slice($aliasOffenders, 0, 25))
                . (count($aliasOffenders) > 25 ? ' …' : '')),
);

// Una guarda que sólo prohíbe se satisface borrando los botones: se exige que
// el detector siga VIENDO los alias, no sólo que no encuentre infractores.
$assert(
    $aliasSeen >= 50,
    "El detector ve los botones con alias de piel heredada: {$aliasSeen} (mínimo exigido: 50)."
);

foreach ($declaredAliasExceptions as $path => $entries) {
    foreach ($entries as $fragment => $reason) {
        $assert(
            isset($aliasExceptionsSeen[$path][$fragment]),
            'La excepción de alias declarada sigue presente: ' . $path . ' :: ' . substr($reason, 0, 90) . '…'
        );
    }
}

$assert(
    $tokenOffenders === [],
    'Ninguna vista escribe `--ds-component-button-*` en un atributo class: ese token sólo se decide en helpers.php.'
        . ($tokenOffenders === [] ? '' : ' Encontrados: ' . implode(' | ', array_slice($tokenOffenders, 0, 10))),
);

/* -------------------------------------------------------------------------
 * La primitiva SE USA de verdad.
 *
 * Una guarda que sólo prohíbe puede quedar satisfecha borrando los botones.
 * Se exige además una adopción real, del orden de la que dejó este lote.
 * ---------------------------------------------------------------------- */

$adopted = 0;
$adoptedFiles = [];
foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    $hits = preg_match_all('/\bui_button_classes\s*\(/', $contents);
    if ($hits > 0) {
        $adopted += $hits;
        $adoptedFiles[] = $relative;
    }
}
$assert(
    $adopted >= 550,
    "La primitiva se usa de verdad: {$adopted} llamadas en " . count($adoptedFiles) . ' ficheros (mínimo exigido: 550).'
);

/* -------------------------------------------------------------------------
 * FORMA C: la primitiva es PHP y dentro de un <script> tiene que resolverla PHP.
 * ---------------------------------------------------------------------- */

/** Tramos [inicio, fin] del fuente que son HTML crudo dentro de un <script>. */
$rawScriptRanges = static function (string $source): array {
    $tokens = @token_get_all($source);
    if (!is_array($tokens)) {
        return [];
    }
    $ranges = [];
    $inScript = false;
    $offset = 0;
    foreach ($tokens as $token) {
        $text = is_array($token) ? $token[1] : $token;
        if (is_array($token) && $token[0] === T_INLINE_HTML) {
            $cursor = 0;
            while (true) {
                if (!$inScript) {
                    $open = stripos($text, '<script', $cursor);
                    if ($open === false) {
                        break;
                    }
                    $gt = strpos($text, '>', $open);
                    if ($gt === false) {
                        break;
                    }
                    $inScript = true;
                    $cursor = $gt + 1;
                    continue;
                }
                $close = stripos($text, '</script', $cursor);
                $end = $close === false ? strlen($text) : $close;
                if ($end > $cursor) {
                    $ranges[] = [$offset + $cursor, $offset + $end];
                }
                if ($close === false) {
                    break;
                }
                $inScript = false;
                $cursor = $close + 8;
            }
        }
        $offset += strlen($text);
    }
    return $ranges;
};

$lineOf = static function (string $source, int $position): int {
    return substr_count(substr($source, 0, $position), "\n") + 1;
};

$unresolvedInScript = [];
foreach ($files as $absolute) {
    if (!str_ends_with($absolute, '.php')) {
        continue;
    }
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $source = (string) file_get_contents($absolute);
    if ($source === '') {
        continue;
    }
    foreach ($rawScriptRanges($source) as [$from, $to]) {
        $chunk = substr($source, $from, $to - $from);
        if (preg_match_all('/\bui_button_[a-z_]*\s*\(/', $chunk, $matches, PREG_OFFSET_CAPTURE) === 0) {
            continue;
        }
        foreach ($matches[0] as $match) {
            $unresolvedInScript[] = $relative . ':' . $lineOf($source, $from + $match[1]) . ' ' . trim($match[0]) . ')';
        }
    }
}

$assert(
    $unresolvedInScript === [],
    'Ninguna llamada a la primitiva de botón viaja sin resolver dentro de un <script>.'
        . ($unresolvedInScript === [] ? '' : ' Encontradas: ' . implode(' | ', $unresolvedInScript)),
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

/* -------------------------------------------------------------------------
 * La primitiva sigue siendo el único sitio donde se decide la piel del botón.
 * ---------------------------------------------------------------------- */

$helpers = (string) file_get_contents($baseDir . '/helpers.php');

$assert(
    str_contains($helpers, 'function ui_button_classes(')
        && str_contains($helpers, 'function ui_button_variant_classes(')
        && str_contains($helpers, 'function ui_button_heights(')
        && str_contains($helpers, 'function ui_button_variant(')
        && str_contains($helpers, 'function ui_button_size('),
    'helpers.php publica la primitiva completa: clases, variantes, escala de altura y normalizadores.'
);

// Se mira el CÓDIGO, no los comentarios: la documentación de la primitiva
// explica precisamente de qué dialecto viene, y nombrarlo no es reintroducirlo.
$helpersCode = '';
foreach ((array) @token_get_all($helpers) as $token) {
    if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
        continue;
    }
    $helpersCode .= is_array($token) ? $token[1] : $token;
}

$assert(
    !preg_match('#\bbg-tertiary\b#', $helpersCode),
    'La primitiva no reintroduce `bg-tertiary`: el color sale de los tokens component.button.*.'
);

$assert(
    !preg_match('#\bbg-(?:slate|gray|zinc|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}\b#', $helpersCode),
    'La primitiva no usa matices de la paleta de Tailwind: el color sale de los tokens del tema.'
);

echo PHP_EOL . 'Vistos por variante: ' . json_encode($variantCount) . ' (excepciones declaradas incluidas).' . PHP_EOL;
echo ($failures === 0
    ? 'OK: un solo botón por variante, y se escribe desde la primitiva.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
