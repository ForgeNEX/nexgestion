<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_dashboard.ver'], ['GET']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => true,
    'module' => 'imprenta_ops',
    'ts' => gmdate('c'),
    'message' => 'pong'
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
