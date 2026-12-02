<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$theme = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');
$notes = (string) file_get_contents($root . '/views/notas.php');
$whiteboards = (string) file_get_contents($root . '/views/whiteboards.php');
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    str_contains($theme, '[data-core-list-contract="v2"] [data-ds-component="core-table"] th')
        && str_contains($theme, 'padding: 0.75rem 1rem !important;')
        && str_contains($theme, '[data-core-list-contract="v2"] [data-ds-component="core-table"] td')
        && str_contains($theme, 'padding: 0.875rem 1rem !important;'),
    'Theme V2 posee una única geometría (fila 48px / cabecera 40px, CRMUI-040) para cabeceras y celdas CoreList v2.'
);
$assert(
    str_contains($theme, '[data-core-list-contract="v2"] [data-core-list-cell="meta"]')
        && str_contains($theme, '[data-core-list-contract="v2"] [data-core-list-cell="badges"]')
        && str_contains($theme, '[data-core-list-presentation="standard"] [data-core-list-column="actions"]'),
    'Theme V2 publica la receta estándar de jerarquía, badges y acciones para columnas CoreList (celda compuesta disponible en toda tabla v2, no sólo en columns).'
);
$assert(
    str_contains($notes, "new ListDefinition(\n                'notas'")
        && str_contains($notes, "contractVersion: 'v2'")
        && str_contains($whiteboards, "new ListDefinition(\n            'whiteboards'")
        && str_contains($whiteboards, "contractVersion: 'v2'"),
    'Notas y Pizarras son consumidores piloto de la geometría CoreList v2.'
);

exit($failures === 0 ? 0 : 1);
