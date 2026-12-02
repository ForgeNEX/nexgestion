<?php

declare(strict_types=1);

/**
 * Devuelve el MARCADO REAL que emite un fichero PHP: su código fuente con cada
 * tramo de PHP sustituido por el centinela `__PHP__`, conservando los saltos de
 * línea para que los números de línea sigan siendo los del fichero.
 *
 * Se usa el lexer de PHP y no una expresión regular a propósito:
 *  - un `<script>` escrito DENTRO de una cadena PHP no es marcado, es texto que
 *    PHP concatena con trozos de código en medio; parsearlo como JavaScript da
 *    falsos positivos a mansalva;
 *  - un `<?xml … ?>` dentro de una cadena descoloca a cualquier detector de
 *    regiones hecho a mano, y aquí no, porque el lexer sabe dónde empieza y
 *    acaba PHP de verdad.
 *
 * Fuera del alcance: el marcado emitido desde un heredoc. Para el lexer es una
 * cadena, y sus interpolaciones dejarían huecos que no parsean.
 *
 * Uso: php tests/fixtures/extract_inline_markup.php <fichero> [<fichero> …]
 * Salida: JSON { "<ruta>": "<fuente enmascarada>" }
 */

const PHP_SENTINEL = '__PHP__';

$result = [];
foreach (array_slice($argv, 1) as $file) {
    $source = @file_get_contents($file);
    if (!is_string($source) || $source === '') {
        continue;
    }

    $masked = '';
    $pending = '';
    $flush = static function () use (&$pending, &$masked): void {
        if ($pending === '') {
            return;
        }
        $masked .= PHP_SENTINEL . str_repeat("\n", substr_count($pending, "\n"));
        $pending = '';
    };

    foreach (token_get_all($source) as $token) {
        $text = is_array($token) ? $token[1] : $token;
        if (is_array($token) && $token[0] === T_INLINE_HTML) {
            $flush();
            $masked .= $text;
            continue;
        }
        $pending .= $text;
    }
    $flush();

    $result[$file] = $masked;
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
