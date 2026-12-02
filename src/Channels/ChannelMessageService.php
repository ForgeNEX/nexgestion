<?php
declare(strict_types=1);

namespace App\Channels;

use PDO;
use Throwable;

final class ChannelMessageService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function normalizeContactRef(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw);
        return is_string($digits) ? $digits : '';
    }

    public function findClientIdByPhone(string $phoneDigits): int
    {
        if ($phoneDigits === '') {
            return 0;
        }

        $normalizedSql = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), '+', ''), ' ', ''), '-', ''), '(', ''), ')', ''), '.', ''), '/', ''), '\\\\', '')";
        $candidates = [$phoneDigits];
        if (strlen($phoneDigits) > 9) {
            $candidates[] = substr($phoneDigits, -9);
        }
        $candidates = array_values(array_unique(array_filter($candidates, static fn ($v) => is_string($v) && $v !== '')));
        if (empty($candidates)) {
            return 0;
        }

        $orParts = [];
        $params = [];
        foreach ($candidates as $idx => $candidate) {
            $key = ':p' . $idx;
            $orParts[] = $normalizedSql . ' = ' . $key;
            $params[$key] = $candidate;
        }
        $sql = 'SELECT id FROM clients WHERE ' . implode(' OR ', $orParts) . ' ORDER BY id ASC LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $clientId = (int) ($stmt->fetchColumn() ?: 0);
        if ($clientId > 0) {
            return $clientId;
        }

        $short = substr($phoneDigits, -9);
        if ($short === '' || strlen($short) < 7) {
            return 0;
        }
        $stmtLike = $this->pdo->prepare('SELECT id FROM clients WHERE ' . $normalizedSql . ' LIKE :like_phone ORDER BY id ASC LIMIT 1');
        $stmtLike->execute([':like_phone' => '%' . $short]);
        return (int) ($stmtLike->fetchColumn() ?: 0);
    }

    public function registerInboundEvent(
        string $provider,
        string $eventName,
        string $externalEventId,
        string $remoteChatId,
        string $contactRef,
        array $payload
    ): ?bool {
        if ($provider === '' || $externalEventId === '' || $remoteChatId === '') {
            return true;
        }
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO channel_events (provider, event_name, external_event_id, remote_chat_id, contact_ref, payload_json)
                VALUES (:provider, :event_name, :external_event_id, :remote_chat_id, :contact_ref, :payload_json)
            ');
            $stmt->execute([
                ':provider' => $provider,
                ':event_name' => $eventName,
                ':external_event_id' => $externalEventId,
                ':remote_chat_id' => $remoteChatId,
                ':contact_ref' => $contactRef,
                ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            return true;
        } catch (Throwable $e) {
            $msg = strtolower((string) $e->getMessage());
            if (str_contains($msg, 'duplicate') || str_contains($msg, 'unique')) {
                return false;
            }
            return null;
        }
    }

    public function logMessage(
        string $provider,
        string $direction,
        int $clientId,
        string $remoteChatId,
        string $remoteMessageId,
        string $contactRef,
        string $messageType,
        string $body,
        array $payload,
        string $status = 'received'
    ): void {
        $stmt = $this->pdo->prepare('
            INSERT INTO channel_messages (
                provider, direction, client_id, remote_chat_id, remote_message_id, contact_ref,
                message_type, body, payload_json, status
            ) VALUES (
                :provider, :direction, :client_id, :remote_chat_id, :remote_message_id, :contact_ref,
                :message_type, :body, :payload_json, :status
            )
        ');
        $stmt->execute([
            ':provider' => $provider,
            ':direction' => $direction,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':remote_chat_id' => $remoteChatId,
            ':remote_message_id' => $remoteMessageId,
            ':contact_ref' => $contactRef,
            ':message_type' => $messageType,
            ':body' => $body,
            ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':status' => $status,
        ]);
    }

    public function logClientInteractionInbound(
        int $clientId,
        string $provider,
        string $contactRef,
        string $body,
        array $meta
    ): void {
        if ($clientId <= 0) {
            return;
        }
        $providerLabel = ucfirst($provider);
        $summary = '[' . $providerLabel . ' inbound]' . "\n"
            . 'Contacto: ' . $contactRef . "\n"
            . 'Mensaje: ' . $body;
        $nextStep = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt = $this->pdo->prepare('
            INSERT INTO crm_interactions (
                client_id, interaction_type, outcome, summary, next_step, next_step_at, source, created_by_user_id
            ) VALUES (
                :client_id, :interaction_type, :outcome, :summary, :next_step, :next_step_at, :source, :created_by_user_id
            )
        ');
        $stmt->execute([
            ':client_id' => $clientId,
            ':interaction_type' => $provider,
            ':outcome' => 'contactado',
            ':summary' => $summary,
            ':next_step' => $nextStep ?: null,
            ':next_step_at' => null,
            ':source' => 'sistema',
            ':created_by_user_id' => null,
        ]);
    }
}
