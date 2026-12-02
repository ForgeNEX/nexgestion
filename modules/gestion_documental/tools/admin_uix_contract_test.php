<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "admin_uix_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec("INSERT INTO mod_gestdoc_templates (operacion_tipo, phase, item_key, item_label, orden, obligatorio) VALUES ('GENERAL', 'APERTURA', 'dni_cliente', 'DNI del cliente', 10, 1)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
foreach (['save_template_item', 'delete_template_item'] as $actionId) {
    $action = null;
    foreach ((array) ($manifest['actions'] ?? []) as $candidate) {
        if (($candidate['id'] ?? '') === $actionId) $action = $candidate;
    }
    $assert(($action['view'] ?? '') === 'gestdoc_admin'
        && ($action['permission'] ?? '') === 'gestdoc_admin.gestionar'
        && ($action['methods'] ?? []) === ['POST'], "La action {$actionId} conserva su contrato.");
    $handler = (string) file_get_contents($moduleRoot . '/actions/' . ($action['file'] ?? ''));
    $assert(str_contains($handler, "['gestdoc_admin.gestionar']"), "El guard de {$actionId} coincide con el manifiesto.");
}

$render = static function (array $permissions) use ($moduleRoot, $pdo): string {
    $module_action_result = null;
    $current_group_id = 9;
    $gestor_modulos = new class($permissions) {
        public function __construct(private array $permissions) {}
        public function tienePermiso(string $slug, string $permission, ?int $groupId): bool
        {
            return $slug === 'gestdoc' && $groupId === 9 && ($this->permissions[$permission] ?? false);
        }
    };
    ob_start();
    try {
        include $moduleRoot . '/views/admin.php';
        return (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw new RuntimeException("Falló el render: {$error->getMessage()}", 0, $error);
    }
};

$reader = $render(['gestdoc_admin.ver' => true]);
$assert(str_contains($reader, 'DNI del cliente'), 'La lectura conserva los datos de plantilla.');
$assert(str_contains($reader, 'Modo de solo lectura'), 'La lectura informa que las mutaciones están deshabilitadas.');
$assert(!str_contains($reader, 'hx-post="router.php?view=gestdoc_admin&action='), 'La lectura no recibe forms POST mutadores.');
$assert(!str_contains($reader, 'name="item_label"') && !str_contains($reader, 'name="obligatorio"'), 'La lectura no recibe campos de edición.');

$manager = $render(['gestdoc_admin.ver' => true, 'gestdoc_admin.gestionar' => true]);
$assert(!str_contains($manager, 'Modo de solo lectura'), 'La gestión no muestra el aviso de lectura.');
$assert(str_contains($manager, 'hx-post="router.php?view=gestdoc_admin&action=save_template_item"'), 'La gestión conserva la ruta de alta.');
$assert(str_contains($manager, 'hx-post="router.php?view=gestdoc_admin&action=delete_template_item"'), 'La gestión conserva la ruta de borrado.');
$assert(str_contains($manager, 'name="operacion_tipo"') && str_contains($manager, 'name="phase"') && str_contains($manager, 'name="item_label"') && str_contains($manager, 'name="orden"'), 'La gestión conserva names y payload.');
$assert(str_contains($manager, 'data-core-select data-core-select-search="false"') && str_contains($manager, 'window.CoreSelect.mount(moduleRoot)'), 'Los selects nativos usan y montan CoreSelect.');
$assert(str_contains($manager, ui_field_classes('choice', 'md', 'auto')), 'La casilla usa la primitiva CoreChoice.');
$assert(str_contains($manager, ui_button_classes('primary', 'sm')) && str_contains($manager, ui_button_classes('danger', 'sm')), 'Alta, regreso y borrado usan primitivas de botón.');
$assert(str_contains($manager, "opSel.dataset.gdInit = '1'"), 'El listener dependiente conserva su guard HTMX/idempotente.');
$assert(str_contains($manager, 'hx-target="#main-content"'), 'Los formularios conservan el target HTMX.');

fwrite(STDOUT, "admin_uix_contract_test: OK\n");
