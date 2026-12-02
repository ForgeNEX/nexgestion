<?php

declare(strict_types=1);

$viewPath = __DIR__ . '/../views/config.php';
$source = (string) file_get_contents($viewPath);
$dashboardSource = (string) file_get_contents(__DIR__ . '/../views/dashboard.php');
$manifest = json_decode((string) file_get_contents(__DIR__ . '/../manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$tabs = [
    'navigation', 'sectors', 'tags', 'kanban_stages', 'followup_stages',
    'templates', 'custom_fields', 'rules', 'scoring', 'sla', 'products',
    'permissions', 'notifications', 'ai', 'webhooks', 'integrations', 'general',
];
preg_match_all("/'([a-z_]+)'\\s*=>\\s*\['label'/", $source, $tabMatches);
$sourceTabs = array_values(array_unique($tabMatches[1] ?? []));
sort($sourceTabs);
$expectedTabs = $tabs;
sort($expectedTabs);
$assert($sourceTabs === $expectedTabs, 'La configuración conserva exactamente sus 17 tabs.');

preg_match_all('/\bname=["\']([^"\']*)["\']/', $source, $nameMatches);
$names = $nameMatches[1] ?? [];
sort($names);
$assert(
    hash('sha256', implode("\n", $names)) === '4b14121d2c7fe3153afe30dd94bc091ffed35313dd358abbbdbc5ca5c74f7140',
    'La migración visual conserva los nombres y multiplicidad de todos los campos enviados.'
);

$routeSources = ['gpc_config' => $source, 'gpc_dashboard' => $dashboardSource];
$manifestActions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    $manifestActions[(string)($action['view'] ?? '') . '::' . (string)($action['id'] ?? '')] = $action;
}
foreach ($routeSources as $viewId => $viewSource) {
    preg_match_all("/gpc_url\\('([^']+)'\\s*,\\s*\\['action'\\s*=>\\s*'([^']+)'/", $viewSource, $routeMatches, PREG_SET_ORDER);
    $assert($routeMatches !== [], "La vista {$viewId} conserva acciones staff declaradas mediante gpc_url().");
    foreach ($routeMatches as $route) {
        $routeKey = $route[1] . '::' . $route[2];
        $assert(isset($manifestActions[$routeKey]), "El manifiesto declara la acción {$route[2]} para la vista {$route[1]}.");
    }
}

foreach ([
    "ui_field_classes('text', 'md')",
    "ui_field_classes('select', 'md')",
    "ui_field_classes('textarea', 'md')",
    "ui_field_classes('color', 'sm', 'auto')",
    "ui_field_classes('choice', 'sm')",
    "ui_button_classes('primary', 'md')",
    "ui_button_classes('danger', 'sm')",
    "ui_badge_classes('info', 'soft', 'xs')",
    "ui_selectable_classes('chip')",
    'ui_selected_attribute($isActive, \'current\')',
    'data-core-select',
    'data-ds-tone="attention"',
    'data-ds-accent="warning"',
    'hx-target="#main-content" hx-swap="innerHTML"',
    'hx-push-url="true"',
    "data-module-root=\"gestion_prospectos_clientes\"",
    "'action' => 'sector_save'",
    "'action' => 'kanban_stage_save'",
    "'action' => 'template_save'",
    "'action' => 'score_rule_save'",
    "'action' => 'product_save'",
    "'action' => 'sla_rule_save'",
    "'action' => 'sector_grant_save'",
    "'action' => 'webhook_save'",
    "'action' => 'settings_save'",
] as $contract) {
    $assert(str_contains($source, $contract), "La vista adopta/conserva contrato: {$contract}.");
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$module_action_result = null;
$tabsExpected = [
    'navigation' => 'Navegación', 'sectors' => 'Sectores y subsectores',
    'tags' => 'Etiquetas', 'kanban_stages' => 'Etapas Kanban',
    'followup_stages' => 'Etapas Seguimiento', 'templates' => 'Plantillas mensaje',
    'custom_fields' => 'Campos personalizados', 'rules' => 'Reglas automáticas',
    'scoring' => 'Lead scoring', 'sla' => 'SLAs por sector',
    'products' => 'Productos / servicios', 'permissions' => 'Permisos por sector',
    'notifications' => 'Notificaciones', 'ai' => 'Funciones IA',
    'webhooks' => 'Webhooks', 'integrations' => 'Integraciones CRM', 'general' => 'General',
];
$runtimeWarnings = [];
set_error_handler(static function (int $severity, string $message) use (&$runtimeWarnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true;
    }
    $runtimeWarnings[] = $message;
    return true;
});
foreach ($tabsExpected as $tab => $label) {
    $_GET = ['view' => 'gpc_config', 'tab' => $tab];
    ob_start();
    include $viewPath;
    $html = (string) ob_get_clean();
    $assert(str_contains($html, 'data-module-root="gestion_prospectos_clientes"'), "El tab {$tab} renderiza dentro de su raíz de módulo.");
    $assert(str_contains($html, $label), "El tab {$tab} renderiza su contenido legible.");
    $assert(str_contains($html, 'hx-target="#main-content"'), "El tab {$tab} conserva el destino SPA.");
    if ($tab === 'general') {
        $assert(
            str_contains($html, 'view=gpc_config&amp;action=prospect_restore_assignments_config&amp;tab=general')
                && str_contains($html, 'view=gpc_config&amp;action=prospect_recover_orphans_config&amp;tab=general'),
            'Las acciones de recuperación conservan la vista y pestaña General tras el POST.'
        );
    }
}
restore_error_handler();
$assert($runtimeWarnings === [], 'Los 17 tabs renderizan en SQLite en memoria sin warnings PHP: ' . implode(' | ', $runtimeWarnings));

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_config_uix_contract_test: OK (17 tabs, SQLite :memory:)\n");
