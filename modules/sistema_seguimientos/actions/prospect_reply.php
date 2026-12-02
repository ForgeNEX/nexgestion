<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}
$id   = (int)gpc_post('id', 0);
$note = trim((string)gpc_post('note', ''));
if (!$id) {
    echo json_encode(['ok' => false, 'error' => 'ID inválido.']);
    exit;
}
try {
    gpc_log_event($pdo, $id, 'replied', $note ?: 'Prospecto ha respondido', $note ? ['note' => $note] : null);
    $pdo->prepare("UPDATE mod_gpc_prospects SET last_contact_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
    echo json_encode(['ok' => true, 'message' => 'Respuesta registrada.']);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'Error al guardar.']);
}
exit;
