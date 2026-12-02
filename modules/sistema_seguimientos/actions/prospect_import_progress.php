<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.importar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
$token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['token'] ?? ''));
if ($token === '' || strlen($token) < 8) {
    echo json_encode(['ok' => false, 'error' => 'token requerido']);
    exit;
}
$path = sys_get_temp_dir() . '/gpc_import_progress_' . $token . '.json';
if (!is_readable($path)) {
    echo json_encode(['ok' => true, 'status' => 'idle', 'rows_done' => 0]);
    exit;
}
$data = json_decode((string)file_get_contents($path), true) ?: [];
echo json_encode(['ok' => true] + $data);
exit;
