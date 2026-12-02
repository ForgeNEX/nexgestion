<?php

declare(strict_types=1);

/**
 * CRITERIO COMPARTIDO DE LAS GUARDAS DE UI ESCRITA A MANO.
 *
 * ---------------------------------------------------------------------------
 * POR QUE EXISTE ESTE FICHERO
 * ---------------------------------------------------------------------------
 * Las cuatro guardas de trinquete de esta serie -campo, boton, insignia y
 * seleccionado- comparten forma: recorren el mismo ambito, leen las etiquetas
 * con la misma expresion regular consciente de comillas, neutralizan las islas
 * PHP con la misma sombra y cuentan la linea igual. Ese criterio esta AFINADO,
 * y su afinado son cuatro cegueras reales que costaron infractores de carne y
 * hueso:
 *
 *   1. `class` DETRAS DE UNA ISLA PHP. Un `<?php if (...): ?>` entre los
 *      atributos lleva un `?>` que, para una expresion regular de etiquetas,
 *      es un `>` como cualquier otro: la etiqueta se daba por cerrada antes de
 *      llegar al `class`. Lo descubrieron las cuatro pestanas de
 *      `views/modulos.php`. Se cubre con `ui_guard_shadow_of()`.
 *   2. `class='...'` DENTRO DEL VALOR DE OTRO ATRIBUTO. La alternancia
 *      `(?:[^>"\']|"[^"]*"|\'[^\']*\')*` de `ui_guard_tag_pattern()` consume
 *      los valores entrecomillados enteros, asi que un `class='...'` escrito
 *      dentro de un `@click="..."` o de una plantilla de JavaScript no se
 *      confunde con el atributo real de la etiqueta.
 *   3. ETIQUETAS HTML EN COMENTARIOS PHP. El bloque de un comentario PHP es
 *      una isla como otra cualquiera: la sombra le quita `< > " '`, asi que un
 *      `<span class="...">` citado dentro de `/* ... *\/` no se cuenta como
 *      marcado real.
 *   4. EL PATRON INGENUO QUE SE PARA EN EL CIERRE DE UNA ISLA. Un
 *      `#<span[^>]*class="([^"]*)"#` corta en el primer `>`, que muchas veces
 *      es el de un `?>`. Por eso las etiquetas se localizan SOBRE LA SOMBRA -
 *      donde ese `>` ya no existe- y el texto del atributo se lee del FUENTE
 *      ORIGINAL, con sus islas intactas: la sombra conserva la longitud, asi
 *      que los desplazamientos siguen valiendo.
 *
 * Si el informe de modulos se escribiera su propia expresion regular tendriamos
 * DOS criterios divergiendo: exactamente el problema que esta serie lleva una
 * semana retirando. Asi que el criterio vive aqui, una sola vez, y lo consumen
 * las guardas del core y `scripts/audit_module_ui_primitives.php`.
 *
 * ---------------------------------------------------------------------------
 * QUE ES Y QUE NO ES
 * ---------------------------------------------------------------------------
 * Esto NO es una guarda: no afirma nada, no imprime nada y no decide ambito ni
 * inventario. Solo responde preguntas sobre un texto. Quien pregunta decide si
 * la respuesta es un fallo (las guardas del core, con su trinquete) o una
 * linea de informe (el auditor de modulos, que no falla por defecto).
 *
 * El codigo de cada funcion se movio TAL CUAL desde su guarda de origen; el
 * comentario de cada una dice de donde viene. No se afino nada al moverlo, a
 * proposito: la comparacion de salida de las cuatro guardas antes y despues
 * tenia que salir identica, y salio.
 */

/* -------------------------------------------------------------------------
 * 1. AMBITO: que ficheros se miran.
 * ---------------------------------------------------------------------- */

/**
 * Recorre un arbol y devuelve los ficheros con las extensiones pedidas.
 *
 * Origen: las cuatro guardas. NO eran identicas, y la diferencia se conserva
 * en vez de taparse: la del campo descarta ademas `/vendor/` y `/dist/`; las
 * otras tres solo `/node_modules/`. Unificarlas al extraerlas habria cambiado
 * el censo de tres guardas de trinquete, que es justo lo que esta extraccion
 * NO puede hacer. Quien llama declara sus descartes.
 *
 * @param list<string> $extensions
 * @param list<string> $excludes fragmentos de ruta que se descartan
 * @return list<string>
 */
function ui_guard_collect(string $absoluteRoot, array $extensions, array $excludes = ['/node_modules/', '/vendor/', '/dist/']): array
{
    if (!is_dir($absoluteRoot)) {
        return [];
    }
    $found = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($absoluteRoot, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        if (!in_array(strtolower($fileInfo->getExtension()), $extensions, true)) {
            continue;
        }
        $path = str_replace('\\', '/', $fileInfo->getPathname());
        $skip = false;
        foreach ($excludes as $fragment) {
            if (str_contains($path, $fragment)) {
                $skip = true;
                break;
            }
        }
        if ($skip) {
            continue;
        }
        $found[] = $path;
    }
    sort($found);
    return $found;
}

/** La ruta relativa a la raiz del repositorio, con barras normales. */
function ui_guard_relative(string $absolute, string $baseDir): string
{
    return ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
}

/* -------------------------------------------------------------------------
 * 2. LECTURA DEL MARCADO: las cuatro cegueras, en un sitio.
 * ---------------------------------------------------------------------- */

/**
 * Etiqueta + bloque de atributos, consciente de comillas.
 *
 * La alternancia es la que cubre la ceguera 2: un `class='...'` escrito DENTRO
 * del valor de otro atributo se consume con ese valor y no se toma por el
 * atributo real.
 */
function ui_guard_tag_pattern(): string
{
    return '#<([a-zA-Z][a-zA-Z0-9]*)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#s';
}

/** La misma etiqueta, acotada a los tres controles de formulario. */
function ui_guard_field_tag_pattern(): string
{
    return '#<(input|textarea|select)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#si';
}

/** El atributo `class`, con cualquiera de las dos comillas. */
function ui_guard_class_pattern(): string
{
    return '#\bclass=(?:"([^"]*)"|\'([^\']*)\')#s';
}

/** El atributo `type`, con cualquiera de las dos comillas. */
function ui_guard_type_pattern(): string
{
    return '#\btype=(?:"([^"]*)"|\'([^\']*)\')#i';
}

/**
 * SOMBRA DEL FUENTE: neutraliza etiquetas citadas dentro de comentarios PHP y
 * `< > " '` dentro de las islas PHP conservando la longitud, de modo que los
 * desplazamientos siguen valiendo y el texto de atributos se lee del original.
 *
 * Origen: `tests/ui_selected_handwritten_guard_test.php`, donde nacio de cuatro
 * infractores reales de `views/modulos.php`: un `<?php if (...): ?>` ENTRE los
 * atributos cerraba la etiqueta antes de llegar al `class`. Cubre las cegueras
 * 1, 3 y 4 de la cabecera.
 */
function ui_guard_shadow_of(string $source): string
{
    // Un fichero que empieza con `<?php` y no cierra la isla nunca pasa por el
    // enmascarado de islas de abajo. Tokenizar comentarios PHP primero evita
    // que un ejemplo HTML de PHPDoc se confunda con un control renderizado.
    $tokens = token_get_all($source);
    $withoutPhpComments = '';
    foreach ($tokens as $token) {
        $text = is_array($token) ? $token[1] : $token;
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $text = (string) preg_replace('/[^\r\n]/', ' ', $text);
        }
        $withoutPhpComments .= $text;
    }

    return (string) preg_replace_callback(
        '#<\?(?:php|=).*?\?>#s',
        static fn (array $match): string => strtr($match[0], ['<' => '-', '>' => '-', '"' => '-', "'" => '-']),
        $withoutPhpComments
    );
}

/** La linea (1-indexada) de un desplazamiento del fuente. */
function ui_guard_line_of(string $source, int $position): int
{
    return substr_count(substr($source, 0, $position), "\n") + 1;
}

