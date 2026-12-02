<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Webhook;

use PDO;

class WebhookDispatcher
{
    private const DEFAULT_CB_THRESHOLD = 5;
    private const DEFAULT_CB_COOLDOWN_MINUTES = 60;

    public function __construct(private PDO $pdo) {}

    /**
     * Encola entregas para todos los endpoints suscritos al evento.
     * La entrega real ocurre en el job (queue worker) para no bloquear la request.
     */
    public function fire(string $event, array $data): void
    {
        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare("
                    SELECT id, url, secret, events
                    FROM webhook_endpoints
                    WHERE is_active = 1
                      AND (suspended_until IS NULL OR suspended_until <= CURRENT_TIMESTAMP)
                ");
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $endpoints = [];
                foreach ($rows as $row) {
                    $events = json_decode((string) ($row['events'] ?? '[]'), true);
                    if (!is_array($events) || !in_array($event, $events, true)) {
                        continue;
                    }
                    $endpoints[] = [
                        'id' => $row['id'] ?? null,
                        'url' => $row['url'] ?? null,
                        'secret' => $row['secret'] ?? null,
                    ];
                }
            } else {
                $stmt = $this->pdo->prepare("
                    SELECT id, url, secret
                    FROM webhook_endpoints
                    WHERE is_active = 1
                      AND (suspended_until IS NULL OR suspended_until <= CURRENT_TIMESTAMP)
                      AND JSON_CONTAINS(events, :event)
                ");
                $stmt->execute([':event' => json_encode($event)]);
                $endpoints = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (\Throwable $e) {
            // tabla no existe aún o driver sin JSON_CONTAINS — ignorar silenciosamente
            return;
        }

        if (empty($endpoints)) {
            return;
        }

        $payload = json_encode([
            'event' => $event,
            'ts'    => time(),
            'data'  => $data,
        ], JSON_UNESCAPED_UNICODE);

        foreach ($endpoints as $ep) {
            try {
                // Registrar la entrega pendiente
                $ins = $this->pdo->prepare("
                    INSERT INTO webhook_deliveries (endpoint_id, event, payload, status)
                    VALUES (:eid, :event, :payload, 'pending')
                ");
                $ins->execute([
                    ':eid'     => $ep['id'],
                    ':event'   => $event,
                    ':payload' => $payload,
                ]);
                $deliveryId = (int) $this->pdo->lastInsertId();

                // Encolar el job de entrega asíncrona
                global $pdo;
                $dispatcher = new \App\Queue\JobDispatcher($pdo ?? $this->pdo);
                $dispatcher->dispatch(\App\Webhook\WebhookJob::class, [
                    'delivery_id' => $deliveryId,
                    'url'         => $ep['url'],
                    'secret'      => $ep['secret'],
                    'event'       => $event,
                    'payload'     => $payload,
                ]);

                // Actualizar last_triggered_at del endpoint
                $nowExpr = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? 'CURRENT_TIMESTAMP'
                    : 'NOW()';
                $this->pdo->prepare("
                    UPDATE webhook_endpoints SET last_triggered_at = {$nowExpr} WHERE id = :id
                ")->execute([':id' => $ep['id']]);

            } catch (\Throwable $e) {
                // No interrumpir el flujo principal
            }
        }
    }

    /**
     * Envío síncrono directo (para tests y comandos manuales).
     *
     * @return array{ok:bool,status:int,body:string,duration_ms:int}
     */
    public function deliverNow(string $url, string $secret, string $event, array $data): array
    {
        $payload   = json_encode(['event' => $event, 'ts' => time(), 'data' => $data],
                                  JSON_UNESCAPED_UNICODE);
        $signature = 'sha256=' . hash_hmac('sha256', (string)$payload, $secret);
        $delivery  = bin2hex(random_bytes(8));

        $start = microtime(true);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-CRM-Event: '     . $event,
                'X-CRM-Delivery: '  . $delivery,
                'X-CRM-Signature: ' . $signature,
                'User-Agent: CRMNEXGestion/1.0',
            ],
        ]);

        $body    = (string) curl_exec($ch);
        $code    = (int)    curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errMsg  = curl_error($ch);
        curl_close($ch);

        $durationMs = (int) ((microtime(true) - $start) * 1000);
        $ok         = $code >= 200 && $code < 300;

        return [
            'ok'          => $ok,
            'status'      => $code,
            'body'        => $errMsg !== '' ? $errMsg : mb_substr($body, 0, 500),
            'duration_ms' => $durationMs,
        ];
    }

    /**
     * Reintenta una entrega pendiente desde webhook_deliveries.
     */
    public function retryDelivery(int $deliveryId): void
    {
        $stmt = $this->pdo->prepare("
            SELECT d.*, e.url, e.secret
            FROM webhook_deliveries d
            JOIN webhook_endpoints e ON e.id = d.endpoint_id
            WHERE d.id = :id LIMIT 1
        ");
        $stmt->execute([':id' => $deliveryId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return;
        }
        if (!$this->canDeliverEndpoint((int) ($row['endpoint_id'] ?? 0))) {
            return;
        }

        $payload   = (string)($row['payload'] ?? '{}');
        $signature = 'sha256=' . hash_hmac('sha256', $payload, (string)$row['secret']);
        $delivery  = bin2hex(random_bytes(8));

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $row['url'],
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-CRM-Event: '     . $row['event'],
                'X-CRM-Delivery: '  . $delivery,
                'X-CRM-Signature: ' . $signature,
                'User-Agent: CRMNEXGestion/1.0',
            ],
        ]);
        $body   = (string) curl_exec($ch);
        $code   = (int)    curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errMsg = curl_error($ch);
        curl_close($ch);

        $ok       = $code >= 200 && $code < 300;
        $attempts = (int)($row['attempts'] ?? 0) + 1;

        $backoff  = [300, 1800, 7200]; // 5min, 30min, 2h
        $nextRetry = null;
        if (!$ok && $attempts < 3) {
            $nextRetry = date('Y-m-d H:i:s', time() + ($backoff[$attempts - 1] ?? 7200));
        }

        $this->pdo->prepare("
            UPDATE webhook_deliveries
            SET status = :status, response_code = :code,
                response_body = :body, attempts = :attempts,
                next_retry_at = :retry
            WHERE id = :id
        ")->execute([
            ':status'   => $ok ? 'sent' : 'failed',
            ':code'     => $code > 0 ? $code : null,
            ':body'     => $errMsg !== '' ? $errMsg : mb_substr($body, 0, 500),
            ':attempts' => $attempts,
            ':retry'    => $nextRetry,
            ':id'       => $deliveryId,
        ]);

