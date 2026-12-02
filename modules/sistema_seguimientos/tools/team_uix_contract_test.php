<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/team.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    "ui_badge_classes('danger', 'soft', 'xs')",
    "ui_badge_classes('warning', 'soft', 'xs')",
    "ui_badge_classes('neutral', 'soft', 'xs')",
    "ui_badge_classes('success', 'soft', 'xs')",
    'data-ds-component="badge"',
    'data-ds-accent-role="badge"',
    'data-ds-accent="info"',
    'aria-label="Sin incumplimientos SLA"',
] as $contract) {
    $assert(str_contains($source, $contract), 'La vista consume o conserva el contrato: ' . $contract);
}
$assert(!preg_match('/\b(?:bg|text|border)-(?:red|amber|rose|emerald|blue|slate)-\d/', $source), 'La vista no conserva pieles cromáticas físicas para estados/feedback.');
$teamView = null;
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'gpc_team') $teamView = $view;
}
$assert(($teamView['file'] ?? '') === 'team.php' && ($teamView['permissions'] ?? []) === ['ver'], 'El manifiesto conserva la vista de sólo lectura y su permiso.');

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NULL)');
$pdo->exec("INSERT INTO users (id, name, email) VALUES (5, 'Agente demo', 'agente@example.test')");

$prospectColumns = $pdo->query('PRAGMA table_info(mod_gpc_prospects)')->fetchAll(PDO::FETCH_ASSOC);
if (!in_array('estimated_amount', array_column($prospectColumns, 'name'), true)) {
    $pdo->exec('ALTER TABLE mod_gpc_prospects ADD COLUMN estimated_amount REAL NULL');
}
$pdo->exec("INSERT INTO mod_gpc_prospects (id, type, name, section, lead_score, created_by, estimated_amount)
    VALUES (31, 'PERSON', 'Prospecto demo', 'PROSPECTS', 'hot', 5, 1200)");
$pdo->exec('INSERT INTO mod_gpc_assignments (prospect_id, user_id, role) VALUES (31, 5, \'owner\')');
$pdo->exec("INSERT INTO mod_gpc_history (prospect_id, event_type, created_by) VALUES (31, 'converted', 5)");

$_SESSION = ['user_id' => 5];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['view' => 'gpc_team'];
$_POST = [];
$module_action_result = null;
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

$assert($warnings === [], 'La vista renderiza en SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'Agente demo'), 'La tabla conserva el nombre del miembro.');
$teamTable = preg_match('/<section class="bg-surface rounded-lg border border-secondary\/15 overflow-hidden">([\s\S]*?)<\/section>/', $html, $tableMatch) === 1 ? $tableMatch[1] : '';
$assert($teamTable !== '' && !str_contains($teamTable, 'Prospecto demo'), 'La tabla de equipo no expone nombres de prospectos asignados.');
$assert(str_contains($html, 'Calientes: 1') && str_contains($html, 'Templados: 0') && str_contains($html, 'Fríos: 0'), 'La distribución mantiene conteos y labels accesibles.');
$assert(str_contains($html, 'Incumplimientos SLA') || str_contains($html, 'Sin incumplimientos SLA'), 'El estado SLA se expresa con señal y texto accesible.');
$assert(str_contains($html, 'data-ds-component="badge"') && str_contains($html, 'data-ds-accent="info"'), 'El render usa CoreBadge y acento Theme V2 para estados y explicación.');
$assert(str_contains($html, '1.200 €') || str_contains($html, '1,200 €') || str_contains($html, '1200 €'), 'El pipeline conserva el importe agregado.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_team_uix_contract_test: OK (SQLite :memory:)\n");
