<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Service\CalendarService;
use App\Queue\JobHandler;
use PDO;

final class SendCalendarEventMailBatchJob implements JobHandler
{
    public function handle(array $payload): void
    {
        require_once dirname(__DIR__, 2) . '/db_runtime.php';
        /** @var PDO|null $pdo */
        $pdo = $GLOBALS['pdo'] ?? null;
        require_once dirname(__DIR__) . '/Application/Service/CalendarService.php';

        if (!($pdo instanceof PDO)) {
            throw new \RuntimeException('PDO no disponible para cola de calendario.');
        }

        $eventId = (int) ($payload['event_id'] ?? 0);
        $kind = trim((string) ($payload['kind'] ?? 'invite'));
        $actorUserId = (int) ($payload['actor_user_id'] ?? 0);
        $options = is_array($payload['options'] ?? null) ? $payload['options'] : [];
        if ($eventId <= 0) {
            return;
        }

        $service = new CalendarService($pdo);
        $result = $service->processQueuedEventMailBatch($eventId, $kind, $options, $actorUserId);
        if (!($result['ok'] ?? false)) {
            throw new \RuntimeException((string) ($result['error'] ?? 'No se pudo procesar el lote de correo del calendario.'));
        }
    }
}
