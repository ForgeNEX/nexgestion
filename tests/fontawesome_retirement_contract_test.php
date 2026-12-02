<?php

declare(strict_types=1);

/**
 * Guarda de RETIRADA DE FONTAWESOME del shell de la aplicación.
 *
 * Lote: "retirar FontAwesome del arranque". `admin.php` ya no carga
 * `assets/vendor/fontawesome/css/all.min.css`, así que NINGUNA superficie que
 * se pinte dentro de ese shell puede seguir dependiendo de la hoja: si lo
 * hace, el icono no se ve y no hay ningún error que lo delate.
 *
 * Esta prueba es la guarda que impide que FontAwesome vuelva a entrar por la
 * puerta de atrás. Cubre las cuatro sintaxis históricas (`fa-solid`, y las
 * antiguas `fa`/`fas`/`far`/`fab`/`fal`/`fad`) y además la construcción
 * dinámica del nombre en PHP y en JS, que es la que un grep de nombres
 * literales no ve.
 *
 * ---------------------------------------------------------------------------
 * SUPERFICIES EXCLUIDAS A PROPÓSITO — NO "ARREGLAR"
 * ---------------------------------------------------------------------------
 * Las tres superficies de abajo SIGUEN usando FontAwesome de forma legítima y
 * `assets/vendor/fontawesome/` NO se borra por ellas. No se migran porque
 * ninguna se pinta dentro de `admin.php` y cada una carga (o debería cargar)
 * su propia hoja:
 *
 *   1. `modules/proposals/templates/*.html`
 *      Plantillas de CORREO. Se envían por SMTP (`modules/proposals/actions/
 *      send.php`) y se guardan en `proposals.content_html`. Lucide monta los
 *      iconos con JavaScript y un cliente de correo no ejecuta JavaScript, así
 *      que migrarlas a Lucide es imposible por diseño, no por esfuerzo.
 *      OJO: hoy esos iconos NO se ven (las plantillas no cargan ninguna hoja
 *      de FontAwesome ni declaran @font-face). Es un defecto anterior a este
 *      lote y se trata aparte.
 *
 *   2. `public/booking_form.php`
 *      Página pública fuera del shell; carga su propio <link> a FontAwesome.
 *
 *   3. `modules/real_estate/public/listing.php`
 *      Página pública fuera del shell; carga su propio <link> a FontAwesome.
 *
 * Añadir aquí una excepción nueva exige justificar por qué esa superficie no
 * se pinta dentro de `admin.php`.
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/**
 * Superficies excluidas, con el motivo escrito al lado para que nadie las
 * "arregle" por error. Rutas relativas a la raíz del repositorio.
 */
$excludedSurfaces = [
    'modules/proposals/templates/' => 'plantillas de correo: Lucide es JS y el correo no ejecuta JS',
    'public/booking_form.php' => 'pública fuera del shell, con <link> propio a FontAwesome',
    'modules/real_estate/public/listing.php' => 'pública fuera del shell, con <link> propio a FontAwesome',
];

$isExcluded = static function (string $relativePath) use ($excludedSurfaces): bool {
    foreach (array_keys($excludedSurfaces) as $prefix) {
        if (str_starts_with($relativePath, $prefix)) {
            return true;
        }
    }
    return false;
};

/**
 * Ámbito vigilado: lo que se pinta dentro de `admin.php`. Son las vistas del
 * núcleo, los mounts del núcleo, el JavaScript de `assets/js/` y las vistas,
 * mounts y hooks de los módulos (que el shell incrusta vía GestorModulos).
 */
$scanRoots = [
    'views',
    'mounts',
    'assets/js',
    'modules',
];

/** Extensiones con marcado o con generación de marcado. */
$scanExtensions = ['php', 'js', 'html'];

/** Recorre un directorio y devuelve los ficheros candidatos. */
$collectFiles = static function (string $absoluteRoot, string $relativeRoot) use ($scanExtensions): array {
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
        $extension = strtolower($fileInfo->getExtension());
        if (!in_array($extension, $scanExtensions, true)) {
            continue;
        }
        $absolute = $fileInfo->getPathname();
        // Sólo se vigila lo que el shell pinta: dentro de modules/ eso son
        // views/, mounts/ y hooks/. templates/ y public/ quedan fuera.
        if ($relativeRoot === 'modules'
            && !preg_match('#/modules/[^/]+/(views|mounts|hooks)/#', str_replace('\\', '/', $absolute))) {
            continue;
        }
        $found[] = $absolute;
    }
    sort($found);
    return $found;
};

$files = [];
foreach ($scanRoots as $relativeRoot) {
    $files = array_merge($files, $collectFiles($baseDir . '/' . $relativeRoot, $relativeRoot));
}

$assert($files !== [], 'El escaneo encuentra ficheros en el ámbito del shell (' . count($files) . ').');

/* -------------------------------------------------------------------------
 * 1. Ninguna clase de FontAwesome, en ninguna de sus sintaxis históricas.
 * ---------------------------------------------------------------------- */