/**
 * Las etiquetas del fuente, localizadas SOBRE LA SOMBRA y con el texto de sus
 * atributos leido del FUENTE ORIGINAL.
 *
 * Es el recorrido que hacen la guarda de la insignia (Forma D) y la del
 * seleccionado (Formas A y B), escrito una vez.
 *
 * @return list<array{tag:string, attributes:string, offset:int, line:int, attrOffset:int}>
 */
function ui_guard_tags(string $source, ?string $pattern = null): array
{
    $shadow = ui_guard_shadow_of($source);
    $pattern ??= ui_guard_tag_pattern();
    if (preg_match_all($pattern, $shadow, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
        return [];
    }
    $tags = [];
    foreach ($matches as $set) {
        $attrOffset = $set[2][1];
        $tags[] = [
            'tag' => strtolower($set[1][0]),
            'attributes' => substr($source, $attrOffset, strlen($set[2][0])),
            'offset' => $set[0][1],
            'attrOffset' => $attrOffset,
            'line' => ui_guard_line_of($source, $set[0][1]),
        ];
    }
    return $tags;
}

/** El valor del atributo `class` de un bloque de atributos, o `null`. */
function ui_guard_class_value(string $attributes): ?string
{
    if (preg_match(ui_guard_class_pattern(), $attributes, $match) !== 1) {
        return null;
    }
    return ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');
}

/** ¿Cae la posicion dentro de alguno de los rangos `[inicio, fin)`? */
function ui_guard_within(int $position, array $ranges): bool
{
    foreach ($ranges as [$from, $to]) {
        if ($position >= $from && $position < $to) {
            return true;
        }
    }
    return false;
}

/* -------------------------------------------------------------------------
 * 3. CAMPO. Origen: `tests/ui_field_handwritten_guard_test.php`.
 * ---------------------------------------------------------------------- */

/** Un `class` de campo que ya pasa por la primitiva. */
function ui_guard_field_adopts_pattern(): string
{
    return '#(?:\bui_field_classes\s*\(|(?:^|\s)ui-field(?:\s|$))#';
}

/**
 * Recorre un conjunto de ficheros y devuelve [vistos, infractores por fichero].
 *
 * Un `<input>` -salvo `type="hidden"` y `type="range"`, que no son cajas del
 * contrato UI-, un `<textarea>` o un
 * `<select>` cuyo atributo `class` NO pasa por la primitiva. Un campo SIN
 * atributo `class` cuenta igual: su piel entera se la pone la regla global.
 *
 * El atributo se mira EN CRUDO, sin quitar las islas PHP: la adopcion llega
 * precisamente por una isla (`<?php echo ui_field_classes('text'); ?>`).
 *
 * Cada infractor se registra como `ruta:linea`, que es lo que se imprime.
 *
 * @param list<string> $files
 * @return array{0:int, 1:array<string, list<string>>}
 */
/**
 * Las claves de configuracion de un fichero cuya piel SALE de la primitiva de
 * campo: `'field_text' => ui_field_classes('text')`.
 *
 * EL PUENTE A JAVASCRIPT. Una fila que se pinta desde JavaScript no puede
 * escribir la llamada dentro de su plantilla: el literal de la primitiva
 * viajaria dentro de un `<script>`, que es justo lo que esta serie prohibe
 * -`ui_guard_literal_primitive_in_script()`-. La via sancionada es publicar la
 * cadena como dato JSON y que la plantilla la interpole. El detector no puede
 * LEER esa clase -no existe como texto en ningun sitio-, asi que en vez de
 * suponerla se PRUEBA: la clave interpolada tiene que estar asignada desde la
 * primitiva EN EL MISMO FICHERO. Un `class` que nombre una clave que nadie
 * publica sigue siendo un campo a mano.
 *
 * @return list<string>
 */
function ui_guard_field_bridge_keys(string $contents): array
{
    $pattern = '#[\'"]([A-Za-z_][A-Za-z0-9_]*)[\'"]\s*=>\s*ui_field_classes\s*\(#';
    if (preg_match_all($pattern, $contents, $matches) === 0) {
        return [];
    }
    return array_values(array_unique($matches[1]));
}

/**
 * Adaptadores declarados y comprobados con las variantes que pueden emitir.
 * Una cadena directa o una variable de clase sólo se acepta si su variante
 * coincide con el control. `variant-arg=N` declara el argumento 1-indexado
 * que aporta la variante en wrappers dinámicos.
 *
 * @param list<string> $files
 * @return array<string,array{variants:list<string>,variant_arg:?int,variant_default:?string}>
 */
function ui_guard_field_adapter_metadata(array $files): array
{
    $annotatedFunctions = [];
    foreach ($files as $file) {
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') {
            continue;
        }
        $source = (string) file_get_contents($file);
        if ($source === '') {
            continue;
        }
        $tokens = token_get_all($source);
        $pendingDoc = '';
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (is_array($token) && $token[0] === T_DOC_COMMENT) {
                $pendingDoc = $token[1];
                continue;
            }
            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT], true)) {
                    continue;
                }
                if ($token !== '(' && $token !== '&') {
                    $pendingDoc = '';
                }
                continue;
            }

            if (!str_contains($pendingDoc, '@ui-field-adapter')) {
                $pendingDoc = '';
                continue;
            }
            $declaredVariants = [];
            $variantArg = null;
            $variantDefault = null;
            if (preg_match('#@ui-field-adapter\s+variants=([a-z,]+)#i', $pendingDoc, $variantMatch) === 1) {
                $declaredVariants = array_values(array_filter(array_map('strtolower', explode(',', $variantMatch[1]))));
            }
            if (preg_match('#@ui-field-adapter[^\n*]*\bvariant-arg=([1-9][0-9]*)#i', $pendingDoc, $argMatch) === 1) {
                $variantArg = (int) $argMatch[1] - 1;
            }
            if (preg_match('#@ui-field-adapter[^\n*]*\bvariant-default=(text|textarea|select|choice|file|color)\b#i', $pendingDoc, $defaultMatch) === 1) {
                $variantDefault = strtolower($defaultMatch[1]);
            }
            $pendingDoc = '';

            $name = null;
            $openBrace = null;
            for ($j = $i + 1; $j < $count; $j++) {
                $part = $tokens[$j];
                if ($name === null && is_array($part) && $part[0] === T_STRING) {
                    $name = $part[1];
                }
                if ($part === '{') {
                    $openBrace = $j;
                    break;
                }
                if ($part === ';') {
                    break;
                }
            }
            if ($name === null || $openBrace === null) {
                continue;
            }

            $depth = 1;
            $body = '';
            for ($j = $openBrace + 1; $j < $count && $depth > 0; $j++) {
                $part = $tokens[$j];
                $text = is_array($part) ? $part[1] : $part;
                if ($text === '{') {
                    $depth++;
                } elseif ($text === '}') {
                    $depth--;
                }
                if ($depth > 0) {
                    $body .= $text;
                }
            }
            $annotatedFunctions[] = [
                'name' => $name,
                'body' => $body,
                'declared_variants' => $declaredVariants,
                'variant_arg' => $variantArg,
                'variant_default' => $variantDefault,
            ];
            $i = $j - 1;
        }
    }

    $adapters = [];
    do {
        $changed = false;
        foreach ($annotatedFunctions as $function) {
            if (isset($adapters[$function['name']])) {
                continue;
            }
            $inherited = ui_guard_field_adapter_body_variants($function['body'], $adapters);
            if ($inherited === []) {
                continue;
            }
            $variants = $inherited;
            if ($function['declared_variants'] !== []) {
                $variants = $inherited === ['dynamic']
                    ? $function['declared_variants']
                    : array_values(array_intersect($inherited, $function['declared_variants']));
            }
            if ($variants === []) {
                continue;
            }
            $adapters[$function['name']] = [
                'variants' => $variants,
                'variant_arg' => $function['variant_arg'],
                'variant_default' => $function['variant_default'],
            ];
            $changed = true;
        }
    } while ($changed);

    return $adapters;
}

/** @param list<string> $files @return list<string> */
function ui_guard_field_adapter_names(array $files): array
{
    return array_keys(ui_guard_field_adapter_metadata($files));
}

