<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Notifications\FcmPushService;
use App\Queue\JobHandler;
use PDO;
use Throwable;

final class SendFcmNotificationJob implements JobHandler
{
    public function handle(array $payload): void
    {
        require_once dirname(__DIR__, 2) . '/db_runtime.php';
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!($pdo instanceof PDO)) {
            throw new \RuntimeException('PDO no disponible para job FCM.');
        }

        $notificationId = (int) ($payload['notification_id'] ?? 0);
        if ($notificationId <= 0) return;

        try {
            $stmt = $pdo->prepare('SELECT id, user_id, type, message, href FROM notifications WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $notificationId]);
            $notification = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($notification) || (int) ($notification['user_id'] ?? 0) <= 0) return;

            $result = (new FcmPushService($pdo))->sendToUser((int) $notification['user_id'], [
                'title' => $this->titleFromType((string) ($notification['type'] ?? 'info')),
                'body' => (string) ($notification['message'] ?? ''),
                'href' => (string) ($notification['href'] ?? ''),
                'type' => (string) ($notification['type'] ?? 'info'),
                'data' => ['notification_id' => (string) $notificationId],
            ]);
            $delivery = $pdo->prepare("INSERT INTO notification_deliveries (notification_id, channel, status, delivered_at, provider_message) VALUES (:notification_id, 'fcm', :status, CURRENT_TIMESTAMP, :provider_message)");
            $delivery->execute([
                ':notification_id' => $notificationId,
                ':status' => ((int) ($result['failed'] ?? 0) === 0) ? 'delivered' : 'failed',
                ':provider_message' => 'sent=' . (int) ($result['sent'] ?? 0) . ',failed=' . (int) ($result['failed'] ?? 0),
            ]);
        } catch (Throwable) {
            // Un fallo de canal nunca invalida la notificación core.
        }
    }

    private function titleFromType(string $type): string
    {
        return match (strtolower(trim($type))) {
            'warning' => 'Alerta CRM',
            'error' => 'Error CRM',
            'success' => 'Acción completada',
            default => 'Notificación CRM',
        };
    }
}
