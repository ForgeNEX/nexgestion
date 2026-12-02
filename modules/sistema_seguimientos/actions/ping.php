<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok'      => true,
    'module'  => 'gestion_prospectos_clientes',
    'ts'      => date('c'),
    'message' => 'pong',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
