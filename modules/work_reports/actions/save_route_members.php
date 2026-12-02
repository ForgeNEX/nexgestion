<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.crear'], ['POST']);
if (!$guard['ok']) return $guard;

require_once __DIR__ . '/../../../auth.php';
header('Content-Type: application/json');
global $pdo;
$currentUserId = (int) ($GLOBALS['current_user_id'] ?? 0);

$planId = max(0, (int) ($_POST['plan_id'] ?? 0));
$rawMembers = $_POST['member_ids'] ?? [];
$memberIds = is_array($rawMembers) ? $rawMembers : explode(',', (string) $rawMembers);
$memberIds = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn (int $id): bool => $id > 0)));
sort($memberIds, SORT_NUMERIC);
if ($planId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Selecciona una tarea válida.']); exit;
}

try {
    $maxAttempts = 3;
    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        try {
            $pdo->beginTransaction();
            $exists = $pdo->prepare('SELECT title, status FROM work_route_plans WHERE id = ? LIMIT 1');
            $exists->execute([$planId]);
            $plan = $exists->fetch(PDO::FETCH_ASSOC);
            if (!$plan) {
                throw new RuntimeException('La tarea no existe.');
            }
            if ($memberIds !== []) {
                $marks = implode(',', array_fill(0, count($memberIds), '?'));
                $valid = $pdo->prepare("SELECT id FROM users WHERE id IN ($marks)");
                $valid->execute($memberIds);
                if (count($valid->fetchAll(PDO::FETCH_COLUMN)) !== count($memberIds)) {
                    throw new RuntimeException('Uno de los trabajadores no existe.');
                }
            }

            $current = $pdo->prepare('SELECT user_id FROM work_route_plan_members WHERE plan_id = ? ORDER BY user_id ASC');
            $current->execute([$planId]);
            $currentMemberIds = array_map('intval', $current->fetchAll(PDO::FETCH_COLUMN) ?: []);

            if ($currentMemberIds !== $memberIds) {
                $pdo->prepare('DELETE FROM work_route_plan_members WHERE plan_id = ?')->execute([$planId]);
                $insert = $pdo->prepare('INSERT INTO work_route_plan_members (plan_id, user_id) VALUES (?, ?)');
                foreach ($memberIds as $memberId) {
                    $insert->execute([$planId, $memberId]);
                }
            }

            $pdo->prepare('UPDATE work_route_plans SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$planId]);
            $pdo->commit();
            $addedMemberIds = array_values(array_diff($memberIds, $currentMemberIds));
            if ($addedMemberIds !== [] && !in_array((string) ($plan['status'] ?? 'draft'), ['draft', 'cancelled'], true)) {
                require_once __DIR__ . '/../lib/assignment_notifications.php';
                work_reports_notify_route_members($pdo, $planId, $addedMemberIds, (string) ($plan['title'] ?? ''), $currentUserId);
            }
            echo json_encode(['status' => 'success', 'member_ids' => $memberIds]);
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = (string) $exception->getMessage();
            $isRetryable = str_contains($message, 'Record has changed since last read');
            if (!$isRetryable || $attempt >= $maxAttempts) {
                throw $exception;
            }

            usleep(150000);
        }
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status' => 'error', 'message' => $exception->getMessage()]);
}
