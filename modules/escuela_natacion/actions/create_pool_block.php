<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__, ['natacion_pool_tetris.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$teacherId = (int) ($_POST['teacher_id'] ?? 0);
$dayDate = trim((string) ($_POST['day_date'] ?? ''));
$startTime = trim((string) ($_POST['start_time'] ?? '16:00'));
$durationMin = (int) ($_POST['duration_min'] ?? 40);
$title = trim((string) ($_POST['title'] ?? 'Bloque natación'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$allowedRaw = $_POST['allowed_categories'] ?? [];
if (!is_array($allowedRaw)) {
    $allowedRaw = [$allowedRaw];
}
$allowedCategories = ['bebe', 'nino', 'adolescente', 'adulto'];
$allowedSelected = [];
foreach ($allowedRaw as $cat) {
    $key = strtolower(trim((string) $cat));
    if (in_array($key, $allowedCategories, true)) {
        $allowedSelected[] = $key;
    }
}
$allowedSelected = array_values(array_unique($allowedSelected));
if (empty($allowedSelected)) {
    $allowedSelected = ['nino'];
}
$maxStudents = (int) ($_POST['max_students'] ?? 0);
$maxStudents = max(1, min(50, $maxStudents));

if ($teacherId <= 0 || $dayDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dayDate)) {
    return ['ok' => false, 'error' => 'Datos inválidos para crear bloque de piscina.'];
}
if (!preg_match('/^\d{2}:\d{2}$/', $startTime)) {
    return ['ok' => false, 'error' => 'Hora de inicio inválida.'];
}
$durationMin = max(10, min(180, $durationMin));
$startTs = strtotime($dayDate . ' ' . $startTime . ':00');
if ($startTs === false) {
    return ['ok' => false, 'error' => 'Fecha/hora inválida.'];
}
$endTs = $startTs + ($durationMin * 60);

$description = '[[SWIM_MODULE:escuela_natacion]]'
    . "\n" . '[[SWIM_ALLOWED:' . implode(',', $allowedSelected) . ']]'
    . "\n" . '[[SWIM_CAPACITY:' . $maxStudents . ']]';
if ($notes !== '') {
    $description .= "\n" . mb_substr($notes, 0, 900);
}

try {
    $overlapStmt = $pdo->prepare("
        SELECT id, title, start_at, end_at
        FROM core_calendar_events
        WHERE owner_user_id = :owner_user_id
          AND start_at < :new_end
          AND end_at > :new_start
        LIMIT 1
    ");
    $overlapStmt->execute([
        ':owner_user_id' => $teacherId,
        ':new_start' => date('Y-m-d H:i:s', $startTs),
        ':new_end' => date('Y-m-d H:i:s', $endTs),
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

    $payload = [
        ':title' => mb_substr($title !== '' ? $title : 'Bloque natación', 0, 190),
        ':description' => $description,
        ':start_at' => date('Y-m-d H:i:s', $startTs),
        ':end_at' => date('Y-m-d H:i:s', $endTs),
        ':owner_user_id' => $teacherId,
        ':created_by_user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
    ];

    try {
        $stmt = $pdo->prepare("
            INSERT INTO core_calendar_events (
                event_type, title, description, location, start_at, end_at, all_day, color, status,
                client_id, prospect_id, owner_user_id, context, context_id, notify_policy, created_by_user_id, created_at, updated_at
            ) VALUES (
                'meeting', :title, :description, 'Piscina', :start_at, :end_at, 0, 'indigo', 'active',
                NULL, NULL, :owner_user_id, 'module', 0, 'staff_only', :created_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute($payload);
    } catch (Throwable $e) {
        $stmtLegacy = $pdo->prepare("
            INSERT INTO core_calendar_events (
                event_type, title, description, location, start_at, end_at, all_day, color, status,
                client_id, prospect_id, owner_user_id, context, context_id, created_at, updated_at
            ) VALUES (
                'meeting', :title, :description, 'Piscina', :start_at, :end_at, 0, 'indigo', 'active',
                NULL, NULL, :owner_user_id, 'module', 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        $stmtLegacy->execute([
            ':title' => $payload[':title'],
            ':description' => $payload[':description'],
            ':start_at' => $payload[':start_at'],
            ':end_at' => $payload[':end_at'],
            ':owner_user_id' => $payload[':owner_user_id'],
        ]);
    }
    return ['ok' => true, 'message' => 'Bloque de piscina creado.'];
} catch (Throwable $e) {
    error_log('escuela_natacion create_pool_block error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el bloque de piscina.'];
}
