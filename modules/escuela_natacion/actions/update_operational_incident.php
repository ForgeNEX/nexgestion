<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/SwimOperations.php';

use App\Modules\EscuelaNatacion\SwimOperations;

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$incidentId = (int) ($_POST['incident_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['status'] ?? '')));
$resolution = trim((string) ($_POST['resolution'] ?? ''));
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$actorUserId = (int) ($GLOBALS['current_user_id'] ?? 0);

if ($incidentId <= 0 || !SwimOperations::isAllowedIncidentStatus($status)) {
    return ['ok' => false, 'error' => 'Actualización de incidencia inválida.'];
}
if (in_array($status, ['resuelta', 'cerrada'], true) && $resolution === '') {
    return ['ok' => false, 'error' => 'La resolución es obligatoria al resolver o cerrar.'];
}
if (SwimOperations::containsClinicalText($resolution)) {
    return ['ok' => false, 'error' => 'La resolución no admite información sanitaria ni disciplinaria de menores.'];
}

try {
    if ($assignedUserId > 0) {
        $staff = $pdo->prepare("SELECT id FROM users WHERE id = :id AND status = 'active'");
        $staff->execute([':id' => $assignedUserId]);
        if (!$staff->fetchColumn()) return ['ok' => false, 'error' => 'Responsable no válido.'];
    }
    $current = $pdo->prepare('SELECT status, assigned_user_id, title FROM mod_swim_operational_incidents WHERE id = :id');
    $current->execute([':id' => $incidentId]);
    $row = $current->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) return ['ok' => false, 'error' => 'Incidencia no encontrada.'];

    $pdo->beginTransaction();
    $update = $pdo->prepare("UPDATE mod_swim_operational_incidents SET status = :status, assigned_user_id = :assigned, resolution = :resolution, resolved_at = :resolved_at, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $update->execute([
        ':status' => $status,
        ':assigned' => $assignedUserId > 0 ? $assignedUserId : null,
        ':resolution' => $resolution !== '' ? mb_substr($resolution, 0, 1000, 'UTF-8') : null,
        ':resolved_at' => in_array($status, ['resuelta', 'cerrada'], true) ? date('Y-m-d H:i:s') : null,
        ':id' => $incidentId,
    ]);
    $history = $pdo->prepare("INSERT INTO mod_swim_incident_history (incident_id, event_type, from_status, to_status, detail, actor_user_id, created_at) VALUES (:incident, 'updated', :from_status, :to_status, :detail, :actor, CURRENT_TIMESTAMP)");
    $history->execute([':incident' => $incidentId, ':from_status' => (string) $row['status'], ':to_status' => $status, ':detail' => $resolution !== '' ? mb_substr($resolution, 0, 500, 'UTF-8') : null, ':actor' => $actorUserId > 0 ? $actorUserId : null]);
    $pdo->commit();

    if ($assignedUserId > 0 && $assignedUserId !== (int) ($row['assigned_user_id'] ?? 0) && function_exists('core_notify')) {
        core_notify($assignedUserId, 'Incidencia operativa asignada: ' . mb_substr((string) $row['title'], 0, 100, 'UTF-8'), 'info', 'router.php?view=natacion_incidencias', [
            'module' => 'escuela_natacion', 'entity_type' => 'swim_operational_incident', 'entity_id' => $incidentId, 'delivery' => 'in_app',
        ]);
    }
    return ['ok' => true, 'message' => 'Incidencia actualizada con trazabilidad.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion update incident error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la incidencia.'];
}
