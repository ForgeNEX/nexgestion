<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = coaching_action_bootstrap(['coaching_engagement.editar']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
coaching_ensure_phase_three_schema($pdo);
require_once dirname(__DIR__, 3) . '/src/Application/Service/TaskService.php';

$engagementId = (int) ($_POST['engagement_id'] ?? 0);
$actionId = (int) ($_POST['action_id'] ?? 0);
$goalId = (int) ($_POST['goal_id'] ?? 0);
$sessionId = (int) ($_POST['session_id'] ?? 0);
$ownerUserId = (int) ($_POST['owner_user_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'pending'));
$priority = trim((string) ($_POST['priority'] ?? 'medium'));
$dueAt = trim((string) ($_POST['due_at'] ?? ''));
$createTask = in_array((string) ($_POST['create_task'] ?? ''), ['1', 'true', 'on'], true);
$allowedStatuses = array_keys(coaching_catalogs()['action_statuses']);
$allowedPriorities = ['low', 'medium', 'high'];

if ($engagementId <= 0 || $title === '') {
    return ['ok' => false, 'error' => 'El acompañamiento y el título de la acción son obligatorios.'];
}
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'pending';
}
if (!in_array($priority, $allowedPriorities, true)) {
    $priority = 'medium';
}
if ($dueAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(?:T| )\d{2}:\d{2}(?::\d{2})?$/', $dueAt)) {
    return ['ok' => false, 'error' => 'La fecha de la acción no es válida.'];
}

try {
    $engagementStmt = $pdo->prepare('SELECT id, client_id, prospect_id, title FROM coaching_engagements WHERE id = ? LIMIT 1');
    $engagementStmt->execute([$engagementId]);
    $engagement = $engagementStmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($engagement)) {
        return ['ok' => false, 'error' => 'El acompañamiento no existe.'];
    }
    if ($goalId > 0) {
        $goalStmt = $pdo->prepare('SELECT id FROM coaching_goals WHERE id = ? AND engagement_id = ? LIMIT 1');
        $goalStmt->execute([$goalId, $engagementId]);
        if (!$goalStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'El objetivo no pertenece al acompañamiento.'];
        }
    }
    if ($sessionId > 0) {
        $sessionStmt = $pdo->prepare('SELECT id FROM coaching_sessions WHERE id = ? AND engagement_id = ? LIMIT 1');
        $sessionStmt->execute([$sessionId, $engagementId]);
        if (!$sessionStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'La sesión no pertenece al acompañamiento.'];
        }
    }

    $dueValue = $dueAt !== '' ? str_replace('T', ' ', $dueAt) : null;
    $completedAt = $status === 'completed' ? date('Y-m-d H:i:s') : null;
    if ($actionId > 0) {
        $existingStmt = $pdo->prepare('SELECT id, task_id FROM coaching_actions WHERE id = ? AND engagement_id = ? LIMIT 1');
        $existingStmt->execute([$actionId, $engagementId]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($existing)) {
            return ['ok' => false, 'error' => 'La acción no existe.'];
        }
        $stmt = $pdo->prepare('UPDATE coaching_actions SET goal_id = ?, session_id = ?, title = ?, description = ?, status = ?, priority = ?, due_at = ?, owner_user_id = ?, completed_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND engagement_id = ?');
        $stmt->execute([$goalId > 0 ? $goalId : null, $sessionId > 0 ? $sessionId : null, mb_substr($title, 0, 190), $description !== '' ? mb_substr($description, 0, 4000) : null, $status, $priority, $dueValue, $ownerUserId > 0 ? $ownerUserId : null, $completedAt, $actionId, $engagementId]);
        $resolvedActionId = $actionId;
        $taskId = (int) ($existing['task_id'] ?? 0);
    } else {
        $stmt = $pdo->prepare('INSERT INTO coaching_actions (engagement_id, goal_id, session_id, title, description, status, priority, due_at, owner_user_id, completed_at, created_by_user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        $stmt->execute([$engagementId, $goalId > 0 ? $goalId : null, $sessionId > 0 ? $sessionId : null, mb_substr($title, 0, 190), $description !== '' ? mb_substr($description, 0, 4000) : null, $status, $priority, $dueValue, $ownerUserId > 0 ? $ownerUserId : null, $completedAt, coaching_current_user_id()]);
        $resolvedActionId = (int) $pdo->lastInsertId();
        $taskId = 0;
    }

    $taskMessage = '';
    if ($taskId > 0) {
        $taskService = new \App\Application\Service\TaskService($pdo);
        $taskStatus = match ($status) {
            'completed' => 'realizada',
            'in_progress' => 'en_progreso',
            default => 'por_hacer',
        };
        $taskService->updateStatus($taskId, $taskStatus, coaching_current_user_id());
        $taskService->updateDueDate($taskId, $dueValue, coaching_current_user_id());
    } elseif ($createTask) {
        $taskService = new \App\Application\Service\TaskService($pdo);
        $taskResult = $taskService->create([
            'title' => 'Coaching · ' . mb_substr($title, 0, 170),
            'description' => $description !== '' ? $description : 'Compromiso del acompañamiento: ' . (string) $engagement['title'],
            'status' => $status === 'completed' ? 'realizada' : ($status === 'in_progress' ? 'en_progreso' : 'por_hacer'),
            'priority' => $priority === 'high' ? 'alta' : ($priority === 'low' ? 'baja' : 'media'),
            'due_at' => $dueValue,
            'client_id' => (int) ($engagement['client_id'] ?? 0),
            'prospect_id' => (int) ($engagement['prospect_id'] ?? 0),
            'assignee_ids' => $ownerUserId > 0 ? [$ownerUserId] : [],
            'source_type' => 'coaching_action',
            'source_id' => $resolvedActionId,
        ], coaching_current_user_id());
        if (!($taskResult['ok'] ?? false)) {
            return ['ok' => false, 'error' => 'La acción se guardó, pero no se pudo crear la tarea del CRM: ' . (string) ($taskResult['error'] ?? 'error desconocido')];
        }
        $taskId = (int) ($taskResult['data']['task_id'] ?? 0);
        $pdo->prepare('UPDATE coaching_actions SET task_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$taskId > 0 ? $taskId : null, $resolvedActionId]);
        $taskMessage = ' y tarea creada en el CRM';
    }

    return ['ok' => true, 'message' => ($actionId > 0 ? 'Acción actualizada' : 'Acción añadida') . $taskMessage . '.'];
} catch (Throwable $e) {
    error_log('coaching action_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la acción.'];
}
