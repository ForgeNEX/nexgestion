<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Integration;

use PDO;

class IntegrationLogger
{
    public function __construct(private PDO $pdo) {}

    public function log(array $row): void
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO core_integration_logs
            (provider, operation, endpoint, method, status_code, is_success, attempt, duration_ms, error_message, response_excerpt, request_id, created_at)
            VALUES
            (:provider, :operation, :endpoint, :method, :status_code, :is_success, :attempt, :duration_ms, :error_message, :response_excerpt, :request_id, CURRENT_TIMESTAMP)
        ');

        $stmt->execute([
            ':provider' => mb_substr((string) ($row['provider'] ?? 'unknown'), 0, 120),
            ':operation' => mb_substr((string) ($row['operation'] ?? 'request'), 0, 120),
            ':endpoint' => isset($row['endpoint']) ? (string) $row['endpoint'] : null,
            ':method' => mb_substr(strtoupper((string) ($row['method'] ?? 'GET')), 0, 10),
            ':status_code' => isset($row['status_code']) ? (int) $row['status_code'] : null,
            ':is_success' => !empty($row['is_success']) ? 1 : 0,
            ':attempt' => max(1, (int) ($row['attempt'] ?? 1)),
            ':duration_ms' => max(0, (int) ($row['duration_ms'] ?? 0)),
            ':error_message' => isset($row['error_message']) ? mb_substr((string) $row['error_message'], 0, 4000) : null,
            ':response_excerpt' => isset($row['response_excerpt']) ? mb_substr((string) $row['response_excerpt'], 0, 4000) : null,
            ':request_id' => isset($row['request_id']) ? mb_substr((string) $row['request_id'], 0, 64) : null,
        ]);
    }
}
