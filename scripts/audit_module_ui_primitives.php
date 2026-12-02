<?php

declare(strict_types=1);

/**
 * INFORME DE CONFORMIDAD DE UI POR MODULO.
 *
 * ---------------------------------------------------------------------------
 * QUE RESUELVE
 * ---------------------------------------------------------------------------
 * El core cerro su unificacion de UI: campo, boton, insignia y seleccionado se
 * escriben desde una primitiva y hay cuatro guardas de trinquete que impiden
 * la vuelta atras. `modules/` no entro en ese barrido: son paquetes con ciclo
 * propio, mantenidos por IAs que no leen el core.
 *
 * A esas IAs no se les puede pedir «adaptate a las primitivas» y esperar algo:
 * no es accionable. Esto si lo es -devuelve FICHERO Y LINEA de cada desvio,
 * con el mismo criterio que las guardas del core-.
 *
 * ---------------------------------------------------------------------------
 * POR QUE NO TIENE NI UNA EXPRESION REGULAR PROPIA
 * ---------------------------------------------------------------------------
 * Porque un informe con criterio propio es un SEGUNDO criterio, y dos criterios
 * divergen: es exactamente el defecto que esta serie lleva retirando del core.
 * El criterio -el recorrido, la lectura del marcado con sus cuatro cegueras
 * conocidas y cada clasificador- vive una sola vez en
 * `tests/lib/ui_handwritten_criteria.php`, extraido de las cuatro guardas SIN
 * tocarlo (las cuatro dan salida identica antes y despues). Este fichero solo
 * elige el ambito, agrupa y presenta.
 *
 * ---------------------------------------------------------------------------
 * EL INFORME NO ES UNA PUERTA; EL TRINQUETE SI
 * ---------------------------------------------------------------------------
 * En su modo informe SALE 0 aunque encuentre miles de desvios: un informe que
 * rompe la construccion de un tercero se desactiva el primer dia.
 *
 * `--linea-base` es el otro modo, y ese SI es una puerta. Compara la medida de
 * hoy contra `scripts/module_ui_primitives_baseline.json` y falla cuando un
 * paquete EMPEORA o cuando un paquete NUEVO trae un solo desvio. Nadie va a
 * migrar los 24.893 que hay; la puerta solo impide el 24.894.
 *
 * QUE SE COMPARA, Y POR QUE NO ES TIPO A TIPO. Se comparan DOS cifras por
 * paquete:
 *
 *   `total`  la suma de los siete tipos. Por total y no por tipo porque el
 *            trabajo de migracion CONVIERTE unos tipos en otros -sustituir
 *            diez insignias a mano por diez llamadas a la primitiva mueve diez
 *            desvios de `insignia` a cero, pero recolocar un chip como campo
 *            los mueve de `insignia` a `campo`-, y un trinquete por tipo se
 *            pondria rojo en mitad de una mejora. Eso es exactamente el muro
 *            que hace que la herramienta se desactive. El desglose por tipo se
 *            GRABA igual, porque es la evidencia que se lee; lo que no se hace
 *            es exigirlo casilla a casilla.
 *
 *   `roto`   `script` + `interpolacion`. Estos dos NO son estetica: son fallos
 *            vivos medidos en este arbol -una primitiva sin imprimir revienta
 *            el bloque entero con un `ReferenceError`, y una clase compuesta
 *            por interpolacion no llega a existir en el CSS y el elemento se
 *            rinde sin piel y sin ningun error-. Si solo se vigilara el total,
 *            un paquete podria cambiar un matiz de paleta por una
 *            interpolacion rota y pasar. Por eso llevan su propio techo.
 *
 * CUANDO UN PAQUETE MEJORA, LA LINEA BASE NO BAJA SOLA. Bajarla en cada
 * ejecucion es comodo y borra la evidencia: la mejora deja de verse en el
 * historial y, peor, una regresion posterior vuelve a caber bajo el techo
 * viejo sin que nadie la vea. Se avisa -aqui y en el validador- y se baja con
 * un gesto explicito. Es el mismo criterio que los cuatro trinquetes del core,
 * que imprimen «[NOTA] ... baja sus cifras en el inventario» y esperan la
 * mano.
 *
 * ---------------------------------------------------------------------------
 * USO
 * ---------------------------------------------------------------------------
 *   php scripts/audit_module_ui_primitives.php <slug>     un modulo, con detalle
 *   php scripts/audit_module_ui_primitives.php            resumen de todos
 *   php scripts/audit_module_ui_primitives.php --linea-base
 *                                                        la puerta: compara y falla
 *   php scripts/audit_module_ui_primitives.php --escribir-linea-base
 *                                                        graba la medida de hoy
 *
 *   --all       imprime TODAS las lineas, no solo las primeras de cada tipo
 *   --limit=N   cuantas lineas por tipo (por defecto 12)
 *   --strict    sale 1 si hay algun desvio (modo informe)
 *   --json      salida legible por maquina
 *   --modules=P otro arbol de paquetes (fixtures, paquete recien extraido)
 *   --base=P    otro fichero de linea base
 *   --motivo=T  obligatorio para SUBIR un techo al grabar la linea base
 */

$baseDir = dirname(__DIR__);
$criteria = $baseDir . '/tests/lib/ui_handwritten_criteria.php';
if (!is_file($criteria)) {
    fwrite(STDERR, "No se encuentra el criterio compartido en tests/lib/ui_handwritten_criteria.php.\n"
        . "Este informe NO tiene criterio propio a proposito: se ejecuta desde un arbol de desarrollo completo.\n");
    exit(2);
}
require_once $criteria;

