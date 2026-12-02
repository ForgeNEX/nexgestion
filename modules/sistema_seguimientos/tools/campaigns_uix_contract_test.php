<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/campaigns.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    'ui_field_classes(\'text\', \'sm\')',
    'ui_field_classes(\'text\', \'sm\', \'auto\')',
    'ui_field_classes(\'select\', \'sm\')',
    'ui_button_classes(\'primary\', \'sm\')',
    'ui_button_classes(\'danger\', \'sm\', true)',
] as $primitive) {
    $assert(str_contains($source, $primitive), 'La vista consume la primitiva esperada: ' . $primitive);
}
$assert(str_contains($source, 'ui_badge_classes($campaignStatusTone('), 'Los estados usan la primitiva oficial CoreBadge.');
$assert(str_contains($source, 'core_kpi_card.php'), 'El embudo usa CoreKpiCard en lugar de tarjetas métricas locales.');
$assert(str_contains($source, "'colors'  => ['ramp']"), 'El gráfico delega la rampa a CRMECharts/Theme V2.');
$assert(str_contains($source, "tienePermiso('gestion_prospectos_clientes', 'gpc_campaigns.crear'"), 'La creación sólo se muestra con el permiso declarado.');
$assert(str_contains($source, "tienePermiso('gestion_prospectos_clientes', 'gpc_campaigns.editar'"), 'La edición sólo se muestra con el permiso declarado.');
$assert(str_contains($source, "tienePermiso('gestion_prospectos_clientes', 'gpc_campaigns.eliminar'"), 'El borrado sólo se muestra con el permiso declarado.');
$assert(str_contains($source, "tienePermiso('gestion_prospectos_clientes', 'gpc_campaigns.gestionar'"), 'El despacho sólo se muestra con el permiso declarado.');

