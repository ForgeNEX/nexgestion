<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

declare(strict_types=1);

function calendar_table_has_column(PDO $pdo, string $table, string $column): bool
{
    if (function_exists('column_exists')) {
        return column_exists($pdo, strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)), $table, $column);
    }
    static $cache = [];
    $cacheKey = spl_object_id($pdo) . '|' . strtolower($table) . '|' . strtolower($column);
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("PRAGMA table_info(" . preg_replace('/[^a-zA-Z0-9_]/', '', $table) . ")");
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) {
                if (strtolower((string) ($row['name'] ?? '')) === strtolower($column)) {
                    return $cache[$cacheKey] = true;
                }
            }
            return $cache[$cacheKey] = false;
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
              AND table_name = :table_name
              AND column_name = :column_name
        ");
        $stmt->execute([
            ':table_name' => $table,
            ':column_name' => $column,
        ]);
        return $cache[$cacheKey] = ((int) $stmt->fetchColumn() > 0);
    } catch (Throwable $e) {
        return $cache[$cacheKey] = false;
    }
}

function calendar_table_exists(PDO $pdo, string $table): bool
{
    if (function_exists('table_exists')) {
        return table_exists($pdo, strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)), $table);
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table_name LIMIT 1");
            $stmt->execute([':table_name' => $table]);
            return (string) ($stmt->fetchColumn() ?: '') !== '';
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = :table_name
        ");
        $stmt->execute([':table_name' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function calendar_parse_date(?string $value): ?DateTimeImmutable
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }
    $ts = strtotime($raw);
    if ($ts === false) {
        return null;
    }
    return (new DateTimeImmutable())->setTimestamp($ts);
}

function calendar_parse_meeting_meta_description(?string $rawDescription): array
{
    $descriptionRaw = (string) $rawDescription;
    $prefix = '[[MEETING_META]]';
    $pos = mb_strpos($descriptionRaw, $prefix, 0, 'UTF-8');
    if ($pos === false) {
        return [
            'description' => trim($descriptionRaw),
            'meeting_channel' => null,
            'meeting_link' => null,
            'meeting_duration_minutes' => null,
            'legacy_reminder' => null,
        ];
    }

    $description = trim(mb_substr($descriptionRaw, 0, $pos, 'UTF-8'));
    $metaRaw = trim(mb_substr($descriptionRaw, $pos + mb_strlen($prefix, 'UTF-8'), null, 'UTF-8'));
    $decoded = json_decode($metaRaw, true);
    if (!is_array($decoded)) {
        return [
            'description' => trim($descriptionRaw),
            'meeting_channel' => null,
            'meeting_link' => null,
            'meeting_duration_minutes' => null,
            'legacy_reminder' => null,
        ];
    }

    return [
        'description' => $description,
        'meeting_channel' => trim((string) ($decoded['channel'] ?? '')) ?: null,
        'meeting_link' => trim((string) ($decoded['link'] ?? '')) ?: null,
        'meeting_duration_minutes' => (int) ($decoded['duration'] ?? 0) > 0 ? (int) ($decoded['duration'] ?? 0) : null,
        'legacy_reminder' => trim((string) ($decoded['reminder'] ?? '')) ?: null,
    ];
}

