<?php

declare(strict_types=1);

/**
 * Contrato de EXISTENCIA de los nombres de icono de Lucide.
 *
 * Un nombre de Lucide mal escrito no pinta nada y NO da error: `createIcons()`
 * se limita a un `console.warn` y deja el hueco vacío. Es el fallo más
 * silencioso de todo el sistema de iconos, así que se vigila aquí.
 *
 * La versión vendorizada es la que manda, no el catálogo de lucide.dev. Este
 * repo lleva la 0.468.0, y ahí, por ejemplo, `circle-question-mark` (el nombre
 * que Lucide usa hoy) TODAVÍA NO EXISTE: hay que escribir `circle-help`. Un
 * nombre copiado de la web actual entraría roto y sin avisar.
 *
 * Cómo resuelve Lucide un nombre, según el propio bundle:
 *   `_$ = t => t.replace(/(\w)(\w*)(_|-|\s*)/g, (d,c,p) => c.toUpperCase()+p.toLowerCase())`
 * es decir, kebab-case -> PascalCase. `arrow-left` -> `ArrowLeft`. Los iconos
 * se registran en el bundle como claves `,ArrowLeft:` / `{ArrowLeft:`, que es
 * lo que se comprueba abajo.
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 0. El bundle vendorizado está donde se espera.
 * ---------------------------------------------------------------------- */

$bundlePath = $baseDir . '/assets/vendor/lucide/lucide.min.js';
$assert(is_file($bundlePath), 'El bundle vendorizado de Lucide existe.');

if (!is_file($bundlePath)) {
    exit(1);
}

$bundle = (string) file_get_contents($bundlePath);

/** kebab-case -> PascalCase, igual que `_$` en el bundle. */
$toPascalCase = static function (string $name): string {
    return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', strtolower($name))));
};

/** ¿El bundle registra ese icono? */
$bundleHasIcon = static function (string $kebabName) use ($bundle, $toPascalCase): bool {
    $pascal = $toPascalCase($kebabName);
    if ($pascal === '') {
        return false;
    }
    return (bool) preg_match('/[,{]' . preg_quote($pascal, '/') . ':/', $bundle);
};

/* -------------------------------------------------------------------------
 * 1. El comprobador distingue un nombre bueno de uno malo.
 *
 * Sin esto, un fallo del propio comprobador dejaría pasar cualquier nombre.
 * ---------------------------------------------------------------------- */

$assert($bundleHasIcon('arrow-left'), 'El comprobador reconoce un nombre válido (arrow-left).');
$assert(!$bundleHasIcon('no-existe-este-icono'), 'El comprobador rechaza un nombre inventado.');
$assert(
    !$bundleHasIcon('circle-question-mark'),
    'La 0.468.0 no trae circle-question-mark (hay que usar circle-help): el comprobador lo detecta.'
);

/* -------------------------------------------------------------------------
 * 2. Todo `data-core-icon="..."` literal del árbol existe en el bundle.
 * ---------------------------------------------------------------------- */

$scanRoots = ['views', 'mounts', 'assets/js', 'modules', 'src'];
$scanExtensions = ['php', 'js', 'html'];

$files = [];
foreach ($scanRoots as $relativeRoot) {
    $absoluteRoot = $baseDir . '/' . $relativeRoot;
    if (!is_dir($absoluteRoot)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($absoluteRoot, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $fileInfo) {
        if ($fileInfo->isFile() && in_array(strtolower($fileInfo->getExtension()), $scanExtensions, true)) {
            $files[] = $fileInfo->getPathname();
        }
    }
}
sort($files);

/**
 * Alias que `assets/js/core-icons.js` traduce ANTES de llegar a Lucide. Un
 * alias es válido aunque no sea un nombre de Lucide, porque el runtime lo
 * convierte. Se leen del propio fichero para que no se dupliquen aquí.
 */
$coreIconsJs = (string) file_get_contents($baseDir . '/assets/js/core-icons.js');
$aliases = [];
if (preg_match('/var ICON_ALIASES = \{(.*?)\};/s', $coreIconsJs, $aliasBlock)) {
    if (preg_match_all('/([a-zA-Z_][a-zA-Z0-9_]*)\s*:\s*[\'"]([a-z0-9-]+)[\'"]/', $aliasBlock[1], $aliasMatches, PREG_SET_ORDER)) {
        foreach ($aliasMatches as $aliasMatch) {
            $aliases[$aliasMatch[1]] = $aliasMatch[2];
        }
    }
}

$assert($aliases !== [], 'Se leen los alias de core-icons.js (' . count($aliases) . ').');

/** Cada destino de alias tiene que ser, él sí, un nombre real de Lucide. */
$brokenAliases = [];
foreach ($aliases as $alias => $target) {
    if (!$bundleHasIcon($target)) {
        $brokenAliases[$alias] = $target;
    }
}
$assert(
    $brokenAliases === [],
    'Todos los alias de core-icons.js apuntan a iconos que existen.'
        . ($brokenAliases === [] ? '' : ' Rotos: ' . json_encode($brokenAliases, JSON_UNESCAPED_SLASHES))
);

/** Recolecta los nombres literales usados en el árbol. */
$usedNames = [];
foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    if ($contents === '') {
        continue;
    }
    if (preg_match_all('/data-(?:core-icon|lucide)="([a-z][a-z0-9-]*)"/', $contents, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $usedNames[$match[1]][$relative] = true;
        }
    }
}

