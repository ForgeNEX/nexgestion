<?php

declare(strict_types=1);

/**
 * Contrato del catalogo de secciones de Configuracion.
 *
 * ---------------------------------------------------------------------------
 * QUE VIGILA
 * ---------------------------------------------------------------------------
 * La navegacion de ajustes era una lista PLANA de 21 entradas sin grupo, sin
 * icono y sin palabras por las que buscar: encontrar algo exigia saber ya
 * donde estaba. El catalogo separa datos de render, y esta prueba fija las
 * tres cosas que lo hacen util y que un cambio descuidado rompe sin avisar:
 *
 *   1. TODA seccion tiene grupo, icono, resumen y palabras de busqueda. Una
 *      entrada sin `keywords` es una entrada que el buscador no encuentra.
 *   2. El icono EXISTE en el bundle vendorizado de Lucide. Un nombre mal
 *      escrito no pinta nada y no da error: deja el hueco vacio.
 *   3. Las palabras cubren la jerga que la etiqueta evita. El usuario que
 *      escribe «webhook» o «mcp» tiene que llegar, aunque el menu diga
 *      «API y conexiones».
 */

require_once dirname(__DIR__) . '/src/UI/AdminSettingsCatalog.php';

use App\UI\AdminSettingsCatalog;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$entries = AdminSettingsCatalog::entries();
$assert(count($entries) >= 18, 'El catalogo publica las secciones del espacio de ajustes (' . count($entries) . ').');

/* -------------------------------------------------------------------------
 * 1. Cada seccion esta completa.
 * ---------------------------------------------------------------------- */

$incompletas = [];
$vistasVistas = [];
foreach ($entries as $entry) {
    $vista = (string) ($entry['view'] ?? '');
    foreach (['view', 'label', 'permission', 'group', 'icon', 'summary', 'keywords'] as $campo) {
        if (empty($entry[$campo])) {
            $incompletas[] = ($vista !== '' ? $vista : '?') . '.' . $campo;
        }
    }
    if (isset($vistasVistas[$vista])) {
        $incompletas[] = $vista . ' (duplicada)';
    }
    $vistasVistas[$vista] = true;
}
$assert($incompletas === [], 'Cada seccion declara vista, etiqueta, permiso, grupo, icono, resumen y palabras.' . ($incompletas === [] ? '' : ' Faltan: ' . implode(', ', $incompletas)));

$gruposInvalidos = array_values(array_filter(
    $entries,
    static fn(array $entry): bool => !isset(AdminSettingsCatalog::GROUPS[(string) ($entry['group'] ?? '')])
));
$assert($gruposInvalidos === [], 'Ninguna seccion apunta a un grupo que no existe.');

/* -------------------------------------------------------------------------
 * 2. Los iconos existen de verdad.
 * ---------------------------------------------------------------------- */

$bundlePath = dirname(__DIR__) . '/assets/vendor/lucide/lucide.min.js';
$bundle = is_file($bundlePath) ? (string) file_get_contents($bundlePath) : '';
$assert($bundle !== '', 'El bundle vendorizado de Lucide esta disponible para comprobar los nombres.');
$existe = static function (string $kebab) use ($bundle): bool {
    $pascal = str_replace(' ', '', ucwords(str_replace('-', ' ', $kebab)));
    return (bool) preg_match('/[,{]' . preg_quote($pascal, '/') . ':/', $bundle);
};
$iconosRotos = [];
foreach ($entries as $entry) {
    if (!$existe((string) $entry['icon'])) {
        $iconosRotos[] = (string) $entry['view'] . ' => ' . (string) $entry['icon'];
    }
}
foreach (AdminSettingsCatalog::GROUPS as $clave => $grupo) {
    if (!$existe((string) $grupo['icon'])) {
        $iconosRotos[] = 'grupo ' . $clave . ' => ' . (string) $grupo['icon'];
    }
}
$assert($iconosRotos === [], 'Todos los iconos declarados existen en el bundle: un nombre mal escrito deja el hueco vacio sin dar error.' . ($iconosRotos === [] ? '' : ' Rotos: ' . implode(', ', $iconosRotos)));

/* -------------------------------------------------------------------------
 * 3. El buscador encuentra por la jerga, no solo por la etiqueta.
 * ---------------------------------------------------------------------- */

$indice = [];
foreach ($entries as $entry) {
    $indice[(string) $entry['view']] = AdminSettingsCatalog::searchTerms($entry);
}
$buscar = static function (string $termino) use ($indice): array {
    $termino = strtolower($termino);
    return array_keys(array_filter($indice, static fn(string $t): bool => str_contains($t, $termino)));
};