function calendar_resolve_user_name(PDO $pdo, int $userId): string
{
    if ($userId <= 0) {
        return '';
    }
    try {
        $stmt = $pdo->prepare('SELECT name FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        return trim((string) ($stmt->fetchColumn() ?: ''));
    } catch (Throwable) {
        return '';
    }
}

function calendar_event_make(
    string $type,
    string $title,
    ?DateTimeImmutable $startAt,
    ?DateTimeImmutable $endAt,
    string $color,
    string $icon,
    string $href,
    array $meta = []
): ?array {
    if (!$startAt) {
        return null;
    }
    $end = $endAt ?? $startAt;
    if ($end < $startAt) {
        $end = $startAt;
    }
    return [
        'type' => $type,
        'source' => 'core',
        'title' => $title,
        'start_at' => $startAt,
        'end_at' => $end,
        'color' => $color,
        'icon' => $icon,
        'href' => $href,
        'meta' => $meta,
    ];
}

function calendar_fetch_core_events(PDO $pdo, DateTimeImmutable $monthStart, DateTimeImmutable $monthEnd, bool $includeActivity = false): array
{
    $events = [];
    $startSql = $monthStart->format('Y-m-d H:i:s');
    $endSql = $monthEnd->format('Y-m-d H:i:s');

    try {
        $stmtTasks = $pdo->prepare("
            SELECT id, title, status, start_at, due_at, client_id, prospect_id, created_by_user_id
            FROM tasks
            WHERE
                (start_at IS NOT NULL AND start_at < :end_at_a AND COALESCE(due_at, start_at) >= :start_at_a)
                OR (start_at IS NULL AND due_at IS NOT NULL AND due_at >= :start_at_b AND due_at < :end_at_b)
            ORDER BY COALESCE(start_at, due_at) ASC, id DESC
        ");
        $stmtTasks->execute([
            ':start_at_a' => $startSql,
            ':end_at_a' => $endSql,
            ':start_at_b' => $startSql,
            ':end_at_b' => $endSql,
        ]);
        foreach ($stmtTasks->fetchAll(PDO::FETCH_ASSOC) as $task) {
            $startAt = calendar_parse_date((string) ($task['start_at'] ?? '')) ?: calendar_parse_date((string) ($task['due_at'] ?? ''));
            $endAt = calendar_parse_date((string) ($task['due_at'] ?? '')) ?: $startAt;
            $status = strtolower(trim((string) ($task['status'] ?? '')));
            $isDone = in_array($status, ['realizada', 'completada'], true);
            $taskEvent = calendar_event_make(
                'task',
                (string) ($task['title'] ?? 'Tarea'),
                $startAt,
                $endAt,
                $isDone ? 'emerald' : 'indigo',
                'fa-check-circle',
                'router.php?view=calendario&action=preview_task&id=' . (int) ($task['id'] ?? 0),
                [
                    'status' => $status,
                    'id' => (int) ($task['id'] ?? 0),
                    'client_id' => isset($task['client_id']) ? (int) $task['client_id'] : 0,
                    'prospect_id' => isset($task['prospect_id']) ? (int) $task['prospect_id'] : 0,
                    'owner_user_id' => isset($task['created_by_user_id']) ? (int) $task['created_by_user_id'] : 0,
                ]
            );
            if (is_array($taskEvent)) {
                $taskEvent['is_draggable'] = true;
                $taskEvent['is_resizable'] = true;
                $events[] = $taskEvent;
            }
        }
    } catch (Throwable $e) {
        error_log('calendar core tasks error: ' . $e->getMessage());
    }

    if ($includeActivity) {
    try {
        $stmtNotes = $pdo->prepare("
            SELECT id, title, created_at, client_id, prospect_id, created_by_user_id
            FROM core_notes
            WHERE created_at >= :start_at AND created_at < :end_at
            ORDER BY created_at ASC, id DESC
        ");
        $stmtNotes->execute([
            ':start_at' => $startSql,
            ':end_at' => $endSql,
        ]);
        foreach ($stmtNotes->fetchAll(PDO::FETCH_ASSOC) as $note) {
            $at = calendar_parse_date((string) ($note['created_at'] ?? ''));
            $events[] = calendar_event_make(
                'note',
                (string) ($note['title'] ?? 'Nota'),
                $at,
                $at,
                'amber',
                'fa-note-sticky',
                'router.php?view=calendario&action=preview_note&id=' . (int) ($note['id'] ?? 0),
                [
                    'id' => (int) ($note['id'] ?? 0),
                    'client_id' => isset($note['client_id']) ? (int) $note['client_id'] : 0,
                    'prospect_id' => isset($note['prospect_id']) ? (int) $note['prospect_id'] : 0,
                    'owner_user_id' => isset($note['created_by_user_id']) ? (int) $note['created_by_user_id'] : 0,
                ]
            );
        }
    } catch (Throwable $e) {
        error_log('calendar core notes error: ' . $e->getMessage());
    }
    }

    if ($includeActivity) {
    try {
        $hasTicketOwner = calendar_table_has_column($pdo, 'mod_tickets', 'created_by_user_id');
        $ownerSelect = $hasTicketOwner ? 'created_by_user_id' : 'NULL AS created_by_user_id';
        $stmtTickets = $pdo->prepare("
            SELECT id, subject, status, created_at, client_id, {$ownerSelect}
            FROM mod_tickets
            WHERE created_at >= :start_at AND created_at < :end_at
            ORDER BY created_at ASC, id DESC
        ");
        $stmtTickets->execute([
            ':start_at' => $startSql,
            ':end_at' => $endSql,
        ]);
        foreach ($stmtTickets->fetchAll(PDO::FETCH_ASSOC) as $ticket) {
            $status = strtolower(trim((string) ($ticket['status'] ?? 'open')));
            $color = $status === 'closed' ? 'slate' : ($status === 'answered_customer' ? 'amber' : 'rose');
            $at = calendar_parse_date((string) ($ticket['created_at'] ?? ''));
            $events[] = calendar_event_make(
                'ticket',
                '#' . (int) ($ticket['id'] ?? 0) . ' ' . (string) ($ticket['subject'] ?? 'Ticket'),
                $at,
                $at,
                $color,
                'fa-ticket',
                'router.php?view=calendario&action=preview_ticket&id=' . (int) ($ticket['id'] ?? 0),
                [
                    'id' => (int) ($ticket['id'] ?? 0),
                    'status' => $status,
                    'client_id' => isset($ticket['client_id']) ? (int) $ticket['client_id'] : 0,
                    'owner_user_id' => isset($ticket['created_by_user_id']) ? (int) $ticket['created_by_user_id'] : 0,
                ]
            );
        }
    } catch (Throwable $e) {
        error_log('calendar core tickets error: ' . $e->getMessage());
    }
    }

    if ($includeActivity) {
    try {
        $stmtLeads = $pdo->prepare("
            SELECT id, name, email, phone, source, status, notes, prospect_type, created_at
            FROM prospects
            WHERE created_at >= :start_at AND created_at < :end_at
            ORDER BY created_at ASC, id DESC
        ");
        $stmtLeads->execute([
            ':start_at' => $startSql,
            ':end_at' => $endSql,
        ]);
        foreach ($stmtLeads->fetchAll(PDO::FETCH_ASSOC) as $lead) {
            $at = calendar_parse_date((string) ($lead['created_at'] ?? ''));
            $events[] = calendar_event_make(
                'lead',
                'Lead: ' . (string) ($lead['name'] ?? 'Prospecto'),
                $at,
                $at,
                'blue',
                'fa-user-plus',
                'router.php?view=calendario&action=preview_prospect&id=' . (int) ($lead['id'] ?? 0)
                ,
                [
                    'id' => (int) ($lead['id'] ?? 0),
                    'name' => (string) ($lead['name'] ?? ''),
                    'email' => (string) ($lead['email'] ?? ''),
                    'phone' => (string) ($lead['phone'] ?? ''),
                    'source' => (string) ($lead['source'] ?? ''),
                    'status' => (string) ($lead['status'] ?? 'nuevo'),
                    'notes' => (string) ($lead['notes'] ?? ''),
                    'prospect_type' => (string) ($lead['prospect_type'] ?? 'persona'),
                    'created_at' => (string) ($lead['created_at'] ?? ''),
                ]
            );
        }
    } catch (Throwable $e) {
        error_log('calendar core leads error: ' . $e->getMessage());
    }
    }

    if ($includeActivity) {
    try {
        $stmtConv = $pdo->prepare("
            SELECT p.id, p.name, p.converted_at, c.id AS client_id, c.name AS client_name
            FROM prospects p
            LEFT JOIN clients c ON c.id = p.converted_client_id
            WHERE p.converted_at IS NOT NULL
              AND p.converted_at >= :start_at
              AND p.converted_at < :end_at
            ORDER BY p.converted_at ASC, p.id DESC
        ");
        $stmtConv->execute([
            ':start_at' => $startSql,
            ':end_at' => $endSql,
        ]);
        foreach ($stmtConv->fetchAll(PDO::FETCH_ASSOC) as $conv) {
            $clientName = trim((string) ($conv['client_name'] ?? ''));
            $clientId = (int) ($conv['client_id'] ?? 0);
            $at = calendar_parse_date((string) ($conv['converted_at'] ?? ''));
            $conversionEvent = calendar_event_make(
                'conversion',
                'Conversión: ' . ($clientName !== '' ? $clientName : (string) ($conv['name'] ?? 'Cliente')),
                $at,
                $at,
                'emerald',
                'fa-handshake',
                $clientId > 0
                    ? ('router.php?view=calendario&action=preview_client&id=' . $clientId)
                    : ('router.php?view=calendario&action=preview_prospect&id=' . (int) ($conv['id'] ?? 0)),
                [
                    'id' => (int) ($conv['id'] ?? 0),
                    'client_id' => $clientId,
                ]
            );
            if (is_array($conversionEvent) && $clientId > 0) {
                $conversionEvent['client_id'] = $clientId;
                $conversionEvent['context'] = 'client';
                $conversionEvent['context_id'] = $clientId;
            }
            $events[] = $conversionEvent;
        }
    } catch (Throwable $e) {
        error_log('calendar core conversions error: ' . $e->getMessage());
    }
    }

    try {
        $hasMeetingChannel = calendar_table_has_column($pdo, 'core_calendar_events', 'meeting_channel');
        $hasMeetingLink = calendar_table_has_column($pdo, 'core_calendar_events', 'meeting_link');
        $hasMeetingDuration = calendar_table_has_column($pdo, 'core_calendar_events', 'meeting_duration_minutes');
        $hasReminderPolicy = calendar_table_has_column($pdo, 'core_calendar_events', 'reminder_policy');
        $hasReminderWindows = calendar_table_has_column($pdo, 'core_calendar_events', 'reminder_windows');
        $hasReminderTargets = calendar_table_has_column($pdo, 'core_calendar_events', 'reminder_targets');
        $hasIcon = calendar_table_has_column($pdo, 'core_calendar_events', 'icon');
        $hasVisibilityScope = calendar_table_has_column($pdo, 'core_calendar_events', 'visibility_scope');
        $iconSelect = $hasIcon ? 'icon' : 'NULL AS icon';
        $visibilityScopeSelect = $hasVisibilityScope ? 'visibility_scope' : "'shared' AS visibility_scope";
        $meetingChannelSelect = $hasMeetingChannel ? 'meeting_channel' : 'NULL AS meeting_channel';
        $meetingLinkSelect = $hasMeetingLink ? 'meeting_link' : 'NULL AS meeting_link';
        $meetingDurationSelect = $hasMeetingDuration ? 'meeting_duration_minutes' : 'NULL AS meeting_duration_minutes';
        $reminderPolicySelect = $hasReminderPolicy ? 'reminder_policy' : "'inherit' AS reminder_policy";
        $reminderWindowsSelect = $hasReminderWindows ? 'reminder_windows' : 'NULL AS reminder_windows';
        $reminderTargetsSelect = $hasReminderTargets ? 'reminder_targets' : 'NULL AS reminder_targets';

        $stmtOwnEvents = $pdo->prepare("
            SELECT
                id, event_type, title, description, location, start_at, end_at, all_day, color, status,
                client_id, prospect_id, owner_user_id, context, context_id, notify_policy,
                {$iconSelect}, {$visibilityScopeSelect},
                {$meetingChannelSelect}, {$meetingLinkSelect}, {$meetingDurationSelect},
                {$reminderPolicySelect}, {$reminderWindowsSelect}, {$reminderTargetsSelect}
            FROM core_calendar_events
            WHERE start_at < :end_at AND end_at >= :start_at
            ORDER BY start_at ASC, id DESC
        ");
        $stmtOwnEvents->execute([
            ':start_at' => $startSql,
            ':end_at' => $endSql,
        ]);
        $ownRows = $stmtOwnEvents->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $eventIds = array_values(array_filter(array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $ownRows)));
        $ownerIds = array_values(array_unique(array_filter(array_map(static fn(array $row): int => (int) ($row['owner_user_id'] ?? 0), $ownRows))));
        $participantsByEvent = [];
        $ownerNames = [];

        if ($eventIds !== []) {
            try {
                $placeholders = implode(',', array_fill(0, count($eventIds), '?'));
                $stmtParticipants = $pdo->prepare('SELECT event_id, user_id FROM core_calendar_event_participants WHERE event_id IN (' . $placeholders . ')');
                $stmtParticipants->execute($eventIds);
                foreach ($stmtParticipants->fetchAll(PDO::FETCH_ASSOC) ?: [] as $participantRow) {
                    $eventId = (int) ($participantRow['event_id'] ?? 0);
                    $userId = (int) ($participantRow['user_id'] ?? 0);
                    if ($eventId > 0 && $userId > 0) {
                        $participantsByEvent[$eventId][] = $userId;
                    }
                }
            } catch (Throwable $e) {
                $participantsByEvent = [];
            }
        }
        if ($ownerIds !== []) {
            try {
                $placeholders = implode(',', array_fill(0, count($ownerIds), '?'));
                $stmtOwners = $pdo->prepare('SELECT id, name FROM users WHERE id IN (' . $placeholders . ')');
                $stmtOwners->execute($ownerIds);
                foreach ($stmtOwners->fetchAll(PDO::FETCH_ASSOC) ?: [] as $ownerRow) {
                    $ownerNames[(int) ($ownerRow['id'] ?? 0)] = trim((string) ($ownerRow['name'] ?? ''));
                }
            } catch (Throwable $e) {
                $ownerNames = [];
            }
        }

        foreach ($ownRows as $row) {
            $eventType = strtolower(trim((string) ($row['event_type'] ?? 'event')));
            if ($eventType === 'reunion') {
                $eventType = 'meeting';
            }
            if ($eventType === '') {
                $eventType = 'event';
            }
            $icon = trim((string) ($row['icon'] ?? ''));
            if ($icon === '') {
                $icon = match ($eventType) {
                'meeting', 'reunion' => 'users',
                'task', 'tarea' => 'check-check',
                'note', 'nota' => 'notebook-pen',
                'booking_block' => 'ban',
                default => 'calendar-days',
                };
            }
            $startAt = calendar_parse_date((string) ($row['start_at'] ?? ''));
            $endAt = calendar_parse_date((string) ($row['end_at'] ?? '')) ?: $startAt;
            $id = (int) ($row['id'] ?? 0);
            $parsedMeetingMeta = calendar_parse_meeting_meta_description((string) ($row['description'] ?? ''));
            $participantIds = array_values(array_unique(array_map('intval', $participantsByEvent[$id] ?? [])));
            $events[] = [
                'id' => 'core_calendar:' . $id,
                'source' => 'core_calendar',
                'type' => $eventType,
                'entity_id' => $id,
                'title' => (string) ($row['title'] ?? 'Evento'),
                'start_at' => $startAt,
                'end_at' => $endAt,
                'all_day' => ((int) ($row['all_day'] ?? 0)) === 1,
                'color' => strtolower(trim((string) ($row['color'] ?? 'indigo'))),
                'icon' => $icon,
                'href' => 'router.php?view=calendario&action=preview_event&id=' . $id,
                'client_id' => isset($row['client_id']) ? (int) $row['client_id'] : 0,
                'prospect_id' => isset($row['prospect_id']) ? (int) $row['prospect_id'] : 0,
                'owner_user_id' => isset($row['owner_user_id']) ? (int) $row['owner_user_id'] : 0,
                'context' => (string) ($row['context'] ?? 'global'),
                'context_id' => isset($row['context_id']) ? (int) $row['context_id'] : 0,
                'is_draggable' => true,
                'is_resizable' => true,
                'permissions' => [
                    'can_view' => true,
                    'can_move' => true,
                    'can_resize' => true,
                    'can_edit' => true,
                ],
                'meta' => [
                    'id' => $id,
                    'description' => (string) ($parsedMeetingMeta['description'] ?? ''),
                    'location' => (string) ($row['location'] ?? ''),
                    'status' => (string) ($row['status'] ?? 'active'),
                    'visibility_scope' => in_array(strtolower(trim((string) ($row['visibility_scope'] ?? 'shared'))), ['shared', 'private'], true)
                        ? strtolower(trim((string) ($row['visibility_scope'] ?? 'shared')))
                        : 'shared',
                    'owner_name' => $ownerNames[(int) ($row['owner_user_id'] ?? 0)] ?? '',
                    'participant_user_ids' => $participantIds,
                    'notify_policy' => (string) ($row['notify_policy'] ?? 'staff_and_clients'),
                    'meeting_channel' => (string) (($row['meeting_channel'] ?? '') ?: ($parsedMeetingMeta['meeting_channel'] ?? '')),
                    'meeting_link' => (string) (($row['meeting_link'] ?? '') ?: ($parsedMeetingMeta['meeting_link'] ?? '')),
                    'meeting_duration_minutes' => (int) (($row['meeting_duration_minutes'] ?? 0) ?: ($parsedMeetingMeta['meeting_duration_minutes'] ?? 0)),
                    'reminder_policy' => (string) ($row['reminder_policy'] ?? 'inherit'),
                    'reminder_windows' => (string) (($row['reminder_windows'] ?? '') ?: ($parsedMeetingMeta['legacy_reminder'] ?? '')),
                    'reminder_targets' => (string) ($row['reminder_targets'] ?? ''),
                    'legacy_reminder' => (string) ($parsedMeetingMeta['legacy_reminder'] ?? ''),
                ],
            ];
        }
    } catch (Throwable $e) {
        error_log('calendar core own events error: ' . $e->getMessage());
    }

    return array_values(array_filter($events, static fn($v) => is_array($v)));
}

function calendar_event_to_canonical(array $event): ?array
{
    $source = strtolower(trim((string) ($event['source'] ?? '')));
    if ($source === '') {
        $source = 'core';
    }

    $type = strtolower(trim((string) ($event['type'] ?? 'event')));
    $title = trim((string) ($event['title'] ?? 'Evento'));
    if ($title === '') {
        $title = 'Evento';
    }

    $startAtRaw = $event['start_at'] ?? null;
    $endAtRaw = $event['end_at'] ?? null;
    $startAt = $startAtRaw instanceof DateTimeImmutable ? $startAtRaw : calendar_parse_date((string) $startAtRaw);
    $endAt = $endAtRaw instanceof DateTimeImmutable ? $endAtRaw : calendar_parse_date((string) $endAtRaw);
    if (!$startAt) {
        return null;
    }
    if (!$endAt || $endAt < $startAt) {
        $endAt = $startAt;
    }

    $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
    $clientId = (int) ($event['client_id'] ?? $meta['client_id'] ?? 0);
    $prospectId = (int) ($event['prospect_id'] ?? $meta['prospect_id'] ?? 0);
    $ownerUserId = (int) ($event['owner_user_id'] ?? $meta['owner_user_id'] ?? 0);
    $eventId = trim((string) ($event['id'] ?? $meta['id'] ?? ''));
    if ($eventId === '') {
        $eventId = $type . ':' . md5($title . '|' . $startAt->format(DATE_ATOM) . '|' . $source);
    }

    $context = trim((string) ($event['context'] ?? ''));
    $contextId = (int) ($event['context_id'] ?? 0);
    if ($context === '') {
        if ($clientId > 0) {
            $context = 'client';
            $contextId = $clientId;
        } elseif ($prospectId > 0) {
            $context = 'prospect';
            $contextId = $prospectId;
        } else {
            $context = 'global';
            $contextId = 0;
        }
    }

    $entityId = (int) ($event['entity_id'] ?? $meta['id'] ?? 0);
    if ($entityId <= 0) {
        $entityId = (int) preg_replace('/\D+/', '', $eventId);
    }

    return [
        'id' => $eventId,
        'source' => $source,
        'type' => $type,
        'entity_type' => $type,
        'entity_id' => $entityId,
        'title' => $title,
        'start_at' => $startAt,
        'end_at' => $endAt,
        'all_day' => (bool) ($event['all_day'] ?? false),
        'timezone' => trim((string) ($event['timezone'] ?? date_default_timezone_get())),
        'status' => trim((string) ($event['status'] ?? ($meta['status'] ?? ''))),
        'color' => strtolower(trim((string) ($event['color'] ?? 'slate'))),
        'icon' => trim((string) ($event['icon'] ?? 'fa-circle')),
        'href' => trim((string) ($event['href'] ?? 'router.php?view=calendario')),
        'context' => $context,
        'context_id' => $contextId,
        'client_id' => $clientId,
        'prospect_id' => $prospectId,
        'owner_user_id' => $ownerUserId,
        'is_draggable' => (bool) ($event['is_draggable'] ?? false),
        'is_resizable' => (bool) ($event['is_resizable'] ?? false),
        'permissions' => is_array($event['permissions'] ?? null) ? $event['permissions'] : [
            'can_view' => true,
            'can_move' => (bool) ($event['is_draggable'] ?? false),
            'can_resize' => (bool) ($event['is_resizable'] ?? false),
            'can_edit' => $source === 'core',
        ],
        'meta' => $meta,
    ];
}

function calendar_event_matches_scope(array $event, string $scope, int $scopeId, array $sources): bool
{
    if (!empty($sources)) {
        $source = strtolower(trim((string) ($event['source'] ?? '')));
        if (!in_array($source, $sources, true)) {
            return false;
        }
    }

    if ($scopeId <= 0 || $scope === 'global') {
        return true;
    }

    if ($scope === 'client') {
        return (int) ($event['client_id'] ?? 0) === $scopeId || (
            (string) ($event['context'] ?? '') === 'client' && (int) ($event['context_id'] ?? 0) === $scopeId
        );
    }

    if ($scope === 'prospect') {
        return (int) ($event['prospect_id'] ?? 0) === $scopeId || (
            (string) ($event['context'] ?? '') === 'prospect' && (int) ($event['context_id'] ?? 0) === $scopeId
        );
    }

    return true;
}

function calendar_event_is_visible_to_user(array $event, int $viewerUserId): bool
{
    if ($viewerUserId <= 0) {
        return false;
    }
    if (strtolower(trim((string) ($event['source'] ?? ''))) !== 'core_calendar') {
        return true;
    }
    $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
    $visibility = strtolower(trim((string) ($meta['visibility_scope'] ?? 'shared')));
    if ($visibility !== 'private') {
        return true;
    }
    if ((int) ($event['owner_user_id'] ?? 0) === $viewerUserId) {
        return true;
    }
    $participantIds = array_map('intval', is_array($meta['participant_user_ids'] ?? null) ? $meta['participant_user_ids'] : []);
    return in_array($viewerUserId, $participantIds, true);
}

function calendar_fetch_events_canonical(
    PDO $pdo,
    mixed $gestor_modulos,
    DateTimeImmutable $rangeStart,
    DateTimeImmutable $rangeEnd,
    ?int $groupId = null,
    array $scopeOptions = []
): array {
    $scope = strtolower(trim((string) ($scopeOptions['scope'] ?? 'global')));
    if (!in_array($scope, ['global', 'client', 'prospect', 'module'], true)) {
        $scope = 'global';
    }
    $scopeId = (int) ($scopeOptions['scope_id'] ?? 0);

    $sourcesRaw = $scopeOptions['sources'] ?? [];
    $sources = [];
    if (is_array($sourcesRaw)) {
        foreach ($sourcesRaw as $src) {
            $value = strtolower(trim((string) $src));
            if ($value !== '') {
                $sources[] = $value;
            }
        }
    }
    $sources = array_values(array_unique($sources));
    $viewerUserId = (int) ($scopeOptions['viewer_user_id'] ?? 0);
    $includeActivity = (bool) ($scopeOptions['include_activity'] ?? false);

    $rawEvents = array_merge(
        calendar_fetch_core_events($pdo, $rangeStart, $rangeEnd, $includeActivity),
        calendar_fetch_external_events($pdo, $gestor_modulos, $rangeStart, $rangeEnd, $groupId)
    );

    $canonical = [];
    foreach ($rawEvents as $event) {
        if (!is_array($event)) {
            continue;
        }
        $normalized = calendar_event_to_canonical($event);
        if (!$normalized) {
            continue;
        }
        if (!calendar_event_matches_scope($normalized, $scope, $scopeId, $sources)) {
            continue;
        }
        if (!calendar_event_is_visible_to_user($normalized, $viewerUserId)) {
            continue;
        }
        $canonical[] = $normalized;
    }

    usort($canonical, static function (array $a, array $b): int {
        /** @var DateTimeImmutable $aStart */
        $aStart = $a['start_at'];
        /** @var DateTimeImmutable $bStart */
        $bStart = $b['start_at'];
        if ($aStart == $bStart) {
            return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
        }
        return $aStart <=> $bStart;
    });

    return $canonical;
}

function calendar_fetch_external_events(PDO $pdo, mixed $gestor_modulos, DateTimeImmutable $monthStart, DateTimeImmutable $monthEnd, ?int $groupId = null): array
{
    if (!is_object($gestor_modulos) || !method_exists($gestor_modulos, 'obtenerMontajes')) {
        return [];
    }

    $events = [];
    try {
        $mounts = $gestor_modulos->obtenerMontajes('calendar.providers', $groupId);
    } catch (Throwable $e) {
        return [];
    }

    foreach ($mounts as $mount) {
        if (!is_array($mount)) {
            continue;
        }
        $path = trim((string) ($mount['path'] ?? ''));
        if ($path === '' || !is_file($path)) {
            continue;
        }
        $calendar_provider_events = [];
        $calendar_provider_context = [
            'month_start' => $monthStart,
            'month_end' => $monthEnd,
            'pdo' => $pdo,
        ];
        try {
            include $path;
        } catch (Throwable $e) {
            continue;
        }
        if (!is_array($calendar_provider_events)) {
            continue;
        }
        foreach ($calendar_provider_events as $evt) {
            if (!is_array($evt)) {
                continue;
            }
            $events[] = $evt;
        }
    }
    return $events;
}