/* -------------------------------------------------------------------------
 * Argumentos.
 * ---------------------------------------------------------------------- */

$slug = null;
$showAll = false;
$strict = false;
$asJson = false;
$limit = 8;
$fileLimit = 12;
$modoLineaBase = false;
$modoEscribirBase = false;
$modulesArg = null;
$baseArg = null;
$motivo = null;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--all') { $showAll = true; continue; }
    if ($arg === '--strict') { $strict = true; continue; }
    if ($arg === '--json') { $asJson = true; continue; }
    if ($arg === '--linea-base') { $modoLineaBase = true; continue; }
    if ($arg === '--escribir-linea-base') { $modoEscribirBase = true; continue; }
    if (str_starts_with($arg, '--limit=')) { $limit = max(1, (int) substr($arg, 8)); continue; }
    if (str_starts_with($arg, '--ficheros=')) { $fileLimit = max(1, (int) substr($arg, 11)); continue; }
    if (str_starts_with($arg, '--modules=')) { $modulesArg = substr($arg, 10); continue; }
    if (str_starts_with($arg, '--base=')) { $baseArg = substr($arg, 7); continue; }
    if (str_starts_with($arg, '--motivo=')) { $motivo = trim(substr($arg, 9)); continue; }
    if ($arg === '--help' || $arg === '-h') {
        echo "php scripts/audit_module_ui_primitives.php [slug] [--all] [--limit=N] [--ficheros=N] [--strict] [--json]\n";
        echo "php scripts/audit_module_ui_primitives.php --linea-base [--json]           compara contra la linea base y falla si empeora\n";
        echo "php scripts/audit_module_ui_primitives.php --escribir-linea-base [--motivo=...]  graba la medida de hoy\n";
        echo "  --modules=RUTA  otro arbol de paquetes    --base=RUTA  otro fichero de linea base\n";
        exit(0);
    }
    if (str_starts_with($arg, '-')) {
        fwrite(STDERR, "Opcion desconocida: {$arg}\n");
        exit(2);
    }
    $slug = $arg;
}

if ($modoLineaBase && $modoEscribirBase) {
    fwrite(STDERR, "`--linea-base` compara y `--escribir-linea-base` graba: no se piden a la vez.\n");
    exit(2);
}

/* -------------------------------------------------------------------------
 * Que se mira y como se llama cada desvio.
 *
 * El orden es el de la lectura: primero lo que rompe la pantalla, luego lo que
 * la deja fea. Cada tipo lleva la primitiva que lo cierra, porque un informe
 * que dice «esto esta mal» sin decir con que se arregla no es accionable.
 * ---------------------------------------------------------------------- */

$tipos = [
    'script' => [
        'titulo' => 'Llamada a una primitiva sin imprimir, dentro de un <script>',
        'porque' => 'La llamada viaja LITERAL al navegador y lanza `ReferenceError: ui_..._classes is not defined`. '
            . 'Eso no estropea un elemento: revienta el arranque del bloque entero. '
            . 'Arreglo: envolverla en su isla PHP, `<?php echo ui_..._classes(...); ?>`.',
    ],
    'interpolacion' => [
        'titulo' => 'Clase compuesta por interpolacion',
        'porque' => 'Tailwind 4 extrae leyendo el TEXTO del fichero. `bg-<?= $tono ?>-500` o `text-${tone}-600` no existen '
            . 'como texto en ningun sitio, asi que no se emite regla y el elemento se queda SIN esa piel y SIN ningun error: '
            . 'ni consola, ni fallo de compilacion. Arreglo: elegir la clase entera en PHP/JS, nunca componerla por trozos.',
    ],
    'campo' => [
        'titulo' => 'Campo de formulario escrito a mano',
        'porque' => 'Un `<input>` (salvo `type="hidden"` y `type="range"`), `<textarea>` o `<select>` cuyo `class` no pasa por '
            . '`ui_field_classes()` ni lleva `ui-field`. Un campo SIN `class` cuenta igual: su piel entera se la pone una '
            . 'regla global, no el modulo. Arreglo: `class="<?php echo s(ui_field_classes(\'text\')); ?>"`.',
    ],
    'boton' => [
        'titulo' => 'Boton escrito a mano',
        'porque' => 'El marcado ya declara una variante (relleno oscuro + texto claro, filete rojo, contorno neutro...) '
            . 'sin pasar por `ui_button_classes()`. Arreglo: `ui_button_classes(\'primary\'|\'secondary\'|\'danger\'|\'ghost\', \'sm\'|\'md\')`.',
    ],
    'insignia' => [
        'titulo' => 'Insignia escrita a mano',
        'porque' => 'Un `<span>` con geometria de pildora -radio, relleno y micro-tipografia- o una cadena que es solo '
            . 'paleta, sin pasar por `ui_badge_classes()` / `ui_badge_state_classes()`. No cuentan los controles, '
            . 'los tooltips ni los contenedores de bloque: el criterio los aparta, igual que en el core.',
    ],
    'seleccionado' => [
        'titulo' => 'Estado seleccionado pintado a mano',
        'porque' => 'Un ternario de PHP o de Alpine dentro de `class`, un `classList.toggle(...)` o un array '
            . '`activeClasses`/`active_class` que deciden la piel del elemento elegido. Arreglo: `ui_selectable_classes()` '
            . 'mas `ui_selected_attribute()`, que ademas pone el `aria-*` correcto.',
    ],
    'paleta' => [
        'titulo' => 'Matiz de la paleta de Tailwind donde deberia ir un token del tema',
        'porque' => 'Un `bg-slate-100`, `text-emerald-700` o `border-red-300` NO responde al tema del inquilino: se queda '
            . 'igual en claro y en oscuro y no cambia si el cliente reasigna su color. Arreglo: los tokens del tema '
            . '-`bg-surface`, `text-primary`, `text-secondary`, `border-secondary/15`, `bg-tertiary`- o, si el color ES el '
            . 'dato, la escala semantica de `ui_badge_state_classes()`.',
    ],
];

