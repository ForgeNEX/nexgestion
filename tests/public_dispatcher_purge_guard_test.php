<?php

declare(strict_types=1);

/**
 * Guarda de la purga de dispatchers públicos.
 *
 * Motivo real: durante el desarrollo, seis ficheros rastreados del repositorio
 * —`flota/status/`, `presupuesto-taller/` y `seguimiento-taller/`— se borraron
 * cuatro veces. No los borraba una prueba concreta: los borraba
 * `GestorModulos::sincronizarDispatchersPublicos()`, que se ejecuta al
 * sincronizar el gestor de módulos. Cualquier script que se conectara a la base
 * real e instanciara el gestor los perdía.
 *
 * La causa concreta: la consulta de alias activos devolvía cero filas fuera del
 * contexto web, y una lista vacía se interpretaba como "ninguno está activo" en
 * vez de "puede que esté mirando donde no debo". Con esa lectura, la purga
 * eliminaba todos los dispatchers gestionados.
 *
 * Esta prueba fija las dos guardas sobre el método puro que decide, de modo que
 * se comprueba el comportamiento y no la presencia de una cadena.
 */

require_once __DIR__ . '/../src/Modulos/GestorModulos.php';

$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$decide = static fn (array $aliases, string $sapi): bool
    => \App\Modulos\GestorModulos::puedePurgarDispatchersPublicos($aliases, $sapi);

$assert(
    method_exists('\App\Modulos\GestorModulos', 'puedePurgarDispatchersPublicos'),
    'La decisión de purgar vive en un método propio y verificable sin base de datos.'
);

/* -------------------------------------------------------------------------
 * 1. Lista vacía: nunca se purga.
 * ---------------------------------------------------------------------- */

$assert(
    $decide([], 'apache2handler') === false,
    'Con la lista de alias vacía no se purga: cero filas puede significar otra base, no que no haya alias.'
);
$assert(
    $decide([], 'cli') === false,
    'La lista vacía tampoco purga en CLI.'
);

/* -------------------------------------------------------------------------
 * 2. Fuera de una petición web: nunca se purga.
 * ---------------------------------------------------------------------- */

$assert(
    $decide(['flota/status'], 'cli') === false,
    'En CLI no se purga: un script o una prueba no deben reescribir el árbol al sincronizar.'
);
$assert(
    $decide(['flota/status'], 'phpdbg') === false,
    'Bajo phpdbg tampoco se purga.'
);

/* -------------------------------------------------------------------------
 * 3. Contexto web con alias reales: la limpieza sigue siendo posible.
 * ---------------------------------------------------------------------- */

$assert(
    $decide(['flota/status'], 'apache2handler') === true,
    'Con alias reales y en petición web la limpieza sigue funcionando: la guarda no la desactiva.'
);
$assert(
    $decide(['flota/status', 'presupuesto-taller'], 'fpm-fcgi') === true,
    'La guarda no depende del servidor concreto, sólo de no estar en línea de comandos.'
);

/* -------------------------------------------------------------------------
 * 4. Los ficheros que se perdían siguen presentes.
 * ---------------------------------------------------------------------- */

$root = dirname(__DIR__);
$guarded = [
    'flota/status/index.php',
    'flota/status/.nex_public_alias',
    'presupuesto-taller/index.php',
    'presupuesto-taller/.nex_public_alias',
    'seguimiento-taller/index.php',
    'seguimiento-taller/.nex_public_alias',
];
$missing = array_values(array_filter(
    $guarded,
    static fn (string $path): bool => !is_file($root . '/' . $path)
));

$assert(
    $missing === [],
    'Los dispatchers públicos rastreados siguen en el árbol: ' . ($missing === [] ? 'ninguno falta' : implode(', ', $missing))
);

echo "\nFailures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
