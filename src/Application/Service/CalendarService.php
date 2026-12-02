<?php
declare(strict_types=1);

namespace App\Application\Service;

use App\Trash\TrashService;
use App\Webhook\CoreWebhookService;
use DateTimeImmutable;
use PDO;
use Throwable;

require_once __DIR__ . '/../../Calendar/calendar_events.php';
require_once __DIR__ . '/../../Calendar/calendar_notifications.php';
require_once __DIR__ . '/../../Mail/system_mail_template.php';
require_once __DIR__ . '/../../Mail/smtp_mailer.php';
require_once __DIR__ . '/../../Trash/TrashService.php';
require_once __DIR__ . '/../../../helpers.php';

class CalendarService
{
    public function __construct(private PDO $pdo)
    {
        $this->ensureEventIconColumn();
        $this->ensureEventVisibilityColumn();
        $this->ensureEventParticipantsTable();
    }

    public function fetchEventDetail(int $eventId, int $viewerUserId = 0): array
    {
        if ($eventId <= 0) {
            return $this->error('Evento inválido.', 422);
        }

        $stmt = $this->pdo->prepare("
            SELECT
                id, event_type, title, description, location, start_at, end_at, all_day, color, status, updated_at,
                notify_policy, client_id, prospect_id, owner_user_id, context, context_id,
                " . ($this->hasEventColumn('icon') ? 'icon' : 'NULL AS icon') . ",
                " . ($this->hasEventColumn('visibility_scope') ? 'visibility_scope' : "'shared' AS visibility_scope") . ",
                " . ($this->hasEventColumn('meeting_channel') ? 'meeting_channel' : 'NULL AS meeting_channel') . ",
                " . ($this->hasEventColumn('meeting_link') ? 'meeting_link' : 'NULL AS meeting_link') . ",
                " . ($this->hasEventColumn('meeting_duration_minutes') ? 'meeting_duration_minutes' : 'NULL AS meeting_duration_minutes') . ",
                " . ($this->hasEventColumn('reminder_policy') ? 'reminder_policy' : "'inherit' AS reminder_policy") . ",
                " . ($this->hasEventColumn('reminder_windows') ? 'reminder_windows' : 'NULL AS reminder_windows') . ",
                " . ($this->hasEventColumn('reminder_targets') ? 'reminder_targets' : 'NULL AS reminder_targets') . "
            FROM core_calendar_events
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $eventId]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$event) {
            return $this->error('No se encontró el evento.', 404);
        }
        if ($viewerUserId > 0 && !$this->canUserViewEventRow($event, $viewerUserId)) {
            return $this->error('No tienes acceso a este evento.', 403);
        }

