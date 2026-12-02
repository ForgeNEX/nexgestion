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
$title = trim((string) ($_POST['title'] ?? ''));
$priority = trim((string) ($_POST['priority'] ?? 'media'));
$status = trim((string) ($_POST['status'] ?? 'abierta'));
$slaTargetAt = trim((string) ($_POST['sla_target_at'] ?? ''));
$rootCause = trim((string) ($_POST['root_cause'] ?? ''));
$resolutionNotes = trim((string) ($_POST['resolution_notes'] ?? ''));

if ($clientId <= 0 || $title === '') {
    return ['ok' => false, 'error' => 'Cliente y título de incidencia son obligatorios.', 'selected_client_id' => $clientId];
}
if (!in_array($priority, ['baja', 'media', 'alta', 'critica'], true)) {
    $priority = 'media';
}
if (!in_array($status, ['abierta', 'en_progreso', 'resuelta', 'cerrada'], true)) {
    $status = 'abierta';
}
if ($slaTargetAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $slaTargetAt)) {
    return ['ok' => false, 'error' => 'Fecha SLA inválida.', 'selected_client_id' => $clientId];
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
        INSERT INTO mod_it_incidents
        (client_id, asset_id, title, priority, status, sla_target_at, root_cause, resolution_notes, opened_at, closed_at)
        VALUES
        (:client_id, :asset_id, :title, :priority, :status, :sla_target_at, :root_cause, :resolution_notes, CURRENT_TIMESTAMP, :closed_at)
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':asset_id' => $assetId > 0 ? $assetId : null,
        ':title' => mb_substr($title, 0, 220, 'UTF-8'),
        ':priority' => $priority,
        ':status' => $status,
        ':sla_target_at' => $slaTargetAt !== '' ? ($slaTargetAt . ' 00:00:00') : null,
        ':root_cause' => $rootCause !== '' ? mb_substr($rootCause, 0, 2000, 'UTF-8') : null,
        ':resolution_notes' => $resolutionNotes !== '' ? mb_substr($resolutionNotes, 0, 2000, 'UTF-8') : null,
        ':closed_at' => in_array($status, ['resuelta', 'cerrada'], true) ? date('Y-m-d H:i:s') : null,
    ]);
    $incidentId = (int) $pdo->lastInsertId();

    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $gestor_modulos->do_hook('it.incident.created', [
            'incident_id' => $incidentId > 0 ? $incidentId : null,
            'client_id' => $clientId,
            'client_name' => (string) ($clientRow['name'] ?? ''),
            'asset_id' => $assetId > 0 ? $assetId : null,
            'title' => $title,
            'priority' => $priority,
            'status' => $status,
            'sla_target_at' => $slaTargetAt !== '' ? ($slaTargetAt . ' 00:00:00') : '',
        ]);
    }
    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it create_incident: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la incidencia.', 'selected_client_id' => $clientId];
}
