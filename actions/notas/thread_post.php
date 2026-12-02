<?php
/**
 * actions/notas/thread_post.php
 */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';

$noteId = (int) ($_POST['note_id'] ?? 0);
$userId = isset($current_user_id) ? (int) $current_user_id : 0;
$message = trim((string) ($_POST['message'] ?? ''));

if ($noteId <= 0 || $userId <= 0) {
    return ['ok' => false, 'error' => 'Datos incompletos para publicar en el hilo.'];
}
if ($message === '') {
    return ['ok' => false, 'error' => 'El mensaje no puede estar vacío.'];
}
if (mb_strlen($message, 'UTF-8') > 1200) {
    $message = mb_substr($message, 0, 1200, 'UTF-8');
}
if (!notas_entity_exists($pdo, 'core_notes', $noteId)) {
    return ['ok' => false, 'error' => 'La nota no existe.'];
}

try {
    notas_ensure_thread_table($pdo);
    $stmt = $pdo->prepare("
        INSERT INTO core_note_thread_messages (note_id, user_id, message, created_at)
        VALUES (:note_id, :user_id, :message, CURRENT_TIMESTAMP)
    ");
    $stmt->execute([
        ':note_id' => $noteId,
        ':user_id' => $userId,
        ':message' => $message,
    ]);

    $noteStmt = $pdo->prepare('SELECT title FROM core_notes WHERE id = :id LIMIT 1');
    $noteStmt->execute([':id' => $noteId]);
    $noteTitle = trim((string) ($noteStmt->fetchColumn() ?: 'Nota'));
    $actorName = trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? ''));
    if ($actorName === '') {
        $actorName = 'Equipo';
    }
    $preview = preg_replace('/\s+/u', ' ', $message) ?: '';
    $preview = trim($preview);
    if ($preview === '') {
        $preview = 'Nuevo mensaje en la nota.';
    }
    notas_push_notificaciones(
        $pdo,
        notas_recopilar_usuarios_relacionados($pdo, $noteId),
        'note_thread',
        'Nuevo mensaje en nota',
        $actorName . ' comentó en "' . mb_substr($noteTitle, 0, 80, 'UTF-8') . '": ' . mb_substr($preview, 0, 120, 'UTF-8'),
        'router.php?view=notas&note_id=' . $noteId,
        $noteId,
        $userId
    );
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error hilo notas publicar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo publicar el mensaje.'];
}
