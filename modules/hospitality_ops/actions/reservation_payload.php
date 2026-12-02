<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_estancias.ver'], ['GET']);
if (!$guard['ok']) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'ok' => false,
        'item' => null,
        'error' => (string) ($guard['error'] ?? 'No se pudo cargar la reserva.'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? hos_fetch_reservation($pdo, $id) : null;

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => $row !== null,
    'item' => $row,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
