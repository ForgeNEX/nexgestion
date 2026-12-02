<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/companion.php';

return static function (PDO $pdo, array $context): array {
    $operation = (string) ($context['operation'] ?? '');
    $payload = is_array($context['payload'] ?? null) ? $context['payload'] : [];
    $config = it_companion_config();

    if (strlen((string) ($context['raw_body'] ?? '')) > 524288) {
        return it_companion_error('Payload demasiado grande', 413);
    }
    if ($operation !== 'config' && (int) ($payload['protocol_version'] ?? 0) !== (int) $config['protocol_version']) {
        return it_companion_error('Versión de protocolo no soportada', 426);
    }

    if ($operation === 'enroll') {
        $pairingCode = it_companion_text($payload['pairing_code'] ?? null, 180);
        if ($pairingCode === null) {
            return it_companion_error('pairing_code requerido');
        }
        $identity = it_companion_identity_fields($payload);
        $pairingStmt = $pdo->prepare(
            'SELECT * FROM mod_it_companion_pairings
             WHERE pairing_hash = :pairing_hash AND used_at IS NULL
             LIMIT 1'
        );
        $pairingStmt->execute([':pairing_hash' => hash('sha256', $pairingCode)]);
        $pairing = $pairingStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($pairing) || strtotime((string) $pairing['expires_at']) < time()) {
            return it_companion_error('Código de emparejamiento inválido o caducado', 401);
        }

        try {
            $pdo->beginTransaction();
            $token = it_companion_device_token();
            $existingStmt = $pdo->prepare(
                'SELECT id, status FROM mod_it_companion_devices WHERE asset_id = :asset_id LIMIT 1'
            );
            $existingStmt->execute([':asset_id' => (int) $pairing['asset_id']]);
            $existingDevice = $existingStmt->fetch(PDO::FETCH_ASSOC);
            $identityParams = array_combine(
                array_map(static fn (string $key): string => ':' . $key, array_keys($identity)),
                array_values($identity)
            );
            if (is_array($existingDevice) && (string) ($existingDevice['status'] ?? '') === 'active') {
                throw new RuntimeException('El activo ya tiene un companion activo');
            }
            if (is_array($existingDevice)) {
                $deviceStmt = $pdo->prepare(
                    'UPDATE mod_it_companion_devices SET
                        client_id = :client_id, device_token_hash = :token_hash,
                        hostname = :hostname, device_name = :device_name, os_name = :os_name,
                        os_version = :os_version, architecture = :architecture, cpu_model = :cpu_model,
                        cpu_cores = :cpu_cores, ram_total_gb = :ram_total_gb, serial_number = :serial_number,
                        mac_address = :mac_address, agent_version = :agent_version, status = :active,
                        revoked_at = NULL, rotated_at = CURRENT_TIMESTAMP, last_seen_at = NULL,
                        last_inventory_at = NULL, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND status = :revoked'
                );
                $deviceStmt->execute([
                    ':client_id' => (int) $pairing['client_id'],
                    ':token_hash' => it_companion_token_hash($token),
                    ...$identityParams,
                    ':active' => 'active', ':revoked' => 'revoked',
                    ':id' => (int) $existingDevice['id'],
                ]);
                if ($deviceStmt->rowCount() !== 1) {
                    throw new RuntimeException('El dispositivo no pudo rotarse');
                }
                $deviceId = (int) $existingDevice['id'];
            } else {
                $deviceStmt = $pdo->prepare(
                    'INSERT INTO mod_it_companion_devices
                        (client_id, asset_id, device_token_hash, hostname, device_name, os_name, os_version,
                         architecture, cpu_model, cpu_cores, ram_total_gb, serial_number, mac_address, agent_version)
                     VALUES
                        (:client_id, :asset_id, :token_hash, :hostname, :device_name, :os_name, :os_version,
                         :architecture, :cpu_model, :cpu_cores, :ram_total_gb, :serial_number, :mac_address, :agent_version)'
                );
                $deviceStmt->execute([
                    ':client_id' => (int) $pairing['client_id'],
                    ':asset_id' => (int) $pairing['asset_id'],
                    ':token_hash' => it_companion_token_hash($token),
                    ...$identityParams,
                ]);
                $deviceId = (int) $pdo->lastInsertId();
            }
            $usedStmt = $pdo->prepare(
                'UPDATE mod_it_companion_pairings SET used_at = CURRENT_TIMESTAMP WHERE id = :id AND used_at IS NULL'
            );
            $usedStmt->execute([':id' => (int) $pairing['id']]);
            if ($usedStmt->rowCount() !== 1) {
                throw new RuntimeException('Pairing ya utilizado');
            }
            $device = [
                'id' => $deviceId,
                'client_id' => (int) $pairing['client_id'],
                'asset_id' => (int) $pairing['asset_id'],
            ];
            it_companion_sync_asset_system($pdo, $device, $identity);
            $pdo->commit();
            return [
                'device_id' => $deviceId,
                'asset_id' => (int) $pairing['asset_id'],
                'device_token' => $token,
                'config' => $config,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return it_companion_error('No se pudo completar el emparejamiento', 409);
        }
    }

    $device = it_companion_authenticate($pdo);
    if (isset($device['_error'])) {
        return $device;
    }

    if ($operation === 'config') {
        it_companion_update_seen($pdo, $device, $payload);
        return ['device_id' => (int) $device['id'], 'config' => $config];
    }

    if ($operation === 'heartbeat') {
        it_companion_update_seen($pdo, $device, $payload);
        return ['device_id' => (int) $device['id'], 'server_time' => date('c'), 'config' => $config];
    }

    if ($operation === 'identity') {
        $identity = it_companion_identity_fields($payload);
        it_companion_update_identity($pdo, (int) $device['id'], $identity);
        it_companion_update_seen($pdo, $device, $payload);
        it_companion_sync_asset_system($pdo, $device, $identity);
        return ['device_id' => (int) $device['id'], 'updated' => true];
    }

    if ($operation === 'telemetry') {
        $metrics = is_array($payload['metrics'] ?? null) ? $payload['metrics'] : $payload;
        $cpu = it_companion_number($metrics['cpu_percent'] ?? $metrics['cpu_usage'] ?? null, 0, 100);
        $memory = it_companion_number($metrics['memory_percent'] ?? $metrics['ram_percent'] ?? null, 0, 100);
        $memoryUsed = it_companion_number($metrics['memory_used_gb'] ?? null, 0, 65536);
        $uptime = isset($metrics['uptime_seconds']) && is_numeric($metrics['uptime_seconds'])
            ? max(0, min(PHP_INT_MAX, (int) $metrics['uptime_seconds'])) : null;
        $disks = is_array($metrics['disks'] ?? null) ? array_slice($metrics['disks'], 0, 50) : [];
        $rawProcesses = $metrics['processes'] ?? $metrics['top_processes'] ?? [];
        $processes = is_array($rawProcesses) ? array_slice($rawProcesses, 0, 50) : [];
        $network = is_array($metrics['network'] ?? null) ? $metrics['network'] : [];
        $battery = is_array($metrics['battery'] ?? null) ? $metrics['battery'] : [];
        $localIp = it_companion_text($metrics['local_ip'] ?? $metrics['ip_address'] ?? null, 80);
        $collectedAt = it_companion_collected_at($payload['collected_at'] ?? null);
        $stmt = $pdo->prepare(
            'INSERT INTO mod_it_companion_snapshots
             (device_id, cpu_percent, memory_percent, memory_used_gb, uptime_seconds, disks_json,
              processes_json, network_json, battery_json, connections_count, local_ip, collected_at)
             VALUES (:device_id, :cpu, :memory, :memory_used, :uptime, :disks, :processes, :network,
                     :battery, :connections, :local_ip, :collected_at)'
        );
        $stmt->execute([
            ':device_id' => (int) $device['id'], ':cpu' => $cpu, ':memory' => $memory,
            ':memory_used' => $memoryUsed, ':uptime' => $uptime,
            ':disks' => it_companion_json($disks), ':processes' => it_companion_json($processes),
            ':network' => it_companion_json($network), ':battery' => it_companion_json($battery),
            ':connections' => isset($metrics['connections_count']) && is_numeric($metrics['connections_count'])
                ? max(0, (int) $metrics['connections_count']) : null,
            ':local_ip' => $localIp, ':collected_at' => $collectedAt,
        ]);
        it_companion_check_telemetry_alerts($pdo, $device, $metrics);
        it_companion_update_seen($pdo, $device, $payload);
        return ['device_id' => (int) $device['id'], 'snapshot_id' => (int) $pdo->lastInsertId()];
    }

    if ($operation === 'inventory') {
        $max = (int) $config['max_inventory_items'];
        $services = is_array($payload['services'] ?? null) ? array_slice($payload['services'], 0, $max) : [];
        $rawSoftware = $payload['software'] ?? $payload['installed_software'] ?? [];
        $rawStartup = $payload['startup'] ?? $payload['startup_programs'] ?? [];
        $software = is_array($rawSoftware) ? array_slice($rawSoftware, 0, $max) : [];
        $startup = is_array($rawStartup) ? array_slice($rawStartup, 0, $max) : [];
        $inventory = ['services' => $services, 'software' => $software, 'startup' => $startup];
        $hash = hash('sha256', it_companion_json($inventory));
        $find = $pdo->prepare('SELECT id FROM mod_it_companion_inventory WHERE device_id = :device_id LIMIT 1');
        $find->execute([':device_id' => (int) $device['id']]);
        $inventoryId = $find->fetchColumn();
        $values = [
            ':services' => it_companion_json($services), ':software' => it_companion_json($software),
            ':startup' => it_companion_json($startup), ':services_count' => count($services),
            ':software_count' => count($software), ':startup_count' => count($startup),
            ':hash' => $hash, ':collected_at' => it_companion_collected_at($payload['collected_at'] ?? null),
        ];
        if ($inventoryId !== false) {
            $stmt = $pdo->prepare(
                'UPDATE mod_it_companion_inventory SET services_json = :services, software_json = :software,
                 startup_json = :startup, services_count = :services_count, software_count = :software_count,
                 startup_count = :startup_count, payload_hash = :hash, collected_at = :collected_at,
                 updated_at = CURRENT_TIMESTAMP WHERE device_id = :device_id'
            );
            $values[':device_id'] = (int) $device['id'];
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO mod_it_companion_inventory
                 (device_id, services_json, software_json, startup_json, services_count, software_count,
                  startup_count, payload_hash, collected_at)
                 VALUES (:device_id, :services, :software, :startup, :services_count, :software_count,
                         :startup_count, :hash, :collected_at)'
            );
            $values[':device_id'] = (int) $device['id'];
        }
        $stmt->execute($values);
        $seen = $pdo->prepare(
            'UPDATE mod_it_companion_devices SET last_inventory_at = CURRENT_TIMESTAMP,
             last_seen_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $seen->execute([':id' => (int) $device['id']]);
        return ['device_id' => (int) $device['id'], 'inventory_id' => (int) ($inventoryId ?: $pdo->lastInsertId()), 'payload_hash' => $hash];
    }

    if ($operation === 'events') {
        $events = is_array($payload['events'] ?? null) ? $payload['events'] : [$payload];
        $events = array_slice($events, 0, (int) $config['max_events_per_request']);
        $stmt = $pdo->prepare(
            'INSERT INTO mod_it_companion_events (device_id, event_type, severity, event_json, occurred_at)
             VALUES (:device_id, :event_type, :severity, :event_json, :occurred_at)'
        );
        $count = 0;
        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }
            $eventType = it_companion_text($event['event_type'] ?? $event['type'] ?? null, 80);
            if ($eventType === null || !preg_match('/^[a-zA-Z0-9_.:-]+$/', $eventType)) {
                continue;
            }
            $severity = strtolower((string) ($event['severity'] ?? 'info'));
            if (!in_array($severity, ['info', 'warning', 'error', 'critical'], true)) {
                $severity = 'info';
            }
            $stmt->execute([
                ':device_id' => (int) $device['id'], ':event_type' => $eventType,
                ':severity' => $severity, ':event_json' => it_companion_json($event),
                ':occurred_at' => it_companion_collected_at($event['occurred_at'] ?? $event['timestamp'] ?? null),
            ]);
            it_companion_record_event_alert($pdo, $device, $eventType, $severity, $event);
            $count++;
        }
        it_companion_update_seen($pdo, $device, $payload);
        return ['device_id' => (int) $device['id'], 'stored' => $count];
    }

    return it_companion_error('Operación de companion no implementada', 404);
};
