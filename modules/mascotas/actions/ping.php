<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => true,
    'module' => 'clientes_peludos',
    'ts' => time(),
    'message' => 'pong'
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
