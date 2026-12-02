<?php
/**
 * Helpers para recibir y persistir eventos webhook de Brevo relacionados con campañas.
 */

require_once __DIR__ . '/campaign_mailer.php';
require_once __DIR__ . '/campaign_suppression.php';

function campaign_brevo_webhook_parse_custom_header(?string $value): array
{
    $result = [];
    $raw = trim((string) $value);
    if ($raw === '') {
        return $result;
    }
    foreach (preg_split('/\|/', $raw) ?: [] as $part) {
        $part = trim((string) $part);
        if ($part === '' || !str_contains($part, ':')) {
            continue;
        }
        [$key, $itemValue] = explode(':', $part, 2);
        $key = strtolower(trim((string) $key));
        $itemValue = trim((string) $itemValue);
        if ($key !== '' && $itemValue !== '') {
            $result[$key] = $itemValue;
        }
    }
    return $result;
}

function campaign_brevo_webhook_normalize_event(string $event): array
{
    $event = strtolower(trim($event));
    $map = [
        'request' => ['delivery_status' => 'pending', 'summary' => 'Brevo recibió la solicitud de envío.'],
        'delivered' => ['delivery_status' => 'sent', 'summary' => 'Entregado en destino según Brevo.'],
        'opened' => ['delivery_status' => 'sent', 'summary' => 'Correo abierto por el destinatario.'],
        'unique_opened' => ['delivery_status' => 'sent', 'summary' => 'Primera apertura detectada por Brevo.'],
        'click' => ['delivery_status' => 'sent', 'summary' => 'Click detectado en el correo.'],
        'proxy_open' => ['delivery_status' => 'sent', 'summary' => 'Proxy open detectado por Brevo.'],
        'unique_proxy_open' => ['delivery_status' => 'sent', 'summary' => 'Unique proxy open detectado por Brevo.'],
        'deferred' => ['delivery_status' => 'pending', 'summary' => 'Entrega diferida temporalmente.'],
        'soft_bounce' => ['delivery_status' => 'failed', 'summary' => 'Soft bounce reportado por Brevo.'],
        'hard_bounce' => ['delivery_status' => 'failed', 'summary' => 'Hard bounce reportado por Brevo.'],
        'invalid_email' => ['delivery_status' => 'failed', 'summary' => 'Email inválido según Brevo.'],
        'blocked' => ['delivery_status' => 'failed', 'summary' => 'Brevo bloqueó el envío al destinatario.'],
        'spam' => ['delivery_status' => 'failed', 'summary' => 'El destinatario marcó el correo como spam.'],
        'error' => ['delivery_status' => 'failed', 'summary' => 'Brevo devolvió error de entrega.'],
        'unsubscribed' => ['delivery_status' => 'failed', 'summary' => 'El destinatario se dio de baja.'],
    ];
    return $map[$event] ?? ['delivery_status' => null, 'summary' => 'Evento Brevo recibido.'];
}

function campaign_brevo_webhook_event_datetime(array $payload): ?string
{
    $candidates = [
        trim((string) ($payload['date_event'] ?? '')),
        trim((string) ($payload['date'] ?? '')),
    ];
    foreach ($candidates as $candidate) {
        if ($candidate === '') {
            continue;
        }
        $ts = strtotime($candidate);
        if ($ts !== false) {
            return date('Y-m-d H:i:s', $ts);
        }
    }
    $epoch = (int) ($payload['ts_event'] ?? 0);
    if ($epoch <= 0) {
        $epoch = (int) ($payload['ts'] ?? 0);
    }
    if ($epoch > 0) {
        return gmdate('Y-m-d H:i:s', $epoch);
    }
    return null;
}

