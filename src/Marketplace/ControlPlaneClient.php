<?php

declare(strict_types=1);

namespace App\Marketplace;

final class ControlPlaneClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $crmId,
        private readonly string $secret,
        private readonly int $timeout = 15,
    ) {
    }

    /** @return array<string, mixed> */
    public function acquireModule(string $tenantSlug, string $moduleSlug, string $buyerEmail, string $buyerName): array
    {
        if ($this->baseUrl === '' || $this->crmId === '' || $this->secret === '') {
            return ['ok' => false, 'error' => 'La compra de módulos no está configurada en este tenant.'];
        }

        $payload = [
            'tenant_slug' => strtolower(trim($tenantSlug)),
            'module_slug' => strtolower(trim($moduleSlug)),
            'buyer_email' => strtolower(trim($buyerEmail)),
            'buyer_name' => trim($buyerName),
        ];
        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = '/api/v1/tenant/modules/acquire';
        $timestamp = (string) time();
        $canonical = "POST\n{$path}\n{$timestamp}\n{$body}";
        $signature = hash_hmac('sha256', $canonical, $this->secret);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'timeout' => max(2, $this->timeout),
                'ignore_errors' => true,
                'header' => implode("\r\n", [
                    'Accept: application/json',
                    'Content-Type: application/json',
                    'X-CRM-ID: ' . $this->crmId,
                    'X-CRM-TS: ' . $timestamp,
                    'X-CRM-SIGN: ' . $signature,
                ]) . "\r\n",
                'content' => $body,
            ],
        ]);
        $raw = @file_get_contents(rtrim($this->baseUrl, '/') . $path, false, $context);
        return $this->decodeResponse($raw, $http_response_header ?? [], 'El Panel no respondió a la adquisición del módulo.');
    }

    /** @return array<string, mixed> */
    public function fetchTenantBillingSummary(string $tenantSlug): array
    {
        if ($this->baseUrl === '' || $this->crmId === '' || $this->secret === '') {
            return ['ok' => false, 'error' => 'La facturación central no está configurada en este tenant.'];
        }

        $payload = [
            'tenant_slug' => strtolower(trim($tenantSlug)),
        ];
        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = '/api/v1/tenant/billing/summary';
        $timestamp = (string) time();
        $canonical = "POST\n{$path}\n{$timestamp}\n{$body}";
        $signature = hash_hmac('sha256', $canonical, $this->secret);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'timeout' => max(2, $this->timeout),
                'ignore_errors' => true,
                'header' => implode("\r\n", [
                    'Accept: application/json',
                    'Content-Type: application/json',
                    'X-CRM-ID: ' . $this->crmId,
                    'X-CRM-TS: ' . $timestamp,
                    'X-CRM-SIGN: ' . $signature,
                ]) . "\r\n",
                'content' => $body,
            ],
        ]);
        $raw = @file_get_contents(rtrim($this->baseUrl, '/') . $path, false, $context);
        return $this->decodeResponse($raw, $http_response_header ?? [], 'El Panel no respondió al resumen de facturación.');
    }

    /** @return array<string, mixed> */
    public function fetchTenantBillingAccess(string $tenantSlug): array
    {
        if ($this->baseUrl === '' || $this->crmId === '' || $this->secret === '') {
            return ['ok' => false, 'error' => 'La facturación central no está configurada en este tenant.'];
        }

        $payload = ['tenant_slug' => strtolower(trim($tenantSlug))];
        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = '/api/v1/tenant/billing/access';
        $timestamp = (string) time();
        $canonical = "POST\n{$path}\n{$timestamp}\n{$body}";
        $signature = hash_hmac('sha256', $canonical, $this->secret);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'timeout' => max(2, $this->timeout),
                'ignore_errors' => true,
                'header' => implode("\r\n", [
                    'Accept: application/json',
                    'Content-Type: application/json',
                    'X-CRM-ID: ' . $this->crmId,
                    'X-CRM-TS: ' . $timestamp,
                    'X-CRM-SIGN: ' . $signature,
                ]) . "\r\n",
                'content' => $body,
            ],
        ]);
        $raw = @file_get_contents(rtrim($this->baseUrl, '/') . $path, false, $context);
        return $this->decodeResponse($raw, $http_response_header ?? [], 'El Panel no respondió al estado de acceso del tenant.');
    }

    /** @return array<string, mixed> */
    public function fetchTenantStoreCatalog(string $tenantSlug): array
    {
        if ($this->baseUrl === '' || $this->crmId === '' || $this->secret === '') {
            return ['ok' => false, 'error' => 'La tienda central no está configurada en este tenant.'];
        }

        $payload = [
            'tenant_slug' => strtolower(trim($tenantSlug)),
        ];
        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = '/api/v1/tenant/store/catalog';
        $timestamp = (string) time();
        $canonical = "POST\n{$path}\n{$timestamp}\n{$body}";
        $signature = hash_hmac('sha256', $canonical, $this->secret);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'timeout' => max(2, $this->timeout),
                'ignore_errors' => true,
                'header' => implode("\r\n", [
                    'Accept: application/json',
                    'Content-Type: application/json',
                    'X-CRM-ID: ' . $this->crmId,
                    'X-CRM-TS: ' . $timestamp,
                    'X-CRM-SIGN: ' . $signature,
                ]) . "\r\n",
                'content' => $body,
            ],
        ]);
        $raw = @file_get_contents(rtrim($this->baseUrl, '/') . $path, false, $context);
        return $this->decodeResponse($raw, $http_response_header ?? [], 'El Panel no respondió al catálogo comercial del tenant.');
    }

    /** @return array<string,mixed> */
    public function startGoogleLogin(string $tenantSlug, string $audience, string $returnUrl): array
    {
        return $this->post('/api/v1/tenant/google-login/start', [
            'tenant_slug' => strtolower(trim($tenantSlug)),
            'audience' => trim($audience),
            'return_url' => trim($returnUrl),
        ], 'El Panel no pudo iniciar el acceso con Google.');
    }

    /** @return array<string,mixed> */
    public function redeemGoogleLogin(string $tenantSlug, string $audience, string $grant): array
    {
        return $this->post('/api/v1/tenant/google-login/redeem', [
            'tenant_slug' => strtolower(trim($tenantSlug)),
            'audience' => trim($audience),
            'grant' => trim($grant),
        ], 'El Panel no pudo validar el acceso con Google.');
    }

    /** @param array<string,mixed> $payload @return array<string,mixed> */
    private function post(string $path, array $payload, string $emptyMessage): array
    {
        if ($this->baseUrl === '' || $this->crmId === '' || $this->secret === '') {
            return ['ok' => false, 'error' => 'La conexión segura con el Panel no está configurada en este tenant.'];
        }
        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', "POST\n{$path}\n{$timestamp}\n{$body}", $this->secret);
        $context = stream_context_create(['http' => ['method' => 'POST', 'timeout' => max(2, $this->timeout), 'ignore_errors' => true, 'header' => implode("\r\n", ['Accept: application/json', 'Content-Type: application/json', 'X-CRM-ID: ' . $this->crmId, 'X-CRM-TS: ' . $timestamp, 'X-CRM-SIGN: ' . $signature]) . "\r\n", 'content' => $body]]);
        $raw = @file_get_contents(rtrim($this->baseUrl, '/') . $path, false, $context);
        return $this->decodeResponse($raw, $http_response_header ?? [], $emptyMessage);
    }

    /** @param list<string> $responseHeaders */
    private function decodeResponse(mixed $raw, array $responseHeaders, string $emptyMessage): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            $status = $this->extractStatus($responseHeaders);
            return ['ok' => false, 'error' => $status !== '' ? ($emptyMessage . ' [' . $status . ']') : $emptyMessage];
        }

        $normalized = preg_replace('/^\xEF\xBB\xBF/u', '', $raw);
        $decoded = is_string($normalized)
            ? json_decode($normalized, true, 512, JSON_INVALID_UTF8_SUBSTITUTE)
            : null;
        if (is_array($decoded)) {
            return $decoded;
        }

        $status = $this->extractStatus($responseHeaders);
        $message = 'El Panel devolvió una respuesta inválida.';
        if ($status !== '') {
            $message .= ' [' . $status . ']';
        }
        return ['ok' => false, 'error' => $message];
    }

    /** @param list<string> $responseHeaders */
    private function extractStatus(array $responseHeaders): string
    {
        foreach ($responseHeaders as $header) {
            $header = trim($header);
            if (stripos($header, 'HTTP/') === 0) {
                return $header;
            }
        }
        return '';
    }
}
