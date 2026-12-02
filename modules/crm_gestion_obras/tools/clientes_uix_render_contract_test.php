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
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, phone TEXT, email TEXT, address TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$schema = (string) file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec("INSERT INTO clients (id,name,phone,email,address,created_at) VALUES
    (1,'O''Brien <cliente>','+34 600 111 222','obrien@example.test','Calle UIX 1',datetime('now')),
    (2,'Cliente Activo','+34 600 222 333','activo@example.test','Calle UIX 2',datetime('now'))");
$inactiveAt = date('Y-m-d H:i:s', time() - 200 * 86400);
$pdo->prepare("INSERT INTO go_interacciones (entity_type,entity_id,client_id,tipo,titulo,user_id,created_at)
    VALUES ('cliente',1,1,'llamada','Último contacto',1,?),
           ('cliente',2,2,'email','Contacto reciente',1,datetime('now'))")->execute([$inactiveAt]);
$pdo->exec("INSERT INTO go_obras (id,numero,nombre,client_id,estado) VALUES (1,'OB-UIX','Obra UIX',1,'ejecucion')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = ['view' => 'obras_clientes'] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/clientes.php';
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
$assert(go_puede_ver('obras_cliente_detalle', 'editar'), 'El permiso de reactivación debe estar activo en el fixture.');
$inactive = $render(['partial' => 'table', 'inact' => '1']);
$assert(substr_count($html, 'data-ds-component="kpi-card"') === 4, 'Los cuatro KPI deben usar CoreKpiCard.');
$assert(str_contains($html, 'data-core-pines-modal-root="1"')
    && str_contains($html, 'data-core-pines-modal-variant="settings"')
    && str_contains($html, 'role="dialog" aria-modal="true"')
    && str_contains($html, 'data-core-pines-modal-close="1"'), 'Alta/edición usa el contrato Modal CorePines.');
$assert(str_contains($html, 'window.CorePines.openModal(modal(), { initialFocus:')
    && str_contains($html, 'window.CorePines.closeModal(modal())'), 'Apertura y cierre se delegan en CorePines.');
$assert(str_contains($html, 'O&#039;Brien &lt;cliente&gt;') && str_contains($html, 'Cliente Activo')
    && str_contains($html, 'Con obras contratadas') && str_contains($html, 'Solo inactivos'), 'Datos y filtros de cliente se renderizan en la vista.');
$assert(str_contains($inactive, 'O&#039;Brien &lt;cliente&gt;') && !str_contains($inactive, 'Cliente Activo')
    && str_contains($inactive, 'hx-target="#go-cli-region"') && str_contains($inactive, 'hx-swap="outerHTML"'),
    'El filtro de inactivos y el refresco parcial HTMX conservan su comportamiento.');
$assert(str_contains($html, 'hx-target="#main-content"') && str_contains($html, 'hx-push-url="true"'),
    'La navegación a la ficha conserva target y URL push.');
$assert(str_contains($html, 'title="Campaña de reactivación"'), 'El cliente inactivo autorizado debe ofrecer reactivación.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista debe emitir HTML válido.');
$xpath = new DOMXPath($dom);
$delete = $xpath->query('//button[@title="Eliminar" and contains(@aria-label,"O\'Brien")]')->item(0);
$reactivate = $xpath->query('//button[contains(@onclick,"goCliReactivar")]')->item(0);
$assert($delete instanceof DOMElement && str_contains($delete->getAttribute('onclick'), 'u0027')
    && !str_contains($delete->getAttribute('onclick'), "O'Brien"), 'El nombre del cliente se serializa como literal JS seguro al borrar.');
$assert($reactivate instanceof DOMElement && str_contains($reactivate->getAttribute('onclick'), 'u0027')
    && !str_contains($reactivate->getAttribute('onclick'), "O'Brien"), 'El nombre del cliente se serializa como literal JS seguro al reactivar.');
$assert($xpath->query('//*[@data-core-pines-modal-root="1"]//*[@data-core-pines-modal-dialog="1" and @role="dialog" and @aria-modal="true"]')->length === 1,
    'El modal contiene un diálogo accesible CorePines.');

$GLOBALS['testPermissions'] = ['ver' => true, 'editar' => false, 'eliminar' => false, 'exportar' => false, 'obras_cliente_detalle.editar' => false];
$readOnly = $render();
$assert(!str_contains($readOnly, 'data-core-pines-modal-root="1"')
    && !str_contains($readOnly, 'action=cliente_export')
    && !str_contains($readOnly, 'title="Editar"') && !str_contains($readOnly, 'title="Eliminar"')
    && !str_contains($readOnly, 'title="Campaña de reactivación"'), 'Sólo lectura no expone acciones sin permiso.');
$GLOBALS['testPermissions'] = ['ver' => true, 'editar' => true, 'eliminar' => false, 'exportar' => false, 'obras_cliente_detalle.editar' => false];
$editor = $render();
$assert(str_contains($editor, 'title="Editar"') && !str_contains($editor, 'title="Eliminar"')
    && !str_contains($editor, 'action=cliente_export') && !str_contains($editor, 'title="Campaña de reactivación"'),
    'Edición, borrado, export y reactivación obedecen a sus permisos independientes.');
$GLOBALS['testPermissions'] = [];

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_clientes'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva los permisos declarados.');
foreach ([
    'cliente_save' => ['obras_clientes.editar', ['POST']],
    'cliente_delete' => ['obras_clientes.eliminar', ['POST']],
    'cliente_export' => ['obras_clientes.exportar', ['GET', 'POST']],
    'cliente_reactivar' => ['obras_cliente_detalle.editar', ['POST']],
] as $id => [$permission, $methods]) {
    $action = array_values(array_filter($manifest['actions'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === $id))[0] ?? [];
    $assert(($action['permission'] ?? null) === $permission && ($action['methods'] ?? null) === $methods,
        'Se preservan permiso y métodos declarados de ' . $id . '.');
}

echo "clientes_uix_render_contract_test: OK\n";