/* -------------------------------------------------------------------------
 * El barrido de un modulo.
 * ---------------------------------------------------------------------- */

/**
 * QUE SE MIRA Y QUE NO, Y POR QUE.
 *
 * El ambito imita al del core, que vigila `views/`, `src/` y `mounts/`: las
 * superficies que se rinden DENTRO del armazon del CRM, donde el tema, las
 * hojas del design system y las clases de las primitivas existen.
 *
 * `public/` se queda fuera A PROPOSITO, y no es un hueco: un endpoint publico
 * de modulo sirve un DOCUMENTO HTML COMPLETO propio, con su `<head>` y su
 * `<style>`, fuera de la sesion y fuera del tema. Ahi `ui_field_classes()`
 * emitiria `ui-field` sin ninguna hoja detras que lo pinte: la adopcion seria
 * peor que el campo a mano. Medido en `modules/modulo-prueba/public/landing.php`,
 * que es el unico sitio del modulo de referencia donde el detector veia algo.
 * Esa superficie tiene su propio auditor: `scripts/audit_external_surfaces.php`.
 *
 * `tools/` tampoco: son arneses de prueba del propio paquete, no pantallas.
 */
const AMBITO_DESCARTES = ['/node_modules/', '/vendor/', '/dist/', '/public/', '/tools/'];

/**
 * @return array{ficheros:int, hallazgos:array<string, list<array{sitio:string, detalle:string}>>}
 */
