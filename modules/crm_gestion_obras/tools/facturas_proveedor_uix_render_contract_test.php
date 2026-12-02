<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
function go_require(string $permission): void {}
function go_puede_ver(string $viewId, string $permission = 'ver'): bool {
    return (bool) ($GLOBALS['testPermissions'][$permission] ?? true);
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
$pdo->exec("INSERT INTO go_proveedores (id,nombre,estado) VALUES (1,'Proveedor UIX','activo')");
$pdo->exec("INSERT INTO go_obras (id,numero,nombre,client_id,estado) VALUES (1,'OB-UIX','Obra UIX',1,'ejecucion')");
$pdo->exec("INSERT INTO go_pedidos (id,numero,proveedor_id,obra_id,fecha) VALUES (1,'OC-UIX',1,1,'2026-08-20')");
$pdo->exec("INSERT INTO go_facturas (id,numero,direccion,proveedor_id,obra_id,pedido_id,concepto,base,iva_pct,iva,total,condicion_pago,estado,fecha,vencimiento,pagada_at)
    VALUES (1,'FAC-2026-O''Brien','recibida',1,1,1,'Compra de prueba',100,21,21,121,'30_dias','emitida','2026-09-01','2026-10-01',NULL),
           (2,'FAC-2026-PAGADA','recibida',1,1,NULL,'Factura pagada',50,21,10.5,60.5,'30_dias','pagada','2026-09-02','2026-10-02','2026-09-03')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = ['view' => 'obras_facturas_proveedor'] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/facturas_proveedor.php';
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
$partial = $render(['partial' => 'table', 'est' => 'emitida']);
$assert(substr_count($html, 'data-ds-component="kpi-card"') === 4, 'Los cuatro KPI deben usar CoreKpiCard.');
$assert(str_contains($html, 'data-core-pines-modal-root="1"')
    && str_contains($html, 'data-core-pines-modal-variant="settings"')
    && str_contains($html, 'role="dialog" aria-modal="true"')
    && str_contains($html, 'data-core-pines-modal-close="1"'), 'Alta/edición debe usar el contrato de modal CorePines.');
$assert(str_contains($html, 'window.CorePines.openModal(modal(), { initialFocus:')
    && str_contains($html, 'window.CorePines.closeModal(modal())'), 'La apertura/cierre debe delegarse a CorePines.');
$assert(str_contains($html, 'FAC-2026-O&#039;Brien') && str_contains($html, 'Compra de prueba')
    && str_contains($partial, 'hx-target="#go-facp-region"')
    && str_contains($partial, 'hx-swap="outerHTML"'), 'Búsqueda y render parcial conservan datos y target HTMX.');
$assert(str_contains($html, 'tesorería') && str_contains($html, 'no imputó ya')
    && str_contains($html, 'goFacpPagar') && str_contains($html, 'goFacpDelete'), 'La confirmación preserva el efecto financiero y las acciones disponibles.');
$assert(str_contains($partial, 'router.php?view=obras_pedido_detalle')
    && str_contains($partial, 'hx-target="#main-content"')
    && str_contains($partial, 'hx-push-url="true"'), 'La relación de pedido conserva navegación HTMX completa.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista debe emitir HTML válido.');
$xpath = new DOMXPath($dom);
$edit = $xpath->query('//button[@title="Editar"]')->item(0);
$delete = $xpath->query('//button[@title="Eliminar"]')->item(0);
$pay = $xpath->query('//button[@title="Marcar pagada"]')->item(0);
$assert($edit instanceof DOMElement && str_contains($edit->getAttribute('onclick'), '\\u0027')
    && !str_contains($edit->getAttribute('onclick'), "O'Brien"), 'El número de factura debe serializarse como argumento JavaScript seguro.');
$assert($delete instanceof DOMElement && str_contains($delete->getAttribute('onclick'), '\\u0027')
    && !str_contains($delete->getAttribute('onclick'), "O'Brien"), 'El número de factura debe escaparse en la acción de borrado.');
$assert($pay instanceof DOMElement && $xpath->query('//tr[.//span[contains(.,"FAC-2026-PAGADA")]]//button')->length === 0,
    'Sólo facturas no pagadas exponen acciones de pago/edición/borrado.');
$assert(str_contains($html, 'role="img" aria-label="Factura pagada: tesorería y coste registrados"'),
    'El indicador de factura pagada conserva un nombre accesible.');
$assert($xpath->query('//*[@data-core-pines-modal-root="1"]//*[@data-core-pines-modal-dialog="1" and @role="dialog" and @aria-modal="true"]')->length === 1,
    'El modal tiene un diálogo accesible identificable por CorePines.');
$GLOBALS['testPermissions'] = ['ver' => true, 'crear' => false, 'editar' => false, 'eliminar' => false, 'exportar' => false];
$readOnly = $render();
$assert(!str_contains($readOnly, 'data-core-pines-modal-root="1"')
    && !str_contains($readOnly, 'Registrar factura</button>')
    && !str_contains($readOnly, 'action=facp_export')
    && !str_contains($readOnly, 'title="Marcar pagada"')
    && !str_contains($readOnly, 'title="Editar"')
    && !str_contains($readOnly, 'title="Eliminar"'), 'El acceso sólo de lectura no debe exponer overlays ni acciones no autorizadas.');
$GLOBALS['testPermissions'] = [];

$source = (string) file_get_contents($module . '/views/facturas_proveedor.php');
foreach ([
    "URL + '&action=facp_save'",
    "URL + '&action=facp_estado'",
    "URL + '&action=facp_delete'",
    "router.php?view=obras_facturas_proveedor&action=facp_export",
] as $contract) {
    $assert(str_contains($source, $contract), 'Se conserva la acción pública declarada: ' . $contract);
}
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_facturas_proveedor'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva su contrato granular de permisos.');
foreach ([
    'facp_save' => ['obras_facturas_proveedor.editar', ['POST']],
    'facp_estado' => ['obras_facturas_proveedor.editar', ['POST']],
    'facp_delete' => ['obras_facturas_proveedor.eliminar', ['POST']],
    'facp_export' => ['obras_facturas_proveedor.exportar', ['GET', 'POST']],
] as $id => [$permission, $methods]) {
    $action = array_values(array_filter($manifest['actions'] ?? [], static fn(array $candidate): bool =>
        ($candidate['id'] ?? '') === $id
    ))[0] ?? [];
    $assert(($action['permission'] ?? null) === $permission && ($action['methods'] ?? null) === $methods,
        'Se preservan permiso y métodos declarados de ' . $id . '.');
}

echo "facturas_proveedor_uix_render_contract_test: OK\n";