$expectedActions = [
    'campaign_save' => ['gpc_campaigns.crear', ['POST']],
    'campaign_delete' => ['gpc_campaigns.eliminar', ['POST']],
    'campaign_status' => ['gpc_campaigns.editar', ['POST']],
    'campaign_step_save' => ['gpc_campaigns.editar', ['POST']],
    'campaign_step_delete' => ['gpc_campaigns.editar', ['POST']],
    'campaign_dispatch' => ['gpc_campaigns.gestionar', ['GET', 'POST']],
];
$actualActions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    if (($action['view'] ?? '') === 'gpc_campaigns') {
        $actualActions[(string) ($action['id'] ?? '')] = [$action['permission'] ?? '', $action['methods'] ?? []];
    }
}
foreach ($expectedActions as $actionId => $contract) {
    $assert(($actualActions[$actionId] ?? null) === $contract, "La acción {$actionId} conserva su permiso y método declarados.");
    $assert(is_file($moduleRoot . '/actions/' . $actionId . '.php'), "Existe el handler declarado {$actionId}.");
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec("INSERT INTO mod_gpc_segments (id, name, filter_json) VALUES (70, 'Segmento demo', '{}')");
$pdo->exec("INSERT INTO mod_gpc_templates (id, kind, name, body) VALUES (80, 'email', 'Plantilla demo', 'Contenido')");
$pdo->exec("INSERT INTO mod_gpc_campaigns (id, name, segment_id, status) VALUES (50, 'Campaña demo', 70, 'active')");
$pdo->exec("INSERT INTO mod_gpc_campaign_steps (id, campaign_id, step_order, delay_days, template_id, condition_json)
    VALUES (60, 50, 1, 2, 80, '{\"min_lead_score\":\"warm\"}')");
$pdo->exec("INSERT INTO mod_gpc_campaign_runs (id, campaign_id, prospect_id, current_step, status)
    VALUES (90, 50, 1, 1, 'pending')");
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO users (id, name) VALUES (5, 'Agente de prueba')");

$gestor_modulos = new class {
    public array $permissions = ['crear' => true, 'editar' => true, 'eliminar' => true, 'gestionar' => true];

    public function tienePermiso(string $module, string $permission, ?int $groupId): bool
    {
        $prefix = 'gpc_campaigns.';
        return $module === 'gestion_prospectos_clientes'
            && $groupId === 5
            && str_starts_with($permission, $prefix)
            && ($this->permissions[substr($permission, strlen($prefix))] ?? false);
    }
};
$current_group_id = 5;
$current_user_id = 5;
$_SESSION = ['user_id' => 5];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['view' => 'gpc_campaigns'];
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
$listHtml = (string) ob_get_clean();
$assert($warnings === [], 'La lista renderiza SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($listHtml, 'Campaña demo') && str_contains($listHtml, 'Segmento demo'), 'La lista conserva el registro y el segmento.');
$assert(str_contains($listHtml, 'id="gpc-campaign-name"') && str_contains($listHtml, 'for="gpc-campaign-name"'), 'El nombre de campaña queda etiquetado y asociado.');
$assert(str_contains($listHtml, 'id="gpc-campaign-segment"') && str_contains($listHtml, 'for="gpc-campaign-segment"') && str_contains($listHtml, 'data-core-select'), 'El segmento usa etiqueta asociada y CoreSelect.');
$assert(str_contains($listHtml, 'hx-target="#main-content" hx-swap="innerHTML"') && str_contains($listHtml, 'hx-push-url="true"'), 'La navegación lista conserva target, swap e historial HTMX.');
$assert(str_contains($listHtml, 'data-ds-component="badge"') && str_contains($listHtml, 'data-ds-accent="success"'), 'El estado activo usa badge y tono semántico.');

$gestor_modulos->permissions = ['editar' => true, 'eliminar' => true, 'gestionar' => true];
$_GET = ['view' => 'gpc_campaigns', 'mode' => 'edit', 'id' => '50'];
ob_start();
include $viewPath;
$editHtml = (string) ob_get_clean();
restore_error_handler();
$assert(str_contains($editHtml, 'Plantilla demo') && str_contains($editHtml, 'Paso 1'), 'La edición conserva detalle de campaña y paso.');
foreach (['step_order', 'delay_days', 'template_id', 'condition_json', 'campaign_id', 'status'] as $field) {
    $assert(str_contains($editHtml, 'name="' . $field . '"'), "La edición conserva el campo {$field}.");
}
foreach (['campaign_step_save', 'campaign_step_delete', 'campaign_status', 'campaign_dispatch'] as $actionId) {
    $assert(str_contains($editHtml, 'action=' . $actionId), "La edición conserva la acción {$actionId}.");
}
foreach (['gpc-campaign-step-order', 'gpc-campaign-delay-days', 'gpc-campaign-template', 'gpc-campaign-condition'] as $id) {
    $assert(str_contains($editHtml, 'id="' . $id . '"') && str_contains($editHtml, 'for="' . $id . '"'), "El control {$id} tiene label asociado.");
}

$gestor_modulos->permissions = [];
$_GET = ['view' => 'gpc_campaigns'];
ob_start();
include $viewPath;
$readOnlyList = (string) ob_get_clean();
$assert(!str_contains($readOnlyList, 'action=campaign_save') && !str_contains($readOnlyList, 'action=campaign_delete'), 'La lista no ofrece acciones sin permisos crear/eliminar.');

$gestor_modulos->permissions = [];
$_GET = ['view' => 'gpc_campaigns', 'mode' => 'edit', 'id' => '50'];
ob_start();
include $viewPath;
$readOnlyEdit = (string) ob_get_clean();
$assert(!str_contains($readOnlyEdit, 'action=campaign_step_save') && !str_contains($readOnlyEdit, 'action=campaign_step_delete') && !str_contains($readOnlyEdit, 'action=campaign_status') && !str_contains($readOnlyEdit, 'action=campaign_dispatch'), 'La ficha no ofrece mutaciones sin permisos editar/gestionar.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_campaigns_uix_contract_test: OK (SQLite :memory:)\n");
