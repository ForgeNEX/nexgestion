<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = coaching_action_bootstrap(['coaching_engagement.editar']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
coaching_ensure_phase_three_schema($pdo);
$engagementId = (int) ($_POST['engagement_id'] ?? 0);
$sessionId = (int) ($_POST['session_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$startRaw = trim((string) ($_POST['start_at'] ?? ''));
$endRaw = trim((string) ($_POST['end_at'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$agenda = trim((string) ($_POST['agenda'] ?? ''));
$privateNotes = trim((string) ($_POST['private_notes'] ?? ''));
$sharedSummary = trim((string) ($_POST['shared_summary'] ?? ''));
$decisions = trim((string) ($_POST['decisions'] ?? ''));
$nextSteps = trim((string) ($_POST['next_steps'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'scheduled'));
$attendanceStatus = trim((string) ($_POST['attendance_status'] ?? 'pending'));
$rating = (int) ($_POST['session_rating'] ?? 0);

if ($engagementId <= 0 || $title === '' || $startRaw === '') {
    return ['ok' => false, 'error' => 'El acompañamiento, el título y el inicio son obligatorios.'];
}
$start = strtotime($startRaw);
$end = $endRaw !== '' ? strtotime($endRaw) : false;
if ($start === false || ($endRaw !== '' && $end === false)) {
    return ['ok' => false, 'error' => 'Las fechas de la sesión no son válidas.'];
}
if ($end !== false && $end < $start) {
    return ['ok' => false, 'error' => 'El final no puede ser anterior al inicio.'];
}
$allowedStatuses = array_keys(coaching_catalogs()['session_statuses']);
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'scheduled';
}
if (!in_array($attendanceStatus, ['pending', 'attended', 'no_show', 'excused'], true)) {
    $attendanceStatus = 'pending';
}
$rating = $rating > 0 ? max(1, min(5, $rating)) : null;

try {
    $stmt = $pdo->prepare('SELECT id, client_id FROM coaching_engagements WHERE id = ? LIMIT 1');
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$engagement) {
        return ['ok' => false, 'error' => 'El acompañamiento no existe.'];
    }
    $startValue = date('Y-m-d H:i:s', $start);
    $endValue = $end !== false ? date('Y-m-d H:i:s', $end) : null;
    $completedAt = $status === 'completed' ? date('Y-m-d H:i:s') : null;
    if ($sessionId > 0) {
        $existing = $pdo->prepare('SELECT id FROM coaching_sessions WHERE id = ? AND engagement_id = ? LIMIT 1');
        $existing->execute([$sessionId, $engagementId]);
        if (!$existing->fetchColumn()) {
            return ['ok' => false, 'error' => 'La sesión no pertenece al acompañamiento.'];
        }
        $update = $pdo->prepare('UPDATE coaching_sessions SET title = ?, start_at = ?, end_at = ?, status = ?, notes = ?, agenda = ?, private_notes = ?, shared_summary = ?, decisions = ?, next_steps = ?, session_rating = ?, attendance_status = ?, completed_at = ? WHERE id = ? AND engagement_id = ?');
        $update->execute([mb_substr($title, 0, 190), $startValue, $endValue, $status, $notes !== '' ? mb_substr($notes, 0, 4000) : null, $agenda !== '' ? mb_substr($agenda, 0, 4000) : null, $privateNotes !== '' ? mb_substr($privateNotes, 0, 12000) : null, $sharedSummary !== '' ? mb_substr($sharedSummary, 0, 8000) : null, $decisions !== '' ? mb_substr($decisions, 0, 4000) : null, $nextSteps !== '' ? mb_substr($nextSteps, 0, 4000) : null, $rating, $attendanceStatus, $completedAt, $sessionId, $engagementId]);
        return ['ok' => true, 'message' => 'Sesión actualizada.'];
    }
    $insert = $pdo->prepare(
        'INSERT INTO coaching_sessions (engagement_id, title, start_at, end_at, status, notes, agenda, private_notes, shared_summary, decisions, next_steps, session_rating, attendance_status, completed_at, created_by_user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
    );
    $insert->execute([
        $engagementId,
        mb_substr($title, 0, 190),
        $startValue,
        $endValue,
        $status,
        $notes !== '' ? mb_substr($notes, 0, 4000) : null,
        $agenda !== '' ? mb_substr($agenda, 0, 4000) : null,
        $privateNotes !== '' ? mb_substr($privateNotes, 0, 12000) : null,
        $sharedSummary !== '' ? mb_substr($sharedSummary, 0, 8000) : null,
        $decisions !== '' ? mb_substr($decisions, 0, 4000) : null,
        $nextSteps !== '' ? mb_substr($nextSteps, 0, 4000) : null,
        $rating,
        $attendanceStatus,
        $completedAt,
        coaching_current_user_id(),
    ]);
    return ['ok' => true, 'message' => $status === 'completed' ? 'Sesión registrada.' : 'Sesión programada.'];
} catch (Throwable $e) {
    error_log('coaching session_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo programar la sesión.'];
}
