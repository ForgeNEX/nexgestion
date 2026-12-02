<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__, ['natacion_pool_tetris.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$eventId = (int) ($_POST['event_id'] ?? 0);
$maxStudents = (int) ($_POST['max_students'] ?? 0);
$maxStudents = max(1, min(50, $maxStudents));

if ($eventId <= 0) {
    return ['ok' => false, 'error' => 'Bloque inválido.'];
}

try {
    $stmt = $pdo->prepare("SELECT id, context, description FROM core_calendar_events WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $eventId]);
    $evt = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$evt) return ['ok' => false, 'error' => 'Bloque no encontrado.'];
    $desc = (string) ($evt['description'] ?? '');
    if ((string) ($evt['context'] ?? '') !== 'module' || strpos($desc, '[[SWIM_MODULE:escuela_natacion]]') !== 0) {
        return ['ok' => false, 'error' => 'Evento no pertenece a Escuela Natación.'];
    }
    if (preg_match('/\[\[SWIM_CAPACITY:(\d+)\]\]/i', $desc) === 1) {
        $desc = preg_replace('/\[\[SWIM_CAPACITY:(\d+)\]\]/i', '[[SWIM_CAPACITY:' . $maxStudents . ']]', $desc) ?? $desc;
    } else {
        $desc .= "\n" . '[[SWIM_CAPACITY:' . $maxStudents . ']]';
    }
    $upd = $pdo->prepare("UPDATE core_calendar_events SET description = :description, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $upd->execute([':description' => $desc, ':id' => $eventId]);
    return ['ok' => true, 'message' => 'Capacidad actualizada.'];
} catch (Throwable $e) {
    error_log('escuela_natacion update_pool_block_meta error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la capacidad.'];
}
