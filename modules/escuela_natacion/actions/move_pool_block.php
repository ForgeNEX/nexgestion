<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__, ['natacion_pool_tetris.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$eventId = (int) ($_POST['event_id'] ?? 0);
$deltaMin = (int) ($_POST['delta_min'] ?? 0);

if ($eventId <= 0 || $deltaMin === 0) {
    return ['ok' => false, 'error' => 'Movimiento inválido.'];
}

try {
    $stmt = $pdo->prepare("
        SELECT id, start_at, end_at, context, description, owner_user_id
        FROM core_calendar_events
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $eventId]);
    $evt = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$evt) {
        return ['ok' => false, 'error' => 'Bloque no encontrado.'];
    }
    $context = (string) ($evt['context'] ?? '');
    $desc = (string) ($evt['description'] ?? '');
    if ($context !== 'module' || strpos($desc, '[[SWIM_MODULE:escuela_natacion]]') !== 0) {
        return ['ok' => false, 'error' => 'Evento no pertenece a Escuela Natación.'];
    }

    $startTs = strtotime((string) ($evt['start_at'] ?? ''));
    $endTs = strtotime((string) ($evt['end_at'] ?? ''));
    if ($startTs === false || $endTs === false) {
        return ['ok' => false, 'error' => 'Bloque con horario inválido.'];
    }
    $duration = max(600, $endTs - $startTs);
    $newStart = $startTs + ($deltaMin * 60);
    $newEnd = $newStart + $duration;
    $ownerId = (int) ($evt['owner_user_id'] ?? 0);
    if ($ownerId > 0) {
        $overlapStmt = $pdo->prepare("
            SELECT id, title, start_at, end_at
            FROM core_calendar_events
            WHERE owner_user_id = :owner_user_id
              AND id <> :id
              AND start_at < :new_end
              AND end_at > :new_start
            LIMIT 1
        ");
        $overlapStmt->execute([
            ':owner_user_id' => $ownerId,
            ':id' => $eventId,
            ':new_start' => date('Y-m-d H:i:s', $newStart),
            ':new_end' => date('Y-m-d H:i:s', $newEnd),
        ]);
        $overlap = $overlapStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($overlap) {
            return [
                'ok' => false,
                'error' => 'Profesor ocupado en ese horario.',
                'conflict_event_id' => (int) ($overlap['id'] ?? 0),
                'conflict_title' => (string) ($overlap['title'] ?? ''),
                'conflict_start_at' => (string) ($overlap['start_at'] ?? ''),
                'conflict_end_at' => (string) ($overlap['end_at'] ?? ''),
            ];
        }
    }

    $upd = $pdo->prepare("
        UPDATE core_calendar_events
        SET start_at = :start_at,
            end_at = :end_at,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $upd->execute([
        ':id' => $eventId,
        ':start_at' => date('Y-m-d H:i:s', $newStart),
        ':end_at' => date('Y-m-d H:i:s', $newEnd),
    ]);

    return ['ok' => true, 'message' => 'Bloque reprogramado.'];
} catch (Throwable $e) {
    error_log('escuela_natacion move_pool_block error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo mover el bloque.'];
}
