<?php
/** @var PDO $pdo */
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

$total   = 0;
$activos = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM col_colaboradores'); $total = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM col_colaboradores WHERE estado = "activo"'); $activos = (int)$st->fetchColumn();
} catch (Throwable $e) {}

echo json_encode([
    'ok'      => true,
    'module'  => 'colaboradores',
    'version' => '1.0.0',
    'total'   => $total,
    'activos' => $activos,
    'ts'      => time(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