/** Variantes sustentadas por el valor que retorna el cuerpo del adaptador. */
function ui_guard_field_adapter_body_variants(string $body, array $acceptedAdapters): array
{
    $returnsPrimitive = preg_match('#\breturn\s+ui_field_classes\s*\(#', $body) === 1;
    $returnedVariables = [];
    if (preg_match_all('#\$([A-Za-z_][A-Za-z0-9_]*)\s*=\s*ui_field_classes\s*\(#', $body, $assignments) > 0) {
        foreach ($assignments[1] as $assignedVariable) {
            if (preg_match(
                '#\breturn\b[^;]*\$' . preg_quote($assignedVariable, '#') . '(?![A-Za-z0-9_])#s',
                $body
            ) === 1) {
                $returnedVariables[] = $assignedVariable;
            }
        }
    }

    if ($returnsPrimitive || $returnedVariables !== []) {
        if (preg_match_all('#ui_field_classes\s*\(\s*([\'\"])([a-z]+)\\1#i', $body, $matches) > 0) {
            return array_values(array_unique(array_map('strtolower', $matches[2])));
        }
        return ['dynamic'];
    }
    foreach ($acceptedAdapters as $adapter => $metadata) {
        if (preg_match(
            '#\breturn\b[^;]*\b' . preg_quote($adapter, '#') . '\s*\(#s',
            $body
        ) === 1) {
            return $metadata['variants'];
        }
    }
    return [];
}

/** Un alias de campo válido invocado dentro del valor del atributo `class`. */
function ui_guard_field_adapter_variant_from_arguments(string $arguments, array $metadata): ?string
{
    $argumentIndex = $metadata['variant_arg'];
    if ($argumentIndex === null) {
        return count($metadata['variants']) === 1 ? $metadata['variants'][0] : null;
    }
    $parts = [];
    $depth = 0;
    $quote = null;
    $escaped = false;
    $current = '';
    $length = strlen($arguments);
    for ($i = 0; $i < $length; $i++) {
        $char = $arguments[$i];
        if ($quote !== null) {
            $current .= $char;
            if ($escaped) {
                $escaped = false;
            } elseif ($char === '\\') {
                $escaped = true;
            } elseif ($char === $quote) {
                $quote = null;
            }
            continue;
        }
        if ($char === '"' || $char === "'") {
            $quote = $char;
            $current .= $char;
        } elseif (str_contains('([{', $char)) {
            $depth++;
            $current .= $char;
        } elseif (str_contains(')]}', $char)) {
            $depth--;
            $current .= $char;
        } elseif ($char === ',' && $depth === 0) {
            $parts[] = trim($current);
            $current = '';
        } else {
            $current .= $char;
        }
    }
    $parts[] = trim($current);
    $value = $parts[$argumentIndex] ?? '';
    if ($value === '' && $metadata['variant_default'] !== null) {
        return $metadata['variant_default'];
    }
    if (preg_match('#^[\'\"](text|textarea|select|choice|file|color)[\'\"]$#i', $value, $match) !== 1) {
        return null;
    }
    return strtolower($match[1]);
}

/** ¿Una llamada de adaptador en class emite la variante esperada? */
function ui_guard_field_class_uses_adapter(string $classValue, array $adapterMetadata, ?string $expectedVariant = null): bool
{
    foreach ($adapterMetadata as $name => $metadata) {
        if (preg_match_all('#\\b' . preg_quote($name, '#') . '\\s*\\(((?:[^()]|\\([^()]*\\))*)\\)#s', $classValue, $calls) === 0) {
            continue;
        }
        foreach ($calls[1] as $arguments) {
            $variant = ui_guard_field_adapter_variant_from_arguments($arguments, $metadata);
            if ($variant !== null && in_array($variant, $metadata['variants'], true)
                && ($expectedVariant === null || $variant === $expectedVariant)
            ) {
                return true;
            }
        }
    }
    return false;
}

/** Variante que exige el tipo real del control. */
function ui_guard_field_expected_variant(string $tag, string $attributes): string
{
    if ($tag === 'select') {
        return 'select';
    }
    if ($tag === 'textarea') {
        return 'textarea';
    }
    if (preg_match(ui_guard_type_pattern(), $attributes, $match) !== 1) {
        return 'text';
    }
    $type = strtolower(($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? 'text'));
    if (preg_match('#\?\s*[\'\"](?:checkbox|radio)[\'\"]\s*:\s*[\'\"](?:checkbox|radio)[\'\"]#i', $type) === 1) {
        return 'choice';
    }
    return match ($type) {
        'checkbox', 'radio' => 'choice',
        'file' => 'file',
        'color' => 'color',
        default => 'text',
    };
}

/** Una llamada literal a la primitiva con la variante correcta. */
function ui_guard_field_class_has_core_variant(string $classValue, string $expectedVariant): bool
{
    if (preg_match_all('#\bui_field_classes\s*\(\s*[\'\"]([a-z]+)[\'\"]#i', $classValue, $matches) === 0) {
        return false;
    }
    foreach ($matches[1] as $variant) {
        if (strtolower($variant) === $expectedVariant) {
            return true;
        }
    }
    return false;
}

/**
 * Asignaciones a variables que reciben directamente un adaptador verificado.
 * Cada escritura queda ordenada por offset para invalidar reasignaciones no
 * confiables anteriores al control que consume la variable.
 *
 * @param list<string> $adapterNames
 * @return array<string, list<array{offset:int,adapter:bool}>>
 */
