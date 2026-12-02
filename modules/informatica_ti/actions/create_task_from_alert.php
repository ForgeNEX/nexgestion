<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$guard = informatica_ti_action_bootstrap(__FILE__, ['it_companion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../src/Application/Service/TaskService.php';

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
    $alertStmt = $pdo->prepare(
        'SELECT al.id, al.alert_key, al.task_id, al.severity, al.title, al.details_json,
                al.status, d.id AS device_id, a.asset_name, c.name AS client_name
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

    $linkedTaskId = (int) ($alert['task_id'] ?? 0);
    if ($linkedTaskId > 0) {
        return [
            'ok' => true,
            'selected_asset_id' => $assetId,
            'message' => 'La alerta ya está vinculada a la tarea #' . $linkedTaskId . '.',
        ];
    }

    $severity = strtolower((string) ($alert['severity'] ?? 'warning'));
    $priority = in_array($severity, ['critical', 'error'], true)
        ? 'alta'
        : ($severity === 'info' ? 'baja' : 'media');
    $details = json_decode((string) ($alert['details_json'] ?? ''), true);
    $detailsText = is_array($details)
        ? (string) json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : trim((string) ($alert['details_json'] ?? ''));
    $description = 'Alerta del companion: ' . (string) ($alert['alert_key'] ?? $alertKey);
    if ($detailsText !== '') {
        $description .= "\nDatos: " . $detailsText;
    }
    $title = mb_substr(
        'Revisar companion: ' . (string) ($alert['title'] ?? 'Alerta') . ' · ' . (string) ($alert['asset_name'] ?? ''),
        0,
        220,
        'UTF-8'
    );

    $service = new \App\Application\Service\TaskService($pdo);
    $result = $service->create([
        'title' => $title,
        'description' => mb_substr($description, 0, 6000, 'UTF-8'),
        'status' => 'por_hacer',
        'priority' => $priority,
        'client_id' => $clientId,
        'source_type' => 'companion_alert',
        'source_id' => (int) $alert['id'],
    ], isset($current_user_id) ? (int) $current_user_id : 0, (string) ($current_user['name'] ?? ''));
    if (!($result['ok'] ?? false)) {
        return [
            'ok' => false,
            'error' => (string) ($result['error'] ?? 'No se pudo crear la tarea.'),
            'selected_asset_id' => $assetId,
        ];
    }
    $taskId = (int) (($result['data']['task_id'] ?? 0));
    if ($taskId <= 0) {
        return ['ok' => false, 'error' => 'La tarea se creó sin identificador.', 'selected_asset_id' => $assetId];
    }

    $linkStmt = $pdo->prepare(
        'UPDATE mod_it_companion_alerts
         SET task_id = :task_id, updated_at = CURRENT_TIMESTAMP
         WHERE id = :alert_id AND task_id IS NULL'
    );
    $linkStmt->execute([':task_id' => $taskId, ':alert_id' => (int) $alert['id']]);
    if ($linkStmt->rowCount() !== 1) {
        return [
            'ok' => false,
            'error' => 'La tarea se creó, pero la alerta ya fue vinculada por otra operación.',
            'selected_asset_id' => $assetId,
            'task_id' => $taskId,
        ];
    }

    return [
        'ok' => true,
        'selected_asset_id' => $assetId,
        'message' => 'Tarea #' . $taskId . ' creada y vinculada a la alerta.',
    ];
} catch (Throwable $e) {
    error_log('Error it create_task_from_alert: ' . $e->getMessage());
    return [
        'ok' => false,
        'error' => 'No se pudo convertir la alerta en tarea.',
        'selected_asset_id' => $assetId,
    ];
}
