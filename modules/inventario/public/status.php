<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store');

// El router ya carga db.php; si se ejecuta de forma aislada, búscalo hacia arriba
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
if (!($pdo instanceof PDO)) {
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $dbPath) {
        if (is_file($dbPath)) { require_once $dbPath; break; }
    }
    if (!($pdo instanceof PDO) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    }
}
if (!($pdo instanceof PDO)) {
    echo json_encode(['ok' => false, 'error' => 'DB not available']);
    exit;
}
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo HTTP no permitido']);
    exit;
}

$referencias  = 0;
$bajo_minimo  = 0;
$agotados     = 0;
$valor_estimado = 0.0;

try {
    $st = $pdo->query('SELECT COUNT(*) FROM inv_stock');                                    $referencias     = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0 AND tipo='bajo_minimo'"); $bajo_minimo = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0 AND tipo='agotado'");     $agotados    = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COALESCE(SUM(s.stock_actual * pp.precio_compra),0) FROM inv_stock s JOIN prov_proveedor_producto pp ON pp.producto_id=s.producto_id AND pp.proveedor_id=s.proveedor_habitual_id');
    $valor_estimado = round((float)$st->fetchColumn(), 2);
} catch (Throwable $e) {}

echo json_encode([
    'ok'              => true,
    'referencias'     => $referencias,
    'bajo_minimo'     => $bajo_minimo,
    'agotados'        => $agotados,
    'valor_estimado'  => $valor_estimado,
]);
