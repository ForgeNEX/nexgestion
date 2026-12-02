<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Integration;

use App\Queue\JobHandler;
use RuntimeException;

class ExternalApiBatchJob implements JobHandler
{
    public function handle(array $payload): void
    {
        global $pdo;
        if (!isset($pdo)) {
            throw new RuntimeException('PDO no disponible para ExternalApiBatchJob.');
        }

        $provider = trim((string) ($payload['provider'] ?? 'external'));
        $operation = trim((string) ($payload['operation'] ?? 'batch'));
        $requests = is_array($payload['requests'] ?? null) ? $payload['requests'] : [];
        if ($requests === []) {
            throw new RuntimeException('Batch sin requests.');
        }
        $concurrency = max(1, min(20, (int) ($payload['concurrency'] ?? 5)));

        $limiter = new IntegrationRateLimiter(app_cache(), $pdo);
        $limit = isset($payload['max_requests_per_min']) ? (int) $payload['max_requests_per_min'] : null;
        if (!$limiter->acquire($provider, count($requests), $limit)) {
            throw new RuntimeException("Rate limit excedido para proveedor '{$provider}' en batch.");
        }

        $vault = new SecretVault($pdo);
        $prepared = [];
        foreach ($requests as $request) {
            if (!is_array($request)) {
                continue;
            }
            $resolved = $request;
            $resolved['headers'] = is_array($resolved['headers'] ?? null) ? $resolved['headers'] : [];
            if (is_array($resolved['secret_refs'] ?? null)) {
                foreach ($resolved['secret_refs'] as $headerName => $secretRef) {
                    $secretKey = trim((string) $secretRef);
                    if ($secretKey === '') {
                        continue;
                    }
                    $secretValue = $vault->get($provider, $secretKey);
                    if ($secretValue === null) {
                        throw new RuntimeException("Secreto no encontrado: {$provider}.{$secretKey}");
                    }
                    $resolved['headers'][(string) $headerName] = $secretValue;
                }
            }
            $prepared[] = $resolved;
        }

        if ($prepared === []) {
            throw new RuntimeException('No hay requests validas en batch.');
        }

        $client = new ExternalApiClient();
        $results = $client->requestMany($prepared, $concurrency);
        $logger = new IntegrationLogger($pdo);
        $failed = 0;

        foreach ($results as $i => $result) {
            $request = $prepared[$i] ?? [];
            $url = trim((string) ($request['url'] ?? ''));
            $method = strtoupper(trim((string) ($request['method'] ?? 'GET')));
            $requestId = trim((string) ($request['request_id'] ?? ''));
            if ($requestId === '') {
                $requestId = 'extb_' . bin2hex(random_bytes(8));
            }

            $ok = (bool) ($result['ok'] ?? false);
            if (!$ok) {
                $failed++;
            }

            $logger->log([
                'provider' => $provider,
                'operation' => $operation,
                'endpoint' => $url,
                'method' => $method,
                'status_code' => (int) ($result['status'] ?? 0),
                'is_success' => $ok,
                'attempt' => (int) ($result['attempts'] ?? 1),
                'duration_ms' => (int) ($result['duration_ms'] ?? 0),
                'error_message' => (string) ($result['error'] ?? ''),
                'response_excerpt' => mb_substr((string) ($result['body'] ?? ''), 0, 1200),
                'request_id' => $requestId,
            ]);
        }

        if ($failed > 0) {
            throw new RuntimeException("Batch con fallos: {$failed} request(s) fallidas.");
        }
    }
}