function auditar_modulo(string $moduleRoot, string $baseDir): array
{
    $files = ui_guard_collect($moduleRoot, ['php', 'js'], AMBITO_DESCARTES);
    $hallazgos = [];
    $anotar = static function (string $tipo, string $relative, int $line, string $detalle) use (&$hallazgos): void {
        $hallazgos[$tipo][] = ['sitio' => $relative . ':' . $line, 'detalle' => $detalle];
    };

    /* -- CAMPO: el mismo escaneo que la guarda del core, entero. --------- */
    [, $camposPorFichero] = ui_guard_scan_fields($files, $baseDir, true);
    foreach ($camposPorFichero as $sitios) {
        foreach ($sitios as $sitio) {
            $hallazgos['campo'][] = ['sitio' => $sitio, 'detalle' => 'no pasa por ui_field_classes()'];
        }
    }

    foreach ($files as $absolute) {
        $relative = ui_guard_relative($absolute, $baseDir);
        $contents = (string) file_get_contents($absolute);
        if ($contents === '') {
            continue;
        }

        /* -- SCRIPT: la primitiva sin imprimir. ------------------------- */
        $needles = ['ui_field_classes', 'ui_button_classes', 'ui_badge_classes', 'ui_badge_state_classes',
            'ui_selectable_classes', 'ui_label_dot_classes'];
        foreach (ui_guard_literal_primitive_in_script($contents, $needles) as $hit) {
            $anotar('script', $relative, $hit['line'], $hit['needle'] . '() viaja literal dentro de un <script>');
        }

        /* -- Recorrido de etiquetas, sobre la SOMBRA de las islas PHP. -- */
        $rangos = ui_guard_badge_ranges_of($contents);
        foreach (ui_guard_tags($contents) as $tag) {
            $classValue = ui_guard_class_value($tag['attributes']);
            if ($classValue === null) {
                continue;
            }
            $normalizado = trim((string) preg_replace('/\s+/', ' ', $classValue));

            /* BOTON */
            if (preg_match(ui_guard_button_adopts_pattern(), $classValue) !== 1) {
                $variante = ui_guard_handwritten_variant($classValue, $tag['tag']);
                if ($variante !== null && ($variante === 'primary' || ui_guard_is_button_element($tag['tag']))) {
                    $anotar('boton', $relative, $tag['line'], '<' . $tag['tag'] . '> [' . $variante . '] ' . $normalizado);
                } elseif (preg_match(ui_guard_button_legacy_alias_pattern(), $classValue) === 1
                    && ui_guard_is_button_element($tag['tag'])) {
                    $anotar('boton', $relative, $tag['line'], '<' . $tag['tag'] . '> [alias heredado] ' . $normalizado);
                }
            }

            /* INSIGNIA: geometria de pildora en un <span>, con los tres
             * discriminantes del core -no control, no tooltip, no bloque-. */
            if ($tag['tag'] === 'span'
                && !str_contains($classValue, 'ui_badge_')
                && !str_contains($classValue, 'ui_label_dot_')
                && (ui_guard_badge_shape_geometry($classValue) || ui_guard_is_handwritten_chip($classValue))
                && !ui_guard_badge_is_control($tag['attributes'])
                && !ui_guard_badge_is_overlay($classValue, $tag['attributes'])
                && !ui_guard_badge_is_block_container($classValue)) {
                $anotar('insignia', $relative, $tag['line'], $normalizado);
            }

            /* SELECCIONADO: ternario de servidor y ternario de Alpine. */
            if (ui_guard_selected_is_control($tag['tag'], $tag['attributes'])) {
                if (preg_match_all(ui_guard_php_island_pattern(), $classValue, $islands, PREG_SET_ORDER) > 0) {
                    foreach ($islands as $island) {
                        $expression = trim((string) preg_replace('/\s+/', ' ', $island[1]));
                        $parts = ui_guard_split_ternary($expression);
                        if ($parts === null || !ui_guard_looks_like_selection($parts[0])) {
                            continue;
                        }
                        $t = ui_guard_branch_tokens($parts[1]);
                        $f = ui_guard_branch_tokens($parts[2]);
                        if (($t === [] && $f === []) || $t === $f) {
                            continue;
                        }
                        $anotar('seleccionado', $relative, $tag['line'], '<' . $tag['tag'] . '> ' . $expression);
                    }
                }
                if (preg_match(ui_guard_alpine_class_pattern(), $tag['attributes'], $alpine) === 1) {
                    $value = trim((string) preg_replace('/\s+/', ' ', ($alpine[1] ?? '') !== '' ? $alpine[1] : ($alpine[2] ?? '')));
                    $parts = ui_guard_split_ternary($value);
                    if ($parts !== null && ui_guard_looks_like_selection($parts[0])) {
                        $t = ui_guard_branch_tokens($parts[1]);
                        $f = ui_guard_branch_tokens($parts[2]);
                        if (($t !== [] || $f !== []) && $t !== $f) {
                            $anotar('seleccionado', $relative, $tag['line'], '<' . $tag['tag'] . '> :class ' . $value);
                        }
                    }
                }
            }

            /* INTERPOLACION */
            foreach (ui_guard_interpolated_class_fragments($classValue) as $fragmento) {
                $anotar('interpolacion', $relative, $tag['line'], $fragmento);
            }

            /* PALETA */
            foreach (ui_guard_palette_hue_utilities($classValue) as $utilidad) {
                $anotar('paleta', $relative, $tag['line'], $utilidad);
            }
        }

        /* -- INSIGNIA, Forma A: la cadena que es SOLO paleta, fuera de una
         *    etiqueta que no sea un <span>. Linea a linea, igual que el core. */
        $lineas = explode("\n", $contents);
        $desplazamiento = 0;
        foreach ($lineas as $indice => $linea) {
            foreach (ui_guard_quoted_strings($linea) as $candidato) {
                $valor = trim($candidato);
                if (!ui_guard_is_handwritten_palette($valor)) {
                    continue;
                }
                $posicion = strpos($linea, $candidato);
                if ($posicion !== false) {
                    $absoluta = $desplazamiento + $posicion;
                    if (ui_guard_within($absoluta, $rangos['tag']) && !ui_guard_within($absoluta, $rangos['span'])) {
                        continue;
                    }
                }
                $anotar('insignia', $relative, $indice + 1, '[paleta] ' . $valor);
            }
            $desplazamiento += strlen($linea) + 1;
        }

        /* -- SELECCIONADO, Formas C y E: JavaScript y arrays de PHP. ----- */
        if (preg_match_all(ui_guard_selected_classlist_pattern(), $contents, $jsMatches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($jsMatches as $set) {
                $className = $set[2][0];
                $flag = trim((string) ($set[3][0] ?? ''));
                if (!ui_guard_is_skin_token($className)) {
                    continue;
                }
                $offset = $set[0][1];
                $context = substr($contents, max(0, $offset - 400), 600);
                if (preg_match(ui_guard_selected_flag_pattern(), $flag . ' ' . $context) !== 1) {
                    continue;
                }
                $anotar('seleccionado', $relative, ui_guard_line_of($contents, $offset),
                    "classList." . $set[1][0] . "('" . $className . "'" . ($flag !== '' ? ', ' . $flag : '') . ')');
            }
        }
        if (preg_match_all(ui_guard_selected_class_array_pattern(), $contents, $arrayMatches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($arrayMatches as $set) {
                $body = trim((string) preg_replace('/\s+/', ' ', $set[2][0]));
                if (preg_match('#[\'"](?:bg-|text-|border|ring-|shadow|font-)#', $body) !== 1) {
                    continue;
                }
                $anotar('seleccionado', $relative, ui_guard_line_of($contents, $set[0][1]),
                    $set[1][0] . ' = [' . $body . ']');
            }
        }
        if (str_ends_with($absolute, '.php')
            && preg_match_all(ui_guard_selected_array_key_pattern(), $contents, $keyMatches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($keyMatches as $set) {
                $anotar('seleccionado', $relative, ui_guard_line_of($contents, $set[0][1]),
                    trim((string) preg_replace('/\s+/', ' ', $set[0][0])));
            }
        }
    }

    return ['ficheros' => count($files), 'hallazgos' => $hallazgos];
}

/* -------------------------------------------------------------------------
 * Ambito: que paquetes existen.
 * ---------------------------------------------------------------------- */

$modulesRoot = $modulesArg !== null && trim($modulesArg) !== ''
    ? rtrim(str_replace('\\', '/', trim($modulesArg)), '/')
    : $baseDir . '/modules';
if (!is_dir($modulesRoot)) {
    fwrite(STDERR, "No existe {$modulesRoot}.\n");
    exit(2);
}

/* La linea base vive junto a la herramienta que la escribe y la lee. */
const LINEA_BASE_POR_DEFECTO = 'scripts/module_ui_primitives_baseline.json';
$baseFile = $baseArg !== null && trim($baseArg) !== ''
    ? trim($baseArg)
    : $baseDir . '/' . LINEA_BASE_POR_DEFECTO;

/* Un paquete de modulo es un directorio CON manifiesto. `modules/` tiene
 * ademas carpetas sueltas que no son paquetes -`public/`, `src/`, material de
 * migracion-, y contarlas como modulos ensuciaria el resumen con filas que no
 * corresponden a nada instalable. */
$slugs = [];
foreach ((array) glob($modulesRoot . '/*', GLOB_ONLYDIR) as $dir) {
    if (!is_file($dir . '/manifest.json')) {
        continue;
    }
    $slugs[] = basename((string) $dir);
}
sort($slugs);

if ($slug !== null && !in_array($slug, $slugs, true)) {
    fwrite(STDERR, "El modulo `{$slug}` no existe en modules/. Disponibles: " . implode(', ', $slugs) . "\n");
    exit(2);
}

/* -------------------------------------------------------------------------
 * EL TRINQUETE POR MODULO.
 * ---------------------------------------------------------------------- */

/** Los dos tipos que no son estetica sino fallo vivo; llevan techo propio. */
const TIPOS_ROTOS = ['script', 'interpolacion'];

/**
 * Mide todos los paquetes y devuelve la fila de cada uno, ordenada por slug.
 *
 * Ordenada por SLUG y no por magnitud a proposito: esta es la forma que se
 * graba, y un fichero ordenado por magnitud reordena medio fichero en cuanto
 * un paquete adelanta a otro. Ordenado por slug, un cambio es una linea.
 *
 * @param list<string> $slugs
 * @param array<string, array{titulo:string, porque:string}> $tipos
 * @return array<string, array{ficheros:int, total:int, roto:int, tipos:array<string,int>}>
 */
function medir_paquetes(array $slugs, string $modulesRoot, string $baseDir, array $tipos): array
{
    $filas = [];
    foreach ($slugs as $candidato) {
        $resultado = auditar_modulo($modulesRoot . '/' . $candidato, $baseDir);
        $porTipo = [];
        $total = 0;
        $roto = 0;
        foreach ($tipos as $tipo => $_) {
            $n = count($resultado['hallazgos'][$tipo] ?? []);
            $porTipo[$tipo] = $n;
            $total += $n;
            if (in_array($tipo, TIPOS_ROTOS, true)) {
                $roto += $n;
            }
        }
        $filas[$candidato] = ['ficheros' => $resultado['ficheros'], 'total' => $total, 'roto' => $roto, 'tipos' => $porTipo];
    }
    ksort($filas);

    return $filas;
}

/**
 * Lee la linea base. Un fichero que no existe NO es un error: es un arbol que
 * todavia no la tiene, y entonces TODO paquete es nuevo y el techo de todos es
 * cero. Eso es deliberado -es lo que hace que un arbol de fixtures o un
 * paquete recien extraido se midan contra cero sin ninguna configuracion-.
 *
 * @return array{modulos:array<string, array{total:int, roto:int}>, existe:bool, crudo:array<mixed>}
 */
function leer_linea_base(string $path): array
{
    if (!is_file($path)) {
        return ['modulos' => [], 'existe' => false, 'crudo' => []];
    }
    $crudo = json_decode((string) file_get_contents($path), true);
    if (!is_array($crudo) || !is_array($crudo['modulos'] ?? null)) {
        fwrite(STDERR, "La linea base `{$path}` no es un JSON con la clave `modulos`.\n");
        exit(2);
    }
    $modulos = [];
    foreach ($crudo['modulos'] as $nombre => $fila) {
        if (!is_string($nombre) || !is_array($fila)) {
            continue;
        }
        $modulos[$nombre] = ['total' => (int) ($fila['total'] ?? 0), 'roto' => (int) ($fila['roto'] ?? 0)];
    }

    return ['modulos' => $modulos, 'existe' => true, 'crudo' => $crudo];
}

/**
 * Compara medida contra linea base y clasifica cada paquete.
 *
 * Los estados, y quien falla:
 *   `nuevo`     no esta en la linea base y trae desvios     -> ERROR
 *   `empeora`   supera su techo de total o de roto          -> ERROR
 *   `limpio`    cero desvios (este o no en la linea base)   -> ok
 *   `mejora`    por debajo de su techo                      -> aviso, hay que bajarlo
 *   `igual`     deuda registrada, sin cambios               -> aviso, no bloquea
 *   `huerfano`  fila de la linea base sin paquete en disco  -> aviso, hay que retirarla
 *
 * @param array<string, array{ficheros:int, total:int, roto:int, tipos:array<string,int>}> $medida
 * @param array<string, array{total:int, roto:int}> $base
 * @return list<array{slug:string, estado:string, total:int, roto:int, base_total:int, base_roto:int, motivo:string}>
 */
function comparar_con_linea_base(array $medida, array $base): array
{
    $filas = [];
    foreach ($medida as $nombre => $fila) {
        $enBase = array_key_exists($nombre, $base);
        $techoTotal = $enBase ? $base[$nombre]['total'] : 0;
        $techoRoto = $enBase ? $base[$nombre]['roto'] : 0;

        if (!$enBase) {
            /* Un paquete NUEVO arranca en cero y no puede desviarse: es la
             * unica pieza de esto que gana terreno en vez de conservarlo. */
            $estado = $fila['total'] === 0 ? 'limpio' : 'nuevo';
            $motivo = $estado === 'nuevo'
                ? $fila['total'] . ' desvios en un paquete que no esta en la linea base'
                : '';
        } elseif ($fila['total'] > $techoTotal || $fila['roto'] > $techoRoto) {
            $estado = 'empeora';
            $partes = [];
            if ($fila['total'] > $techoTotal) {
                $partes[] = 'total ' . $techoTotal . ' -> ' . $fila['total'];
            }
            if ($fila['roto'] > $techoRoto) {
                $partes[] = 'roto (script+interpolacion, fallo vivo) ' . $techoRoto . ' -> ' . $fila['roto'];
            }
            $motivo = implode('; ', $partes);
        } elseif ($fila['total'] < $techoTotal || $fila['roto'] < $techoRoto) {
            $estado = 'mejora';
            $motivo = 'total ' . $techoTotal . ' -> ' . $fila['total']
                . ($fila['roto'] < $techoRoto ? ', roto ' . $techoRoto . ' -> ' . $fila['roto'] : '');
        } elseif ($fila['total'] === 0) {
            $estado = 'limpio';
            $motivo = '';
        } else {
            $estado = 'igual';
            $motivo = $fila['total'] . ' desvios registrados';
        }

        $filas[] = ['slug' => $nombre, 'estado' => $estado, 'total' => $fila['total'], 'roto' => $fila['roto'],
            'base_total' => $techoTotal, 'base_roto' => $techoRoto, 'motivo' => $motivo];
    }

    /* Un paquete borrado o renombrado deja su fila atras. No rompe nada y no
     * falla: se nombra para que se retire con el mismo gesto explicito. */
    foreach ($base as $nombre => $fila) {
        if (array_key_exists($nombre, $medida)) {
            continue;
        }
        $filas[] = ['slug' => $nombre, 'estado' => 'huerfano', 'total' => 0, 'roto' => 0,
            'base_total' => $fila['total'], 'base_roto' => $fila['roto'],
            'motivo' => 'la linea base registra ' . $fila['total'] . ' desvios pero el paquete no esta en disco'
                . ' (borrado o renombrado)'];
    }

    usort($filas, static fn (array $a, array $b): int => $a['slug'] <=> $b['slug']);

    return $filas;
}

if ($modoLineaBase || $modoEscribirBase) {
    $comienzo = microtime(true);
    $medida = medir_paquetes($slugs, $modulesRoot, $baseDir, $tipos);
    $lectura = leer_linea_base($baseFile);
    $comparacion = comparar_con_linea_base($medida, $lectura['modulos']);
    $segundos = microtime(true) - $comienzo;

    $porEstado = [];
    foreach ($comparacion as $fila) {
        $porEstado[$fila['estado']][] = $fila;
    }
    $rojos = array_merge($porEstado['nuevo'] ?? [], $porEstado['empeora'] ?? []);
    usort($rojos, static fn (array $a, array $b): int => $a['slug'] <=> $b['slug']);

    $baseRelativa = str_starts_with($baseFile, $baseDir . '/')
        ? substr($baseFile, strlen($baseDir) + 1)
        : $baseFile;

    if ($modoEscribirBase) {
        /* EL GESTO EXPLICITO. Bajar un techo es siempre seguro y no pide nada.
         * SUBIRLO -o estrenar un paquete que ya nace con desvios- exige
         * `--motivo`, y el motivo se GRABA en el fichero: asi la deuda que se
         * acepta queda escrita y versionada, no se cuela en un `-1 +1`. */
        /* La PRIMERA escritura, cuando todavia no hay fichero, es un CENSO: no
         * hay techo que subir porque no habia techo. Nadie acepta deuda ahi,
         * solo la mide. A partir de la segunda, cada rojo es una decision. */
        $suben = $lectura['existe'] ? $rojos : [];
        if ($suben !== [] && ($motivo === null || $motivo === '')) {
            fwrite(STDERR, 'Esta linea base SUBE el techo de ' . count($suben) . " paquete(s). Eso es aceptar deuda nueva,\n"
                . "y aceptar deuda nueva se escribe: repite con --motivo=\"por que\".\n");
            foreach ($suben as $fila) {
                fwrite(STDERR, '  ' . $fila['slug'] . ': ' . $fila['motivo'] . "\n");
            }
            exit(2);
        }

        $modulos = [];
        $anteriores = is_array($lectura['crudo']['modulos'] ?? null) ? $lectura['crudo']['modulos'] : [];
        foreach ($medida as $nombre => $fila) {
            $entrada = ['total' => $fila['total'], 'roto' => $fila['roto'],
                'ficheros' => $fila['ficheros'], 'tipos' => $fila['tipos']];
            $subeEste = false;
            foreach ($suben as $rojo) {
                if ($rojo['slug'] === $nombre) { $subeEste = true; break; }
            }
            if ($subeEste) {
                $entrada['deuda_aceptada'] = date('Y-m-d') . ': ' . (string) $motivo;
            } elseif (isset($anteriores[$nombre]['deuda_aceptada']) && $fila['total'] > 0) {
                /* Un motivo antiguo se conserva mientras el paquete siga
                 * arrastrando deuda; si llega a cero, caduca y se va. */
                $entrada['deuda_aceptada'] = (string) $anteriores[$nombre]['deuda_aceptada'];
            }
            $modulos[$nombre] = $entrada;
        }

        $documento = [
            'que_es' => 'Linea base de conformidad de UI por paquete de modules/. La escribe y la lee '
                . 'scripts/audit_module_ui_primitives.php con el criterio compartido de tests/lib/ui_handwritten_criteria.php.',
            'como_se_usa' => 'php scripts/audit_module_ui_primitives.php --linea-base   compara y falla si algo empeora. '
                . 'La puerta la cruza scripts/validate_module_manifests.php.',
            'como_se_actualiza' => 'php scripts/audit_module_ui_primitives.php --escribir-linea-base. '
                . 'Bajar un techo (un paquete que mejora) no pide nada; SUBIRLO exige --motivo="..." y el motivo '
                . 'se graba en deuda_aceptada.',
            'que_se_exige' => 'total = suma de los siete tipos, no puede crecer. roto = script + interpolacion '
                . '(fallo vivo, no estetica), tampoco puede crecer y se vigila aparte. Un paquete que no figura '
                . 'aqui arranca con techo cero.',
            'generado' => date('Y-m-d'),
            'paquetes' => count($modulos),
            'total' => array_sum(array_column($modulos, 'total')),
            'modulos' => $modulos,
        ];
        $json = json_encode($documento, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            fwrite(STDERR, "No se pudo serializar la linea base.\n");
            exit(2);
        }
        file_put_contents($baseFile, $json . "\n");

        echo 'Linea base grabada en ' . $baseRelativa . ': ' . count($modulos) . ' paquetes, '
            . number_format((int) $documento['total'], 0, ',', '.') . ' desvios.' . PHP_EOL;
        if ($lectura['existe']) {
            foreach (['mejora' => 'baja', 'nuevo' => 'ESTRENA CON DEUDA', 'empeora' => 'SUBE'] as $estado => $etiqueta) {
                foreach ($porEstado[$estado] ?? [] as $fila) {
                    echo '  [' . $etiqueta . '] ' . $fila['slug'] . ': ' . $fila['motivo'] . PHP_EOL;
                }
            }
        } else {
            echo '  [censo inicial] no habia linea base: se graba la medida de hoy tal cual.' . PHP_EOL;
        }
        foreach ($porEstado['huerfano'] ?? [] as $fila) {
            echo '  [retirada] ' . $fila['slug'] . ': ya no esta en disco; su fila se va.' . PHP_EOL;
        }
        printf("Medido en %.2f s.\n", $segundos);
        exit(0);
    }

    if ($asJson) {
        echo json_encode([
            'linea_base' => $baseRelativa,
            'linea_base_existe' => $lectura['existe'],
            'segundos' => round($segundos, 3),
            'paquetes' => count($medida),
            'total' => array_sum(array_column($medida, 'total')),
            'modulos' => $comparacion,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit($rojos === [] ? 0 : 1);
    }

    echo 'TRINQUETE DE UI POR MODULO -- ' . count($medida) . ' paquetes contra ' . $baseRelativa . PHP_EOL;
    if (!$lectura['existe']) {
        echo 'AVISO: no hay linea base en ' . $baseRelativa . '; el techo de TODOS los paquetes es cero.' . PHP_EOL;
    }
    echo str_repeat('-', 92) . PHP_EOL;
    foreach ($rojos as $fila) {
        echo ' [FALLA] ' . str_pad($fila['slug'], 26) . ' ' . strtoupper($fila['estado']) . ': ' . $fila['motivo'] . PHP_EOL;
    }
    foreach ($porEstado['mejora'] ?? [] as $fila) {
        echo ' [MEJORA] ' . str_pad($fila['slug'], 25) . ' ' . $fila['motivo']
            . ' -- baja su techo con --escribir-linea-base' . PHP_EOL;
    }
    foreach ($porEstado['huerfano'] ?? [] as $fila) {
        echo ' [HUERFANO] ' . str_pad($fila['slug'], 23) . ' ' . $fila['motivo']
            . ' -- retira su fila con --escribir-linea-base' . PHP_EOL;
    }
    echo str_repeat('-', 92) . PHP_EOL;
    printf("limpios %d  ·  con deuda registrada %d  ·  mejoran %d  ·  huerfanos %d  ·  FALLAN %d\n",
        count($porEstado['limpio'] ?? []), count($porEstado['igual'] ?? []),
        count($porEstado['mejora'] ?? []), count($porEstado['huerfano'] ?? []), count($rojos));
    echo 'Deuda arrastrada: ' . number_format((int) array_sum(array_column($medida, 'total')), 0, ',', '.')
        . ' desvios. No bloquea: la linea base los da por conocidos.' . PHP_EOL;
    printf("Medido en %.2f s.\n", $segundos);
    if ($rojos !== []) {
        echo PHP_EOL . 'Detalle de un paquete: php scripts/audit_module_ui_primitives.php <slug>' . PHP_EOL;
        if (($porEstado['nuevo'] ?? []) !== [] && ($porEstado['huerfano'] ?? []) !== []) {
            echo 'Hay estrenos Y huerfanos a la vez: si es un RENOMBRADO, el nombre nuevo hereda techo cero.' . PHP_EOL
                . 'Se regraba con --escribir-linea-base --motivo="renombrado de <viejo> a <nuevo>".' . PHP_EOL;
        }
    }
    exit($rojos === [] ? 0 : 1);
}

/* -------------------------------------------------------------------------
 * Presentacion.
 * ---------------------------------------------------------------------- */

$totalGlobal = 0;

if ($slug === null) {
    /* Resumen de todos: una linea por modulo, ordenada por magnitud. Sin
     * detalle: para eso se pide un slug. */
    $filas = [];
    foreach ($slugs as $candidato) {
        $resultado = auditar_modulo($modulesRoot . '/' . $candidato, $baseDir);
        $porTipo = [];
        $total = 0;
        foreach ($tipos as $tipo => $_) {
            $n = count($resultado['hallazgos'][$tipo] ?? []);
            $porTipo[$tipo] = $n;
            $total += $n;
        }
        $filas[] = ['slug' => $candidato, 'ficheros' => $resultado['ficheros'], 'total' => $total, 'tipos' => $porTipo];
        $totalGlobal += $total;
    }
    usort($filas, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);

    if ($asJson) {
        echo json_encode(['modulos' => $filas, 'total' => $totalGlobal], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } else {
        echo 'CONFORMIDAD DE UI CON LAS PRIMITIVAS DEL CORE -- ' . count($filas) . ' modulos' . PHP_EOL;
        echo str_repeat('-', 108) . PHP_EOL;
        printf("%-28s %6s %8s %8s %9s %8s %13s %9s %13s\n",
            'modulo', 'fich.', 'campo', 'boton', 'insignia', 'selecc.', 'interpolacion', 'script', 'paleta');
        echo str_repeat('-', 108) . PHP_EOL;
        foreach ($filas as $fila) {
            printf("%-28s %6d %8d %8d %9d %8d %13d %9d %13d\n",
                substr($fila['slug'], 0, 28), $fila['ficheros'],
                $fila['tipos']['campo'], $fila['tipos']['boton'], $fila['tipos']['insignia'],
                $fila['tipos']['seleccionado'], $fila['tipos']['interpolacion'],
                $fila['tipos']['script'], $fila['tipos']['paleta']);
        }
        echo str_repeat('-', 108) . PHP_EOL;
        echo 'TOTAL: ' . number_format($totalGlobal, 0, ',', '.') . ' desvios.' . PHP_EOL;
        echo 'Detalle de uno: php scripts/audit_module_ui_primitives.php <slug>' . PHP_EOL;
        echo 'Un mismo sitio puede contar en dos tipos (un boton a mano CON matices de paleta): son dos arreglos distintos.' . PHP_EOL;
    }
} else {
    $resultado = auditar_modulo($modulesRoot . '/' . $slug, $baseDir);
    /* Todos los tipos, tambien los que salen a cero: un informe que omite lo
     * que esta bien obliga a recordar la lista de tipos para leerlo. */
    $hallazgos = [];
    foreach ($tipos as $tipo => $_) {
        $hallazgos[$tipo] = $resultado['hallazgos'][$tipo] ?? [];
        $totalGlobal += count($hallazgos[$tipo]);
    }

    if ($asJson) {
        echo json_encode(['modulo' => $slug, 'ficheros' => $resultado['ficheros'],
            'total' => $totalGlobal, 'hallazgos' => $hallazgos], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } else {
        echo 'CONFORMIDAD DE UI CON LAS PRIMITIVAS DEL CORE' . PHP_EOL;
        echo 'Modulo: ' . $slug . '  --  ' . $resultado['ficheros'] . ' ficheros (.php, .js)' . PHP_EOL;
        echo str_repeat('=', 78) . PHP_EOL;

        foreach ($tipos as $tipo => $meta) {
            $lista = $hallazgos[$tipo] ?? [];
            $porFichero = [];
            foreach ($lista as $item) {
                $porFichero[explode(':', $item['sitio'])[0]] = ($porFichero[explode(':', $item['sitio'])[0]] ?? 0) + 1;
            }
            printf("  %-14s %6d  en %d ficheros\n", $tipo, count($lista), count($porFichero));
        }
        echo str_repeat('=', 78) . PHP_EOL;
        echo 'TOTAL: ' . number_format($totalGlobal, 0, ',', '.') . ' desvios.' . PHP_EOL;
        echo 'Fuera de ambito: public/ (documento HTML propio, sin tema) y tools/ (arneses de prueba).' . PHP_EOL;
        if ($totalGlobal === 0) {
            echo PHP_EOL . 'Limpio: este modulo escribe su UI desde las primitivas del core.' . PHP_EOL;
        }

        foreach ($tipos as $tipo => $meta) {
            $lista = $hallazgos[$tipo] ?? [];
            if ($lista === []) {
                continue;
            }
            echo PHP_EOL . str_repeat('-', 78) . PHP_EOL;
            echo strtoupper($tipo) . ' -- ' . $meta['titulo'] . ' (' . count($lista) . ')' . PHP_EOL;
            echo str_repeat('-', 78) . PHP_EOL;
            echo wordwrap($meta['porque'], 76) . PHP_EOL . PHP_EOL;

            $porFichero = [];
            foreach ($lista as $item) {
                $porFichero[explode(':', $item['sitio'])[0]][] = $item;
            }
            uasort($porFichero, static fn (array $a, array $b): int => count($b) <=> count($a));

            /* AGRUPADO POR TIPO Y POR FICHERO, NO POR LINEA. Medido:
             * `gestion_obras` da 2.666 desvios, y volcarlos linea a linea son
             * casi 2.900 renglones que nadie lee -y un informe que no se lee
             * no es accionable-. Por defecto se enseñan los ficheros mas
             * cargados de cada tipo y unas pocas lineas de cada uno, que es lo
             * que dice POR DONDE empezar; `--all` da el volcado completo para
             * cuando se ataca un fichero concreto. */
            $ficherosMostrados = $showAll ? $porFichero : array_slice($porFichero, 0, $fileLimit, true);
            $ficherosOcultos = count($porFichero) - count($ficherosMostrados);

            foreach ($ficherosMostrados as $fichero => $items) {
                echo '  ' . $fichero . ' (' . count($items) . ')' . PHP_EOL;
                $muestra = $showAll ? $items : array_slice($items, 0, $limit);
                foreach ($muestra as $item) {
                    $detalle = $item['detalle'];
                    if (strlen($detalle) > 96) {
                        $detalle = substr($detalle, 0, 93) . '...';
                    }
                    echo '      ' . $item['sitio'] . '  ' . $detalle . PHP_EOL;
                }
                if (!$showAll && count($items) > $limit) {
                    echo '      ... y ' . (count($items) - $limit) . ' mas en este fichero' . PHP_EOL;
                }
            }
            if ($ficherosOcultos > 0) {
                echo '  ... y ' . $ficherosOcultos . ' ficheros mas con este desvio (--all para el volcado completo)' . PHP_EOL;
            }
        }
    }
}

exit($strict && $totalGlobal > 0 ? 1 : 0);
