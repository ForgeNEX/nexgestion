<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/form.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$formView = null;
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'capt_form') $formView = $view;
}
$assert(($formView['file'] ?? '') === 'form.php' && ($formView['permissions'] ?? []) === ['ver', 'crear', 'editar', 'gestionar'], 'La vista conserva los permisos declarados.');
$expectedActions = [
    'captacion_save' => ['capt_form.crear', ['POST']],
    'borrador_guardar' => ['capt_form.crear', ['POST']],
    'dup_check' => ['capt_form.ver', ['GET', 'POST']],
    'dup_confirmar' => ['capt_form.crear', ['POST']],
    'dup_forzar' => ['capt_form.gestionar', ['POST']],
];
$actualActions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    if (($action['view'] ?? '') === 'capt_form') {
        $actualActions[(string) ($action['id'] ?? '')] = [$action['permission'] ?? '', $action['methods'] ?? []];
    }
}
foreach ($expectedActions as $actionId => $contract) {
    $assert(($actualActions[$actionId] ?? null) === $contract, "La acción {$actionId} conserva permiso y método.");
}

$assert(str_contains($source, "ui_field_classes('text')") && str_contains($source, "ui_field_classes('choice', 'md', 'auto')"), 'Los dos controles locales usan CoreForm/CoreChoice.');
$assert(str_contains($source, 'for="cv-pf-tel"') && str_contains($source, "ui_field_label_classes()"), 'El teléfono preflight conserva su asociación y label CoreForm.');
$assert(!preg_match('/<button\b[^>]*\bclass="(?:inline-flex|px-|bg-|border-)[^"]*(?:rounded-lg|rounded-md)/s', $source), 'Los botones directos no mantienen pieles escritas a mano.');
foreach ([
    "ui_button_classes('primary', 'sm')",
    "ui_button_classes('secondary', 'sm')",
    "ui_button_classes('danger', 'sm')",
    "ui_button_classes('ghost', 'sm')",
    "ui_button_classes('primary', 'md')",
    "ui_button_classes('secondary', 'md')",
    "ui_button_classes('danger', 'md')",
] as $primitive) {
    $assert(str_contains($source, $primitive), 'La vista prepara una variante CoreButton: ' . $primitive);
}
foreach ([
    'data-cv-nav', 'data-cv-traspaso', 'data-cv-forzar', 'data-cv-reactivar',
    'data-cv-reclamar', 'data-cv-cliente', 'data-cv-cliente-crear', 'data-cv-pf-forzar', 'data-cv-pf-continuar',
    'dupCheck', 'dupConfirmar', 'dupForzar', 'borrador',
] as $contract) {
    $assert(str_contains($source, $contract), 'Se conserva el selector/contrato del flujo: ' . $contract);
}
$assert(str_contains($source, "name=\"dup_token\"") && str_contains($source, "name=\"dup_forzar_token\""), 'Se conservan ambos tokens del servidor.');
$assert(str_contains($source, '\'esNuevo\'   => !$isEdit'), 'La vista mantiene separadas las ramas de alta y edición.');

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$GLOBALS['current_user'] = ['id' => 17, 'group_id' => 1, 'name' => 'Operador test'];
$schema = (string) file_get_contents($moduleRoot . '/db/install.sqlite.sql');
$schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? $schema;
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}

$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['view' => 'capt_form'];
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

$assert($warnings === [], 'El alta renderiza en SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'id="cv-preflight"') && preg_match('/id="cv-form-cuerpo"[^>]*\bhidden/', $html) === 1, 'El alta conserva preflight y formulario oculto por el servidor.');
$assert(str_contains($html, 'name="prop_nombre"') && str_contains($html, 'id="cv-pf-tel"'), 'El flujo conserva nombre y teléfono como datos de alta iniciales.');
$assert(str_contains($html, 'hx-target="#main-content"') && str_contains($html, 'hx-swap="innerHTML"'), 'El formulario conserva destino/swap HTMX.');
$assert(str_contains($html, 'captacion_save') && str_contains($html, 'ui-btn'), 'El HTML mantiene la acción de guardado y emite clases CoreButton.');

if (preg_match('/data-cv-cfg="([^"]*)"/', $html, $configMatch) === 1) {
    $config = json_decode(htmlspecialchars_decode($configMatch[1], ENT_QUOTES), true);
    $assert(is_array($config) && isset($config['ui']['fieldChoice'], $config['ui']['buttonDangerSm'], $config['ui']['buttonPrimaryMd']), 'El mount entrega al runtime las clases oficiales que usan sus acciones generadas.');
} else {
    $assert(false, 'El mount conserva data-cv-cfg.');
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "captacion_form_ui_contract_test: OK (SQLite :memory:)\n");
