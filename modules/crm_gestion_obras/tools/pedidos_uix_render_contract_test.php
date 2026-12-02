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
$pdo->exec("INSERT INTO go_proveedores (id,nombre,condiciones_pago) VALUES (1,'Proveedor O''Brien <script>alert(1)</script>','30 días')");
$pdo->exec("INSERT INTO go_obras (id,numero,nombre,client_id,estado) VALUES (1,'OBR-2026-001','Obra de prueba',1,'ejecucion')");
$pdo->exec("INSERT INTO go_pedidos (id,numero,proveedor_id,obra_id,origen,estado,importe,fecha,recibido_at) VALUES
    (1,'OC-O''Brien <script>alert(1)</script>',1,1,'manual','borrador',80,'2026-09-23',NULL),
    (2,'OC-REC-0002',1,1,'presupuesto','recibido',120,'2026-09-20','2026-09-21 10:00:00')");
$pdo->exec("INSERT INTO go_pedido_lineas (pedido_id,descripcion,cantidad,precio,importe,recibido) VALUES (1,'Pavimento',10,8,80,0)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = ['view' => 'obras_pedidos'] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/pedidos.php';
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
$partial = $render(['partial' => 'table', 'q' => 'OC-O’Brien']);
$assert(str_contains($html, 'OC-O&#039;Brien &lt;script&gt;')
    && str_contains($html, 'Proveedor O&#039;Brien &lt;script&gt;')
    && !str_contains($html, '<script>alert(1)</script>'), 'Número/proveedor se representan como texto HTML escapado.');
$assert(str_contains($html, 'data-core-pines-modal-root="1"')
    && str_contains($html, 'data-core-pines-modal-dialog="1"')
    && str_contains($html, 'role="dialog" aria-modal="true"')
    && str_contains($html, 'data-core-pines-modal-close="1"')
    && str_contains($html, 'window.CorePines.openModal(modal(), { initialFocus:')
    && str_contains($html, 'window.CorePines.closeModal(modal())'), 'El alta usa CorePines Modal accesible.');
$assert(str_contains($html, 'Borradores') && str_contains($html, 'Enviados (en curso)')
    && str_contains($html, 'Comprado este mes') && str_contains($html, 'Pendiente de recibir')
    && str_contains($html, 'Recibido'), 'KPIs y estado de recepción conservan sus datos visibles.');
$assert(str_contains($partial, 'hx-target="#go-ped-region"') && str_contains($partial, 'hx-swap="outerHTML"')
    && str_contains($html, 'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"')
    && str_contains($html, 'hx-push-url="true"'), 'Búsqueda, filtros y navegación conservan HTMX.');
$assert(!str_contains($html, 'style="padding-left:38px"') && str_contains($html, 'pl-10 pr-3'),
    'El campo de búsqueda no compite con un estilo inline contra la primitive.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista debe emitir HTML válido.');
$xpath = new DOMXPath($dom);
$delete = $xpath->query('//button[@aria-label="Eliminar pedido OC-O\'Brien <script>alert(1)</script>"]')->item(0);
$assert($delete instanceof DOMElement && str_contains($delete->getAttribute('onclick'), '\\u0027')
    && str_contains($delete->getAttribute('onclick'), '\\u003Cscript\\u003E')
    && !str_contains($delete->getAttribute('onclick'), "O'Brien"), 'El número de pedido cruza a JS como JSON_HEX_* y no como código interpolado.');
$assert($xpath->query('//*[@data-core-pines-modal-root="1"]//*[@data-core-pines-modal-dialog="1" and @role="dialog" and @aria-modal="true"]')->length === 1,
    'CorePines identifica el único diálogo modal.');

$GLOBALS['testPermissions'] = ['editar' => false, 'eliminar' => false, 'exportar' => false];
$readOnly = $render();
$assert(!str_contains($readOnly, 'goPedNew()') && !str_contains($readOnly, 'goPedDelete(')
    && !str_contains($readOnly, 'data-core-pines-modal-root="1"')
    && !str_contains($readOnly, 'action=ped_pdf') && !str_contains($readOnly, 'action=ped_export'),
    'La vista de sólo lectura no expone mutaciones, modal ni exportación.');
$GLOBALS['testPermissions'] = ['editar' => true, 'eliminar' => false, 'exportar' => false];
$editOnly = $render();
$assert(str_contains($editOnly, 'goPedNew()') && !str_contains($editOnly, 'goPedDelete(')
    && !str_contains($editOnly, 'action=ped_pdf') && !str_contains($editOnly, 'action=ped_export'),
    'Editar sólo habilita alta; borrado y exportación conservan guards independientes.');
$GLOBALS['testPermissions'] = ['editar' => false, 'eliminar' => true, 'exportar' => true];
$deleteExport = $render();
$assert(!str_contains($deleteExport, 'goPedNew()') && str_contains($deleteExport, 'goPedDelete(')
    && str_contains($deleteExport, 'action=ped_pdf') && str_contains($deleteExport, 'action=ped_export'),
    'Borrado y exportación pueden concederse independientemente de alta.');
$GLOBALS['testPermissions'] = [];

$source = (string) file_get_contents($module . '/views/pedidos.php');
foreach (["URL + '&action=ped_save'", "URL + '&action=ped_delete'", 'action=ped_pdf', 'action=ped_export'] as $contract) {
    $assert(str_contains($source, $contract), 'Se conservan endpoints de la vista: ' . $contract);
}
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === 'obras_pedidos'))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'El manifest conserva permisos de pedidos.');
foreach ([
    'ped_save' => ['obras_pedidos.editar', ['POST']],
    'ped_delete' => ['obras_pedidos.eliminar', ['POST']],
    'ped_estado' => ['obras_pedidos.editar', ['POST']],
    'ped_pdf' => ['obras_pedidos.exportar', ['GET', 'POST']],
    'ped_export' => ['obras_pedidos.exportar', ['GET', 'POST']],
] as $id => [$permission, $methods]) {
    $action = array_values(array_filter($manifest['actions'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === $id))[0] ?? [];
    $assert(($action['permission'] ?? null) === $permission && ($action['methods'] ?? null) === $methods,
        'Se preservan permisos/métodos de manifest para ' . $id . '.');
}

echo "pedidos_uix_render_contract_test: OK\n";
