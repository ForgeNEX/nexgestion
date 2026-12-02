<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_dashboard.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$raw = trim((string)gpc_post('layout', ''));
if ($raw === '' || json_decode($raw, true) === null) {
    header('Content-Type: application/json'); http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'JSON inválido']); exit;
}
$userId = (int)($_SESSION['user_id'] ?? 0);
$key = 'gpc_dashboard_layout_' . ($userId ?: 'default');
gpc_set_setting($pdo, $key, $raw);
header('Content-Type: application/json');
echo json_encode(['ok' => true, 'message' => 'Layout guardado.']); exit;
