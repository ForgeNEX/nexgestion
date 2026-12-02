<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_inbox.ver_todos'], ['POST']);
if (!$guard['ok']) return $guard;

require_once __DIR__ . '/../../../auth.php';
header('Content-Type: application/json');
global $pdo;
$user = auth_get_current_user($pdo);
$deliveryId = max(0, (int) ($_POST['delivery_id'] ?? 0));
$decision = (string) ($_POST['decision'] ?? '');
$note = trim((string) ($_POST['note'] ?? ''));
if (!$user || $deliveryId <= 0 || !in_array($decision, ['approved', 'returned'], true) || ($decision === 'returned' && $note === '')) {
    echo json_encode(['status' => 'error', 'message' => 'Indica una decisión válida y un motivo al devolver.']); exit;
}
try {
    $stmt = $pdo->prepare("UPDATE work_route_form_deliveries SET status = ?, returned_note = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status IN ('submitted','returned')");
    $stmt->execute([$decision, $decision === 'returned' ? $note : null, (int) $user['id'], $deliveryId]);
    if ($stmt->rowCount() === 0) throw new RuntimeException('La entrega ya no está disponible para revisión.');

    $planStmt = $pdo->prepare('SELECT a.plan_id FROM work_route_form_deliveries d INNER JOIN work_route_form_assignments a ON a.id = d.form_assignment_id WHERE d.id = ? LIMIT 1');
    $planStmt->execute([$deliveryId]);
    $planId = (int) $planStmt->fetchColumn();
    if ($planId > 0) {
        if ($decision === 'returned') {
            $pdo->prepare("UPDATE work_route_plans SET status = 'in_progress', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status NOT IN ('cancelled', 'closed')")
                ->execute([$planId]);
        } else {
            $pendingStmt = $pdo->prepare("SELECT COUNT(*) FROM work_route_form_assignments a LEFT JOIN work_route_form_deliveries d ON d.form_assignment_id = a.id WHERE a.plan_id = ? AND a.required = 1 AND (d.status IS NULL OR d.status <> 'approved')");
            $pendingStmt->execute([$planId]);
            if ((int) $pendingStmt->fetchColumn() === 0) {
                $pdo->prepare("UPDATE work_route_plans SET status = 'closed', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status NOT IN ('cancelled')")
                    ->execute([$planId]);
            }
        }
    }
    echo json_encode(['status' => 'success', 'plan_status' => $decision === 'returned' ? 'in_progress' : null]);
} catch (Throwable $exception) {
    echo json_encode(['status' => 'error', 'message' => $exception->getMessage()]);
}
