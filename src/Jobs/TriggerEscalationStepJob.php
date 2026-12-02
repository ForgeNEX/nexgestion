<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Queue\JobHandler;
use App\Triggers\TriggerEngine;
use PDO;

final class TriggerEscalationStepJob implements JobHandler
{
    public function handle(array $payload): void
    {
        require_once dirname(__DIR__, 2) . '/db_runtime.php';
        /** @var PDO|null $pdo */
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!($pdo instanceof PDO)) {
            throw new \RuntimeException('PDO no disponible para escalado de triggers.');
        }

        $engine = new TriggerEngine($pdo);
        $engine->executeScheduledStep($payload);
    }
}
