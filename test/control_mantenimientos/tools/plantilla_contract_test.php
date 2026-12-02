<?php

declare(strict_types=1);

/**
 * Trinquete del esqueleto de modulo.
 *
 * ---------------------------------------------------------------------------
 * POR QUE EXISTE ESTE FICHERO Y NO BASTA CON `composer test:ui`
 * ---------------------------------------------------------------------------
 * Las cuatro guardas del core -boton, insignia, seleccionado y campo- recorren
 * `views`, `src`, `mounts` y `assets/js`. NO recorren `modules/`: la guarda del
 * campo lo dice explicitamente ("`modules/` no falla la guarda: se recorre en
 * MODO INFORMATIVO") y las otras tres declaran `modules/` fuera de ambito
 * porque las verticales externas tienen su propio ciclo.
 *
 * Consecuencia directa: un esqueleto que vive en `modules/control_mantenimientos/` puede
 * pudrirse -que alguien le escriba un campo a mano, o le pinte un boton con la
 * paleta de Tailwind- sin que ninguna guarda del repositorio se entere. Y un
 * ejemplo canonico podrido es peor que no tener ejemplo: lo que se copia de
 * verdad no es un documento, es el modulo que uno tiene al lado.
 *
 * Asi que el esqueleto trae su propio trinquete. Es ESTRICTO, no informativo:
 * sobre 4 ficheros de marcado se puede exigir el 100% de adopcion, que es
 * justo lo que no se puede exigir sobre los 544 ficheros del resto.
 *
 * Ejecutar:  php modules/control_mantenimientos/tools/plantilla_contract_test.php
 *            php modules/control_mantenimientos/tools/plantilla_contract_test.php modules/modulo-prueba
 *
 * Si algun dia `modules/control_mantenimientos` entra en el `$scanRoots` de las guardas del
 * core, este fichero sigue valiendo: cubre ademas el manifiesto y el contrato
 * del gestor de modulos, que ninguna guarda de UI mira.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ACEPTA UN MODULO COMO ARGUMENTO
 * ---------------------------------------------------------------------------
 * En `modules/` hay DOS referencias: `control_mantenimientos` -como se escribe un modulo
 * hoy- y `modulo-prueba` -que puede declarar un modulo-. Dos referencias son
 * dos sitios donde la piel puede pudrirse por separado, que es exactamente la
 * divergencia que esta serie retira. Con el trinquete parametrizado el suelo es
 * UNO SOLO y las dos lo pisan; escribir un segundo trinquete habria sido
 * duplicar la vara de medir.
 */

$moduloDir = isset($argv[1]) && trim((string) $argv[1]) !== ''
    ? (realpath(trim((string) $argv[1])) ?: '')
    : dirname(__DIR__);
if ($moduloDir === '' || !is_dir($moduloDir)) {
    fwrite(STDERR, 'No existe el modulo indicado: ' . (string) ($argv[1] ?? '') . PHP_EOL);
    exit(1);
}
$moduloDir = rtrim($moduloDir, DIRECTORY_SEPARATOR);
$moduloSlugDir = basename($moduloDir);
$raizDir = dirname($moduloDir, 2);
echo '=== Trinquete sobre `modules/' . $moduloSlugDir . '` ===' . PHP_EOL;

$fallos = 0;
$afirmar = static function (bool $condicion, string $mensaje) use (&$fallos): void {
    echo ($condicion ? '[PASS] ' : '[FAIL] ') . $mensaje . PHP_EOL;
    if (!$condicion) {
        $fallos++;
    }
};

/* -------------------------------------------------------------------------
 * Ficheros vigilados. `tools/` queda fuera a proposito: este fichero contiene
 * literalmente las cadenas que prohibe, y mirarse a si mismo daria rojo
 * siempre.
 * ---------------------------------------------------------------------- */
