<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

if (!function_exists('servicios_recurrentes_days_left')) {
    function servicios_recurrentes_days_left(?string $expiresAt): ?int
    {
        $value = trim((string) $expiresAt);
        if ($value === '') {
            return null;
        }
        $expTs = strtotime(substr($value, 0, 10));
        $todayTs = strtotime(date('Y-m-d'));
        if ($expTs === false || $todayTs === false) {
            return null;
        }
        return (int) floor(($expTs - $todayTs) / 86400);
    }
}

if (!function_exists('servicios_recurrentes_progress_data')) {
    function servicios_recurrentes_progress_data(?string $purchasedAt, ?string $expiresAt): array
    {
        $purchaseTs = strtotime(substr(trim((string) $purchasedAt), 0, 10));
        $expiryTs = strtotime(substr(trim((string) $expiresAt), 0, 10));
        $todayTs = strtotime(date('Y-m-d'));
        if ($expiryTs === false || $todayTs === false) {
            return [
                'percent' => 0,
                'display_percent' => 0,
                'remaining_percent' => 0,
                'tone' => 'bg-slate-300',
                'track' => 'bg-slate-100',
                'dot' => 'bg-slate-400',
                'label' => 'Sin progreso calculable',
                'caption' => 'Sin ciclo válido',
            ];
        }

        $duration = null;
        $elapsed = null;
        if ($purchaseTs !== false && $expiryTs > $purchaseTs) {
            $duration = max(1, $expiryTs - $purchaseTs);
            $elapsed = max(0, min($duration, $todayTs - $purchaseTs));
        }

        $daysLeft = servicios_recurrentes_days_left((string) $expiresAt);
        if ($duration !== null && $elapsed !== null) {
            $percent = (int) round(($elapsed / $duration) * 100);
        } else {
            $fallbackWindowDays = 30;
            $remainingDays = $daysLeft ?? 0;
            $percent = (int) round(((max(0, $fallbackWindowDays - $remainingDays)) / $fallbackWindowDays) * 100);
        }

        $remainingPercent = max(0, 100 - $percent);
        $tone = 'bg-emerald-500';
        $track = 'bg-emerald-100';
        $dot = 'bg-emerald-600';
        if ($daysLeft !== null && $daysLeft < 0) {
            $tone = 'bg-red-500';
            $track = 'bg-red-100';
            $dot = 'bg-red-600';
        } elseif ($daysLeft !== null && $daysLeft <= 7) {
            $tone = 'bg-amber-500';
            $track = 'bg-amber-100';
            $dot = 'bg-amber-600';
        } elseif ($daysLeft !== null && $daysLeft <= 30) {
            $tone = 'bg-sky-500';
            $track = 'bg-sky-100';
            $dot = 'bg-sky-600';
        }

        $percent = max(0, min(100, $percent));
        $displayPercent = $percent;
        if ($percent > 0 && $percent < 10) {
            $displayPercent = 10;
        }
        if (($daysLeft ?? 0) < 0) {
            $displayPercent = 100;
        }

        return [
            'percent' => $percent,
            'display_percent' => $displayPercent,
            'remaining_percent' => $remainingPercent,
            'tone' => $tone,
            'track' => $track,
            'dot' => $dot,
            'label' => $daysLeft === null
                ? 'Sin vencimiento válido'
                : ($daysLeft < 0 ? ('Vencido hace ' . abs($daysLeft) . 'd') : ('Quedan ' . $daysLeft . 'd')),
            'caption' => $daysLeft === null
                ? '0%'
                : ($daysLeft < 0 ? '100% vencido' : ($percent . '% consumido')),
        ];
    }
}

