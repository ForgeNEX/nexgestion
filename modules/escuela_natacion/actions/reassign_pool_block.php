<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__, ['natacion_pool_tetris.editar', 'natacion_cribado.ejecutar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$eventId = (int) ($_POST['event_id'] ?? 0);
$targetTeacherId = (int) ($_POST['target_teacher_id'] ?? $_POST['new_teacher_id'] ?? 0);
$targetDay = trim((string) ($_POST['target_day'] ?? ''));
$targetTime = trim((string) ($_POST['target_time'] ?? ''));

if ($eventId <= 0 || $targetTeacherId <= 0) {
    return ['ok' => false, 'error' => 'Datos inválidos para reubicar bloque.'];
}

try {
    $stmt = $pdo->prepare("
        SELECT id, start_at, end_at, context, description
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

    $oldStartTs = strtotime((string) ($evt['start_at'] ?? ''));
    $oldEndTs = strtotime((string) ($evt['end_at'] ?? ''));
    if ($oldStartTs === false || $oldEndTs === false) {
        return ['ok' => false, 'error' => 'Bloque con horario inválido.'];
    }
    if ($targetDay === '') {
        $targetDay = date('Y-m-d', $oldStartTs);
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDay)) {
        return ['ok' => false, 'error' => 'Destino de fecha inválido.'];
    }
    $duration = max(600, $oldEndTs - $oldStartTs);
    $timePart = date('H:i:s', $oldStartTs);
    if ($targetTime !== '' && preg_match('/^\d{2}:\d{2}$/', $targetTime) === 1) {
        $timePart = $targetTime . ':00';
    }
    $newStartTs = strtotime($targetDay . ' ' . $timePart);
    if ($newStartTs === false) {
        return ['ok' => false, 'error' => 'Destino de fecha/hora inválido.'];
    }
    $newEndTs = $newStartTs + $duration;

    $metaStmt = $pdo->prepare("SELECT is_pool_enabled FROM mod_swim_teacher_meta WHERE user_id = :user_id LIMIT 1");
    $metaStmt->execute([':user_id' => $targetTeacherId]);
    $meta = $metaStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($meta && (int) ($meta['is_pool_enabled'] ?? 1) !== 1) {
        return ['ok' => false, 'error' => 'Profesor no disponible para pool.'];
    }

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
        ':owner_user_id' => $targetTeacherId,
        ':id' => $eventId,
        ':new_start' => date('Y-m-d H:i:s', $newStartTs),
        ':new_end' => date('Y-m-d H:i:s', $newEndTs),
    ]);
    $overlap = $overlapStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($overlap) {
        return [
            'ok' => false,
            'error' => 'Solape detectado: el profesor ya tiene un evento en ese horario.',
            'conflict_event_id' => (int) ($overlap['id'] ?? 0),
            'conflict_title' => (string) ($overlap['title'] ?? ''),
            'conflict_start_at' => (string) ($overlap['start_at'] ?? ''),
            'conflict_end_at' => (string) ($overlap['end_at'] ?? ''),
        ];
    }

    $upd = $pdo->prepare("
        UPDATE core_calendar_events
        SET owner_user_id = :owner_user_id,
            start_at = :start_at,
            end_at = :end_at,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $upd->execute([
        ':id' => $eventId,
        ':owner_user_id' => $targetTeacherId,
        ':start_at' => date('Y-m-d H:i:s', $newStartTs),
        ':end_at' => date('Y-m-d H:i:s', $newEndTs),
    ]);

    return ['ok' => true, 'message' => 'Bloque reubicado.'];
} catch (Throwable $e) {
    error_log('escuela_natacion reassign_pool_block error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reubicar el bloque.'];
}
