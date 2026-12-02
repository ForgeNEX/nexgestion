<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Notifications\FcmPushService;
use App\Queue\JobHandler;
use PDO;

final class SendDirectFcmPushJob implements JobHandler
{
    public function handle(array $payload): void
    {
        require_once dirname(__DIR__, 2) . '/db_runtime.php';
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!($pdo instanceof PDO)) {
            throw new \RuntimeException('PDO no disponible para FCM directo.');
        }

        $userId = (int) ($payload['user_id'] ?? 0);
        $body = trim((string) ($payload['body'] ?? ''));
        if ($userId <= 0 || $body === '') {
            return;
        }

        (new FcmPushService($pdo))->sendToUser($userId, [
            'title' => trim((string) ($payload['title'] ?? 'Notificación CRM')),
            'body' => $body,
            'href' => trim((string) ($payload['href'] ?? '')),
            'type' => trim((string) ($payload['type'] ?? 'info')),
            'data' => is_array($payload['data'] ?? null) ? $payload['data'] : [],
        ], trim((string) ($payload['audience'] ?? 'staff')) ?: 'staff');
    }
}
