<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Queue;

use PDO;

class JobDispatcher
{
    public function __construct(private PDO $pdo) {}

    /**
     * Encola un job para ejecución inmediata o diferida.
     *
     * @param  string $class        FQCN del handler (debe implementar JobHandler)
     * @param  array  $payload      Datos que recibirá el handler
     * @param  int    $delaySeconds Segundos de espera antes de procesar
     * @param  string $queue        Nombre de la cola
     * @param  int    $maxAttempts  Intentos máximos antes de mover a failed_jobs
     * @return int    ID del job insertado
     */
    public function dispatch(
        string $class,
        array  $payload      = [],
        int    $delaySeconds = 0,
        string $queue        = 'default',
        int    $maxAttempts  = 3,
        ?string $idempotencyKey = null
    ): int {
        $maxAttempts = max(1, $maxAttempts);
        $availableAt = $delaySeconds > 0
            ? date('Y-m-d H:i:s', time() + $delaySeconds)
            : date('Y-m-d H:i:s');

        $envelope = [
            'class' => $class,
            'data' => $payload,
            'meta' => [
                'queue' => $queue,
                'max_attempts' => $maxAttempts,
                'delay_seconds' => max(0, $delaySeconds),
                'dispatched_at' => date('Y-m-d H:i:s'),
            ],
        ];

        $idempotencyKey = trim((string) $idempotencyKey);
        if ($idempotencyKey !== '') {
            $envelope['meta']['idempotency_key'] = mb_substr($idempotencyKey, 0, 190, 'UTF-8');
        }
        $hasIdempotencyKey = $this->columnExists('idempotency_key');
        if ($idempotencyKey !== '' && $hasIdempotencyKey) {
            $existing = $this->pdo->prepare('SELECT id FROM jobs WHERE idempotency_key = :idempotency_key LIMIT 1');
            $existing->execute([':idempotency_key' => mb_substr($idempotencyKey, 0, 190, 'UTF-8')]);
            $existingId = (int) ($existing->fetchColumn() ?: 0);
            if ($existingId > 0) {
                return $existingId;
            }
        }

        $columns = ['queue', 'payload', 'max_attempts', 'available_at'];
        $values = [':queue', ':payload', ':max_attempts', ':available_at'];
        $params = [
            ':queue'        => $queue,
            ':payload'      => json_encode($envelope, JSON_THROW_ON_ERROR),
            ':max_attempts' => $maxAttempts,
            ':available_at' => $availableAt,
        ];
        if ($idempotencyKey !== '' && $hasIdempotencyKey) {
            $columns[] = 'idempotency_key';
            $values[] = ':idempotency_key';
            $params[':idempotency_key'] = mb_substr($idempotencyKey, 0, 190, 'UTF-8');
        }

        try {
            $stmt = $this->pdo->prepare('INSERT INTO jobs (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
            $stmt->execute($params);
        } catch (\Throwable $e) {
            if ($idempotencyKey !== '' && $hasIdempotencyKey) {
                $existing = $this->pdo->prepare('SELECT id FROM jobs WHERE idempotency_key = :idempotency_key LIMIT 1');
                $existing->execute([':idempotency_key' => mb_substr($idempotencyKey, 0, 190, 'UTF-8')]);
                $existingId = (int) ($existing->fetchColumn() ?: 0);
                if ($existingId > 0) {
                    return $existingId;
                }
            }
            throw $e;
        }

        return (int) $this->pdo->lastInsertId();
    }

    private function columnExists(string $column): bool
    {
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query('PRAGMA table_info(jobs)');
                foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                    if ((string) ($row['name'] ?? '') === $column) {
                        return true;
                    }
                }
                return false;
            }
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = \'jobs\' AND column_name = :column_name');
            $stmt->execute([':column_name' => $column]);
            return ((int) $stmt->fetchColumn()) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Reencola todos los jobs fallidos de una cola.
     */
    public function retryFailed(string $queue = 'default'): int
    {
        $stmt = $this->pdo->prepare("
            SELECT id, queue, payload FROM failed_jobs WHERE queue = :queue
        ");
        $stmt->execute([':queue' => $queue]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $count = 0;
        foreach ($rows as $row) {
            $payloadRaw = (string) ($row['payload'] ?? '');
            $retryMaxAttempts = 3;
            $retryIdempotencyKey = null;
            try {
                $decoded = json_decode($payloadRaw, true, 512, JSON_THROW_ON_ERROR);
                $retryMaxAttempts = max(1, (int) ($decoded['meta']['max_attempts'] ?? 3));
                $retryIdempotencyKey = trim((string) ($decoded['meta']['idempotency_key'] ?? '')) ?: null;
            } catch (\Throwable) {
                $retryMaxAttempts = 3;
            }

            $columns = ['queue', 'payload', 'max_attempts', 'available_at'];
            $values = [':queue', ':payload', ':max_attempts', ':available_at'];
            $params = [
                ':queue'        => $row['queue'],
                ':payload'      => $payloadRaw,
                ':max_attempts' => $retryMaxAttempts,
                ':available_at' => date('Y-m-d H:i:s'),
            ];
            if ($retryIdempotencyKey !== null && $this->columnExists('idempotency_key')) {
                $columns[] = 'idempotency_key';
                $values[] = ':idempotency_key';
                $params[':idempotency_key'] = $retryIdempotencyKey;
            }
            $this->pdo->prepare('INSERT INTO jobs (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')')->execute($params);

            $this->pdo->prepare("DELETE FROM failed_jobs WHERE id = :id")
                ->execute([':id' => $row['id']]);

            $count++;
        }

        return $count;
    }
}
