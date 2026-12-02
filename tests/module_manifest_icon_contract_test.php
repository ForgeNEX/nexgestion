<?php

declare(strict_types=1);

/**
 * Contrato del ICONO IDENTIFICATIVO de un módulo externo en el rail.
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§7).
 * Lote: "cada módulo externo con un icono que lo defina".
 *
 * Prueba COMPORTAMIENTO sobre la salida real de
 * ClickupSidebarCatalog::buildContextSections() -no `str_contains` sobre
 * ficheros-, más una comprobación de COBERTURA sobre los manifiestos reales
 * de modules/ para que una regresión que borre el campo `icon` se note.
 *
 * Nunca instancia GestorModulos ni toca la base de datos: los manifiestos se
 * leen como JSON plano, que es exactamente lo que el gestor normaliza.
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);

require_once $baseDir . '/src/UI/LineMdSidebarIcons.php';
require_once $baseDir . '/src/UI/ClickupSidebarCatalog.php';

use App\UI\ClickupSidebarCatalog;
use App\UI\LineMdSidebarIcons;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/** Indexa las secciones devueltas por su clave. */
$byKey = static function (array $sections): array {
    $indexed = [];
    foreach ($sections as $section) {
        $indexed[(string) $section['key']] = $section;
    }
    return $indexed;
};

/* -------------------------------------------------------------------------
 * 0. buildContextSections() acepta el catálogo de iconos de módulo.
 * ---------------------------------------------------------------------- */

$reflection = new ReflectionMethod(ClickupSidebarCatalog::class, 'buildContextSections');
$parameterNames = array_map(
    static fn (ReflectionParameter $parameter): string => $parameter->getName(),
    $reflection->getParameters()
);
$assert(
    in_array('module_icons', $parameterNames, true),
    'buildContextSections() recibe $module_icons (slug → clave de icono declarada en el manifiesto), igual que ya recibe $module_names. Parámetros: ' . implode(', ', $parameterNames) . '.'
);
$moduleIconsParameter = null;
foreach ($reflection->getParameters() as $parameter) {
    if ($parameter->getName() === 'module_icons') {
        $moduleIconsParameter = $parameter;
    }
}
$assert(
    $moduleIconsParameter !== null && $moduleIconsParameter->isOptional(),
    '$module_icons es opcional: un llamador que no lo pase -y un módulo de terceros sin el campo- sigue funcionando como hoy.'
);

/* -------------------------------------------------------------------------
 * 1. Un módulo que DECLARA icono lo conserva en su pin del rail.
 * ---------------------------------------------------------------------- */

// Catálogo aislado -sin núcleo ni otros módulos- para que el resultado no
// dependa de qué glifo esté libre en un escenario más grande. El icon_key de
// la primera entrada es 'file' (lo que hoy produce resolverIconoSidebar()
// para casi cualquier vista de módulo): el icono declarado a nivel de MÓDULO
// tiene que ganarle, o el campo no sirve de nada.
$declaredMoreItems = [
    ['view' => 'taller_ordenes', 'title' => 'Órdenes', 'url' => '', 'slug' => 'taller_test', 'is_core' => false, 'icon_key' => 'file'],
    ['view' => 'taller_kanban', 'title' => 'Kanban', 'url' => '', 'slug' => 'taller_test', 'is_core' => false, 'icon_key' => 'file'],
];
$declaredSections = $byKey(ClickupSidebarCatalog::buildContextSections(
    [],
    $declaredMoreItems,
    [],
    [],
    [],
    ['taller_test' => 'Taller de pruebas'],
    [],
    ['taller_test' => 'wrench']
));
$assert(
    (string) ($declaredSections['module:taller_test']['icon'] ?? '') === 'wrench',
    'Un módulo que declara `icon` en su manifiesto conserva ese glifo en su pin del rail, por encima del icon_key de su primera entrada. Recibido: ' . (string) ($declaredSections['module:taller_test']['icon'] ?? '(ninguno)') . '.'
);
$assert(
    LineMdSidebarIcons::glyphKeyFor('wrench') === 'wrench',
    'El glifo declarado resuelve de verdad en la familia Line MD que pinta el rail: no es una clave muerta.'
);

/* -------------------------------------------------------------------------
 * 2. Un módulo que NO declara icono sigue con el reparto de hoy, sin error.
 * ---------------------------------------------------------------------- */

