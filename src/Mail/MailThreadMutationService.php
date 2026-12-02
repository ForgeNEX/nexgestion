<?php
declare(strict_types=1);

namespace App\Mail;

use App\Application\Service\TicketService;
use PDO;

final class MailThreadMutationService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function assignThread(int $threadId, int $userId): array
    {
        MailboxSchema::ensure($this->pdo);
        $threadService = new EmailThreadService($this->pdo);
        $thread = $threadService->getThread($threadId);
        if (!is_array($thread)) {
            return $this->error('Hilo de correo no encontrado.', 404);
        }

        if ($userId > 0 && !$this->entityExists('users', $userId)) {
            return $this->error('El usuario asignado no existe.', 422);
        }

        $threadService->touchThread($threadId, [
            'assigned_user_id' => $userId,
        ]);

        return [
            'ok' => true,
            'status' => 200,
            'message' => $userId > 0 ? 'Hilo asignado.' : 'Asignación eliminada.',
            'data' => [
                'thread_id' => $threadId,
                'assigned_user_id' => $userId > 0 ? $userId : null,
            ],
        ];
    }

    public function linkThreadToEntity(int $threadId, string $entityType, int $entityId): array
    {
        MailboxSchema::ensure($this->pdo);
        $threadService = new EmailThreadService($this->pdo);
        $thread = $threadService->getThread($threadId);
        if (!is_array($thread)) {
            return $this->error('Hilo de correo no encontrado.', 404);
        }

        $entityType = $this->normalizeEntityType($entityType);
        if ($entityType === '' || $entityId <= 0) {
            return $this->error('entity_type y entity_id son obligatorios.', 422);
        }
        if (!$this->entityExists($this->entityTable($entityType), $entityId)) {
            return $this->error('La entidad indicada no existe.', 422);
        }

        try {
            $this->pdo->beginTransaction();

            $threadService->touchThread($threadId, [
                'primary_entity_type' => $entityType,
                'primary_entity_id' => $entityId,
            ]);

            $resetStmt = $this->pdo->prepare('UPDATE email_entity_links SET is_primary = 0 WHERE thread_id = :thread_id');
            $resetStmt->execute([':thread_id' => $threadId]);

            $findStmt = $this->pdo->prepare("
                SELECT id
                FROM email_entity_links
                WHERE thread_id = :thread_id
                  AND message_id IS NULL
                  AND entity_type = :entity_type
                  AND entity_id = :entity_id
                LIMIT 1
            ");
            $findStmt->execute([
                ':thread_id' => $threadId,
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
            ]);
            $linkId = (int) ($findStmt->fetchColumn() ?: 0);

            if ($linkId > 0) {
                $updateStmt = $this->pdo->prepare('UPDATE email_entity_links SET is_primary = 1 WHERE id = :id');
                $updateStmt->execute([':id' => $linkId]);
            } else {
                $insertStmt = $this->pdo->prepare("
                    INSERT INTO email_entity_links (group_id, thread_id, message_id, entity_type, entity_id, is_primary, created_at)
                    VALUES (:group_id, :thread_id, NULL, :entity_type, :entity_id, 1, CURRENT_TIMESTAMP)
                ");
                $insertStmt->execute([
                    ':group_id' => max(0, (int) ($thread['group_id'] ?? 0)),
                    ':thread_id' => $threadId,
                    ':entity_type' => $entityType,
                    ':entity_id' => $entityId,
                ]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->error('No se pudo enlazar el hilo: ' . $e->getMessage(), 500);
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Hilo enlazado.',
            'data' => [
                'thread_id' => $threadId,
                'primary_entity_type' => $entityType,
                'primary_entity_id' => $entityId,
            ],
        ];
    }

    public function convertThreadToTicket(int $threadId, array $payload, int $actorUserId = 0): array
    {
        MailboxSchema::ensure($this->pdo);
        $threadService = new EmailThreadService($this->pdo);
        $thread = $threadService->getThread($threadId);
        if (!is_array($thread)) {
            return $this->error('Hilo de correo no encontrado.', 404);
        }
        if (strtolower(trim((string) ($thread['primary_entity_type'] ?? ''))) === 'ticket' && (int) ($thread['primary_entity_id'] ?? 0) > 0) {
            return $this->error('El hilo ya está enlazado a un ticket.', 409);
        }

        $monitoring = new MailMonitoringService($this->pdo);
        $detail = $monitoring->getThreadDetail($threadId);
        $messages = $monitoring->getThreadMessages($threadId, 120);
        $contact = $monitoring->getLatestInboundContact($threadId);
        $latestInbound = $this->findLatestInboundMessage($messages);
        $latestMessage = $messages !== [] ? end($messages) : null;

        $subject = trim((string) ($payload['subject'] ?? ($detail['subject'] ?? 'Nuevo ticket')));
        $department = trim((string) ($payload['department'] ?? $this->setting('imap_ticket_department', 'Soporte')));
        $priority = trim((string) ($payload['priority'] ?? $this->setting('imap_ticket_priority', 'normal')));
        $name = trim((string) ($payload['name'] ?? ($contact['name'] ?? 'Contacto correo')));
        $email = strtolower(trim((string) ($payload['email'] ?? ($contact['email'] ?? ''))));
        $message = trim((string) ($payload['message'] ?? ''));
        if ($message === '') {
            $message = trim((string) ($latestInbound['text_body'] ?? ''));
        }
        if ($message === '') {
            $message = trim((string) ($latestMessage['text_body'] ?? ''));
        }
        if ($message === '') {
            $message = 'Conversación importada desde hilo de correo #' . $threadId . '.';
        }

        $bodyLines = [
            $message,
            '',
            '[Origen correo]',
            'Thread ID: ' . $threadId,
            'Mailbox: ' . trim((string) ($detail['mailbox_name'] ?? '')),
            'Último remitente: ' . ($email !== '' ? $email : 'sin email'),
        ];
        $ticketPayload = [
            'client_id' => strtolower(trim((string) ($thread['primary_entity_type'] ?? ''))) === 'client'
                ? max(0, (int) ($thread['primary_entity_id'] ?? 0))
                : 0,
            'created_by_user_id' => max(0, (int) ($payload['created_by_user_id'] ?? ($thread['assigned_user_id'] ?? 0) ?: $actorUserId)),
            'name' => $name !== '' ? $name : 'Contacto correo',
            'email' => $email,
            'subject' => $subject !== '' ? $subject : 'Nuevo ticket',
            'message' => implode("\n", $bodyLines),
            'department' => $department !== '' ? $department : 'Soporte',
            'priority' => $priority !== '' ? $priority : 'normal',
            'source' => trim((string) ($payload['source'] ?? 'MAILBOX')),
        ];

        $ticketResult = (new TicketService($this->pdo))->createFromMailboxThread($ticketPayload);
        if (!($ticketResult['ok'] ?? false)) {
            return $ticketResult;
        }

        $ticketData = is_array($ticketResult['data'] ?? null) ? $ticketResult['data'] : [];
        $ticketId = max(0, (int) ($ticketData['id'] ?? 0));
        if ($ticketId <= 0) {
            return $this->error('No se pudo resolver el ticket creado.', 500);
        }

        $linkResult = $this->linkThreadToEntity($threadId, 'ticket', $ticketId);
        if (!($linkResult['ok'] ?? false)) {
            return $linkResult;
        }

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Hilo convertido a ticket.',
            'data' => [
                'thread_id' => $threadId,
                'ticket' => $ticketData,
            ],
        ];
    }

    private function findLatestInboundMessage(array $messages): ?array
    {
        for ($index = count($messages) - 1; $index >= 0; $index--) {
            $message = $messages[$index] ?? null;
            if (is_array($message) && strtolower(trim((string) ($message['direction'] ?? ''))) === 'inbound') {
                return $message;
            }
        }
        return null;
    }

    private function entityTable(string $entityType): string
    {
        return match ($entityType) {
            'client' => 'clients',
            'prospect' => 'prospects',
            'proposal' => 'core_proposals',
            'budget' => 'core_budgets',
            'ticket' => 'mod_tickets',
            default => '',
        };
    }

    private function normalizeEntityType(string $entityType): string
    {
        $entityType = strtolower(trim($entityType));
        return in_array($entityType, ['client', 'prospect', 'proposal', 'budget', 'ticket'], true)
            ? $entityType
            : '';
    }

    private function entityExists(string $table, int $entityId): bool
    {
        if ($table === '' || $entityId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $entityId]);
        return (bool) $stmt->fetchColumn();
    }

    private function setting(string $key, string $default = ''): string
    {
        $stmt = $this->pdo->prepare('SELECT value FROM settings WHERE `key` = :key LIMIT 1');
        $stmt->execute([':key' => $key]);
        $value = $stmt->fetchColumn();
        $value = is_string($value) ? trim($value) : '';
        return $value !== '' ? $value : $default;
    }

    private function error(string $message, int $status): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'error' => $message,
        ];
    }
}
