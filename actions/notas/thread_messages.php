<?php
/**
 * actions/notas/thread_messages.php
 */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';

$noteId = (int) ($_GET['note_id'] ?? 0);
if ($noteId <= 0) {
    return ['ok' => false, 'error' => 'Nota inválida.', 'messages' => []];
}
if (!notas_entity_exists($pdo, 'core_notes', $noteId)) {
    return ['ok' => false, 'error' => 'La nota no existe.', 'messages' => []];
}
if (!notas_table_exists($pdo, 'core_note_thread_messages')) {
    return ['ok' => true, 'error' => null, 'messages' => []];
}

try {
    $stmt = $pdo->prepare("
        SELECT tm.id, tm.note_id, tm.user_id, tm.message, tm.created_at, u.name AS user_name, u.email AS user_email
        FROM core_note_thread_messages tm
        LEFT JOIN users u ON u.id = tm.user_id
        WHERE tm.note_id = :note_id
        ORDER BY tm.created_at ASC, tm.id ASC
        LIMIT 500
    ");
    $stmt->execute([':note_id' => $noteId]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return ['ok' => true, 'error' => null, 'messages' => $messages];
} catch (Throwable $e) {
    error_log('Error hilo notas mensajes: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cargar el hilo de la nota.', 'messages' => []];
}