$undeclaredSections = $byKey(ClickupSidebarCatalog::buildContextSections(
    [],
    $declaredMoreItems,
    [],
    [],
    [],
    ['taller_test' => 'Taller de pruebas'],
    ['file' => '<path/>'],
    []
));
$undeclaredIcon = (string) ($undeclaredSections['module:taller_test']['icon'] ?? '');
$assert(
    isset($undeclaredSections['module:taller_test']) && $undeclaredIcon !== '',
    'Un módulo SIN el campo `icon` sigue recibiendo un icono -el de hoy, vía icon_key o reparto automático- y su pin no desaparece ni falla. Recibido: ' . ($undeclaredIcon !== '' ? $undeclaredIcon : '(vacío)') . '.'
);
$assert(
    $undeclaredIcon === 'file',
    'Sin campo `icon`, el pin conserva EXACTAMENTE el comportamiento anterior: el icon_key de su primera entrada ("file", resoluble por el catálogo heredado). Recibido: ' . $undeclaredIcon . '.'
);

// Y un módulo cuyo `icon` declarado NO resuelve en ningún catálogo cae al
// reparto automático, igual que hoy hace un icon_key desconocido.
$brokenSections = $byKey(ClickupSidebarCatalog::buildContextSections(
    [],
    $declaredMoreItems,
    [],
    [],
    [],
    ['taller_test' => 'Taller de pruebas'],
    [],
    ['taller_test' => 'glifo_que_no_existe']
));
$brokenIcon = (string) ($brokenSections['module:taller_test']['icon'] ?? '');
$assert(
    LineMdSidebarIcons::glyphKeyFor($brokenIcon) !== null
        && !in_array(LineMdSidebarIcons::glyphKeyFor($brokenIcon), ClickupSidebarCatalog::reservedAreaGlyphs(), true),
    'Un `icon` declarado que no resuelve en ningún catálogo cae al reparto automático (y nunca a un glifo reservado al núcleo), en vez de dejar el pin sin dibujo. Recibido: ' . $brokenIcon . '.'
);

/* -------------------------------------------------------------------------
 * 3. Dos módulos que declaran el MISMO glifo: gana el primero, el segundo
 *    cae al reparto. La unicidad de CRMUI-020h no se relaja.
 * ---------------------------------------------------------------------- */

$collisionMoreItems = [
    ['view' => 'log_a1', 'title' => 'A1', 'url' => '', 'slug' => 'logistica_a', 'is_core' => false],
    ['view' => 'log_a2', 'title' => 'A2', 'url' => '', 'slug' => 'logistica_a', 'is_core' => false],
    ['view' => 'log_b1', 'title' => 'B1', 'url' => '', 'slug' => 'logistica_b', 'is_core' => false],
    ['view' => 'log_b2', 'title' => 'B2', 'url' => '', 'slug' => 'logistica_b', 'is_core' => false],
];
$collisionSections = ClickupSidebarCatalog::buildContextSections(
    [],
    $collisionMoreItems,
    [],
    [],
    [],
    // El orden del rail es alfabético por etiqueta visible: "Alfa" antes que "Beta".
    ['logistica_a' => 'Alfa Logística', 'logistica_b' => 'Beta Logística'],
    [],
    ['logistica_a' => 'truck', 'logistica_b' => 'truck']
);
$collisionByKey = $byKey($collisionSections);
$collisionIcons = array_column($collisionSections, 'icon');
$assert(
    (string) ($collisionByKey['module:logistica_a']['icon'] ?? '') === 'truck',
    'Con dos módulos que declaran el mismo glifo, el PRIMERO por orden del rail (alfabético por etiqueta visible) conserva el que declaró. Recibido: ' . (string) ($collisionByKey['module:logistica_a']['icon'] ?? '') . '.'
);
$assert(
    (string) ($collisionByKey['module:logistica_b']['icon'] ?? '') !== 'truck',
    'El SEGUNDO no repite glifo: cae al fondo de reserva determinista, porque dos pines idénticos dejarían de ser identificables. Recibido: ' . (string) ($collisionByKey['module:logistica_b']['icon'] ?? '') . '.'
);
$assert(
    count($collisionIcons) === count(array_unique($collisionIcons)),
    'Ningún pin del rail comparte glifo con otro tras resolver la colisión. Obtenidos: ' . implode(', ', $collisionIcons) . '.'
);

// La resolución es determinista: dos llamadas idénticas dan el mismo reparto.
$collisionAgain = array_column(ClickupSidebarCatalog::buildContextSections(
    [],
    $collisionMoreItems,
    [],
    [],
    [],
    ['logistica_a' => 'Alfa Logística', 'logistica_b' => 'Beta Logística'],
    [],
    ['logistica_a' => 'truck', 'logistica_b' => 'truck']
), 'icon');
$assert(
    $collisionAgain === $collisionIcons,
    'El reparto de una colisión es determinista: la misma entrada produce siempre el mismo icono en cada pin.'
);

