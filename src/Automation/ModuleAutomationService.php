<?php
declare(strict_types=1);

namespace App\Automation;

use DateTimeImmutable;
use PDO;

require_once dirname(__DIR__) . '/Mail/smtp_mailer.php';
require_once dirname(__DIR__) . '/Mail/smtp_mailer.php';
require_once dirname(__DIR__) . '/Mail/system_mail_template.php';

final class ModuleAutomationService
{
    /** @var array<string, bool> */
    private array $columnExistsCache = [];

    public function __construct(private PDO $pdo) {}

    public function notifyBell(array $payload, array $context = []): void
    {
        if (!function_exists('core_notify')) {
            return;
        }

        $message = trim($this->renderTemplate((string) ($payload['message'] ?? ''), $context));
        if ($message === '') {
            return;
        }

        $href = trim($this->renderTemplate((string) ($payload['href'] ?? ''), $context));
        if ($href === '') {
            $href = null;
        }

        $type = strtolower(trim((string) ($payload['notify_type'] ?? $payload['type'] ?? 'info')));
        if (!in_array($type, ['info', 'warning', 'success', 'error'], true)) {
            $type = 'info';
        }
        $delivery = strtolower(trim((string) ($payload['delivery'] ?? 'in_app')));
        if (!in_array($delivery, ['in_app', 'urgent'], true)) {
            $delivery = 'in_app';
        }

        $userId = (int) ($payload['user_id'] ?? 0);
        $meta = [
            'source' => (string) ($payload['source'] ?? 'module_automation'),
            'delivery' => $delivery,
        ];
        $automationEventKey = trim($this->renderTemplate((string) ($context['automation_event_key'] ?? ''), $context));
        $idempotencyKey = trim($this->renderTemplate((string) ($payload['idempotency_key'] ?? ''), $context));
        if ($idempotencyKey === '' && $automationEventKey !== '') {
            $idempotencyKey = 'module_notification:' . hash('sha256', $automationEventKey . '|' . (string) ($payload['source'] ?? 'module_automation') . '|' . (int) ($payload['user_id'] ?? 0));
        }
        if ($idempotencyKey !== '') {
            $meta['idempotency_key'] = mb_substr($idempotencyKey, 0, 190, 'UTF-8');
        }
        $entityType = trim($this->renderTemplate((string) ($payload['entity_type'] ?? ''), $context));
        $entityId = $this->resolveIntTemplate($payload['entity_id'] ?? 0, $context);
        if ($entityType !== '' && $entityId > 0) {
            $meta['entity_type'] = $entityType;
            $meta['entity_id'] = $entityId;
        }
        $summaryRows = is_array($payload['email_summary_rows'] ?? null) ? $payload['email_summary_rows'] : [];
        if ($summaryRows !== []) {
            $meta['email_summary_rows'] = [];
            foreach ($summaryRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $label = trim($this->renderTemplate((string) ($row['label'] ?? ''), $context));
                $value = trim($this->renderTemplate((string) ($row['value'] ?? ''), $context));
                if ($label !== '' && $value !== '') {
                    $meta['email_summary_rows'][] = ['label' => $label, 'value' => $value];
                }
            }
        }
        foreach (['email_detail', 'email_detail_label'] as $field) {
            if (array_key_exists($field, $payload)) {
                $meta[$field] = $this->renderTemplate((string) $payload[$field], $context);
            }
        }
        core_notify($userId > 0 ? $userId : null, $message, $type, $href, $meta);
    }

