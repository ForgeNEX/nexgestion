<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Queue\JobHandler;
use PDO;

final class SendQueuedEmailJob implements JobHandler
{
    public function handle(array $payload): void
    {
        require_once dirname(__DIR__, 2) . '/db_runtime.php';
        /** @var PDO|null $pdo */
        $pdo = $GLOBALS['pdo'] ?? null;
        // El worker CLI no pasa por el bootstrap web. smtp_mailer necesita los
        // helpers de secretos incluso cuando el modo efectivo sea "platform".
        require_once dirname(__DIR__, 2) . '/helpers.php';
        require_once dirname(__DIR__) . '/Mail/smtp_mailer.php';

        if (!($pdo instanceof PDO)) {
            throw new \RuntimeException('PDO no disponible para cola de email.');
        }

        $toEmail = strtolower(trim((string) ($payload['to_email'] ?? '')));
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $subject = trim((string) ($payload['subject'] ?? ''));
        $textBody = (string) ($payload['text_body'] ?? '');
        $htmlBody = array_key_exists('html_body', $payload) ? (string) ($payload['html_body'] ?? '') : null;
        $toName = trim((string) ($payload['to_name'] ?? ''));
        $options = is_array($payload['options'] ?? null) ? $payload['options'] : [];
        $notificationDeliveryId = (int) ($options['notification_delivery_id'] ?? 0);
        unset($options['notification_delivery_id']);
        $cleanupPaths = array_values(array_filter(array_map(
            static fn($value): string => trim((string) $value),
            is_array($options['cleanup_paths'] ?? null) ? $options['cleanup_paths'] : []
        )));
        unset($options['cleanup_paths']);

        $sent = false;
        try {
            $result = smtp_mailer_send(
                $pdo,
                $toEmail,
                $subject,
                $textBody,
                $htmlBody,
                $toName !== '' ? $toName : null,
                $options
            );
            if (($result['ok'] ?? false) !== true) {
                throw new \RuntimeException((string) ($result['error'] ?? 'El envío SMTP no se pudo completar.'));
            }
            if ($notificationDeliveryId > 0) {
                $pdo->prepare("\n                    UPDATE notification_deliveries\n                    SET status = 'accepted', delivered_at = CURRENT_TIMESTAMP, provider_message = :provider_message\n                    WHERE id = :id AND channel = 'email'\n                ")->execute([
                    ':id' => $notificationDeliveryId,
                    ':provider_message' => mb_substr((string) ($result['provider_message_id'] ?? $result['message_id'] ?? 'SMTP accepted'), 0, 255, 'UTF-8'),
                ]);
            }
            $sent = true;
        } catch (\Throwable $e) {
            if ($notificationDeliveryId > 0) {
                try {
                    $pdo->prepare("\n                        UPDATE notification_deliveries\n                        SET status = 'retrying', provider_message = :provider_message\n                        WHERE id = :id AND channel = 'email'\n                    ")->execute([
                        ':id' => $notificationDeliveryId,
                        ':provider_message' => mb_substr($e->getMessage(), 0, 255, 'UTF-8'),
                    ]);
                } catch (\Throwable) {
                    // El dispatcher conservará el error y aplicará sus reintentos.
                }
            }
            throw $e;
        } finally {
            if ($sent) {
                foreach ($cleanupPaths as $path) {
                    if ($path !== '' && is_file($path)) {
                        @unlink($path);
                    }
                }
            }
        }
    }
}
