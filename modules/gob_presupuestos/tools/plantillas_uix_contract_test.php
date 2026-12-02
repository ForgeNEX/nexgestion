<?php

declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';

$install = static function (string $path) use ($pdo): void {
    $sql = (string) file_get_contents($path);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') $pdo->exec($statement);
    }
};
$install(dirname($moduleRoot) . '/gob_base/db/install.sqlite.sql');
$install($moduleRoot . '/db/install.sqlite.sql');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente UIX')");
$pdo->exec("INSERT INTO gob_plantillas (id, nombre, tipo_obra, gg_pct, bi_pct, indirectos_pct, favorita) VALUES (1, 'Reforma de prueba', 'reforma_integral', 13, 6, 3, 1)");
$pdo->exec("INSERT INTO gob_plantilla_partidas (id, plantilla_id, capitulo, codigo, descripcion, unidad, cantidad_ref, categoria_mo, horas_mo, orden) VALUES (1, 1, 'Demoliciones', 'DEM-01', 'Retirada', 'ud', 1, 'peon', 0.5, 1)");

$_GET = ['id' => '1', 'view' => 'gobp_plantillas'];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HX_REQUEST'] = '1';
$module_action_result = null;
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
    $warnings[] = $message;
    return true;
});
ob_start();
include $moduleRoot . '/views/plantillas.php';
$html = (string) ob_get_clean();
restore_error_handler();

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$assert($warnings === [], 'La vista renderiza desde SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'Reforma de prueba') && str_contains($html, 'DEM-01') && str_contains($html, 'Cliente UIX'), 'El render contiene plantilla, partida y cliente de fixture.');
$assert(str_contains($html, 'hx-post="router.php?view=gobp_plantillas&action=gobp_plt_save&id=1"')
    && str_contains($html, 'hx-post="router.php?view=gobp_plantillas&action=gobp_plt_partida_save&id=1"')
    && str_contains($html, 'hx-target="#main-content"') && str_contains($html, 'hx-swap="innerHTML"'), 'Se preservan acciones, target y swap HTMX.');
$assert(substr_count($html, 'data-core-pines-modal-root="1"') === 3, 'Los tres modales usan el ciclo de vida CorePines.');
foreach (['gobp-plt-modal', 'gobp-gen-modal', 'gobp-par-modal'] as $modalId) {
    $assert(str_contains($html, 'id="' . $modalId . '" x-data="Object.create($data)"'), 'El modal portalizado conserva acceso al estado Alpine: ' . $modalId);
}
$assert(substr_count($html, 'role="dialog" aria-modal="true"') === 3, 'Cada modal declara semántica de diálogo accesible.');
$assert(!str_contains($html, '@click.self=') && !str_contains($html, 'x-show="pltOpen"') && !str_contains($html, 'x-show="genOpen"') && !str_contains($html, 'x-show="parOpen"'), 'No hay cierres accidentales por backdrop ni visibilidad paralela fuera de CorePines.');

$document = new DOMDocument();
$previousLibxmlState = libxml_use_internal_errors(true);
$loaded = $document->loadHTML($html);
libxml_clear_errors();
libxml_use_internal_errors($previousLibxmlState);
$assert($loaded, 'El HTML completo se puede parsear.');
if ($loaded) {
    $xpath = new DOMXPath($document);
    $controls = $xpath->query('//input[not(@type="hidden")]|//select');
    $assert($controls !== false && $controls->length === 15, 'Se conservan los quince controles visibles esperados.');
    if ($controls !== false) {
        foreach ($controls as $control) {
            $id = $control->getAttribute('id');
            $assert($id !== '' && $xpath->query('//label[@for="' . $id . '"]')->length === 1, 'Cada control visible tiene un label asociado por id: ' . $id);
            $assert(str_contains($control->getAttribute('class'), 'border'), 'Cada control visible usa las clases CoreForm/CoreSelect.');
        }
    }
    $nativeSelects = $xpath->query('//select[@data-core-select][@data-core-select-engine="native"]');
    $assert($nativeSelects !== false && $nativeSelects->length === 5, 'Los cinco selectores nativos declaran el contrato CoreSelect.');
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "gob_presupuestos_plantillas_uix_contract_test: OK (SQLite :memory:)\n");