/* -------------------------------------------------------------------------
 * 4. Cobertura sobre los manifiestos REALES de modules/.
 * ---------------------------------------------------------------------- */

$manifestPaths = glob($baseDir . '/modules/*/manifest.json') ?: [];
$assert($manifestPaths !== [], 'Se encontraron manifiestos reales en modules/.');

$totalManifests = 0;
$withIcon = 0;
$invalidJson = [];
$unresolvableIcons = [];
$iconBySlug = [];

foreach ($manifestPaths as $manifestPath) {
    $decoded = json_decode((string) file_get_contents($manifestPath), true);
    if (!is_array($decoded)) {
        $invalidJson[] = basename(dirname($manifestPath));
        continue;
    }
    $totalManifests++;
    $slug = (string) ($decoded['slug'] ?? basename(dirname($manifestPath)));
    $icon = strtolower(trim((string) ($decoded['icon'] ?? '')));
    if ($icon === '') {
        continue;
    }
    $withIcon++;
    $iconBySlug[$slug] = $icon;
    if (LineMdSidebarIcons::glyphKeyFor($icon) === null) {
        $unresolvableIcons[] = $slug . ' => ' . $icon;
    }
}

$assert(
    $invalidJson === [],
    'Los 80 manifiestos siguen siendo JSON válido tras declarar el icono. Corruptos: ' . ($invalidJson === [] ? 'ninguno' : implode(', ', $invalidJson)) . '.'
);
$assert(
    $unresolvableIcons === [],
    'Todo `icon` declarado por un manifiesto real resuelve en el catálogo de glifos que pinta el rail: ninguno es una clave muerta que caiga al reparto sin querer. Sin resolver: ' . ($unresolvableIcons === [] ? 'ninguno' : implode(', ', $unresolvableIcons)) . '.'
);

// Umbral de cobertura: si una regresión futura borra el campo de los
// manifiestos, esta prueba lo dice con el número exacto en el mensaje.
$coverage = $totalManifests > 0 ? ($withIcon / $totalManifests) : 0.0;
$assert(
    $coverage >= 0.90,
    'Al menos el 90% de los manifiestos reales declara `icon` a nivel de módulo. Cobertura: ' . $withIcon . '/' . $totalManifests . ' (' . number_format($coverage * 100, 1) . '%).'
);

/* -------------------------------------------------------------------------
 * 5. Los iconos declarados de verdad DISTINGUEN: comprobación sobre la
 *    salida real del rail con los manifiestos reales.
 * ---------------------------------------------------------------------- */

// Simula un rail con los primeros siete módulos que declaran icono (el tope
// real de módulos por rail, RAIL_GROUP_LIMIT - 1) y comprueba que cada pin
// conserva su glifo declarado: sin colisión no debe reasignarse ninguno.
$sampleSlugs = array_slice(array_keys($iconBySlug), 0, 7);
$sampleItems = [];
$sampleNames = [];
$sampleIcons = [];
foreach ($sampleSlugs as $sampleSlug) {
    $sampleItems[] = ['view' => $sampleSlug . '_a', 'title' => 'A', 'url' => '', 'slug' => $sampleSlug, 'is_core' => false];
    $sampleItems[] = ['view' => $sampleSlug . '_b', 'title' => 'B', 'url' => '', 'slug' => $sampleSlug, 'is_core' => false];
    $sampleNames[$sampleSlug] = $sampleSlug;
    $sampleIcons[$sampleSlug] = $iconBySlug[$sampleSlug];
}
$sampleSections = $byKey(ClickupSidebarCatalog::buildContextSections(
    [],
    $sampleItems,
    [],
    [],
    [],
    $sampleNames,
    [],
    $sampleIcons
));
$reassigned = [];
foreach ($sampleSlugs as $sampleSlug) {
    $rendered = (string) ($sampleSections['module:' . $sampleSlug]['icon'] ?? '');
    if ($rendered !== $sampleIcons[$sampleSlug]) {
        $reassigned[] = $sampleSlug . ': declaró ' . $sampleIcons[$sampleSlug] . ', recibió ' . $rendered;
    }
}
$assert(
    $sampleSlugs !== [] && $reassigned === [],
    'Un rail lleno de módulos reales que declaran iconos distintos conserva TODOS los glifos declarados: ninguno se reasigna sin motivo. Reasignados: ' . ($reassigned === [] ? 'ninguno' : implode(' | ', $reassigned)) . '.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
