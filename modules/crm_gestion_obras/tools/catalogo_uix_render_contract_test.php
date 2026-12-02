<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
function go_require(string $permission): void {}
function go_puede_ver(string $viewId, string $permission = 'ver'): bool {
    return (bool) ($GLOBALS['testPermissions'][$viewId . '.' . $permission] ?? $GLOBALS['testPermissions'][$permission] ?? true);
}
require_once $root . '/helpers.php';
require_once $module . '/includes/helpers.php';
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
go_categorias_material_ensure_schema($pdo);
$pdo->exec("INSERT OR IGNORE INTO go_categorias_material (nombre,label,color) VALUES ('albanileria','Albañilería','orange'),('general','General','slate')");
$pdo->exec("INSERT INTO go_catalogo (id,codigo,descripcion,unidad,precio,categoria,updated_at)
    VALUES (1,'CAT-O''Brien <script>','Partida de prueba con markup','m2',24.8,'albanileria','2026-09-20 12:00:00')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = ['view' => 'obras_catalogo'] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/catalogo.php';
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
$assert(str_contains($html, 'CAT-O&#039;Brien &lt;script&gt;') && !str_contains($html, '<script>alert(1)</script>'),
    'Código y descripción deben renderizarse como datos HTML escapados.');
$assert(substr_count($html, 'data-core-pines-modal-root="1"') === 3
    && substr_count($html, 'data-core-pines-modal-dialog="1"') === 3
    && str_contains($html, 'aria-labelledby="go-cat-item-modal-title"')
    && str_contains($html, 'aria-labelledby="go-cat-import-modal-title"')
    && str_contains($html, 'aria-labelledby="go-cat-categories-modal-title"'), 'Los tres overlays deben usar diálogos CorePines accesibles.');
$assert(str_contains($html, "window.CorePines.openModal(root, initialFocus ? { initialFocus: initialFocus } : {})")
    && str_contains($html, 'window.CorePines.closeModal(root)')
    && str_contains($html, 'goCatItemUI()') && str_contains($html, 'goCatCategoriesUI()'),
    'Los modales deben delegar montaje/apertura/cierre en CorePines con estado Alpine propio de la raíz portalizada.');
$assert(str_contains($html, 'hx-target="#go-cat-region"') && str_contains($html, 'hx-swap="outerHTML"')
    && str_contains($html, 'action=cat_save') && str_contains($html, 'action=cat_import')
    && str_contains($html, 'action=cat_cat_save') && str_contains($partial, 'go-cat-region'),
    'Se conservan los destinos HTMX de catálogo, edición e importación.');
$assert(str_contains($html, 'Partidas en catálogo') && str_contains($html, 'Categorías en uso')
    && str_contains($html, 'Fuente de precios del motor (prioridad 2')
    && str_contains($html, 'idempotente por código'), 'La semántica del catálogo como fuente del motor y su importación se mantiene.');
$assert(str_contains($html, "window.goCat.escapeHtml") && str_contains($html, "'&#039;'")
    && str_contains((string) file_get_contents($module . '/views/catalogo.php'), 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP'),
    'Los valores de código/etiqueta se serializan seguros antes de entrar en JavaScript/confirmaciones.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista debe emitir HTML válido.');
$xpath = new DOMXPath($dom);
$edit = null;
$delete = null;
foreach ($xpath->query('//button[@aria-label]') as $button) {
    if (str_contains($button->getAttribute('aria-label'), "CAT-O'Brien <script>")) {
        if (str_starts_with($button->getAttribute('aria-label'), 'Editar partida')) $edit = $button;
        if (str_starts_with($button->getAttribute('aria-label'), 'Eliminar partida')) $delete = $button;
    }
}
$assert($edit instanceof DOMElement && str_contains($edit->getAttribute('onclick'), '\\u0027')
    && str_contains($edit->getAttribute('onclick'), '\\u003Cscript\\u003E')
    && !str_contains($edit->getAttribute('onclick'), "O'Brien"), 'La edición debe recibir JSON_HEX_* y no código interpolado inseguro.');
$assert($delete instanceof DOMElement && str_contains($delete->getAttribute('onclick'), '\\u0027')
    && !str_contains($delete->getAttribute('onclick'), "O'Brien"), 'El borrado debe recibir el código como literal JSON seguro.');
$assert($xpath->query('//*[@data-core-pines-modal-root="1"]//*[@data-core-pines-modal-dialog="1" and @role="dialog" and @aria-modal="true"]')->length === 3,
    'Cada modal debe asociar root CorePines y diálogo accesible.');

$GLOBALS['testPermissions'] = ['editar' => false, 'eliminar' => false, 'importar' => false, 'exportar' => false];
$readOnly = $render();
$assert(!str_contains($readOnly, 'Nueva partida') && !str_contains($readOnly, 'Importar CSV')
    && !str_contains($readOnly, 'cat_export') && !str_contains($readOnly, 'aria-label="Editar partida')
    && !str_contains($readOnly, 'aria-label="Eliminar partida') && !str_contains($readOnly, 'cat_cat_save'),
    'La vista sin permisos mutadores conserva lectura pero oculta las acciones sin guard.');
$GLOBALS['testPermissions'] = ['editar' => false, 'eliminar' => true, 'importar' => false, 'exportar' => false];
$deleteOnly = $render();
$assert(!str_contains($deleteOnly, 'Nueva partida') && !str_contains($deleteOnly, 'aria-label="Editar partida')
    && str_contains($deleteOnly, 'aria-label="Eliminar partida CAT-O&#039;Brien')
    && str_contains($deleteOnly, 'aria-label="Eliminar categoría Albañilería'), 'La UI de borrado debe respetar eliminar de forma independiente.');
$GLOBALS['testPermissions'] = ['editar' => true, 'eliminar' => false, 'importar' => true, 'exportar' => false];
$editImport = $render();
$assert(str_contains($editImport, 'Nueva partida') && str_contains($editImport, 'Importar CSV')
    && str_contains($editImport, 'cat_cat_save') && !str_contains($editImport, 'cat_export')
    && !str_contains($editImport, 'aria-label="Eliminar partida'), 'Editar e importar no deben mostrar controles de exportar/borrar.');
$GLOBALS['testPermissions'] = [];

$source = (string) file_get_contents($module . '/views/catalogo.php');
foreach ([
    "router.php?view=obras_catalogo&action=cat_save",
    "router.php?view=obras_catalogo&action=cat_import",
    "router.php?view=obras_catalogo&action=cat_cat_save",
    "router.php?view=obras_catalogo&action=cat_delete",
    "router.php?view=obras_catalogo&action=cat_cat_delete",
    "router.php?view=obras_catalogo&action=cat_export",
] as $contract) {
    $assert(str_contains($source, $contract), 'Se conserva el endpoint declarado: ' . $contract);
}
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === 'obras_catalogo'))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'importar'], 'El manifest conserva los permisos de catálogo.');
foreach ([
    'cat_save' => ['obras_catalogo.editar', ['POST']],
    'cat_delete' => ['obras_catalogo.eliminar', ['POST']],
    'cat_cat_save' => ['obras_catalogo.editar', ['POST']],
    'cat_cat_delete' => ['obras_catalogo.eliminar', ['POST']],
    'cat_import' => ['obras_catalogo.importar', ['POST']],
    'cat_export' => ['obras_catalogo.exportar', ['GET', 'POST']],
] as $id => [$permission, $methods]) {
    $action = array_values(array_filter($manifest['actions'] ?? [], static fn(array $candidate): bool => ($candidate['id'] ?? '') === $id))[0] ?? [];
    $assert(($action['permission'] ?? null) === $permission && ($action['methods'] ?? null) === $methods,
        'Se preservan permiso/método declarado para ' . $id . '.');
}

echo "catalogo_uix_render_contract_test: OK\n";
