<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/proveedores';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "proveedores_productos_render_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

$render = static function () use ($root, $moduleRoot): array {
    require_once $root . '/helpers.php';
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));

    $providerName = "Proveedor </script><script>window.__provProductXss=1</script>";
    $productName = "Producto | X');window.__provProductXss=2;//";
    $insertProvider = $pdo->prepare('INSERT INTO prov_proveedores (nombre, fecha_alta) VALUES (?, ?)');
    $insertProvider->execute([$providerName, '2026-09-24']);
    $providerId = (int) $pdo->lastInsertId();
    $insertProduct = $pdo->prepare('INSERT INTO prov_productos (nombre, codigo, categoria) VALUES (?, ?, ?)');
    $insertProduct->execute([$productName, 'SKU-1', 'Fixture']);
    $productId = (int) $pdo->lastInsertId();
    $insertLink = $pdo->prepare('INSERT INTO prov_proveedor_producto (proveedor_id, producto_id, precio_compra, moneda) VALUES (?, ?, 12.50, ?)');
    $insertLink->execute([$providerId, $productId, "EUR');window.__provProductXss=3;//"]);
    $priceLinkId = (int) $pdo->lastInsertId();
    $insertHistory = $pdo->prepare('INSERT INTO prov_historial_precios (proveedor_producto_id, precio, precio_anterior, moneda, fecha_registro, usuario_nombre) VALUES (?, ?, ?, ?, ?, ?)');
    $insertHistory->execute([$priceLinkId, 10.00, 12.50, 'EUR', '2026-09-23 10:00:00', 'Second history row']);
    $insertHistory->execute([$priceLinkId, 12.50, 10.00, 'EUR', '2026-09-24 10:00:00', "</script><script>window.__provProductXss=4</script>"]);

    $GLOBALS['pdo'] = $pdo;
    $module_action_result = null;
    $_SESSION = ['user_id' => 7, 'group_id' => 1];
    $_GET = ['view' => 'proveedores_productos'];
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $warnings = [];
    set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
        if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
        $warnings[] = $message;
        return true;
    });
    ob_start();
    include $moduleRoot . '/views/productos.php';
    $html = (string) ob_get_clean();
    restore_error_handler();

    return ['html' => $html, 'warnings' => $warnings, 'product_id' => $productId, 'price_link_id' => $priceLinkId];
};

if (isset($argv[1]) && $argv[1] === '--render') {
    try {
        $result = $render();
        echo json_encode([
            'html' => base64_encode($result['html']),
            'warnings' => $result['warnings'],
            'product_id' => $result['product_id'],
            'price_link_id' => $result['price_link_id'],
        ], JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        echo json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR);
        exit(1);
    }
    exit(0);
}

$result = $render();
if ($result['warnings'] !== []) {
    fwrite(STDERR, implode("\n", $result['warnings']) . "\n");
    exit(1);
}
$document = new DOMDocument();
$oldLibxmlState = libxml_use_internal_errors(true);
$loaded = $document->loadHTML($result['html']);
libxml_clear_errors();
libxml_use_internal_errors($oldLibxmlState);
if (!$loaded) {
    fwrite(STDERR, "HTML render no parseable.\n");
    exit(1);
}
$xpath = new DOMXPath($document);
$expectedScripts = $xpath->query('//script[@data-fragment-script="proveedores-productos-1"]');
$updateForm = $xpath->query('//form[@id="prov-upd-precio-form"]');
$failures = [];
if ($expectedScripts === false || $expectedScripts->length !== 1) $failures[] = 'El fragment script del catálogo existe una sola vez.';
if ($updateForm === false || $updateForm->length !== 1) $failures[] = 'El formulario de precio existe una sola vez.';
if ($updateForm !== false && $updateForm->length === 1) {
    $form = $updateForm->item(0);
    if (!str_contains($form->getAttribute('hx-post'), 'action=update_precio')) $failures[] = 'La acción update_precio se conserva.';
    if ($form->getAttribute('hx-target') !== '#main-content') $failures[] = 'El target #main-content se conserva.';
    if ($xpath->query('.//*[@name="pp_id"]', $form)->length !== 1 || $xpath->query('.//*[@name="nuevo_precio"]', $form)->length !== 1) $failures[] = 'Los campos del payload se conservan.';
}
if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}
fwrite(STDOUT, "proveedores_productos_render_test: OK (HTML real SQLite y contrato update_precio)\n");