$vigilados = [];
$iterador = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($moduloDir, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterador as $fichero) {
    if (!$fichero instanceof SplFileInfo || !$fichero->isFile()) {
        continue;
    }
    $ruta = $fichero->getPathname();
    $relativa = ltrim(str_replace($moduloDir, '', $ruta), DIRECTORY_SEPARATOR);
    $relativa = str_replace(DIRECTORY_SEPARATOR, '/', $relativa);
    if (str_starts_with($relativa, 'tools/')) {
        continue;
    }
    /*
     * `public/` queda FUERA, y no por comodidad: un endpoint publico es un
     * documento HTML completo servido por su alias, sin el shell staff, sin
     * Theme V2 y sin la hoja compilada de Tailwind. Ahi las primitivas no
     * tienen donde apoyarse -sus clases no existen en esa pagina- y exigirlas
     * seria pedir marcado que no se pinta. Lo que SI se le exige a `public/`
     * vive en `modules/EXTERNAL_DEV_GUIDE.md`: metodo, `Same-Origin` en
     * mutaciones y bootstrap propio.
     */
    if (str_starts_with($relativa, 'public/')) {
        continue;
    }
    if (strtolower($fichero->getExtension()) === 'php') {
        $vigilados[$relativa] = (string) file_get_contents($ruta);
    }
}
ksort($vigilados);
$afirmar($vigilados !== [], 'El trinquete encuentra los ficheros PHP del esqueleto (' . count($vigilados) . ').');

/**
 * MISMO CODIGO, SIN COMENTARIOS.
 *
 * Los detectores miran esta version. Un comentario que EXPLICA lo que no hay
 * que escribir -"no pongas `bg-amber-100`", "una primitiva suelta dentro de un
 * `<script>` muere"- contiene por fuerza las cadenas prohibidas, y sobre el
 * fuente crudo el trinquete se dispararia contra su propia documentacion. Se
 * usa `token_get_all()` y no una expresion regular porque un `//` dentro de una
 * URL o un `/*` dentro de una cadena no son comentarios.
 *
 * El recuento de retornos de carro si mira el fuente crudo: ahi el comentario
 * cuenta igual que el codigo.
 *
 * @var array<string, string>
 */
$codigo = [];
foreach ($vigilados as $relativa => $fuente) {
    $limpio = '';
    foreach (token_get_all($fuente) as $token) {
        if (is_array($token)) {
            $limpio .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
                ? str_repeat("\n", substr_count($token[1], "\n"))
                : $token[1];
            continue;
        }
        $limpio .= $token;
    }
    $codigo[$relativa] = $limpio;
}

/**
 * Neutraliza los `>` que viven DENTRO de una isla PHP. Sin esto, la etiqueta
 * se corta antes de la llamada a la primitiva y el detector daria rojo sobre
 * marcado ya migrado: la adopcion llega precisamente por una isla.
 */
$neutralizar = static function (string $fuente): string {
    return (string) preg_replace_callback(
        '#<\?php.*?\?>#s',
        static fn (array $m): string => str_replace('>', "\x01", $m[0]),
        $fuente
    );
};
$restaurar = static fn (string $texto): string => str_replace("\x01", '>', $texto);

/* -------------------------------------------------------------------------
 * A) CAMPOS. Todo control visible pasa por `ui_field_classes()`.
 *
 * Un `type="hidden"` no se ve y queda fuera. Un campo SIN atributo `class`
 * cuenta como infractor, igual que en la guarda del core: su piel entera se la
 * pone la regla global de `theme-runtime-v2.css`, y esta tan fuera de la
 * primitiva como los demas.
 * ---------------------------------------------------------------------- */