$assert($usedNames !== [], 'Se encuentran nombres de icono en el árbol (' . count($usedNames) . ' distintos).');

$unknownNames = [];
foreach ($usedNames as $name => $whereUsed) {
    if (isset($aliases[$name])) {
        continue; // lo traduce core-icons.js
    }
    if (!$bundleHasIcon($name)) {
        $unknownNames[$name] = implode(', ', array_slice(array_keys($whereUsed), 0, 3));
    }
}

$assert(
    $unknownNames === [],
    'Todos los nombres de icono usados existen en la versión vendorizada de Lucide.'
        . ($unknownNames === [] ? '' : ' Desconocidos: ' . json_encode($unknownNames, JSON_UNESCAPED_SLASHES))
);

/* -------------------------------------------------------------------------
 * 3. Los catalogos de icono del calendario tampoco pueden traer un nombre malo.
 *
 * `views/calendario_fullcalendar.php` no escribe los nombres como atributos
 * literales, sino en tres listas: el selector de iconos (PHP), los valores por
 * defecto por tipo (JS) y la tabla que traduce los nombres de FontAwesome que
 * todavia guarda la base de datos (JS). Un nombre mal escrito en cualquiera de
 * las tres deja el evento sin icono, y el escaneo de atributos de arriba no lo
 * ve, asi que se comprueban aparte.
 * ---------------------------------------------------------------------- */

$calendarSource = (string) file_get_contents($baseDir . '/views/calendario_fullcalendar.php');

$calendarLists = [];

// Selector de iconos: array PHP literal dentro del foreach de la plantilla.
if (preg_match("/foreach \(\['calendar-days'(.*?)\] as \\\$calendarIcon\)/s", $calendarSource, $pickerMatch)) {
    preg_match_all("/'([a-z][a-z0-9-]*)'/", "'calendar-days'" . $pickerMatch[1], $pickerIcons);
    $calendarLists['selector de iconos'] = $pickerIcons[1];
}

// Icono por defecto de cada tipo de evento.
if (preg_match('/const defaultIconByType = \{(.*?)\};/s', $calendarSource, $defaultsMatch)) {
    preg_match_all("/:\s*'([a-z][a-z0-9-]*)'/", $defaultsMatch[1], $defaultIcons);
    $calendarLists['iconos por defecto'] = $defaultIcons[1];
}

// Traduccion de los nombres heredados de FontAwesome.
if (preg_match('/const legacyFaCalendarIcons = \{(.*?)\};/s', $calendarSource, $legacyMatch)) {
    preg_match_all("/:\s*'([a-z][a-z0-9-]*)'/", $legacyMatch[1], $legacyIcons);
    $calendarLists['traduccion de FontAwesome heredado'] = $legacyIcons[1];
}

$assert(
    count($calendarLists) === 3,
    'Se localizan los tres catalogos de icono del calendario (' . implode(', ', array_keys($calendarLists)) . ').'
);

foreach ($calendarLists as $listName => $iconNames) {
    $unknown = [];
    foreach (array_unique($iconNames) as $iconName) {
        if (!$bundleHasIcon($iconName)) {
            $unknown[] = $iconName;
        }
    }
    $assert(
        $unknown === [],
        'Todos los iconos del catalogo "' . $listName . '" existen (' . count(array_unique($iconNames)) . ').'
            . ($unknown === [] ? '' : ' Desconocidos: ' . implode(', ', $unknown))
    );
}

echo PHP_EOL . ($failures === 0
    ? 'OK: todos los nombres de icono existen en el bundle.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
