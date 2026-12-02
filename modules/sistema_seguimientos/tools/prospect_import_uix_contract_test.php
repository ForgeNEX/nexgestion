<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/_prospect_import.php';
$source = (string) file_get_contents($viewPath);
$parentSource = (string) file_get_contents($moduleRoot . '/views/prospects.php');
$actionSource = (string) file_get_contents($moduleRoot . '/actions/prospect_import_preview.php');
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    "ui_field_classes('text', 'sm')",
    "ui_field_classes('textarea', 'sm', 'block', 'mono')",
    "ui_button_classes('primary', 'sm')",
    "ui_button_classes('secondary', 'sm')",
    'data-core-filepond',
    'data-core-filepond-store-as-file="true"',
    'data-core-filepond-multiple="false"',
    'data-core-filepond-max-files="1"',
    'data-core-filepond-allow-image-preview="false"',
    'hx-encoding="multipart/form-data"',
    'enctype="multipart/form-data"',
    'hx-target="#main-content" hx-swap="innerHTML"',
    "action' => 'prospect_import_preview'",
    "name=\"csv_file\"",
    "name=\"sheet_url\"",
    "name=\"sheet_urls\"",
    "name=\"progress_token\"",
] as $contract) {
    $assert(str_contains($source, $contract), 'El importador conserva/adopta: ' . $contract);
}
$assert(str_contains($source, '$gpcUploadMaxBytes = min(') && str_contains($source, 'upload_max_filesize') && str_contains($source, 'post_max_size'), 'El límite visual de FilePond refleja los límites configurados por PHP.');
$assert(str_contains($parentSource, "'gpc_prospects.importar'") && str_contains($parentSource, '$mode === \'import\' && $canImportProspects'), 'El caller protege tanto el enlace como la ruta directa del importador con el permiso del manifiesto.');
$assert(!str_contains($source, 'DataTransfer') && !str_contains($source, 'pickFile('), 'No queda una implementación drag/drop paralela a CoreFilePond.');
foreach ([
    'gpc-import-csv' => 'csv_file',
    'gpc-import-sheet-url' => 'sheet_url',
    'gpc-import-sheet-urls' => 'sheet_urls',
] as $id => $name) {
    $assert(str_contains($source, 'id="' . $id . '"') && str_contains($source, 'for="' . $id . '"'), "El control {$name} conserva label asociado e ID.");
}
$action = null;
foreach (($manifest['actions'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'prospect_import_preview' && ($entry['view'] ?? '') === 'gpc_prospects') $action = $entry;
}
$assert(($action['permission'] ?? '') === 'gpc_prospects.importar' && ($action['methods'] ?? []) === ['POST'], 'El manifiesto conserva el permiso y método de importación.');
$assert(is_file($moduleRoot . '/actions/prospect_import_preview.php') && str_contains($actionSource, "\$_FILES['csv_file']"), 'El handler existente recibe csv_file como hasta ahora.');
foreach (["gpc_post('sheet_url'", "gpc_post('sheet_urls'", "gpc_post('progress_token'"] as $field) {
    $assert(str_contains($actionSource, $field), 'El handler conserva el campo ' . $field . '.');
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) return true;
    $warnings[] = $message;
    return true;
});
ob_start();
include $viewPath;
$html = (string) ob_get_clean();
restore_error_handler();
$assert($warnings === [], 'El parcial renderiza en SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'name="csv_file"') && str_contains($html, 'name="sheet_url"') && str_contains($html, 'name="sheet_urls"'), 'El render conserva los tres tipos de fuente recibidos por la acción.');
$assert((bool) preg_match('/data-core-filepond-max-file-size="[0-9.]+(?:KB|MB|GB)"/', $html), 'FilePond recibe un máximo de archivo efectivo y válido.');
$assert(str_contains($html, 'name="progress_token"') && str_contains($html, 'action=prospect_import_preview') && str_contains($html, 'action=prospect_import_progress'), 'El seguimiento de progreso conserva token y endpoints.');
$assert(str_contains($html, 'hx-encoding="multipart/form-data"') && str_contains($html, 'hx-target="#main-content" hx-swap="innerHTML"'), 'El upload renderizado conserva HTMX multipart y su destino SPA.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_prospect_import_uix_contract_test: OK (SQLite :memory:)\n");
