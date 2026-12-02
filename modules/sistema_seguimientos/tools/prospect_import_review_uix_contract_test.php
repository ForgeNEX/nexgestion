<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$viewSource = (string) file_get_contents(dirname(__DIR__) . '/views/_prospect_import_review.php');
$manifest = json_decode((string)file_get_contents(dirname(__DIR__) . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};
$assert(!str_contains($viewSource, '<select> visible'), 'El comentario JS describe el selector sin introducir markup aparente al auditor de campos.');

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true;
    }
    $warnings[] = $message;
    return true;
});
require_once dirname(__DIR__) . '/views/_helpers.php';

$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NULL)');
$pdo->exec("INSERT INTO users (name, email) VALUES ('Agente de importación', 'agente@example.test')");
$pdo->exec('CREATE TABLE IF NOT EXISTS mod_gpc_tags (id INTEGER PRIMARY KEY, name TEXT NOT NULL, color TEXT NOT NULL DEFAULT \'#336699\')');
$pdo->exec("INSERT INTO mod_gpc_tags (name, color) VALUES ('Etiqueta de prueba', '#336699')");

$token = '0123456789abcdef0123456789abcdef';
$sources = [];
$rowsRead = 2;
$dupCount = 1;
$invalidCount = 1;
$sectors = [['id' => 10, 'name' => 'Sector de prueba']];
$subsBySector = [10 => [['id' => 11, 'name' => 'Subsector de prueba']]];
$rows = [
    [
        'idx' => 7, 'nombre' => 'Prospecto uno', 'empresa' => 'Empresa uno', 'tipo' => 'CSV',
        'movil' => '+34123456789', 'email' => 'no-es-email', 'invalid_email' => true, 'provincia' => 'Madrid',
        'sector_proposed_id' => 10, 'sector_proposed_name' => 'Sector de prueba', 'sector_confidence' => 0.9,
        'dup_base_id' => 21, 'dup_base_name' => 'Prospecto existente', 'dup_in_batch' => false, 'dup_reason' => null,
        'mensaje' => 'Mensaje de prueba',
    ],
    [
        'idx' => 8, 'nombre' => 'Prospecto dos', 'empresa' => 'Empresa dos', 'tipo' => 'CSV',
        'movil' => '', 'email' => 'dos@example.test', 'invalid_email' => false, 'provincia' => '',
        'sector_proposed_id' => 0, 'sector_proposed_name' => '', 'sector_confidence' => 0,
        'dup_base_id' => 0, 'dup_base_name' => '', 'dup_in_batch' => true, 'dup_reason' => 'nombre',
        'mensaje' => '',
    ],
    [
        'idx' => 9, 'nombre' => 'Prospecto nuevo', 'empresa' => '', 'tipo' => 'CSV',
        'movil' => '', 'email' => 'nuevo@example.test', 'invalid_email' => false, 'provincia' => '',
        'sector_proposed_id' => 0, 'sector_proposed_name' => '', 'sector_confidence' => 0,
        'dup_base_id' => 0, 'dup_base_name' => '', 'dup_in_batch' => false, 'dup_reason' => null,
        'mensaje' => '',
    ],
];
$batchUnmappedHeaders = ['Empresa externa' => 'Empresa uno'];
$reviewLeftovers = false;
$reviewHeaderTitle = 'Revisar importación';
$reviewHeaderSubtitle = 'Prueba de contrato';
$reviewFlash = ['ok' => true, 'message' => 'Revisa la importación.'];

ob_start();
require dirname(__DIR__) . '/views/_prospect_import_review.php';
$html = (string)ob_get_clean();
restore_error_handler();

$assert(substr_count($html, 'ui-field--choice') >= 11, 'Checkboxes y radios usan CoreChoice, no clases de etiqueta.');
$assert(str_contains($html, 'ui-field--sm'), 'Los controles densos usan el tamaño sm del contrato.');
$assert(substr_count($html, 'data-core-select') >= 7, 'Los selectores visibles declaran CoreSelect.');
$assert(substr_count($html, 'ui-btn') >= 5, 'Las acciones visibles usan el contrato CoreButton.');
$assert(str_contains($html, 'name="mensaje[7]"') && str_contains($html, 'ui-field--area'), 'El mensaje editable usa el contrato CoreForm.');
$assert(str_contains($html, 'name="token"') && str_contains($html, 'name="include[]"'), 'El token y la selección de filas conservan sus nombres de campo.');
foreach ([
    'name="col_map[Empresa externa]"',
    'name="apply_sector_id"',
    'name="apply_subsector_id"',
    'name="sector_id[7]"',
    'name="subsector_id[7]"',
    'name="dup_action[7]"',
    'name="dup_action[8]"',
    'name="apply_tag_ids[]"',
    'name="tag_ids[7][]"',
    'name="mensaje[7]"',
] as $field) {
    $assert(str_contains($html, $field), "Se conserva el campo {$field}.");
}
$assert(str_contains($html, 'hx-target="#main-content" hx-swap="innerHTML"'), 'El formulario conserva destino y swap HTMX.');
$assert(str_contains($html, 'data-core-select-engine="native"') === false, 'Los catálogos sectoriales conservan el motor CoreSelect recomendado por su tamaño.');
$assert(str_contains($html, 'CoreSelect.setOptions') && str_contains($html, 'CoreSelect.sync'), 'Los cambios programáticos actualizan los wrappers CoreSelect.');
$assert(str_contains($html, 'gpcImportToggleRow(this)'), 'La inclusión de una fila conserva su actualización local sin listener global acumulable.');
$assert(!str_contains($html, "document.addEventListener('change'"), 'El fragmento ya no registra listeners globales por cada render.');
$assert(str_contains($html, 'data-ds-accent="warning"'), 'El duplicado usa acento semántico Theme V2.');
$assert(str_contains($html, 'data-ds-accent="danger"'), 'El email inválido usa acento semántico Theme V2.');
$assert(str_contains($html, 'data-ds-accent="success"'), 'El prospecto nuevo usa acento semántico Theme V2.');
$assert(str_contains($html, 'Guardar y importar todo') && str_contains($html, 'Cancelar') && str_contains($html, 'Importar'), 'Se conservan las tres acciones visibles del flujo.');

$actions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    $actions[(string)($action['view'] ?? '') . '::' . (string)($action['id'] ?? '')] = true;
}
foreach (['prospect_import_commit', 'prospect_import_cancel'] as $actionId) {
    $assert(isset($actions['gpc_prospects::' . $actionId]), "La acción {$actionId} sigue declarada para su vista.");
}
$assert($warnings === [], 'El partial de revisión renderiza sin warnings: ' . implode(' | ', $warnings));

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_prospect_import_review_uix_contract_test: OK (SQLite :memory:)\n");
