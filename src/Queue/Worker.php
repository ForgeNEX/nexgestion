<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Queue;

use PDO;
use Throwable;

class Worker
{
    // Backoff en segundos por intento: 1m → 5m → 30m
    private const BACKOFF = [60, 300, 1800];
    // Una reserva abandonada no puede bloquear una entrega para siempre.
    private const RESERVATION_TIMEOUT_SECONDS = 900;

    public function __construct(
        private PDO    $pdo,
        private string $queue = 'default'
    ) {}

    private function log(string $level, string $message, array $context = []): void
    {
        try {
            if (function_exists('app_log')) {
                app_log()->log($level, $message, $context);
                return;
            }
        } catch (Throwable) {
            // fallback
        }

        $encoded = $context !== [] ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
        error_log('[queue_worker][' . strtoupper($level) . '] ' . $message . ($encoded ? ' ' . $encoded : ''));
    }

    /**
     * Procesa hasta $maxJobs jobs pendientes. Devuelve el número procesados.
     */
    public function runOnce(int $maxJobs = 10): int
    {
        $this->releaseStaleReservations();

        $now  = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            SELECT * FROM jobs
            WHERE queue        = :queue
              AND available_at <= :now
              AND reserved_at  IS NULL
              AND failed_at    IS NULL
            ORDER BY available_at ASC
            LIMIT :limit
        ");
        $stmt->bindValue(':queue', $this->queue);
        $stmt->bindValue(':now',   $now);
        $stmt->bindValue(':limit', $maxJobs, PDO::PARAM_INT);
        $stmt->execute();

        $jobs      = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $processed = 0;

        foreach ($jobs as $job) {
            if ($this->process($job)) {
                $processed++;
            }
        }

        return $processed;
    }

    /**
     * Si el proceso PHP murió tras reservar un job, este vuelve a estar
     * disponible en el siguiente ciclo. El sistema de colas es at-least-once:
     * los handlers de envíos deben ser idempotentes cuando aplique.
     */
    private function releaseStaleReservations(): void
    {
        $staleBefore = date('Y-m-d H:i:s', time() - self::RESERVATION_TIMEOUT_SECONDS);
        $stmt = $this->pdo->prepare("\n            UPDATE jobs\n            SET reserved_at = NULL\n            WHERE queue = :queue\n              AND reserved_at IS NOT NULL\n              AND reserved_at < :stale_before\n              AND failed_at IS NULL\n        ");
        $stmt->execute([
            ':queue' => $this->queue,
            ':stale_before' => $staleBefore,
        ]);

        $released = $stmt->rowCount();
        if ($released > 0) {
            $this->log('warning', 'Jobs con reserva caducada liberados.', [
                'queue' => $this->queue,
                'released_jobs' => $released,
                'stale_before' => $staleBefore,
            ]);
        }
    }

    private function process(array $job): bool
    {
        // Reservar de forma atómica para evitar doble proceso entre workers.
        $reserved = $this->pdo->prepare("
            UPDATE jobs
            SET reserved_at = :now,
                attempts = attempts + 1
            WHERE id = :id
              AND reserved_at IS NULL
              AND failed_at IS NULL
        ");
        $reserved->execute([
            ':now' => date('Y-m-d H:i:s'),
            ':id'  => $job['id'],
        ]);
        if ($reserved->rowCount() < 1) {
            return false;
        }

        try {
            $envelope = json_decode((string) $job['payload'], true, 512, JSON_THROW_ON_ERROR);
            $class    = (string) ($envelope['class'] ?? '');
            $data     = (array)  ($envelope['data']  ?? []);

            if ($class === '' || !class_exists($class)) {
                throw new \RuntimeException("Handler no encontrado: {$class}");
            }

            $handler = new $class();
            if (!($handler instanceof JobHandler)) {
                throw new \RuntimeException("{$class} debe implementar JobHandler");
            }

            $handler->handle($data);

            // Éxito — eliminar job
            $this->pdo->prepare("DELETE FROM jobs WHERE id = :id")
                ->execute([':id' => $job['id']]);
            return true;
        } catch (Throwable $e) {
            $this->handleFailure($job, $e);
            return true;
        }
    }

    private function handleFailure(array $job, Throwable $e): void
    {
        // `attempts` ya fue incrementado antes de llamar a process()
        $attempts    = (int) $job['attempts'] + 1;
        $maxAttempts = (int) $job['max_attempts'];
        $payload = [];
        try {
            $payload = json_decode((string) ($job['payload'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $payload = [];
        }
        $handlerClass = (string) ($payload['class'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $context = [
            'job_id' => (int) ($job['id'] ?? 0),
            'queue' => (string) ($job['queue'] ?? $this->queue),
            'attempt' => $attempts,
            'max_attempts' => $maxAttempts,
            'handler' => $handlerClass,
            'to_email' => (string) ($data['to_email'] ?? ''),
            'subject' => (string) ($data['subject'] ?? ''),
            'error' => $e->getMessage(),
        ];

        if ($attempts >= $maxAttempts) {
            $this->pdo->prepare("
                INSERT INTO failed_jobs (queue, payload, exception)
                VALUES (:queue, :payload, :exception)
            ")->execute([
                ':queue'     => $job['queue'],
                ':payload'   => $job['payload'],
                ':exception' => $e->getMessage() . "\n" . $e->getTraceAsString(),
            ]);

            $this->pdo->prepare("DELETE FROM jobs WHERE id = :id")
                ->execute([':id' => $job['id']]);
            $this->log('error', 'Job movido a failed_jobs.', $context);
        } else {
            $delay = self::BACKOFF[$attempts - 1] ?? 1800;
            $this->pdo->prepare("
                UPDATE jobs
                SET reserved_at  = NULL,
                    available_at = :available_at
                WHERE id = :id
            ")->execute([
                ':available_at' => date('Y-m-d H:i:s', time() + $delay),
                ':id'           => $job['id'],
            ]);
            $context['retry_delay_seconds'] = $delay;
            $this->log('warning', 'Job reprogramado tras fallo.', $context);
        }
    }
}
