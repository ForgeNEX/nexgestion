<?php

require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.crear'], ['POST']);
if (!$guard['ok']) return $guard;

header('Content-Type: application/json');
global $pdo;
$currentUserId = (int) ($GLOBALS['current_user_id'] ?? 0);

$planId = max(0, (int) ($_POST['plan_id'] ?? 0));
$mode = trim((string) ($_POST['mode'] ?? 'publish'));
if ($planId <= 0 || !in_array($mode, ['publish', 'draft'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'Acción de tarea no válida.']); exit;
}

try {
    $plan = $pdo->prepare('SELECT id, title, status FROM work_route_plans WHERE id = ? LIMIT 1');
    $plan->execute([$planId]);
    $task = $plan->fetch(PDO::FETCH_ASSOC);
    if (!$task) throw new RuntimeException('La tarea no existe.');

    if ($mode === 'publish') {
        $countFor = static function (string $sql) use ($pdo, $planId): int { $stmt = $pdo->prepare($sql); $stmt->execute([$planId]); return (int) $stmt->fetchColumn(); };
        $memberCount = $countFor('SELECT COUNT(*) FROM work_route_plan_members WHERE plan_id = ?');
        $pointCount = $countFor('SELECT COUNT(*) FROM work_route_plan_points WHERE plan_id = ?');
        $formCount = $countFor('SELECT COUNT(*) FROM work_route_form_assignments WHERE plan_id = ?');
        $errors = [];
        if (trim((string) $task['title']) === '') {
            $errors[] = 'nombre';
        }
        if ($memberCount === 0) {
            $errors[] = 'equipo';
        }
        if ($pointCount === 0) {
            $errors[] = 'al menos un destino';
        }
        if ($formCount === 0) {
            $errors[] = 'al menos un formulario';
        }
        if ($errors !== []) {
            throw new RuntimeException('Para publicar falta: ' . implode(', ', $errors) . '.');
        }
        $wasDraft = (string) ($task['status'] ?? 'draft') === 'draft';
        $pdo->prepare("UPDATE work_route_plans SET status = 'assigned', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$planId]);
        if ($wasDraft) {
            require_once __DIR__ . '/../lib/assignment_notifications.php';
            $members = $pdo->prepare('SELECT user_id FROM work_route_plan_members WHERE plan_id = ?');
            $members->execute([$planId]);
            work_reports_notify_route_members($pdo, $planId, $members->fetchAll(PDO::FETCH_COLUMN) ?: [], (string) $task['title'], $currentUserId);
        }
        echo json_encode(['status' => 'success', 'plan_status' => 'assigned', 'message' => 'Tarea publicada en la app.']); exit;
    }

    $pdo->prepare("UPDATE work_route_plans SET status = 'draft', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status IN ('draft', 'assigned')")->execute([$planId]);
    echo json_encode(['status' => 'success', 'plan_status' => 'draft', 'message' => 'Tarea devuelta a borrador.']);
} catch (Throwable $exception) {
    echo json_encode(['status' => 'error', 'message' => $exception->getMessage()]);
}
