<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/clients.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    "ui_field_classes('text', 'md')",
    "ui_field_classes('select', 'md')",
    "ui_field_classes('textarea', 'md')",
    "ui_button_classes('primary', 'sm')",
    "ui_button_classes('secondary', 'sm')",
    "ui_button_classes('danger', 'sm', true)",
    "ui_badge_classes('neutral', 'soft', 'xs')",
    "ui_selectable_classes('toggle')",
    'data-core-select',
    'data-ds-component="badge"',
] as $primitive) {
    $assert(str_contains($source, $primitive), 'La vista consume el contrato/primitiva: ' . $primitive);
}
foreach ([
    'client_create' => ['gpc_clients.crear', ['POST']],
    'client_update' => ['gpc_clients.editar', ['POST']],
    'client_delete' => ['gpc_clients.eliminar', ['POST']],
    'client_export' => ['gpc_clients.exportar', ['GET', 'POST']],
] as $id => $contract) {
    $found = null;
    foreach (($manifest['actions'] ?? []) as $action) {
        if (($action['view'] ?? '') === 'gpc_clients' && ($action['id'] ?? '') === $id) $found = $action;
    }
    $assert(($found['permission'] ?? null) === $contract[0] && ($found['methods'] ?? null) === $contract[1], "El manifiesto conserva permiso/método de {$id}.");
    $assert(is_file($moduleRoot . '/actions/' . $id . '.php'), "Existe el handler {$id}.");
}
foreach (['crear', 'editar', 'eliminar', 'exportar'] as $permission) {
    $assert(str_contains($source, "'gpc_clients.{$permission}'"), "La UI consulta el permiso granular gpc_clients.{$permission}.");
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec("INSERT INTO mod_gpc_sectors (id, parent_id, name, slug, color, order_pos) VALUES (20, NULL, 'Sector demo', 'sector-demo', '#336699', 1)");
$pdo->exec("INSERT INTO mod_gpc_clients (id, name, company, email, phone, sector_id, notes) VALUES (50, 'Cliente demo', 'Empresa demo', 'cliente@example.test', '+34123456789', 20, 'Nota demo')");

$gestor_modulos = new class {
    public array $permissions = ['crear' => true, 'editar' => true, 'eliminar' => true, 'exportar' => true];

    public function tienePermiso(string $module, string $permission, ?int $groupId): bool
    {
        $prefix = 'gpc_clients.';
        return $module === 'gestion_prospectos_clientes'
            && $groupId === 5
            && str_starts_with($permission, $prefix)
            && ($this->permissions[substr($permission, strlen($prefix))] ?? false);
    }
};
$current_group_id = 5;
$_SESSION = ['user_id' => 5];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];
$module_action_result = null;
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) return true;
    $warnings[] = $message;
    return true;
});

$_GET = ['view' => 'gpc_clients'];
ob_start();
include $viewPath;
$listHtml = (string) ob_get_clean();
$assert($warnings === [], 'La lista se renderiza en SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($listHtml, 'Cliente demo') && str_contains($listHtml, 'Empresa demo') && str_contains($listHtml, 'Sector demo'), 'La cartera conserva cliente, empresa y sector.');
$assert(str_contains($listHtml, 'action=client_export') && str_contains($listHtml, 'action=client_delete'), 'La lista conserva las rutas de exportación y borrado autorizadas.');
$assert(str_contains($listHtml, 'mode=new&amp;id=50') && str_contains($listHtml, ':aria-pressed="filtersOpen.toString()"'), 'La lista conserva edición HTMX y el estado accesible del filtro.');
$assert(str_contains($listHtml, 'hx-target="#main-content" hx-swap="innerHTML"') && str_contains($listHtml, 'hx-push-url="true"'), 'La navegación conserva target, swap e historial HTMX.');
$assert(str_contains($listHtml, 'id="gpc-clients-query"') && str_contains($listHtml, 'for="gpc-clients-query"'), 'La búsqueda tiene un label asociado.');

$_GET = ['view' => 'gpc_clients', 'mode' => 'new', 'id' => '50'];
ob_start();
include $viewPath;
$editHtml = (string) ob_get_clean();
$assert($warnings === [], 'La ficha editable se renderiza sin warnings.');
$assert(str_contains($editHtml, 'action=client_update'), 'La ficha usa client_update para registros existentes.');
foreach (['id', 'name', 'company', 'email', 'phone', 'sector_id', 'notes'] as $field) {
    if ($field === 'id') {
        $assert(str_contains($editHtml, 'name="id"'), 'La edición conserva el ID enviado.');
        continue;
    }
    $assert(str_contains($editHtml, 'name="' . $field . '"'), "La ficha conserva el campo {$field}.");
}
foreach (['gpc-client-name', 'gpc-client-company', 'gpc-client-email', 'gpc-client-phone', 'gpc-client-sector', 'gpc-client-notes'] as $id) {
    $assert(str_contains($editHtml, 'id="' . $id . '"') && str_contains($editHtml, 'for="' . $id . '"'), "El control {$id} tiene label asociado.");
}

$_GET = ['view' => 'gpc_clients', 'mode' => 'new'];
ob_start();
include $viewPath;
$createHtml = (string) ob_get_clean();
$assert(str_contains($createHtml, 'action=client_create'), 'El alta conserva su acción declarada.');

$gestor_modulos->permissions = [];
$_GET = ['view' => 'gpc_clients'];
ob_start();
include $viewPath;
$readOnlyList = (string) ob_get_clean();
$assert(!str_contains($readOnlyList, 'action=client_create') && !str_contains($readOnlyList, 'action=client_export') && !str_contains($readOnlyList, 'action=client_delete') && !str_contains($readOnlyList, 'mode=new&amp;id=50'), 'La lista de lectura no ofrece mutaciones ni exportación sin permisos.');

$_GET = ['view' => 'gpc_clients', 'mode' => 'new', 'id' => '50'];
ob_start();
include $viewPath;
$readOnlyEdit = (string) ob_get_clean();
$assert(!str_contains($readOnlyEdit, 'action=client_update') && !str_contains($readOnlyEdit, 'name="notes"'), 'Un grupo sin permiso de edición no recibe el formulario de mutación.');
restore_error_handler();

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_clients_uix_contract_test: OK (SQLite :memory:)\n");