/*
 * SE USA LA MISMA EXPRESION QUE LA GUARDA DEL CORE, letra por letra. No es
 * duplicacion por comodidad: si el esqueleto pasara con un detector mas
 * permisivo que el del core, el dia que `modules/control_mantenimientos` entre en el
 * `$scanRoots` de `tests/ui_field_handwritten_guard_test.php` la guarda del
 * core fallaria sobre el ejemplo canonico.
 *
 * La expresion corta la etiqueta en el primer `>` QUE NO ESTE ENTRE COMILLAS.
 * Consecuencia practica que ha costado un falso negativo: una isla PHP suelta
 * -`<?php echo $activo ? 'checked' : ''; ?>`- termina en `?>`, y si va ANTES
 * del atributo `class`, el `class` queda fuera del trozo leido y el campo se
 * cuenta como escrito a mano aunque llame a la primitiva. `class` primero.
 */
$patronEtiqueta = '#<(input|textarea|select)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#si';
$patronClase = '#\bclass=(?:"([^"]*)"|\'([^\']*)\')#s';
$patronTipo = '#\btype=(?:"([^"]*)"|\'([^\']*)\')#i';
$patronAdopta = '#(?:\bui_field_classes\s*\(|(?:^|\s)ui-field(?:\s|$))#';

$camposAMano = [];
$camposMigrados = 0;
foreach ($codigo as $relativa => $fuente) {
    if (preg_match_all($patronEtiqueta, $fuente, $m, PREG_SET_ORDER) < 1) {
        continue;
    }
    foreach ($m as $juego) {
        $atributos = (string) $juego[2];
        if (preg_match($patronTipo, $atributos, $tipoM) === 1) {
            $tipo = strtolower(($tipoM[1] ?? '') !== '' ? $tipoM[1] : ($tipoM[2] ?? ''));
            if ($tipo === 'hidden') {
                continue;
            }
        }
        $clase = '';
        if (preg_match($patronClase, $atributos, $claseM) === 1) {
            $clase = ($claseM[1] ?? '') !== '' ? $claseM[1] : ($claseM[2] ?? '');
        }
        if (preg_match($patronAdopta, $clase) === 1) {
            $camposMigrados++;
            continue;
        }
        $camposAMano[] = $relativa . ': ' . preg_replace('#\s+#', ' ', substr((string) $juego[0], 0, 130));
    }
}
$afirmar($camposMigrados > 0, "El esqueleto tiene campos que consumen la primitiva (obtenido: {$camposMigrados}).");
$afirmar(
    $camposAMano === [],
    'NINGUN campo visible del esqueleto se escribe a mano.'
        . ($camposAMano === [] ? '' : "\n        - " . implode("\n        - ", $camposAMano))
);

/* -------------------------------------------------------------------------
 * B) BOTONES. Todo `<button>` y todo `<a>` con forma de boton pasa por
 *    `ui_button_classes()`.
 *
 * Un `<a>` se cuenta como boton cuando declara `inline-flex`: en este
 * esqueleto los unicos enlaces con esa disposicion son acciones y pestanas, y
 * las pestanas tienen su propia primitiva.
 * ---------------------------------------------------------------------- */
$botonesAMano = [];
$botonesMigrados = 0;
foreach ($codigo as $relativa => $fuente) {
    $limpio = $neutralizar($fuente);
    if (preg_match_all('#<(?:button|a)\b[^>]*>#si', $limpio, $m) < 1) {
        continue;
    }
    foreach ($m[0] as $etiqueta) {
        $esEnlace = stripos($etiqueta, '<a') === 0;
        if ($esEnlace && !str_contains($etiqueta, 'inline-flex')) {
            continue;
        }
        $pasa = str_contains($etiqueta, 'ui_button_classes(')
            || str_contains($etiqueta, 'ui-btn')
            || str_contains($etiqueta, 'ui_selectable_classes(')
            || str_contains($etiqueta, 'ui-selectable');
        if ($pasa) {
            $botonesMigrados++;
            continue;
        }
        $botonesAMano[] = $relativa . ': ' . preg_replace('#\s+#', ' ', substr($restaurar($etiqueta), 0, 130));
    }
}
$afirmar($botonesMigrados > 0, "El esqueleto tiene acciones que consumen una primitiva (obtenido: {$botonesMigrados}).");
$afirmar(
    $botonesAMano === [],
    'NINGUNA accion del esqueleto se pinta a mano.'
        . ($botonesAMano === [] ? '' : "\n        - " . implode("\n        - ", $botonesAMano))
);

