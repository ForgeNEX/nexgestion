<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$guard = informatica_ti_action_bootstrap(__FILE__, ['it_companion.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';

$assetId = (int) ($_GET['asset_id'] ?? 0);
$fromDate = trim((string) ($_GET['from'] ?? ''));
$toDate = trim((string) ($_GET['to'] ?? ''));
$datePattern = '/^\d{4}-\d{2}-\d{2}$/';
if ($fromDate !== '' && !preg_match($datePattern, $fromDate)) {
    $fromDate = '';
}
if ($toDate !== '' && !preg_match($datePattern, $toDate)) {
    $toDate = '';
}
$alertStatus = strtolower(trim((string) ($_GET['alert_status'] ?? 'all')));
if (!in_array($alertStatus, ['all', 'open', 'resolved'], true)) {
    $alertStatus = 'all';
}

try {
    $assetStmt = $pdo->prepare(
        'SELECT a.asset_name, d.id AS device_id
         FROM mod_it_assets a
         LEFT JOIN mod_it_companion_devices d ON d.asset_id = a.id
         WHERE a.id = :asset_id
         LIMIT 1'
    );
    $assetStmt->execute([':asset_id' => $assetId]);
    $asset = $assetStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!is_array($asset) || (int) ($asset['device_id'] ?? 0) <= 0) {
        return ['ok' => false, 'error' => 'Activo o companion no encontrado.', 'selected_asset_id' => $assetId];
    }

    $deviceId = (int) $asset['device_id'];
    $fromAt = $fromDate !== '' ? $fromDate . ' 00:00:00' : null;
    $toAt = $toDate !== '' ? $toDate . ' 23:59:59' : null;
    $rows = [];

    $snapshotWhere = ' WHERE device_id = :device_id';
    $snapshotParams = [':device_id' => $deviceId];
    if ($fromAt !== null) {
        $snapshotWhere .= ' AND collected_at >= :from_at';
        $snapshotParams[':from_at'] = $fromAt;
    }
    if ($toAt !== null) {
        $snapshotWhere .= ' AND collected_at <= :to_at';
        $snapshotParams[':to_at'] = $toAt;
    }
    $snapshotStmt = $pdo->prepare(
        'SELECT cpu_percent, memory_percent, uptime_seconds, connections_count, local_ip,
                disks_json, processes_json, network_json, battery_json, collected_at
         FROM mod_it_companion_snapshots' . $snapshotWhere .
        ' ORDER BY collected_at ASC LIMIT 50000'
    );
    $snapshotStmt->execute($snapshotParams);
    foreach ($snapshotStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $rows[] = [
            'snapshot', $row['collected_at'], '', '', '', '',
            $row['cpu_percent'], $row['memory_percent'], $row['uptime_seconds'],
            $row['connections_count'], $row['local_ip'],
            json_encode([
                'disks' => json_decode((string) ($row['disks_json'] ?? ''), true),
                'processes' => json_decode((string) ($row['processes_json'] ?? ''), true),
                'network' => json_decode((string) ($row['network_json'] ?? ''), true),
                'battery' => json_decode((string) ($row['battery_json'] ?? ''), true),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    $eventWhere = ' WHERE device_id = :device_id';
    $eventParams = [':device_id' => $deviceId];
    if ($fromAt !== null) {
        $eventWhere .= ' AND occurred_at >= :from_at';
        $eventParams[':from_at'] = $fromAt;
    }
    if ($toAt !== null) {
        $eventWhere .= ' AND occurred_at <= :to_at';
        $eventParams[':to_at'] = $toAt;
    }
    $eventStmt = $pdo->prepare(
        'SELECT event_type, severity, event_json, occurred_at
         FROM mod_it_companion_events' . $eventWhere .
        ' ORDER BY occurred_at ASC LIMIT 50000'
    );
    $eventStmt->execute($eventParams);
    foreach ($eventStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $rows[] = [
            'event', $row['occurred_at'], $row['severity'], $row['event_type'], '', '',
            '', '', '', '', '', (string) ($row['event_json'] ?? ''),
        ];
    }

    $alertWhere = ' WHERE device_id = :device_id';
    $alertParams = [':device_id' => $deviceId];
    if ($fromAt !== null) {
        $alertWhere .= ' AND last_seen_at >= :from_at';
        $alertParams[':from_at'] = $fromAt;
    }
    if ($toAt !== null) {
        $alertWhere .= ' AND last_seen_at <= :to_at';
        $alertParams[':to_at'] = $toAt;
    }
    if ($alertStatus !== 'all') {
        $alertWhere .= ' AND status = :alert_status';
        $alertParams[':alert_status'] = $alertStatus;
    }
    $alertStmt = $pdo->prepare(
        'SELECT alert_key, severity, status, title, incident_id, task_id, details_json, last_seen_at
         FROM mod_it_companion_alerts' . $alertWhere .
        ' ORDER BY last_seen_at ASC LIMIT 50000'
    );
    $alertStmt->execute($alertParams);
    foreach ($alertStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $rows[] = [
            'alert', $row['last_seen_at'], $row['severity'], $row['alert_key'], $row['status'], $row['title'],
            '', '', '', '', '', json_encode([
                'incident_id' => (int) ($row['incident_id'] ?? 0),
                'task_id' => (int) ($row['task_id'] ?? 0),
                'details' => json_decode((string) ($row['details_json'] ?? ''), true),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    $filename = 'companion-' . preg_replace('/[^a-z0-9_-]+/i', '-', (string) ($asset['asset_name'] ?? 'activo')) . '-' . date('Ymd-His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'wb');
    fputcsv($output, ['tipo', 'fecha', 'severidad', 'clave', 'estado', 'titulo', 'cpu_percent', 'memory_percent', 'uptime_seconds', 'connections_count', 'local_ip', 'detalles'], ';');
    foreach ($rows as $row) {
        fputcsv($output, $row, ';');
    }
    fclose($output);
    exit;
} catch (Throwable $e) {
    error_log('Error it export_companion_history: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo exportar el histórico.', 'selected_asset_id' => $assetId];
}
