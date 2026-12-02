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
$pdo->exec("INSERT INTO gob_precios (codigo, descripcion, unidad, precio_base, fuente) VALUES ('E01', 'Partida de prueba', 'm2', 8.5, 'bc3')");

$_GET = ['view' => 'gobp_banco_precios', 'q' => 'E01', 'fte' => 'bc3'];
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
include $moduleRoot . '/views/banco_precios.php';
$html = (string) ob_get_clean();
restore_error_handler();

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$assert($warnings === [], 'La vista renderiza desde SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'hx-get="router.php?view=gobp_banco_precios"')
    && str_contains($html, 'hx-target="#go-banco-region"') && str_contains($html, 'hx-swap="outerHTML"'), 'Se conservan ruta, target y swap HTMX del filtro.');
$assert(str_contains($html, 'hx-post="router.php?view=gobp_banco_precios&action=gobp_banco_save"')
    && str_contains($html, 'hx-post="router.php?view=gobp_banco_precios&action=gobp_banco_import"')
    && str_contains($html, 'hx-target="#main-content"') && str_contains($html, 'hx-swap="innerHTML"'), 'Se conservan rutas de alta/importación y destino HTMX.');
$assert(substr_count($html, 'data-core-pines-modal-root="1"') === 3, 'Alta/edición, histórico e importación usan CorePines.');
foreach (['go-banco-form-modal', 'go-banco-hist-modal', 'go-banco-import-modal'] as $modalId) {
    $assert(str_contains($html, 'id="' . $modalId . '" x-data="Object.create($data)" data-core-pines-modal-root="1"'), 'El diálogo conserva el estado Alpine al portalizarse: ' . $modalId);
}
$assert(!str_contains($html, '@click.self=') && !str_contains($html, 'x-show="formOpen"')
    && !str_contains($html, 'x-show="histOpen"') && !str_contains($html, 'x-show="importOpen"'), 'Los diálogos no duplican visibilidad ni se descartan por backdrop.');

$document = new DOMDocument();
$previousLibxmlState = libxml_use_internal_errors(true);
$loaded = $document->loadHTML($html);
libxml_clear_errors();
libxml_use_internal_errors($previousLibxmlState);
$assert($loaded, 'El HTML completo se puede parsear.');
if ($loaded) {
    $xpath = new DOMXPath($document);
    $controls = $xpath->query('//input[@name="q"] | //select[@name="fte"] | //input[@name="codigo"] | //select[@name="unidad"] | //input[@name="descripcion"] | //input[@name="precio_base"] | //select[@name="formato"] | //select[@name="fuente"] | //textarea[@name="contenido"]');
    $assert($controls !== false && $controls->length === 10, 'Se conserva el conjunto de diez campos de filtro, alta e importación.');
    if ($controls !== false) {
        foreach ($controls as $control) {
            $class = $control->getAttribute('class');
            $assert(str_contains($class, 'border'), 'Cada campo visible usa CoreForm/CoreSelect: ' . $control->getAttribute('name'));
            $hasLabel = $control->hasAttribute('id')
                && $xpath->query('//label[@for="' . $control->getAttribute('id') . '"]')->length === 1;
            $assert($hasLabel || $control->hasAttribute('aria-label'), 'El campo tiene nombre accesible: ' . $control->getAttribute('name'));
        }
    }
    $nativeSelects = $xpath->query('//select[@data-core-select][@data-core-select-engine="native"]');
    $assert($nativeSelects !== false && $nativeSelects->length === 5, 'Las cinco listas cortas usan CoreSelect nativo.');
    $assert($xpath->query('//input[@name="q"][@value="E01"]')->length === 1
        && $xpath->query('//select[@name="fte"]/option[@value="bc3"][@selected]')->length === 1, 'Los filtros activos mantienen sus parámetros y valores seleccionados.');
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "gob_presupuestos_banco_precios_uix_contract_test: OK (SQLite :memory:)\n");
