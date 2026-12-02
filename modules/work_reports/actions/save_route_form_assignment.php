<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.crear'], ['POST']);
if (!$guard['ok']) return $guard;

require_once __DIR__ . '/../../../auth.php';
header('Content-Type: application/json');
global $pdo;
$user = auth_get_current_user($pdo);
$planId = max(0, (int) ($_POST['plan_id'] ?? 0));
$pointId = max(0, (int) ($_POST['point_id'] ?? 0));
$templateId = max(0, (int) ($_POST['template_id'] ?? 0));
$scope = $pointId > 0 ? 'point' : 'task';
$required = !empty($_POST['required']) ? 1 : 0;
if ($planId <= 0 || $templateId <= 0 || !$user) {
    echo json_encode(['status' => 'error', 'message' => 'Completa tarea y formulario.']); exit;
}

try {
    $pdo->beginTransaction();
    $plan = $pdo->prepare('SELECT id FROM work_route_plans WHERE id = ? LIMIT 1 FOR UPDATE'); $plan->execute([$planId]);
    if (!$plan->fetchColumn()) throw new RuntimeException('La tarea no existe.');
    if ($pointId > 0) {
        $point = $pdo->prepare('SELECT id FROM work_route_plan_points WHERE id = ? AND plan_id = ? LIMIT 1');
        $point->execute([$pointId, $planId]);
        if (!$point->fetchColumn()) throw new RuntimeException('El punto no pertenece a la tarea.');
    }
    $template = $pdo->prepare('SELECT id, name, structure_json FROM work_report_templates WHERE id = ? AND is_active = 1 LIMIT 1');
    $template->execute([$templateId]); $row = $template->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) throw new RuntimeException('El formulario no está disponible.');
    $duplicate = $pdo->prepare('SELECT id FROM work_route_form_assignments WHERE plan_id = ? AND template_id = ? AND ((point_id IS NULL AND ? = 0) OR point_id = ?) ORDER BY id ASC LIMIT 1');
    $duplicate->execute([$planId, $templateId, $pointId, $pointId]);
    $existingId = (int) $duplicate->fetchColumn();
    if ($existingId > 0) {
        $existing = $pdo->prepare('SELECT id, point_id, template_id, scope, required, template_name_snapshot FROM work_route_form_assignments WHERE id = ? LIMIT 1');
        $existing->execute([$existingId]);
        $pdo->commit();
        echo json_encode(['status' => 'success', 'assignment_id' => $existingId, 'assignment' => $existing->fetch(PDO::FETCH_ASSOC), 'existing' => true]);
        exit;
    }
    $stmt = $pdo->prepare('INSERT INTO work_route_form_assignments (plan_id, point_id, template_id, scope, required, template_name_snapshot, structure_json_snapshot, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$planId, $pointId ?: null, $templateId, $scope, $required, $row['name'], $row['structure_json'], (int) $user['id']]);
    $assignmentId = (int) $pdo->lastInsertId();
    $saved = $pdo->prepare('SELECT id, point_id, template_id, scope, required, template_name_snapshot FROM work_route_form_assignments WHERE id = ? LIMIT 1');
    $saved->execute([$assignmentId]);
    $assignment = $saved->fetch(PDO::FETCH_ASSOC);
    $pdo->commit();
    echo json_encode(['status' => 'success', 'assignment_id' => $assignmentId, 'assignment' => $assignment]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status' => 'error', 'message' => $exception->getMessage()]);
}
