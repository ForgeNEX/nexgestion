<?php
declare(strict_types=1);

namespace App\Webhook;

use PDO;
use Throwable;

final class CoreWebhookService
{
    public const EVENT_LABELS = [
        'client.created' => 'Cliente creado',
        'client.updated' => 'Cliente actualizado',
        'prospect.created' => 'Prospecto creado',
        'prospect.updated' => 'Prospecto actualizado',
        'prospect.converted' => 'Prospecto convertido',
        'ticket.created' => 'Ticket creado',
        'ticket.replied' => 'Ticket respondido por staff',
        'ticket.status_changed' => 'Estado de ticket actualizado',
        'ticket.closed' => 'Ticket cerrado',
        'ticket.reopened' => 'Ticket reabierto',
        'task.created' => 'Tarea creada',
        'task.updated' => 'Tarea actualizada',
        'task.completed' => 'Tarea completada',
        'task.assigned' => 'Tarea asignada o reasignada',
        'calendar.event.created' => 'Evento de calendario creado',
        'calendar.event.updated' => 'Evento de calendario actualizado',
        'calendar.event.cancelled' => 'Evento de calendario cancelado',
        'form.created' => 'Formulario creado',
        'form.updated' => 'Formulario actualizado',
        'form.deleted' => 'Formulario archivado o eliminado',
        'form.published' => 'Formulario publicado',
        'form.public_link.created' => 'Enlace público de formulario creado',
        'form.submission.created' => 'Respuesta de formulario recibida',
        'form.submission.updated' => 'Respuesta de formulario actualizada',
        'form.submission.assigned' => 'Respuesta de formulario asignada',
        'form.submission.linked' => 'Respuesta de formulario vinculada a cliente o prospecto',
        'agent.memory.created' => 'Memoria agentica creada',
        'agent.memory.updated' => 'Memoria agentica actualizada',
        'agent.memory.deleted' => 'Memoria agentica eliminada',
    ];

    public static function eventLabels(): array
    {
        return self::EVENT_LABELS;
    }

    public static function allowedEventNames(): array
    {
        return array_keys(self::EVENT_LABELS);
    }

    public static function fire(PDO $pdo, string $event, array $payload): void
    {
        $event = strtolower(trim($event));
        if ($event === '') {
            return;
        }

        try {
            (new WebhookDispatcher($pdo))->fire($event, $payload);
        } catch (Throwable) {
        }
    }

    public static function fireTaskEvent(PDO $pdo, string $event, int $taskId, array $meta = []): void
    {
        $task = self::taskPayload($pdo, $taskId);
        if ($task === []) {
            return;
        }
        self::fire($pdo, $event, array_merge(['task' => $task], $meta));
    }

    public static function fireTicketEvent(PDO $pdo, string $event, int $ticketId, array $meta = []): void
    {
        $ticket = self::ticketPayload($pdo, $ticketId);
        if ($ticket === []) {
            return;
        }
        self::fire($pdo, $event, array_merge(['ticket' => $ticket], $meta));
    }

    public static function fireCalendarEvent(PDO $pdo, string $event, int $eventId, array $meta = []): void
    {
        $calendarEvent = self::calendarEventPayload($pdo, $eventId);
        if ($calendarEvent === []) {
            return;
        }
        self::fire($pdo, $event, array_merge(['calendar_event' => $calendarEvent], $meta));
    }

