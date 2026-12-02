<?php
if (!(($GLOBALS['pdo'] ?? null) instanceof PDO) && !isset($pdo)) {
    // El core puede vivir dos o tres niveles por encima según despliegue
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $__dbPath) {
        if (is_file($__dbPath)) {
            require_once $__dbPath;
            break;
        }
    }
}
if (!isset($pdo) && ($GLOBALS['pdo'] ?? null) instanceof PDO) {
    $pdo = $GLOBALS['pdo'];
}
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Metodo HTTP no permitido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
header('Content-Type: application/json; charset=utf-8');

$count = 0;
try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $st = $pdo->query('SELECT COUNT(*) FROM prov_proveedores');
        $count = (int)($st ? $st->fetchColumn() : 0);
    }
} catch (Throwable $e) {}

echo json_encode([
    'ok'     => true,
    'module' => 'proveedores',
    'total_proveedores' => $count,
    'ts'     => time(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