// `fa-solid|fa-regular|fa-brands` y las antiguas `fa|fas|far|fab|fal|fad`
// seguidas de un `fa-<algo>`, siempre dentro de un atributo class.
$staticPattern = '/\b(?:fa-(?:solid|regular|brands|light|thin|duotone)|fas|far|fab|fal|fad)\b[^"\']{0,120}?\bfa-[a-z0-9]/i';

$staticOffenders = [];
foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    if ($isExcluded($relative)) {
        continue;
    }
    $contents = (string) file_get_contents($absolute);
    if ($contents === '') {
        continue;
    }
    if (preg_match($staticPattern, $contents, $match)) {
        $staticOffenders[$relative] = trim($match[0]);
    }
}

$assert(
    $staticOffenders === [],
    'Ninguna superficie del shell usa clases de FontAwesome.'
        . ($staticOffenders === [] ? '' : ' Encontradas en: ' . json_encode($staticOffenders, JSON_UNESCAPED_SLASHES))
);

/* -------------------------------------------------------------------------
 * 2. Ningún nombre de icono de FontAwesome construido en tiempo de ejecución.
 *
 * Éste es el caso que un grep de nombres literales NO ve y que se rompe en
 * silencio: `'fa-solid ' . $icono`, `class="fa-solid fa-{$icono}"`,
 * `'fa-' + nombre`, `` `fa-${nombre}` ``.
 * ---------------------------------------------------------------------- */

$dynamicPatterns = [
    'concatenación PHP' => '/[\'"]fa-[a-z-]*\s*[\'"]\s*\./i',
    'interpolación PHP' => '/fa-\{\$|fa-\$[a-zA-Z_]/',
    'concatenación JS' => '/[\'"]fa-[a-z-]*\s*[\'"]\s*\+/i',
    'plantilla JS' => '/`[^`]*\bfa-\$\{/',
    // Encontrado en produccion DESPUES de dar el lote por bueno: la familia
    // escrita literal y el nombre puesto por PHP dentro de la misma clase
    // -abriendo etiqueta PHP justo detras de "fa-solid "-. No es concatenacion
    // ni interpolacion, asi que los dos patrones de arriba no lo veian, y el
    // estatico tampoco, porque exige un "fa-<algo>" literal detras. Dejaba una
    // etiqueta de icono vacia: invisible y sin error.
    // (El ejemplo no se escribe literal aqui: una etiqueta PHP de cierre
    //  dentro de un comentario cierra el bloque igual, y rompe el fichero.)
    'familia + salida PHP' => '/\b(?:fa-(?:solid|regular|brands|light|thin|duotone)|fas|far|fab|fal|fad)\b[^"\']{0,40}?<\?/i',
];

$dynamicOffenders = [];
foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    if ($isExcluded($relative)) {
        continue;
    }
    $contents = (string) file_get_contents($absolute);
    if ($contents === '') {
        continue;
    }
    foreach ($dynamicPatterns as $label => $pattern) {
        if (preg_match($pattern, $contents, $match)) {
            $dynamicOffenders[$relative] = $label . ': ' . trim($match[0]);
        }
    }
}

$assert(
    $dynamicOffenders === [],
    'Ninguna superficie del shell construye un nombre de FontAwesome en tiempo de ejecución.'
        . ($dynamicOffenders === [] ? '' : ' Encontradas en: ' . json_encode($dynamicOffenders, JSON_UNESCAPED_SLASHES))
);

/* -------------------------------------------------------------------------
 * 3. `admin.php` ya no carga la hoja de FontAwesome.
 * ---------------------------------------------------------------------- */

$adminPhp = (string) file_get_contents($baseDir . '/admin.php');

$assert(
    !str_contains($adminPhp, 'fontawesome'),
    'admin.php no referencia FontAwesome.'
);

/* -------------------------------------------------------------------------
 * 4. El servidor tampoco emite un icono de FontAwesome por defecto.
 *
 * `router.php` servía `'icon' => $event['icon'] ?? 'fa-circle'` para los
 * eventos de calendario. Ese valor por defecto viaja al navegador y lo pinta
 * el calendario, así que también tiene que dejar de ser un nombre de FA.
 * ---------------------------------------------------------------------- */

$routerPhp = (string) file_get_contents($baseDir . '/router.php');

$assert(
    !preg_match('/[\'"]fa-[a-z][a-z0-9-]*[\'"]/', $routerPhp),
    'router.php no emite ningún nombre de icono de FontAwesome.'
);

/* -------------------------------------------------------------------------
 * 5. Las superficies excluidas siguen existiendo y siguen documentadas.
 *
 * Si alguien las migra o las borra sin actualizar esta prueba, que se note.
 * ---------------------------------------------------------------------- */

foreach ($excludedSurfaces as $path => $reason) {
    $absolute = $baseDir . '/' . rtrim($path, '/');
    $assert(
        file_exists($absolute),
        'La superficie excluida sigue presente y documentada (' . $reason . '): ' . $path
    );
}

echo PHP_EOL . ($failures === 0
    ? 'OK: FontAwesome retirado del shell.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