$esperado = [
    'webhook' => 'configuracion_api',
    'api key' => 'configuracion_api',
    'smtp' => 'configuracion_correo',
    'rgpd' => 'solicitudes_datos',
    'permiso' => 'configuracion_grupos',
    'oscuro' => 'configuracion_temas',
    'trigger' => 'configuracion_triggers',
    'zip' => 'configuracion_modulos',
    '2fa' => 'configuracion_seguridad',
];
$fallos = [];
foreach ($esperado as $termino => $vista) {
    if (!in_array($vista, $buscar($termino), true)) {
        $fallos[] = "'{$termino}' no lleva a {$vista}";
    }
}
$assert($fallos === [], 'El buscador encuentra por la palabra que el usuario escribe, no por la que el menu muestra.' . ($fallos === [] ? '' : ' ' . implode(' | ', $fallos)));

$mcp = $buscar('mcp');
$assert(
    in_array('configuracion_api', $mcp, true) && in_array('configuracion_agentes', $mcp, true),
    'MCP lleva a las DOS secciones que lo tratan -API y Agentes-, que es justo lo que estaba disperso.'
);

$sinAcentos = AdminSettingsCatalog::searchTerms(['label' => 'Auditoría', 'summary' => 'Qué pasó', 'keywords' => ['sesión']]);
$assert(
    str_contains($sinAcentos, 'auditoria') && str_contains($sinAcentos, 'sesion') && !str_contains($sinAcentos, 'í'),
    'Las palabras se normalizan sin acentos: quien escribe «auditoria» encuentra «Auditoría».'
);

/* -------------------------------------------------------------------------
 * 3 bis. EL CARGADOR DE CADA SECCION EXISTE.
 *
 * `load_view` dice DE DONDE sale el contenido cuando no coincide con el
 * nombre de la seccion: «Correo» es una seccion propia en la URL pero la
 * pinta la vista general. Apuntarlo a un nombre inventado deja el panel en
 * blanco sin error visible, que es justo lo que paso al migrar el catalogo.
 * ---------------------------------------------------------------------- */

$vistasDelCore = array_map(
    static fn(string $ruta): string => basename($ruta, '.php'),
    glob(dirname(__DIR__) . '/views/*.php') ?: []
);
$cargadoresRotos = [];
foreach ($entries as $entry) {
    $cargador = (string) ($entry['load_view'] ?? $entry['view']);
    if (!in_array($cargador, $vistasDelCore, true)) {
        $cargadoresRotos[] = (string) $entry['view'] . ' carga ' . $cargador;
    }
}
$assert($cargadoresRotos === [], 'Cada seccion carga de una vista que existe.' . ($cargadoresRotos === [] ? '' : ' Rotos: ' . implode(', ', $cargadoresRotos)));

$correo = array_values(array_filter($entries, static fn(array $e): bool => ($e['view'] ?? '') === 'configuracion_correo'))[0] ?? [];
$assert(
    ($correo['load_view'] ?? '') === 'configuracion_general',
    'Correo conserva su cargador: es una seccion con URL propia que pinta la vista general.'
);

/* -------------------------------------------------------------------------
 * 4. Agrupar no pierde ni inventa secciones.
 * ---------------------------------------------------------------------- */

$grupos = AdminSettingsCatalog::groupVisible($entries);
$total = array_sum(array_map(static fn(array $g): int => count($g['entries']), $grupos));
$assert($total === count($entries), 'Agrupar conserva todas las secciones visibles (' . $total . ' de ' . count($entries) . ').');
$orden = array_column($grupos, 'order');
$ordenado = $orden;
sort($ordenado);
$assert($orden === $ordenado, 'Los grupos se entregan en su orden declarado.');

$huerfana = AdminSettingsCatalog::groupVisible([['view' => 'x', 'label' => 'X', 'group' => 'grupo-que-no-existe']]);
$assert(
    array_sum(array_map(static fn(array $g): int => count($g['entries']), $huerfana)) === 1,
    'Una seccion con grupo desconocido cae en un bloque real en vez de desaparecer del menu.'
);

$vacios = AdminSettingsCatalog::groupVisible([]);
$assert($vacios === [], 'Sin secciones visibles no se pinta ni una cabecera de grupo.');

echo $failures === 0
    ? PHP_EOL . 'OK: el catalogo de ajustes esta completo, con iconos reales y encontrable.' . PHP_EOL
    : PHP_EOL . "FALLOS: {$failures}" . PHP_EOL;

exit($failures === 0 ? 0 : 1);