    public static function taskPayload(PDO $pdo, int $taskId): array
    {
        if ($taskId <= 0) {
            return [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT
                    t.*,
                    c.name AS client_name,
                    p.name AS prospect_name
                FROM tasks t
                LEFT JOIN clients c ON c.id = t.client_id
                LEFT JOIN prospects p ON p.id = t.prospect_id
                WHERE t.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $taskId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if ($row === []) {
                return [];
            }

            $row['assignees'] = self::taskAssignees($pdo, $taskId);
            $row['assignee_ids'] = array_values(array_map(static fn(array $item): int => (int) ($item['id'] ?? 0), $row['assignees']));
            $row['labels'] = self::taskLabels($pdo, $taskId);

            return $row;
        } catch (Throwable) {
            return [];
        }
    }

    public static function ticketPayload(PDO $pdo, int $ticketId): array
    {
        if ($ticketId <= 0) {
            return [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT
                    t.*,
                    c.name AS client_name,
                    c.email AS client_email
                FROM mod_tickets t
                LEFT JOIN clients c ON c.id = t.client_id
                WHERE t.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $ticketId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if ($row === []) {
                return [];
            }

            $msgStmt = $pdo->prepare("
                SELECT id, user_id, message, is_staff_reply, created_at
                FROM mod_ticket_messages
                WHERE ticket_id = :ticket_id
                ORDER BY created_at DESC, id DESC
                LIMIT 1
            ");
            $msgStmt->execute([':ticket_id' => $ticketId]);
            $row['latest_message'] = $msgStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            return $row;
        } catch (Throwable) {
            return [];
        }
    }

    public static function calendarEventPayload(PDO $pdo, int $eventId): array
    {
        if ($eventId <= 0) {
            return [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT
                    e.*,
                    c.name AS client_name,
                    p.name AS prospect_name,
                    u.name AS owner_name
                FROM core_calendar_events e
                LEFT JOIN clients c ON c.id = e.client_id
                LEFT JOIN prospects p ON p.id = e.prospect_id
                LEFT JOIN users u ON u.id = e.owner_user_id
                WHERE e.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $eventId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if ($row === []) {
                return [];
            }

            $row['participant_ids'] = self::calendarParticipantIds($pdo, $eventId);
            $row['invitees'] = self::calendarInvitees($pdo, $eventId);
            return $row;
        } catch (Throwable) {
            return [];
        }
    }

    public static function taskAssigneeIds(PDO $pdo, int $taskId): array
    {
        $items = self::taskAssignees($pdo, $taskId);
        return array_values(array_map(static fn(array $item): int => (int) ($item['id'] ?? 0), $items));
    }

    private static function taskAssignees(PDO $pdo, int $taskId): array
    {
        if ($taskId <= 0) {
            return [];
        }
        try {
            $stmt = $pdo->prepare("
                SELECT u.id, u.name, u.email
                FROM task_assignments ta
                INNER JOIN users u ON u.id = ta.user_id
                WHERE ta.task_id = :task_id
                ORDER BY u.name ASC
            ");
            $stmt->execute([':task_id' => $taskId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    private static function taskLabels(PDO $pdo, int $taskId): array
    {
        if ($taskId <= 0) {
            return [];
        }
        try {
            $stmt = $pdo->prepare("
                SELECT tl.id, tl.name, tl.color
                FROM task_label_assignments tla
                INNER JOIN task_labels tl ON tl.id = tla.label_id
                WHERE tla.task_id = :task_id
                ORDER BY tl.name ASC
            ");
            $stmt->execute([':task_id' => $taskId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    private static function calendarParticipantIds(PDO $pdo, int $eventId): array
    {
        if ($eventId <= 0) {
            return [];
        }
        try {
            $stmt = $pdo->prepare('SELECT user_id FROM core_calendar_event_participants WHERE event_id = :event_id ORDER BY id ASC');
            $stmt->execute([':event_id' => $eventId]);
            return array_values(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
        } catch (Throwable) {
            return [];
        }
    }

    private static function calendarInvitees(PDO $pdo, int $eventId): array
    {
        if ($eventId <= 0) {
            return [];
        }
        try {
            $stmt = $pdo->prepare('
                SELECT name, email, role_label, invited_at
                FROM core_calendar_event_invitees
                WHERE event_id = :event_id
                ORDER BY id ASC
            ');
            $stmt->execute([':event_id' => $eventId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }
}
