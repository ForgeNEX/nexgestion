<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Notifications\WebPushService;
use App\Queue\JobHandler;
use PDO;
use Throwable;

final class SendWebPushNotificationJob implements JobHandler
{
    public function handle(array $payload): void
    {
        require_once dirname(__DIR__, 2) . '/db_runtime.php';
        /** @var PDO|null $pdo */
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!($pdo instanceof PDO)) {
            throw new \RuntimeException('PDO no disponible para job push.');
        }

        $notificationId = (int) ($payload['notification_id'] ?? 0);
        if ($notificationId <= 0) {
            return;
        }

        $notification = $this->loadNotification($pdo, $notificationId);
        if (!$notification) {
            return;
        }
        $userId = (int) ($notification['user_id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $service = new WebPushService($pdo);
        $subscriptions = $service->getUserSubscriptions($userId);
        if ($subscriptions === []) {
            return;
        }

        $result = $service->sendNotificationToSubscriptions($subscriptions, [
            'title' => $this->titleFromType((string) ($notification['type'] ?? 'info')),
            'body' => (string) ($notification['message'] ?? ''),
            'href' => (string) ($notification['href'] ?? 'router.php?view=dashboard'),
            'tag' => 'crm-notif-' . $notificationId,
            'id' => $notificationId,
            'type' => (string) ($notification['type'] ?? 'info'),
        ]);

        $this->registerDelivery($pdo, $notificationId, $result);
    }

    private function loadNotification(PDO $pdo, int $notificationId): ?array
    {
        try {
            $stmt = $pdo->prepare('SELECT id, user_id, type, message, href FROM notifications WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $notificationId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function registerDelivery(PDO $pdo, int $notificationId, array $result): void
    {
        $status = ((int) ($result['failed'] ?? 0) === 0) ? 'delivered' : 'failed';
        $message = '';
        if (isset($result['error']) && trim((string) $result['error']) !== '') {
            $message = trim((string) $result['error']);
        } else {
            $message = 'sent=' . (int) ($result['sent'] ?? 0) . ',failed=' . (int) ($result['failed'] ?? 0);
        }
        try {
            $stmt = $pdo->prepare("
                INSERT INTO notification_deliveries (notification_id, channel, status, delivered_at, provider_message)
                VALUES (:notification_id, 'push', :status, CURRENT_TIMESTAMP, :provider_message)
            ");
            $stmt->execute([
                ':notification_id' => $notificationId,
                ':status' => $status,
                ':provider_message' => mb_substr($message, 0, 255),
            ]);
        } catch (Throwable $e) {
        }
    }

    private function titleFromType(string $type): string
    {
        $type = strtolower(trim($type));
        return match ($type) {
            'warning' => 'Alerta CRM',
            'error' => 'Error CRM',
            'success' => 'Acción completada',
            default => 'Notificación CRM',
        };
    }
}
