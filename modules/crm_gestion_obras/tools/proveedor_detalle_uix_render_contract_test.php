<?php

declare(strict_types=1);

/** Render contract for provider detail tabs, KPIs, ratings and CorePines modal. */

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
require_once $root . '/helpers.php';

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
$due = date('Y-m-d', strtotime('+12 days'));
$today = date('Y-m-d');
$pdo->exec("INSERT INTO go_proveedores (id, nombre, razon_social, nif, telefono, email, condiciones_pago, puntualidad, calidad, estado)
    VALUES (1, 'Proveedor contrato', 'Razón contrato', 'B12345678', '600000000', 'proveedor@example.test', '30 días', 4, 5, 'activo')");
$pdo->exec("INSERT INTO go_materiales (id, codigo, nombre, categoria, unidad) VALUES
    (1, 'MAT-CEM', 'Cemento contrato', 'estructura', 'kg'),
    (2, 'MAT-PIN', 'Pintura contrato', 'pintura', 'l')");
$pdo->exec("INSERT INTO go_tarifas (id, material_id, proveedor_id, precio, unidad, preferido, fecha_actualizacion) VALUES
    (1, 1, 1, 20, 'kg', 1, '{$today}'),
    (2, 2, 1, 8, 'l', 0, '{$today}')");
$pdo->exec("INSERT INTO go_tarifa_historial (id, tarifa_id, precio_anterior, precio_nuevo, fecha) VALUES
    (1, 1, 15, 20, '{$today}'),
    (2, 2, 10, 8, '{$today}')");
$pdo->exec("INSERT INTO go_obras (id, numero, nombre, client_id) VALUES (1, 'OBR-TEST-01', 'Obra contrato', 1)");
$pdo->exec("INSERT INTO go_pedidos (id, numero, proveedor_id, obra_id, estado, importe, fecha) VALUES
    (1, 'OC-TEST-01', 1, 1, 'recibido', 500, '{$today}')");
$pdo->exec("INSERT INTO go_pedido_lineas (pedido_id, material_id, descripcion, cantidad, precio, importe) VALUES
    (1, 1, 'Cemento', 10, 20, 200), (1, 2, 'Pintura', 5, 8, 40)");
$pdo->exec("INSERT INTO go_facturas (id, numero, direccion, proveedor_id, obra_id, pedido_id, total, estado, fecha, vencimiento, pagada_at) VALUES
    (1, 'FAC-TEST-PROV-01', 'recibida', 1, 1, 1, 121, 'emitida', '{$today}', '{$due}', NULL),
    (2, 'FAC-TEST-PROV-02', 'recibida', 1, 1, 1, 80, 'pagada', '{$today}', '{$today}', '{$today}')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $assert, $pdo): string {
    $_GET = ['id' => 1] + $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/proveedor_detalle.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        $assert(false, (string)$exception);
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$tabs = ['tarifas', 'historial', 'pedidos', 'facturas'];
$renders = [];
foreach ($tabs as $tab) $renders[$tab] = $render(['tab' => $tab]);
$default = $render();
$assert(str_contains($default, 'Proveedor contrato') && str_contains($default, 'Razón contrato')
    && str_contains($default, 'B12345678') && str_contains($default, '30 días'), 'La identidad y condiciones del proveedor se conservan.');
$assert(substr_count($default, 'data-ds-component="kpi-card"') === 4
    && str_contains($default, 'Tarifas vigentes') && str_contains($default, 'Volumen comprado')
    && str_contains($default, 'Facturado (total)'), 'Las cuatro métricas se componen mediante CoreKpiCard.');
$assert(str_contains($default, 'role="img" aria-label="Puntualidad 4 de 5"')
    && str_contains($default, 'role="img" aria-label="Calidad 5 de 5"')
    && substr_count($default, 'data-pines-rating-group="1"') === 2
    && substr_count($default, 'data-star-value=') === 10
    && substr_count($default, 'aria-pressed="true"') === 9
    && substr_count($default, 'aria-pressed="false"') === 1, 'CorePines Rating conserva la escala 0–5 y el estado inicial accesible.');

$assert(str_contains($renders['tarifas'], 'Cemento contrato') && str_contains($renders['tarifas'], 'Pintura contrato')
    && str_contains($renders['tarifas'], 'data-ds-accent="danger" data-ds-accent-role="text"')
    && str_contains($renders['tarifas'], 'data-ds-accent="success" data-ds-accent-role="text"')
    && str_contains($renders['tarifas'], 'Preferido'), 'La pestaña tarifas conserva datos, dirección de variación y favorito semántico.');
$assert(str_contains($renders['historial'], '15,00') && str_contains($renders['historial'], '20,00')
    && str_contains($renders['historial'], '10,00') && str_contains($renders['historial'], '8,00'), 'La pestaña historial conserva ambos movimientos de precio.');
$assert(str_contains($renders['pedidos'], 'OC-TEST-01') && str_contains($renders['pedidos'], 'Obra contrato')
    && str_contains($renders['pedidos'], 'data-core-pines-tab-trigger="1"'), 'La pestaña pedidos conserva vínculo, obra y navegación CorePines.');
$assert(str_contains($renders['facturas'], 'FAC-TEST-PROV-01') && str_contains($renders['facturas'], 'FAC-TEST-PROV-02')
    && str_contains($renders['facturas'], 'Pagada'), 'La pestaña facturas mantiene facturas vencibles y pagadas.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $default . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La ficha completa se analiza como HTML.');
$xpath = new DOMXPath($dom);
$assert($xpath->query('//*[@data-core-pines-tabs="1"]')->length === 1
    && $xpath->query('//*[@data-core-pines-tabs="1"]//*[@role="tab" and @aria-selected="true"]')->length === 1
    && $xpath->query('//*[@data-core-pines-tabs="1"]//*[@role="tab" and @aria-selected="false"]')->length === 3,
    'Las cuatro pestañas tienen estado accesible único.');
$assert($xpath->query('//*[@data-core-pines-tabs="1"]//*[@role="tab" and @href and @hx-get and @hx-target="#main-content" and @hx-swap="innerHTML" and @hx-push-url="true"]')->length === 4,
    'Las cuatro pestañas conservan href de fallback y transporte HTMX/push URL.');
$assert($xpath->query('//*[@id="go-provdet-modal"][@data-core-pines-modal-root="1"]')->length === 1
    && $xpath->query('//*[@id="go-provdet-modal"]//*[@data-core-pines-modal-dialog="1" and @role="dialog" and @aria-modal="true"]')->length === 1
    && $xpath->query('//*[@id="go-provdet-modal"]//*[@data-core-pines-modal-close="1"]')->length === 2
    && $xpath->query('//*[@id="go-provdet-form"]//form')->length === 0, 'El modal y formulario siguen la estructura CorePines sin anidamiento.');
$assert($xpath->query('//*[@id="go-provdet-form"]//*[@name="id"]')->length === 1
    && $xpath->query('//*[@id="go-provdet-form"]//*[@name="nombre"]')->length === 1
    && $xpath->query('//*[@id="go-provdet-form"]//*[@name="puntualidad"]//option')->length === 5
    && $xpath->query('//*[@id="go-provdet-form"]//*[@name="calidad"]//option')->length === 5
    && $xpath->query('//*[@id="go-provdet-form"]//*[@name="estado"]//option')->length === 2, 'El payload de edición mantiene los mismos campos y opciones.');

$source = (string) file_get_contents($module . '/views/proveedor_detalle.php');
foreach ([
    "window.CorePines.openModal(modal(), { initialFocus: '[name=\"nombre\"]' })",
    'window.CorePines.closeModal(modal())',
    "goPost('router.php?view=obras_proveedores&action=prov_save', new FormData(form())",
    "htmx.ajax('GET', DET + '&id=' + form().elements['id'].value, { target: '#main-content', swap: 'innerHTML' })",
] as $contract) $assert(str_contains($source, $contract), 'La edición debe conservar lifecycle CorePines, ruta prov_save y recarga HTMX: ' . $contract);
$assert(!preg_match('/\b(?:bg|text|border|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|blue|amber|red|emerald)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source), 'La piel de la ficha no fija paletas físicas de Tailwind.');

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_proveedor_detalle'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'editar'], 'La ficha conserva permisos de lectura y edición.');
$provSave = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
    ($action['id'] ?? '') === 'prov_save' && ($action['view'] ?? '') === 'obras_proveedores'
));
$assert(count($provSave) === 1 && ($provSave[0]['permission'] ?? null) === 'obras_proveedores.editar'
    && ($provSave[0]['methods'] ?? null) === ['POST'], 'prov_save conserva su vista, permiso granular y método POST.');

fwrite(STDOUT, "UIX proveedor detalle: OK\n");