if (!function_exists('servicios_recurrentes_visual_status')) {
    function servicios_recurrentes_visual_status(array $service, int $warningDays): array
    {
        $storedStatus = strtolower(trim((string) ($service['status'] ?? 'activo')));
        $daysLeft = servicios_recurrentes_days_left((string) ($service['expires_at'] ?? ''));

        if ($storedStatus === 'cancelado') {
            return [
                'code' => 'cancelado',
                'class' => 'bg-slate-500/10 text-slate-600 border-slate-400/30',
                'text' => 'Cancelado',
                'days_left' => $daysLeft,
            ];
        }
        if ($daysLeft !== null && $daysLeft < 0) {
            return [
                'code' => 'vencido',
                'class' => 'bg-red-500/10 text-red-700 border-red-500/30',
                'text' => 'Vencido ' . abs((int) $daysLeft) . 'd',
                'days_left' => $daysLeft,
            ];
        }
        if ($daysLeft !== null && $daysLeft <= $warningDays) {
            return [
                'code' => 'por_vencer',
                'class' => 'bg-amber-500/10 text-amber-700 border-amber-500/30',
                'text' => 'Vence en ' . (int) $daysLeft . 'd',
                'days_left' => $daysLeft,
            ];
        }
        return [
            'code' => 'activo',
            'class' => 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30',
            'text' => 'Activo',
            'days_left' => $daysLeft,
        ];
    }
}

if (!function_exists('servicios_recurrentes_log_event')) {
    function servicios_recurrentes_log_event(PDO $pdo, int $serviceId, string $eventType, array $payload = [], ?int $userId = null): void
    {
        if ($serviceId <= 0 || trim($eventType) === '') {
            return;
        }

        $jsonPayload = null;
        if ($payload !== []) {
            $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($encoded) && $encoded !== '') {
                $jsonPayload = $encoded;
            }
        }

        try {
            $stmt = $pdo->prepare('
                INSERT INTO recurrent_service_history (
                    service_id,
                    event_type,
                    payload_json,
                    changed_by,
                    created_at
                ) VALUES (
                    :service_id,
                    :event_type,
                    :payload_json,
                    :changed_by,
                    CURRENT_TIMESTAMP
                )
            ');
            $stmt->execute([
                ':service_id' => $serviceId,
                ':event_type' => mb_substr(trim($eventType), 0, 80, 'UTF-8'),
                ':payload_json' => $jsonPayload,
                ':changed_by' => $userId && $userId > 0 ? $userId : null,
            ]);
        } catch (Throwable $e) {
            error_log('servicios_recurrentes_log_event: ' . $e->getMessage());
        }
    }
}

