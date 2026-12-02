<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/catalogo.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$actions = [
    'gobp_cat_save' => ['gobp_catalogo.editar', ['POST']],
    'gobp_cat_delete' => ['gobp_catalogo.eliminar', ['POST']],
    'gobp_cat_cat_save' => ['gobp_catalogo.editar', ['POST']],
    'gobp_cat_cat_delete' => ['gobp_catalogo.eliminar', ['POST']],
    'gobp_cat_import' => ['gobp_catalogo.importar', ['POST']],
    'gobp_cat_export' => ['gobp_catalogo.exportar', ['GET', 'POST']],
    'gobp_cat_comparar' => ['gobp_catalogo.ver', ['GET', 'POST']],
    'gobp_cat_bulk' => ['gobp_catalogo.bulk', ['POST']],
];
foreach ($actions as $id => [$permission, $methods]) {
    $found = null;
    foreach (($manifest['actions'] ?? []) as $action) {
        if (($action['view'] ?? '') === 'gobp_catalogo' && ($action['id'] ?? '') === $id) $found = $action;
    }
    $assert(($found['permission'] ?? null) === $permission && ($found['methods'] ?? null) === $methods, "El manifest declara permiso/método para {$id}.");
    $assert(is_file($moduleRoot . '/actions/' . $id . '.php'), "Existe el handler declarado {$id}.");
}
foreach (['editar', 'eliminar', 'importar', 'exportar', 'bulk', 'ver'] as $permission) {
    $assert(str_contains($source, "'gobp_catalogo.' . \$permission"), "La vista compone permisos granulares gobp_catalogo.{$permission}.");
}
foreach (['data-core-pines-modal-root="1"', 'data-core-pines-modal-close="1"', 'Object.create($data)', 'CorePines.openModal', 'CorePines.closeModal'] as $contract) {
    $assert(str_contains($source, $contract), 'La vista aplica el ciclo CorePines: ' . $contract);
}
$assert(str_contains($source, "gob_module_active('gob_compras')"), 'La gestión de categorías comprueba la dependencia opcional Compras.');

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$install = static function (string $path) use ($pdo): void {
    $sql = (string) file_get_contents($path);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') $pdo->exec($statement);
    }
};
$install($root . '/modules/gob_base/db/install.sqlite.sql');
$install($moduleRoot . '/db/install.sqlite.sql');
$pdo->exec("INSERT INTO gob_catalogo (id, codigo, descripcion, unidad, precio, categoria) VALUES (1, 'CAT-01', 'Partida de prueba', 'ud', 25.5, 'general')");

$gestor_modulos = new class {
    public array $permissions = [];

    public function tienePermiso(string $module, string $permission, ?int $groupId): bool
    {
        return $module === 'gob_presupuestos' && $groupId === 5 && ($this->permissions[$permission] ?? false);
    }
};
$current_group_id = 5;
$module_action_result = null;
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
    $warnings[] = $message;
    return true;
});

$render = static function (array $permissions) use (&$gestor_modulos, &$current_group_id, &$module_action_result, $pdo, $viewPath): string {
    $gestor_modulos->permissions = array_fill_keys($permissions, true);
    $_GET = ['view' => 'gobp_catalogo'];
    ob_start();
    include $viewPath;
    return (string) ob_get_clean();
};

$allHtml = $render([
    'gobp_catalogo.editar', 'gobp_catalogo.eliminar', 'gobp_catalogo.importar',
    'gobp_catalogo.exportar', 'gobp_catalogo.bulk', 'gobp_catalogo.ver',
]);
$assert($warnings === [], 'El catálogo renderiza desde SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($allHtml, 'Partida de prueba') && str_contains($allHtml, 'CAT-01'), 'La lista conserva el registro fixture.');
$assert(str_contains($allHtml, 'hx-get="router.php?view=gobp_catalogo"')
    && str_contains($allHtml, 'hx-target="#go-cat-region"') && str_contains($allHtml, 'hx-swap="outerHTML"'), 'Los filtros conservan nombre, destino y swap.');
$assert(str_contains($allHtml, 'action=gobp_cat_import'), 'La acción HTMX de importación conserva destino.');
$assert(str_contains($allHtml, 'action=gobp_cat_export') && str_contains($allHtml, 'action=gobp_cat_bulk'), 'Export y edición masiva mantienen endpoints.');
$assert(substr_count($allHtml, 'data-core-pines-modal-root="1"') === 3, 'Comparación, CRUD e importación declaran diálogos CorePines sin Compras activa.');
$assert(!str_contains($allHtml, 'action=gobp_cat_cat_save'), 'La gestión de categorías no se renderiza si Compras no está activa.');

$restrictedHtml = $render(['gobp_catalogo.ver']);
$assert(str_contains($restrictedHtml, 'CAT-01'), 'La vista de solo lectura conserva filas y búsqueda.');
foreach ([
    'id="gobp-guide-nueva"', 'id="gobp-guide-importar"', 'gobp_cat_export',
    'id="go-cat-bulk-modo"', 'id="go-cat-bulk-valor"', 'onclick="goCat.edit(',
    'onclick="goCat.del(', '>Categorías</button>', 'gobp_cat_cat_save',
] as $forbidden) {
    $assert(!str_contains($restrictedHtml, $forbidden), 'El perfil sin acciones no ve control/end-point restringido: ' . $forbidden);
}
$assert(substr_count($restrictedHtml, 'data-core-pines-modal-root="1"') === 1
    && str_contains($restrictedHtml, 'id="go-cat-compare-modal"'), 'El usuario de solo lectura conserva solo el diálogo de comparación autorizado.');

restore_error_handler();
if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "gob_presupuestos_catalogo_uix_contract_test: OK (SQLite :memory:)\n");
