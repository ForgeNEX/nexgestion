<?php
declare(strict_types=1);

namespace App\Marketplace;

final class StoreClient
{
    private string $baseUrl;
    private int $timeout;
    private string $crmId;
    private string $secret;

    public function __construct(string $baseUrl, int $timeout = 10, string $crmId = '', string $secret = '')
    {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->timeout = max(2, $timeout);
        $this->crmId = trim($crmId);
        $this->secret = $secret;
    }

    public function enabled(): bool
    {
        return $this->baseUrl !== '';
    }

    public function fetchCatalog(string $crmVersion, string $phpVersion, string $type = ''): array
    {
        if (!$this->enabled()) {
            return ['ok' => false, 'error' => 'Store deshabilitado.'];
        }
        $params = [
            'crm_version' => $crmVersion,
            'php' => $phpVersion,
        ];
        $type = strtolower(trim($type));
        if (in_array($type, ['plugin', 'theme', 'all'], true)) {
            $params['type'] = $type;
        }
        $query = http_build_query($params);
        return $this->requestJson('GET', '/api/v1/catalog?' . $query);
    }

    public function issueInstallToken(string $slug, string $version = '', string $buyerEmail = ''): array
    {
        if (!$this->enabled()) {
            return ['ok' => false, 'error' => 'Store deshabilitado.'];
        }
        return $this->requestJson('POST', '/api/v1/install-token', [
            'slug' => $slug,
            'version' => $version,
            'buyer_email' => trim(strtolower($buyerEmail)),
        ]);
    }

    public function issueSsoToken(string $email, string $type = 'plugin'): array
    {
        if (!$this->enabled()) {
            return ['ok' => false, 'error' => 'Store deshabilitado.'];
        }
        $type = strtolower(trim($type));
        if (!in_array($type, ['plugin', 'theme', 'all'], true)) {
            $type = 'plugin';
        }
        return $this->requestJson('POST', '/api/v1/crm/sso-token', [
            'email' => trim(strtolower($email)),
            'type' => $type,
        ]);
    }

    public function downloadPackage(string $url, string $destPath): array
    {
        $url = trim($url);
        if ($url === '') {
            return ['ok' => false, 'error' => 'URL de descarga vacía.'];
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $this->timeout,
                'ignore_errors' => true,
                'header' => implode("\r\n", $this->buildHeaders('GET', $url, '')) . "\r\n",
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if (!is_string($body) || $body === '') {
            return ['ok' => false, 'error' => 'No se pudo descargar el paquete del store.'];
        }
        if (@file_put_contents($destPath, $body) === false) {
            return ['ok' => false, 'error' => 'No se pudo guardar el ZIP temporal.'];
        }
        return ['ok' => true, 'size' => strlen($body)];
    }

    private function requestJson(string $method, string $pathOrUrl, array $payload = []): array
    {
        $url = str_starts_with($pathOrUrl, 'http://') || str_starts_with($pathOrUrl, 'https://')
            ? $pathOrUrl
            : ($this->baseUrl . $pathOrUrl);
        $bodyRaw = $payload === [] ? '' : (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = $this->buildHeaders($method, $url, $bodyRaw);
        if ($bodyRaw !== '') {
            $headers[] = 'Content-Type: application/json';
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'timeout' => $this->timeout,
                'ignore_errors' => true,
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => $bodyRaw,
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        if (!is_string($raw) || trim($raw) === '') {
            return ['ok' => false, 'error' => 'Store sin respuesta.'];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'Store devolvió JSON inválido.'];
        }
        return $decoded;
    }

    private function buildHeaders(string $method, string $url, string $bodyRaw): array
    {
        $headers = ['Accept: application/json'];
        if ($this->crmId === '' || $this->secret === '') {
            return $headers;
        }
        $ts = (string) time();
        $method = strtoupper($method);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);
        $canonical = $method . "\n" . $path . ($query !== '' ? ('?' . $query) : '') . "\n" . $ts . "\n" . $bodyRaw;
        $sig = hash_hmac('sha256', $canonical, $this->secret);
        $headers[] = 'X-CRM-ID: ' . $this->crmId;
        $headers[] = 'X-CRM-TS: ' . $ts;
        $headers[] = 'X-CRM-SIGN: ' . $sig;
        return $headers;
    }
}
