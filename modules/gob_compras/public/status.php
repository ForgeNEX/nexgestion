<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * NEX Obras · gob_compras — endpoint público de estado (alias gob/compras/status).
 * Autocontenido; solo GET, solo agregados no sensibles.
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $gobBootstrap) {
        if (is_file($gobBootstrap)) { require_once $gobBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'gob_compras', 'name' => 'NEX Obras · Compras y proveedores'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $own = ['gob_proveedores', 'gob_materiales', 'gob_categorias_material', 'gob_tarifas',
            'gob_tarifa_historial', 'gob_pedidos', 'gob_pedido_lineas'];
    $in  = "'" . implode("','", $own) . "'";
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tables = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($in)")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ($in)")->fetchColumn();
    $out['tables_installed'] = $tables . '/' . count($own);
    $out['db'] = [
        'proveedores' => (int)$pdo->query('SELECT COUNT(*) FROM gob_proveedores')->fetchColumn(),
        'pedidos'     => (int)$pdo->query('SELECT COUNT(*) FROM gob_pedidos')->fetchColumn(),
    ];
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'gob_compras', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
