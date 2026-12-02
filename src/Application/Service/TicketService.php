<?php
declare(strict_types=1);

namespace App\Application\Service;

use App\Trash\TrashService;
use App\Webhook\CoreWebhookService;
use PDO;
use Throwable;

require_once __DIR__ . '/../../Tickets/ticket_notifications.php';
require_once __DIR__ . '/../../Tickets/ticket_reads.php';

class TicketService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function fetchTicketDetail(int $ticketId): array
    {
        $this->ensureTables();
        if ($ticketId <= 0) {
            return $this->error('ID inválido.', 422);
        }

        $stmt = $this->pdo->prepare("
            SELECT t.*,
                   c.name AS client_name,
                   c.email AS client_email,
                   c.phone AS client_phone,
                   p.name AS prospect_name,
                   p.email AS prospect_email,
                   p.phone AS prospect_phone
            FROM mod_tickets t
            LEFT JOIN clients c ON c.id = t.client_id
            LEFT JOIN prospects p ON p.id = t.prospect_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $ticketId]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ticket) {
            return $this->error('Ticket no encontrado.', 404);
        }

        $messagesStmt = $this->pdo->prepare("
            SELECT m.id, m.ticket_id, m.user_id, m.message, m.is_staff_reply, m.created_at, u.name AS staff_name
            FROM mod_ticket_messages m
            LEFT JOIN users u ON u.id = m.user_id
            WHERE m.ticket_id = :ticket_id
            ORDER BY m.created_at ASC
        ");
        $messagesStmt->execute([':ticket_id' => $ticketId]);
        $ticket['messages'] = $messagesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ticket['tags'] = $this->fetchTicketTags($ticketId);

        return $this->success($ticket);
    }

    public function reply(int $ticketId, string $message, int $actorUserId = 0, bool $closeAfterReply = false): array
    {
        $this->ensureTables();
        $message = trim($message);
        if ($ticketId <= 0 || $message === '') {
            return $this->error('Datos de respuesta inválidos.', 422);
        }

        try {
            $this->pdo->beginTransaction();

            $ticket = $this->fetchTicketRow($ticketId);
            if ($ticket === null) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return $this->error('Ticket no encontrado.', 404);
            }

            $stmtMsg = $this->pdo->prepare("
                INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply, created_at)
                VALUES (:ticket_id, :user_id, :message, 1, CURRENT_TIMESTAMP)
            ");
            $stmtMsg->execute([
                ':ticket_id' => $ticketId,
                ':user_id' => $actorUserId > 0 ? $actorUserId : null,
                ':message' => $message,
            ]);
            $ticketMessageId = (int) $this->pdo->lastInsertId();

            $nextStatus = $closeAfterReply ? 'closed' : 'answered_staff';
            $stmtStatus = $this->pdo->prepare('UPDATE mod_tickets SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $stmtStatus->execute([
                ':status' => $nextStatus,
                ':id' => $ticketId,
            ]);

            $this->pdo->commit();

            $this->fireTrigger('ticket.staff_replied', [
                'ticket_id' => $ticketId,
                'ticket' => [
                    'id' => $ticketId,
                    'subject' => (string) ($ticket['subject'] ?? ''),
                    'status' => $nextStatus,
                    'priority' => (string) ($ticket['priority'] ?? ''),
                    'department' => (string) ($ticket['department'] ?? ''),
                    'source' => (string) ($ticket['source'] ?? ''),
                    'client_id' => (int) ($ticket['client_id'] ?? 0),
                    'prospect_id' => (int) ($ticket['prospect_id'] ?? 0),
                    'created_by_user_id' => (int) ($ticket['created_by_user_id'] ?? 0),
                    'guest_name' => (string) ($ticket['guest_name'] ?? ''),
                    'guest_email' => (string) ($ticket['guest_email'] ?? ''),
                ],
                'client_id' => (int) ($ticket['client_id'] ?? 0),
                'prospect_id' => (int) ($ticket['prospect_id'] ?? 0),
                'created_by_user_id' => (int) ($ticket['created_by_user_id'] ?? 0),
                'ticket_subject' => (string) ($ticket['subject'] ?? ''),
                'ticket_message' => $message,
                'ticket_message_id' => $ticketMessageId,
                'ticket_status' => $nextStatus,
                'ticket_priority' => (string) ($ticket['priority'] ?? ''),
                'priority' => (string) ($ticket['priority'] ?? ''),
                'ticket_department' => (string) ($ticket['department'] ?? ''),
                'ticket_source' => (string) ($ticket['source'] ?? ''),
                'ticket_client_email' => (string) ($ticket['client_email'] ?? $ticket['guest_email'] ?? ''),
                'ticket_client_name' => (string) ($ticket['client_name'] ?? $ticket['guest_name'] ?? 'Cliente'),
                'guest_name' => (string) ($ticket['guest_name'] ?? ''),
                'guest_email' => (string) ($ticket['guest_email'] ?? ''),
            ], 'Tickets reply trigger error');

            $this->fireTrigger('ticket.status_changed', [
                'ticket_id' => $ticketId,
                'ticket' => [
                    'id' => $ticketId,
                    'subject' => (string) ($ticket['subject'] ?? ''),
                    'status' => $nextStatus,
                    'client_id' => (int) ($ticket['client_id'] ?? 0),
                    'prospect_id' => (int) ($ticket['prospect_id'] ?? 0),
                    'guest_name' => (string) ($ticket['guest_name'] ?? ''),
                    'guest_email' => (string) ($ticket['guest_email'] ?? ''),
                ],
                'ticket_status' => $nextStatus,
                'previous_status' => (string) ($ticket['status'] ?? ''),
                'client_id' => (int) ($ticket['client_id'] ?? 0),
                'prospect_id' => (int) ($ticket['prospect_id'] ?? 0),
            ], 'Tickets reply trigger error');

            tickets_mark_read($this->pdo, $ticketId, $actorUserId);
            CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.replied', $ticketId, [
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'message' => $message,
                'previous_status' => (string) ($ticket['status'] ?? ''),
                'status' => $nextStatus,
            ]);
            CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.status_changed', $ticketId, [
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'previous_status' => (string) ($ticket['status'] ?? ''),
                'status' => $nextStatus,
                'reason' => $closeAfterReply ? 'staff_reply_close' : 'staff_reply',
            ]);
            if ($closeAfterReply) {
                CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.closed', $ticketId, [
                    'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                    'previous_status' => (string) ($ticket['status'] ?? ''),
                    'reason' => 'staff_reply_close',
                ]);
            }
            tickets_notify_staff_reply(
                $this->pdo,
                $ticketId,
                trim((string) ($ticket['subject'] ?? 'Ticket')),
                trim((string) ($ticket['client_name'] ?? $ticket['guest_name'] ?? 'Cliente')),
                trim((string) ($ticket['client_email'] ?? $ticket['guest_email'] ?? ''))
            );

            $detailResult = $this->fetchTicketDetail($ticketId);
            if (($detailResult['ok'] ?? false) && is_array($detailResult['data'] ?? null)) {
                $detailResult['data']['ticket_message_id'] = $ticketMessageId;
            }
            return $detailResult;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('Error tickets reply: ' . $e->getMessage());
            return $this->error('Error al guardar la respuesta.', 500);
        }
    }

    public function close(int $ticketId): array
    {
        return $this->updateStatus($ticketId, 'closed', 'Error al cerrar el ticket.');
    }

    public function reopen(int $ticketId): array
    {
        return $this->updateStatus($ticketId, 'open', 'Error al reabrir el ticket.');
    }

    public function closeTickets(array $ids): array
    {
        return $this->updateStatusBulk($ids, 'closed', 'Error al cerrar los tickets.');
    }

    public function reopenTickets(array $ids): array
    {
        return $this->updateStatusBulk($ids, 'open', 'Error al reabrir los tickets.');
    }

    public function markTicketsRead(array $ids, int $actorUserId): array
    {
        return $this->updateReadStateBulk($ids, $actorUserId, true);
    }

    public function markTicketsUnread(array $ids, int $actorUserId): array
    {
        return $this->updateReadStateBulk($ids, $actorUserId, false);
    }

    public function updateMeta(int $ticketId, array $payload, int $actorUserId = 0): array
    {
        $this->ensureTables();
        if ($ticketId <= 0) {
            return $this->error('ID inválido.', 422);
        }

        $priority = strtolower(trim((string) ($payload['priority'] ?? '')));
        if ($priority === '') {
            $priority = 'normal';
        }
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
            return $this->error('La prioridad no es válida.', 422);
        }

        $department = trim((string) ($payload['department'] ?? ''));
        if ($department === '') {
            $department = 'Soporte';
        }

        $ownerUserId = isset($payload['created_by_user_id']) ? (int) $payload['created_by_user_id'] : 0;
        if ($ownerUserId > 0 && !$this->isActiveUser($ownerUserId)) {
            return $this->error('El responsable seleccionado no es válido o no está activo.', 422);
        }

        try {
            $ticket = $this->fetchTicketRow($ticketId);
            if ($ticket === null) {
                return $this->error('Ticket no encontrado.', 404);
            }

            $stmt = $this->pdo->prepare('
                UPDATE mod_tickets
                SET created_by_user_id = :created_by_user_id,
                    department = :department,
                    priority = :priority,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $stmt->execute([
                ':created_by_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
                ':department' => $department,
                ':priority' => $priority,
                ':id' => $ticketId,
            ]);

            CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.updated', $ticketId, [
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'previous_owner_user_id' => (int) ($ticket['created_by_user_id'] ?? 0),
                'owner_user_id' => $ownerUserId,
                'previous_department' => (string) ($ticket['department'] ?? ''),
                'department' => $department,
                'previous_priority' => (string) ($ticket['priority'] ?? ''),
                'priority' => $priority,
            ]);

            return $this->success([
                'ticket_id' => $ticketId,
                'created_by_user_id' => $ownerUserId,
                'department' => $department,
                'priority' => $priority,
            ], 'Ticket actualizado');
        } catch (Throwable $e) {
            error_log('ticket update_meta error: ' . $e->getMessage());
            return $this->error('No se pudo actualizar el ticket.', 500);
        }
    }

    public function assignTag(int $ticketId, int $tagId): array
    {
        $this->ensureTables();
        if ($ticketId <= 0 || $tagId <= 0) {
            return $this->error('Ticket o etiqueta inválida.', 422);
        }

        try {
            if ($this->fetchTicketRow($ticketId) === null) {
                return $this->error('El ticket no existe.', 404);
            }
            $checkTag = $this->pdo->prepare('SELECT id FROM ticket_tags WHERE id = :id LIMIT 1');
            $checkTag->execute([':id' => $tagId]);
            if (!(int) $checkTag->fetchColumn()) {
                return $this->error('La etiqueta no existe.', 404);
            }

            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare('INSERT INTO ticket_tag_assignments (ticket_id, tag_id) VALUES (:ticket_id, :tag_id) ON CONFLICT(ticket_id, tag_id) DO NOTHING');
            } else {
                $stmt = $this->pdo->prepare('INSERT INTO ticket_tag_assignments (ticket_id, tag_id) VALUES (:ticket_id, :tag_id) ON DUPLICATE KEY UPDATE tag_id = VALUES(tag_id)');
            }
            $stmt->execute([':ticket_id' => $ticketId, ':tag_id' => $tagId]);

            return $this->success([
                'ticket_id' => $ticketId,
                'tags' => $this->fetchTicketTags($ticketId),
            ], 'Etiqueta asignada');
        } catch (Throwable $e) {
            error_log('ticket assign_tag error: ' . $e->getMessage());
            return $this->error('No se pudo asignar la etiqueta.', 500);
        }
    }

    public function unassignTag(int $ticketId, int $tagId): array
    {
        $this->ensureTables();
        if ($ticketId <= 0 || $tagId <= 0) {
            return $this->error('Ticket o etiqueta inválida.', 422);
        }

        try {
            if ($this->fetchTicketRow($ticketId) === null) {
                return $this->error('El ticket no existe.', 404);
            }
            $stmt = $this->pdo->prepare('DELETE FROM ticket_tag_assignments WHERE ticket_id = :ticket_id AND tag_id = :tag_id');
            $stmt->execute([':ticket_id' => $ticketId, ':tag_id' => $tagId]);

            return $this->success([
                'ticket_id' => $ticketId,
                'tags' => $this->fetchTicketTags($ticketId),
            ], 'Etiqueta eliminada');
        } catch (Throwable $e) {
            error_log('ticket unassign_tag error: ' . $e->getMessage());
            return $this->error('No se pudo quitar la etiqueta.', 500);
        }
    }

    public function upsertContact(int $ticketId, string $target, bool $linkByEmail = false): array
    {
        $this->ensureTables();
        $target = strtolower(trim($target));
        if ($ticketId <= 0 || !in_array($target, ['client', 'prospect'], true)) {
            return $this->error('Parámetros inválidos.', 422);
        }

        try {
            $ticketStmt = $this->pdo->prepare('
                SELECT t.id, t.client_id, t.prospect_id, t.guest_name, t.guest_email, t.guest_phone,
                       c.name AS client_name, c.email AS client_email, c.phone AS client_phone
                FROM mod_tickets t
                LEFT JOIN clients c ON c.id = t.client_id
                WHERE t.id = :id LIMIT 1
            ');
            $ticketStmt->execute([':id' => $ticketId]);
            $ticket = $ticketStmt->fetch(PDO::FETCH_ASSOC);
            if (!$ticket) {
                return $this->error('Ticket no encontrado.', 404);
            }

            $name = trim((string) ($ticket['client_name'] ?? $ticket['guest_name'] ?? ''));
            $email = strtolower(trim((string) ($ticket['client_email'] ?? $ticket['guest_email'] ?? '')));
            $phone = trim((string) ($ticket['client_phone'] ?? $ticket['guest_phone'] ?? ''));
            if ($name === '') {
                $name = 'Contacto ticket #' . $ticketId;
            }

            if ($target === 'client') {
                return $this->upsertClientFromTicket($ticketId, $name, $email, $phone, $linkByEmail);
            }

            return $this->upsertProspectFromTicket($ticketId, $name, $email, $phone, (int) ($ticket['client_id'] ?? 0));
        } catch (Throwable $e) {
            error_log('ticket upsert_contact error: ' . $e->getMessage());
            return $this->error('No se pudo crear o vincular el contacto.', 500);
        }
    }

    public function deleteTickets(array $ids, int $actorUserId = 0): array
    {
        $this->ensureTables();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return $this->error('ID inválido.', 422);
        }

        try {
            $trash = new TrashService($this->pdo);
            $affected = 0;
            foreach ($ids as $ticketId) {
                $result = $trash->trash('ticket', $ticketId, $actorUserId);
                if (!($result['ok'] ?? false)) {
                    return $this->error((string) ($result['error'] ?? 'Error al eliminar el ticket.'), 422);
                }
                $affected++;
            }
            return $this->success(['affected' => $affected, 'ids' => $ids], 'Ticket eliminado');
        } catch (Throwable $e) {
            error_log('Error tickets delete: ' . $e->getMessage());
            return $this->error('Error al eliminar el ticket.', 500);
        }
    }

    public function createFromMailboxThread(array $payload): array
    {
        $this->ensureTables();

        $name = trim((string) ($payload['name'] ?? $payload['guest_name'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? $payload['guest_email'] ?? '')));
        $subject = trim((string) ($payload['subject'] ?? 'Nuevo ticket'));
        $message = trim((string) ($payload['message'] ?? ''));
        $phone = trim((string) ($payload['phone'] ?? $payload['guest_phone'] ?? ''));
        $department = trim((string) ($payload['department'] ?? 'Soporte'));
        $priority = trim((string) ($payload['priority'] ?? 'normal'));
        $source = trim((string) ($payload['source'] ?? 'MAILBOX'));
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $createdByUserId = max(0, (int) ($payload['created_by_user_id'] ?? 0));

        if ($subject === '' || $message === '') {
            return $this->error('subject y message son obligatorios.', 422);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->error('Email inválido.', 422);
        }
        if ($clientId > 0 && !$this->entityExists('clients', $clientId)) {
            return $this->error('El cliente indicado no existe.', 422);
        }

        if ($clientId <= 0 && $email !== '') {
            $clientStmt = $this->pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = :email LIMIT 1');
            $clientStmt->execute([':email' => $email]);
            $clientId = max(0, (int) ($clientStmt->fetchColumn() ?: 0));
        }

        if ($prospectId <= 0) {
            $prospectId = $this->ensureProspectForContact($name, $email, $phone, $clientId, $source !== '' ? $source : 'MAILBOX');
        }

        try {
            $this->pdo->beginTransaction();

            $ticketStmt = $this->pdo->prepare("
                INSERT INTO mod_tickets (
                    client_id, prospect_id, created_by_user_id, guest_name, guest_email, guest_phone, subject, department, priority, status, source, created_at, updated_at
                ) VALUES (
                    :client_id, :prospect_id, :created_by_user_id, :guest_name, :guest_email, :guest_phone, :subject, :department, :priority, 'open', :source, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $ticketStmt->execute([
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                ':created_by_user_id' => $createdByUserId > 0 ? $createdByUserId : null,
                ':guest_name' => $name !== '' ? $name : null,
                ':guest_email' => $email !== '' ? $email : null,
                ':guest_phone' => $phone !== '' ? $phone : null,
                ':subject' => $subject,
                ':department' => $department !== '' ? $department : 'Soporte',
                ':priority' => $priority !== '' ? $priority : 'normal',
                ':source' => $source !== '' ? $source : 'MAILBOX',
            ]);
            $ticketId = (int) $this->pdo->lastInsertId();

            $msgStmt = $this->pdo->prepare("
                INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply, created_at)
                VALUES (:ticket_id, NULL, :message, 0, CURRENT_TIMESTAMP)
            ");
            $msgStmt->execute([
                ':ticket_id' => $ticketId,
                ':message' => $message,
            ]);

            $this->pdo->commit();

            $this->fireTrigger('ticket.created', [
                'ticket_id' => $ticketId,
                'ticket' => [
                    'id' => $ticketId,
                    'subject' => $subject,
                    'status' => 'open',
                    'priority' => $priority !== '' ? $priority : 'normal',
                    'department' => $department !== '' ? $department : 'Soporte',
                    'source' => $source !== '' ? $source : 'MAILBOX',
                    'client_id' => $clientId,
                    'prospect_id' => $prospectId,
                    'created_by_user_id' => $createdByUserId,
                    'guest_name' => $name,
                    'guest_email' => $email,
                ],
                'client_id' => $clientId,
                'prospect_id' => $prospectId,
                'created_by_user_id' => $createdByUserId,
                'ticket_subject' => $subject,
                'ticket_message' => $message,
                'ticket_status' => 'open',
                'ticket_priority' => $priority !== '' ? $priority : 'normal',
                'priority' => $priority !== '' ? $priority : 'normal',
                'ticket_department' => $department !== '' ? $department : 'Soporte',
                'ticket_source' => $source !== '' ? $source : 'MAILBOX',
                'ticket_client_email' => $email,
                'ticket_client_name' => $name !== '' ? $name : 'Contacto correo',
                'guest_name' => $name,
                'guest_email' => $email,
            ], 'Tickets mailbox trigger error');

            tickets_notify_new_from_client(
                $this->pdo,
                $ticketId,
                $subject,
                $name !== '' ? $name : 'Contacto correo',
                $email
            );
            CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.created', $ticketId, [
                'actor_user_id' => $createdByUserId > 0 ? $createdByUserId : null,
                'source' => $source !== '' ? $source : 'MAILBOX',
            ]);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('Error tickets createFromMailboxThread: ' . $e->getMessage());
            return $this->error('No fue posible crear el ticket desde el hilo.', 500);
        }

        return $this->fetchTicketDetail($ticketId);
    }

    private function updateStatus(int $ticketId, string $nextStatus, string $genericError): array
    {
        $this->ensureTables();
        if ($ticketId <= 0) {
            return $this->error('ID inválido.', 422);
        }

        try {
            $ticket = $this->fetchTicketRow($ticketId);
            if ($ticket === null) {
                return $this->error('Ticket no encontrado.', 404);
            }

            $stmt = $this->pdo->prepare('UPDATE mod_tickets SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $stmt->execute([
                ':status' => $nextStatus,
                ':id' => $ticketId,
            ]);

            $this->fireTrigger('ticket.status_changed', [
                'ticket_id' => $ticketId,
                'ticket' => [
                    'id' => $ticketId,
                    'subject' => (string) ($ticket['subject'] ?? ''),
                    'status' => $nextStatus,
                    'client_id' => (int) ($ticket['client_id'] ?? 0),
                    'prospect_id' => (int) ($ticket['prospect_id'] ?? 0),
                    'guest_name' => (string) ($ticket['guest_name'] ?? ''),
                    'guest_email' => (string) ($ticket['guest_email'] ?? ''),
                ],
                'ticket_status' => $nextStatus,
                'previous_status' => (string) ($ticket['status'] ?? ''),
                'client_id' => (int) ($ticket['client_id'] ?? 0),
                'prospect_id' => (int) ($ticket['prospect_id'] ?? 0),
            ], 'Tickets status trigger error');

            CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.status_changed', $ticketId, [
                'actor_user_id' => null,
                'previous_status' => (string) ($ticket['status'] ?? ''),
                'status' => $nextStatus,
            ]);
            if ($nextStatus === 'closed') {
                CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.closed', $ticketId, [
                    'actor_user_id' => null,
                    'previous_status' => (string) ($ticket['status'] ?? ''),
                ]);
            } elseif ($nextStatus === 'open') {
                CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.reopened', $ticketId, [
                    'actor_user_id' => null,
                    'previous_status' => (string) ($ticket['status'] ?? ''),
                ]);
            }

            return $this->fetchTicketDetail($ticketId);
        } catch (Throwable $e) {
            error_log('Error ticket status update: ' . $e->getMessage());
            return $this->error($genericError, 500);
        }
    }

    private function updateStatusBulk(array $ids, string $nextStatus, string $genericError): array
    {
        $this->ensureTables();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return $this->error('ID inválido.', 422);
        }

        try {
            $affected = 0;
            foreach ($ids as $ticketId) {
                $result = $this->updateStatus($ticketId, $nextStatus, $genericError);
                if (!($result['ok'] ?? false)) {
                    return $result;
                }
                $affected++;
            }

            return $this->success(['affected' => $affected, 'ids' => $ids, 'status' => $nextStatus], 'Tickets actualizados');
        } catch (Throwable $e) {
            error_log('Error ticket bulk status update: ' . $e->getMessage());
            return $this->error($genericError, 500);
        }
    }

    private function updateReadStateBulk(array $ids, int $actorUserId, bool $read): array
    {
        $this->ensureTables();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return $this->error('ID inválido.', 422);
        }
        if ($actorUserId <= 0) {
            return $this->error('Usuario inválido.', 422);
        }

        try {
            $affected = 0;
            foreach ($ids as $ticketId) {
                if ($this->fetchTicketRow($ticketId) === null) {
                    return $this->error('Ticket no encontrado.', 404);
                }
                if ($read) {
                    tickets_mark_read($this->pdo, $ticketId, $actorUserId);
                } else {
                    tickets_mark_unread($this->pdo, $ticketId, $actorUserId);
                }
                $affected++;
            }

            return $this->success([
                'affected' => $affected,
                'ids' => $ids,
                'read' => $read,
            ], $read ? 'Tickets marcados como leídos' : 'Tickets marcados como no leídos');
        } catch (Throwable $e) {
            error_log('Error ticket bulk read state update: ' . $e->getMessage());
            return $this->error($read ? 'Error al marcar tickets como leídos.' : 'Error al marcar tickets como no leídos.', 500);
        }
    }

    private function upsertClientFromTicket(int $ticketId, string $name, string $email, string $phone, bool $linkByEmail): array
    {
        if ($email !== '') {
            $exists = $this->pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = LOWER(:email) LIMIT 1');
            $exists->execute([':email' => $email]);
            $id = (int) $exists->fetchColumn();
            if ($id > 0) {
                $linked = $this->linkTicketToClient($ticketId, $id, $email, $linkByEmail);
                $this->syncTicketProspectClient($ticketId, $id);
                return $this->success(['entity' => 'client', 'id' => $id, 'created' => false, 'linked_tickets' => $linked], 'Contacto vinculado');
            }
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO clients (name, client_type, lifecycle_stage, phone, email)
            VALUES (:name, 'persona', 'cliente', :phone, :email)
        ");
        $stmt->execute([
            ':name' => $name,
            ':phone' => $phone !== '' ? $phone : null,
            ':email' => $email !== '' ? $email : null,
        ]);
        $newId = (int) $this->pdo->lastInsertId();
        $linked = $this->linkTicketToClient($ticketId, $newId, $email, $linkByEmail);
        $this->syncTicketProspectClient($ticketId, $newId);
        return $this->success(['entity' => 'client', 'id' => $newId, 'created' => true, 'linked_tickets' => $linked], 'Cliente creado');
    }

    private function upsertProspectFromTicket(int $ticketId, string $name, string $email, string $phone, int $clientId): array
    {
        $existingId = $this->findProspectIdByContact($email, $phone, $clientId);
        $prospectId = $existingId > 0
            ? $this->refreshProspectContact($existingId, $name, $email, $phone, $clientId)
            : $this->ensureProspectForContact($name, $email, $phone, $clientId, 'Tickets');

        if ($ticketId > 0 && $prospectId > 0) {
            $this->linkTicketToProspect($ticketId, $prospectId);
        }

        return $this->success(
            ['entity' => 'prospect', 'id' => $prospectId, 'created' => $existingId <= 0],
            $existingId > 0 ? 'Lead vinculado' : 'Lead creado'
        );
    }

    private function linkTicketToClient(int $ticketId, int $clientId, string $email, bool $linkByEmail): int
    {
        if ($linkByEmail && $email !== '') {
            $lk = $this->pdo->prepare('UPDATE mod_tickets SET client_id = :client_id WHERE LOWER(COALESCE(guest_email, "")) = LOWER(:email)');
            $lk->execute([':client_id' => $clientId, ':email' => $email]);
            return (int) $lk->rowCount();
        }

        $lk = $this->pdo->prepare('UPDATE mod_tickets SET client_id = :client_id WHERE id = :ticket_id');
        $lk->execute([':client_id' => $clientId, ':ticket_id' => $ticketId]);
        return (int) $lk->rowCount();
    }

    public function ensureProspectForContact(string $name, string $email = '', string $phone = '', int $clientId = 0, string $source = 'Tickets'): int
    {
        $name = trim($name);
        $email = strtolower(trim($email));
        $phone = trim($phone);
        $source = trim($source);

        $existingId = $this->findProspectIdByContact($email, $phone, $clientId);
        if ($existingId > 0) {
            return $this->refreshProspectContact($existingId, $name, $email, $phone, $clientId);
        }

        if ($name === '') {
            $name = $email !== '' ? $email : ($phone !== '' ? $phone : 'Lead ticket');
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO prospects (client_id, name, prospect_type, email, phone, source, status, notes)
            VALUES (:client_id, :name, 'persona', :email, :phone, :source, 'nuevo', :notes)
        ");
        $stmt->execute([
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':name' => $name,
            ':email' => $email !== '' ? $email : null,
            ':phone' => $phone !== '' ? $phone : null,
            ':source' => $source !== '' ? $source : 'Tickets',
            ':notes' => 'Lead creado automáticamente desde ticket.',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function findProspectIdByContact(string $email, string $phone, int $clientId): int
    {
        if ($email !== '') {
            $stmt = $this->pdo->prepare('SELECT id FROM prospects WHERE LOWER(email) = LOWER(:email) LIMIT 1');
            $stmt->execute([':email' => $email]);
            $id = (int) ($stmt->fetchColumn() ?: 0);
            if ($id > 0) {
                return $id;
            }
        }

        if ($phone !== '') {
            $stmt = $this->pdo->prepare('SELECT id FROM prospects WHERE phone = :phone LIMIT 1');
            $stmt->execute([':phone' => $phone]);
            $id = (int) ($stmt->fetchColumn() ?: 0);
            if ($id > 0) {
                return $id;
            }
        }

        if ($clientId > 0) {
            $stmt = $this->pdo->prepare('SELECT id FROM prospects WHERE client_id = :client_id ORDER BY id DESC LIMIT 1');
            $stmt->execute([':client_id' => $clientId]);
            return (int) ($stmt->fetchColumn() ?: 0);
        }

        return 0;
    }

    private function refreshProspectContact(int $prospectId, string $name, string $email, string $phone, int $clientId): int
    {
        if ($prospectId <= 0) {
            return 0;
        }

        $stmt = $this->pdo->prepare("
            UPDATE prospects
            SET client_id = COALESCE(client_id, :client_id),
                name = CASE WHEN COALESCE(name, '') = '' AND :name <> '' THEN :name ELSE name END,
                email = CASE WHEN COALESCE(email, '') = '' AND :email <> '' THEN :email ELSE email END,
                phone = CASE WHEN COALESCE(phone, '') = '' AND :phone <> '' THEN :phone ELSE phone END
            WHERE id = :id
        ");
        $stmt->execute([
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':name' => trim($name),
            ':email' => strtolower(trim($email)),
            ':phone' => trim($phone),
            ':id' => $prospectId,
        ]);

        return $prospectId;
    }

    private function linkTicketToProspect(int $ticketId, int $prospectId): int
    {
        $stmt = $this->pdo->prepare('UPDATE mod_tickets SET prospect_id = :prospect_id WHERE id = :ticket_id');
        $stmt->execute([
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':ticket_id' => $ticketId,
        ]);

        return (int) $stmt->rowCount();
    }

    private function syncTicketProspectClient(int $ticketId, int $clientId): void
    {
        if ($ticketId <= 0 || $clientId <= 0) {
            return;
        }

        try {
            $stmt = $this->pdo->prepare("
                UPDATE prospects p
                INNER JOIN mod_tickets t ON t.prospect_id = p.id
                SET p.client_id = COALESCE(p.client_id, :client_id)
                WHERE t.id = :ticket_id
            ");
            $stmt->execute([
                ':client_id' => $clientId,
                ':ticket_id' => $ticketId,
            ]);
        } catch (Throwable) {
            // SQLite no soporta este UPDATE JOIN; el vínculo principal ya queda en mod_tickets.
        }
    }

    private function fetchTicketTags(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.name, t.color
            FROM ticket_tag_assignments a
            INNER JOIN ticket_tags t ON t.id = a.tag_id
            WHERE a.ticket_id = :ticket_id
            ORDER BY t.name ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchTicketRow(int $ticketId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.client_id, t.prospect_id, t.created_by_user_id, t.subject, t.status, t.department, t.priority, t.source,
                   t.guest_name, t.guest_email, t.guest_phone,
                   c.name AS client_name, c.email AS client_email, c.phone AS client_phone
            FROM mod_tickets t
            LEFT JOIN clients c ON c.id = t.client_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function entityExists(string $table, int $entityId): bool
    {
        if ($entityId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $entityId]);
        return (bool) $stmt->fetchColumn();
    }

    private function isActiveUser(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        foreach ([
            'SELECT id FROM users WHERE id = :id AND LOWER(COALESCE(status, \'active\')) = \'active\' LIMIT 1',
            'SELECT id FROM users WHERE id = :id AND COALESCE(is_active, 1) = 1 LIMIT 1',
            'SELECT id FROM users WHERE id = :id LIMIT 1',
        ] as $sql) {
            try {
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([':id' => $userId]);
                if ((int) ($stmt->fetchColumn() ?: 0) > 0) {
                    return true;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return false;
    }

    private function ensureTables(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $sql = "SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1";
        } else {
            $sql = "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1";
        }

        $stmtA = $this->pdo->prepare($sql);
        $stmtA->execute([':table' => 'mod_tickets']);
        $ticketsExists = (bool) $stmtA->fetchColumn();

        $stmtB = $this->pdo->prepare($sql);
        $stmtB->execute([':table' => 'mod_ticket_messages']);
        $messagesExists = (bool) $stmtB->fetchColumn();

        if (!$ticketsExists || !$messagesExists) {
            throw new \RuntimeException('El módulo Tickets no está instalado o activo en base de datos');
        }
    }

    private function fireTrigger(string $eventName, array $payload, string $logPrefix): void
    {
        $disableTriggers = trim((string) (function_exists('app_env')
            ? app_env('CRM_DISABLE_TRIGGERS', '0')
            : getenv('CRM_DISABLE_TRIGGERS')));
        if (in_array(strtolower($disableTriggers), ['1', 'true', 'yes', 'on'], true)) {
            return;
        }

        try {
            $triggerEngine = new \App\Triggers\TriggerEngine($this->pdo);
            $triggerEngine->evaluate($eventName, $payload);
        } catch (Throwable $e) {
            error_log($logPrefix . ': ' . $e->getMessage());
        }
    }

    private function success(array $data, string $message = 'OK'): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message, 'data' => $data];
    }

    private function error(string $message, int $status): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $message];
    }
}
