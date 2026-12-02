<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
function go_require(string $permission): void {}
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
$today = date('Y-m-d');
$pdo->exec("INSERT INTO go_proveedores (id,nombre,razon_social,nif,email,condiciones_pago,puntualidad,calidad,estado)
    VALUES (1,'Proveedor O''Brien','Razón UIX','B12345678','proveedor@example.test','30 días',4,5,'activo'),
           (2,'Proveedor inactivo','','B87654321','',NULL,2,3,'inactivo')");
$pdo->exec("INSERT INTO go_materiales (id,codigo,nombre,categoria,unidad) VALUES (1,'MAT-UIX','Material UIX','estructura','kg')");
$pdo->exec("INSERT INTO go_tarifas (id,material_id,proveedor_id,precio,unidad,preferido,fecha_actualizacion) VALUES (1,1,1,20,'kg',1,'{$today}')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo): string {
    $_GET = ['view' => 'obras_proveedores'] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/proveedores.php';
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
$partial = $render(['partial' => 'table', 'est' => 'activo']);
$assert(substr_count($html, 'data-ds-component="kpi-card"') === 4, 'Los cuatro KPI deben usar CoreKpiCard.');
$assert(str_contains($html, 'href="router.php?view=obras_proveedores&amp;est=activo&amp;p=1&amp;partial=table"')
    && str_contains($html, 'hx-get="router.php?view=obras_proveedores&amp;est=activo&amp;p=1&amp;partial=table"')
    && str_contains($html, 'hx-target="#go-prov-region"') && str_contains($html, 'hx-swap="outerHTML"'), 'Los KPI enlazables conservan fallback, filtro y contrato parcial HTMX.');
$assert(str_contains($html, 'role="img" aria-label="Puntualidad 4 de 5"')
    && str_contains($html, 'role="img" aria-label="Calidad 5 de 5"')
    && substr_count($html, 'data-pines-rating-group="1"') === 4
    && substr_count($html, 'data-star-value=') === 20, 'Las valoraciones usan CorePines Rating con escala 0–5 y accesibilidad.');
$assert(substr_count($html, 'data-core-pines-modal-root="1"') === 1
    && str_contains($html, 'data-core-pines-modal-variant="settings"')
    && str_contains($html, 'role="dialog" aria-modal="true"')
    && str_contains($html, 'data-core-pines-modal-close="1"'), 'Alta/edición debe respetar la estructura del modal CorePines.');
$assert(str_contains($html, 'data-err="nombre"')
    && str_contains($html, 'name="condiciones_pago"') && str_contains($html, 'name="puntualidad"')
    && str_contains($html, 'name="calidad"') && str_contains($html, 'name="estado"'), 'El formulario conserva campos y validación del dominio.');
$assert(str_contains($html, 'goPost(URL + \'&action=prov_save\'')
    && str_contains($html, 'goPost(URL + \'&action=prov_estado\'')
    && str_contains($html, 'goPost(URL + \'&action=prov_delete\'')
    && str_contains($html, 'goPost(URL + \'&action=prov_bulk\'')
    && str_contains($html, 'prov_export'), 'Se conservan las acciones y la exportación existentes.');
$assert(str_contains($partial, 'Proveedor O&#039;Brien') && !str_contains($partial, 'data-core-pines-modal-root')
    && str_contains($partial, 'data-go-check-all') && str_contains($partial, 'Mostrando'), 'El partial conserva filtros/listado y no repite el overlay del shell.');
$assert(str_contains($partial, 'hx-target="#main-content"') && str_contains($partial, 'hx-push-url="true"'), 'El enlace de ficha mantiene navegación completa HTMX.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista debe emitir HTML válido y analizable.');
$xpath = new DOMXPath($dom);
$deleteButton = $xpath->query('//*[@aria-label="Eliminar Proveedor O\'Brien"]')->item(0);
$deleteHandler = $deleteButton instanceof DOMElement ? (string) $deleteButton->getAttribute('onclick') : '';
$assert(str_contains($deleteHandler, '"Proveedor O\\u0027Brien"') && !str_contains($deleteHandler, "'Proveedor O'Brien'"), 'El argumento del borrado debe publicarse como literal JSON seguro para onclick.');
$assert($xpath->query('//*[@data-core-pines-modal-root="1"]//*[@data-core-pines-modal-dialog="1" and @role="dialog" and @aria-modal="true"]')->length === 1
    && $xpath->query('//*[@data-core-pines-modal-root="1"]//*[@name="puntualidad"]//option')->length === 5
    && $xpath->query('//*[@data-core-pines-modal-root="1"]//*[@name="calidad"]//option')->length === 5, 'El diálogo y sus opciones siguen completos.');

$source = (string) file_get_contents($module . '/views/proveedores.php');
foreach ([
    "window.CorePines.openModal(modal(), { initialFocus: '[name=\"nombre\"]' })",
    'window.CorePines.closeModal(modal())',
    "URL + '&action=prov_save'",
    "URL + '&action=prov_delete'",
    "URL + '&action=prov_bulk'",
] as $contract) {
    $assert(str_contains($source, $contract), 'El lifecycle CorePines o una acción de dominio cambió: ' . $contract);
}
$assert(!preg_match('/\b(?:bg|text|border|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|blue|amber|red|emerald)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source), 'La vista no debe conservar paleta física en su piel.');

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_proveedores'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva su contrato de permisos declarado.');

echo "proveedores_uix_render_contract_test: OK\n";
