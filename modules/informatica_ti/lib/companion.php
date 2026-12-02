<?php

declare(strict_types=1);

function it_companion_config(): array
{
    return [
        'protocol_version' => 1,
        'heartbeat_interval_seconds' => 30,
        'report_interval_seconds' => 60,
        'inventory_interval_seconds' => 3600,
        'max_events_per_request' => 50,
        'max_inventory_items' => 5000,
    ];
}

function it_companion_error(string $message, int $status = 400): array
{
    return ['_error' => $message, '_status' => $status];
}

function it_companion_device_token(): string
{
    return 'nxc_' . bin2hex(random_bytes(32));
}

function it_companion_token_hash(string $token): string
{
    return hash('sha256', $token);
}

function it_companion_request_token(): string
{
    $token = trim((string) ($_SERVER['HTTP_X_DEVICE_TOKEN'] ?? ''));
    if ($token !== '') {
        return $token;
    }
    $authorization = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
    if (preg_match('/^Device\s+(.+)$/i', $authorization, $matches)) {
        return trim($matches[1]);
    }
    return '';
}

function it_companion_authenticate(PDO $pdo): array
{
    $token = it_companion_request_token();
    if ($token === '' || strlen($token) > 160) {
        return it_companion_error('Token de dispositivo requerido', 401);
    }

    $stmt = $pdo->prepare(
        'SELECT d.*, a.asset_name, a.asset_type, a.status AS asset_status
         FROM mod_it_companion_devices d
         INNER JOIN mod_it_assets a ON a.id = d.asset_id AND a.client_id = d.client_id
         WHERE d.device_token_hash = :token_hash
         LIMIT 1'
    );
    $stmt->execute([':token_hash' => it_companion_token_hash($token)]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($device) || (string) ($device['status'] ?? '') !== 'active') {
        return it_companion_error('Dispositivo no autorizado', 401);
    }
    if (strtolower((string) ($device['asset_status'] ?? '')) === 'baja') {
        return it_companion_error('El activo está dado de baja', 403);
    }
    return $device;
}

function it_companion_text(mixed $value, int $maxLength = 180): ?string
{
    if ($value === null) {
        return null;
    }
    $value = trim((string) $value);
    return $value === '' ? null : mb_substr($value, 0, $maxLength);
}

function it_companion_number(mixed $value, float $min, float $max): ?float
{
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_numeric($value)) {
        return null;
    }
    $number = (float) $value;
    return $number >= $min && $number <= $max ? $number : null;
}

