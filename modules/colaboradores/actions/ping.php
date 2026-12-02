<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_panel.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'module' => 'colaboradores', 'version' => '1.0.0', 'ts' => time(), 'message' => 'pong'], JSON_UNESCAPED_UNICODE);
exit;
