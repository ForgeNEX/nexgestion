<?php

declare(strict_types=1);

/**
 * Resolución de clases en vistas y partials — guarda de ejecución.
 *
 * Motivo: el 2026-09-06 el CRM devolvió 500 en admin.php porque
 * views/partials/sidebar_clickup_rail.php invocaba
 * `ClickupSidebarCatalog::isActiveView()` sin declarar su `use`. Los `use` NO se
 * heredan a través de `include`, así que el partial no podía resolver la clase.
 *
 * Ninguno de los contratos existentes lo detectó: todos comprueban cadenas de
 * texto, no resolución de símbolos. Este test cubre esa clase de fallo.
 *
 * Regla: toda referencia estática `Clase::` dentro de una vista debe poder
 * resolverse — porque la clase vive en el espacio global, porque el fichero
 * declara su `use`, o porque la referencia está completamente cualificada.
 */

$root = dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/**
 * Nombres que parecen clase pero no lo son: constantes globales de PHP,
 * palabras reservadas y clases del propio lenguaje.
 */
$ignored = [
    'self', 'static', 'parent', 'PHP_EOL', 'PHP_INT_MAX', 'PHP_VERSION',
    'PDO', 'PDOStatement', 'DateTime', 'DateTimeImmutable', 'DateTimeZone',
    'DateInterval', 'Throwable', 'Exception', 'Error', 'TypeError', 'Closure',
    'ArrayObject', 'IntlDateFormatter', 'NumberFormatter', 'JsonException',
    'ReflectionClass', 'ReflectionMethod', 'SplStack', 'SplQueue', 'Generator',
    'ENT_QUOTES', 'ENT_SUBSTITUTE', 'JSON_UNESCAPED_UNICODE',
    'JSON_UNESCAPED_SLASHES', 'JSON_THROW_ON_ERROR', 'JSON_PRETTY_PRINT',
    'SORT_STRING', 'SORT_REGULAR', 'COUNT_RECURSIVE', 'ARRAY_FILTER_USE_KEY',
    'ARRAY_FILTER_USE_BOTH', 'FILTER_VALIDATE_INT', 'FILTER_VALIDATE_EMAIL',
    'CURLOPT_URL', 'LC_ALL', 'M_PI', 'INF', 'NAN', 'PHP_ROUND_HALF_UP',
];

/**
 * Devuelve el código PHP con comentarios y cadenas literales retirados, para
 * que una mención en documentación no se confunda con una llamada real. Este
 * matiz importa: `LayoutEngine::resolveSelection()` aparece citada en
 * comentarios de varias vistas sin ser una invocación.
 */
$stripNonCode = static function (string $source): string {
    $tokens = token_get_all($source);
    $code = '';
    foreach ($tokens as $token) {
        if (is_array($token)) {
            if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_INLINE_HTML, T_ENCAPSED_AND_WHITESPACE], true)) {
                continue;
            }
            $code .= $token[1];
            continue;
        }
        $code .= $token;
    }

    return $code;
};

$files = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/views', FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $files[] = $file->getPathname();
    }
}
sort($files);

$assert($files !== [], 'El barrido encuentra vistas que analizar.');

$unresolved = [];

foreach ($files as $file) {
    $source = (string) file_get_contents($file);
    $code = $stripNonCode($source);

    // `use App\UI\Foo;` y `use App\UI\Foo as Bar;`
    $imported = [];
    if (preg_match_all('/^\s*use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+([A-Za-z0-9_]+))?\s*;/mi', $code, $useMatches, PREG_SET_ORDER)) {
        foreach ($useMatches as $useMatch) {
            $alias = $useMatch[2] ?? '';
            if ($alias === '') {
                $parts = explode('\\', $useMatch[1]);
                $alias = (string) end($parts);
            }
            $imported[$alias] = $useMatch[1];
        }
    }

    // Clases declaradas en el propio fichero.
    if (preg_match_all('/\b(?:class|interface|trait|enum)\s+([A-Za-z0-9_]+)/', $code, $localMatches)) {
        foreach ($localMatches[1] as $local) {
            $imported[$local] = $local;
        }
    }

    // Referencias estáticas no cualificadas: `Foo::` sin `\` delante.
    if (!preg_match_all('/(?<![\\\\$>a-zA-Z0-9_])([A-Z][A-Za-z0-9_]*)::/', $code, $refMatches)) {
        continue;
    }

    foreach (array_unique($refMatches[1]) as $reference) {
        if (in_array($reference, $ignored, true) || isset($imported[$reference])) {
            continue;
        }

        // Sin `use` sólo es válida si la clase existe en el espacio global.
        $globalCandidates = glob($root . '/src/**/' . $reference . '.php') ?: [];
        $isGlobalClass = false;
        foreach ($globalCandidates as $candidate) {
            $candidateSource = (string) file_get_contents($candidate);
            if (!preg_match('/^\s*namespace\s+/mi', $candidateSource)) {
                $isGlobalClass = true;
                break;
            }
        }

        if (!$isGlobalClass && $globalCandidates === []) {
            // No encontramos su definición: puede ser una clase global del
            // proyecto declarada en otro sitio. No se acusa sin evidencia.
            continue;
        }

        if (!$isGlobalClass) {
            $unresolved[] = str_replace($root . '/', '', $file) . ' → ' . $reference;
        }
    }
}

$assert(
    $unresolved === [],
    'Ninguna vista invoca una clase con namespace sin declarar su use: ' . ($unresolved === [] ? 'ninguna' : implode(' | ', $unresolved))
);

// Caso concreto que provocó la caída: queda fijado por nombre para que una
// futura reescritura del rail no lo reintroduzca en silencio.
$rail = (string) file_get_contents($root . '/views/partials/sidebar_clickup_rail.php');
$panel = (string) file_get_contents($root . '/views/partials/sidebar_clickup_panel.php');

$assert(
    !str_contains($rail, 'ClickupSidebarCatalog::') || str_contains($rail, 'use App\UI\ClickupSidebarCatalog;'),
    'El rail declara el use de ClickupSidebarCatalog si la invoca.'
);
$assert(
    !str_contains($panel, 'ClickupSidebarCatalog::') || str_contains($panel, 'use App\UI\ClickupSidebarCatalog;'),
    'El panel declara el use de ClickupSidebarCatalog si la invoca.'
);

echo "\nFailures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
