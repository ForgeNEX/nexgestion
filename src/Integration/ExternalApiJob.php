<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Integration;

use App\Queue\JobHandler;
use RuntimeException;

class ExternalApiJob implements JobHandler
{
    public function handle(array $payload): void
    {
        global $pdo;
        if (!isset($pdo)) {
            throw new RuntimeException('PDO no disponible para ExternalApiJob.');
        }

        $provider = trim((string) ($payload['provider'] ?? 'external'));
        $operation = trim((string) ($payload['operation'] ?? 'request'));
        $url = trim((string) ($payload['url'] ?? ''));
        if ($url === '') {
            throw new RuntimeException('URL requerida.');
        }

        $limiter = new IntegrationRateLimiter(app_cache(), $pdo);
        $limit = isset($payload['max_requests_per_min']) ? (int) $payload['max_requests_per_min'] : null;
        if (!$limiter->acquire($provider, 1, $limit)) {
            throw new RuntimeException("Rate limit excedido para proveedor '{$provider}'.");
        }

        $request = [
            'method' => (string) ($payload['method'] ?? 'GET'),
            'url' => $url,
            'query' => is_array($payload['query'] ?? null) ? $payload['query'] : [],
            'headers' => is_array($payload['headers'] ?? null) ? $payload['headers'] : [],
            'json' => $payload['json'] ?? null,
            'body' => isset($payload['body']) && is_string($payload['body']) ? $payload['body'] : null,
            'timeout_sec' => (int) ($payload['timeout_sec'] ?? 30),
            'connect_timeout_sec' => (int) ($payload['connect_timeout_sec'] ?? 10),
            'retries' => (int) ($payload['retries'] ?? 1),
            'verify_ssl' => !isset($payload['verify_ssl']) || (bool) $payload['verify_ssl'],
        ];

        if (!array_key_exists('json', $payload)) {
            unset($request['json']);
        }

        $vault = new SecretVault($pdo);
        if (is_array($payload['secret_refs'] ?? null)) {
            foreach ($payload['secret_refs'] as $headerName => $secretRef) {
                $secretKey = trim((string) $secretRef);
                if ($secretKey === '') {
                    continue;
                }
                $secretValue = $vault->get($provider, $secretKey);
                if ($secretValue === null) {
                    throw new RuntimeException("Secreto no encontrado: {$provider}.{$secretKey}");
                }
                $request['headers'][(string) $headerName] = $secretValue;
            }
        }

        $client = new ExternalApiClient();
        $result = $client->request($request);

        $requestId = trim((string) ($payload['request_id'] ?? ''));
        if ($requestId === '') {
            $requestId = 'ext_' . bin2hex(random_bytes(8));
        }

        $logger = new IntegrationLogger($pdo);
        $logger->log([
            'provider' => $provider,
            'operation' => $operation,
            'endpoint' => $url,
            'method' => (string) ($request['method'] ?? 'GET'),
            'status_code' => (int) ($result['status'] ?? 0),
            'is_success' => (bool) ($result['ok'] ?? false),
            'attempt' => (int) ($result['attempts'] ?? 1),
            'duration_ms' => (int) ($result['duration_ms'] ?? 0),
            'error_message' => (string) ($result['error'] ?? ''),
            'response_excerpt' => mb_substr((string) ($result['body'] ?? ''), 0, 1200),
            'request_id' => $requestId,
        ]);

        if (!(bool) ($result['ok'] ?? false)) {
            throw new RuntimeException('External API call failed: ' . ((string) ($result['error'] ?? 'HTTP ' . (int) ($result['status'] ?? 0))));
        }
    }
}