/* -------------------------------------------------------------------------
 * C) SELECCIONADO. El gancho, el accionador y la PISTA van juntos.
 *
 * `segment` marca lo activo elevandolo sobre un contenedor hundido. Sin
 * `ui-selectable-track` en el contenedor la barra es blanco sobre blanco: se
 * ve migrada y no se distingue nada, sin ningun error.
 * ---------------------------------------------------------------------- */
$conSelectable = [];
foreach ($codigo as $relativa => $fuente) {
    if (str_contains($fuente, 'ui_selectable_classes(')) {
        $conSelectable[$relativa] = $fuente;
    }
}
$afirmar($conSelectable !== [], 'El esqueleto usa la primitiva de seleccionado en alguna barra.');
foreach ($conSelectable as $relativa => $fuente) {
    $afirmar(
        str_contains($fuente, "ui_selectable_classes('segment')") ? str_contains($fuente, 'ui-selectable-track') : true,
        $relativa . ': una barra `segment` declara su pista con `ui-selectable-track`.'
    );
    $afirmar(
        str_contains($fuente, 'ui_selected_attribute('),
        $relativa . ': el estado se acciona con `ui_selected_attribute()`, no con un ternario de piel.'
    );
}

/* -------------------------------------------------------------------------
 * D) PALETA. Ni un matiz de Tailwind en todo el esqueleto.
 *
 * El color sale de los tokens de Theme V2. Un `bg-slate-100` escrito a mano no
 * cambia cuando cambia el tema, y es exactamente el dialecto que hace que un
 * modulo se lea como otro producto.
 * ---------------------------------------------------------------------- */
$matices = 'slate|gray|zinc|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';
$paletaSuelta = [];
foreach ($codigo as $relativa => $fuente) {
    if (preg_match_all('#\b(?:bg|text|border|ring|from|via|to|fill|stroke|divide|accent|outline)-(?:' . $matices . ')-\d{2,3}\b#', $fuente, $m) >= 1) {
        foreach (array_unique($m[0]) as $hallazgo) {
            $paletaSuelta[] = $relativa . ': ' . $hallazgo;
        }
    }
}
$afirmar(
    $paletaSuelta === [],
    'NINGUN matiz de la paleta de Tailwind aparece en el esqueleto.'
        . ($paletaSuelta === [] ? '' : "\n        - " . implode("\n        - ", $paletaSuelta))
);

/* -------------------------------------------------------------------------
 * E) INTERPOLACION. Una clase compuesta a trozos no la extrae Tailwind.
 *
 * `'bg-' . $tono` no existe en la hoja compilada: el elemento se queda SIN
 * piel y no hay ningun error. Tampoco se puede auditar con `rg` ni con una
 * guarda. El tono va entero o va como token.
 * ---------------------------------------------------------------------- */
$interpoladas = [];
foreach ($codigo as $relativa => $fuente) {
    if (preg_match_all('#\b(?:bg|text|border|ring|from|via|to|fill|stroke)-(?:\{\$|\$|\'\s*\.|"\s*\.)#', $fuente, $m) >= 1) {
        foreach (array_unique($m[0]) as $hallazgo) {
            $interpoladas[] = $relativa . ': ' . $hallazgo;
        }
    }
}
$afirmar(
    $interpoladas === [],
    'NINGUNA clase se compone por interpolacion.'
        . ($interpoladas === [] ? '' : "\n        - " . implode("\n        - ", $interpoladas))
);

