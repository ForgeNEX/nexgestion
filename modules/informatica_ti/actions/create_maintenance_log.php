<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_mantenimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/maintenance_ops.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$clientId = (int) ($_POST['client_id'] ?? 0);
$assetId = (int) ($_POST['asset_id'] ?? 0);
$planId = (int) ($_POST['plan_id'] ?? 0);
$executedAt = trim((string) ($_POST['executed_at'] ?? ''));
$spentMinutes = max(0, (int) ($_POST['spent_minutes'] ?? 0));
$resultStatus = trim((string) ($_POST['result_status'] ?? 'completada'));
$summary = trim((string) ($_POST['summary'] ?? ''));
$technicianUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

if ($clientId <= 0 || $executedAt === '') {
    return ['ok' => false, 'error' => 'Cliente y fecha de ejecución son obligatorios.', 'selected_client_id' => $clientId];
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $executedAt)) {
    return ['ok' => false, 'error' => 'Fecha de ejecución inválida.', 'selected_client_id' => $clientId];
}
if (!in_array($resultStatus, ['completada', 'bloqueada', 'pendiente'], true)) {
    $resultStatus = 'completada';
}

try {
    it_maintenance_ensure_schema($pdo);
    $stmt = $pdo->prepare('
        INSERT INTO mod_it_maintenance_logs
        (client_id, asset_id, plan_id, executed_at, spent_minutes, result_status, summary, technician_user_id, created_at)
        VALUES
        (:client_id, :asset_id, :plan_id, :executed_at, :spent_minutes, :result_status, :summary, :technician_user_id, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':asset_id' => $assetId > 0 ? $assetId : null,
        ':plan_id' => $planId > 0 ? $planId : null,
        ':executed_at' => $executedAt . ' 00:00:00',
        ':spent_minutes' => $spentMinutes,
        ':result_status' => $resultStatus,
        ':summary' => $summary !== '' ? mb_substr($summary, 0, 2000, 'UTF-8') : null,
        ':technician_user_id' => $technicianUserId > 0 ? $technicianUserId : null,
    ]);

    if ($planId > 0 && $resultStatus === 'completada') {
        $planStmt = $pdo->prepare('SELECT frequency_unit, frequency_interval FROM mod_it_maintenance_plans WHERE id = :id LIMIT 1');
        $planStmt->execute([':id' => $planId]);
        $plan = $planStmt->fetch(PDO::FETCH_ASSOC);
        if ($plan) {
            $nextRun = it_maintenance_next_run($executedAt, (int) ($plan['frequency_interval'] ?? 1), (string) ($plan['frequency_unit'] ?? 'month'));
            $upd = $pdo->prepare('UPDATE mod_it_maintenance_plans SET next_run_at = :next_run_at, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $upd->execute([':next_run_at' => $nextRun, ':id' => $planId]);
        }
    }

    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it create_maintenance_log: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la intervención.', 'selected_client_id' => $clientId];
}
