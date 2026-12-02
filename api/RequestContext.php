<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Api;

use PDO;

require_once __DIR__ . '/../src/Audit/audit.php';

class RequestContext
{
    private static ?PDO $pdo = null;
    private static ?array $apiKey = null;
    private static ?string $method = null;
    private static ?string $path = null;
    private static ?string $ip = null;
    private static ?array $settings = null;
    private static ?string $correlationId = null;
    private static ?string $agentName = null;
    private static ?string $rawBody = null;

    public static function bootstrap(PDO $pdo, ?array $apiKey, string $method, string $path, string $ip, array $settings = []): void
    {
        self::$pdo = $pdo;
        self::$apiKey = $apiKey;
        self::$method = strtoupper(trim($method));
        self::$path = trim($path);
        self::$ip = trim($ip);
        self::$settings = $settings;

        $correlation = trim((string) ($_SERVER['HTTP_X_CORRELATION_ID'] ?? ''));
        if ($correlation === '') {
            $correlation = Response::requestId();
        }
        self::$correlationId = mb_substr($correlation, 0, 120, 'UTF-8');

        $agent = trim((string) ($_SERVER['HTTP_X_AGENT_NAME'] ?? ''));
        if ($agent === '' && is_array($apiKey)) {
            $agent = trim((string) ($apiKey['name'] ?? ''));
        }
        self::$agentName = mb_substr($agent, 0, 120, 'UTF-8');
    }

    public static function correlationId(): string
    {
        return self::$correlationId !== null && self::$correlationId !== '' ? self::$correlationId : Response::requestId();
    }

    public static function agentName(): string
    {
        return self::$agentName !== null ? self::$agentName : '';
    }

    public static function rawBody(): string
    {
        if (self::$rawBody !== null) {
            return self::$rawBody;
        }
        $content = file_get_contents('php://input');
        self::$rawBody = is_string($content) ? $content : '';
        return self::$rawBody;
    }

    public static function onResponse(int $status, mixed $responseBody): void
    {
        if (!(self::$pdo instanceof PDO) || !is_array(self::$apiKey) || (int) (self::$apiKey['id'] ?? 0) <= 0) {
            return;
        }

        $resourceType = self::resourceTypeFromPath((string) self::$path);
        $resourceId = self::resourceIdFromPath((string) self::$path);
        $metadata = [
            'request_id' => Response::requestId(),
            'correlation_id' => self::correlationId(),
            'api_key_id' => (int) (self::$apiKey['id'] ?? 0),
            'api_key_name' => (string) (self::$apiKey['name'] ?? ''),
            'agent_name' => self::agentName(),
            'method' => (string) self::$method,
            'path' => (string) self::$path,
            'status' => $status,
            'ip' => (string) self::$ip,
            'scopes' => is_array(self::$apiKey['scopes'] ?? null) ? array_values($thisScopes = self::$apiKey['scopes']) : [],
            'query' => audit_sanitize_payload($_GET),
            'payload' => self::sanitizePayloadForAudit(),
        ];
        if (is_array($responseBody)) {
            $metadata['response_ok'] = (bool) ($responseBody['ok'] ?? false);
            $metadata['response_message'] = mb_substr((string) ($responseBody['message'] ?? ''), 0, 190, 'UTF-8');
        }

        audit_write(self::$pdo, [
            'actor_type' => 'api',
            'actor_user_id' => isset(self::$apiKey['user_id']) ? (int) self::$apiKey['user_id'] : null,
            'actor_label' => self::agentName() !== '' ? self::agentName() : (string) (self::$apiKey['name'] ?? ''),
            'event_type' => 'api_request',
            'event_name' => mb_substr(strtolower((string) self::$method) . '.' . self::pathForEvent((string) self::$path), 0, 120, 'UTF-8'),
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'metadata' => $metadata,
        ]);
    }

    private static function sanitizePayloadForAudit(): array
    {
        $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '')));
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode(self::rawBody(), true);
            return audit_sanitize_payload(is_array($decoded) ? $decoded : []);
        }
        if ($_POST !== []) {
            return audit_sanitize_payload($_POST);
        }
        parse_str(self::rawBody(), $parsed);
        return audit_sanitize_payload(is_array($parsed) ? $parsed : []);
    }

    private static function resourceTypeFromPath(string $path): string
    {
        $parts = array_values(array_filter(explode('/', trim($path, '/')), static fn ($v) => $v !== ''));
        if ($parts === []) {
            return 'api';
        }
        if (($parts[0] ?? '') === 'calendar' && ($parts[1] ?? '') === 'events') {
            return 'calendar_events';
        }
        return mb_substr((string) ($parts[0] ?? 'api'), 0, 120, 'UTF-8');
    }

    private static function resourceIdFromPath(string $path): string
    {
        $parts = array_values(array_filter(explode('/', trim($path, '/')), static fn ($v) => $v !== ''));
        foreach ($parts as $part) {
            if (preg_match('/^\d+$/', (string) $part) === 1) {
                return (string) $part;
            }
        }
        return '';
    }

    private static function pathForEvent(string $path): string
    {
        $normalized = trim($path);
        if ($normalized === '') {
            return 'root';
        }
        return str_replace('/', '.', trim($normalized, '/'));
    }
}
