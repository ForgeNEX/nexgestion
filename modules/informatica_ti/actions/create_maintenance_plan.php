<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_mantenimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/maintenance_ops.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$assetId = (int) ($_POST['asset_id'] ?? 0);
$planTitle = trim((string) ($_POST['plan_title'] ?? ''));
$frequencyUnit = strtolower(trim((string) ($_POST['frequency_unit'] ?? 'month')));
$frequencyInterval = max(1, (int) ($_POST['frequency_interval'] ?? 1));
$nextRunAt = trim((string) ($_POST['next_run_at'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'activa'));
$notes = trim((string) ($_POST['notes'] ?? ''));

if ($clientId <= 0 || $planTitle === '') {
    return ['ok' => false, 'error' => 'Cliente y título del plan son obligatorios.', 'selected_client_id' => $clientId];
}
if (!in_array($frequencyUnit, ['day', 'week', 'month', 'year'], true)) {
    $frequencyUnit = 'month';
}
if (!in_array($status, ['activa', 'pausa', 'cerrada'], true)) {
    $status = 'activa';
}
if ($nextRunAt === '') {
    $nextRunAt = (new DateTimeImmutable('today'))->format('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextRunAt)) {
    return ['ok' => false, 'error' => 'Próxima ejecución inválida.', 'selected_client_id' => $clientId];
}

try {
    it_maintenance_ensure_schema($pdo);
    $clientStmt = $pdo->prepare('SELECT id, name FROM clients WHERE id = :id LIMIT 1');
    $clientStmt->execute([':id' => $clientId]);
    $clientRow = $clientStmt->fetch(PDO::FETCH_ASSOC);
    if (!$clientRow) {
        return ['ok' => false, 'error' => 'Cliente no encontrado.', 'selected_client_id' => $clientId];
    }

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_maintenance_plans
        (client_id, asset_id, plan_title, frequency_unit, frequency_interval, next_run_at, status, notes, created_at, updated_at)
        VALUES
        (:client_id, :asset_id, :plan_title, :frequency_unit, :frequency_interval, :next_run_at, :status, :notes, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':asset_id' => $assetId > 0 ? $assetId : null,
        ':plan_title' => mb_substr($planTitle, 0, 220, 'UTF-8'),
        ':frequency_unit' => $frequencyUnit,
        ':frequency_interval' => $frequencyInterval,
        ':next_run_at' => $nextRunAt,
        ':status' => $status,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
    ]);
    $planId = (int) $pdo->lastInsertId();

    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $gestor_modulos->do_hook('it.maintenance.plan.created', [
            'plan_id' => $planId > 0 ? $planId : null,
            'client_id' => $clientId,
            'client_name' => (string) ($clientRow['name'] ?? ''),
            'asset_id' => $assetId > 0 ? $assetId : null,
            'plan_title' => $planTitle,
            'frequency_unit' => $frequencyUnit,
            'frequency_interval' => $frequencyInterval,
            'next_run_at' => $nextRunAt,
            'status' => $status,
        ]);
    }
    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it create_maintenance_plan: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el plan.', 'selected_client_id' => $clientId];
}
