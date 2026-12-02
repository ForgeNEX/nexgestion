<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/SwimOperations.php';

use App\Modules\EscuelaNatacion\SwimOperations;

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
$category = strtolower(trim((string) ($_POST['category'] ?? '')));
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$actorUserId = (int) ($GLOBALS['current_user_id'] ?? 0);

if (!SwimOperations::isAllowedIncidentCategory($category) || $title === '' || $description === '') {
    return ['ok' => false, 'error' => 'Categoría, título y descripción operativa son obligatorios.'];
}
if (SwimOperations::containsClinicalText($title . ' ' . $description)) {
    return ['ok' => false, 'error' => 'La incidencia no admite información sanitaria ni disciplinaria de menores.'];
}

try {
    if ($assignedUserId > 0) {
        $staff = $pdo->prepare("SELECT id FROM users WHERE id = :id AND status = 'active'");
        $staff->execute([':id' => $assignedUserId]);
        if (!$staff->fetchColumn()) return ['ok' => false, 'error' => 'Responsable no válido.'];
    }

    $pdo->beginTransaction();
    $insert = $pdo->prepare("INSERT INTO mod_swim_operational_incidents (category, title, description, assigned_user_id, created_by_user_id, created_at, updated_at) VALUES (:category, :title, :description, :assigned, :actor, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
    $insert->execute([
        ':category' => $category,
        ':title' => mb_substr($title, 0, 160, 'UTF-8'),
        ':description' => mb_substr($description, 0, 1000, 'UTF-8'),
        ':assigned' => $assignedUserId > 0 ? $assignedUserId : null,
        ':actor' => $actorUserId > 0 ? $actorUserId : null,
    ]);
    $incidentId = (int) $pdo->lastInsertId();
    $history = $pdo->prepare("INSERT INTO mod_swim_incident_history (incident_id, event_type, to_status, actor_user_id, created_at) VALUES (:incident, 'created', 'abierta', :actor, CURRENT_TIMESTAMP)");
    $history->execute([':incident' => $incidentId, ':actor' => $actorUserId > 0 ? $actorUserId : null]);
    $pdo->commit();

    if ($assignedUserId > 0 && function_exists('core_notify')) {
        core_notify($assignedUserId, 'Nueva incidencia operativa de piscina: ' . mb_substr($title, 0, 100, 'UTF-8'), 'warning', 'router.php?view=natacion_incidencias', [
            'module' => 'escuela_natacion', 'entity_type' => 'swim_operational_incident', 'entity_id' => $incidentId, 'delivery' => 'in_app',
        ]);
    }
    return ['ok' => true, 'message' => 'Incidencia operativa creada.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion create incident error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la incidencia.'];
}