        $event['icon'] = $this->normalizeEventIcon((string) ($event['icon'] ?? ''), (string) ($event['event_type'] ?? 'event'));
        $event['visibility_scope'] = $this->normalizeVisibilityScope((string) ($event['visibility_scope'] ?? 'shared'));
        $event['participant_ids'] = $this->fetchParticipantIds($eventId);
        $event['participants'] = $this->fetchParticipantsDetail($event['participant_ids']);
        $event['invitees'] = $this->fetchInvitees($eventId);
        $event['client_name'] = $this->fetchClientName((int) ($event['client_id'] ?? 0));
        $event['prospect_name'] = $this->fetchProspectName((int) ($event['prospect_id'] ?? 0));
        $event['owner_name'] = $this->fetchUserName((int) ($event['owner_user_id'] ?? 0));
        return $this->success($event);
    }

    public function createEvent(array $payload, int $actorUserId = 0): array
    {
        $normalized = $this->normalizeEventPayload($payload);
        if (!($normalized['ok'] ?? false)) {
            return $normalized;
        }
        $data = $normalized['data'];

        try {
            $automationKey = trim((string) ($data['automation_key'] ?? ''));
            if ($automationKey !== '' && $this->hasEventColumn('automation_key')) {
                $existingStmt = $this->pdo->prepare('SELECT id FROM core_calendar_events WHERE automation_key = :automation_key LIMIT 1');
                $existingStmt->execute([':automation_key' => mb_substr($automationKey, 0, 190, 'UTF-8')]);
                $existingId = (int) ($existingStmt->fetchColumn() ?: 0);
                if ($existingId > 0) {
                    return $this->success(['id' => $existingId, 'deduplicated' => true], 'Evento ya existente');
                }
            }

            $staffIds = $this->buildOverlapParticipantIds($data['event_type'], $data['participant_ids'], $actorUserId);
            $overlap = $this->findStaffOverlap($staffIds, $data['start_ts'], $data['end_ts'], 0);
            if ($overlap) {
                return $this->error('Horario ocupado por otro evento para el staff seleccionado.', 422, [
                    'conflict_event_id' => (int) ($overlap['id'] ?? 0),
                    'conflict_title' => (string) ($overlap['title'] ?? ''),
                ]);
            }

            $columns = ['event_type', 'title', 'description', 'location', 'start_at', 'end_at', 'all_day', 'color', 'status', 'notify_policy', 'client_id', 'prospect_id', 'owner_user_id', 'context', 'context_id', 'created_at', 'updated_at'];
            $values = [':event_type', ':title', ':description', ':location', ':start_at', ':end_at', ':all_day', ':color', ':status', ':notify_policy', ':client_id', ':prospect_id', ':owner_user_id', ':context', ':context_id', 'CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP'];
            $params = [
                ':event_type' => $data['event_type'],
                ':title' => $data['title'],
                ':description' => $data['description'] !== '' ? $data['description'] : null,
                ':location' => $data['location'] !== '' ? $data['location'] : null,
                ':start_at' => $data['start_at'],
                ':end_at' => $data['end_at'],
                ':all_day' => $data['all_day'] ? 1 : 0,
                ':color' => $data['color'],
                ':status' => 'active',
                ':notify_policy' => $data['notify_policy'],
                ':client_id' => $data['client_id'],
                ':prospect_id' => $data['prospect_id'],
                ':owner_user_id' => $actorUserId > 0 ? $actorUserId : null,
                ':context' => $data['context'],
                ':context_id' => $data['context_id'],
            ];
            $this->appendOptionalColumns($columns, $values, $params, $data);

            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('INSERT INTO core_calendar_events (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
            $stmt->execute($params);
            $newId = (int) $this->pdo->lastInsertId();
            $this->syncParticipants($newId, $data['participant_ids']);
            $this->syncInvitees($newId, $data['invitees']);
            $this->pdo->commit();

            try {
                calendar_notify_schedule_change($this->pdo, [
                    'title' => $data['title'],
                    'action' => 'creado',
                    'start_at' => $data['start_at'],
                    'end_at' => $data['end_at'],
                    'event_id' => $newId,
                    'client_id' => (int) ($data['client_id'] ?? 0),
                    'prospect_id' => (int) ($data['prospect_id'] ?? 0),
                    'owner_user_id' => $actorUserId,
                    'href' => 'router.php?view=calendario',
                    'notify_policy' => $data['notify_policy'],
                    'visibility_scope' => $data['visibility_scope'],
                ]);
            } catch (Throwable $notifyError) {
                error_log('calendar create notify warning: ' . $notifyError->getMessage());
            }
            CoreWebhookService::fireCalendarEvent($this->pdo, 'calendar.event.created', $newId, [
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
            ]);

            $inviteDelivery = null;
            try {
                if ($this->shouldSendInvites($payload, $data)) {
                    $inviteDelivery = $this->sendEventInvitations($newId, [
                        'targets' => $payload['invite_targets'] ?? [],
                        'force' => (bool) filter_var($payload['force_invite_send'] ?? false, FILTER_VALIDATE_BOOL),
                    ], $actorUserId);
                }
            } catch (Throwable $inviteError) {
                error_log('calendar create invite warning: ' . $inviteError->getMessage());
            }

            return $this->success([
                'id' => $newId,
                'invite_delivery' => $inviteDelivery,
            ], 'Evento creado');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $automationKey = trim((string) ($data['automation_key'] ?? ''));
            if ($automationKey !== '' && $this->hasEventColumn('automation_key')) {
                try {
                    $existingStmt = $this->pdo->prepare('SELECT id FROM core_calendar_events WHERE automation_key = :automation_key LIMIT 1');
                    $existingStmt->execute([':automation_key' => mb_substr($automationKey, 0, 190, 'UTF-8')]);
                    $existingId = (int) ($existingStmt->fetchColumn() ?: 0);
                    if ($existingId > 0) {
                        return $this->success(['id' => $existingId, 'deduplicated' => true], 'Evento ya existente');
                    }
                } catch (Throwable) {
                }
            }
            error_log('calendar create event error: ' . $e->getMessage());
            return $this->error('No se pudo crear el evento.', 500);
        }
    }

    public function createBookingBlock(array $payload, int $actorUserId = 0): array
    {
        $title = trim((string) ($payload['title'] ?? ''));
        $startAtRaw = trim((string) ($payload['start_at'] ?? ''));
        $endAtRaw = trim((string) ($payload['end_at'] ?? ''));
        $allDay = filter_var($payload['all_day'] ?? false, FILTER_VALIDATE_BOOL);
        if ($title === '') {
            $title = $allDay ? 'Bloqueo de citas' : 'Bloqueo horario citas';
        }

        $startTs = strtotime($startAtRaw);
        $endTs = $endAtRaw !== '' ? strtotime($endAtRaw) : false;
        if ($startTs === false) {
            return $this->error('La fecha inicial del bloqueo es inválida.', 422);
        }
        if ($endTs === false) {
            $endTs = $allDay ? ($startTs + 86399) : ($startTs + 3600);
        }
        if ($endTs <= $startTs) {
            $endTs = $allDay ? ($startTs + 86399) : ($startTs + 1800);
        }

        $ctx = $this->resolveContext(
            (string) ($payload['context_scope'] ?? 'global'),
            (int) ($payload['context_scope_id'] ?? 0),
            0,
            0
        );
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO core_calendar_events (
                    event_type, title, description, location, start_at, end_at, all_day, color, status,
                    notify_policy, client_id, prospect_id, owner_user_id, context, context_id,
                    created_at, updated_at
                ) VALUES (
                    \'booking_block\', :title, :description, NULL, :start_at, :end_at, :all_day, \'rose\', \'active\',
                    \'none\', NULL, NULL, :owner_user_id, :context, :context_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ');
            $stmt->execute([
                ':title' => $title,
                ':description' => 'Bloqueo operativo para disponibilidad de booking.',
                ':start_at' => date('Y-m-d H:i:s', $startTs),
                ':end_at' => date('Y-m-d H:i:s', $endTs),
                ':all_day' => $allDay ? 1 : 0,
                ':owner_user_id' => $actorUserId > 0 ? $actorUserId : null,
                ':context' => $ctx['scope'],
                ':context_id' => (int) $ctx['scope_id'],
            ]);

            return $this->success(['id' => (int) $this->pdo->lastInsertId()], 'Bloqueo de citas creado correctamente.');
        } catch (Throwable $e) {
            error_log('calendar create booking block error: ' . $e->getMessage());
            return $this->error('No se pudo crear el bloqueo de citas.', 500);
        }
    }

    public function updateEvent(int $eventId, array $payload, int $actorUserId = 0): array
    {
        if ($eventId <= 0) {
            return $this->error('Falta el evento a editar.', 422);
        }
        $exists = $this->fetchEventDetail($eventId);
        if (!($exists['ok'] ?? false)) {
            return $exists;
        }
        if ($actorUserId > 0 && !$this->canUserAccessEvent($eventId, $actorUserId, 'edit')) {
            return $this->error('No tienes permisos para editar este evento.', 403);
        }

        $normalized = $this->normalizeEventPayload($payload);
        if (!($normalized['ok'] ?? false)) {
            return $normalized;
        }
        $data = $normalized['data'];

        try {
            $ownerStmt = $this->pdo->prepare('SELECT owner_user_id FROM core_calendar_events WHERE id = :id LIMIT 1');
            $ownerStmt->execute([':id' => $eventId]);
            $ownerUserId = (int) ($ownerStmt->fetchColumn() ?: 0);
            $staffIds = $this->buildOverlapParticipantIds($data['event_type'], $data['participant_ids'], $ownerUserId > 0 ? $ownerUserId : $actorUserId);
            $overlap = $this->findStaffOverlap($staffIds, $data['start_ts'], $data['end_ts'], $eventId);
            if ($overlap) {
                return $this->error('Horario ocupado por otro evento para el staff seleccionado.', 422, [
                    'conflict_event_id' => (int) ($overlap['id'] ?? 0),
                    'conflict_title' => (string) ($overlap['title'] ?? ''),
                ]);
            }

            $setParts = [
                'event_type = :event_type',
                'title = :title',
                'description = :description',
                'location = :location',
                'start_at = :start_at',
                'end_at = :end_at',
                'all_day = :all_day',
                'color = :color',
                'notify_policy = :notify_policy',
                'client_id = :client_id',
                'prospect_id = :prospect_id',
                'context = :context',
                'context_id = :context_id',
                'updated_at = CURRENT_TIMESTAMP',
            ];
            $params = [
                ':id' => $eventId,
                ':event_type' => $data['event_type'],
                ':title' => $data['title'],
                ':description' => $data['description'] !== '' ? $data['description'] : null,
                ':location' => $data['location'] !== '' ? $data['location'] : null,
                ':start_at' => $data['start_at'],
                ':end_at' => $data['end_at'],
                ':all_day' => $data['all_day'] ? 1 : 0,
                ':color' => $data['color'],
                ':notify_policy' => $data['notify_policy'],
                ':client_id' => $data['client_id'],
                ':prospect_id' => $data['prospect_id'],
                ':context' => $data['context'],
                ':context_id' => $data['context_id'],
            ];
            $this->appendOptionalSetParts($setParts, $params, $data);

            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('UPDATE core_calendar_events SET ' . implode(', ', $setParts) . ' WHERE id = :id');
            $stmt->execute($params);
            $this->syncParticipants($eventId, $data['participant_ids']);
            $this->syncInvitees($eventId, $data['invitees']);
            $this->pdo->commit();

            calendar_notify_schedule_change($this->pdo, [
                'title' => $data['title'],
                'action' => 'actualizado',
                'start_at' => $data['start_at'],
                'end_at' => $data['end_at'],
                'event_id' => $eventId,
                'client_id' => (int) ($data['client_id'] ?? 0),
                'prospect_id' => (int) ($data['prospect_id'] ?? 0),
                'owner_user_id' => $actorUserId,
                'href' => 'router.php?view=calendario',
                'notify_policy' => $data['notify_policy'],
                'visibility_scope' => $data['visibility_scope'],
            ]);
            CoreWebhookService::fireCalendarEvent($this->pdo, 'calendar.event.updated', $eventId, [
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
            ]);

            $inviteDelivery = null;
            if ($this->shouldSendInvites($payload, $data)) {
                $inviteDelivery = $this->sendEventInvitations($eventId, [
                    'targets' => $payload['invite_targets'] ?? [],
                    'force' => (bool) filter_var($payload['force_invite_send'] ?? false, FILTER_VALIDATE_BOOL),
                ], $actorUserId);
            }

            return $this->success([
                'id' => $eventId,
                'event' => $this->fetchEventDetail($eventId)['data'] ?? ['id' => $eventId],
                'invite_delivery' => $inviteDelivery,
            ], 'Evento actualizado');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('calendar update event error: ' . $e->getMessage());
            return $this->error('No se pudo actualizar el evento.', 500);
        }
    }

    public function sendEventInvitations(int $eventId, array $options = [], int $actorUserId = 0): array
    {
        return $this->queueEventMailBatch($eventId, 'invite', $options, $actorUserId);
    }

    public function sendEventReminder(int $eventId, array $options = [], int $actorUserId = 0): array
    {
        return $this->queueEventMailBatch($eventId, 'reminder', $options, $actorUserId);
    }

    public function processQueuedEventMailBatch(int $eventId, string $kind, array $options = [], int $actorUserId = 0): array
    {
        return $this->deliverEventMailBatch($eventId, $kind, $options, $actorUserId);
    }

    public function deleteEvent(int $eventId, int $actorUserId = 0): array
    {
        if ($eventId <= 0) {
            return $this->error('Falta el evento a eliminar.', 422);
        }
        try {
            $stmtBefore = $this->pdo->prepare('SELECT id, title, start_at, end_at, client_id, prospect_id, owner_user_id, notify_policy, ' . ($this->hasEventColumn('visibility_scope') ? 'visibility_scope' : "'shared' AS visibility_scope") . ' FROM core_calendar_events WHERE id = :id LIMIT 1');
            $stmtBefore->execute([':id' => $eventId]);
            $evtBefore = $stmtBefore->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$evtBefore) {
                return $this->error('No se encontró el evento.', 404);
            }
            if ($actorUserId > 0 && !$this->canUserViewEventRow($evtBefore, $actorUserId, $eventId)) {
                return $this->error('No tienes permisos para eliminar este evento.', 403);
            }

            $trash = new TrashService($this->pdo);
            $trashResult = $trash->trash('calendar_event', $eventId, $actorUserId);
            if (!($trashResult['ok'] ?? false)) {
                return $this->error((string) ($trashResult['error'] ?? 'No se pudo eliminar el evento.'), 422);
            }

            calendar_notify_schedule_change($this->pdo, [
                'title' => (string) ($evtBefore['title'] ?? 'Evento'),
                'action' => 'cancelado',
                'start_at' => (string) ($evtBefore['start_at'] ?? ''),
                'end_at' => (string) ($evtBefore['end_at'] ?? ''),
                'event_id' => $eventId,
                'client_id' => (int) ($evtBefore['client_id'] ?? 0),
                'prospect_id' => (int) ($evtBefore['prospect_id'] ?? 0),
                'owner_user_id' => (int) ($evtBefore['owner_user_id'] ?? 0),
                'href' => 'router.php?view=calendario',
                'notify_policy' => (string) ($evtBefore['notify_policy'] ?? 'staff_and_clients'),
                'visibility_scope' => (string) ($evtBefore['visibility_scope'] ?? 'shared'),
            ]);
            CoreWebhookService::fire($this->pdo, 'calendar.event.cancelled', [
                'calendar_event' => $evtBefore,
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
            ]);

            return $this->success(['id' => $eventId], 'Evento eliminado');
        } catch (Throwable $e) {
            error_log('calendar delete event error: ' . $e->getMessage());
            return $this->error('No se pudo eliminar el evento.', 500);
        }
    }

    public function moveEvent(int $eventId, string $startAtRaw): array
    {
        if ($eventId <= 0 || trim($startAtRaw) === '') {
            return $this->error('Faltan datos para mover el evento.', 422);
        }
        $startTs = strtotime($startAtRaw);
        if ($startTs === false) {
            return $this->error('Fecha/hora de destino no válida.', 422);
        }

        try {
            $stmt = $this->pdo->prepare('SELECT id, event_type, title, start_at, end_at, client_id, prospect_id, owner_user_id, notify_policy, ' . ($this->hasEventColumn('visibility_scope') ? 'visibility_scope' : "'shared' AS visibility_scope") . ' FROM core_calendar_events WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $eventId]);
            $evt = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$evt) {
                return $this->error('No se encontró el evento.', 404);
            }

            $oldStart = strtotime((string) ($evt['start_at'] ?? ''));
            $oldEnd = strtotime((string) ($evt['end_at'] ?? ''));
            $duration = ($oldStart !== false && $oldEnd !== false && $oldEnd >= $oldStart) ? ($oldEnd - $oldStart) : 3600;
            $newEnd = $startTs + max(0, $duration);

            $staffIds = $this->buildOverlapParticipantIds(
                (string) ($evt['event_type'] ?? 'event'),
                $this->fetchParticipantIds($eventId),
                (int) ($evt['owner_user_id'] ?? 0)
            );
            $overlap = $this->findStaffOverlap($staffIds, $startTs, $newEnd, $eventId);
            if ($overlap) {
                return $this->error('No se puede mover: cruza otro evento del mismo staff.', 422, [
                    'conflict_event_id' => (int) ($overlap['id'] ?? 0),
                    'conflict_title' => (string) ($overlap['title'] ?? ''),
                    'conflict_start_at' => trim((string) ($overlap['start_at'] ?? '')),
                    'conflict_end_at' => trim((string) ($overlap['end_at'] ?? '')),
                ]);
            }

            $upd = $this->pdo->prepare('
                UPDATE core_calendar_events
                SET start_at = :start_at,
                    end_at = :end_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $upd->execute([
                ':id' => $eventId,
                ':start_at' => date('Y-m-d H:i:s', $startTs),
                ':end_at' => date('Y-m-d H:i:s', $newEnd),
            ]);

            calendar_notify_schedule_change($this->pdo, [
                'title' => trim((string) ($evt['title'] ?? 'Evento')),
                'action' => 'reprogramado',
                'start_at' => date('Y-m-d H:i:s', $startTs),
                'end_at' => date('Y-m-d H:i:s', $newEnd),
                'event_id' => $eventId,
                'client_id' => (int) ($evt['client_id'] ?? 0),
                'prospect_id' => (int) ($evt['prospect_id'] ?? 0),
                'owner_user_id' => (int) ($evt['owner_user_id'] ?? 0),
                'href' => 'router.php?view=calendario',
                'notify_policy' => (string) ($evt['notify_policy'] ?? 'staff_and_clients'),
                'visibility_scope' => (string) ($evt['visibility_scope'] ?? 'shared'),
            ]);
            CoreWebhookService::fireCalendarEvent($this->pdo, 'calendar.event.updated', $eventId, [
                'actor_user_id' => null,
                'change_type' => 'moved',
            ]);

            return $this->success([
                'id' => $eventId,
                'start_at' => date('Y-m-d H:i:s', $startTs),
                'end_at' => date('Y-m-d H:i:s', $newEnd),
            ], 'Evento movido');
        } catch (Throwable $e) {
            error_log('calendar move event error: ' . $e->getMessage());
            return $this->error('No se pudo mover el evento.', 500);
        }
    }

    public function resizeEvent(int $eventId, int $deltaMinutes, ?string $startAtRaw = null, ?string $endAtRaw = null): array
    {
        if ($eventId <= 0 || $deltaMinutes === 0) {
            return $this->error('Faltan datos para redimensionar el evento.', 422);
        }
        if ($deltaMinutes < -240 || $deltaMinutes > 240) {
            return $this->error('El ajuste de duración está fuera de rango permitido.', 422);
        }

        try {
            $stmt = $this->pdo->prepare('SELECT id, event_type, title, start_at, end_at, client_id, prospect_id, owner_user_id, notify_policy, ' . ($this->hasEventColumn('visibility_scope') ? 'visibility_scope' : "'shared' AS visibility_scope") . ' FROM core_calendar_events WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $eventId]);
            $evt = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$evt) {
                return $this->error('No se encontró el evento.', 404);
            }

            $baseStart = trim((string) $startAtRaw) !== '' ? strtotime((string) $startAtRaw) : strtotime((string) ($evt['start_at'] ?? ''));
            $baseEnd = trim((string) $endAtRaw) !== '' ? strtotime((string) $endAtRaw) : strtotime((string) ($evt['end_at'] ?? ''));
            if ($baseStart === false || $baseEnd === false) {
                return $this->error('Rango de evento inválido.', 422);
            }
            $newEnd = max($baseStart, $baseEnd + ($deltaMinutes * 60));

            $staffIds = $this->buildOverlapParticipantIds(
                (string) ($evt['event_type'] ?? 'event'),
                $this->fetchParticipantIds($eventId),
                (int) ($evt['owner_user_id'] ?? 0)
            );
            $overlap = $this->findStaffOverlap($staffIds, $baseStart, $newEnd, $eventId);
            if ($overlap) {
                return $this->error('No se puede redimensionar: cruza otro evento del mismo staff.', 422, [
                    'conflict_event_id' => (int) ($overlap['id'] ?? 0),
                    'conflict_title' => (string) ($overlap['title'] ?? ''),
                    'conflict_start_at' => trim((string) ($overlap['start_at'] ?? '')),
                    'conflict_end_at' => trim((string) ($overlap['end_at'] ?? '')),
                ]);
            }

            $upd = $this->pdo->prepare('UPDATE core_calendar_events SET end_at = :end_at, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $upd->execute([
                ':id' => $eventId,
                ':end_at' => date('Y-m-d H:i:s', $newEnd),
            ]);

            calendar_notify_schedule_change($this->pdo, [
                'title' => trim((string) ($evt['title'] ?? 'Evento')),
                'action' => 'reprogramado',
                'start_at' => date('Y-m-d H:i:s', $baseStart),
                'end_at' => date('Y-m-d H:i:s', $newEnd),
                'event_id' => $eventId,
                'client_id' => (int) ($evt['client_id'] ?? 0),
                'prospect_id' => (int) ($evt['prospect_id'] ?? 0),
                'owner_user_id' => (int) ($evt['owner_user_id'] ?? 0),
                'href' => 'router.php?view=calendario',
                'notify_policy' => (string) ($evt['notify_policy'] ?? 'staff_and_clients'),
                'visibility_scope' => (string) ($evt['visibility_scope'] ?? 'shared'),
            ]);
            CoreWebhookService::fireCalendarEvent($this->pdo, 'calendar.event.updated', $eventId, [
                'actor_user_id' => null,
                'change_type' => 'resized',
            ]);

            return $this->success([
                'id' => $eventId,
                'start_at' => date('Y-m-d H:i:s', $baseStart),
                'end_at' => date('Y-m-d H:i:s', $newEnd),
            ], 'Evento redimensionado');
        } catch (Throwable $e) {
            error_log('calendar resize event error: ' . $e->getMessage());
            return $this->error('No se pudo redimensionar el evento.', 500);
        }
    }

    private function normalizeEventPayload(array $payload): array
    {
        $eventType = strtolower(trim((string) ($payload['event_type'] ?? 'event')));
        if ($eventType === 'reunion') {
            $eventType = 'meeting';
        }
        if (!in_array($eventType, ['event', 'task', 'note', 'meeting', 'reunion'], true)) {
            $eventType = 'event';
        }

        $title = trim((string) ($payload['title'] ?? $payload['name'] ?? $payload['event_name'] ?? ''));
        $startAtRaw = trim((string) ($payload['start_at'] ?? $payload['start'] ?? $payload['start_date'] ?? $payload['starts_at'] ?? ''));
        $endAtRaw = trim((string) ($payload['end_at'] ?? $payload['end'] ?? $payload['end_date'] ?? $payload['ends_at'] ?? ''));
        $allDay = filter_var($payload['all_day'] ?? false, FILTER_VALIDATE_BOOL);
        $color = strtolower(trim((string) ($payload['color'] ?? 'indigo')));
        if (!in_array($color, ['indigo', 'emerald', 'blue', 'amber', 'rose', 'slate'], true)) {
            $color = 'indigo';
        }
        $icon = $this->normalizeEventIcon((string) ($payload['icon'] ?? ''), $eventType);
        if ($title === '' || $startAtRaw === '') {
            return $this->error('Título y fecha de inicio son obligatorios.', 422);
        }

        $startTs = strtotime($startAtRaw);
        $endTs = $endAtRaw !== '' ? strtotime($endAtRaw) : false;
        if ($startTs === false) {
            return $this->error('Fecha de inicio inválida.', 422);
        }
        if ($endTs === false) {
            $endTs = $allDay ? ($startTs + 86399) : ($startTs + 3600);
        }
        if ($endTs < $startTs) {
            $endTs = $startTs;
        }

        $ctx = $this->resolveContext(
            (string) ($payload['context_scope'] ?? 'global'),
            (int) ($payload['context_scope_id'] ?? 0),
            (int) ($payload['client_id'] ?? 0),
            (int) ($payload['prospect_id'] ?? 0)
        );

        $description = trim((string) ($payload['description'] ?? ''));
        $location = trim((string) ($payload['location'] ?? ''));
        $participantIds = $this->parseStaffIds($payload['staff_user_ids'] ?? ($payload['participant_ids'] ?? []));
        $invitees = $this->parseInvitees($payload['guest_emails'] ?? ($payload['invitees'] ?? ($payload['participant_emails'] ?? [])));
        $notifyPolicy = $this->normalizeNotifyPolicy((string) ($payload['notify_policy'] ?? ''), $eventType);
        $visibilityScope = $this->normalizeVisibilityScope((string) ($payload['visibility_scope'] ?? 'shared'), $eventType);
        $meetingChannel = trim((string) ($payload['meeting_channel'] ?? ''));
        $meetingLink = trim((string) ($payload['meeting_link'] ?? ''));
        $meetingDurationMinutes = max(0, (int) ($payload['meeting_duration_minutes'] ?? 0));
        $reminderPolicy = $this->normalizeReminderPolicy((string) ($payload['reminder_policy'] ?? 'inherit'));
        $reminderWindows = $this->normalizeReminderWindows($payload['reminder_windows'] ?? '');
        $reminderTargets = $this->normalizeReminderTargets($payload['reminder_targets'] ?? []);
        $automationKey = trim((string) ($payload['automation_key'] ?? ''));

        $notifyTemplatePolicy = $this->notifyTemplateToPolicy((string) ($payload['notify_template'] ?? ''), $eventType);
        if ($notifyTemplatePolicy !== null) {
            $notifyPolicy = $this->normalizeNotifyPolicy($notifyTemplatePolicy, $eventType);
        }

        if ($eventType !== 'meeting') {
            $meetingChannel = '';
            $meetingLink = '';
            $meetingDurationMinutes = 0;
            $reminderPolicy = 'inherit';
            $reminderWindows = null;
            $reminderTargets = null;
            $invitees = [];
        }

        $hasLinkedContact = (($ctx['client_id'] ?? null) !== null) || (($ctx['prospect_id'] ?? null) !== null);
        if ($eventType === 'meeting' && $location === '' && $meetingLink === '' && empty($participantIds) && empty($invitees) && !$hasLinkedContact) {
            return $this->error('Una reunión requiere ubicación/enlace o al menos un participante de staff.', 422);
        }

        return $this->success([
            'event_type' => $eventType,
            'title' => $title,
            'description' => $description,
            'location' => $location,
            'start_at' => date('Y-m-d H:i:s', $startTs),
            'end_at' => date('Y-m-d H:i:s', $endTs),
            'start_ts' => $startTs,
            'end_ts' => $endTs,
            'all_day' => $allDay,
            'color' => $color,
            'icon' => $icon,
            'notify_policy' => $notifyPolicy,
            'visibility_scope' => $visibilityScope,
            'client_id' => $ctx['client_id'],
            'prospect_id' => $ctx['prospect_id'],
            'context' => $ctx['scope'],
            'context_id' => $ctx['scope_id'],
            'participant_ids' => $participantIds,
            'invitees' => $invitees,
            'meeting_channel' => $meetingChannel,
            'meeting_link' => $meetingLink,
            'meeting_duration_minutes' => $meetingDurationMinutes,
            'reminder_policy' => $reminderPolicy,
            'reminder_windows' => $reminderWindows,
            'reminder_targets' => $reminderTargets,
            'automation_key' => $automationKey !== '' ? mb_substr($automationKey, 0, 190, 'UTF-8') : '',
        ]);
    }

    private function fetchParticipantIds(int $eventId): array
    {
        if (!$this->hasParticipantsTable()) {
            return [];
        }
        $participants = [];
        try {
            $stmt = $this->pdo->prepare('SELECT user_id FROM core_calendar_event_participants WHERE event_id = :event_id ORDER BY id ASC');
            $stmt->execute([':event_id' => $eventId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $uid = (int) ($row['user_id'] ?? 0);
                if ($uid > 0) {
                    $participants[] = $uid;
                }
            }
        } catch (Throwable) {
            $participants = [];
        }
        return array_values(array_unique($participants));
    }

    private function syncParticipants(int $eventId, array $participantIds): void
    {
        if (!$this->hasParticipantsTable()) {
            return;
        }
        $this->pdo->prepare('DELETE FROM core_calendar_event_participants WHERE event_id = :event_id')->execute([':event_id' => $eventId]);
        if ($participantIds === []) {
            return;
        }
        $ins = $this->pdo->prepare('INSERT INTO core_calendar_event_participants (event_id, user_id, role_label, created_at) VALUES (:event_id, :user_id, :role_label, CURRENT_TIMESTAMP)');
        foreach ($participantIds as $uid) {
            $uid = (int) $uid;
            if ($uid <= 0) {
                continue;
            }
            $ins->execute([
                ':event_id' => $eventId,
                ':user_id' => $uid,
                ':role_label' => 'staff',
            ]);
        }
    }

    private function fetchInvitees(int $eventId): array
    {
        if (!$this->hasInviteesTable()) {
            return [];
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT email, display_name, invite_role
                FROM core_calendar_event_invitees
                WHERE event_id = :event_id
                ORDER BY id ASC
            ');
            $stmt->execute([':event_id' => $eventId]);
            $items = [];
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $items[] = [
                    'email' => $email,
                    'name' => trim((string) ($row['display_name'] ?? '')),
                    'role' => trim((string) ($row['invite_role'] ?? 'guest')) ?: 'guest',
                ];
            }
            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    private function fetchParticipantsDetail(array $participantIds): array
    {
        $ids = array_values(array_unique(array_map(static fn($id): int => (int) $id, $participantIds)));
        $ids = array_values(array_filter($ids, static fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }

        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->pdo->prepare("SELECT id, name FROM users WHERE id IN ($placeholders) ORDER BY name ASC");
            $stmt->execute($ids);
            $items = [];
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $userId = (int) ($row['id'] ?? 0);
                if ($userId <= 0) {
                    continue;
                }
                $items[] = [
                    'id' => $userId,
                    'name' => trim((string) ($row['name'] ?? '')) ?: ('Usuario #' . $userId),
                ];
            }
            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    private function fetchClientName(int $clientId): string
    {
        if ($clientId <= 0) {
            return '';
        }

        try {
            $stmt = $this->pdo->prepare('SELECT name FROM clients WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $clientId]);
            return trim((string) ($stmt->fetchColumn() ?: ''));
        } catch (Throwable) {
            return '';
        }
    }

    private function fetchProspectName(int $prospectId): string
    {
        if ($prospectId <= 0) {
            return '';
        }

        try {
            $stmt = $this->pdo->prepare('SELECT name FROM prospects WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $prospectId]);
            return trim((string) ($stmt->fetchColumn() ?: ''));
        } catch (Throwable) {
            return '';
        }
    }

    private function fetchUserName(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        try {
            $stmt = $this->pdo->prepare('SELECT name FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $userId]);
            return trim((string) ($stmt->fetchColumn() ?: ''));
        } catch (Throwable) {
            return '';
        }
    }

    private function syncInvitees(int $eventId, array $invitees): void
    {
        if (!$this->hasInviteesTable()) {
            return;
        }

        $this->pdo->prepare('DELETE FROM core_calendar_event_invitees WHERE event_id = :event_id')->execute([':event_id' => $eventId]);
        if ($invitees === []) {
            return;
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO core_calendar_event_invitees (event_id, email, display_name, invite_role, created_at, updated_at)
            VALUES (:event_id, :email, :display_name, :invite_role, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');
        foreach ($invitees as $invitee) {
            if (!is_array($invitee)) {
                continue;
            }
            $email = strtolower(trim((string) ($invitee['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $stmt->execute([
                ':event_id' => $eventId,
                ':email' => $email,
                ':display_name' => trim((string) ($invitee['name'] ?? '')) ?: null,
                ':invite_role' => trim((string) ($invitee['role'] ?? 'guest')) ?: 'guest',
            ]);
        }
    }

    private function resolveContext(string $scopeRaw, int $scopeIdRaw, int $clientIdRaw, int $prospectIdRaw): array
    {
        $scope = strtolower(trim($scopeRaw));
        if (!in_array($scope, ['global', 'client', 'prospect', 'module'], true)) {
            $scope = 'global';
        }
        $scopeId = max(0, $scopeIdRaw);
        $clientId = max(0, $clientIdRaw);
        $prospectId = max(0, $prospectIdRaw);

        if ($scope === 'client' && $scopeId > 0) {
            $clientId = $scopeId;
            $prospectId = 0;
        } elseif ($scope === 'prospect' && $scopeId > 0) {
            $prospectId = $scopeId;
            $clientId = 0;
        } elseif ($scope === 'module' && $scopeId > 0) {
            // Los módulos externos pueden usar el contexto del calendario sin
            // forzar una relación con cliente/prospecto.
        } elseif ($scope !== 'global') {
            if ($clientId > 0) {
                $scope = 'client';
                $scopeId = $clientId;
            } elseif ($prospectId > 0) {
                $scope = 'prospect';
                $scopeId = $prospectId;
            } else {
                $scope = 'global';
                $scopeId = 0;
            }
        } else {
            if ($clientId > 0) {
                $scope = 'client';
                $scopeId = $clientId;
                $prospectId = 0;
            } elseif ($prospectId > 0) {
                $scope = 'prospect';
                $scopeId = $prospectId;
                $clientId = 0;
            }
        }

        return [
            'scope' => $scope,
            'scope_id' => $scopeId,
            'client_id' => $clientId > 0 ? $clientId : null,
            'prospect_id' => $prospectId > 0 ? $prospectId : null,
        ];
    }

    private function parseStaffIds(array|string $raw): array
    {
        $chunks = is_array($raw) ? $raw : (preg_split('/[,\s;]+/', trim((string) $raw)) ?: []);
        $out = [];
        foreach ($chunks as $chunk) {
            $id = (int) $chunk;
            if ($id > 0) {
                $out[$id] = $id;
            }
        }
        return array_values($out);
    }

    private function parseInvitees(array|string $raw): array
    {
        $items = [];
        if (is_array($raw)) {
            foreach ($raw as $entry) {
                if (is_array($entry)) {
                    $email = strtolower(trim((string) ($entry['email'] ?? '')));
                    $name = trim((string) ($entry['name'] ?? ($entry['display_name'] ?? '')));
                    $role = trim((string) ($entry['role'] ?? 'guest')) ?: 'guest';
                    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $items[$email] = ['email' => $email, 'name' => $name, 'role' => $role];
                    }
                    continue;
                }
                $entry = trim((string) $entry);
                if ($entry !== '' && filter_var($entry, FILTER_VALIDATE_EMAIL)) {
                    $email = strtolower($entry);
                    $items[$email] = ['email' => $email, 'name' => '', 'role' => 'guest'];
                }
            }
            return array_values($items);
        }

        $chunks = preg_split('/[\r\n,;]+/u', trim((string) $raw)) ?: [];
        foreach ($chunks as $chunk) {
            $value = trim((string) $chunk);
            if ($value === '') {
                continue;
            }
            $name = '';
            $email = $value;
            if (preg_match('/^(.*?)<([^>]+)>$/', $value, $matches)) {
                $name = trim((string) ($matches[1] ?? ''));
                $email = trim((string) ($matches[2] ?? ''));
            }
            $email = strtolower($email);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $items[$email] = ['email' => $email, 'name' => $name, 'role' => 'guest'];
        }
        return array_values($items);
    }

    private function normalizeNotifyPolicy(string $raw, string $eventType = 'event'): string
    {
        $value = strtolower(trim($raw));
        if ($value === '') {
            if (in_array($eventType, ['task', 'note'], true)) {
                return 'staff_only';
            }
            return 'staff_and_clients';
        }
        if (!in_array($value, ['staff_only', 'clients_only', 'staff_and_clients', 'none'], true)) {
            return in_array($eventType, ['task', 'note'], true) ? 'staff_only' : 'staff_and_clients';
        }
        return $value;
    }

    private function normalizeVisibilityScope(string $raw, string $eventType = 'event'): string
    {
        if (in_array(strtolower(trim($eventType)), ['task', 'tarea'], true)) {
            return 'shared';
        }
        $value = strtolower(trim($raw));
        return in_array($value, ['shared', 'private'], true) ? $value : 'shared';
    }

    private function notifyTemplateToPolicy(string $template, string $eventType = 'event'): ?string
    {
        $value = strtolower(trim($template));
        if ($value === '' || $value === 'custom') {
            return null;
        }
        if ($value === 'auto_by_type') {
            return in_array($eventType, ['task', 'note'], true) ? 'staff_only' : 'staff_and_clients';
        }
        $map = [
            'internal' => 'staff_only',
            'client_facing' => 'staff_and_clients',
            'client_only' => 'clients_only',
            'silent' => 'none',
        ];
        return $map[$value] ?? null;
    }

    private function normalizeReminderPolicy(string $raw): string
    {
        $value = strtolower(trim($raw));
        return in_array($value, ['inherit', 'none', 'custom'], true) ? $value : 'inherit';
    }

    private function normalizeReminderWindows(array|string $value): ?string
    {
        $items = is_array($value) ? $value : (preg_split('/[\s,;]+/u', strtolower(trim((string) $value))) ?: []);
        $valid = [];
        foreach ($items as $item) {
            $token = strtolower(trim((string) $item));
            if (preg_match('/^\d+[mhd]$/', $token)) {
                $valid[$token] = $token;
            }
        }
        return $valid !== [] ? implode(',', array_values($valid)) : null;
    }

    private function normalizeReminderTargets(array|string $value): ?string
    {
        $items = is_array($value) ? $value : (preg_split('/[\s,;]+/u', strtolower(trim((string) $value))) ?: []);
        $valid = [];
        foreach ($items as $item) {
            $token = strtolower(trim((string) $item));
            if (in_array($token, ['owner', 'participants', 'client_staff'], true)) {
                $valid[$token] = $token;
            }
        }
        return $valid !== [] ? implode(',', array_values($valid)) : null;
    }

    private function buildOverlapParticipantIds(string $eventType, array $participantIds, int $ownerUserId = 0): array
    {
        $normalized = array_values(array_unique(array_filter(array_map('intval', $participantIds), static fn ($v) => $v > 0)));
        $type = strtolower(trim($eventType));
        if (in_array($type, ['task', 'note'], true) && $ownerUserId > 0) {
            $normalized[] = $ownerUserId;
        }
        return array_values(array_unique($normalized));
    }

    private function findStaffOverlap(array $userIds, int $startTs, int $endTs, int $ignoreEventId = 0): ?array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn ($v) => $v > 0)));
        if (empty($userIds)) {
            return null;
        }

        $params = [
            ':start_at' => date('Y-m-d H:i:s', $startTs),
            ':end_at' => date('Y-m-d H:i:s', $endTs),
        ];
        $ownerPlaceholders = [];
        $participantPlaceholders = [];
        foreach ($userIds as $idx => $userId) {
            $ownerKey = ':owner_u' . $idx;
            $participantKey = ':participant_u' . $idx;
            $ownerPlaceholders[] = $ownerKey;
            $participantPlaceholders[] = $participantKey;
            $params[$ownerKey] = $userId;
            $params[$participantKey] = $userId;
        }
        $ignoreSql = '';
        if ($ignoreEventId > 0) {
            $ignoreSql = 'AND e.id <> :ignore_event_id';
            $params[':ignore_event_id'] = $ignoreEventId;
        }

        if ($this->hasParticipantsTable()) {
            $sql = '
                SELECT e.id, e.title, e.start_at, e.end_at
                FROM core_calendar_events e
                LEFT JOIN core_calendar_event_participants p ON p.event_id = e.id
                WHERE e.status = :status
                  AND e.start_at < :end_at
                  AND e.end_at > :start_at
                  ' . $ignoreSql . '
                  AND (
                      e.owner_user_id IN (' . implode(', ', $ownerPlaceholders) . ')
                      OR p.user_id IN (' . implode(', ', $participantPlaceholders) . ')
                  )
                ORDER BY e.start_at ASC, e.id ASC
                LIMIT 1
            ';
        } else {
            $sql = '
                SELECT e.id, e.title, e.start_at, e.end_at
                FROM core_calendar_events e
                WHERE e.status = :status
                  AND e.start_at < :end_at
                  AND e.end_at > :start_at
                  ' . $ignoreSql . '
                  AND e.owner_user_id IN (' . implode(', ', $ownerPlaceholders) . ')
                ORDER BY e.start_at ASC, e.id ASC
                LIMIT 1
            ';
        }
        $params[':status'] = 'active';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        return $row ?: null;
    }

    private function appendOptionalColumns(array &$columns, array &$values, array &$params, array $data): void
    {
        if ($this->hasEventColumn('automation_key') && trim((string) ($data['automation_key'] ?? '')) !== '') {
            $columns[] = 'automation_key';
            $values[] = ':automation_key';
            $params[':automation_key'] = $data['automation_key'];
        }
        if ($this->hasEventColumn('icon')) {
            $columns[] = 'icon';
            $values[] = ':icon';
            $params[':icon'] = $data['icon'] !== '' ? $data['icon'] : null;
        }
        if ($this->hasEventColumn('visibility_scope')) {
            $columns[] = 'visibility_scope';
            $values[] = ':visibility_scope';
            $params[':visibility_scope'] = $data['visibility_scope'];
        }
        if ($this->hasEventColumn('meeting_channel')) {
            $columns[] = 'meeting_channel';
            $values[] = ':meeting_channel';
            $params[':meeting_channel'] = $data['meeting_channel'] !== '' ? $data['meeting_channel'] : null;
        }
        if ($this->hasEventColumn('meeting_link')) {
            $columns[] = 'meeting_link';
            $values[] = ':meeting_link';
            $params[':meeting_link'] = $data['meeting_link'] !== '' ? $data['meeting_link'] : null;
        }
        if ($this->hasEventColumn('meeting_duration_minutes')) {
            $columns[] = 'meeting_duration_minutes';
            $values[] = ':meeting_duration_minutes';
            $params[':meeting_duration_minutes'] = $data['meeting_duration_minutes'] > 0 ? $data['meeting_duration_minutes'] : null;
        }
        if ($this->hasEventColumn('reminder_policy')) {
            $columns[] = 'reminder_policy';
            $values[] = ':reminder_policy';
            $params[':reminder_policy'] = $data['reminder_policy'];
        }
        if ($this->hasEventColumn('reminder_windows')) {
            $columns[] = 'reminder_windows';
            $values[] = ':reminder_windows';
            $params[':reminder_windows'] = $data['reminder_policy'] === 'custom' ? $data['reminder_windows'] : null;
        }
        if ($this->hasEventColumn('reminder_targets')) {
            $columns[] = 'reminder_targets';
            $values[] = ':reminder_targets';
            $params[':reminder_targets'] = $data['reminder_policy'] === 'none' ? null : $data['reminder_targets'];
        }
    }

    private function appendOptionalSetParts(array &$setParts, array &$params, array $data): void
    {
        if ($this->hasEventColumn('icon')) {
            $setParts[] = 'icon = :icon';
            $params[':icon'] = $data['icon'] !== '' ? $data['icon'] : null;
        }
        if ($this->hasEventColumn('visibility_scope')) {
            $setParts[] = 'visibility_scope = :visibility_scope';
            $params[':visibility_scope'] = $data['visibility_scope'];
        }
        if ($this->hasEventColumn('meeting_channel')) {
            $setParts[] = 'meeting_channel = :meeting_channel';
            $params[':meeting_channel'] = $data['meeting_channel'] !== '' ? $data['meeting_channel'] : null;
        }
        if ($this->hasEventColumn('meeting_link')) {
            $setParts[] = 'meeting_link = :meeting_link';
            $params[':meeting_link'] = $data['meeting_link'] !== '' ? $data['meeting_link'] : null;
        }
        if ($this->hasEventColumn('meeting_duration_minutes')) {
            $setParts[] = 'meeting_duration_minutes = :meeting_duration_minutes';
            $params[':meeting_duration_minutes'] = $data['meeting_duration_minutes'] > 0 ? $data['meeting_duration_minutes'] : null;
        }
        if ($this->hasEventColumn('reminder_policy')) {
            $setParts[] = 'reminder_policy = :reminder_policy';
            $params[':reminder_policy'] = $data['reminder_policy'];
        }
        if ($this->hasEventColumn('reminder_windows')) {
            $setParts[] = 'reminder_windows = :reminder_windows';
            $params[':reminder_windows'] = $data['reminder_policy'] === 'custom' ? $data['reminder_windows'] : null;
        }
        if ($this->hasEventColumn('reminder_targets')) {
            $setParts[] = 'reminder_targets = :reminder_targets';
            $params[':reminder_targets'] = $data['reminder_policy'] === 'none' ? null : $data['reminder_targets'];
        }
    }

    private function shouldSendInvites(array $payload, array $data): bool
    {
        if (!in_array((string) ($data['event_type'] ?? ''), ['meeting', 'event'], true)) {
            return false;
        }
        if ($this->resolveMailRecipients($data, ['targets' => $payload['invite_targets'] ?? []]) === []) {
            return false;
        }
        return (bool) filter_var($payload['send_invites'] ?? false, FILTER_VALIDATE_BOOL);
    }

    private function queueEventMailBatch(int $eventId, string $kind, array $options, int $actorUserId = 0): array
    {
        if ($eventId <= 0) {
            return $this->error('Evento inválido.', 422);
        }

        $detailResult = $this->fetchEventDetail($eventId);
        if (!($detailResult['ok'] ?? false)) {
            return $detailResult;
        }
        $event = is_array($detailResult['data'] ?? null) ? $detailResult['data'] : [];
        if ($event === []) {
            return $this->error('No se encontró el evento.', 404);
        }

        $kind = strtolower(trim($kind));
        if (!in_array($kind, ['invite', 'reminder'], true)) {
            return $this->error('Tipo de envío no soportado.', 422);
        }

        $targets = $options['targets'] ?? [];
        $recipients = $this->resolveMailRecipients($event, ['targets' => $targets]);
        if ($recipients === []) {
            return $this->error('El evento no tiene destinatarios con email válido.', 422);
        }

        if (!function_exists('app_queue')) {
            return $this->deliverEventMailBatch($eventId, $kind, $options, $actorUserId);
        }

        $jobId = app_queue()->dispatch(\App\Jobs\SendCalendarEventMailBatchJob::class, [
            'event_id' => $eventId,
            'kind' => $kind,
            'options' => $options,
            'actor_user_id' => $actorUserId,
        ], 5, 'email', 5);

        return $this->success([
            'event_id' => $eventId,
            'kind' => $kind,
            'queued' => count($recipients),
            'job_id' => $jobId,
            'results' => [],
        ], $kind === 'invite' ? 'Invitaciones en cola' : 'Recordatorios en cola');
    }

    private function deliverEventMailBatch(int $eventId, string $kind, array $options, int $actorUserId = 0): array
    {
        if ($eventId <= 0) {
            return $this->error('Evento inválido.', 422);
        }

        $detailResult = $this->fetchEventDetail($eventId);
        if (!($detailResult['ok'] ?? false)) {
            return $detailResult;
        }
        $event = is_array($detailResult['data'] ?? null) ? $detailResult['data'] : [];
        if ($event === []) {
            return $this->error('No se encontró el evento.', 404);
        }

        $kind = strtolower(trim($kind));
        if (!in_array($kind, ['invite', 'reminder'], true)) {
            return $this->error('Tipo de envío no soportado.', 422);
        }

        $targets = $options['targets'] ?? [];
        $force = (bool) filter_var($options['force'] ?? false, FILTER_VALIDATE_BOOL);
        $windowLabel = trim((string) ($options['window'] ?? ''));
        $recipients = $this->resolveMailRecipients($event, ['targets' => $targets]);
        if ($recipients === []) {
            return $this->error('El evento no tiene destinatarios con email válido.', 422);
        }

        $icsPath = $this->createIcsTempFile($event);
        $fingerprint = $this->buildEventFingerprint($event);
        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $results = [];

        try {
            foreach ($recipients as $recipient) {
                $email = strtolower(trim((string) ($recipient['email'] ?? '')));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $deliveryKey = sha1(implode('|', [$eventId, $kind, $windowLabel, $email, $fingerprint]));
                if (!$force && $this->hasSuccessfulDelivery($deliveryKey)) {
                    $skipped++;
                    $results[] = ['email' => $email, 'status' => 'skipped', 'reason' => 'already_sent'];
                    continue;
                }

                $mail = $this->sendEventMail($event, $recipient, $kind, $windowLabel, $icsPath);
                if ($mail['ok'] ?? false) {
                    $sent++;
                    $results[] = ['email' => $email, 'status' => 'sent'];
                    $this->logDelivery($eventId, $recipient, $kind, $deliveryKey, 'sent', null, $actorUserId, $windowLabel);
                } else {
                    $failed++;
                    $error = trim((string) ($mail['error'] ?? 'No se pudo enviar el email.'));
                    $results[] = ['email' => $email, 'status' => 'failed', 'error' => $error];
                    $this->logDelivery($eventId, $recipient, $kind, $deliveryKey, 'failed', $error, $actorUserId, $windowLabel);
                }
            }
        } finally {
            if ($icsPath !== '' && is_file($icsPath)) {
                @unlink($icsPath);
            }
        }

        if ($sent === 0 && $failed > 0 && $skipped === 0) {
            return $this->error('No se pudo enviar ninguna invitación.', 502, [
                'kind' => $kind,
                'sent' => $sent,
                'skipped' => $skipped,
                'failed' => $failed,
                'results' => $results,
            ]);
        }

        return $this->success([
            'event_id' => $eventId,
            'kind' => $kind,
            'sent' => $sent,
            'skipped' => $skipped,
            'failed' => $failed,
            'results' => $results,
        ], $kind === 'invite' ? 'Invitaciones procesadas' : 'Recordatorios procesados');
    }

    private function resolveMailRecipients(array $event, array $options = []): array
    {
        $targets = $this->normalizeInviteTargets($options['targets'] ?? []);
        $recipients = [];

        if (in_array('staff', $targets, true)) {
            $userIds = $this->fetchRecipientStaffIds($event);
            if ($userIds !== []) {
                $placeholders = [];
                $params = [];
                foreach ($userIds as $idx => $userId) {
                    $key = ':u' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = $userId;
                }
                $stmt = $this->pdo->prepare('SELECT id, name, email FROM users WHERE id IN (' . implode(', ', $placeholders) . ')');
                $stmt->execute($params);
                foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                    $email = strtolower(trim((string) ($row['email'] ?? '')));
                    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        continue;
                    }
                    $recipients[$email] = [
                        'email' => $email,
                        'name' => trim((string) ($row['name'] ?? '')),
                        'type' => 'staff',
                    ];
                }
            }
        }

        if (in_array('linked_contacts', $targets, true)) {
            $clientId = (int) ($event['client_id'] ?? 0);
            $prospectId = (int) ($event['prospect_id'] ?? 0);
            if ($clientId > 0) {
                $stmt = $this->pdo->prepare('SELECT name, email FROM clients WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $clientId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($row) {
                    $email = strtolower(trim((string) ($row['email'] ?? '')));
                    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $recipients[$email] = [
                            'email' => $email,
                            'name' => trim((string) ($row['name'] ?? '')),
                            'type' => 'client',
                        ];
                    }
                }
            } elseif ($prospectId > 0) {
                $stmt = $this->pdo->prepare('SELECT name, email FROM prospects WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $prospectId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($row) {
                    $email = strtolower(trim((string) ($row['email'] ?? '')));
                    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $recipients[$email] = [
                            'email' => $email,
                            'name' => trim((string) ($row['name'] ?? '')),
                            'type' => 'prospect',
                        ];
                    }
                }
            }
        }

        if (in_array('invitees', $targets, true)) {
            foreach (($event['invitees'] ?? []) as $invitee) {
                if (!is_array($invitee)) {
                    continue;
                }
                $email = strtolower(trim((string) ($invitee['email'] ?? '')));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $recipients[$email] = [
                    'email' => $email,
                    'name' => trim((string) ($invitee['name'] ?? '')),
                    'type' => trim((string) ($invitee['role'] ?? 'guest')) ?: 'guest',
                ];
            }
        }

        return array_values($recipients);
    }

    private function normalizeInviteTargets(array|string $raw): array
    {
        $items = is_array($raw) ? $raw : (preg_split('/[\s,;]+/u', strtolower(trim((string) $raw))) ?: []);
        $targets = [];
        foreach ($items as $item) {
            $token = strtolower(trim((string) $item));
            if (in_array($token, ['staff', 'linked_contacts', 'invitees'], true)) {
                $targets[$token] = $token;
            }
        }
        if ($targets === []) {
            return ['staff', 'linked_contacts', 'invitees'];
        }
        return array_values($targets);
    }

    private function fetchRecipientStaffIds(array $event): array
    {
        $userIds = [];
        $ownerUserId = (int) ($event['owner_user_id'] ?? 0);
        if ($ownerUserId > 0) {
            $userIds[$ownerUserId] = $ownerUserId;
        }
        foreach (($event['participant_ids'] ?? []) as $participantId) {
            $participantId = (int) $participantId;
            if ($participantId > 0) {
                $userIds[$participantId] = $participantId;
            }
        }
        return array_values($userIds);
    }

    private function sendEventMail(array $event, array $recipient, string $kind, string $windowLabel, string $icsPath): array
    {
        $title = trim((string) ($event['title'] ?? 'Evento'));
        $startAt = trim((string) ($event['start_at'] ?? ''));
        $endAt = trim((string) ($event['end_at'] ?? ''));
        $meetingLink = trim((string) ($event['meeting_link'] ?? ''));
        if ($meetingLink !== '' && !filter_var($meetingLink, FILTER_VALIDATE_URL)) {
            $meetingLink = '';
        }
        $location = trim((string) ($event['location'] ?? ''));
        $recipientEmail = strtolower(trim((string) ($recipient['email'] ?? '')));
        $recipientName = trim((string) ($recipient['name'] ?? ''));
        $link = $meetingLink !== '' ? $meetingLink : $this->buildEventAccessLink($event);
        $rangeLabel = $this->formatRangeLabel($startAt, $endAt);
        $description = trim((string) ($event['description'] ?? ''));
        $recipientType = trim((string) ($recipient['type'] ?? 'guest'));

        if ($kind === 'invite') {
            $subject = '[' . APP_NAME . '] Invitación: ' . $title;
            $text = "Has sido invitado a un evento.\n\nTítulo: {$title}\nHorario: {$rangeLabel}";
            if ($location !== '') {
                $text .= "\nUbicación: {$location}";
            }
            if ($link !== '') {
                $text .= "\nAcceso: {$link}";
            }
            $text .= "\n";
            $lead = 'Has sido invitado a un evento.';
        } else {
            $prefix = $windowLabel !== '' ? ' (' . $windowLabel . ')' : '';
            $subject = '[' . APP_NAME . '] Recordatorio' . $prefix . ': ' . $title;
            $text = "Recordatorio del evento.\n\nTítulo: {$title}\nHorario: {$rangeLabel}";
            if ($link !== '') {
                $text .= "\nAcceso: {$link}";
            }
            $text .= "\n";
            $lead = $windowLabel !== ''
                ? 'Recordatorio del evento. Empieza en ' . $windowLabel . '.'
                : 'Recordatorio del evento.';
        }

        $summary = [
            ['label' => 'Tipo', 'value' => $kind === 'invite' ? 'Invitación' : 'Recordatorio'],
            ['label' => 'Título', 'value' => $title],
            ['label' => 'Horario', 'value' => $rangeLabel],
        ];
        if ($location !== '') {
            $summary[] = ['label' => 'Ubicación', 'value' => $location];
        }
        if ($recipientType !== '') {
            $summary[] = ['label' => 'Destinatario', 'value' => $recipientType];
        }

        $sections = [];
        if ($description !== '') {
            $sections[] = [
                'title' => 'Detalles',
                'content_html' => nl2br(system_mail_escape($description)),
            ];
        }

        $html = system_mail_render($this->pdo, [
            'eyebrow' => $kind === 'invite' ? 'Calendario' : 'Recordatorio',
            'title' => $title,
            'lead' => $lead,
            'summary_rows' => $summary,
            'sections' => $sections,
            'cta_label' => $meetingLink !== '' ? 'Unirse al evento' : 'Abrir evento',
            'cta_url' => $link !== '' ? $link : null,
            'footer_text' => 'Este mensaje forma parte de la agenda compartida del CRM.',
        ]);

        $options = [];
        if ($icsPath !== '' && is_file($icsPath)) {
            $options['attachments'] = [[
                'path' => $icsPath,
                'name' => 'evento-' . ((int) ($event['id'] ?? 0)) . '.ics',
                'mime' => 'text/calendar; charset=UTF-8',
            ]];
        }

        return smtp_mailer_transactional_send($this->pdo, $recipientEmail, $subject, $text, $html, $recipientName !== '' ? $recipientName : null, $options);
    }

    private function createIcsTempFile(array $event): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nexg_ics_');
        if (!is_string($tmp) || $tmp === '') {
            return '';
        }
        $ics = $this->buildIcsContent($event);
        if (@file_put_contents($tmp, $ics) === false) {
            @unlink($tmp);
            return '';
        }
        return $tmp;
    }

    private function buildIcsContent(array $event): string
    {
        $eventId = (int) ($event['id'] ?? 0);
        $title = $this->escapeIcsText((string) ($event['title'] ?? 'Evento'));
        $description = $this->escapeIcsText((string) ($event['description'] ?? ''));
        $location = $this->escapeIcsText((string) ($event['location'] ?? ''));
        $meetingLink = trim((string) ($event['meeting_link'] ?? ''));
        $url = $meetingLink !== '' ? $meetingLink : $this->buildEventAccessLink($event);
        $allDay = (int) ($event['all_day'] ?? 0) === 1;
        $start = new DateTimeImmutable((string) ($event['start_at'] ?? 'now'));
        $end = new DateTimeImmutable((string) ($event['end_at'] ?? ($event['start_at'] ?? 'now')));
        $updatedAt = new DateTimeImmutable((string) ($event['updated_at'] ?? ($event['start_at'] ?? 'now')));
        $uidHost = parse_url(app_public_base_url($this->pdo) ?? 'https://localhost', PHP_URL_HOST) ?: 'localhost';

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//' . APP_NAME . '//Calendar//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:REQUEST',
            'BEGIN:VEVENT',
            'UID:nexg-event-' . $eventId . '@' . $uidHost,
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'LAST-MODIFIED:' . $updatedAt->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'SUMMARY:' . $title,
        ];
        if ($allDay) {
            $lines[] = 'DTSTART;VALUE=DATE:' . $start->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:' . $end->modify('+1 day')->format('Ymd');
        } else {
            $lines[] = 'DTSTART:' . $start->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
            $lines[] = 'DTEND:' . $end->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
        }
        if ($description !== '') {
            $lines[] = 'DESCRIPTION:' . $description;
        }
        if ($location !== '') {
            $lines[] = 'LOCATION:' . $location;
        }
        if ($url !== '') {
            $lines[] = 'URL:' . $this->escapeIcsText($url);
        }
        $lines[] = 'STATUS:CONFIRMED';
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }

    private function buildEventAccessLink(array $event): string
    {
        $meetingLink = trim((string) ($event['meeting_link'] ?? ''));
        if ($meetingLink !== '' && filter_var($meetingLink, FILTER_VALIDATE_URL)) {
            return $meetingLink;
        }

        return app_absolute_url('router.php?view=calendario&action=preview_event&id=' . (int) ($event['id'] ?? 0), $this->pdo);
    }

    private function buildEventFingerprint(array $event): string
    {
        return sha1(json_encode([
            'title' => (string) ($event['title'] ?? ''),
            'start_at' => (string) ($event['start_at'] ?? ''),
            'end_at' => (string) ($event['end_at'] ?? ''),
            'location' => (string) ($event['location'] ?? ''),
            'meeting_link' => (string) ($event['meeting_link'] ?? ''),
            'updated_at' => (string) ($event['updated_at'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
    }

    private function hasSuccessfulDelivery(string $deliveryKey): bool
    {
        if (!$this->hasDeliveriesTable()) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare('
                SELECT COUNT(*)
                FROM core_calendar_event_deliveries
                WHERE delivery_key = :delivery_key
                  AND status = :status
                LIMIT 1
            ');
            $stmt->execute([
                ':delivery_key' => $deliveryKey,
                ':status' => 'sent',
            ]);
            return ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private function logDelivery(int $eventId, array $recipient, string $kind, string $deliveryKey, string $status, ?string $errorMessage, int $actorUserId, string $windowLabel = ''): void
    {
        if (!$this->hasDeliveriesTable()) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO core_calendar_event_deliveries (
                    event_id, recipient_email, recipient_name, recipient_type, delivery_kind, delivery_key, window_label,
                    status, error_message, sent_by_user_id, sent_at, created_at
                ) VALUES (
                    :event_id, :recipient_email, :recipient_name, :recipient_type, :delivery_kind, :delivery_key, :window_label,
                    :status, :error_message, :sent_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ');
            $stmt->execute([
                ':event_id' => $eventId,
                ':recipient_email' => strtolower(trim((string) ($recipient['email'] ?? ''))),
                ':recipient_name' => trim((string) ($recipient['name'] ?? '')) ?: null,
                ':recipient_type' => trim((string) ($recipient['type'] ?? 'guest')) ?: 'guest',
                ':delivery_kind' => $kind,
                ':delivery_key' => $deliveryKey,
                ':window_label' => $windowLabel !== '' ? $windowLabel : null,
                ':status' => $status,
                ':error_message' => $errorMessage !== null && $errorMessage !== '' ? $errorMessage : null,
                ':sent_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
            ]);
        } catch (Throwable) {
        }
    }

    private function formatRangeLabel(string $startAt, string $endAt): string
    {
        $startTs = strtotime($startAt);
        $endTs = strtotime($endAt);
        if ($startTs === false) {
            return trim($startAt);
        }
        if ($endTs === false || $endTs === $startTs) {
            return date('d/m/Y H:i', $startTs);
        }
        return date('d/m/Y H:i', $startTs) . ' - ' . date('d/m/Y H:i', $endTs);
    }

    private function escapeIcsText(string $value): string
    {
        $value = str_replace(["\\", ";", ","], ["\\\\", "\;", "\,"], $value);
        return str_replace(["\r\n", "\r", "\n"], '\n', $value);
    }

    private function hasInviteesTable(): bool
    {
        return calendar_table_exists($this->pdo, 'core_calendar_event_invitees');
    }

    private function hasDeliveriesTable(): bool
    {
        return calendar_table_exists($this->pdo, 'core_calendar_event_deliveries');
    }

    private function hasEventColumn(string $column): bool
    {
        return calendar_table_has_column($this->pdo, 'core_calendar_events', $column);
    }

    private function hasParticipantsTable(): bool
    {
        return calendar_table_exists($this->pdo, 'core_calendar_event_participants');
    }

    private function ensureEventIconColumn(): void
    {
        if ($this->hasEventColumn('icon')) {
            return;
        }
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $this->pdo->exec('ALTER TABLE core_calendar_events ADD COLUMN icon TEXT NULL');
            } else {
                $this->pdo->exec('ALTER TABLE core_calendar_events ADD COLUMN icon VARCHAR(80) NULL AFTER color');
            }
        } catch (Throwable) {
            // noop
        }
    }

    private function ensureEventVisibilityColumn(): void
    {
        if ($this->hasEventColumn('visibility_scope')) {
            return;
        }
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $this->pdo->exec("ALTER TABLE core_calendar_events ADD COLUMN visibility_scope TEXT NOT NULL DEFAULT 'shared'");
            } else {
                $this->pdo->exec("ALTER TABLE core_calendar_events ADD COLUMN visibility_scope VARCHAR(20) NOT NULL DEFAULT 'shared' AFTER icon");
            }
        } catch (Throwable) {
            // noop
        }
    }

    public function canUserAccessEvent(int $eventId, int $viewerUserId, string $mode = 'view'): bool
    {
        if ($eventId <= 0 || $viewerUserId <= 0) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, owner_user_id, " . ($this->hasEventColumn('visibility_scope') ? 'visibility_scope' : "'shared' AS visibility_scope") . "
                FROM core_calendar_events
                WHERE id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $eventId]);
            $event = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$event) {
                return false;
            }
            return $this->canUserViewEventRow($event, $viewerUserId, $eventId);
        } catch (Throwable) {
            return false;
        }
    }

    private function canUserViewEventRow(array $event, int $viewerUserId, ?int $eventId = null): bool
    {
        if ($viewerUserId <= 0) {
            return false;
        }
        $visibility = $this->normalizeVisibilityScope((string) ($event['visibility_scope'] ?? 'shared'));
        if ($visibility !== 'private') {
            return true;
        }

        $ownerUserId = (int) ($event['owner_user_id'] ?? 0);
        if ($ownerUserId > 0 && $ownerUserId === $viewerUserId) {
            return true;
        }

        $resolvedEventId = $eventId ?? (int) ($event['id'] ?? 0);
        if ($resolvedEventId <= 0) {
            return false;
        }

        return in_array($viewerUserId, $this->fetchParticipantIds($resolvedEventId), true);
    }

    private function ensureEventParticipantsTable(): void
    {
        if ($this->hasParticipantsTable()) {
            return;
        }
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $this->pdo->exec('CREATE TABLE core_calendar_event_participants (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_id INTEGER NOT NULL,
                    user_id INTEGER NOT NULL,
                    role_label TEXT NULL,
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP
                )');
                $this->pdo->exec('CREATE INDEX idx_core_calendar_event_participants_event ON core_calendar_event_participants (event_id)');
                $this->pdo->exec('CREATE INDEX idx_core_calendar_event_participants_user ON core_calendar_event_participants (user_id)');
            } else {
                $this->pdo->exec('CREATE TABLE core_calendar_event_participants (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    event_id BIGINT UNSIGNED NOT NULL,
                    user_id BIGINT UNSIGNED NOT NULL,
                    role_label VARCHAR(60) NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY idx_core_calendar_event_participants_event (event_id),
                    KEY idx_core_calendar_event_participants_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            }
        } catch (Throwable) {
            // noop
        }
    }

    private function normalizeEventIcon(string $rawIcon, string $eventType): string
    {
        $icon = strtolower(trim($rawIcon));
        $icon = preg_replace('/[^a-z0-9_-]/', '', $icon) ?? '';
        if ($icon !== '' && in_array($icon, $this->allowedEventIcons(), true)) {
            return $icon;
        }
        return $this->defaultEventIcon($eventType);
    }

    private function defaultEventIcon(string $eventType): string
    {
        return match (strtolower(trim($eventType))) {
            'meeting', 'reunion' => 'users',
            'task', 'tarea' => 'check-check',
            'note', 'nota' => 'notebook-pen',
            'booking_block' => 'ban',
            default => 'calendar-days',
        };
    }

    private function allowedEventIcons(): array
    {
        return [
            'alarm-clock',
            'ban',
            'briefcase',
            'calendar-days',
            'check-check',
            'circle',
            'clipboard-list',
            'coffee',
            'forklift',
            'martini',
            'megaphone',
            'notebook-pen',
            'phone',
            'plane',
            'presentation',
            'rocket',
            'scan-heart',
            'shopping-bag',
            'square-terminal',
            'utensils-crossed',
            'users',
        ];
    }

    private function success(array $data, string $message = 'OK'): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message, 'data' => $data];
    }

    private function error(string $message, int $status, array $data = []): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $message, 'data' => $data];
    }
}