if (!function_exists('servicios_recurrentes_history_meta')) {
    function servicios_recurrentes_history_meta(array $row): array
    {
        $eventType = strtolower(trim((string) ($row['event_type'] ?? 'update')));
        $payload = [];
        $payloadRaw = trim((string) ($row['payload_json'] ?? ''));
        if ($payloadRaw !== '') {
            $decoded = json_decode($payloadRaw, true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $meta = [
            'title' => 'Actualización del servicio',
            'class' => 'bg-slate-500/10 text-slate-700 border-slate-400/30',
            'detail' => '',
            'payload' => $payload,
        ];

        if ($eventType === 'created') {
            $meta['title'] = 'Servicio creado';
            $meta['class'] = 'bg-sky-500/10 text-sky-700 border-sky-500/30';
        } elseif ($eventType === 'renewed') {
            $meta['title'] = 'Servicio renovado';
            $meta['class'] = 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30';
            $from = trim((string) ($payload['old_expires_at'] ?? ''));
            $to = trim((string) ($payload['new_expires_at'] ?? ''));
            if ($from !== '' && $to !== '') {
                $meta['detail'] = 'Vencimiento: ' . $from . ' → ' . $to;
            }
        } elseif ($eventType === 'status_changed') {
            $meta['title'] = 'Cambio de estado';
            $meta['class'] = 'bg-amber-500/10 text-amber-700 border-amber-500/30';
            $from = trim((string) ($payload['old_status'] ?? ''));
            $to = trim((string) ($payload['new_status'] ?? ''));
            if ($from !== '' || $to !== '') {
                $meta['detail'] = 'Estado: ' . ($from !== '' ? $from : 'desconocido') . ' → ' . ($to !== '' ? $to : 'desconocido');
            }
        } elseif ($eventType === 'updated') {
            $meta['title'] = 'Servicio editado';
            $meta['class'] = 'bg-violet-500/10 text-violet-700 border-violet-500/30';
            $changes = [];
            foreach ((array) ($payload['changed_fields'] ?? []) as $field) {
                $fieldName = trim((string) $field);
                if ($fieldName !== '') {
                    $changes[] = $fieldName;
                }
            }
            if ($changes !== []) {
                $meta['detail'] = 'Campos: ' . implode(', ', array_slice($changes, 0, 5));
            }
        }

        return $meta;
    }
}

if (!function_exists('servicios_recurrentes_warning_days')) {
    function servicios_recurrentes_warning_days(PDO $pdo): int
    {
        $warningDays = 30;
        try {
            $stmt = $pdo->prepare("
                SELECT setting_value
                FROM module_settings
                WHERE module_slug = 'servicios_recurrentes'
                  AND setting_key = 'warning_days'
                LIMIT 1
            ");
            $stmt->execute();
            $value = $stmt->fetchColumn();
            if ($value !== false) {
                $warningDays = max(1, (int) $value);
            }
        } catch (Throwable) {
        }

        return $warningDays;
    }
}

if (!function_exists('servicios_recurrentes_agent_list')) {
    function servicios_recurrentes_agent_list(PDO $pdo, array $filters = [], int $limit = 25): array
    {
        $warningDays = servicios_recurrentes_warning_days($pdo);
        $limit = max(1, min(100, $limit));
        $where = [];
        $params = [];

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status !== '') {
            $where[] = 'LOWER(COALESCE(s.status, "activo")) = :status';
            $params[':status'] = $status;
        }

        $clientId = max(0, (int) ($filters['client_id'] ?? 0));
        if ($clientId > 0) {
            $where[] = 's.client_id = :client_id';
            $params[':client_id'] = $clientId;
        }

        $categoryId = max(0, (int) ($filters['category_id'] ?? 0));
        if ($categoryId > 0) {
            $where[] = 's.category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }

        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $where[] = '(
                LOWER(COALESCE(s.service_name, "")) LIKE :q
                OR LOWER(COALESCE(c.name, "")) LIKE :q
                OR LOWER(COALESCE(cat.name, "")) LIKE :q
            )';
            $params[':q'] = '%' . mb_strtolower($query, 'UTF-8') . '%';
        }

        $sql = '
            SELECT
                s.*,
                c.name AS client_name,
                cat.name AS category_name
            FROM recurrent_services s
            INNER JOIN clients c ON c.id = s.client_id
            LEFT JOIN recurrent_service_categories cat ON cat.id = s.category_id
        ';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY s.expires_at ASC, s.id DESC LIMIT ' . $limit;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_values(array_map(static function (array $row) use ($warningDays): array {
            $statusData = servicios_recurrentes_visual_status($row, $warningDays);
            $progress = servicios_recurrentes_progress_data(
                (string) ($row['purchased_at'] ?? ''),
                (string) ($row['expires_at'] ?? '')
            );

            return [
                'id' => (int) ($row['id'] ?? 0),
                'client_id' => (int) ($row['client_id'] ?? 0),
                'client_name' => (string) ($row['client_name'] ?? ''),
                'category_id' => (int) ($row['category_id'] ?? 0),
                'category_name' => (string) ($row['category_name'] ?? ''),
                'service_name' => (string) ($row['service_name'] ?? ''),
                'status' => (string) ($row['status'] ?? 'activo'),
                'visual_status' => $statusData,
                'price' => isset($row['price']) ? (float) $row['price'] : null,
                'currency' => 'EUR',
                'purchased_at' => (string) ($row['purchased_at'] ?? ''),
                'expires_at' => (string) ($row['expires_at'] ?? ''),
                'cycle_days' => (int) ($row['cycle_days'] ?? 0),
                'days_left' => $statusData['days_left'] ?? null,
                'progress' => $progress,
                'notes' => (string) ($row['notes'] ?? ''),
                'canonical_url' => '/api/v1/agent/modules/servicios_recurrentes/records/' . (int) ($row['id'] ?? 0) . '?model=recurrent_service',
                'preview_url' => '/router.php?view=servicios_panel',
                'ui_visible_in' => ['servicios_panel', 'clientes', 'dashboard'],
            ];
        }, $rows));
    }
}

if (!function_exists('servicios_recurrentes_agent_read')) {
    function servicios_recurrentes_agent_read(PDO $pdo, int $serviceId): ?array
    {
        if ($serviceId <= 0) {
            return null;
        }

        $warningDays = servicios_recurrentes_warning_days($pdo);
        $stmt = $pdo->prepare('
            SELECT
                s.*,
                c.name AS client_name,
                cat.name AS category_name
            FROM recurrent_services s
            INNER JOIN clients c ON c.id = s.client_id
            LEFT JOIN recurrent_service_categories cat ON cat.id = s.category_id
            WHERE s.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $serviceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $historyStmt = $pdo->prepare('
            SELECT h.*, u.nombre AS user_name
            FROM recurrent_service_history h
            LEFT JOIN users u ON u.id = h.changed_by
            WHERE h.service_id = :service_id
            ORDER BY h.created_at DESC, h.id DESC
            LIMIT 10
        ');
        $historyStmt->execute([':service_id' => $serviceId]);
        $historyRows = $historyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $statusData = servicios_recurrentes_visual_status($row, $warningDays);
        $progress = servicios_recurrentes_progress_data(
            (string) ($row['purchased_at'] ?? ''),
            (string) ($row['expires_at'] ?? '')
        );

        return [
            'id' => (int) ($row['id'] ?? 0),
            'client' => [
                'id' => (int) ($row['client_id'] ?? 0),
                'name' => (string) ($row['client_name'] ?? ''),
                'preview_url' => '/router.php?view=clientes',
            ],
            'category' => [
                'id' => (int) ($row['category_id'] ?? 0),
                'name' => (string) ($row['category_name'] ?? ''),
            ],
            'service_name' => (string) ($row['service_name'] ?? ''),
            'status' => (string) ($row['status'] ?? 'activo'),
            'visual_status' => $statusData,
            'price' => isset($row['price']) ? (float) $row['price'] : null,
            'currency' => 'EUR',
            'purchased_at' => (string) ($row['purchased_at'] ?? ''),
            'expires_at' => (string) ($row['expires_at'] ?? ''),
            'cycle_days' => (int) ($row['cycle_days'] ?? 0),
            'days_left' => $statusData['days_left'] ?? null,
            'progress' => $progress,
            'notes' => (string) ($row['notes'] ?? ''),
            'history' => array_values(array_map(static function (array $historyRow): array {
                $meta = servicios_recurrentes_history_meta($historyRow);
                return [
                    'id' => (int) ($historyRow['id'] ?? 0),
                    'event_type' => (string) ($historyRow['event_type'] ?? ''),
                    'title' => (string) ($meta['title'] ?? ''),
                    'detail' => (string) ($meta['detail'] ?? ''),
                    'changed_by' => (int) ($historyRow['changed_by'] ?? 0),
                    'changed_by_name' => (string) ($historyRow['user_name'] ?? ''),
                    'created_at' => (string) ($historyRow['created_at'] ?? ''),
                    'payload' => (array) ($meta['payload'] ?? []),
                ];
            }, $historyRows)),
            'canonical_url' => '/api/v1/agent/modules/servicios_recurrentes/records/' . $serviceId . '?model=recurrent_service',
            'preview_url' => '/router.php?view=servicios_panel',
            'ui_visible_in' => ['servicios_panel', 'clientes', 'dashboard'],
        ];
    }
}
