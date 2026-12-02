<?php
http_response_code(404);
exit;

/** @var PDO $pdo */
header('Content-Type: application/json; charset=utf-8');

echo json_encode([
    'ok' => true,
    'source' => 'integration_points.register_actions',
    'module' => 'modulo_prueba',
    'capability' => 'modulo_prueba.capability.demo',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
