<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.crear'], ['POST']);
if (!$guard['ok']) return $guard;

header('Content-Type: application/json; charset=utf-8');
global $pdo;

$pointId = max(0, (int) ($_POST['point_id'] ?? 0));
if ($pointId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Parada no válida.']);
    exit;
}

try {
    $point = $pdo->prepare('SELECT id, plan_id FROM work_route_plan_points WHERE id = ? LIMIT 1');
    $point->execute([$pointId]);
    $pointRow = $point->fetch(PDO::FETCH_ASSOC);
    if (!is_array($pointRow)) {
        throw new RuntimeException('La parada ya no existe.');
    }

    $deliveries = $pdo->prepare('SELECT COUNT(*) FROM work_route_form_deliveries d INNER JOIN work_route_form_assignments a ON a.id = d.form_assignment_id WHERE a.point_id = ?');
    $deliveries->execute([$pointId]);
    if ((int) $deliveries->fetchColumn() > 0) {
        throw new RuntimeException('No se puede eliminar una parada con formularios iniciados o entregados.');
    }

    $deleteAssignments = $pdo->prepare('DELETE FROM work_route_form_assignments WHERE plan_id = ? AND point_id = ?');
    $deleteAssignments->execute([(int) $pointRow['plan_id'], $pointId]);

    $delete = $pdo->prepare('DELETE FROM work_route_plan_points WHERE id = ?');
    $delete->execute([$pointId]);
    echo json_encode(['status' => 'success']);
} catch (Throwable $exception) {
    echo json_encode(['status' => 'error', 'message' => $exception->getMessage()]);
}
