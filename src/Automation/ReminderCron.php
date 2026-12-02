<?php
declare(strict_types=1);

namespace App\Automation;

use DateTimeImmutable;
use PDO;

require_once __DIR__ . '/../Mail/smtp_mailer.php';
require_once __DIR__ . '/../Mail/system_mail_template.php';
require_once __DIR__ . '/../../helpers.php';

final class ReminderCron
{
    private const MEETING_META_PREFIX = '[[MEETING_META]]';
    /** @var array<string, bool> */
    private array $columnExistsCache = [];

    public function __construct(private PDO $pdo) {}

    public function runCycle(int $taskLimit = 300, int $eventLimit = 300): array
    {
        if (!function_exists('core_notify')) {
            return ['tasks_scanned' => 0, 'events_scanned' => 0, 'emitted' => 0, 'emails_sent' => 0, 'enabled' => false];
        }

        $taskWindows = $this->parseDurationList((string) app_env('TASK_REMINDER_WINDOWS', '1d,1h'));
        $taskEmailWindows = $this->parseDurationList((string) app_env('TASK_REMINDER_EMAIL_WINDOWS', '1d,1h'));
        $taskTargets = $this->parseTargetList((string) app_env('TASK_REMINDER_TARGETS', 'assignees'));
        $now = new DateTimeImmutable('now');
        $taskScanned = 0;
        $eventScanned = 0;
        $emitted = 0;
        $emailsSent = 0;

        if (((string) app_env('TASK_REMINDER_ENABLED', '1')) === '1' && $taskWindows !== []) {
            $taskResult = $this->processTasks($now, $taskWindows, $taskEmailWindows, $taskTargets, max(1, $taskLimit));
            $taskScanned += $taskResult['scanned'];
            $emitted += $taskResult['emitted'];
            $emailsSent += $this->sendTaskReminderDigestEmails($taskResult['email_digests']);
        }

        if (((string) app_env('CALENDAR_REMINDER_ENABLED', '1')) === '1') {
            $eventTargets = $this->parseTargetList((string) app_env('CALENDAR_REMINDER_TARGETS', 'owner,participants,client_staff,guest,booking_staff'), ['owner', 'participants', 'client_staff', 'guest', 'booking_staff']);
            $eventResult = $this->processMeetings($now, $eventTargets, max(1, $eventLimit));
            $eventScanned += $eventResult['scanned'];
            $emitted += $eventResult['emitted'];
        }

        return [
            'tasks_scanned' => $taskScanned,
            'events_scanned' => $eventScanned,
            'emitted' => $emitted,
            'emails_sent' => $emailsSent,
            'enabled' => true,
        ];
    }

