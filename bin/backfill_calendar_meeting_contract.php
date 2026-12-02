<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo CLI.\n");
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/src/Calendar/calendar_events.php';

$options = getopt('', ['dry-run']);
$dryRun = array_key_exists('dry-run', $options);

$requiredColumns = [
    'meeting_channel',
    'meeting_link',
    'meeting_duration_minutes',
    'reminder_policy',
    'reminder_windows',
    'reminder_targets',
];

$missingColumns = [];
foreach ($requiredColumns as $column) {
    if (!calendar_table_has_column($pdo, 'core_calendar_events', $column)) {
        $missingColumns[] = $column;
    }
}

if ($missingColumns !== []) {
    fwrite(STDERR, json_encode([
        'ok' => false,
        'error' => 'Faltan columnas requeridas en core_calendar_events.',
        'missing_columns' => $missingColumns,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}

$result = [
    'ok' => true,
    'dry_run' => $dryRun,
    'scanned' => 0,
    'updated' => 0,
    'cleaned_description_only' => 0,
    'skipped' => 0,
    'errors' => 0,
];

$stmt = $pdo->prepare("
    SELECT id, event_type, description, meeting_channel, meeting_link, meeting_duration_minutes, reminder_policy, reminder_windows, reminder_targets
    FROM core_calendar_events
    WHERE LOWER(COALESCE(event_type, 'event')) IN ('meeting', 'reunion')
      AND description LIKE :needle
    ORDER BY id ASC
");
$stmt->execute([':needle' => '%[[MEETING_META]]%']);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

try {
    if (!$dryRun) {
        $pdo->beginTransaction();
    }

    $updateStmt = $pdo->prepare("
        UPDATE core_calendar_events
        SET description = :description,
            meeting_channel = :meeting_channel,
            meeting_link = :meeting_link,
            meeting_duration_minutes = :meeting_duration_minutes,
            reminder_policy = :reminder_policy,
            reminder_windows = :reminder_windows,
            reminder_targets = :reminder_targets,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");

    foreach ($rows as $row) {
        $result['scanned']++;
        $eventId = (int) ($row['id'] ?? 0);
        if ($eventId <= 0) {
            $result['skipped']++;
            continue;
        }

        try {
            $parsed = calendar_parse_meeting_meta_description((string) ($row['description'] ?? ''));
            $cleanDescription = (string) ($parsed['description'] ?? '');
            $legacyChannel = trim((string) ($parsed['meeting_channel'] ?? ''));
            $legacyLink = trim((string) ($parsed['meeting_link'] ?? ''));
            $legacyDuration = (int) ($parsed['meeting_duration_minutes'] ?? 0);
            $legacyReminder = trim((string) ($parsed['legacy_reminder'] ?? ''));

            $currentChannel = trim((string) ($row['meeting_channel'] ?? ''));
            $currentLink = trim((string) ($row['meeting_link'] ?? ''));
            $currentDuration = (int) ($row['meeting_duration_minutes'] ?? 0);
            $currentPolicy = strtolower(trim((string) ($row['reminder_policy'] ?? 'inherit')));
            $currentWindows = trim((string) ($row['reminder_windows'] ?? ''));
            $currentTargets = trim((string) ($row['reminder_targets'] ?? ''));

            $nextChannel = $currentChannel !== '' ? $currentChannel : ($legacyChannel !== '' ? $legacyChannel : null);
            $nextLink = $currentLink !== '' ? $currentLink : ($legacyLink !== '' ? $legacyLink : null);
            $nextDuration = $currentDuration > 0 ? $currentDuration : ($legacyDuration > 0 ? $legacyDuration : null);

            $nextPolicy = $currentPolicy;
            $nextWindows = $currentWindows !== '' ? $currentWindows : null;
            $nextTargets = $currentTargets !== '' ? $currentTargets : null;

            if ($legacyReminder !== '' && ($currentPolicy === '' || $currentPolicy === 'inherit') && $currentWindows === '') {
                if (strtolower($legacyReminder) === 'none') {
                    $nextPolicy = 'none';
                    $nextWindows = null;
                    $nextTargets = null;
                } else {
                    $nextPolicy = 'custom';
                    $nextWindows = strtolower($legacyReminder);
                    if ($nextTargets === null) {
                        $nextTargets = 'owner,participants,client_staff';
                    }
                }
            }

            $needsDescriptionCleanup = trim((string) ($row['description'] ?? '')) !== $cleanDescription;
            $needsStructuredFill =
                $nextChannel !== ($currentChannel !== '' ? $currentChannel : null)
                || $nextLink !== ($currentLink !== '' ? $currentLink : null)
                || $nextDuration !== ($currentDuration > 0 ? $currentDuration : null)
                || $nextPolicy !== $currentPolicy
                || ($nextWindows ?? '') !== $currentWindows
                || ($nextTargets ?? '') !== $currentTargets;

            if (!$needsDescriptionCleanup && !$needsStructuredFill) {
                $result['skipped']++;
                continue;
            }

            if (!$dryRun) {
                $updateStmt->execute([
                    ':id' => $eventId,
                    ':description' => $cleanDescription !== '' ? $cleanDescription : null,
                    ':meeting_channel' => $nextChannel,
                    ':meeting_link' => $nextLink,
                    ':meeting_duration_minutes' => $nextDuration,
                    ':reminder_policy' => $nextPolicy !== '' ? $nextPolicy : 'inherit',
                    ':reminder_windows' => $nextWindows,
                    ':reminder_targets' => $nextTargets,
                ]);
            }

            if ($needsStructuredFill) {
                $result['updated']++;
            } elseif ($needsDescriptionCleanup) {
                $result['cleaned_description_only']++;
            }
        } catch (Throwable $e) {
            $result['errors']++;
        }
    }

    if ($dryRun && $pdo->inTransaction()) {
        $pdo->rollBack();
    } elseif (!$dryRun && $pdo->inTransaction()) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
        'dry_run' => $dryRun,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