function campaign_brevo_webhook_fingerprint(array $payload, string $event, string $email, string $messageId): string
{
    $basis = [
        'event' => $event,
        'email' => strtolower($email),
        'message_id' => $messageId,
        'ts_event' => (string) ($payload['ts_event'] ?? ''),
        'ts' => (string) ($payload['ts'] ?? ''),
        'date_event' => (string) ($payload['date_event'] ?? ''),
        'date' => (string) ($payload['date'] ?? ''),
        'custom' => (string) ($payload['X-Mailin-custom'] ?? ''),
    ];
    return sha1(json_encode($basis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $event . '|' . $email . '|' . $messageId);
}

function campaign_brevo_webhook_find_delivery(PDO $pdo, int $campaignId, string $recipientEmail, string $messageId, array $customData): ?array
{
    $deliveryId = (int) ($customData['delivery_id'] ?? 0);
    if ($deliveryId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM email_campaign_deliveries WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $deliveryId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $row;
        }
    }

    if ($campaignId > 0 && $recipientEmail !== '') {
        $stmt = $pdo->prepare('
            SELECT *
            FROM email_campaign_deliveries
            WHERE campaign_id = :campaign_id
              AND LOWER(recipient_email) = :recipient_email
            ORDER BY id DESC
            LIMIT 1
        ');
        $stmt->execute([
            ':campaign_id' => $campaignId,
            ':recipient_email' => strtolower($recipientEmail),
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $row;
        }
    }

    if ($messageId !== '') {
        $stmt = $pdo->prepare('
            SELECT *
            FROM email_campaign_deliveries
            WHERE provider_message_id = :provider_message_id
            ORDER BY id DESC
            LIMIT 1
        ');
        $stmt->execute([':provider_message_id' => $messageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $row;
        }
    }

    return null;
}

function campaign_brevo_webhook_update_delivery(PDO $pdo, array $delivery, array $payload, string $event, array $normalized): void
{
    $deliveryId = (int) ($delivery['id'] ?? 0);
    if ($deliveryId <= 0) {
        return;
    }

    $reason = trim((string) ($payload['reason'] ?? ''));
    $summary = trim((string) ($normalized['summary'] ?? ''));
    $deliveryStatus = $normalized['delivery_status'] ?? null;
    $messageId = trim((string) ($payload['message-id'] ?? ''));
    $responseJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($responseJson)) {
        $responseJson = null;
    }

    $sql = "
        UPDATE email_campaign_deliveries
        SET provider_key = :provider_key,
            provider_message_id = CASE WHEN :provider_message_id <> '' THEN :provider_message_id ELSE provider_message_id END,
            provider_trace_summary = :provider_trace_summary,
            provider_response_json = :provider_response_json,
            updated_at = CURRENT_TIMESTAMP";
    $params = [
        ':provider_key' => 'brevo',
        ':provider_message_id' => $messageId,
        ':provider_trace_summary' => $summary !== '' ? $summary : null,
        ':provider_response_json' => $responseJson,
        ':id' => $deliveryId,
    ];

    if ($deliveryStatus === 'sent') {
        $sql .= ',
            status = \'sent\',
            last_error = NULL,
            sent_at = COALESCE(sent_at, CURRENT_TIMESTAMP)';
    } elseif ($deliveryStatus === 'pending') {
        $sql .= ',
            status = CASE WHEN status = \'sent\' THEN status ELSE \'pending\' END';
    } elseif ($deliveryStatus === 'failed') {
        $sql .= ',
            status = \'failed\',
            last_error = :last_error';
        $params[':last_error'] = $reason !== '' ? $reason : $summary;
    }

    $sql .= ' WHERE id = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
}

function campaign_brevo_webhook_insert_event(PDO $pdo, int $campaignId, ?int $deliveryId, string $recipientEmail, string $messageId, string $event, string $summary, ?string $eventAt, array $payload): void
{
    $fingerprint = campaign_brevo_webhook_fingerprint($payload, $event, $recipientEmail, $messageId);
    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payloadJson)) {
        $payloadJson = '{}';
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $sql = '
            INSERT OR IGNORE INTO email_campaign_delivery_events
                (delivery_id, campaign_id, recipient_email, provider_key, provider_message_id, event_key, event_fingerprint, event_at, payload_json, summary)
            VALUES
                (:delivery_id, :campaign_id, :recipient_email, :provider_key, :provider_message_id, :event_key, :event_fingerprint, :event_at, :payload_json, :summary)
        ';
    } else {
        $sql = '
            INSERT IGNORE INTO email_campaign_delivery_events
                (delivery_id, campaign_id, recipient_email, provider_key, provider_message_id, event_key, event_fingerprint, event_at, payload_json, summary)
            VALUES
                (:delivery_id, :campaign_id, :recipient_email, :provider_key, :provider_message_id, :event_key, :event_fingerprint, :event_at, :payload_json, :summary)
        ';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':delivery_id' => $deliveryId,
        ':campaign_id' => $campaignId,
        ':recipient_email' => strtolower($recipientEmail),
        ':provider_key' => 'brevo',
        ':provider_message_id' => $messageId !== '' ? $messageId : null,
        ':event_key' => $event,
        ':event_fingerprint' => $fingerprint,
        ':event_at' => $eventAt,
        ':payload_json' => $payloadJson,
        ':summary' => $summary !== '' ? $summary : null,
    ]);
}