/* -------------------------------------------------------------------------
 * F) PRIMITIVA DENTRO DE UN `<script>` SIN IMPRIMIR.
 *
 * `ui_button_classes('primary')` suelto dentro de un `<script>` no es PHP: el
 * navegador lo lee como una funcion de JavaScript que no existe y el bloque
 * ENTERO muere con un `ReferenceError`. No hay error de PHP ni pagina en
 * blanco; simplemente deja de funcionar todo lo que venia despues. Es lo que
 * tumbo el calendario.
 * ---------------------------------------------------------------------- */
$primitivas = ['ui_button_classes(', 'ui_field_classes(', 'ui_badge_classes(', 'ui_selectable_classes(', 'ui_render_badge(', 'ui_field_label_classes(', 'ui_field_help_classes(', 'ui_selected_attribute('];
$sinImprimir = [];
foreach ($codigo as $relativa => $fuente) {
    if (preg_match_all('#<script\b[^>]*>(.*?)</script>#si', $fuente, $m) < 1) {
        continue;
    }
    foreach ($m[1] as $cuerpo) {
        $sinIslas = (string) preg_replace('#<\?php.*?\?>#s', '', $cuerpo);
        $sinIslas = (string) preg_replace('#<\?=.*?\?>#s', '', $sinIslas);
        foreach ($primitivas as $primitiva) {
            if (str_contains($sinIslas, $primitiva)) {
                $sinImprimir[] = $relativa . ': `' . $primitiva . '` dentro de un <script> sin isla PHP';
            }
        }
    }
}
$afirmar(
    $sinImprimir === [],
    'NINGUNA primitiva se invoca dentro de un `<script>` sin imprimirla.'
        . ($sinImprimir === [] ? '' : "\n        - " . implode("\n        - ", $sinImprimir))
);

/* -------------------------------------------------------------------------
 * G) SUELO DE ADOPCION. El esqueleto no puede degradarse a modulo comun.
 * ---------------------------------------------------------------------- */
/*
 * El suelo COMUN lo pisan las dos referencias. El suelo PROPIO recoge lo que
 * cada una existe para demostrar y la otra no: `control_mantenimientos` es el unico sitio
 * donde vive el compositor CoreList v2 y el formulario declarativo completo;
 * `modulo-prueba` es el unico que recorre mounts, hooks IA y endpoints
 * publicos. Exigirle a una lo de la otra las volveria el mismo fichero, que es
 * justo lo que no queremos.
 */
$todoElCodigo = implode("\n", $codigo);
$sueloComun = [
    'views/partials/module_hero.php' => 'la cabecera sale de CoreHero',
    'ui_field_classes(' => 'hay al menos un campo con la primitiva',
    'ui_button_classes(' => 'hay al menos un boton con la primitiva',
    'ui_render_badge(' => 'hay al menos una insignia con la primitiva',
    'ui_selectable_classes(' => 'hay al menos un seleccionable con la primitiva',
    'ui_selected_attribute(' => 'el estado del seleccionable se acciona por atributo',
];
$sueloPropio = [
    'control_mantenimientos' => [
        'core_list_complete.php' => 'el listado sale del compositor CoreList v2',
        'core_form_field.php' => 'hay al menos un formulario declarativo CoreForm',
        'core_action.php' => 'hay al menos una accion declarativa CoreAction',
        "contractVersion: 'v2'" => 'el listado declara el contrato v2 completo',
    ],
    'modulo-prueba' => [
        'core_notify(' => 'la notificacion usa el canal comun del CRM',
        'ui_field_label_classes(' => 'la etiqueta del campo tambien sale de la primitiva',
        'ui_field_help_classes(' => 'la nota de ayuda tambien sale de la primitiva',
    ],
];
foreach (array_merge($sueloComun, $sueloPropio[$moduloSlugDir] ?? []) as $marca => $porque) {
    $afirmar(str_contains($todoElCodigo, $marca), 'Suelo de adopcion: ' . $porque . " (`{$marca}`).");
}

/* -------------------------------------------------------------------------
 * H) FINALES DE LINEA. El repositorio mezcla CRLF y LF sin `.gitattributes`.
 * ---------------------------------------------------------------------- */
