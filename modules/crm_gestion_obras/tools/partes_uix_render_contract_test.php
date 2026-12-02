<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
function go_require(string $permission): void {}
function go_puede_ver(string $viewId, string $permission = 'ver'): bool {
    return (bool) ($GLOBALS['testPermissions'][$viewId . '.' . $permission] ?? $GLOBALS['testPermissions'][$permission] ?? true);
}
require_once $root . '/helpers.php';
set_exception_handler(static function (Throwable $exception): void {
    fwrite(STDERR, (string) $exception . PHP_EOL);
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
$pdo->exec("INSERT INTO go_trabajadores (id,nombre,categoria,coste_hora,estado) VALUES (1,'O''Brien <script>alert(1)</script>','peon',20,'activo')");
$pdo->exec("INSERT INTO go_obras (id,numero,nombre,client_id,estado) VALUES (1,'OBR-2026-001','Obra de prueba',1,'ejecucion')");
$pdo->exec("INSERT INTO go_partes (id,trabajador_id,obra_id,fecha,tareas,horas,materiales,observaciones,estado) VALUES
    (1,1,1,'2026-09-21','Reparación de O''Brien <script>alert(1)</script>',8,'Mortero','Nota de prueba','pendiente'),
    (2,1,1,'2026-09-20','Acabados',6,'Pintura','', 'validado')");
$pdo->exec("UPDATE go_partes SET sync_uid='field-1' WHERE id=1");
$pdo->exec("UPDATE go_partes SET validado_at='2026-09-20 11:00:00' WHERE id=2");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = ['view' => 'obras_partes'] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/partes.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        fwrite(STDERR, (string) $exception . PHP_EOL);
        exit(1);
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$html = $render();
$partial = $render(['partial' => 'table']);
$assert(str_contains($html, 'O&#039;Brien &lt;script&gt;') && str_contains($html, 'Reparación de O&#039;Brien &lt;script&gt;')
    && !str_contains($html, '<script>alert(1)</script>'), 'Datos de trabajador/tarea se emiten escapados como texto.');
$assert(str_contains($html, 'data-core-pines-modal-root="1"')
    && str_contains($html, 'data-core-pines-modal-dialog="1"')
    && str_contains($html, 'role="dialog" aria-modal="true"')
    && str_contains($html, 'data-core-pines-modal-close="1"')
    && str_contains($html, 'window.CorePines.openModal(modal(), { initialFocus:')
    && str_contains($html, 'window.CorePines.closeModal(modal())'), 'El formulario delegado debe usar CorePines Modal accesible.');
$assert(str_contains($html, 'parte_sync') && str_contains($html, 'parte_validar')
    && str_contains($html, 'parte_save') && str_contains($html, 'parte_delete')
    && str_contains($html, 'parte_export'), 'Se conservan sync, validación, edición, borrado y exportación.');
$assert(str_contains($partial, 'hx-target="#go-partes-region"') && str_contains($partial, 'hx-swap="outerHTML"')
    && str_contains($html, 'hx-trigger="submit, change"'), 'Filtros y refresco parcial conservan sus contratos HTMX.');
$assert(str_contains($html, 'Pendientes de validar') && str_contains($html, 'Validados')
    && str_contains($html, 'Horas parte (este mes)') && str_contains($html, 'Sincronizado desde la app de campo'),
    'Se conservan los KPIs y el estado de sincronización de dominio.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista completa debe emitir HTML válido.');
$xpath = new DOMXPath($dom);
$edit = $xpath->query('//button[@aria-label="Editar parte del 21/09/2026"]')->item(0);
$assert($edit instanceof DOMElement && str_contains($edit->getAttribute('onclick'), '\\u0027')
    && str_contains($edit->getAttribute('onclick'), '\\u003Cscript\\u003E')
    && !str_contains($edit->getAttribute('onclick'), "O'Brien")
    && !str_contains($edit->getAttribute('onclick'), 'validado_at'), 'El payload de edición es mínimo y serializado con JSON_HEX_*.');
$assert($xpath->query('//*[@data-core-pines-modal-root="1"]//*[@data-core-pines-modal-dialog="1" and @role="dialog" and @aria-modal="true"]')->length === 1,
    'CorePines identifica un diálogo modal accesible.');

$GLOBALS['testPermissions'] = ['editar' => false, 'eliminar' => false, 'exportar' => false];
$readOnly = $render();
$assert(!str_contains($readOnly, 'goParteNew()') && !str_contains($readOnly, 'goParteSync()')
    && !str_contains($readOnly, 'goParteValidar(') && !str_contains($readOnly, 'goParteEdit(')
    && !str_contains($readOnly, 'data-core-pines-modal-root="1"') && !str_contains($readOnly, 'parte_export')
    && !str_contains($readOnly, 'goParteDelete('), 'La vista de sólo lectura no expone mutaciones ni exportación.');
$GLOBALS['testPermissions'] = ['editar' => true, 'eliminar' => false, 'exportar' => false];
$editOnly = $render();
$assert(str_contains($editOnly, 'goParteNew()') && str_contains($editOnly, 'goParteValidar(')
    && str_contains($editOnly, 'goParteEdit(') && str_contains($editOnly, 'goParteSync()')
    && !str_contains($editOnly, 'goParteDelete(') && !str_contains($editOnly, 'parte_export'),
    'Editar habilita alta/validación/sync; eliminar y exportar mantienen permisos independientes.');
$GLOBALS['testPermissions'] = ['editar' => false, 'eliminar' => true, 'exportar' => true];
$deleteExport = $render();
$assert(!str_contains($deleteExport, 'goParteNew()') && !str_contains($deleteExport, 'goParteEdit(')
    && str_contains($deleteExport, 'goParteDelete(') && str_contains($deleteExport, 'parte_export'),
    'Eliminar y exportar pueden concederse sin exponer edición.');
$GLOBALS['testPermissions'] = [];

$source = (string) file_get_contents($module . '/views/partes.php');
foreach ([
    "URL + '&action=parte_save'",
    "URL + '&action=parte_validar'",
    "URL + '&action=parte_delete'",
    "URL + '&action=parte_sync'",
    "action=parte_export",
] as $contract) {
    $assert(str_contains($source, $contract), 'Se conserva la ruta de action: ' . $contract);
}
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === 'obras_partes'))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva los permisos declarados.');
foreach ([
    'parte_save' => ['obras_partes.editar', ['POST']],
    'parte_validar' => ['obras_partes.editar', ['POST']],
    'parte_delete' => ['obras_partes.eliminar', ['POST']],
    'parte_sync' => ['obras_partes.editar', ['POST']],
    'parte_export' => ['obras_partes.exportar', ['GET', 'POST']],
] as $id => [$permission, $methods]) {
    $action = array_values(array_filter($manifest['actions'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === $id))[0] ?? [];
    $assert(($action['permission'] ?? null) === $permission && ($action['methods'] ?? null) === $methods,
        'Se preservan permiso y métodos declarados para ' . $id . '.');
}

echo "partes_uix_render_contract_test: OK\n";