        $this->updateCircuitBreakerState((int) ($row['endpoint_id'] ?? 0), $ok, $errMsg !== '' ? $errMsg : mb_substr($body, 0, 500));
    }

    private function canDeliverEndpoint(int $endpointId): bool
    {
        if ($endpointId <= 0) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare("
                SELECT is_active, suspended_until
                FROM webhook_endpoints
                WHERE id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $endpointId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return false;
            }
            if ((int) ($row['is_active'] ?? 0) !== 1) {
                return false;
            }
            $suspendedUntil = trim((string) ($row['suspended_until'] ?? ''));
            if ($suspendedUntil === '') {
                return true;
            }
            $ts = strtotime($suspendedUntil);
            if ($ts === false) {
                return true;
            }
            return $ts <= time();
        } catch (\Throwable) {
            return true;
        }
    }

    private function updateCircuitBreakerState(int $endpointId, bool $ok, string $lastError): void
    {
        if ($endpointId <= 0) {
            return;
        }
        $threshold = max(1, (int) ($_ENV['WEBHOOK_CB_FAIL_THRESHOLD'] ?? self::DEFAULT_CB_THRESHOLD));
        $cooldownMinutes = max(1, (int) ($_ENV['WEBHOOK_CB_COOLDOWN_MINUTES'] ?? self::DEFAULT_CB_COOLDOWN_MINUTES));
        try {
            $stmt = $this->pdo->prepare("
                SELECT consecutive_failures
                FROM webhook_endpoints
                WHERE id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $endpointId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return;
            }
            $currentFailures = max(0, (int) ($row['consecutive_failures'] ?? 0));
            if ($ok) {
                $this->pdo->prepare("
                    UPDATE webhook_endpoints
                    SET consecutive_failures = 0,
                        suspended_until = NULL,
                        last_error = NULL
                    WHERE id = :id
                ")->execute([':id' => $endpointId]);
                return;
            }

            $newFailures = $currentFailures + 1;
            $suspendUntil = null;
            if ($newFailures >= $threshold) {
                $suspendUntil = date('Y-m-d H:i:s', time() + ($cooldownMinutes * 60));
            }

            $this->pdo->prepare("
                UPDATE webhook_endpoints
                SET consecutive_failures = :fails,
                    suspended_until = :suspended_until,
                    last_failure_at = CURRENT_TIMESTAMP,
                    last_error = :last_error
                WHERE id = :id
            ")->execute([
                ':fails' => $newFailures,
                ':suspended_until' => $suspendUntil,
                ':last_error' => $lastError !== '' ? $lastError : null,
                ':id' => $endpointId,
            ]);
        } catch (\Throwable) {
            // noop: compatibilidad si la migración todavía no fue aplicada.
        }
    }
}
