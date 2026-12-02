<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_panel.ver'], ['GET']);
if (!$guard['ok']) {
    if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
    echo json_encode($guard, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok'     => true,
    'module' => 'proveedores',
    'ts'     => time(),
    'message'=> 'pong',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
