<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Notifications\WebPushService;
use App\Queue\JobHandler;
use PDO;

final class SendDirectWebPushJob implements JobHandler
{
    public function handle(array $payload): void
    {
        require_once dirname(__DIR__, 2) . '/db_runtime.php';
        /** @var PDO|null $pdo */
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!($pdo instanceof PDO)) {
            throw new \RuntimeException('PDO no disponible para push directo.');
        }

        $userId = (int) ($payload['user_id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $service = new WebPushService($pdo);
        $subscriptions = $service->getUserSubscriptions($userId);
        if ($subscriptions === []) {
            return;
        }

        $title = trim((string) ($payload['title'] ?? 'Notificación CRM'));
        $body = trim((string) ($payload['body'] ?? ''));
        if ($body === '') {
            return;
        }

        $service->sendNotificationToSubscriptions($subscriptions, [
            'title' => $title,
            'body' => $body,
            'href' => trim((string) ($payload['href'] ?? 'router.php?view=dashboard')),
            'tag' => trim((string) ($payload['tag'] ?? ('trigger-push-' . $userId))),
            'type' => trim((string) ($payload['type'] ?? 'info')),
            'source' => 'trigger_engine',
        ]);
    }
}
