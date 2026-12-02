<?php

declare(strict_types=1);

namespace App\Billing\Verifactu\Jobs;

use App\Billing\Verifactu\VerifactuService;
use App\Queue\JobHandler;
use PDO;
use RuntimeException;

final class SubmitCancellationJob implements JobHandler
{
    /** @param array<string,mixed> $payload */
    public function handle(array $payload): void
    {
        require_once dirname(__DIR__, 4) . '/db_runtime.php';
        /** @var PDO|null $pdo */
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('PDO no disponible para la cola fiscal.');
        }
        $cancellationId = (int) ($payload['cancellation_id'] ?? 0);
        if ($cancellationId <= 0) {
            throw new RuntimeException('El job fiscal no contiene una anulación válida.');
        }
        $result = (new VerifactuService($pdo))->submitCancellation($cancellationId);
        if (empty($result['ok'])) {
            throw new RuntimeException((string) ($result['error'] ?? 'No se pudo enviar la anulación a AEAT.'));
        }
    }
}
