<?php
declare(strict_types=1);

namespace App\Mail;

use PDO;

final class EmailLinkingService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function resolvePrimaryEntity(array $payload): array
    {
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        if ($clientId > 0) {
            return ['entity_type' => 'client', 'entity_id' => $clientId];
        }

        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        if ($prospectId > 0) {
            return ['entity_type' => 'prospect', 'entity_id' => $prospectId];
        }

        $documentId = max(0, (int) ($payload['commercial_document_id'] ?? 0));
        $documentType = strtolower(trim((string) ($payload['commercial_document_type'] ?? '')));
        if ($documentId > 0 && in_array($documentType, ['proposal', 'budget'], true)) {
            return ['entity_type' => $documentType, 'entity_id' => $documentId];
        }

        $fromEmail = strtolower(trim((string) ($payload['from_email'] ?? '')));
        $toEmail = strtolower(trim((string) ($payload['to_email'] ?? '')));
        $email = $fromEmail !== '' ? $fromEmail : $toEmail;
        if ($email === '') {
            return ['entity_type' => null, 'entity_id' => 0];
        }

        $stmt = $this->pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $clientId = max(0, (int) ($stmt->fetchColumn() ?: 0));
        if ($clientId > 0) {
            return ['entity_type' => 'client', 'entity_id' => $clientId];
        }

        $stmt = $this->pdo->prepare('SELECT id FROM prospects WHERE LOWER(email) = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $prospectId = max(0, (int) ($stmt->fetchColumn() ?: 0));
        if ($prospectId > 0) {
            return ['entity_type' => 'prospect', 'entity_id' => $prospectId];
        }

        return ['entity_type' => null, 'entity_id' => 0];
    }

    public function link(int $groupId, int $threadId, int $messageId, ?string $entityType, int $entityId, bool $isPrimary = false): void
    {
        if ($threadId <= 0 || $entityId <= 0 || trim((string) $entityType) === '') {
            return;
        }
        $stmt = $this->pdo->prepare("
            INSERT INTO email_entity_links (group_id, thread_id, message_id, entity_type, entity_id, is_primary, created_at)
            VALUES (:group_id, :thread_id, :message_id, :entity_type, :entity_id, :is_primary, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':group_id' => max(0, $groupId),
            ':thread_id' => $threadId,
            ':message_id' => $messageId > 0 ? $messageId : null,
            ':entity_type' => trim((string) $entityType),
            ':entity_id' => $entityId,
            ':is_primary' => $isPrimary ? 1 : 0,
        ]);
    }
}
