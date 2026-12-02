<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}
$id       = (int)gpc_post('id', 0);
$services = trim((string)gpc_post('services', ''));
if (!$id) {
    echo json_encode(['ok' => false, 'error' => 'ID inválido.']);
    exit;
}
if ($services === '') {
    echo json_encode(['ok' => false, 'error' => 'Escribe los servicios que quiere.']);
    exit;
}
try {
    gpc_log_event($pdo, $id, 'services_noted', $services, ['services' => $services]);
    echo json_encode(['ok' => true, 'message' => 'Servicios registrados.']);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'Error al guardar.']);
}
exit;