    public function createTask(array $payload, array $context = []): int
    {
        $title = trim($this->renderTemplate((string) ($payload['title'] ?? ''), $context));
        if ($title === '') {
            return 0;
        }

        $description = trim($this->renderTemplate((string) ($payload['description'] ?? ''), $context));
        $status = strtolower(trim((string) ($payload['status'] ?? 'por_hacer')));
        if (!in_array($status, ['por_hacer', 'en_progreso', 'review', 'realizada'], true)) {
            $status = 'por_hacer';
        }
        $priority = strtolower(trim((string) ($payload['priority'] ?? 'media')));
        if (!in_array($priority, ['baja', 'media', 'alta'], true)) {
            $priority = 'media';
        }

        $clientId = $this->resolveIntTemplate($payload['client_id'] ?? null, $context);
        $prospectId = $this->resolveIntTemplate($payload['prospect_id'] ?? null, $context);
        $createdBy = $this->resolveIntTemplate($payload['created_by_user_id'] ?? null, $context);
        $dueAt = $this->normalizeDateTime($this->renderTemplate((string) ($payload['due_at'] ?? ''), $context));
        $startAt = $this->normalizeDateTime($this->renderTemplate((string) ($payload['start_at'] ?? ''), $context));
        $sourceType = trim($this->renderTemplate((string) ($payload['source_type'] ?? ''), $context));
        $sourceId = $this->resolveIntTemplate($payload['source_id'] ?? null, $context);

        if ($sourceType !== '' && $sourceId > 0) {
            $existingStmt = $this->pdo->prepare('
                SELECT id, status, priority, due_at
                FROM tasks
                WHERE source_type = :source_type AND source_id = :source_id
                ORDER BY id ASC
                LIMIT 1
            ');
            $existingStmt->execute([':source_type' => $sourceType, ':source_id' => $sourceId]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (is_array($existing)) {
                $existingId = (int) ($existing['id'] ?? 0);
                if ($this->isCompletedTaskStatus((string) ($existing['status'] ?? ''))) {
                    return $existingId;
                }
                if (strtolower(trim((string) ($payload['existing_task_policy'] ?? ''))) === 'escalate') {
                    $this->escalateModuleTask($existing, $payload, $context, $priority, $dueAt);
                }
                return $existingId;
            }
        }

        $reminderPolicy = $this->normalizeTaskReminderPolicy((string) ($payload['reminder_policy'] ?? 'inherit'));
        $reminderWindows = $this->normalizeTaskReminderWindows((string) ($payload['reminder_windows'] ?? ''));
        $reminderTargets = $this->normalizeTaskReminderTargets($payload['reminder_targets'] ?? []);

        $columns = [
            'title',
            'description',
            'status',
            'priority',
            'start_at',
            'due_at',
            'prospect_id',
            'client_id',
            'created_by_user_id',
        ];
        $values = [
            ':title',
            ':description',
            ':status',
            ':priority',
            ':start_at',
            ':due_at',
            ':prospect_id',
            ':client_id',
            ':created_by_user_id',
        ];
        $params = [
            ':title' => mb_substr($title, 0, 190, 'UTF-8'),
            ':description' => $description !== '' ? $description : null,
            ':status' => $status,
            ':priority' => $priority,
            ':start_at' => $startAt,
            ':due_at' => $dueAt,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
        ];

        if ($this->taskColumnExists('source_type')) {
            $columns[] = 'source_type';
            $values[] = ':source_type';
            $params[':source_type'] = $sourceType !== '' ? mb_substr($sourceType, 0, 40, 'UTF-8') : null;
        }
        if ($this->taskColumnExists('source_id')) {
            $columns[] = 'source_id';
            $values[] = ':source_id';
            $params[':source_id'] = $sourceId > 0 ? $sourceId : null;
        }

        if ($this->taskColumnExists('reminder_policy')) {
            $columns[] = 'reminder_policy';
            $values[] = ':reminder_policy';
            $params[':reminder_policy'] = $reminderPolicy;
        }
        if ($this->taskColumnExists('reminder_windows')) {
            $columns[] = 'reminder_windows';
            $values[] = ':reminder_windows';
            $params[':reminder_windows'] = $reminderPolicy === 'custom' ? $reminderWindows : null;
        }
        if ($this->taskColumnExists('reminder_targets')) {
            $columns[] = 'reminder_targets';
            $values[] = ':reminder_targets';
            $params[':reminder_targets'] = $reminderPolicy === 'none' ? null : $reminderTargets;
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO tasks (' . implode(', ', $columns) . ')
            VALUES (' . implode(', ', $values) . ')
        ');
        $stmt->execute($params);

        return (int) $this->pdo->lastInsertId();
    }

    public function createNote(array $payload, array $context = []): int
    {
        $title = trim($this->renderTemplate((string) ($payload['title'] ?? ''), $context));
        $content = trim($this->renderTemplate((string) ($payload['content'] ?? ''), $context));
        if ($title === '' || $content === '') {
            return 0;
        }

        $category = trim((string) ($payload['category'] ?? 'General'));
        if ($category === '') {
            $category = 'General';
        }

        $clientId = $this->resolveIntTemplate($payload['client_id'] ?? null, $context);
        $prospectId = $this->resolveIntTemplate($payload['prospect_id'] ?? null, $context);
        $taskId = $this->resolveIntTemplate($payload['task_id'] ?? null, $context);
        $createdBy = $this->resolveIntTemplate($payload['created_by_user_id'] ?? null, $context);
        $sourceModule = trim($this->renderTemplate((string) ($payload['source_module'] ?? 'crm_core'), $context));
        if ($sourceModule === '') {
            $sourceModule = 'crm_core';
        }
        $sourceRef = trim($this->renderTemplate((string) ($payload['source_ref'] ?? ''), $context));
        $automationKey = trim($this->renderTemplate((string) ($payload['automation_key'] ?? ''), $context));
        if ($automationKey === '' && $sourceRef !== '') {
            $automationKey = 'module_note:' . $sourceModule . ':' . $sourceRef;
        }

        if ($automationKey !== '' && $this->noteColumnExists('automation_key')) {
            $findStmt = $this->pdo->prepare('SELECT id FROM core_notes WHERE automation_key = :automation_key LIMIT 1');
            $findStmt->execute([':automation_key' => mb_substr($automationKey, 0, 190, 'UTF-8')]);
            $existingId = (int) ($findStmt->fetchColumn() ?: 0);
            if ($existingId > 0) {
                $updateStmt = $this->pdo->prepare('
                    UPDATE core_notes
                    SET title = :title, content = :content, category = :category,
                        source_module = :source_module, source_ref = :source_ref,
                        client_id = :client_id, prospect_id = :prospect_id,
                        task_id = :task_id, created_by_user_id = :created_by_user_id,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ');
                $updateStmt->execute([
                    ':id' => $existingId,
                    ':title' => mb_substr($title, 0, 220, 'UTF-8'),
                    ':content' => $content,
                    ':category' => mb_substr($category, 0, 120, 'UTF-8'),
                    ':source_module' => mb_substr($sourceModule, 0, 120, 'UTF-8'),
                    ':source_ref' => $sourceRef !== '' ? mb_substr($sourceRef, 0, 190, 'UTF-8') : null,
                    ':client_id' => $clientId > 0 ? $clientId : null,
                    ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                    ':task_id' => $taskId > 0 ? $taskId : null,
                    ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
                ]);
                return $existingId;
            }
        }

        $noteColumns = [
            'title', 'content', 'category', 'source_type', 'source_module', 'source_ref',
            'is_editable', 'client_id', 'prospect_id', 'task_id', 'created_by_user_id',
        ];
        $noteValues = [
            ':title', ':content', ':category', "'module'", ':source_module', ':source_ref',
            '0', ':client_id', ':prospect_id', ':task_id', ':created_by_user_id',
        ];
        $noteParams = [
            ':title' => mb_substr($title, 0, 220, 'UTF-8'),
            ':content' => $content,
            ':category' => mb_substr($category, 0, 120, 'UTF-8'),
            ':source_module' => mb_substr($sourceModule, 0, 120, 'UTF-8'),
            ':source_ref' => $sourceRef !== '' ? mb_substr($sourceRef, 0, 190, 'UTF-8') : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':task_id' => $taskId > 0 ? $taskId : null,
            ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
        ];
        if ($this->noteColumnExists('automation_key')) {
            $noteColumns[] = 'automation_key';
            $noteValues[] = ':automation_key';
            $noteParams[':automation_key'] = $automationKey !== '' ? mb_substr($automationKey, 0, 190, 'UTF-8') : null;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO core_notes (" . implode(', ', $noteColumns) . ")
            VALUES (" . implode(', ', $noteValues) . ")
        ");
        $stmt->execute($noteParams);

        return (int) $this->pdo->lastInsertId();
    }

    public function createCalendarEvent(array $payload, array $context = []): int
    {
        $title = trim($this->renderTemplate((string) ($payload['title'] ?? ''), $context));
        if ($title === '') {
            return 0;
        }

        $startAt = $this->normalizeDateTime($this->renderTemplate((string) ($payload['start_at'] ?? ''), $context));
        if ($startAt === null) {
            return 0;
        }
        $endAt = $this->normalizeDateTime($this->renderTemplate((string) ($payload['end_at'] ?? ''), $context));
        if ($endAt === null) {
            $endAt = $startAt;
        }

        $description = trim($this->renderTemplate((string) ($payload['description'] ?? ''), $context));
        $eventType = strtolower(trim((string) ($payload['event_type'] ?? 'event')));
        if ($eventType === '') {
            $eventType = 'event';
        }
        $color = strtolower(trim((string) ($payload['color'] ?? 'indigo')));
        if ($color === '') {
            $color = 'indigo';
        }
        $status = strtolower(trim((string) ($payload['status'] ?? 'active')));
        if ($status === '') {
            $status = 'active';
        }
        $contextName = strtolower(trim((string) ($payload['context'] ?? 'global')));
        if ($contextName === '') {
            $contextName = 'global';
        }
        $location = trim($this->renderTemplate((string) ($payload['location'] ?? ''), $context));
        $notifyPolicy = strtolower(trim((string) ($payload['notify_policy'] ?? 'staff_and_clients')));
        if (!in_array($notifyPolicy, ['staff_only', 'clients_only', 'staff_and_clients', 'none'], true)) {
            $notifyPolicy = 'staff_and_clients';
        }
        $meetingChannel = trim((string) ($payload['meeting_channel'] ?? ''));
        $meetingLink = trim($this->renderTemplate((string) ($payload['meeting_link'] ?? ''), $context));
        $meetingDurationMinutes = max(0, (int) ($payload['meeting_duration_minutes'] ?? 0));
        $reminderPolicy = $this->normalizeTaskReminderPolicy((string) ($payload['reminder_policy'] ?? 'inherit'));
        $reminderWindows = $this->normalizeTaskReminderWindows((string) ($payload['reminder_windows'] ?? ''));
        $reminderTargets = $this->normalizeCalendarReminderTargets($payload['reminder_targets'] ?? []);
        $automationKey = trim($this->renderTemplate((string) ($payload['automation_key'] ?? ''), $context));

        $columns = [
            'event_type',
            'title',
            'description',
            'start_at',
            'end_at',
            'color',
            'status',
            'client_id',
            'prospect_id',
            'owner_user_id',
            'context',
            'context_id',
        ];
        $values = [
            ':event_type',
            ':title',
            ':description',
            ':start_at',
            ':end_at',
            ':color',
            ':status',
            ':client_id',
            ':prospect_id',
            ':owner_user_id',
            ':context',
            ':context_id',
        ];
        $params = [
            ':event_type' => mb_substr($eventType, 0, 32, 'UTF-8'),
            ':title' => mb_substr($title, 0, 255, 'UTF-8'),
            ':description' => $description !== '' ? $description : null,
            ':start_at' => $startAt,
            ':end_at' => $endAt,
            ':color' => mb_substr($color, 0, 32, 'UTF-8'),
            ':status' => mb_substr($status, 0, 32, 'UTF-8'),
            ':client_id' => $this->resolveIntTemplate($payload['client_id'] ?? null, $context) ?: null,
            ':prospect_id' => $this->resolveIntTemplate($payload['prospect_id'] ?? null, $context) ?: null,
            ':owner_user_id' => $this->resolveIntTemplate($payload['owner_user_id'] ?? null, $context) ?: null,
            ':context' => mb_substr($contextName, 0, 32, 'UTF-8'),
            ':context_id' => $this->resolveIntTemplate($payload['context_id'] ?? null, $context),
        ];

        if ($this->calendarColumnExists('location')) {
            $columns[] = 'location';
            $values[] = ':location';
            $params[':location'] = $location !== '' ? mb_substr($location, 0, 255, 'UTF-8') : null;
        }
        if ($this->calendarColumnExists('notify_policy')) {
            $columns[] = 'notify_policy';
            $values[] = ':notify_policy';
            $params[':notify_policy'] = $notifyPolicy;
        }
        if ($this->calendarColumnExists('meeting_channel')) {
            $columns[] = 'meeting_channel';
            $values[] = ':meeting_channel';
            $params[':meeting_channel'] = $meetingChannel !== '' ? mb_substr($meetingChannel, 0, 32, 'UTF-8') : null;
        }
        if ($this->calendarColumnExists('meeting_link')) {
            $columns[] = 'meeting_link';
            $values[] = ':meeting_link';
            $params[':meeting_link'] = $meetingLink !== '' ? mb_substr($meetingLink, 0, 500, 'UTF-8') : null;
        }
        if ($this->calendarColumnExists('meeting_duration_minutes')) {
            $columns[] = 'meeting_duration_minutes';
            $values[] = ':meeting_duration_minutes';
            $params[':meeting_duration_minutes'] = $meetingDurationMinutes > 0 ? $meetingDurationMinutes : null;
        }
        if ($this->calendarColumnExists('reminder_policy')) {
            $columns[] = 'reminder_policy';
            $values[] = ':reminder_policy';
            $params[':reminder_policy'] = $reminderPolicy;
        }
        if ($this->calendarColumnExists('reminder_windows')) {
            $columns[] = 'reminder_windows';
            $values[] = ':reminder_windows';
            $params[':reminder_windows'] = $reminderPolicy === 'custom' ? $reminderWindows : null;
        }
        if ($this->calendarColumnExists('reminder_targets')) {
            $columns[] = 'reminder_targets';
            $values[] = ':reminder_targets';
            $params[':reminder_targets'] = $reminderPolicy === 'none' ? null : $reminderTargets;
        }

        if ($automationKey !== '' && $this->calendarColumnExists('automation_key')) {
            $columns[] = 'automation_key';
            $values[] = ':automation_key';
            $params[':automation_key'] = mb_substr($automationKey, 0, 190, 'UTF-8');
            $findStmt = $this->pdo->prepare('SELECT id FROM core_calendar_events WHERE automation_key = :automation_key LIMIT 1');
            $findStmt->execute([':automation_key' => $params[':automation_key']]);
            $existingId = (int) ($findStmt->fetchColumn() ?: 0);
            if ($existingId > 0) {
                $assignments = [];
                foreach ($columns as $index => $column) {
                    if ($column === 'automation_key') {
                        continue;
                    }
                    $assignments[] = $column . ' = ' . $values[$index];
                }
                $assignments[] = 'updated_at = CURRENT_TIMESTAMP';
                $updateStmt = $this->pdo->prepare('UPDATE core_calendar_events SET ' . implode(', ', $assignments) . ' WHERE id = :existing_id');
                $updateParams = $params;
                unset($updateParams[':automation_key']);
                $updateParams[':existing_id'] = $existingId;
                $updateStmt->execute($updateParams);
                return $existingId;
            }
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO core_calendar_events (' . implode(', ', $columns) . ')
            VALUES (' . implode(', ', $values) . ')
        ');
        $stmt->execute($params);

        return (int) $this->pdo->lastInsertId();
    }

    public function fireWebhook(string $event, array $payload): void
    {
        if (!function_exists('app_webhook')) {
            return;
        }
        $event = strtolower(trim($event));
        if ($event === '') {
            return;
        }
        app_webhook()->fire($event, $payload);
    }

    public function sendEmail(array $payload, array $context = []): void
    {
        $toEmail = strtolower(trim($this->renderTemplate((string) ($payload['to_email'] ?? ''), $context)));
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $subject = trim($this->renderTemplate((string) ($payload['subject'] ?? ''), $context));
        if ($subject === '') {
            return;
        }

        $toName = trim($this->renderTemplate((string) ($payload['to_name'] ?? ''), $context));
        $bodyText = trim($this->renderTemplate((string) ($payload['body_text'] ?? ''), $context));
        $bodyHtml = trim($this->renderTemplate((string) ($payload['body_html'] ?? ''), $context));
        $priority = max(1, min(10, (int) ($payload['priority'] ?? 5)));

        if ($bodyHtml === '') {
            $bodyHtml = system_mail_render($this->pdo, [
                'eyebrow' => $this->renderTemplate((string) ($payload['eyebrow'] ?? 'Recordatorio'), $context),
                'title' => $this->renderTemplate((string) ($payload['title'] ?? $subject), $context),
                'lead' => $this->renderTemplate((string) ($payload['lead'] ?? ''), $context),
                'accent' => (string) ($payload['accent'] ?? '#2563eb'),
                'accent_soft' => (string) ($payload['accent_soft'] ?? '#eff6ff'),
                'cta_label' => $this->renderTemplate((string) ($payload['cta_label'] ?? ''), $context),
                'cta_url' => $this->renderTemplate((string) ($payload['cta_url'] ?? ''), $context),
                'summary_rows' => $this->normalizeSummaryRows($payload['summary_rows'] ?? [], $context),
                'footer_text' => $this->renderTemplate((string) ($payload['footer_text'] ?? ''), $context),
            ]);
        }

        if ($bodyText === '') {
            $bodyText = $subject;
            $lead = trim($this->renderTemplate((string) ($payload['lead'] ?? ''), $context));
            if ($lead !== '') {
                $bodyText .= "\n\n" . $lead;
            }
            foreach ($this->normalizeSummaryRows($payload['summary_rows'] ?? [], $context) as $row) {
                $label = trim((string) ($row['label'] ?? ''));
                $value = trim((string) ($row['value'] ?? ''));
                if ($label !== '' && $value !== '') {
                    $bodyText .= "\n" . $label . ': ' . $value;
                }
            }
            $ctaUrl = trim($this->renderTemplate((string) ($payload['cta_url'] ?? ''), $context));
            if ($ctaUrl !== '') {
                $bodyText .= "\n\n" . $ctaUrl;
            }
        }

        smtp_mailer_transactional_send(
            $this->pdo,
            $toEmail,
            $subject,
            $bodyText,
            $bodyHtml,
            $toName !== '' ? $toName : null,
            [],
            $priority
        );
    }

    public function executeActions(array $actions, array $context = []): void
    {
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $type = strtolower(trim((string) ($action['type'] ?? '')));
            try {
                if ($type === 'notify_bell') {
                    $this->notifyBell($action, $context);
                } elseif ($type === 'create_task') {
                    $this->createTask($action, $context);
                } elseif ($type === 'create_note') {
                    $this->createNote($action, $context);
                } elseif ($type === 'create_calendar_event') {
                    $this->createCalendarEvent($action, $context);
                } elseif ($type === 'send_email') {
                    $this->sendEmail($action, $context);
                } elseif ($type === 'fire_webhook') {
                    $this->fireWebhook((string) ($action['event'] ?? ''), (array) ($action['payload'] ?? []));
                }
            } catch (\Throwable $e) {
                error_log('[ModuleAutomationService] action "' . $type . '" failed: ' . $e->getMessage());
            }
        }
    }

    private function renderTemplate(string $template, array $context): string
    {
        if ($template === '') {
            return '';
        }
        return (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/', function (array $m) use ($context): string {
            $path = (string) ($m[1] ?? '');
            if ($path === '') {
                return '';
            }
            $parts = explode('.', $path);
            $value = $context;
            foreach ($parts as $part) {
                if (!is_array($value) || !array_key_exists($part, $value)) {
                    return '';
                }
                $value = $value[$part];
            }
            if (is_scalar($value)) {
                return (string) $value;
            }
            return '';
        }, $template) ?? $template;
    }

    private function normalizeDateTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $formats = ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'];
        foreach ($formats as $format) {
            $dt = DateTimeImmutable::createFromFormat($format, $raw);
            if ($dt instanceof DateTimeImmutable) {
                return $dt->format('Y-m-d H:i:s');
            }
        }
        try {
            return (new DateTimeImmutable($raw))->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function resolveIntTemplate(mixed $value, array $context): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }
        if (is_float($value)) {
            return max(0, (int) $value);
        }
        $rendered = $this->renderTemplate((string) $value, $context);
        if (!is_numeric($rendered)) {
            return 0;
        }
        return max(0, (int) $rendered);
    }

    private function normalizeSummaryRows(mixed $rows, array $context): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $normalized = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = trim($this->renderTemplate((string) ($row['label'] ?? ''), $context));
            $value = trim($this->renderTemplate((string) ($row['value'] ?? ''), $context));
            if ($label === '' || $value === '') {
                continue;
            }
            $normalized[] = [
                'label' => $label,
                'value' => $value,
            ];
        }
        return $normalized;
    }

    private function normalizeTaskReminderPolicy(string $raw): string
    {
        $policy = strtolower(trim($raw));
        if (!in_array($policy, ['inherit', 'none', 'custom'], true)) {
            return 'inherit';
        }
        return $policy;
    }

    private function normalizeTaskReminderWindows(string $raw): ?string
    {
        $parts = preg_split('/[\s,;]+/u', strtolower(trim($raw))) ?: [];
        $valid = [];
        foreach ($parts as $part) {
            if (preg_match('/^\d+[mhd]$/', $part)) {
                $valid[$part] = $part;
            }
        }
        return $valid !== [] ? implode(',', array_values($valid)) : null;
    }

    private function normalizeTaskReminderTargets(mixed $raw): ?string
    {
        $items = is_array($raw) ? $raw : (preg_split('/[\s,;]+/u', strtolower(trim((string) $raw))) ?: []);
        $valid = [];
        foreach ($items as $item) {
            $target = strtolower(trim((string) $item));
            if (in_array($target, ['assignees', 'creator', 'client_staff'], true)) {
                $valid[$target] = $target;
            }
        }
        return $valid !== [] ? implode(',', array_values($valid)) : null;
    }

    private function normalizeCalendarReminderTargets(mixed $raw): ?string
    {
        $items = is_array($raw) ? $raw : (preg_split('/[\s,;]+/u', strtolower(trim((string) $raw))) ?: []);
        $valid = [];
        foreach ($items as $item) {
            $target = strtolower(trim((string) $item));
            if (in_array($target, ['owner', 'participants', 'client_staff'], true)) {
                $valid[$target] = $target;
            }
        }
        return $valid !== [] ? implode(',', array_values($valid)) : null;
    }

    private function taskColumnExists(string $column): bool
    {
        $cacheKey = 'tasks.' . $column;
        if (array_key_exists($cacheKey, $this->columnExistsCache)) {
            return $this->columnExistsCache[$cacheKey];
        }

        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->query('PRAGMA table_info(tasks)');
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
            ':table_name' => 'tasks',
            ':column_name' => $column,
        ]);
        return $this->columnExistsCache[$cacheKey] = ((int) $stmt->fetchColumn()) > 0;
    }

    private function calendarColumnExists(string $column): bool
    {
        $cacheKey = 'core_calendar_events.' . $column;
        if (array_key_exists($cacheKey, $this->columnExistsCache)) {
            return $this->columnExistsCache[$cacheKey];
        }

        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->query('PRAGMA table_info(core_calendar_events)');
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
            ':table_name' => 'core_calendar_events',
            ':column_name' => $column,
        ]);
        return $this->columnExistsCache[$cacheKey] = ((int) $stmt->fetchColumn()) > 0;
    }

    private function noteColumnExists(string $column): bool
    {
        $cacheKey = 'core_notes.' . $column;
        if (array_key_exists($cacheKey, $this->columnExistsCache)) {
            return $this->columnExistsCache[$cacheKey];
        }
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->query('PRAGMA table_info(core_notes)');
            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                if ((string) ($row['name'] ?? '') === $column) {
                    return $this->columnExistsCache[$cacheKey] = true;
                }
            }
            return $this->columnExistsCache[$cacheKey] = false;
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name');
        $stmt->execute([':table_name' => 'core_notes', ':column_name' => $column]);
        return $this->columnExistsCache[$cacheKey] = ((int) $stmt->fetchColumn()) > 0;
    }

    private function isCompletedTaskStatus(string $status): bool
    {
        return in_array(strtolower(trim($status)), ['realizada', 'completada'], true);
    }

    private function escalateModuleTask(array $task, array $payload, array $context, string $priority, ?string $dueAt): void
    {
        $taskId = (int) ($task['id'] ?? 0);
        if ($taskId <= 0) {
            return;
        }
        $dueMinutes = $this->resolveIntTemplate($payload['escalation_due_minutes'] ?? 0, $context);
        if ($dueMinutes > 0) {
            $dueAt = date('Y-m-d H:i:s', time() + ($dueMinutes * 60));
        }
        $current = strtolower(trim((string) ($task['priority'] ?? 'media')));
        $rank = ['baja' => 1, 'media' => 2, 'alta' => 3];
        $nextPriority = (($rank[$priority] ?? 2) > ($rank[$current] ?? 2)) ? $priority : $current;
        $sets = ['priority = :priority', 'updated_at = CURRENT_TIMESTAMP'];
        $params = [':priority' => $nextPriority, ':id' => $taskId];
        if ($dueAt !== null) {
            $sets[] = 'due_at = :due_at';
            $params[':due_at'] = $dueAt;
        }
        $stmt = $this->pdo->prepare('UPDATE tasks SET ' . implode(', ', $sets) . ' WHERE id = :id AND LOWER(COALESCE(status, \'\')) NOT IN (\'realizada\', \'completada\')');
        $stmt->execute($params);
    }
}
