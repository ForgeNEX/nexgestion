<?php

declare(strict_types=1);

/** Render and action-boundary contract for the materials tariff screens. */

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
require_once $root . '/helpers.php';
set_exception_handler(static function (Throwable $exception): void {
    fwrite(STDERR, $exception . PHP_EOL);
    exit(1);
});

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$_SESSION = [];

$schema = (string) file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec("INSERT INTO go_proveedores (id, nombre) VALUES (1, 'Proveedor Uno'), (2, 'Proveedor Dos')");
$pdo->exec("INSERT INTO go_materiales (id, codigo, nombre, categoria, unidad) VALUES
    (1, 'MAT-UIX-1', 'Material alza alta', 'general', 'ud'),
    (2, 'MAT-UIX-2', 'Material alza leve', 'general', 'ud'),
    (3, 'MAT-UIX-3', 'Material baja', 'general', 'ud'),
    (4, 'MAT-UIX-4', 'Material preferido', 'general', 'ud')");
$pdo->exec("INSERT INTO go_tarifas (id, material_id, proveedor_id, precio, unidad, preferido, fecha_actualizacion) VALUES
    (1, 1, 1, 106, 'ud', 0, date('now')),
    (2, 2, 1, 103, 'ud', 0, date('now')),
    (3, 3, 1, 95, 'ud', 0, date('now')),
    (4, 4, 2, 100, 'ud', 1, date('now'))");
$pdo->exec("INSERT INTO go_tarifa_historial (tarifa_id, precio_anterior, precio_nuevo, fecha) VALUES
    (1, 100, 106, datetime('now')),
    (2, 100, 103, datetime('now')),
    (3, 100, 95, datetime('now')),
    (4, 100, 100, datetime('now'))");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        throw new RuntimeException($message);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/tarifas.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        fwrite(STDERR, $exception . PHP_EOL);
        throw $exception;
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$tarifas = $render(['tab' => 'tarifas']);
$materiales = $render(['tab' => 'materiales']);
$partial = $render(['tab' => 'tarifas', 'partial' => 'table']);
$assert(str_contains($tarifas, 'MAT-UIX-1') && str_contains($tarifas, 'Proveedor Uno'), 'La pestaña de tarifas conserva filas y proveedor.');
$assert(str_contains($tarifas, '6,0%') && str_contains($tarifas, '3,0%') && str_contains($tarifas, '5,0%'), 'Las variaciones ascendente, bajo umbral y descendente conservan sus valores.');
$assert((bool)preg_match('/<span data-ds-accent="danger" data-ds-accent-role="text" class="[^"]*" title="Precio anterior: 100,00 €"><i[^>]*><\/i>6,0%/', $tarifas), 'La subida >5% genera el tono danger sin alterar su valor anterior.');
$assert((bool)preg_match('/<span data-ds-accent="warning" data-ds-accent-role="text" class="[^"]*" title="Precio anterior: 100,00 €"><i[^>]*><\/i>3,0%/', $tarifas), 'La subida <=5% genera el tono warning sin alterar su valor anterior.');
$assert((bool)preg_match('/<span data-ds-accent="success" data-ds-accent-role="text" class="[^"]*" title="Precio anterior: 100,00 €"><i[^>]*><\/i>5,0%/', $tarifas), 'La bajada genera el tono success sin alterar su valor anterior.');
$assert(substr_count($tarifas, 'data-core-kpi-card="1"') === 4
    && str_contains($tarifas, 'data-core-kpi-card-id="subidas_tarifa_90_dias"'), 'Las cuatro métricas y el KPI de alertas usan CoreKpiCard.');
$assert(substr_count($tarifas, 'data-core-pines-modal-root="1"') === 2
    && substr_count($tarifas, 'data-core-pines-modal-dialog="1"') === 2 && str_contains($materiales, 'MAT-UIX-4'), 'Ambas pestañas conservan datos y montan los diálogos CorePines completos.');
$assert(str_contains($tarifas, 'name="material_id"') && str_contains($tarifas, 'name="proveedor_id"')
    && str_contains($tarifas, 'name="preferido"') && str_contains($materiales, 'name="codigo"')
    && str_contains($materiales, 'name="categoria"'), 'Los campos y nombres del payload permanecen intactos.');
$assert(str_contains($partial, 'id="go-tar-region"') && str_contains($partial, 'data-core-kpi-card="1"')
    && !str_contains($partial, 'data-core-pines-modal-root="1"'), 'El modo parcial mantiene su región reemplazable sin inyectar el shell/modales.');

$source = (string) file_get_contents($module . '/views/tarifas.php');
$assert(str_contains($source, 'window.CorePines.openModal') && str_contains($source, 'window.CorePines.closeModal')
    && !preg_match('/(?:go-tar-modal|go-mat-modal)[^;]*classList\.(?:add|remove)\(/', $source), 'El ciclo modal pertenece a CorePines.');
$assert(str_contains($source, "goPost(URL + '&action=tarifa_save', new FormData(f)")
    && str_contains($source, "goPost(URL + '&action=mat_save', new FormData(f)"), 'Las acciones y el envío FormData no cambian.');
$assert(str_contains($source, 'hx-target="#go-tar-region" hx-swap="outerHTML"')
    && str_contains($source, 'hx-push-url="true"'), 'Filtros, navegación HTMX y push URL permanecen.');
$assert(!preg_match('/\b(?:bg|text|border|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|violet|rose|emerald|red|blue|sky|amber|teal|fuchsia)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source), 'La vista deja de fijar colores Tailwind físicos.');

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_tarifas'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista mantiene permisos.');
foreach (['mat_save' => 'obras_tarifas.editar', 'tarifa_save' => 'obras_tarifas.editar', 'mat_delete' => 'obras_tarifas.eliminar', 'tarifa_delete' => 'obras_tarifas.eliminar'] as $actionId => $permission) {
    $matches = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
        ($action['id'] ?? '') === $actionId && ($action['view'] ?? '') === 'obras_tarifas'
    ));
    $assert(count($matches) === 1 && ($matches[0]['permission'] ?? null) === $permission
        && ($matches[0]['methods'] ?? null) === ['POST'], "{$actionId} conserva permiso y método.");
}

fwrite(STDOUT, "UIX tarifas/materiales: OK\n");