    private function processTasks(DateTimeImmutable $now, array $defaultWindows, array $emailWindows, array $defaultTargets, int $limit): array
    {
        $scanned = 0;
        $emitted = 0;
        $emailDigests = [];
        $maxMinutes = max(array_keys($defaultWindows));
        $until = $now->modify('+' . $maxMinutes . ' minutes');
        if (!$until) {
            return ['scanned' => 0, 'emitted' => 0, 'email_digests' => []];
        }

        $policySelect = $this->columnExists('tasks', 'reminder_policy') ? 't.reminder_policy' : "'inherit' AS reminder_policy";
        $windowsSelect = $this->columnExists('tasks', 'reminder_windows') ? 't.reminder_windows' : 'NULL AS reminder_windows';
        $targetsSelect = $this->columnExists('tasks', 'reminder_targets') ? 't.reminder_targets' : 'NULL AS reminder_targets';

        $stmt = $this->pdo->prepare("
            SELECT
                t.id,
                t.title,
                t.due_at,
                t.client_id,
                t.prospect_id,
                t.created_by_user_id,
                t.status,
                {$policySelect},
                {$windowsSelect},
                {$targetsSelect}
            FROM tasks t
            WHERE t.due_at IS NOT NULL
              AND t.due_at > :now_at
              AND t.due_at <= :until_at
              AND LOWER(COALESCE(t.status, '')) NOT IN ('completada', 'realizada')
            ORDER BY due_at ASC, id ASC
            LIMIT :task_limit
        ");
        $stmt->bindValue(':now_at', $now->format('Y-m-d H:i:s'));
        $stmt->bindValue(':until_at', $until->format('Y-m-d H:i:s'));
        $stmt->bindValue(':task_limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $scanned++;
            $taskId = (int) ($row['id'] ?? 0);
            $dueAt = $this->parseDateTime((string) ($row['due_at'] ?? ''));
            if ($taskId <= 0 || !$dueAt || $dueAt <= $now) {
                continue;
            }

            $policy = strtolower(trim((string) ($row['reminder_policy'] ?? 'inherit')));
            if ($policy === 'none') {
                continue;
            }
            $taskWindows = $this->resolveTaskWindows($policy, (string) ($row['reminder_windows'] ?? ''), $defaultWindows);
            if ($taskWindows === []) {
                continue;
            }
            $taskTargets = $this->resolveTaskTargets($policy, (string) ($row['reminder_targets'] ?? ''), $defaultTargets);
            if ($taskTargets === []) {
                continue;
            }

            $minutesLeft = (int) floor(($dueAt->getTimestamp() - $now->getTimestamp()) / 60);
            $acquiredWindows = [];
            foreach ($taskWindows as $windowMinutes => $windowLabel) {
                if ($minutesLeft < 0 || $minutesLeft > $windowMinutes) {
                    continue;
                }
                $windowRevision = $windowLabel . ':' . $dueAt->format('YmdHis');
                if (!$this->acquireDedupe('task_reminder', $taskId, $windowRevision)) {
                    continue;
                }
                $acquiredWindows[$windowMinutes] = $windowLabel;
            }
            if ($acquiredWindows === []) {
                continue;
            }

            $windowMinutes = min(array_keys($acquiredWindows));
            $windowLabel = (string) $acquiredWindows[$windowMinutes];
            $title = trim((string) ($row['title'] ?? 'Tarea'));
            $message = 'Recordatorio: "' . mb_substr($title, 0, 120, 'UTF-8') . '" vence en ' . $windowLabel . '.';
            $href = 'router.php?view=tareas&task_id=' . $taskId;
            $recipientIds = $this->collectTaskUsers($taskId, $taskTargets);
            $attentionKey = 'task.reminder:' . $taskId . ':' . $dueAt->format('YmdHis');
            foreach ($recipientIds as $userId) {
                app_notification_attention_resolve_stale($this->pdo, $userId, 'task', $taskId, $attentionKey);
                app_notify_attention($userId, $attentionKey, 'warning', $message, $href, [
                    'source' => 'cron:task_reminder',
                    'task_id' => $taskId,
                    'window' => $windowLabel,
                    'skip_email' => true,
                    'attention_entity_type' => 'task',
                    'attention_entity_id' => $taskId,
                    'entities' => [['entity_type' => 'task', 'entity_id' => $taskId]],
                ]);
                $emitted++;
                if (isset($emailWindows[$windowMinutes])) {
                    $emailDigests[$userId][] = [
                        'task_id' => $taskId,
                        'title' => $title,
                        'window' => $windowLabel,
                        'href' => $href,
                    ];
                }
            }
        }

        return ['scanned' => $scanned, 'emitted' => $emitted, 'email_digests' => $emailDigests];
    }

    private function processMeetings(DateTimeImmutable $now, array $defaultTargets, int $limit): array
    {
        $scanned = 0;
        $emitted = 0;
        $maxMinutes = 1440;
        $until = $now->modify('+' . $maxMinutes . ' minutes');
        if (!$until) {
            return ['scanned' => 0, 'emitted' => 0];
        }

        $meetingChannelSelect = $this->columnExists('core_calendar_events', 'meeting_channel') ? 'meeting_channel' : 'NULL AS meeting_channel';
        $meetingLinkSelect = $this->columnExists('core_calendar_events', 'meeting_link') ? 'meeting_link' : 'NULL AS meeting_link';
        $meetingDurationSelect = $this->columnExists('core_calendar_events', 'meeting_duration_minutes') ? 'meeting_duration_minutes' : 'NULL AS meeting_duration_minutes';
        $reminderPolicySelect = $this->columnExists('core_calendar_events', 'reminder_policy') ? 'reminder_policy' : "'inherit' AS reminder_policy";
        $reminderWindowsSelect = $this->columnExists('core_calendar_events', 'reminder_windows') ? 'reminder_windows' : 'NULL AS reminder_windows';
        $reminderTargetsSelect = $this->columnExists('core_calendar_events', 'reminder_targets') ? 'reminder_targets' : 'NULL AS reminder_targets';

        $stmt = $this->pdo->prepare("
            SELECT id, title, description, start_at, end_at, client_id, prospect_id, owner_user_id, notify_policy, status,
                   event_type, context, context_id,
                   {$meetingChannelSelect}, {$meetingLinkSelect}, {$meetingDurationSelect},
                   {$reminderPolicySelect}, {$reminderWindowsSelect}, {$reminderTargetsSelect}
            FROM core_calendar_events
            WHERE LOWER(COALESCE(event_type, 'event')) IN ('meeting', 'reunion', 'booking')
              AND start_at > :now_at
              AND start_at <= :until_at
              AND LOWER(COALESCE(status, 'active')) NOT IN ('cancelled', 'cancelada', 'archived')
            ORDER BY start_at ASC, id ASC
            LIMIT :event_limit
        ");
        $stmt->bindValue(':now_at', $now->format('Y-m-d H:i:s'));
        $stmt->bindValue(':until_at', $until->format('Y-m-d H:i:s'));
        $stmt->bindValue(':event_limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $scanned++;
            $eventId = (int) ($row['id'] ?? 0);
            $startAt = $this->parseDateTime((string) ($row['start_at'] ?? ''));
            if ($eventId <= 0 || !$startAt || $startAt <= $now) {
                continue;
            }

            $notifyPolicy = strtolower(trim((string) ($row['notify_policy'] ?? 'staff_and_clients')));
            if (!in_array($notifyPolicy, ['staff_only', 'staff_and_clients'], true)) {
                continue;
            }

            $meta = $this->parseMeetingMeta((string) ($row['description'] ?? ''));
            $policy = strtolower(trim((string) ($row['reminder_policy'] ?? 'inherit')));
            if ($policy === 'none') {
                continue;
            }
            $meetingWindows = $this->resolveMeetingWindows($policy, (string) ($row['reminder_windows'] ?? ''), (string) ($meta['reminder'] ?? ''));
            if ($meetingWindows === []) {
                continue;
            }
            $meetingTargets = $this->resolveMeetingTargets($policy, (string) ($row['reminder_targets'] ?? ''), $defaultTargets);
            if ($meetingTargets === []) {
                continue;
            }

            $minutesLeft = (int) floor(($startAt->getTimestamp() - $now->getTimestamp()) / 60);
            foreach ($meetingWindows as $windowMinutes => $windowLabel) {
                if ($minutesLeft < 0 || $minutesLeft > $windowMinutes) {
                    continue;
                }
                $windowRevision = $windowLabel . ':' . $startAt->format('YmdHis');
                if (!$this->acquireDedupe('meeting_reminder', $eventId, $windowRevision)) {
                    continue;
                }

                $title = trim((string) ($row['title'] ?? 'Reunión'));
                $message = 'Recordatorio: "' . mb_substr($title, 0, 120, 'UTF-8') . '" empieza en ' . $this->humanReminderLabel($windowLabel) . '.';
                $href = 'router.php?view=calendario&action=preview_event&id=' . $eventId;
                $recipientIds = $this->collectMeetingUsers(
                    $eventId,
                    (int) ($row['owner_user_id'] ?? 0),
                    (int) ($row['client_id'] ?? 0),
                    (int) ($row['prospect_id'] ?? 0),
                    $meetingTargets
                );
                foreach ($recipientIds as $userId) {
                    core_notify($userId, $message, 'info', $href, [
                        'source' => 'cron:meeting_reminder',
                        'event_id' => $eventId,
                        'window' => $windowLabel,
                        'skip_email' => true,
                    ]);
                    $emitted++;
                }
                $meetingLink = trim((string) ($row['meeting_link'] ?? ''));
                $meetingScheme = strtolower((string) parse_url($meetingLink, PHP_URL_SCHEME));
                $meetingLink = filter_var($meetingLink, FILTER_VALIDATE_URL) && in_array($meetingScheme, ['http', 'https'], true) ? $meetingLink : '';
                $summary = [
                    ['label' => 'Título', 'value' => $title],
                    ['label' => 'Empieza en', 'value' => $this->humanReminderLabel($windowLabel)],
                ];
                if ($meetingLink !== '') {
                    $summary[] = ['label' => 'Videollamada', 'value' => $meetingLink];
                }
                $this->sendStaffReminderEmails(
                    $recipientIds,
                    '[' . APP_NAME . '] Recordatorio de reunión: ' . $title,
                    "La reunión está próxima.\n\nTítulo: {$title}\nEmpieza en: " . $this->humanReminderLabel($windowLabel) . ($meetingLink !== '' ? "\nVideollamada: {$meetingLink}" : '') . "\n\nAbrir: " . $this->absoluteInternalUrl($href),
                    $this->buildReminderEmailHtml(
                        'Calendario',
                        $title,
                        'La reunión está próxima.',
                        $summary,
                        $meetingLink !== '' ? $meetingLink : $this->absoluteInternalUrl($href),
                        $meetingLink !== '' ? 'Entrar en videollamada' : 'Abrir reunión'
                    )
                );
                if (strtolower((string) ($row['event_type'] ?? '')) === 'booking' && in_array('guest', $meetingTargets, true)) {
                    $guest = $this->bookingGuestForEvent($eventId);
                    $guestEmail = strtolower(trim((string) ($guest['email'] ?? '')));
                    if (filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
                        try {
                            $guestName = trim((string) ($guest['name'] ?? '')) ?: 'Cliente';
                            $guestHtml = $this->buildReminderEmailHtml(
                                'Recordatorio de reserva',
                                $title,
                                'Tu cita está próxima.',
                                $summary,
                                $meetingLink,
                                $meetingLink !== '' ? 'Entrar en videollamada' : ''
                            );
                            smtp_mailer_transactional_send(
                                $this->pdo,
                                $guestEmail,
                                '[' . APP_NAME . '] Recordatorio de cita: ' . $title,
                                "Tu cita está próxima.\n\nTítulo: {$title}\nEmpieza en: " . $this->humanReminderLabel($windowLabel) . ($meetingLink !== '' ? "\nVideollamada: {$meetingLink}" : ''),
                                $guestHtml,
                                $guestName,
                                [],
                                5
                            );
                        } catch (\Throwable) {
                        }
                    }
                }
            }
        }

        return ['scanned' => $scanned, 'emitted' => $emitted];
    }

    private function collectTaskUsers(int $taskId, array $targets): array
    {
        $targets = $targets !== [] ? $targets : ['assignees', 'creator', 'client_staff'];
        $userIds = [];
        $stmtTask = $this->pdo->prepare('
            SELECT t.created_by_user_id, t.client_id, p.client_id AS prospect_client_id
            FROM tasks t
            LEFT JOIN prospects p ON p.id = t.prospect_id
            WHERE t.id = :id
            LIMIT 1
        ');
        $stmtTask->execute([':id' => $taskId]);
        $row = $stmtTask->fetch(PDO::FETCH_ASSOC) ?: [];

        if (in_array('creator', $targets, true)) {
            $creatorId = (int) ($row['created_by_user_id'] ?? 0);
            if ($creatorId > 0) {
                $userIds[$creatorId] = $creatorId;
            }
        }

        if (in_array('assignees', $targets, true) && $this->tableExists('task_assignments')) {
            $stmt = $this->pdo->prepare('SELECT user_id FROM task_assignments WHERE task_id = :task_id');
            $stmt->execute([':task_id' => $taskId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userIdRaw) {
                $userId = (int) $userIdRaw;
                if ($userId > 0) {
                    $userIds[$userId] = $userId;
                }
            }
        }

        if (in_array('client_staff', $targets, true)) {
            $clientId = (int) ($row['client_id'] ?? 0);
            if ($clientId <= 0) {
                $clientId = (int) ($row['prospect_client_id'] ?? 0);
            }
            foreach ($this->collectClientStaffUsers($clientId) as $userId) {
                $userIds[$userId] = $userId;
            }
        }

        return array_values($userIds);
    }

    private function collectMeetingUsers(int $eventId, int $ownerUserId, int $clientId, int $prospectId, array $targets = []): array
    {
        $targets = $targets !== [] ? $targets : ['owner', 'participants', 'client_staff', 'booking_staff', 'guest'];
        $userIds = [];
        if (in_array('owner', $targets, true) && $ownerUserId > 0) {
            $userIds[$ownerUserId] = $ownerUserId;
        }

        if (in_array('participants', $targets, true) && $this->tableExists('core_calendar_event_participants')) {
            $stmt = $this->pdo->prepare('SELECT user_id FROM core_calendar_event_participants WHERE event_id = :event_id');
            $stmt->execute([':event_id' => $eventId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userIdRaw) {
                $userId = (int) $userIdRaw;
                if ($userId > 0) {
                    $userIds[$userId] = $userId;
                }
            }
        }

        if ($clientId <= 0 && $prospectId > 0) {
            $stmt = $this->pdo->prepare('SELECT client_id FROM prospects WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $prospectId]);
            $clientId = (int) ($stmt->fetchColumn() ?: 0);
        }
        if (in_array('client_staff', $targets, true)) {
            foreach ($this->collectClientStaffUsers($clientId) as $userId) {
                $userIds[$userId] = $userId;
            }
        }

        if (in_array('booking_staff', $targets, true)) {
            foreach ($this->collectBookingStaffUsers() as $userId) {
                $userIds[$userId] = $userId;
            }
        }

        return array_values($userIds);
    }

    private function collectClientStaffUsers(int $clientId): array
    {
        if ($clientId <= 0 || !$this->tableExists('client_staff_assignments')) {
            return [];
        }

        $userIds = [];
        $stmt = $this->pdo->prepare('SELECT user_id FROM client_staff_assignments WHERE client_id = :client_id');
        $stmt->execute([':client_id' => $clientId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userIdRaw) {
            $userId = (int) $userIdRaw;
            if ($userId > 0) {
                $userIds[$userId] = $userId;
            }
        }
        return array_values($userIds);
    }

    private function collectBookingStaffUsers(): array
    {
        try {
            $stmt = $this->pdo->query("\n                SELECT DISTINCT u.id\n                FROM users u\n                LEFT JOIN module_group_access access_rule\n                    ON access_rule.module_slug = 'booking'\n                   AND access_rule.group_id = u.group_id\n                LEFT JOIN module_group_permissions permission_rule\n                    ON permission_rule.module_slug = 'booking'\n                   AND permission_rule.group_id = u.group_id\n                   AND permission_rule.permission_key = 'booking_panel.gestionar'\n                WHERE u.status = 'active'\n                  AND (access_rule.can_access IS NULL OR access_rule.can_access = 1)\n                  AND (permission_rule.is_allowed IS NULL OR permission_rule.is_allowed = 1)\n            ");
            return array_values(array_unique(array_map('intval', $stmt ? ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [])));
        } catch (\Throwable) {
            return [];
        }
    }

    private function bookingGuestForEvent(int $eventId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT guest_name AS name, guest_email AS email FROM booking_reservations WHERE calendar_event_id = :event_id LIMIT 1');
            $stmt->execute([':event_id' => $eventId]);
            $guest = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (is_array($guest) && trim((string) ($guest['email'] ?? '')) !== '') {
                return $guest;
            }

            $legacyStmt = $this->pdo->prepare('
                SELECT a.guest_name AS name, a.guest_email AS email
                FROM core_calendar_events e
                INNER JOIN mod_booking_appointments a ON a.id = e.context_id
                WHERE e.id = :event_id
                  AND e.event_type = \'booking\'
                LIMIT 1
            ');
            $legacyStmt->execute([':event_id' => $eventId]);
            return (array) ($legacyStmt->fetch(PDO::FETCH_ASSOC) ?: []);
        } catch (\Throwable) {
            return [];
        }
    }

    private function loadUsersByIds(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
        if ($userIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($userIds), '?'));
        $stmt = $this->pdo->prepare("SELECT id, name, email FROM users WHERE id IN ($placeholders) AND status = 'active'");
        $stmt->execute($userIds);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function sendTaskReminderDigestEmails(array $digests): int
    {
        if ($digests === [] || !function_exists('smtp_mailer_transactional_send')) {
            return 0;
        }
        $sent = 0;
        foreach ($this->loadUsersByIds(array_keys($digests)) as $user) {
            $userId = (int) ($user['id'] ?? 0);
            $entries = isset($digests[$userId]) && is_array($digests[$userId]) ? $digests[$userId] : [];
            $email = strtolower(trim((string) ($user['email'] ?? '')));
            if ($entries === [] || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $count = count($entries);
            $subject = '[' . APP_NAME . '] ' . $count . ($count === 1 ? ' tarea requiere atención' : ' tareas requieren atención');
            $textLines = [$count === 1 ? 'Tienes una tarea próxima a vencer.' : "Tienes {$count} tareas próximas a vencer.", ''];
            $summary = [];
            foreach (array_slice($entries, 0, 20) as $entry) {
                $title = trim((string) ($entry['title'] ?? 'Tarea'));
                $window = trim((string) ($entry['window'] ?? ''));
                $textLines[] = '- ' . $title . ($window !== '' ? ' — vence en ' . $window : '');
                $summary[] = [
                    'label' => mb_substr($title, 0, 80, 'UTF-8'),
                    'value' => $window !== '' ? 'Vence en ' . $window : 'Próxima a vencer',
                ];
            }
            if ($count > 20) {
                $textLines[] = '- +' . ($count - 20) . ' tareas adicionales';
                $summary[] = ['label' => 'Pendientes adicionales', 'value' => '+' . ($count - 20)];
            }
            $tasksUrl = $this->absoluteInternalUrl('router.php?view=tareas&modo=lista');
            $textLines[] = '';
            $textLines[] = 'Abrir tareas: ' . $tasksUrl;
            try {
                smtp_mailer_transactional_send(
                    $this->pdo,
                    $email,
                    $subject,
                    implode("\n", $textLines),
                    $this->buildReminderEmailHtml(
                        'Tareas',
                        $count === 1 ? 'Una tarea requiere atención' : "{$count} tareas requieren atención",
                        'Resumen de tareas próximas a vencer.',
                        $summary,
                        $tasksUrl,
                        'Abrir tareas'
                    ),
                    trim((string) ($user['name'] ?? '')) !== '' ? (string) ($user['name'] ?? '') : null
                );
                $sent++;
            } catch (\Throwable) {
            }
        }
        return $sent;
    }

    private function sendStaffReminderEmails(array $userIds, string $subject, string $textBody, ?string $htmlBody = null): void
    {
        if (!function_exists('smtp_mailer_transactional_send')) {
            return;
        }
        foreach ($this->loadUsersByIds($userIds) as $user) {
            $email = strtolower(trim((string) ($user['email'] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            try {
                smtp_mailer_transactional_send(
                    $this->pdo,
                    $email,
                    $subject,
                    $textBody,
                    $htmlBody,
                    trim((string) ($user['name'] ?? '')) !== '' ? (string) ($user['name'] ?? '') : null
                );
            } catch (\Throwable) {
            }
        }
    }

    private function absoluteInternalUrl(string $path): string
    {
        return \app_absolute_url($path, $this->pdo);
    }

    private function buildReminderEmailHtml(
        string $eyebrow,
        string $title,
        string $lead,
        array $summary,
        string $ctaUrl,
        string $ctaLabel
    ): string {
        return \system_mail_render($this->pdo, [
            'eyebrow' => $eyebrow,
            'title' => $title,
            'lead' => $lead,
            'summary_rows' => $summary,
            'cta_label' => $ctaLabel,
            'cta_url' => $ctaUrl,
            'footer_text' => 'Este aviso fue programado automáticamente por el CRM.',
        ]);
    }

    private function parseMeetingMeta(string $description): array
    {
        $description = trim($description);
        if ($description === '') {
            return [];
        }
        $idx = strpos($description, self::MEETING_META_PREFIX);
        if ($idx === false) {
            return [];
        }

        $jsonRaw = trim(substr($description, $idx + strlen(self::MEETING_META_PREFIX)));
        if ($jsonRaw === '') {
            return [];
        }

        try {
            $decoded = json_decode($jsonRaw, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function reminderCodeToMinutes(string $code): int
    {
        return match ($code) {
            '10m' => 10,
            '30m' => 30,
            '1h' => 60,
            '1d' => 1440,
            default => 0,
        };
    }

    private function humanReminderLabel(string $code): string
    {
        return match ($code) {
            '10m' => '10 min',
            '30m' => '30 min',
            '1h' => '1 hora',
            '1d' => '1 día',
            default => $code,
        };
    }

    private function parseDurationList(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/u', strtolower(trim($raw))) ?: [];
        $windows = [];
        foreach ($parts as $part) {
            $minutes = $this->durationToMinutes($part);
            if ($minutes <= 0) {
                continue;
            }
            $windows[$minutes] = $part;
        }
        krsort($windows);
        return $windows;
    }

    private function parseTargetList(string $raw, array $allowed = ['assignees', 'creator', 'client_staff']): array
    {
        $parts = preg_split('/[\s,;]+/u', strtolower(trim($raw))) ?: [];
        $valid = [];
        foreach ($parts as $part) {
            if (in_array($part, $allowed, true)) {
                $valid[$part] = $part;
            }
        }
        return array_values($valid);
    }

    private function resolveTaskWindows(string $policy, string $customRaw, array $defaultWindows): array
    {
        if ($policy === 'custom') {
            return $this->parseDurationList($customRaw);
        }
        return $defaultWindows;
    }

    private function resolveTaskTargets(string $policy, string $customRaw, array $defaultTargets): array
    {
        if ($policy === 'none') {
            return [];
        }

        $customTargets = $this->parseTargetList($customRaw);
        if ($customTargets !== []) {
            return $customTargets;
        }

        return $defaultTargets;
    }

    private function resolveMeetingWindows(string $policy, string $columnWindows, string $legacyReminder): array
    {
        if ($policy === 'custom') {
            return $this->parseDurationList($columnWindows);
        }
        if ($legacyReminder !== '') {
            $legacyWindows = $this->parseDurationList($legacyReminder);
            if ($legacyWindows !== []) {
                return $legacyWindows;
            }
            $legacyMinutes = $this->reminderCodeToMinutes($legacyReminder);
            if ($legacyMinutes > 0) {
                return [$legacyMinutes => strtolower(trim($legacyReminder))];
            }
        }
        return [];
    }

    private function resolveMeetingTargets(string $policy, string $columnTargets, array $defaultTargets): array
    {
        if ($policy === 'none') {
            return [];
        }
        $customTargets = $this->parseTargetList($columnTargets, ['owner', 'participants', 'client_staff', 'guest', 'booking_staff']);
        if ($customTargets !== []) {
            return $customTargets;
        }
        return $defaultTargets;
    }

    private function durationToMinutes(string $raw): int
    {
        if (preg_match('/^(\d+)m$/', $raw, $m)) {
            return max(0, (int) $m[1]);
        }
        if (preg_match('/^(\d+)h$/', $raw, $m)) {
            return max(0, (int) $m[1]) * 60;
        }
        if (preg_match('/^(\d+)d$/', $raw, $m)) {
            return max(0, (int) $m[1]) * 1440;
        }
        return 0;
    }

    private function parseDateTime(string $raw): ?DateTimeImmutable
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    private function acquireDedupe(string $scope, int $entityId, string $window): bool
    {
        $scope = strtolower(trim($scope));
        $window = strtolower(trim($window));
        if ($scope === '' || $entityId <= 0 || $window === '') {
            return false;
        }

        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare('
                    INSERT OR IGNORE INTO reminder_dispatches (reminder_scope, entity_id, window_key)
                    VALUES (:scope, :entity_id, :window_key)
                ');
                $stmt->execute([
                    ':scope' => $scope,
                    ':entity_id' => $entityId,
                    ':window_key' => $window,
                ]);
                return $stmt->rowCount() > 0;
            }
            // INSERT IGNORE da una semántica de rowCount inequívoca en MySQL:
            // 1 si se creó la marca y 0 si la clave única ya existía. Con
            // ON DUPLICATE KEY UPDATE, PDO puede informar una fila afectada
            // también para un duplicado según CLIENT_FOUND_ROWS.
            $stmt = $this->pdo->prepare('
                INSERT IGNORE INTO reminder_dispatches (reminder_scope, entity_id, window_key)
                VALUES (:scope, :entity_id, :window_key)
            ');
            $stmt->execute([
                ':scope' => $scope,
                ':entity_id' => $entityId,
                ':window_key' => $window,
            ]);
            return $stmt->rowCount() > 0;
        } catch (\Throwable) {
            // Un error de persistencia nunca debe convertir el cron en una
            // máquina de reenvíos. El siguiente ciclo volverá a intentarlo.
            return false;
        }
    }

    private function tableExists(string $table): bool
    {
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        }

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name');
        $stmt->execute([':name' => $table]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        $cacheKey = $table . '.' . $column;
        if (array_key_exists($cacheKey, $this->columnExistsCache)) {
            return $this->columnExistsCache[$cacheKey];
        }

        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->query('PRAGMA table_info(' . $table . ')');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                if ((string) ($row['name'] ?? '') === $column) {
                    return $this->columnExistsCache[$cacheKey] = true;
                }
            }
            return $this->columnExistsCache[$cacheKey] = false;
        }

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name');
        $stmt->execute([
            ':table_name' => $table,
            ':column_name' => $column,
        ]);
        return $this->columnExistsCache[$cacheKey] = ((int) $stmt->fetchColumn()) > 0;
    }
}
