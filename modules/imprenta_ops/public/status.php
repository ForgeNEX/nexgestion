<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}

$basePath = realpath(__DIR__ . '/../../../');
if (!$basePath) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Path_Resolution_Error']);
    exit;
}

require_once $basePath . '/db.php';
header('Content-Type: application/json; charset=utf-8');

$stats = [
    'jobs' => 0,
    'work_orders' => 0,
    'machines' => 0,
    'materials' => 0,
];

try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stats['jobs'] = (int) $pdo->query('SELECT COUNT(*) FROM mod_print_jobs')->fetchColumn();
        $stats['work_orders'] = (int) $pdo->query('SELECT COUNT(*) FROM mod_print_work_orders')->fetchColumn();
        $stats['machines'] = (int) $pdo->query('SELECT COUNT(*) FROM mod_print_machines')->fetchColumn();
        $stats['materials'] = (int) $pdo->query('SELECT COUNT(*) FROM mod_print_materials')->fetchColumn();
    }
} catch (Throwable $e) {
}

echo json_encode([
    'ok' => true,
    'module' => 'imprenta_ops',
    'stats' => $stats,
    'ts' => gmdate('c'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
