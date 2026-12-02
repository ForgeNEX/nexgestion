<?php

declare(strict_types=1);

/**
 * Trinquete: un módulo no parchea el runtime global del shell.
 *
 * Dos prácticas concretas, ambas nacidas de problemas REALES del core que los
 * módulos resolvieron por su cuenta porque nadie les daba una primitiva:
 *
 * 1. `htmx.config.*` desde un módulo. Es configuración global de la
 *    aplicación: la decide el core, una sola vez (admin.php, junto al resto de
 *    la configuración de htmx). Cuatro módulos habían puesto cada uno su
 *    `refreshOnHistoryMiss = true` para esquivar un SyntaxError del layout del
 *    core al reinyectarse. El core ya hace las dos cosas: sus declaraciones de
 *    ámbito global son idempotentes y la opción se fija en un único sitio.
 *
 * 2. `Alpine.destroyTree()` desde un `htmx:beforeSwap` propio. El problema que
 *    intentaban resolver es real -efectos huérfanos sobre nodos que htmx va a
 *    retirar, «Cannot read properties of undefined (reading 'after')»- pero
 *    dos de esas copias destruían también EL OBJETIVO del swap, y en un swap
 *    `innerHTML` el objetivo sobrevive: destruirlo mata un componente que
 *    nadie va a volver a montar. Eso fue lo que dejó el lateral del CRM sin su
 *    x-data y sin poder abrirse. La primitiva única vive en
 *    assets/js/core-alpine-swap-teardown.js y desmonta sólo descendientes.
 *
 * El trinquete no exige limpiarlo todo hoy: exige que no crezca. Un fichero
 * que se arregle debe además salir de la lista, o el test avisa.
 */

$base = dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures++;
        echo "[FAIL] {$message}\n";
        return;
    }
    echo "[PASS] {$message}\n";
};

/**
 * No queda deuda autorizada: cualquier reaparición debe fallar la guarda.
 */
$pendientes = [];

$modulesPath = $base . '/modules';
$offendersConfig = [];
$offendersTeardown = [];
$offendersManualInit = [];

if (is_dir($modulesPath)) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($modulesPath, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $extension = strtolower($file->getExtension());
        if (!in_array($extension, ['php', 'js'], true)) {
            continue;
        }
        $relative = str_replace($base . '/', '', $file->getPathname());
        $source = (string) @file_get_contents($file->getPathname());
        if ($source === '') {
            continue;
        }
        // Una ASIGNACIÓN, no una mención: los módulos ya limpios nombran la
        // opción en un comentario para explicar dónde se decide ahora.
        if (preg_match('/htmx\s*\.\s*config\s*\.\s*[A-Za-z_$]+\s*=/', $source) === 1) {
            $offendersConfig[] = $relative;
        }
        if (str_contains($source, 'htmx:beforeSwap') && str_contains($source, 'destroyTree')) {
            $offendersTeardown[] = $relative;
        }
        if (preg_match('/(?:window\.)?Alpine\s*\.\s*initTree\s*\(/', $source) === 1) {
            $offendersManualInit[] = $relative;
        }
    }
}

sort($offendersConfig);
sort($offendersTeardown);
$todos = array_values(array_unique(array_merge($offendersConfig, $offendersTeardown)));
sort($todos);
$esperados = $pendientes;
sort($esperados);

$nuevos = array_values(array_diff($todos, $esperados));
$resueltos = array_values(array_diff($esperados, $todos));

$assert(
    $nuevos === [],
    'Ningún módulo NUEVO toca htmx.config ni desmonta Alpine en htmx:beforeSwap.'
        . ($nuevos === [] ? '' : ' Encontrados: ' . implode(', ', $nuevos))
);
$assert(
    $resueltos === [],
    'La lista de pendientes está al día: lo que ya se arregló, sale de ella.'
        . ($resueltos === [] ? '' : ' Ya limpios, bórralos del test: ' . implode(', ', $resueltos))
);
$assert(
    $offendersManualInit === [],
    'Los módulos no reinicializan Alpine: registran sus fábricas con crmAlpineFactory.'
        . ($offendersManualInit === [] ? '' : ' Encontrados: ' . implode(', ', $offendersManualInit))
);

// La primitiva existe, la carga el shell y NO destruye el objetivo del swap.
$teardown = (string) @file_get_contents($base . '/assets/js/core-alpine-swap-teardown.js');
$admin = (string) file_get_contents($base . '/admin.php');
$assert(
    $teardown !== '' && str_contains($admin, "assets/js/core-alpine-swap-teardown.js"),
    'La primitiva de desmontaje existe y el shell la carga.'
);
// Se mide el CÓDIGO, no la cabecera: el comentario de la primitiva reproduce a
// propósito la línea dañina que se retiró, para que se entienda por qué lo es.
$teardownCode = (string) preg_replace('#/\*.*?\*/#s', '', $teardown);
$assert(
    str_contains($teardownCode, "target.querySelectorAll('[x-data]')")
        && !preg_match('/destroyTree\s*\(\s*target\s*\)/', $teardownCode),
    'La primitiva desmonta sólo descendientes: nunca el objetivo del swap.'
);
$assert(
    substr_count($admin, 'window.htmx.config.refreshOnHistoryMiss = true;') === 1,
    'refreshOnHistoryMiss se decide una sola vez y en el core.'
);
// La otra primitiva del mismo problema: un fragmento declara `x-data="miUI()"`
// y define miUI() en un <script> que el shell ejecuta DESPUES, así que Alpine
// llega antes y monta el componente vacío. Que el core lo repare solo es lo
// que evita que cada módulo se invente su propia reparación.
$fragmentPrimitive = (string) @file_get_contents($base . '/assets/js/core-alpine-fragment-components.js');
$assert(
    $fragmentPrimitive !== '' && str_contains($admin, 'assets/js/core-alpine-fragment-components.js'),
    'La primitiva de componentes de fragmento existe y el shell la carga.'
);
$assert(
    str_contains($fragmentPrimitive, "['htmx:afterSwap', 'htmx:afterSettle']")
        && str_contains($fragmentPrimitive, 'window.crmAlpineFactory'),
    'Repara sola tras cada swap y ofrece un punto de entrada explícito a quien lo necesite.'
);
// El SyntaxError que empujó a los módulos a parchear: declaraciones léxicas de
// ámbito global en un <script> del layout que htmx puede reinyectar.
$assert(
    !preg_match('/^        (const|let|class) [A-Za-z_$]/m', $admin),
    'Ningún <script> del layout declara con const/let en ámbito global: reinyectarlo no puede dar «already been declared».'
);

echo "\nFailures: {$failures}\n";
exit($failures > 0 ? 1 : 0);
