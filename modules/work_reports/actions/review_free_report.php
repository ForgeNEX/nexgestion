<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_inbox.ver_todos'], ['POST']);
if (!$guard['ok']) return $guard;

require_once __DIR__ . '/../../../auth.php';
header('Content-Type: application/json; charset=utf-8');
global $pdo;

$user = auth_get_current_user($pdo);
$reportId = max(0, (int) ($_POST['report_id'] ?? 0));
$decision = trim((string) ($_POST['decision'] ?? ''));
$note = trim((string) ($_POST['note'] ?? ''));
if (!$user || $reportId <= 0 || !in_array($decision, ['approved', 'returned'], true) || ($decision === 'returned' && $note === '')) {
    echo json_encode(['status' => 'error', 'message' => 'Indica una decisión válida y un motivo al devolver.']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE work_reports SET status = :status, review_note = :note, reviewed_by = :reviewed_by, reviewed_at = CURRENT_TIMESTAMP WHERE id = :report_id AND report_kind = 'free' AND status IN ('submitted', 'returned')");
    $stmt->execute([
        ':status' => $decision,
        ':note' => $decision === 'returned' ? $note : null,
        ':reviewed_by' => (int) $user['id'],
        ':report_id' => $reportId,
    ]);
    if ($stmt->rowCount() === 0) throw new RuntimeException('El parte libre ya no está disponible para revisión.');
    echo json_encode(['status' => 'success', 'message' => $decision === 'approved' ? 'Parte libre aprobado.' : 'Parte libre devuelto para corregir.']);
} catch (Throwable $exception) {
    echo json_encode(['status' => 'error', 'message' => $exception->getMessage()]);
}
