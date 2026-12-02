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
$pdo->exec("INSERT OR IGNORE INTO go_categorias (nombre,label) VALUES ('oficial_1a','Oficial de primera'),('peon','Peón')");
$pdo->exec("INSERT INTO go_trabajadores (id,nombre,categoria,coste_hora,telefono,email,estado,fecha_alta,es_jefe_obra)
    VALUES (1,'O''Brien <script>alert(1)</script>','oficial_1a',24.5,'+34 600 123 456','obrien@example.test','activo','2026-01-10',1),
           (2,'Trabajadora Baja','peon',18,'+34 600 222 333','baja@example.test','baja','2025-08-01',0)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = ['view' => 'obras_trabajadores'] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/trabajadores.php';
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
$partial = $render(['partial' => 'table', 'q' => 'O’Brien']);
$assert(str_contains($html, 'O&#039;Brien &lt;script&gt;') && !str_contains($html, '<script>alert(1)</script>'),
    'El nombre se debe representar como texto escapado, nunca como markup activo.');
$assert(str_contains($html, 'data-core-pines-modal-root="1"')
    && str_contains($html, 'data-core-pines-modal-variant="settings"')
    && str_contains($html, 'role="dialog" aria-modal="true"')
    && str_contains($html, 'data-core-pines-modal-close="1"'), 'Alta/edición debe usar el contrato de modal CorePines accesible.');
$assert(str_contains($html, 'window.CorePines.openModal(modal(), { initialFocus:')
    && str_contains($html, 'window.CorePines.closeModal(modal())'), 'La apertura y cierre deben delegarse a CorePines.');
$assert(str_contains($partial, 'hx-target="#go-trab-region"') && str_contains($partial, 'hx-swap="outerHTML"')
    && str_contains($html, 'hx-push-url="true"'), 'Búsqueda parcial y ficha deben conservar el transporte HTMX.');
$assert(str_contains($html, 'Plantilla activa') && str_contains($html, 'Coste/hora medio')
    && str_contains($html, 'Jefe de obra') && str_contains($html, 'Trabajadora Baja'), 'KPIs y datos de dominio deben mantenerse.');
$assert(str_contains($html, 'trab_export') && str_contains($html, 'goTrabBulk')
    && str_contains($html, 'goTrabSubmit') && str_contains($html, 'goTrabDelete'), 'Se conservan export, bulk, guardado y borrado.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista debe emitir HTML válido.');
$xpath = new DOMXPath($dom);
$edit = null;
$delete = null;
foreach ($xpath->query('//button[@title="Editar"]') as $button) {
    if (str_contains($button->getAttribute('aria-label'), "O'Brien <script>")) $edit = $button;
}
foreach ($xpath->query('//button[@title="Eliminar"]') as $button) {
    if (str_contains($button->getAttribute('aria-label'), "O'Brien <script>")) $delete = $button;
}
$assert($edit instanceof DOMElement && str_contains($edit->getAttribute('onclick'), '\\u0027')
    && str_contains($edit->getAttribute('onclick'), '\\u003Cscript\\u003E')
    && !str_contains($edit->getAttribute('onclick'), 'user_id') && !str_contains($edit->getAttribute('onclick'), 'created_at')
    && !str_contains($edit->getAttribute('onclick'), "O'Brien"), 'El objeto de edición debe serializarse con JSON_HEX_* en el handler inline.');
$assert($delete instanceof DOMElement && str_contains($delete->getAttribute('onclick'), '\\u0027')
    && !str_contains($delete->getAttribute('onclick'), "O'Brien"), 'El nombre de borrado debe serializarse como literal JSON seguro.');
$assert($xpath->query('//*[@data-core-pines-modal-root="1"]//*[@data-core-pines-modal-dialog="1" and @role="dialog" and @aria-modal="true"]')->length === 1,
    'CorePines debe poder identificar el diálogo accesible.');

$GLOBALS['testPermissions'] = ['editar' => false, 'eliminar' => false, 'exportar' => false, 'bulk' => false];
$readOnly = $render();
$assert(!str_contains($readOnly, 'data-core-pines-modal-root="1"') && !str_contains($readOnly, 'goTrabNew()')
    && !str_contains($readOnly, 'goTrabEdit(') && !str_contains($readOnly, 'goTrabDelete(')
    && !str_contains($readOnly, 'trab_export') && !str_contains($readOnly, 'goTrabBulk()')
    && !str_contains($readOnly, 'class="go-row-check'),
    'El acceso de sólo lectura no debe exponer mutaciones, bulk ni selección.');
$readOnlyDom = new DOMDocument();
libxml_use_internal_errors(true);
$readOnlyParsed = $readOnlyDom->loadHTML('<!doctype html><html><body>' . $readOnly . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($readOnlyParsed && (new DOMXPath($readOnlyDom))->query('//input[@data-go-check-all]')->length === 0,
    'La plantilla de sólo lectura no muestra el selector múltiple.');
$GLOBALS['testPermissions'] = ['editar' => true, 'eliminar' => false, 'exportar' => false, 'bulk' => false];
$editOnly = $render();
$assert(str_contains($editOnly, 'goTrabNew()') && str_contains($editOnly, 'goTrabEdit(')
    && !str_contains($editOnly, 'goTrabDelete(') && !str_contains($editOnly, 'trab_export')
    && !str_contains($editOnly, 'goTrabBulk()'), 'La UI debe ocultar las acciones no cubiertas por permiso editar.');
$GLOBALS['testPermissions'] = [];

$source = (string) file_get_contents($module . '/views/trabajadores.php');
foreach (["URL + '&action=trab_save'", "URL + '&action=trab_delete'", "URL + '&action=trab_bulk'", 'action=trab_export'] as $contract) {
    $assert(str_contains($source, $contract), 'Se conserva la ruta de action: ' . $contract);
}
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === 'obras_trabajadores'))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva sus permisos declarados.');
foreach ([
    'trab_save' => ['obras_trabajadores.editar', ['POST']],
    'trab_delete' => ['obras_trabajadores.eliminar', ['POST']],
    'trab_bulk' => ['obras_trabajadores.bulk', ['POST']],
    'trab_export' => ['obras_trabajadores.exportar', ['GET', 'POST']],
] as $id => [$permission, $methods]) {
    $action = array_values(array_filter($manifest['actions'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === $id))[0] ?? [];
    $assert(($action['permission'] ?? null) === $permission && ($action['methods'] ?? null) === $methods,
        'Se preservan permiso y métodos declarados para ' . $id . '.');
}

echo "trabajadores_uix_render_contract_test: OK\n";
