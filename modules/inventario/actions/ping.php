<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = inventario_action_bootstrap(__FILE__, ['inventario_panel.ver'], ['GET']);
if (!$guard['ok']) {
    inventario_action_emit_json((int)($guard['http_status'] ?? 403), $guard);
}

header('Content-Type: application/json');
echo json_encode(['ok' => true, 'module' => 'inventario', 'ts' => time()]);
return;
