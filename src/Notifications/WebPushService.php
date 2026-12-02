<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Notifications;

use PDO;
use Throwable;

final class WebPushService
{
    public function __construct(private PDO $pdo) {}

    public function isConfigured(): bool
    {
        $public = trim((string) app_env('WEBPUSH_VAPID_PUBLIC_KEY', ''));
        $private = trim((string) app_env('WEBPUSH_VAPID_PRIVATE_KEY', ''));
        $subject = trim((string) app_env('WEBPUSH_VAPID_SUBJECT', 'mailto:admin@example.com'));
        return $public !== '' && $private !== '' && $subject !== '';
    }

    /**
     * @param array<int, array<string,mixed>> $subscriptions
     */
    public function sendNotificationToSubscriptions(array $subscriptions, array $payload): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'sent' => 0, 'failed' => count($subscriptions), 'error' => 'VAPID no configurado'];
        }
        if (!class_exists(\Minishlink\WebPush\WebPush::class)) {
            return ['ok' => false, 'sent' => 0, 'failed' => count($subscriptions), 'error' => 'Librería WebPush no disponible'];
        }

        $auth = [
            'VAPID' => [
                'subject' => (string) app_env('WEBPUSH_VAPID_SUBJECT', 'mailto:admin@example.com'),
                'publicKey' => (string) app_env('WEBPUSH_VAPID_PUBLIC_KEY', ''),
                'privateKey' => (string) app_env('WEBPUSH_VAPID_PRIVATE_KEY', ''),
            ],
        ];

        $webPush = new \Minishlink\WebPush\WebPush($auth);
        $webPush->setAutomaticPadding(true);

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $queued = 0;
        foreach ($subscriptions as $sub) {
            $endpoint = trim((string) ($sub['endpoint'] ?? ''));
            $p256dh = trim((string) ($sub['p256dh'] ?? ''));
            $authSecret = trim((string) ($sub['auth_secret'] ?? ''));
            if ($endpoint === '' || $p256dh === '' || $authSecret === '') {
                continue;
            }
            $subscription = \Minishlink\WebPush\Subscription::create([
                'endpoint' => $endpoint,
                'publicKey' => $p256dh,
                'authToken' => $authSecret,
            ]);
            $webPush->queueNotification($subscription, $body ?: '{}');
            $queued++;
        }

        $sent = 0;
        $failed = 0;
        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;
                continue;
            }
            $failed++;
            try {
                $endpoint = (string) $report->getRequest()->getUri();
                $reason = (string) $report->getReason();
                if ($report->isSubscriptionExpired()) {
                    $this->deactivateByEndpoint($endpoint);
                }
                if (function_exists('app_log')) {
                    app_log()->warning('WebPush delivery failed', ['endpoint' => $endpoint, 'reason' => $reason]);
                }
            } catch (Throwable $e) {
            }
        }

        return ['ok' => $failed === 0, 'sent' => $sent, 'failed' => $failed, 'queued' => $queued];
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public function getUserSubscriptions(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, endpoint, p256dh, auth_secret
                FROM push_subscriptions
                WHERE user_id = :user_id
                  AND is_active = 1
                ORDER BY id DESC
            ");
            $stmt->execute([':user_id' => $userId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    private function deactivateByEndpoint(string $endpoint): void
    {
        if ($endpoint === '') {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE push_subscriptions
                SET is_active = 0, updated_at = CURRENT_TIMESTAMP
                WHERE endpoint = :endpoint
            ");
            $stmt->execute([':endpoint' => $endpoint]);
        } catch (Throwable $e) {
        }
    }
}

