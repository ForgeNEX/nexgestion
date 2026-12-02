<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/followup.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    "ui_button_classes('secondary', 'sm')",
    "ui_button_classes('primary', 'sm')",
    "ui_badge_classes('neutral', 'soft', 'xs')",
    "ui_selectable_classes('toggle')",
    'data-ds-component="badge"',
    'data-ds-accent-role="text"',
    'data-gpc-followup-root',
    'data-gpc-followup-move-form',
    "root.addEventListener('dragstart'",
    "root.addEventListener('dragover'",
    "root.addEventListener('drop'",
    'root.dataset.gpcDndInitialized',
    'moveForm.requestSubmit()',
    'name="followup_stage_id"',
    "gpc_url('gpc_followup', ['action' => 'followup_move'])",
    "tienePermiso('gestion_prospectos_clientes', 'gpc_prospects.editar'",
] as $contract) {
    $assert(str_contains($source, $contract), 'La vista consume o conserva el contrato: ' . $contract);
}
$assert(!str_contains($source, 'document.addEventListener('), 'El drag/drop no instala listeners globales por fragmento.');
$assert(!str_contains($source, 'document.getElementById(\'main-content\').innerHTML'), 'El refresco del shell se delega a HTMX.');
$assert(!str_contains($source, 'window.__gpcFollowupDndInit'), 'El montaje no depende de una guarda global que deje obsoleta la raíz tras un swap.');

$followupAction = null;
$prospectMoveAction = null;
foreach (($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'followup_move') $followupAction = $action;
    if (($action['id'] ?? '') === 'prospect_move') $prospectMoveAction = $action;
}
$assert(($followupAction['view'] ?? '') === 'gpc_followup' && ($followupAction['permission'] ?? '') === 'gpc_followup.editar' && ($followupAction['methods'] ?? []) === ['POST'], 'El movimiento de etapa conserva la acción, permiso y método declarados.');
$assert(($prospectMoveAction['view'] ?? '') === 'gpc_prospects' && ($prospectMoveAction['permission'] ?? '') === 'gpc_prospects.editar' && ($prospectMoveAction['methods'] ?? []) === ['POST'], 'Convertir/reactivar conserva el handler y su permiso real.');

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec("INSERT INTO mod_gpc_followup_stages (id, slug, name, color, order_pos, is_system) VALUES (40, 'followup-test', 'Seguimiento test', 'blue', 1, 0)");
$pdo->exec("INSERT INTO mod_gpc_prospects
    (id, type, name, company_name, email, mobile_phone, section, followup_stage_id, status, lead_score, next_action_date)
    VALUES (31, 'PERSON', 'Prospecto seguimiento', 'Empresa demo', 'lead@example.test', '+34123456789', 'FOLLOWUP', 40, 'EN_SEGUIMIENTO', 'warm', '2000-01-01')");

$gestor_modulos = new class {
    public bool $canEditProspects = true;

    public function tienePermiso(string $module, string $permission, ?int $groupId): bool
    {
        return $module === 'gestion_prospectos_clientes'
            && $permission === 'gpc_prospects.editar'
            && $groupId === 5
            && $this->canEditProspects;
    }
};
$current_group_id = 5;
$_SESSION = ['user_id' => 5];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['view' => 'gpc_followup'];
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
$authorizedHtml = (string) ob_get_clean();
$assert($warnings === [], 'La vista renderiza en SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($authorizedHtml, 'Seguimiento test') && str_contains($authorizedHtml, 'Prospecto seguimiento'), 'La etapa y prospecto de seguimiento se renderizan.');
$assert(str_contains($authorizedHtml, 'data-gpc-followup-move-form') && str_contains($authorizedHtml, 'name="followup_stage_id"'), 'El formulario HTMX conserva el payload de movimiento.');
$assert(str_contains($authorizedHtml, 'action=followup_move') && str_contains($authorizedHtml, 'hx-target="#main-content" hx-swap="innerHTML"'), 'El drag/drop conserva acción, target y swap HTMX.');
$assert(str_contains($authorizedHtml, 'action=prospect_move') && str_contains($authorizedHtml, 'aria-label="Convertir en cliente"'), 'Con permiso de edición de prospectos se muestran las acciones autorizadas.');
$assert(str_contains($authorizedHtml, ':aria-pressed="(viewMode === \'kanban\').toString()"') && str_contains($authorizedHtml, 'data-ds-component="badge"'), 'Los toggles y estados conservan accesibilidad y primitivas Theme/Core.');

$gestor_modulos->canEditProspects = false;
ob_start();
include $viewPath;
$restrictedHtml = (string) ob_get_clean();
$assert(!str_contains($restrictedHtml, 'action=prospect_move'), 'No se ofrecen acciones de conversión/reactivación sin gpc_prospects.editar.');

restore_error_handler();
if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_followup_uix_contract_test: OK (SQLite :memory:)\n");
