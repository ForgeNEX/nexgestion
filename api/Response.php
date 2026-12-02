<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Api;

class Response
{
    private static ?string $requestId = null;

    public static function requestId(): string
    {
        if (self::$requestId === null) {
            try {
                self::$requestId = bin2hex(random_bytes(8));
            } catch (\Throwable) {
                self::$requestId = substr(sha1((string) microtime(true)), 0, 16);
            }
        }
        return self::$requestId;
    }

    public static function json(mixed $data, int $status = 200): never
    {
        if (is_array($data) && !isset($data['request_id'])) {
            $data['request_id'] = self::requestId();
        }
        $clientOperationId = Idempotency::clientOperationId();
        if (is_array($data) && $clientOperationId !== null && !isset($data['client_operation_id'])) {
            $data['client_operation_id'] = $clientOperationId;
        }
        Idempotency::finalize($status, $data);
        RequestContext::onResponse($status, $data);
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Request-Id: ' . self::requestId());
        header('X-Correlation-Id: ' . RequestContext::correlationId());
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function pdf(string $contents, string $filename): never
    {
        http_response_code(200);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
        header('Content-Length: ' . strlen($contents));
        header('X-Request-Id: ' . self::requestId());
        echo $contents;
        exit;
    }

    public static function ok(mixed $data = null, string $message = 'OK'): never
    {
        self::json(['ok' => true, 'message' => $message, 'data' => $data]);
    }

    public static function collection(array $items, ?int $total = null): never
    {
        $payload = ['ok' => true, 'data' => $items, 'count' => count($items)];
        if ($total !== null) {
            $payload['total'] = $total;
        }
        self::json($payload);
    }

    public static function created(mixed $data, string $message = 'Created'): never
    {
        self::json(['ok' => true, 'message' => $message, 'data' => $data], 201);
    }

    public static function error(string $message, int $status = 400, array $errors = [], ?string $errorCode = null): never
    {
        $payload = ['ok' => false, 'message' => $message];
        if ($errorCode !== null && $errorCode !== '') {
            $payload['error_code'] = $errorCode;
        }
        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }
        self::json($payload, $status);
    }

    public static function validation(string $message = 'Error de validación', array $errors = []): never
    {
        self::error($message, 422, $errors);
    }

    public static function notFound(string $resource = 'Recurso'): never
    {
        self::error("{$resource} no encontrado", 404);
    }

    public static function unauthorized(string $message = 'No autorizado'): never
    {
        header('WWW-Authenticate: Bearer realm="CRM API"');
        self::error($message, 401);
    }

    public static function forbidden(string $message = 'Acceso denegado'): never
    {
        self::error($message, 403);
    }

    public static function tooManyRequests(int $retryAfter = 60): never
    {
        header("Retry-After: {$retryAfter}");
        self::error('Demasiadas solicitudes', 429);
    }
}