$conCr = [];
foreach ($vigilados as $relativa => $fuente) {
    if (str_contains($fuente, "\r")) {
        $conCr[] = $relativa;
    }
}
$afirmar($conCr === [], 'Ningun fichero del esqueleto trae retornos de carro.' . ($conCr === [] ? '' : ' -> ' . implode(', ', $conCr)));

/* -------------------------------------------------------------------------
 * I) MANIFIESTO. Las reglas que aplica `GestorModulos` de verdad.
 *
 * Se comprueban por TEXTO, sin instanciar el gestor: `new GestorModulos(...)`
 * reconcilia el registro completo y escribe en disco y en base de datos.
 * Un contrato se verifica leyendo, no ejecutando el instalador.
 * ---------------------------------------------------------------------- */
$manifiestoRuta = $moduloDir . '/manifest.json';
$afirmar(is_file($manifiestoRuta), 'El modulo declara `manifest.json`.');
$manifiesto = is_file($manifiestoRuta) ? json_decode((string) file_get_contents($manifiestoRuta), true) : null;
$afirmar(is_array($manifiesto), 'El manifiesto es JSON valido y decodifica a un array.');

if (is_array($manifiesto)) {
    $slug = strtolower(trim((string) ($manifiesto['slug'] ?? '')));
    $afirmar(
        preg_match('/^[a-z0-9_]+$/', $slug) === 1,
        "El slug cumple `/^[a-z0-9_]+$/` -sin guiones ni mayusculas- (obtenido: `{$slug}`)."
    );

    $vistas = is_array($manifiesto['views'] ?? null) ? $manifiesto['views'] : [];
    $afirmar($vistas !== [], 'El manifiesto declara al menos una vista: sin ninguna valida, el modulo entero desaparece del CRM.');

    $idsVista = [];
    foreach ($vistas as $vista) {
        $id = strtolower(trim((string) ($vista['id'] ?? '')));
        $idsVista[$id] = true;
        /*
         * El manifiesto acepta `[a-z0-9_]` pero `router.php` valida el
         * parametro `view` con `/^[a-z_]+$/`: un id con digitos entra en el
         * sidebar y devuelve HTTP 400 en cada peticion. El esqueleto se ajusta
         * a la regla ESTRICTA, que es la que decide si la vista se puede abrir.
         */
        $afirmar(
            preg_match('/^[a-z_]+$/', $id) === 1,
            "La vista `{$id}` cumple la regla estricta del router `/^[a-z_]+$/` (sin digitos)."
        );
        $fichero = trim((string) ($vista['file'] ?? ''));
        $afirmar(
            $fichero !== '' && is_file($moduloDir . '/views/' . $fichero),
            "La vista `{$id}` apunta a `views/{$fichero}`, que existe."
        );
        $permisos = $vista['permissions'] ?? null;
        $afirmar(
            is_array($permisos) && count($permisos) > 0,
            "La vista `{$id}` declara permisos: una lista vacia descarta la vista entera, en silencio."
        );
        foreach (is_array($permisos) ? $permisos : [] as $permiso) {
            $afirmar(
                preg_match('/^[a-z_]+$/', (string) $permiso) === 1,
                "El permiso `{$permiso}` de `{$id}` cumple `/^[a-z_]+$/`."
            );
        }
    }

    foreach (is_array($manifiesto['actions'] ?? null) ? $manifiesto['actions'] : [] as $accion) {
        $id = strtolower(trim((string) ($accion['id'] ?? '')));
        $vista = strtolower(trim((string) ($accion['view'] ?? '')));
        $fichero = trim((string) ($accion['file'] ?? ''));
        $permiso = strtolower(trim((string) ($accion['permission'] ?? '')));
        $afirmar(isset($idsVista[$vista]), "La accion `{$id}` cuelga de la vista declarada `{$vista}`.");
        $afirmar(is_file($moduloDir . '/actions/' . $fichero), "La accion `{$id}` apunta a `actions/{$fichero}`, que existe.");
        /*
         * La clave de permiso se valida en el manifiesto con `[a-z0-9_]`, pero
         * el sembrado de `module_group_permissions` filtra con `[a-z_]`: una
         * clave con digitos nunca recibe fila y el permiso queda denegado para
         * siempre a cualquier grupo no administrador.
         */
        $afirmar(
            preg_match('/^[a-z_]+\.[a-z_]+$/', $permiso) === 1,
            "El permiso `{$permiso}` de la accion `{$id}` cumple la regla del sembrado `/^[a-z_]+\\.[a-z_]+$/`."
        );
        $metodos = is_array($accion['methods'] ?? null) ? $accion['methods'] : [];
        $afirmar($metodos !== [], "La accion `{$id}` declara metodos HTTP.");
    }

    foreach (is_array($manifiesto['mounts'] ?? null) ? $manifiesto['mounts'] : [] as $montaje) {
        $id = strtolower(trim((string) ($montaje['id'] ?? '')));
        $punto = strtolower(trim((string) ($montaje['point'] ?? '')));
        $fichero = trim((string) ($montaje['file'] ?? ''));
        $afirmar(
            preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)+$/', $punto) === 1,
            "El punto de montaje `{$punto}` lleva al menos un punto, como exige el gestor."
        );
        $afirmar(is_file($moduloDir . '/mounts/' . $fichero), "El montaje `{$id}` apunta a `mounts/{$fichero}`, que existe.");
    }

    /*
     * `instalarModulo()` ejecuta el script de instalacion en modo ESTRICTO:
     * si falta el del driver en uso, el modulo no se instala. Por eso las dos
     * variantes se mantienen a la vez.
     */
    foreach (['install_sql_mysql', 'install_sql_sqlite', 'uninstall_sql_mysql', 'uninstall_sql_sqlite'] as $clave) {
        $ruta = trim((string) ($manifiesto[$clave] ?? ''));
        $afirmar(
            $ruta !== '' && is_file($moduloDir . '/' . $ruta),
            "El manifiesto declara `{$clave}` y el fichero existe: sin el, la instalacion aborta en ese motor."
        );
    }

    /*
     * `clickup_show` NO viaja: `normalizarManifestExterno()` no lo copia al
     * manifiesto normalizado, asi que en un modulo externo es codigo muerto.
     * El esqueleto no lo declara para no ensenar un no-op.
     */
    $afirmar(
        !array_key_exists('clickup_show', $manifiesto),
        'El esqueleto no declara `clickup_show`: el gestor lo descarta en modulos externos y seria un no-op.'
    );
}

