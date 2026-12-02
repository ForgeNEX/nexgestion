<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = coaching_action_bootstrap(['coaching_engagement.editar']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
$engagementId = (int) ($_POST['engagement_id'] ?? 0);
$goalId = (int) ($_POST['goal_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$metricLabel = trim((string) ($_POST['metric_label'] ?? ''));
$progress = coaching_normalize_progress($_POST['progress_percent'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'active'));
$dueDate = trim((string) ($_POST['due_date'] ?? ''));

if ($engagementId <= 0 || $title === '') {
    return ['ok' => false, 'error' => 'El acompañamiento y el objetivo son obligatorios.'];
}
if (!isset(coaching_catalogs()['goal_statuses'][$status])) {
    $status = 'active';
}
if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
    return ['ok' => false, 'error' => 'La fecha límite no es válida.'];
}

try {
    $engagementStmt = $pdo->prepare('SELECT id FROM coaching_engagements WHERE id = ? LIMIT 1');
    $engagementStmt->execute([$engagementId]);
    if (!$engagementStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'El acompañamiento no existe.'];
    }
    if ($goalId > 0) {
        $stmt = $pdo->prepare(
            'UPDATE coaching_goals SET title = ?, description = ?, metric_label = ?, progress_percent = ?, status = ?, due_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND engagement_id = ?'
        );
        $stmt->execute([
            mb_substr($title, 0, 190),
            $description !== '' ? mb_substr($description, 0, 4000) : null,
            $metricLabel !== '' ? mb_substr($metricLabel, 0, 190) : null,
            $progress,
            $status,
            $dueDate !== '' ? $dueDate : null,
            $goalId,
            $engagementId,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO coaching_goals (engagement_id, title, description, metric_label, progress_percent, status, due_date, created_by_user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
        );
        $stmt->execute([
            $engagementId,
            mb_substr($title, 0, 190),
            $description !== '' ? mb_substr($description, 0, 4000) : null,
            $metricLabel !== '' ? mb_substr($metricLabel, 0, 190) : null,
            $progress,
            $status,
            $dueDate !== '' ? $dueDate : null,
            coaching_current_user_id(),
        ]);
    }
    $averageStmt = $pdo->prepare('SELECT AVG(progress_percent) FROM coaching_goals WHERE engagement_id = ?');
    $averageStmt->execute([$engagementId]);
    $average = coaching_normalize_progress(round((float) $averageStmt->fetchColumn()));
    $updateEngagement = $pdo->prepare('UPDATE coaching_engagements SET progress_percent = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $updateEngagement->execute([$average, $engagementId]);
    return ['ok' => true, 'message' => $goalId > 0 ? 'Objetivo actualizado.' : 'Objetivo añadido.'];
} catch (Throwable $e) {
    error_log('coaching goal_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el objetivo.'];
}
