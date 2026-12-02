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
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$schema = (string) file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec("INSERT INTO clients (id,name) VALUES (1,'Cliente UIX')");
$pdo->exec("INSERT INTO go_proveedores (id,nombre,estado) VALUES (1,'Proveedor UIX','activo')");
$pdo->exec("INSERT INTO go_facturas (id,numero,direccion,client_id,proveedor_id,concepto,base,iva_pct,iva,total,estado,fecha,vencimiento,pagada_at,rectifica_id)
    VALUES (1,'FAC-O''Brien <script>','emitida',1,NULL,'Servicio de prueba',100,21,21,121,'emitida','2026-09-01','2026-10-01',NULL,NULL),
           (2,'FAC-PAGADA','emitida',1,NULL,'Factura pagada',50,21,10.5,60.5,'pagada','2026-09-02','2026-10-02','2026-09-03',NULL),
           (3,'FAC-RECTIFICADA','emitida',1,NULL,'Factura rectificada',20,21,4.2,24.2,'rectificada','2026-09-03',NULL,NULL,NULL),
           (4,'R-FAC-01','emitida',1,NULL,'Rectificativa',-20,21,-4.2,-24.2,'emitida','2026-09-04',NULL,NULL,3),
           (5,'FAC-RECIBIDA','recibida',NULL,1,'Compra de prueba',30,21,6.3,36.3,'emitida','2026-09-05','2026-10-05',NULL,NULL)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = ['view' => 'obras_facturas'] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/facturas.php';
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
$partial = $render(['partial' => 'table', 'dir' => 'emitida', 'est' => 'emitida']);
$recibidas = $render(['dir' => 'recibida']);
$assert(str_contains($html, 'FAC-O&#039;Brien &lt;script&gt;')
    && str_contains($html, 'hx-target="#go-fac-region"')
    && str_contains($html, 'hx-swap="outerHTML"'), 'Búsqueda, escaping y render parcial deben conservar el target HTMX.');
$assert(str_contains($html, 'view=obras_factura_form')
    && str_contains($html, 'fac_export')
    && str_contains($html, 'hx-push-url="true"'), 'Se conservan creación, exportación y navegación HTMX al formulario.');
$assert(str_contains($html, 'goFac.pagar') && str_contains($html, 'goFac.rectificar')
    && str_contains($html, 'goFac.del') && str_contains($html, 'tesorería'), 'Las acciones conservan el flujo financiero y sus confirmaciones.');
$assert(str_contains($recibidas, 'FAC-RECIBIDA') && str_contains($recibidas, 'Proveedor UIX'), 'La pestaña recibida debe conservar sus datos.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista debe emitir HTML válido.');
$xpath = new DOMXPath($dom);
$paidRow = $xpath->query('//tr[.//td[contains(.,"FAC-PAGADA")]]')->item(0);
$rectifiedRow = $xpath->query('//tr[.//td[contains(.,"FAC-RECTIFICADA")]]')->item(0);
$creditRow = $xpath->query('//tr[.//td[contains(.,"R-FAC-01")]]')->item(0);
$assert($xpath->query('//td[@data-ds-accent="special" and @data-ds-accent-role="text"]')->length === 1
    && $xpath->query('//td[@data-ds-accent="danger" and @data-ds-accent-role="text"]')->length === 1,
    'Rectificativas y totales negativos conservan su significado con acentos semánticos del tema.');
$numberArg = null;
foreach ($xpath->query('//button[@aria-label]') as $candidate) {
    if (str_contains($candidate->getAttribute('aria-label'), "FAC-O'Brien <script>")) {
        $numberArg = $candidate;
        break;
    }
}
$assert($paidRow instanceof DOMElement && $xpath->query('.//button[starts-with(@aria-label,"Marcar pagada")]|.//a[starts-with(@aria-label,"Editar factura")]', $paidRow)->length === 0,
    'Una factura pagada no debe mostrar pago ni edición.');
$assert($rectifiedRow instanceof DOMElement && $xpath->query('.//button[starts-with(@aria-label,"Rectificar factura")]', $rectifiedRow)->length === 0,
    'Una factura rectificada no debe poder rectificarse de nuevo.');
$assert($creditRow instanceof DOMElement && $xpath->query('.//button[starts-with(@aria-label,"Rectificar factura")]', $creditRow)->length === 0,
    'Una rectificativa no debe exponer acción de rectificar.');
$assert($numberArg instanceof DOMElement && str_contains($numberArg->getAttribute('onclick'), '\\u0027')
    && !str_contains($numberArg->getAttribute('onclick'), "O'Brien"), 'El número se debe serializar de forma segura en argumentos JavaScript.');
$assert(str_contains($html, 'window.goFac.escapeHtml') && str_contains($html, 'String(value).replace') && str_contains($html, '&#039;'),
    'El texto dinámico de confirmaciones debe escaparse antes de insertarlo como HTML.');

$GLOBALS['testPermissions'] = ['crear' => false, 'editar' => false, 'eliminar' => false, 'exportar' => false];
$readOnly = $render();
$assert(!str_contains($readOnly, 'Nueva factura') && !str_contains($readOnly, 'fac_export')
    && !str_contains($readOnly, 'aria-label="Marcar pagada') && !str_contains($readOnly, 'aria-label="Editar factura')
    && !str_contains($readOnly, 'aria-label="Rectificar factura') && !str_contains($readOnly, 'aria-label="Eliminar factura'),
    'La vista sólo lectura no debe exponer acciones financieras no autorizadas.');
$GLOBALS['testPermissions'] = ['editar' => true, 'eliminar' => false, 'exportar' => false];
$editOnly = $render();
$assert(str_contains($editOnly, 'Nueva factura') && str_contains($editOnly, 'aria-label="Marcar pagada')
    && !str_contains($editOnly, 'fac_export') && !str_contains($editOnly, 'aria-label="Eliminar factura'),
    'Los controles visibles deben reflejar permisos separados de editar, eliminar y exportar.');
$GLOBALS['testPermissions'] = [];

$source = (string) file_get_contents($module . '/views/facturas.php');
foreach (["URL + '&action=fac_estado'", "URL + '&action=fac_rectificar'", "URL + '&action=fac_delete'", 'action=fac_export', 'action=fac_pdf'] as $contract) {
    $assert(str_contains($source, $contract), 'Se conserva el contrato de acción: ' . $contract);
}
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === 'obras_facturas'))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva sus permisos declarados.');
foreach ([
    'fac_estado' => ['obras_facturas.editar', ['POST']],
    'fac_rectificar' => ['obras_facturas.editar', ['POST']],
    'fac_delete' => ['obras_facturas.eliminar', ['POST']],
    'fac_pdf' => ['obras_facturas.exportar', ['GET', 'POST']],
    'fac_export' => ['obras_facturas.exportar', ['GET', 'POST']],
] as $id => [$permission, $methods]) {
    $action = array_values(array_filter($manifest['actions'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === $id))[0] ?? [];
    $assert(($action['permission'] ?? null) === $permission && ($action['methods'] ?? null) === $methods,
        'Se preservan el permiso y los métodos de ' . $id . '.');
}

echo "facturas_uix_render_contract_test: OK\n";
