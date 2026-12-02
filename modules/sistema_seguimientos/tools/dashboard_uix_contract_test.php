<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/dashboard.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$assert(substr_count($source, "ui_field_classes('textarea', 'md')") === 2, 'Las dos notas usan la variante oficial CoreForm textarea.');
foreach (['gpc-replied-note', 'gpc-dash-popup-text'] as $id) {
    $assert(str_contains($source, 'for="' . $id . '"') && str_contains($source, 'id="' . $id . '"'), "El textarea {$id} mantiene ID y label accesible.");
}
$assert(!preg_match('/<textarea\b[^>]*\bstyle=/s', $source), 'Los textareas no conservan una piel inline que anule la primitiva.');
foreach ([
    "fd.append('id', _rId)",
    "fd.append('note', note || 'Ha respondido')",
    "field: 'services'",
    "fd.append('id', _p.id)",
    'fd.append(cfg.field, text)',
    "getElementById('gpc-replied-note').value",
    "getElementById('gpc-dash-popup-text').value",
] as $contract) {
    $assert(str_contains($source, $contract), 'Se conserva el contrato JS/payload: ' . $contract);
}
$actions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    if (in_array(($action['id'] ?? ''), ['prospect_reply', 'prospect_services'], true)) $actions[$action['id']] = $action;
}
foreach (['prospect_reply', 'prospect_services'] as $id) {
    $action = $actions[$id] ?? [];
    $assert(($action['view'] ?? '') === 'gpc_prospects' && ($action['permission'] ?? '') === 'gpc_prospects.editar' && ($action['methods'] ?? []) === ['POST'], "{$id} conserva su vista, permiso y método POST.");
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$_SESSION = ['user_id' => 5];
$_GET = ['view' => 'gpc_dashboard'];
$current_user_id = 5;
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
$assert($warnings === [], 'El dashboard renderiza sus popups con SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'for="gpc-replied-note"') && str_contains($html, 'for="gpc-dash-popup-text"'), 'El render conserva las dos etiquetas asociadas.');
$assert(str_contains($html, 'id="gpc-replied-note"') && str_contains($html, 'id="gpc-dash-popup-text"'), 'El render conserva los IDs consumidos por JS.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_dashboard_uix_contract_test: OK\n");
