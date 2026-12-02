<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$guard = informatica_ti_action_bootstrap(__FILE__, ['it_companion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/maintenance_ops.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$assetId = (int) ($_POST['asset_id'] ?? 0);
$alertKey = trim((string) ($_POST['alert_key'] ?? ''));

if ($clientId <= 0 || $assetId <= 0 || $alertKey === '') {
    return [
        'ok' => false,
        'error' => 'Cliente, activo y alerta son obligatorios.',
        'selected_asset_id' => $assetId,
    ];
}

try {
    it_maintenance_ensure_schema($pdo);
    $alertStmt = $pdo->prepare(
        'SELECT al.id, al.alert_key, al.incident_id, al.severity, al.title, al.details_json,
                al.status, al.last_seen_at, d.id AS device_id,
                a.id AS asset_id, a.asset_name, c.id AS client_id, c.name AS client_name
         FROM mod_it_companion_alerts al
         INNER JOIN mod_it_companion_devices d ON d.id = al.device_id
         INNER JOIN mod_it_assets a ON a.id = d.asset_id AND a.client_id = d.client_id
         INNER JOIN clients c ON c.id = a.client_id
         WHERE a.id = :asset_id AND a.client_id = :client_id
           AND al.alert_key = :alert_key
         ORDER BY CASE WHEN al.status = :open_status THEN 0 ELSE 1 END,
                  al.last_seen_at DESC, al.id DESC
         LIMIT 1'
    );
    $alertStmt->execute([
        ':asset_id' => $assetId,
        ':client_id' => $clientId,
        ':alert_key' => mb_substr($alertKey, 0, 140),
        ':open_status' => 'open',
    ]);
    $alert = $alertStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!is_array($alert)) {
        return ['ok' => false, 'error' => 'Alerta no encontrada.', 'selected_asset_id' => $assetId];
    }

    $linkedIncidentId = (int) ($alert['incident_id'] ?? 0);
    if ($linkedIncidentId > 0) {
        return [
            'ok' => true,
            'selected_asset_id' => $assetId,
            'message' => 'La alerta ya está vinculada a la incidencia #' . $linkedIncidentId . '.',
        ];
    }

    $priority = match (strtolower((string) ($alert['severity'] ?? 'warning'))) {
        'critical' => 'critica',
        'error' => 'alta',
        'info' => 'baja',
        default => 'media',
    };
    $details = json_decode((string) ($alert['details_json'] ?? ''), true);
    $detailsText = is_array($details)
        ? (string) json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : trim((string) ($alert['details_json'] ?? ''));
    $rootCause = 'Alerta del companion: ' . (string) ($alert['alert_key'] ?? $alertKey);
    if ($detailsText !== '') {
        $rootCause .= "\nDatos: " . $detailsText;
    }

    $pdo->beginTransaction();
    $incidentStmt = $pdo->prepare(
        'INSERT INTO mod_it_incidents
         (client_id, asset_id, title, priority, status, root_cause, opened_at, closed_at)
         VALUES (:client_id, :asset_id, :title, :priority, :status, :root_cause, CURRENT_TIMESTAMP, NULL)'
    );
    $incidentTitle = mb_substr(
        (string) ($alert['title'] ?? 'Alerta del companion') . ' · ' . (string) ($alert['asset_name'] ?? ''),
        0,
        220,
        'UTF-8'
    );
    $incidentStmt->execute([
        ':client_id' => $clientId,
        ':asset_id' => $assetId,
        ':title' => $incidentTitle,
        ':priority' => $priority,
        ':status' => 'abierta',
        ':root_cause' => mb_substr($rootCause, 0, 4000, 'UTF-8'),
    ]);
    $incidentId = (int) $pdo->lastInsertId();
    if ($incidentId <= 0) {
        throw new RuntimeException('No se pudo obtener el identificador de la incidencia.');
    }

    $linkStmt = $pdo->prepare(
        'UPDATE mod_it_companion_alerts
         SET incident_id = :incident_id, updated_at = CURRENT_TIMESTAMP
         WHERE id = :alert_id AND incident_id IS NULL'
    );
    $linkStmt->execute([':incident_id' => $incidentId, ':alert_id' => (int) $alert['id']]);
    if ($linkStmt->rowCount() !== 1) {
        throw new RuntimeException('La alerta ya fue vinculada a otra incidencia.');
    }
    $pdo->commit();

    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $gestor_modulos->do_hook('it.incident.created', [
            'incident_id' => $incidentId,
            'client_id' => $clientId,
            'client_name' => (string) ($alert['client_name'] ?? ''),
            'asset_id' => $assetId,
            'title' => $incidentTitle,
            'priority' => $priority,
            'status' => 'abierta',
            'sla_target_at' => '',
            'source' => 'companion_alert',
            'alert_key' => (string) ($alert['alert_key'] ?? $alertKey),
        ]);
    }

    return [
        'ok' => true,
        'selected_asset_id' => $assetId,
        'message' => 'Incidencia #' . $incidentId . ' creada y vinculada a la alerta.',
    ];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error it create_incident_from_alert: ' . $e->getMessage());
    return [
        'ok' => false,
        'error' => 'No se pudo convertir la alerta en incidencia.',
        'selected_asset_id' => $assetId,
    ];
}