function it_companion_json(mixed $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function it_companion_collected_at(mixed $value): string
{
    $timestamp = is_string($value) ? strtotime($value) : false;
    return $timestamp === false ? date('Y-m-d H:i:s') : date('Y-m-d H:i:s', $timestamp);
}

function it_companion_update_seen(PDO $pdo, array $device, array $payload): void
{
    $agentVersion = it_companion_text($payload['agent_version'] ?? null, 40);
    $lastIp = it_companion_text($_SERVER['REMOTE_ADDR'] ?? null, 80);
    $stmt = $pdo->prepare(
        'UPDATE mod_it_companion_devices
         SET last_seen_at = CURRENT_TIMESTAMP,
             last_ip = COALESCE(:last_ip, last_ip),
             agent_version = COALESCE(:agent_version, agent_version),
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id AND status = :status'
    );
    $stmt->execute([
        ':last_ip' => $lastIp,
        ':agent_version' => $agentVersion,
        ':id' => (int) $device['id'],
        ':status' => 'active',
    ]);
}

function it_companion_identity_fields(array $payload): array
{
    return [
        'hostname' => it_companion_text($payload['hostname'] ?? null),
        'device_name' => it_companion_text($payload['device_name'] ?? null),
        'os_name' => it_companion_text($payload['os_name'] ?? null, 120),
        'os_version' => it_companion_text($payload['os_version'] ?? null, 120),
        'architecture' => it_companion_text($payload['architecture'] ?? null, 40),
        'cpu_model' => it_companion_text($payload['cpu_model'] ?? null),
        'cpu_cores' => isset($payload['cpu_cores']) && is_numeric($payload['cpu_cores']) ? max(0, min(1024, (int) $payload['cpu_cores'])) : null,
        'ram_total_gb' => it_companion_number($payload['ram_total_gb'] ?? null, 0, 65536),
        'serial_number' => it_companion_text($payload['serial_number'] ?? null),
        'mac_address' => it_companion_text($payload['mac_address'] ?? null, 80),
        'agent_version' => it_companion_text($payload['agent_version'] ?? null, 40),
    ];
}

function it_companion_update_identity(PDO $pdo, int $deviceId, array $identity): void
{
    $stmt = $pdo->prepare(
        'UPDATE mod_it_companion_devices SET
            hostname = COALESCE(:hostname, hostname),
            device_name = COALESCE(:device_name, device_name),
            os_name = COALESCE(:os_name, os_name),
            os_version = COALESCE(:os_version, os_version),
            architecture = COALESCE(:architecture, architecture),
            cpu_model = COALESCE(:cpu_model, cpu_model),
            cpu_cores = COALESCE(:cpu_cores, cpu_cores),
            ram_total_gb = COALESCE(:ram_total_gb, ram_total_gb),
            serial_number = COALESCE(:serial_number, serial_number),
            mac_address = COALESCE(:mac_address, mac_address),
            agent_version = COALESCE(:agent_version, agent_version),
            updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $identity['id'] = $deviceId;
    $stmt->execute(array_combine(
        array_map(static fn (string $key): string => ':' . $key, array_keys($identity)),
        array_values($identity)
    ));
}

function it_companion_sync_asset_system(PDO $pdo, array $device, array $identity): void
{
    $system = trim(implode(' ', array_filter([
        $identity['os_name'] ?? null,
        $identity['os_version'] ?? null,
    ])));
    if ($system === '') {
        return;
    }
    $stmt = $pdo->prepare(
        'UPDATE mod_it_assets
         SET system_version = :system_version, updated_at = CURRENT_TIMESTAMP
         WHERE id = :asset_id AND client_id = :client_id
           AND (system_version IS NULL OR system_version = :empty_system)'
    );
    $stmt->execute([
        ':system_version' => mb_substr($system, 0, 180),
        ':asset_id' => (int) $device['asset_id'],
        ':client_id' => (int) $device['client_id'],
        ':empty_system' => '',
    ]);
}

function it_companion_alert_upsert(PDO $pdo, int $deviceId, string $alertKey, string $severity, string $title, array $details = []): void
{
    if ($deviceId <= 0 || $alertKey === '') {
        return;
    }
    $find = $pdo->prepare(
        'SELECT id FROM mod_it_companion_alerts
         WHERE device_id = :device_id AND alert_key = :alert_key AND status = :status
         ORDER BY id DESC LIMIT 1'
    );
    $find->execute([':device_id' => $deviceId, ':alert_key' => $alertKey, ':status' => 'open']);
    $alertId = (int) ($find->fetchColumn() ?: 0);
    $params = [
        ':device_id' => $deviceId,
        ':alert_key' => mb_substr($alertKey, 0, 140),
        ':severity' => in_array($severity, ['info', 'warning', 'error', 'critical'], true) ? $severity : 'warning',
        ':title' => mb_substr($title, 0, 180),
        ':details_json' => it_companion_json($details),
    ];
    if ($alertId > 0) {
        $update = $pdo->prepare(
            'UPDATE mod_it_companion_alerts SET severity = :severity, title = :title,
             details_json = :details_json, last_seen_at = CURRENT_TIMESTAMP,
             updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $params[':id'] = $alertId;
        $update->execute($params);
        return;
    }
    $insert = $pdo->prepare(
        'INSERT INTO mod_it_companion_alerts
         (device_id, alert_key, severity, status, title, details_json, first_seen_at, last_seen_at)
         VALUES (:device_id, :alert_key, :severity, :status, :title, :details_json,
                 CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
    );
    $params[':status'] = 'open';
    $insert->execute($params);
}

function it_companion_alert_resolve(PDO $pdo, int $deviceId, string $alertKey): void
{
    if ($deviceId <= 0 || $alertKey === '') {
        return;
    }
    $stmt = $pdo->prepare(
        'UPDATE mod_it_companion_alerts
         SET status = :resolved, resolved_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
         WHERE device_id = :device_id AND alert_key = :alert_key AND status = :open'
    );
    $stmt->execute([
        ':resolved' => 'resolved', ':device_id' => $deviceId,
        ':alert_key' => mb_substr($alertKey, 0, 140), ':open' => 'open',
    ]);
}

function it_companion_check_telemetry_alerts(PDO $pdo, array $device, array $metrics): void
{
    $deviceId = (int) ($device['id'] ?? 0);
    if ($deviceId <= 0) {
        return;
    }
    $checks = [];
    $cpu = it_companion_number($metrics['cpu_percent'] ?? $metrics['cpu_usage'] ?? null, 0, 100);
    if ($cpu !== null) {
        $checks['cpu_high'] = [$cpu >= 95, 'warning', 'CPU elevada', ['value' => $cpu, 'threshold' => 95]];
    }
    $memory = it_companion_number($metrics['memory_percent'] ?? $metrics['ram_percent'] ?? null, 0, 100);
    if ($memory !== null) {
        $checks['memory_high'] = [$memory >= 95, 'warning', 'Memoria elevada', ['value' => $memory, 'threshold' => 95]];
    }
    $rawDisks = is_array($metrics['disks'] ?? null) ? $metrics['disks'] : [];
    foreach ($rawDisks as $disk) {
        if (!is_array($disk) || !is_numeric($disk['total'] ?? null) || !is_numeric($disk['used'] ?? null) || (float) $disk['total'] <= 0) {
            continue;
        }
        $mount = it_companion_text($disk['mount'] ?? $disk['device'] ?? null, 60) ?? 'unknown';
        $usage = round(((float) $disk['used'] / (float) $disk['total']) * 100, 2);
        $key = 'disk_high:' . $mount;
        $checks[$key] = [$usage >= 95, 'warning', 'Disco casi lleno', ['mount' => $mount, 'value' => $usage, 'threshold' => 95]];
    }
    $battery = is_array($metrics['battery'] ?? null) ? $metrics['battery'] : [];
    $batteryPercent = it_companion_number($battery['percent'] ?? null, 0, 100);
    if ($batteryPercent !== null && empty($battery['plugged']) && $batteryPercent <= 10) {
        $checks['battery_low'] = [true, 'warning', 'Batería baja', ['value' => $batteryPercent, 'threshold' => 10]];
    }

    foreach ($checks as $key => $check) {
        [$active, $severity, $title, $details] = $check;
        if ($active) {
            it_companion_alert_upsert($pdo, $deviceId, $key, $severity, $title, $details);
        } else {
            it_companion_alert_resolve($pdo, $deviceId, $key);
        }
    }
}

function it_companion_record_event_alert(PDO $pdo, array $device, string $eventType, string $severity, array $event): void
{
    if (!in_array($severity, ['error', 'critical'], true)) {
        return;
    }
    it_companion_alert_upsert(
        $pdo,
        (int) ($device['id'] ?? 0),
        'event:' . $eventType,
        $severity,
        'Evento del companion: ' . $eventType,
        $event
    );
}

function it_companion_maintenance_tick(PDO $pdo): void
{
    $snapshotDays = max(7, min(730, (int) (function_exists('app_env') ? app_env('COMPANION_SNAPSHOT_RETENTION_DAYS', '90') : 90)));
    $eventDays = max(7, min(730, (int) (function_exists('app_env') ? app_env('COMPANION_EVENT_RETENTION_DAYS', '180') : 180)));
    $alertDays = max(30, min(1095, (int) (function_exists('app_env') ? app_env('COMPANION_ALERT_RETENTION_DAYS', '365') : 365)));
    $thresholdSeconds = 180;

    $devices = $pdo->query(
        "SELECT id, last_seen_at, enrolled_at FROM mod_it_companion_devices WHERE status = 'active'"
    )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($devices as $device) {
        $lastContact = strtotime((string) ($device['last_seen_at'] ?: $device['enrolled_at']));
        if ($lastContact !== false && $lastContact < (time() - $thresholdSeconds)) {
            it_companion_alert_upsert(
                $pdo,
                (int) $device['id'],
                'offline',
                'warning',
                'Companion sin contacto',
                ['last_contact' => $device['last_seen_at'] ?: $device['enrolled_at'], 'threshold_seconds' => $thresholdSeconds]
            );
        } else {
            it_companion_alert_resolve($pdo, (int) $device['id'], 'offline');
        }
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $snapshotCutoff = $driver === 'sqlite'
        ? "datetime('now', '-{$snapshotDays} days')"
        : "DATE_SUB(CURRENT_TIMESTAMP, INTERVAL {$snapshotDays} DAY)";
    $eventCutoff = $driver === 'sqlite'
        ? "datetime('now', '-{$eventDays} days')"
        : "DATE_SUB(CURRENT_TIMESTAMP, INTERVAL {$eventDays} DAY)";
    $alertCutoff = $driver === 'sqlite'
        ? "datetime('now', '-{$alertDays} days')"
        : "DATE_SUB(CURRENT_TIMESTAMP, INTERVAL {$alertDays} DAY)";
    $pdo->exec("DELETE FROM mod_it_companion_snapshots WHERE created_at < {$snapshotCutoff}");
    $pdo->exec("DELETE FROM mod_it_companion_events WHERE created_at < {$eventCutoff}");
    $pdo->exec("DELETE FROM mod_it_companion_alerts WHERE status = 'resolved' AND resolved_at < {$alertCutoff}");
}
