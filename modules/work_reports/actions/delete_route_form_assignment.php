<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.crear'], ['POST']);
if (!$guard['ok']) return $guard;

header('Content-Type: application/json; charset=utf-8');
global $pdo;

$assignmentId = max(0, (int) ($_POST['assignment_id'] ?? 0));
if ($assignmentId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Formulario no válido.']);
    exit;
}

try {
    $assignment = $pdo->prepare('SELECT id, plan_id, point_id, template_id, scope FROM work_route_form_assignments WHERE id = ? LIMIT 1');
    $assignment->execute([$assignmentId]);
    $row = $assignment->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('El formulario asignado ya no existe.');
    }

    $sameScope = 'plan_id = ? AND template_id = ? AND scope = ? AND ((point_id IS NULL AND ? = 0) OR point_id = ?)';
    $sameScopeWithAlias = 'a.plan_id = ? AND a.template_id = ? AND a.scope = ? AND ((a.point_id IS NULL AND ? = 0) OR a.point_id = ?)';
    $params = [(int) $row['plan_id'], (int) $row['template_id'], (string) $row['scope'], (int) ($row['point_id'] ?? 0), (int) ($row['point_id'] ?? 0)];
    $deliveries = $pdo->prepare('SELECT COUNT(*) FROM work_route_form_deliveries d INNER JOIN work_route_form_assignments a ON a.id = d.form_assignment_id WHERE ' . $sameScopeWithAlias);
    $deliveries->execute($params);
    if ((int) $deliveries->fetchColumn() > 0) {
        throw new RuntimeException('No se puede quitar un formulario que ya ha sido iniciado o entregado.');
    }

    $delete = $pdo->prepare('DELETE FROM work_route_form_assignments WHERE ' . $sameScope);
    $delete->execute($params);
    echo json_encode(['status' => 'success']);
} catch (Throwable $exception) {
    echo json_encode(['status' => 'error', 'message' => $exception->getMessage()]);
}
