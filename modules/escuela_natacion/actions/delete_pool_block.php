<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__, ['natacion_pool_tetris.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$eventId = (int) ($_POST['event_id'] ?? 0);
if ($eventId <= 0) {
    return ['ok' => false, 'error' => 'Bloque inválido.'];
}
try {
    $stmt = $pdo->prepare("SELECT id, context, description FROM core_calendar_events WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $eventId]);
    $evt = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$evt) {
        return ['ok' => false, 'error' => 'Bloque no encontrado.'];
    }
    if ((string) ($evt['context'] ?? '') !== 'module' || strpos((string) ($evt['description'] ?? ''), '[[SWIM_MODULE:escuela_natacion]]') !== 0) {
        return ['ok' => false, 'error' => 'Evento no pertenece a Escuela Natación.'];
    }
    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM mod_swim_block_students WHERE calendar_event_id = :event_id")->execute([':event_id' => $eventId]);
    $pdo->prepare("DELETE FROM core_calendar_event_participants WHERE event_id = :event_id")->execute([':event_id' => $eventId]);
    $pdo->prepare("DELETE FROM core_calendar_events WHERE id = :id")->execute([':id' => $eventId]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Bloque eliminado.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion delete_pool_block error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el bloque.'];
}
