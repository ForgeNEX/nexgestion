<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Api;

use PDO;
use Throwable;

class Idempotency
{
    private const LEGACY_TTL_SECONDS = 86400;
    private static ?array $pending = null;

    public static function begin(PDO $pdo, array $apiKey, string $method, string $path): void
    {
        self::$pending = null;
        $header = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
        if ($header === '') {
            return;
        }
        if (mb_strlen($header, 'UTF-8') > 190) {
            Response::validation('Idempotency-Key demasiado larga', [[
                'field' => 'Idempotency-Key',
                'message' => 'No puede superar 190 caracteres.',
            ]]);
        }

        $method = strtoupper(trim($method));
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }
        $apiKeyId = (int) ($apiKey['id'] ?? 0);
        $storageKey = self::storageKey($apiKeyId, $header);

        $rawBody = RequestContext::rawBody();
        $fingerprint = hash('sha256', $method . '|' . $path . '|' . $rawBody);

        try {
            self::beginDurable($pdo, $apiKeyId, $method, $path, $storageKey, $fingerprint, $rawBody);
            return;
        } catch (Throwable) {
            // La API sigue siendo funcional durante un despliegue donde la migracion
            // aun no se haya aplicado. La cache no es el mecanismo principal.
            self::beginLegacy($apiKeyId, $method, $path, $storageKey, $fingerprint);
        }
    }

    public static function finalize(int $status, mixed $body): void
    {
        if (self::$pending === null) {
            return;
        }

        $pending = self::$pending;
        self::$pending = null;

        if (($pending['mode'] ?? '') === 'durable') {
            self::finalizeDurable($pending, $status, $body);
            return;
        }

        if (($pending['mode'] ?? '') === 'legacy' && $status < 500 && function_exists('app_cache')) {
            app_cache()->set((string) $pending['cache_key'], [
                'fingerprint' => (string) $pending['fingerprint'],
                'status' => $status,
                'body' => $body,
            ], self::LEGACY_TTL_SECONDS);
        }
    }

    public static function isEnabledForCurrentRequest(): bool
    {
        return self::$pending !== null || trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '')) !== '';
    }

    public static function clientOperationId(): ?string
    {
        $value = self::$pending['client_operation_id'] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function ttlSeconds(): int
    {
        return self::LEGACY_TTL_SECONDS;
    }

    private static function beginDurable(
        PDO $pdo,
        int $apiKeyId,
        string $method,
        string $path,
        string $key,
        string $fingerprint,
        string $rawBody
    ): void {
        $select = $pdo->prepare('
            SELECT id, request_fingerprint, response_status, response_body
            FROM api_idempotency_records
            WHERE api_key_id = :api_key_id
              AND request_method = :request_method
              AND request_path = :request_path
              AND idempotency_key = :idempotency_key
            LIMIT 1
        ');
        $params = [
            ':api_key_id' => $apiKeyId,
            ':request_method' => $method,
            ':request_path' => $path,
            ':idempotency_key' => $key,
        ];
        $select->execute($params);
        $entry = $select->fetch(PDO::FETCH_ASSOC) ?: null;

        if (is_array($entry)) {
            self::handleExisting($entry, $fingerprint);
        }

        $clientOperationId = self::clientOperationIdFromBody($rawBody);
        $insert = $pdo->prepare('
            INSERT INTO api_idempotency_records (
                api_key_id, request_method, request_path, idempotency_key,
                request_fingerprint, client_operation_id, created_at
            ) VALUES (
                :api_key_id, :request_method, :request_path, :idempotency_key,
                :request_fingerprint, :client_operation_id, CURRENT_TIMESTAMP
            )
        ');
        try {
            $insert->execute($params + [
                ':request_fingerprint' => $fingerprint,
                ':client_operation_id' => $clientOperationId,
            ]);
        } catch (Throwable) {
            $select->execute($params);
            $entry = $select->fetch(PDO::FETCH_ASSOC) ?: null;
            if (is_array($entry)) {
                self::handleExisting($entry, $fingerprint);
            }
            throw new \RuntimeException('No fue posible registrar la operacion idempotente.');
        }

        self::$pending = [
            'mode' => 'durable',
            'pdo' => $pdo,
            'id' => (int) $pdo->lastInsertId(),
            'client_operation_id' => $clientOperationId,
        ];
    }

    /** @param array<string, mixed> $entry */
    private static function handleExisting(array $entry, string $fingerprint): void
    {
        if (!hash_equals((string) ($entry['request_fingerprint'] ?? ''), $fingerprint)) {
            Response::error('Idempotency-Key reutilizada con payload distinto', 409, [[
                'field' => 'Idempotency-Key',
                'message' => 'La misma clave no puede usarse con un cuerpo distinto.',
            ]]);
        }

        $status = (int) ($entry['response_status'] ?? 0);
        if ($status <= 0) {
            Response::error('La operacion con esta Idempotency-Key sigue en curso.', 409, [[
                'field' => 'Idempotency-Key',
                'message' => 'Espera a que finalice o vuelve a intentarlo.',
            ]]);
        }

        $body = json_decode((string) ($entry['response_body'] ?? ''), true);
        if (!is_array($body)) {
            $body = ['ok' => $status < 400, 'message' => 'Respuesta idempotente recuperada', 'data' => null];
        }
        if (!isset($body['request_id'])) {
            $body['request_id'] = Response::requestId();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Request-Id: ' . Response::requestId());
        header('X-Correlation-Id: ' . RequestContext::correlationId());
        header('X-Idempotency-Replayed: 1');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** @param array<string, mixed> $pending */
    private static function finalizeDurable(array $pending, int $status, mixed $body): void
    {
        $pdo = $pending['pdo'] ?? null;
        $id = (int) ($pending['id'] ?? 0);
        if (!$pdo instanceof PDO || $id <= 0) {
            return;
        }

        try {
            if ($status >= 500) {
                $delete = $pdo->prepare('DELETE FROM api_idempotency_records WHERE id = :id');
                $delete->execute([':id' => $id]);
                return;
            }
            $update = $pdo->prepare('
                UPDATE api_idempotency_records
                SET response_status = :response_status,
                    response_body = :response_body,
                    finalized_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $update->execute([
                ':response_status' => $status,
                ':response_body' => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':id' => $id,
            ]);
        } catch (Throwable) {
            // La respuesta original no debe fallar si la telemetria de idempotencia falla.
        }
    }

    private static function beginLegacy(int $apiKeyId, string $method, string $path, string $key, string $fingerprint): void
    {
        if (!function_exists('app_cache')) {
            return;
        }
        $cacheKey = 'api:idempotency:' . $apiKeyId . ':' . sha1($method . '|' . $path . '|' . $key);
        $entry = app_cache()->get($cacheKey, null);
        if (is_array($entry)) {
            if ((string) ($entry['fingerprint'] ?? '') !== $fingerprint) {
                Response::error('Idempotency-Key reutilizada con payload distinto', 409);
            }
            $status = (int) ($entry['status'] ?? 200);
            $body = $entry['body'] ?? ['ok' => true, 'message' => 'Replay', 'data' => null];
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Request-Id: ' . Response::requestId());
            header('X-Correlation-Id: ' . RequestContext::correlationId());
            header('X-Idempotency-Replayed: 1');
            echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        self::$pending = [
            'mode' => 'legacy',
            'cache_key' => $cacheKey,
            'fingerprint' => $fingerprint,
            'client_operation_id' => self::clientOperationIdFromBody(RequestContext::rawBody()),
        ];
    }

    private static function storageKey(int $apiKeyId, string $header): string
    {
        if ($apiKeyId > 0) {
            return $header;
        }

        $token = '';
        foreach (['HTTP_X_STAFF_TOKEN', 'HTTP_X_PORTAL_TOKEN', 'HTTP_AUTHORIZATION'] as $headerName) {
            $candidate = trim((string) ($_SERVER[$headerName] ?? ''));
            if ($candidate !== '') {
                $token = $candidate;
                break;
            }
        }
        return hash('sha256', $token . '|' . $header);
    }

    private static function clientOperationIdFromBody(string $rawBody): ?string
    {
        $body = json_decode($rawBody, true);
        $operationId = is_array($body) ? trim((string) ($body['client_operation_id'] ?? '')) : '';
        return $operationId === '' ? null : mb_substr($operationId, 0, 100, 'UTF-8');
    }
}
