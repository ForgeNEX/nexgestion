<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$module = $root . '/modules/broker_hipotecario';
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

require_once $module . '/actions/_guard.php';
$assert(function_exists('broker_action_bootstrap'), 'La guarda declara la función que invocan las acciones.');

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true);
$assert(is_array($manifest), 'El manifest del módulo es JSON válido.');
$detailAction = null;
foreach (($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'update_expediente_status') {
        $detailAction = $action;
        break;
    }
}
$assert(is_array($detailAction), 'El manifest declara update_expediente_status.');
$assert(($detailAction['view'] ?? '') === 'broker_expediente_detalle', 'La acción de estado pertenece a la vista que la invoca.');
$assert(($detailAction['permission'] ?? '') === 'broker_expediente_detalle.editar', 'El contrato de acción usa el permiso de edición de detalle.');
$assert(($detailAction['methods'] ?? []) === ['POST'], 'La acción conserva POST.');

$actionSource = (string) file_get_contents($module . '/actions/update_expediente_status.php');
$assert(str_contains($actionSource, "['broker_expediente_detalle.editar']"), 'La guarda de estado y el manifest exigen el mismo permiso.');
$assert(str_contains($actionSource, "['POST']"), 'El handler conserva el método POST.');

$view = (string) file_get_contents($module . '/views/expediente_detalle.php');
$assert(str_contains($view, '$canEditExpediente') && str_contains($view, "'broker_expediente_detalle.editar'"), 'La vista calcula el permiso antes de mostrar controles de edición.');
$assert(substr_count($view, 'data-core-select') >= 3, 'Los selectores de estado y oferta declaran CoreSelect.');
$assert(substr_count($view, 'ui_field_classes(') >= 12, 'Los campos de detalle reutilizan ui_field_classes().');
$assert(substr_count($view, 'ui_button_classes(') >= 6, 'Las acciones de formularios reutilizan ui_button_classes().');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec((string) file_get_contents($module . '/db/install.sqlite.sql'));
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente prueba')");
$pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Agente prueba')");
$pdo->exec("INSERT INTO broker_expedientes (id, codigo, client_id, estado) VALUES (1, 'BR-001', 1, 'nuevo')");
$pdo->exec("INSERT INTO broker_hitos_expediente (expediente_id, tipo) VALUES (1, 'fein')");

$renderDetail = static function (PDO $pdo, bool $canEdit, string $modulePath): string {
    require_once dirname($modulePath, 2) . '/helpers.php';
    $gestor_modulos = new class($canEdit) {
        public function __construct(private bool $canEdit) {}
        public function tienePermiso(string $module, string $permission, ?int $groupId): bool
        {
            return $module === 'broker_hipotecario' && $permission === 'broker_expediente_detalle.editar' && $this->canEdit;
        }
    };
    $current_group_id = 1;
    $module_action_result = [];
    $_GET['id'] = '1';
    ob_start();
    include $modulePath . '/views/expediente_detalle.php';
    return (string) ob_get_clean();
};
$readOnlyHtml = $renderDetail($pdo, false, $module);
$editableHtml = $renderDetail($pdo, true, $module);
$assert(!str_contains($readOnlyHtml, 'hx-post='), 'La vista renderizada en solo lectura no publica formularios de mutación.');
$assert(!str_contains($readOnlyHtml, '+ Añadir oferta') && !str_contains($readOnlyHtml, '+ Añadir nota'), 'La vista de solo lectura oculta controles para crear.');
$assert(str_contains($editableHtml, 'action=update_expediente_status&view=broker_expediente_detalle'), 'La vista editable conserva la ruta de actualización de estado.');
$assert(str_contains($editableHtml, 'data-core-select') && str_contains($editableHtml, 'name="expediente_id"'), 'El render editable conserva CoreSelect y el payload del expediente.');

foreach (glob($module . '/actions/*.php') ?: [] as $actionPath) {
    if (basename($actionPath) === '_guard.php') {
        continue;
    }
    $source = (string) file_get_contents($actionPath);
    if (str_contains($source, "require_once __DIR__ . '/_guard.php'")) {
        $assert(str_contains($source, 'broker_action_bootstrap('), basename($actionPath) . ' llama a la API de guarda disponible.');
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: Broker Hipotecario mantiene alineados guarda, permisos, manifest, formularios y primitives UIX.\n";