/* -------------------------------------------------------------------------
 * J) Las primitivas que el esqueleto consume siguen existiendo en el core.
 * ---------------------------------------------------------------------- */
$helpers = (string) @file_get_contents($raizDir . '/helpers.php');
$afirmar($helpers !== '', 'El trinquete localiza `helpers.php` en la raiz del proyecto.');
foreach (['ui_field_classes', 'ui_field_label_classes', 'ui_field_help_classes', 'ui_button_classes', 'ui_badge_classes', 'ui_selectable_classes', 'ui_selected_attribute', 'ui_render_badge'] as $funcion) {
    $afirmar(
        str_contains($helpers, 'function ' . $funcion . '('),
        "La primitiva `{$funcion}()` sigue existiendo en `helpers.php`."
    );
}
foreach (['views/partials/module_hero.php', 'views/partials/core_list_complete.php', 'views/partials/core_form_field.php', 'views/partials/core_action.php'] as $partial) {
    $afirmar(is_file($raizDir . '/' . $partial), "El partial `{$partial}` sigue existiendo.");
}

echo PHP_EOL . ($fallos === 0 ? 'OK: el esqueleto cumple su propio contrato.' : "FALLOS: {$fallos}") . PHP_EOL;
exit($fallos === 0 ? 0 : 1);
