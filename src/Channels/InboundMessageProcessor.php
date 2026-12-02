<?php
declare(strict_types=1);

namespace App\Channels;

final class InboundMessageProcessor
{
    public function __construct(private readonly ChannelMessageService $channelService)
    {
    }

    /**
     * @param array<string,mixed> $eventPayload
     * @return array<string,mixed>
     */
    public function process(
        string $provider,
        string $eventName,
        string $externalEventId,
        string $remoteChatId,
        string $contactRef,
        string $messageType,
        string $body,
        array $eventPayload = []
    ): array {
        $provider = strtolower(trim($provider));
        $eventName = strtolower(trim($eventName));
        if ($provider === '') {
            return ['ok' => false, 'error' => 'provider_required'];
        }
        if ($eventName !== 'message.inbound') {
            return ['ok' => true, 'ignored' => true, 'reason' => 'event_not_supported'];
        }
        if (trim($remoteChatId) === '' || trim($body) === '') {
            return ['ok' => false, 'error' => 'remote_chat_id_and_body_required'];
        }

        $normalizedContact = trim($contactRef) !== ''
            ? $this->channelService->normalizeContactRef($contactRef)
            : $this->channelService->normalizeContactRef($remoteChatId);
        if ($normalizedContact === '') {
            return ['ok' => false, 'error' => 'contact_not_detected'];
        }

        $dedupe = $this->channelService->registerInboundEvent(
            $provider,
            $eventName,
            trim($externalEventId),
            trim($remoteChatId),
            $normalizedContact,
            $eventPayload
        );
        if ($dedupe === false) {
            return ['ok' => true, 'ignored' => true, 'reason' => 'duplicate_event'];
        }

        $clientId = $this->channelService->findClientIdByPhone($normalizedContact);
        if ($clientId <= 0) {
            $this->channelService->logMessage(
                $provider,
                'inbound',
                0,
                trim($remoteChatId),
                trim($externalEventId),
                $normalizedContact,
                trim($messageType) !== '' ? trim($messageType) : 'text',
                trim($body),
                $eventPayload,
                'unmatched'
            );
            return [
                'ok' => true,
                'matched' => false,
                'reason' => 'client_not_found',
                'contact_ref' => $normalizedContact,
            ];
        }

        $this->channelService->logMessage(
            $provider,
            'inbound',
            $clientId,
            trim($remoteChatId),
            trim($externalEventId),
            $normalizedContact,
            trim($messageType) !== '' ? trim($messageType) : 'text',
            trim($body),
            $eventPayload,
            'received'
        );
        $this->channelService->logClientInteractionInbound(
            $clientId,
            $provider,
            $normalizedContact,
            trim($body),
            [
                'chat_id' => trim($remoteChatId),
                'message_id' => trim($externalEventId),
                'message_type' => trim($messageType) !== '' ? trim($messageType) : 'text',
            ]
        );

        return [
            'ok' => true,
            'matched' => true,
            'client_id' => $clientId,
            'contact_ref' => $normalizedContact,
        ];
    }
}