function campaign_brevo_webhook_update_campaign_status(PDO $pdo, int $campaignId): void
{
    if ($campaignId <= 0) {
        return;
    }
    $stmt = $pdo->prepare('
        SELECT
            COUNT(*) AS total_count,
            SUM(CASE WHEN status = \'pending\' THEN 1 ELSE 0 END) AS pending_count,
            SUM(CASE WHEN status = \'failed\' THEN 1 ELSE 0 END) AS failed_count,
            SUM(CASE WHEN status = \'sent\' THEN 1 ELSE 0 END) AS sent_count
        FROM email_campaign_deliveries
        WHERE campaign_id = :campaign_id
    ');
    $stmt->execute([':campaign_id' => $campaignId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $pendingCount = (int) ($row['pending_count'] ?? 0);
    $failedCount = (int) ($row['failed_count'] ?? 0);
    $sentCount = (int) ($row['sent_count'] ?? 0);
    $totalCount = (int) ($row['total_count'] ?? 0);

    if ($totalCount <= 0) {
        return;
    }
    $nextStatus = 'processing';
    if ($pendingCount === 0) {
        $nextStatus = $failedCount > 0 ? 'failed' : ($sentCount > 0 ? 'sent' : 'draft');
    }
    $stmtUpdate = $pdo->prepare('UPDATE email_campaigns SET status = :status WHERE id = :id');
    $stmtUpdate->execute([
        ':status' => $nextStatus,
        ':id' => $campaignId,
    ]);
}

function campaign_brevo_webhook_suppression_payload(string $event, int $campaignId, string $summary, array $payload): ?array
{
    $reasonMap = [
        'hard_bounce' => 'hard_bounce',
        'invalid_email' => 'invalid_email',
        'blocked' => 'blocked',
        'spam' => 'spam_complaint',
        'unsubscribed' => 'unsubscribed',
    ];
    $reasonKey = $reasonMap[$event] ?? null;
    if ($reasonKey === null) {
        return null;
    }

    $notes = trim((string) ($payload['reason'] ?? ''));
    if ($notes === '') {
        $notes = $summary;
    } elseif ($summary !== '' && !str_contains($summary, $notes)) {
        $notes = $summary . ' ' . $notes;
    }

    return [
        'reason_key' => $reasonKey,
        'source_provider' => 'brevo',
        'source_event' => $event,
        'source_campaign_id' => $campaignId > 0 ? $campaignId : null,
        'notes' => $notes,
    ];
}

function campaign_brevo_webhook_handle(PDO $pdo, array $payload, array $headersLower): array
{
    $configuredSecret = campaign_mailer_ensure_brevo_webhook_secret($pdo);
    if ($configuredSecret === '') {
        return ['ok' => false, 'error' => 'Secret de webhook Brevo no configurado.'];
    }
    $receivedSecret = trim((string) ($headersLower['x-crm-webhook-secret'] ?? ''));
    if ($receivedSecret === '' || !hash_equals($configuredSecret, $receivedSecret)) {
        return ['ok' => false, 'error' => 'Secret de webhook inválido.'];
    }

    $event = strtolower(trim((string) ($payload['event'] ?? '')));
    $recipientEmail = strtolower(trim((string) ($payload['email'] ?? '')));
    $messageId = trim((string) ($payload['message-id'] ?? ''));
    $customData = campaign_brevo_webhook_parse_custom_header((string) ($payload['X-Mailin-custom'] ?? ''));
    $campaignId = (int) ($customData['campaign_id'] ?? 0);
    $normalized = campaign_brevo_webhook_normalize_event($event);
    $eventAt = campaign_brevo_webhook_event_datetime($payload);

    if ($event === '' || $recipientEmail === '') {
        return ['ok' => false, 'error' => 'Payload Brevo incompleto.'];
    }

    $delivery = campaign_brevo_webhook_find_delivery($pdo, $campaignId, $recipientEmail, $messageId, $customData);
    if (!is_array($delivery)) {
        return [
            'ok' => true,
            'ignored' => true,
            'reason' => 'delivery_not_found',
            'event' => $event,
            'email' => $recipientEmail,
        ];
    }

    $deliveryId = (int) ($delivery['id'] ?? 0);
    if ($campaignId <= 0) {
        $campaignId = (int) ($delivery['campaign_id'] ?? 0);
    }
    $summary = trim((string) ($normalized['summary'] ?? ''));
    $reason = trim((string) ($payload['reason'] ?? ''));
    if ($reason !== '') {
        $summary = $summary !== '' ? ($summary . ' ' . $reason) : $reason;
    }

    campaign_brevo_webhook_update_delivery($pdo, $delivery, $payload, $event, $normalized);
    campaign_brevo_webhook_insert_event($pdo, $campaignId, $deliveryId > 0 ? $deliveryId : null, $recipientEmail, $messageId, $event, $summary, $eventAt, $payload);
    $suppressionPayload = campaign_brevo_webhook_suppression_payload($event, $campaignId, $summary, $payload);
    if (is_array($suppressionPayload)) {
        campaign_suppression_upsert($pdo, $recipientEmail, $suppressionPayload);
        campaign_suppression_apply_client_consent($pdo, $recipientEmail, 'brevo_webhook_' . $event);
    }
    campaign_brevo_webhook_update_campaign_status($pdo, $campaignId);

    return [
        'ok' => true,
        'campaign_id' => $campaignId,
        'delivery_id' => $deliveryId,
        'event' => $event,
        'email' => $recipientEmail,
    ];
}
