<?php

declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/presupuesto_detalle.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente UIX')");

$schema = (string) file_get_contents($moduleRoot . '/db/install.sqlite.sql');
$schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? $schema;
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec("INSERT INTO gob_presupuestos (id, numero, client_id, estado, tipo_obra, pem, gg_pct, bi_pct, indirectos_pct, margen_pct, pec, version, origen, created_by) VALUES (1, 'PRE-UIX-0001', 1, 'borrador', 'reforma_integral', 1000, 13, 6, 0, 0, 1190, 1, 'manual', 1)");
$pdo->exec("INSERT INTO gob_presupuestos (id, numero, client_id, estado, tipo_obra, pem, gg_pct, bi_pct, indirectos_pct, margen_pct, pec, version, parent_id, origen, created_by) VALUES (2, 'PRE-UIX-0002', 1, 'borrador', 'reforma_integral', 1000, 13, 6, 0, 0, 1190, 2, 1, 'manual', 1)");
$pdo->exec("INSERT INTO gob_presupuesto_capitulos (id, presupuesto_id, codigo, nombre, orden) VALUES (1, 1, '01', 'Demoliciones', 1)");
$pdo->exec("INSERT INTO gob_presupuesto_partidas (id, presupuesto_id, capitulo_id, codigo, descripcion, cantidad, unidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe, horas_mo, categoria_mo, fuente_precio, orden) VALUES (1, 1, 1, '01.01', 'Retirada', 1, 'ud', 20, 10, 0, 30, 30, 0, '', 'manual', 1)");

$_GET = ['id' => '1', 'view' => 'gobp_presupuesto_detalle'];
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
include $viewPath;
$html = (string) ob_get_clean();
restore_error_handler();

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$assert($warnings === [], 'El detalle renderiza desde SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'hx-target="#main-content"') && str_contains($html, 'hx-swap="innerHTML"'), 'Se conserva el destino/swap HTMX del detalle.');
$assert(str_contains($html, 'PRE-UIX-0001') && str_contains($html, 'Retirada'), 'El render mantiene el presupuesto y sus partidas.');
$assert(str_contains($html, 'data-module-root="gob_presupuestos"') && str_contains($html, 'gobp_pre_capitulo_save') && str_contains($html, 'gobp_pre_partida_save'), 'Se conserva el mount Alpine y las acciones de edición.');
$assert(str_contains($html, 'id="gobp-part-unidad" name="unidad"') && str_contains($html, 'data-core-select-engine="native"'), 'Unidad conserva su payload y declara el motor CoreSelect nativo.');
foreach ([
    'gobp-cap-codigo', 'gobp-cap-nombre', 'gobp-part-codigo', 'gobp-part-descripcion',
    'gobp-part-cantidad', 'gobp-part-unidad', 'gobp-part-material', 'gobp-part-mo',
    'gobp-part-horas', 'gobp-part-categoria', 'gobp-sim-cantidad', 'gobp-sim-margen',
] as $id) {
    $assert(str_contains($html, 'id="' . $id . '"') && str_contains($html, 'for="' . $id . '"'), 'El control tiene ID y label asociado: ' . $id);
}
$assert(str_contains($html, 'aria-current="page"') && str_contains($html, 'ui-selectable--row') && str_contains($html, 'ui-selectable--card'), 'La versión actual usa CoreSelectable en la lista y la línea temporal.');
$assert(str_contains($html, 'ui-btn') && str_contains($html, 'data-core-pines-modal-close="1"'), 'Las acciones del detalle emiten CoreButton y los cierres delegan en CorePines.');
$assert(substr_count($html, 'data-core-pines-modal-root="1"') === 7, 'Los siete diálogos usan el ciclo de vida CorePines.');
foreach (['gobp-cap-modal', 'gobp-part-modal', 'gobp-cmp-modal', 'gobp-sim-modal', 'gobp-desv-modal', 'gobp-cv-modal', 'gobp-pv-modal'] as $modalId) {
    $assert(str_contains($html, 'id="' . $modalId . '" x-data="Object.create($data)"'), 'El modal portalizado conserva estado Alpine propio: ' . $modalId);
}
$assert(substr_count($html, 'role="dialog" aria-modal="true"') === 7, 'Cada modal declara semántica de diálogo accesible.');
$assert(!str_contains($html, '@click.self='), 'El backdrop no cierra accidentalmente ningún diálogo.');
$document = new DOMDocument();
$previousLibxmlState = libxml_use_internal_errors(true);
$loaded = $document->loadHTML($html);
libxml_clear_errors();
libxml_use_internal_errors($previousLibxmlState);
$assert($loaded, 'El HTML completo del detalle se puede parsear.');
if ($loaded) {
    $xpath = new DOMXPath($document);
    $modalRoots = $xpath->query('//*[@data-core-pines-modal-root="1"]');
    $assert($modalRoots !== false && $modalRoots->length === 7, 'El DOM contiene siete raíces CorePines.');
    if ($modalRoots !== false) {
        foreach ($modalRoots as $modalRoot) {
            $dialog = $xpath->query('.//*[@data-core-pines-modal-dialog="1"]', $modalRoot);
            $header = $xpath->query('.//header[contains(concat(" ", normalize-space(@class), " "), " core-pines-modal__header ")]', $modalRoot);
            $body = $xpath->query('.//*[@class and contains(concat(" ", normalize-space(@class), " "), " core-pines-modal__body ")]', $modalRoot);
            $assert($dialog !== false && $dialog->length === 1 && $header !== false && $header->length === 1 && $body !== false && $body->length === 1, 'Cada modal conserva diálogo, cabecera y cuerpo contractual.');
        }
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "gob_presupuestos_presupuesto_detalle_uix_contract_test: OK (SQLite :memory:)\n");
