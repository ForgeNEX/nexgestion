<?php
if (!($GLOBALS['pdo'] ?? null) instanceof PDO && !isset($pdo)) {
    require_once dirname(__DIR__, 3) . '/db.php';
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
    $stmt = $pdo->query('SELECT COUNT(*) FROM mod_prueba_public_cta');
    $count = (int) ($stmt ? $stmt->fetchColumn() : 0);
} catch (Throwable $e) {
    $count = 0;
}

echo json_encode([
    'ok' => true,
    'module' => 'clientes_peludos',
    'cta_count' => $count,
    'ts' => time(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