function ui_guard_field_adapter_variable_writes(string $contents, array $adapterMetadata): array
{
    if ($adapterMetadata === []) {
        return [];
    }
    $accepted = array_change_key_case($adapterMetadata, CASE_LOWER);
    $tokens = token_get_all($contents);
    $writes = [];
    $offset = 0;
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        $text = is_array($token) ? $token[1] : $token;
        if (is_array($token) && $token[0] === T_VARIABLE) {
            $next = $i + 1;
            while ($next < $count && is_array($tokens[$next])
                && in_array($tokens[$next][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
            ) {
                $next++;
            }
            if ($next < $count && $tokens[$next] === '=') {
                $rhs = $next + 1;
                while ($rhs < $count && is_array($tokens[$rhs])
                    && in_array($tokens[$rhs][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
                ) {
                    $rhs++;
                }
                $variants = [];
                if ($rhs < $count && is_array($tokens[$rhs]) && $tokens[$rhs][0] === T_STRING) {
                    $name = strtolower($tokens[$rhs][1]);
                    $call = $rhs + 1;
                    while ($call < $count && is_array($tokens[$call])
                        && in_array($tokens[$call][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
                    ) {
                        $call++;
                    }
                    if (isset($accepted[$name]) && ($tokens[$call] ?? null) === '(') {
                        $depth = 1;
                        $arguments = '';
                        for ($arg = $call + 1; $arg < $count && $depth > 0; $arg++) {
                            $part = $tokens[$arg];
                            $partText = is_array($part) ? $part[1] : $part;
                            if ($partText === '(') { $depth++; }
                            elseif ($partText === ')') { $depth--; }
                            if ($depth > 0) { $arguments .= $partText; }
                        }
                        $variant = ui_guard_field_adapter_variant_from_arguments($arguments, $accepted[$name]);
                        if ($variant !== null && in_array($variant, $accepted[$name]['variants'], true)) {
                            $variants[] = $variant;
                        }
                    }
                }
                $writes[$token[1]][] = ['offset' => $offset, 'variants' => $variants];
            }
        }
        $offset += strlen($text);
    }
    return $writes;
}

/**
 * Variables que una vista recibe de un `require/include __DIR__ . 'literal'`
 * anterior al control. En PHP los parciales incluidos comparten el ámbito del
 * caller; solo se siguen destinos literales presentes en el mismo paquete.
 *
 * @param array<string,string> $contentsByPath rutas reales => fuente
 * @param array<string,array<string,list<array{offset:int,variants:list<string>}>>> $writesByPath
 * @return array<string,list<array{offset:int,variants:list<string>}>>
 */
function ui_guard_field_adapter_included_variable_writes(
    string $contents,
    string $file,
    array $contentsByPath,
    array $writesByPath
): array {
    $tokens = token_get_all($contents);
    $inherited = [];
    $offset = 0;
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        $text = is_array($token) ? $token[1] : $token;
        if (is_array($token) && in_array($token[0], [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE], true)) {
            $part = $i + 1;
            while ($part < $count && is_array($tokens[$part])
                && in_array($tokens[$part][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
            ) {
                $part++;
            }
            if (($tokens[$part] ?? null) === '(') {
                $part++;
            }
            while ($part < $count && is_array($tokens[$part])
                && in_array($tokens[$part][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
            ) {
                $part++;
            }
            if (is_array($tokens[$part] ?? null) && $tokens[$part][0] === T_DIR) {
                $part++;
                while ($part < $count && is_array($tokens[$part])
                    && in_array($tokens[$part][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
                ) {
                    $part++;
                }
                if (($tokens[$part] ?? null) === '.') {
                    $part++;
                    while ($part < $count && is_array($tokens[$part])
                        && in_array($tokens[$part][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
                    ) {
                        $part++;
                    }
                    if (is_array($tokens[$part] ?? null) && $tokens[$part][0] === T_CONSTANT_ENCAPSED_STRING) {
                        $literal = $tokens[$part][1];
                        $relative = stripcslashes(substr($literal, 1, -1));
                        $target = realpath(dirname($file) . '/' . $relative);
                        if ($target !== false && isset($contentsByPath[$target], $writesByPath[$target])) {
                            foreach ($writesByPath[$target] as $variable => $writes) {
                                $lastWrite = end($writes);
                                if ($lastWrite !== false) {
                                    $inherited[$variable][] = ['offset' => $offset, 'variants' => $lastWrite['variants']];
                                }
                            }
                        }
                    }
                }
            }
        }
        $offset += strlen($text);
    }
    return $inherited;
}

/** ¿La variable de `class` conserva el último valor asignado antes del control? */
function ui_guard_field_class_uses_adapter_variable(
    string $classValue,
    array $writes,
    int $tagOffset,
    ?string $expectedVariant = null
): bool
{
    if (preg_match_all('#\$([A-Za-z_][A-Za-z0-9_]*)\b#', $classValue, $matches) === 0) {
        return false;
    }
    foreach (array_unique($matches[1]) as $name) {
        $lastWrite = null;
        foreach ($writes['$' . $name] ?? [] as $write) {
            if ($write['offset'] >= $tagOffset) {
                break;
            }
            $lastWrite = $write;
        }
        $variants = $lastWrite['variants'] ?? [];
        if ($variants !== [] && ($expectedVariant === null || in_array($expectedVariant, $variants, true))) {
            return true;
        }
    }
    return false;
}

/**
 * Un valor de `class` INTERPOLADO que trae una de esas claves publicadas.
 *
 * Se exige la marca de interpolacion -`${...}` o la concatenacion `' +`/`+ '`-
 * ademas de la clave: `class="field_text"` a secas es un nombre de clase CSS,
 * no un puente.
 */
function ui_guard_field_class_bridges(string $classValue, array $keys): bool
{
    if ($keys === [] || preg_match('#\$\{|\'\s*\+|\+\s*\'#', $classValue) !== 1) {
        return false;
    }
    foreach ($keys as $key) {
        if (preg_match('#(?:^|[^A-Za-z0-9_])' . preg_quote($key, '#') . '(?![A-Za-z0-9_])#', $classValue) === 1) {
            return true;
        }
    }
    return false;
}

/**
 * Igual que `ui_guard_scan_fields()`, pero devuelve ademas el ATRIBUTO de cada
 * infractor.
 *
 * Lo necesita la guarda de campo para anclar sus declaraciones al marcado y no
 * al numero de linea: una linea se mueve cada vez que alguien edita por encima,
 * y una declaracion caducada por desplazamiento no distingue de una caducada
 * porque el campo se migro.
 *
 * @return array{0:int,1:array<string,list<string>>,2:array<string,list<array{linea:int,atributos:string,sitio:string}>>}
 */
function ui_guard_scan_fields_detailed(array $files, string $baseDir, bool $requireMatchingVariant = false): array
{
    $tagPattern = ui_guard_field_tag_pattern();
    $classPattern = ui_guard_class_pattern();
    $typePattern = ui_guard_type_pattern();
    $adoptaPattern = ui_guard_field_adopts_pattern();
    $fieldAdapterMetadata = ui_guard_field_adapter_metadata($files);
    $fieldAdapters = array_keys($fieldAdapterMetadata);

    $contentsByPath = [];
    foreach ($files as $file) {
        $real = realpath($file);
        if ($real !== false) {
            $contentsByPath[$real] = (string) file_get_contents($file);
        }
    }
    $writesByPath = [];
    foreach ($contentsByPath as $file => $contents) {
        $writesByPath[$file] = ui_guard_field_adapter_variable_writes($contents, $fieldAdapterMetadata);
    }

    $vistos = 0;
    $infractores = [];
    $sitios = [];
    foreach ($files as $absolute) {
        $relative = ui_guard_relative($absolute, $baseDir);
        $real = realpath($absolute);
        $contents = $real !== false ? ($contentsByPath[$real] ?? '') : '';
        if ($contents === '') {
            continue;
        }
        $matches = ui_guard_tags($contents, $tagPattern);
        if ($matches === []) {
            continue;
        }
        $bridgeKeys = ui_guard_field_bridge_keys($contents);
        $adapterVariableWrites = ui_guard_field_adapter_variable_writes($contents, $fieldAdapterMetadata);
        foreach (ui_guard_field_adapter_included_variable_writes($contents, $absolute, $contentsByPath, $writesByPath) as $variable => $writes) {
            foreach ($writes as $write) {
                $adapterVariableWrites[$variable][] = $write;
            }
        }
        foreach ($adapterVariableWrites as &$writes) {
            usort($writes, static fn (array $a, array $b): int => $a['offset'] <=> $b['offset']);
        }
        unset($writes);
        foreach ($matches as $set) {
            $attributes = $set['attributes'];
            $type = '';
            if (preg_match($typePattern, $attributes, $typeMatch) === 1) {
                $type = strtolower(($typeMatch[1] ?? '') !== '' ? $typeMatch[1] : ($typeMatch[2] ?? ''));
                if (in_array($type, ['hidden', 'range'], true)) {
                    continue;
                }
            }
            $vistos++;
            // CoreFilePond owns the visible upload surface and hides/replaces
            // this native source input. Count it, but do not require field
            // classes on markup that never reaches a pixel.
            if (($type ?? '') === 'file'
                && preg_match('#(?:^|\\s)data-core-filepond(?:\\s|=|$)#', $attributes) === 1
            ) {
                continue;
            }
            $classValue = '';
            if (preg_match($classPattern, $attributes, $classMatch) === 1) {
                $classValue = ($classMatch[1] ?? '') !== '' ? $classMatch[1] : ($classMatch[2] ?? '');
            }
            if (!$requireMatchingVariant && preg_match($adoptaPattern, $classValue) === 1) {
                continue;
            }
            if ($requireMatchingVariant) {
                $expectedVariant = ui_guard_field_expected_variant($set['tag'], $attributes);
                if (ui_guard_field_class_has_core_variant($classValue, $expectedVariant)) {
                    continue;
                }
                if (preg_match('#(?:^|\s)ui-field(?:--([a-z]+))?(?:\s|$)#', $classValue, $componentMatch) === 1
                    && (($componentMatch[1] ?? 'text') === $expectedVariant)
                ) {
                    continue;
                }
                if (ui_guard_field_class_uses_adapter($classValue, $fieldAdapterMetadata, $expectedVariant)) {
                    continue;
                }
                if (ui_guard_field_class_uses_adapter_variable(
                    $classValue,
                    $adapterVariableWrites,
                    $set['offset'],
                    $expectedVariant
                )) {
                    continue;
                }
            } else {
                if (ui_guard_field_class_uses_adapter($classValue, $fieldAdapterMetadata)) {
                    continue;
                }
                if (ui_guard_field_class_uses_adapter_variable($classValue, $adapterVariableWrites, $set['offset'])) {
                    continue;
                }
            }
            if (ui_guard_field_class_bridges($classValue, $bridgeKeys)) {
                continue;
            }
            $line = $set['line'];
            $sitio = $relative . ':' . $line;
            $infractores[$relative][] = $sitio;
            $sitios[$relative][] = ['linea' => $line, 'atributos' => $attributes, 'sitio' => $sitio];
        }
    }
    return [$vistos, $infractores, $sitios];
}

/**
 * @return array{0:int,1:array<string,list<string>>}
 */
function ui_guard_scan_fields(array $files, string $baseDir, bool $requireMatchingVariant = false): array
{
    [$vistos, $infractores] = ui_guard_scan_fields_detailed($files, $baseDir, $requireMatchingVariant);
    return [$vistos, $infractores];
}

/* -------------------------------------------------------------------------
 * 4. BOTON. Origen: `tests/ui_button_handwritten_guard_test.php`.
 * ---------------------------------------------------------------------- */

/** Los nombres que tienen -o tenian- piel propia en la hoja escrita a mano. */
function ui_guard_button_legacy_alias_pattern(): string
{
    return '#\b(?:core-action|core-pines-modal__(?:primary|secondary|danger)-action)\b#';
}

/** Un atributo `class` que ya pasa por la primitiva del boton. */
function ui_guard_button_adopts_pattern(): string
{
    return '#(?:\bui_button_classes\s*\(|(?:^|\s)ui-btn(?:\s|$))#';
}

/** Quita las islas PHP de un valor de atributo. */
function ui_guard_strip_php(string $value): string
{
    return (string) preg_replace('#<\?(?:php|=).*?(?:\?>|$)#s', ' ', $value);
}

/**
 * Las fichas del atributo, ya sin islas PHP.
 *
 * @return list<string>
 */
function ui_guard_units(string $value): array
{
    $plain = trim((string) preg_replace('/\s+/', ' ', ui_guard_strip_php($value)));
    return array_values(array_filter(explode(' ', $plain), static fn (string $u): bool => $u !== ''));
}

/**
 * Solo el estado en REPOSO. Un `hover:text-red-700` sobre un boton enmarcado
 * no lo convierte en destructivo: lo deja siendo secundario con un aviso.
 *
 * @param list<string> $units
 * @return list<string>
 */
function ui_guard_resting(array $units): array
{
    return array_values(array_filter($units, static fn (string $u): bool => !preg_match(
        '#^(hover|focus|focus-visible|focus-within|active|disabled|group-hover|group-focus|group-focus-within|peer-hover|peer-checked|aria-[a-z-]+|data-\[[^\]]*\]|sm|md|lg|xl|2xl|dark|print|motion-safe|motion-reduce|first|last|odd|even|has-\[[^\]]*\]):#',
        $u
    )));
}

/**
 * ¿Hay alguna ficha que case?
 *
 * @param list<string> $units
 */
function ui_guard_any(array $units, string $pattern): bool
{
    foreach ($units as $u) {
        if (preg_match($pattern, $u) === 1) {
            return true;
        }
    }
    return false;
}

/**
 * Que elementos se miran como botones. Un `<span>` o un `<label>` con el mismo
 * par de tono es una insignia o una etiqueta enmarcada, no un control.
 */
function ui_guard_is_button_element(string $tag): bool
{
    return in_array($tag, ['button', 'a'], true);
}

/**
 * Forma A del boton: la variante que el marcado ya declara, o null si eso no
 * es un boton.
 */
function ui_guard_handwritten_variant(string $classValue, string $tag): ?string
{
    $all = ui_guard_units($classValue);
    $rest = ui_guard_resting($all);

    // El par exacto que ya vigilaba la fase 1, en CUALQUIER elemento.
    if (ui_guard_any($rest, '#^bg-tertiary$#') && ui_guard_any($rest, '#^text-white$#')) {
        return 'primary';
    }

    // Que NO es un boton, por definicion y no por olvido.
    if (ui_guard_any($all, '#^(hover:)?underline$#')) {
        return null; // un enlace subrayado es un enlace
    }
    if (!ui_guard_any($rest, '#^p[xy]?-#') && !ui_guard_any($rest, '#^(?:min-)?h-#') && !ui_guard_any($rest, '#^w-\d#')) {
        return null; // sin caja no hay boton, hay texto pulsable
    }
    if (ui_guard_any($rest, '#^border-[trblxy](-|$)#') && !ui_guard_any($rest, '#^border$#')) {
        return null; // un filete lateral separa, no enmarca
    }
    if (ui_guard_any($rest, '#^text-left$#') || ui_guard_any($rest, '#^justify-between$#')) {
        return null; // fila de lista o renglon de menu
    }
    if (ui_guard_any($rest, '#^border-dashed$#') || ui_guard_any($rest, '#^flex-col$#')) {
        return null; // zona de soltar o tarjeta apilada
    }

    // Resto de la familia oscura -RELLENO OSCURO + CONTENIDO CLARO-, restringida
    // a <button>/<a> porque `bg-primary` y los tonos 700-950 tambien pintan
    // tarjetas, fichas y chips que no son botones.
    if (ui_guard_is_button_element($tag)
        && ui_guard_any($rest, '#^bg-(?:primary|black|(?:slate|gray|zinc|neutral|stone)-(?:700|800|900|950))$#')
        && ui_guard_any($rest, '#^text-white$#')) {
        return 'primary';
    }

    if (ui_guard_any($rest, '#^text-(red|rose)-\d{3}$#')
        || (ui_guard_any($rest, '#^bg-(red|rose)-\d{3}$#') && ui_guard_any($rest, '#^text-white$#'))) {
        return 'danger';
    }
    if (ui_guard_any($rest, '#^border-(secondary/\d+|neutral|slate-[23]00|gray-[23]00)$#')
        && ui_guard_any($rest, '#^text-(primary|secondary|slate-[67]00)$#')) {
        return 'secondary';
    }
    if (!ui_guard_any($rest, '#^bg-#')
        && !ui_guard_any($rest, '#^border(-|$)#')
        && ui_guard_any($rest, '#^text-secondary$#')
        && ui_guard_any($all, '#^hover:text-(primary|tertiary)$#')) {
        return 'ghost';
    }

    return null;
}

/* -------------------------------------------------------------------------
 * 5. INSIGNIA. Origen: `tests/ui_badge_handwritten_guard_test.php`.
 * ---------------------------------------------------------------------- */

/** Los matices de la paleta de Tailwind, alternados para una expresion. */
function ui_guard_hues(): string
{
    return 'slate|gray|grey|zinc|neutral|stone|red|orange|amber|yellow|lime|green|'
        . 'emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';
}

/** Utilidades que pueden aparecer en una cadena que es SOLO paleta. */
function ui_guard_palette_token_pattern(): string
{
    return '#^(?:border|font-(?:semibold|bold|medium)|(?:bg|text|border)-(?:' . ui_guard_hues() . ')-\d{2,3}(?:/\d{1,3})?)$#';
}

/** ¿La cadena lleva un par de tono real (fondo y texto del mismo matiz)? */
function ui_guard_has_tone_pair(string $value): bool
{
    $hues = ui_guard_hues();
    if (preg_match('#\bbg-(' . $hues . ')-\d{2,3}(?:/\d{1,3})?\b#', $value, $match) !== 1) {
        return false;
    }
    return preg_match('#\btext-' . $match[1] . '-\d{2,3}\b#', $value) === 1;
}

/** Forma A de la insignia: cadena entrecomillada que es SOLO paleta. */
function ui_guard_is_handwritten_palette(string $value): bool
{
    $tokens = preg_split('/\s+/', trim($value)) ?: [];
    $count = count($tokens);
    if ($count < 2 || $count > 8) {
        return false;
    }
    $paletteToken = ui_guard_palette_token_pattern();
    foreach ($tokens as $token) {
        if (preg_match($paletteToken, $token) !== 1) {
            return false;
        }
    }
    return ui_guard_has_tone_pair($value);
}

/**
 * Forma B de la insignia: atributo class con forma de pildora y color literal.
 */
function ui_guard_is_handwritten_chip(string $classValue): bool
{
    $hasRadius = preg_match('#\brounded-(?:xs|sm|md|lg|xl|2xl|3xl|full)\b#', $classValue) === 1
        || preg_match('#\brounded\b(?!-)#', $classValue) === 1;
    if (!$hasRadius) {
        return false;
    }
    $microType = preg_match('#\blabel-mono\b#', $classValue) === 1
        || preg_match('#\btext-\[(?:8|9|10|11)px\]#', $classValue) === 1
        || preg_match('#\btext-xs\b#', $classValue) === 1;
    if (!$microType) {
        return false;
    }
    if (preg_match('#\bpx-[\d.]+\b#', $classValue) !== 1) {
        return false;
    }
    $hasVerticalPadding = preg_match('#\bpy-(?:0\.5|1|1\.5|2)\b#', $classValue) === 1
        || preg_match('#\bh-\d+(?:\.\d+)?\b#', $classValue) === 1;
    if (!$hasVerticalPadding) {
        return false;
    }
    if (preg_match('#\bhover:#', $classValue) === 1) {
        return false;
    }
    return ui_guard_has_tone_pair($classValue);
}

/**
 * Forma D de la insignia: GEOMETRIA DE PILDORA, sin mirar el color.
 *
 * Radio, relleno horizontal, relleno vertical (o altura fija) y
 * micro-tipografia. El arbol dejo de escribir insignias con matices de
 * Tailwind y las escribe con tokens del tema, que las Formas A y B rechazan
 * por construccion.
 */
function ui_guard_badge_shape_geometry(string $classValue): bool
{
    $hasRadius = preg_match('#\brounded-(?:xs|sm|md|lg|xl|2xl|3xl|full)\b#', $classValue) === 1
        || preg_match('#\brounded\b(?!-)#', $classValue) === 1;
    if (!$hasRadius) {
        return false;
    }
    if (preg_match('#\bpx-[\d.]+\b#', $classValue) !== 1) {
        return false;
    }
    $microType = preg_match('#\blabel-mono\b#', $classValue) === 1
        || preg_match('#\btext-\[(?:8|9|10|11)px\]#', $classValue) === 1
        || preg_match('#\btext-xs\b#', $classValue) === 1;
    if (!$microType) {
        return false;
    }
    return preg_match('#\bpy-(?:0\.5|1|1\.5|2|3)\b#', $classValue) === 1
        || preg_match('#\bh-\d+(?:\.\d+)?\b#', $classValue) === 1;
}

/** Discriminante 1 de la Forma D: no es un control seleccionable. */
function ui_guard_badge_is_control(string $attributes): bool
{
    return preg_match(
        '#(?:\brole="(?:button|tab|option|switch|menuitem)"|@click|x-on:|hx-(?:get|post|put|delete|patch)|tabindex|onclick|(?:^|\s)(?::|x-bind:)?data-selected(?:\s|=|$)|ui_selectable_classes\s*\()#',
        $attributes
    ) === 1;
}

/** Discriminante 2 de la Forma D: no es un tooltip ni un popover. */
function ui_guard_badge_is_overlay(string $classValue, string $attributes): bool
{
    return preg_match(
        '#\b(?:absolute|fixed|pointer-events-none|group-hover:block|group-focus-within:block|peer-hover:|invisible)\b#',
        $classValue
    ) === 1 || preg_match('#\b(?:data-tooltip|popover|x-tooltip|title=)#', $attributes) === 1;
}

/** Discriminante 3 de la Forma D: no es un contenedor de bloque. */
function ui_guard_badge_is_block_container(string $classValue): bool
{
    return preg_match(
        '#\b(?:w-full|block|grid|flex-col|space-y-|divide-y|overflow-auto|overflow-y|max-h-|min-h-)\b#',
        $classValue
    ) === 1;
}

/**
 * Dos mapas de rangos por fichero:
 *   - `span`: el VALOR del atributo `class` de cada `<span>`.
 *   - `tag`:  el bloque de atributos de CUALQUIER etiqueta.
 *
 * Sirven para que la Forma A distinga una paleta que vive en el `class` de una
 * insignia de otra que vive en el `class` de un BANNER.
 *
 * @return array{span: list<array{0:int,1:int}>, tag: list<array{0:int,1:int}>}
 */
function ui_guard_badge_ranges_of(string $source): array
{
    $spanRanges = [];
    $tagRanges = [];
    $shadow = ui_guard_shadow_of($source);
    if (preg_match_all(ui_guard_tag_pattern(), $shadow, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
        foreach ($matches as $set) {
            $attrStart = $set[2][1];
            $attrText = substr($source, $attrStart, strlen($set[2][0]));
            $tagRanges[] = [$attrStart, $attrStart + strlen($attrText)];
            if (strtolower($set[1][0]) !== 'span') {
                continue;
            }
            if (preg_match(ui_guard_class_pattern(), $attrText, $classMatch, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }
            $value = ($classMatch[1][0] ?? '') !== '' ? $classMatch[1] : ($classMatch[2] ?? ['', -1]);
            if ($value[1] < 0) {
                continue;
            }
            $spanRanges[] = [$attrStart + $value[1], $attrStart + $value[1] + strlen($value[0])];
        }
    }
    return ['span' => $spanRanges, 'tag' => $tagRanges];
}

/**
 * Las cadenas entrecomilladas de una linea, DOS BARRIDOS, UNO POR TIPO DE
 * COMILLA.
 *
 * El extractor anterior emparejaba comillas de izquierda a derecha SIN
 * distinguir `'` de `"`: en una linea donde el `"` que abre `class=` y el `'`
 * que abre `$profile['is_active']` caen en la misma pareja, la paridad quedaba
 * desplazada un puesto y los CONTENIDOS pasaban a ser delimitadores.
 *
 * @return list<string>
 */
function ui_guard_quoted_strings(string $line): array
{
    $quoted = [];
    if (preg_match_all('#\'([^\'\n]*)\'#', $line, $singleMatches) > 0) {
        $quoted = array_merge($quoted, $singleMatches[1]);
    }
    if (preg_match_all('#"([^"\n]*)"#', $line, $doubleMatches) > 0) {
        $quoted = array_merge($quoted, $doubleMatches[1]);
    }
    return $quoted;
}

/* -------------------------------------------------------------------------
 * 6. SELECCIONADO. Origen: `tests/ui_selected_handwritten_guard_test.php`.
 * ---------------------------------------------------------------------- */

/** Un token de PIEL: cambia el aspecto, no la visibilidad ni la caja. */
function ui_guard_is_skin_token(string $u): bool
{
    if (preg_match('#^(?:hover|focus|focus-visible|focus-within|active|group-hover|group-focus|peer-checked|disabled|sm|md|lg|xl|2xl|dark|print|motion-safe|motion-reduce):#', $u) === 1) {
        return false;
    }
    return preg_match('#^(?:bg-|text-(?!left|right|center|justify|wrap|nowrap|balance)|border-(?!\d)|ring-|shadow|font-(?:bold|semibold|medium|display))#', $u) === 1;
}

/** La condicion tiene forma de SELECCION. */
function ui_guard_looks_like_selection(string $cond): bool
{
    $cond = trim($cond);
    if ($cond === '') {
        return false;
    }
    // Magnitud, vacio y cardinalidad describen deshabilitado o severidad.
    if (preg_match('#[<>]=?|\bempty\s*\(|\bcount\s*\(#', $cond) === 1) {
        return false;
    }
    if (preg_match('#===|==#', $cond) === 1) {
        return true;
    }
    return preg_match('#\b\$?\w*(?:[Aa]ctive|[Aa]ctivo|[Ss]elected|[Cc]urrent|[Ee]nabled)\w*\b#', $cond) === 1;
}

/**
 * Parte un ternario de primer nivel `cond ? a : b`; null si no lo hay.
 *
 * @return array{0:string,1:string,2:string}|null
 */
function ui_guard_split_ternary(string $expr): ?array
{
    $len = strlen($expr);
    $depth = 0;
    $quote = null;
    $question = -1;
    for ($i = 0; $i < $len; $i++) {
        $ch = $expr[$i];
        if ($quote !== null) {
            if ($ch === '\\') { $i++; continue; }
            if ($ch === $quote) { $quote = null; }
            continue;
        }
        if ($ch === "'" || $ch === '"') { $quote = $ch; continue; }
        if ($ch === '(' || $ch === '[' || $ch === '{') { $depth++; continue; }
        if ($ch === ')' || $ch === ']' || $ch === '}') { $depth--; continue; }
        if ($depth !== 0) { continue; }
        if ($ch === '?') {
            if ($i + 1 < $len && $expr[$i + 1] === '?') { $i++; continue; }
            $question = $i;
            break;
        }
    }
    if ($question < 0) {
        return null;
    }
    $depth = 0;
    $quote = null;
    $colon = -1;
    for ($i = $question + 1; $i < $len; $i++) {
        $ch = $expr[$i];
        if ($quote !== null) {
            if ($ch === '\\') { $i++; continue; }
            if ($ch === $quote) { $quote = null; }
            continue;
        }
        if ($ch === "'" || $ch === '"') { $quote = $ch; continue; }
        if ($ch === '(' || $ch === '[' || $ch === '{') { $depth++; continue; }
        if ($ch === ')' || $ch === ']' || $ch === '}') { $depth--; continue; }
        if ($depth !== 0) { continue; }
        if ($ch === '?') { return null; }
        if ($ch === ':') {
            if ($i + 1 < $len && $expr[$i + 1] === ':') { $i++; continue; }
            $colon = $i;
            break;
        }
    }
    if ($colon < 0) {
        return null;
    }
    return [
        substr($expr, 0, $question),
        substr($expr, $question + 1, $colon - $question - 1),
        substr($expr, $colon + 1),
    ];
}

/**
 * Los literales de clase que hay dentro de una rama.
 *
 * @return list<string>
 */
function ui_guard_branch_tokens(string $branch): array
{
    preg_match_all('#[\'"]([^\'"]*)[\'"]#', $branch, $matches);
    $tokens = [];
    foreach ($matches[1] as $literal) {
        foreach (preg_split('/\s+/', trim($literal)) as $token) {
            if ($token !== '' && ui_guard_is_skin_token($token)) {
                $tokens[] = $token;
            }
        }
    }
    sort($tokens);
    return $tokens;
}

/** FORMA C: la piel de un seleccionado pintada por `classList`. */
function ui_guard_selected_classlist_pattern(): string
{
    return '#classList\.(toggle|add|remove)\(\s*[\'"]([^\'"]+)[\'"]\s*(?:,\s*([^)]*))?\)#';
}

/** El nombre de bandera o el contexto que delata que eso es una SELECCION. */
function ui_guard_selected_flag_pattern(): string
{
    return '#\b(?:isActive|isSelected|isCurrent|activeView|activeIndex|selected|active|current|enabled)\b#';
}

/** FORMA C bis: un array de JavaScript que guarda la piel del seleccionado. */
function ui_guard_selected_class_array_pattern(): string
{
    return '#(?:const|let|var)\s+(\w*(?:[Aa]ctive|[Ii]dle|[Ss]elected)\w*)\s*=\s*\[([^\]]*)\]#';
}

/** FORMA E: la piel guardada en una clave `active_class`/`inactive_class`. */
function ui_guard_selected_array_key_pattern(): string
{
    return "#'(?:active|inactive|selected|idle)_class(?:es)?'\s*=>\s*[^,\n]+,#";
}

/** FORMA A/B: la isla PHP dentro del valor de un `class`. */
function ui_guard_php_island_pattern(): string
{
    return '#<\?(?:php\s+echo|php|=)(.*?)(?:\?>|$)#s';
}

/** FORMA B: el `:class` / `x-bind:class` de Alpine. */
function ui_guard_alpine_class_pattern(): string
{
    return '#\s(?::|x-bind:)class=(?:"([^"]*)"|\'([^\']*)\')#s';
}

/** Lo que hace de un elemento un CONTROL a ojos de la guarda del seleccionado. */
function ui_guard_selected_is_control(string $tag, string $attributes): bool
{
    return in_array($tag, ['button', 'a'], true)
        || preg_match('#\b(?:hx-get|hx-post|@click|x-on:click|onclick)|role="(?:tab|option)"#', $attributes) === 1;
}

/* -------------------------------------------------------------------------
 * 7. LA PRIMITIVA DENTRO DE UN `<script>`.
 *
 * Una llamada a la primitiva que se cuela sin etiqueta PHP dentro de un bloque
 * `<script>` viaja literal al navegador y lanza `ReferenceError`. Eso no
 * estropea un elemento: revienta el arranque de la vista entera.
 * ---------------------------------------------------------------------- */

/**
 * Tramos [inicio, fin] del fuente que son HTML crudo dentro de un `<script>`.
 *
 * Origen: `tests/ui_badge_handwritten_guard_test.php`. Usa el tokenizador de
 * PHP, asi que un `<script>` citado dentro de una cadena PHP no cuenta.
 *
 * @return list<array{0:int,1:int}>
 */
function ui_guard_raw_script_ranges(string $source): array
{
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
}

/**
 * Bloques `<script>` cuyo cuerpo, YA SIN ISLAS PHP, menciona una primitiva.
 *
 * Origen: FORMA C de `tests/ui_field_handwritten_guard_test.php`. Se busca por
 * SUBCADENA, igual que alli, no por expresion regular: cambiar el criterio de
 * busqueda al factorizarlo habria sido justo lo que esta extraccion evita.
 *
 * Es la variante que no necesita que el fichero tokenice como PHP, asi que
 * sirve igual para un `.js`.
 *
 * @param list<string> $needles nombres de primitiva, p. ej. `ui_field_classes`
 * @return list<array{line:int, needle:string}> uno por bloque, como la guarda
 */
function ui_guard_literal_primitive_in_script(string $source, array $needles): array
{
    $present = false;
    foreach ($needles as $needle) {
        if (str_contains($source, $needle)) {
            $present = true;
            break;
        }
    }
    if (!$present) {
        return [];
    }
    /*
     * LAS ETIQUETAS SE LOCALIZAN SOBRE LA SOMBRA. Es la ceguera 3 de la
     * cabecera, y aqui no es teorica: `modules/_plantilla/views/servicios.php`
     * DOCUMENTA este mismo defecto en un comentario PHP, y para hacerlo
     * escribe `<script>` y `ui_button_classes('primary')` dentro del
     * comentario. Un patron que empareja `<script...>` con el siguiente
     * `</script>` del fuente une ese comentario con el bloque real de mas
     * abajo y da el fichero por infractor: el modulo de referencia salia
     * sucio por explicar bien el problema que no tiene.
     *
     * La sombra sustituye `<` y `>` DENTRO de las islas PHP -comentarios
     * incluidos, que son parte de la isla-, asi que ese `<script>` deja de
     * abrir nada. Conserva la longitud, de modo que los desplazamientos
     * siguen valiendo y el cuerpo se lee del FUENTE ORIGINAL.
     *
     * El cierre `$` de la isla es el mismo que usa el despojado de abajo: un
     * fichero que abre PHP y no vuelve a cerrar tapa hasta el final.
     */
    $shadow = (string) preg_replace_callback(
        '#<\?(?:php|=).*?(?:\?>|$)#s',
        static fn (array $match): string => strtr($match[0], ['<' => '-', '>' => '-']),
        $source
    );
    if (preg_match_all('#<script\b[^>]*>(.*?)</script>#si', $shadow, $blocks, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
        return [];
    }
    $found = [];
    foreach ($blocks as $block) {
        $rawBody = substr($source, $block[1][1], strlen($block[1][0]));
        $body = (string) preg_replace('#<\?(?:php|=).*?(?:\?>|$)#s', ' ', $rawBody);
        foreach ($needles as $needle) {
            if (str_contains($body, $needle)) {
                $found[] = [
                    'line' => ui_guard_line_of($source, $block[0][1]),
                    'needle' => $needle,
                ];
                break;
            }
        }
    }
    return $found;
}

/** Las primitivas de UI del core, para buscarlas por nombre. */
function ui_guard_primitive_call_pattern(): string
{
    return '#\bui_(?:field|button|badge|selectable|label_dot|selected)_[a-z_]*\s*\(#';
}

/* -------------------------------------------------------------------------
 * 8. LA CLASE COMPUESTA POR INTERPOLACION.
 *
 * Tailwind 4 extrae leyendo el TEXTO del fichero. Una clase partida por una
 * isla PHP o por un `${...}` de JavaScript NO EXISTE como texto, asi que no se
 * emite ninguna regla y el elemento se queda sin esa piel SIN NINGUN ERROR: ni
 * consola, ni fallo de compilacion, ni pantalla rota. Es el defecto que la
 * prueba de contrato de cada primitiva vigila contra `compiled.css`; aqui se
 * mira en el fuente, que es lo unico que tiene un modulo externo.
 *
 * LA REGLA ES DE PEGADO, NO DE PRESENCIA. Una isla que ocupa una ficha ENTERA
 * -`class="<?php echo ui_button_classes('primary'); ?> inline-flex"`- es
 * exactamente como se adopta una primitiva y NO se marca. Solo se marca la
 * isla PEGADA a un prefijo o a un sufijo de utilidad: `bg-<?= $tono ?>-500`,
 * `text-${tone}-600`. Ahi la ficha resultante no existe en ningun fichero.
 * ---------------------------------------------------------------------- */

/**
 * Las fichas de un valor de `class` partidas por una interpolacion.
 *
 * @return list<string> el fragmento pegado, tal cual aparece
 */
function ui_guard_interpolated_class_fragments(string $classValue): array
{
    $fragments = [];
    // Islas PHP y sustituciones de plantilla de JavaScript.
    $islandPattern = '#<\?(?:php|=).*?(?:\?>|$)|\$\{[^}]*\}#s';
    if (preg_match_all($islandPattern, $classValue, $matches, PREG_OFFSET_CAPTURE) === 0) {
        return [];
    }
    foreach ($matches[0] as [$island, $start]) {
        $end = $start + strlen($island);

        $beforeStart = strrpos(substr($classValue, 0, $start), ' ');
        $before = $beforeStart === false ? substr($classValue, 0, $start) : substr($classValue, $beforeStart + 1, $start - $beforeStart - 1);

        $afterRaw = substr($classValue, $end);
        $afterEnd = strcspn($afterRaw, " \t\r\n");
        $after = substr($afterRaw, 0, $afterEnd);

        // Prefijo de utilidad pegado por delante: `bg-`, `text-`, `hover:`,
        // `border-secondary/` -la opacidad tambien se extrae por texto-.
        $gluedBefore = $before !== '' && preg_match('#^[a-z][a-z0-9-]*[-:/]$#', $before) === 1;
        // Sufijo pegado por detras: `-500`, `/40`, `-[6px]`, `0`.
        $gluedAfter = $after !== '' && preg_match('#^[a-z0-9\-/\[]#i', $after) === 1;

        if (!$gluedBefore && !$gluedAfter) {
            continue;
        }
        $fragments[] = trim($before . $island . $after);
    }
    return $fragments;
}

/* -------------------------------------------------------------------------
 * 9. EL MATIZ DE LA PALETA DONDE DEBERIA IR UN TOKEN DEL TEMA.
 *
 * Las tres guardas que lo vigilan lo hacen sobre `helpers.php` -«ninguna
 * cadena de la primitiva usa un matiz de la paleta de Tailwind»-. Un modulo no
 * tiene primitiva propia: escribe el matiz en el marcado, y ahi es donde se
 * mira.
 * ---------------------------------------------------------------------- */

/**
 * Las utilidades de un valor de `class` que fijan un matiz de la paleta de
 * Tailwind en vez de un token del tema.
 *
 * @return list<string>
 */
function ui_guard_palette_hue_utilities(string $classValue): array
{
    $pattern = '#\b(?:bg|text|border|ring|from|via|to|fill|stroke|decoration|divide|outline|accent|shadow)-(?:'
        . ui_guard_hues() . ')-\d{2,3}(?:/\d{1,3})?\b#';
    if (preg_match_all($pattern, ui_guard_strip_php($classValue), $matches) === 0) {
        return [];
    }
    return array_values(array_unique($matches[0]));
}

/* -------------------------------------------------------------------------
 * 10. LA PILDORA QUE PINTA UNA HOJA ESCRITA DENTRO DE LA VISTA.
 *
 * Las cuatro guardas de esta serie leen el atributo `class`. Un color escrito
 * en un `<style>` de la propia vista NO esta ahi, asi que ninguna lo veia: la
 * insignia de estado del listado de formularios vivio toda la serie con sus
 * tres `rgba()` a mano sin que nada la contara. Y no es un escondite menor,
 * es el PEOR: esa hoja no esta en ninguna capa, de modo que gana a
 * `@layer components` -donde vive `.ui-field`- y a `@layer utilities` -donde
 * viven las clases que emiten las primitivas-. Un marcado que adopte la
 * primitiva teniendo encima una regla asi queda adoptado en el marcado y
 * pisado en la pantalla: adopcion falsa con la guarda en verde.
 *
 * QUE CUENTA COMO PILDORA. Radio de capsula -`999px`/`9999px`-, relleno, y
 * alguna propiedad que decida color. Se descarta la MARCA REDONDA -la que fija
 * `width` Y `height`-: un avatar, un paso numerado o una casilla son circulos,
 * no insignias de texto, y la escala de la insignia no los cubre.
 * ---------------------------------------------------------------------- */

/**
 * Las pildoras que pinta una hoja escrita dentro del fichero.
 *
 * @return list<array{selector:string,linea:int,cuerpo:string}>
 */
function ui_guard_local_sheet_pill_rules(string $source): array
{
    // Las islas PHP se apagan igual que en `ui_guard_literal_primitive_in_script()`:
    // un `<style>` citado dentro de un comentario PHP no abre ninguna hoja.
    $shadow = (string) preg_replace_callback(
        '#<\?(?:php|=).*?(?:\?>|$)#s',
        static fn (array $match): string => strtr($match[0], ['<' => '-', '>' => '-']),
        $source
    );
    if (preg_match_all('#<style\b[^>]*>(.*?)</style>#si', $shadow, $blocks, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
        return [];
    }

    $rules = [];
    foreach ($blocks as $block) {
        $offset = $block[1][1];
        $sheet = substr($source, $offset, strlen($block[1][0]));
        // Los comentarios CSS se apagan conservando la longitud: los
        // desplazamientos siguen valiendo para contar la linea.
        $sheet = (string) preg_replace_callback(
            '#/\*.*?\*/#s',
            static fn (array $match): string => str_repeat(' ', strlen($match[0])),
            $sheet
        );

        if (preg_match_all('#([^{}]+)\{([^{}]*)\}#s', $sheet, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
            continue;
        }
        foreach ($matches as $match) {
            $selector = trim((string) preg_replace('/\s+/', ' ', $match[1][0]));
            $body = trim((string) preg_replace('/\s+/', ' ', $match[2][0]));
            if ($selector === '' || str_starts_with($selector, '@')) {
                continue;
            }
            if (preg_match('#border-radius\s*:\s*9{3,4}px#i', $body) !== 1) {
                continue;
            }
            if (preg_match('#(?:^|;|\s)(?:background|background-color|color|border-color|border)\s*:#i', $body) !== 1) {
                continue;
            }
            if (preg_match('#(?:^|;|\s)padding\s*:#i', $body) !== 1) {
                continue;
            }
            // Marca redonda, no insignia de texto.
            if (preg_match('#(?:^|;|\s)width\s*:#i', $body) === 1 && preg_match('#(?:^|;|\s)height\s*:#i', $body) === 1) {
                continue;
            }
            $rules[] = [
                'selector' => $selector,
                'linea' => ui_guard_line_of($source, $offset + $match[1][1]),
                'cuerpo' => $body,
            ];
        }
    }

    return $rules;
}
