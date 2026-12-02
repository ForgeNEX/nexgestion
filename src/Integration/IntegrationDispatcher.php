<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Integration;

use App\Queue\JobDispatcher;
use PDO;

class IntegrationDispatcher
{
    public function __construct(private PDO $pdo) {}

    public function dispatchExternalCall(
        string $provider,
        string $operation,
        string $url,
        array $options = [],
        string $queue = 'default',
        int $delaySeconds = 0
    ): int {
        $payload = array_merge($options, [
            'provider' => $provider,
            'operation' => $operation,
            'url' => $url,
        ]);

        $dispatcher = new JobDispatcher($this->pdo);
        return $dispatcher->dispatch(ExternalApiJob::class, $payload, $delaySeconds, $queue, 3);
    }

    /**
     * @param array<int, array<string,mixed>> $requests
     */
    public function dispatchExternalBatch(
        string $provider,
        string $operation,
        array $requests,
        int $concurrency = 5,
        string $queue = 'default',
        int $delaySeconds = 0
    ): int {
        $payload = [
            'provider' => $provider,
            'operation' => $operation,
            'requests' => $requests,
            'concurrency' => max(1, min(20, $concurrency)),
        ];

        $dispatcher = new JobDispatcher($this->pdo);
        return $dispatcher->dispatch(ExternalApiBatchJob::class, $payload, $delaySeconds, $queue, 3);
    }

    public function setProviderRateLimit(string $provider, int $maxRequestsPerMinute, bool $isActive = true): void
    {
        $limiter = new IntegrationRateLimiter(app_cache(), $this->pdo);
        $limiter->upsertLimit($provider, $maxRequestsPerMinute, $isActive);
    }
}
