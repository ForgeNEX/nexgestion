<?php
declare(strict_types=1);

namespace App\Modulos;

/**
 * Transporte HTTP estrecho para proveedores module_api aislados del proceso CRM.
 *
 * La URL y el secreto no forman parte del manifiesto distribuible: los define el
 * operador en el entorno del tenant y se resuelven desde el slug del módulo.
 */
final class RemoteModuleProvider
{
    private const MAX_RESPONSE_BYTES = 1048576;

    /** @param array<string, string>|null $environment */
    public function __construct(private ?array $environment = null)
    {
    }

    /**
     * @param array<string, mixed> $contract
     * @param array<string, mixed> $operation
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function invoke(array $contract, array $operation, array $context): array
    {
        $slug = (string) ($contract['slug'] ?? '');
        $provider = is_array($contract['provider'] ?? null) ? $contract['provider'] : [];
        $configuration = $this->configurationFor($slug, (int) ($provider['timeout_seconds'] ?? 10));
        if (!$configuration['valid']) {
            return ['ok' => false, 'status' => 503, 'message' => 'Proveedor remoto modular no configurado', 'data' => ['error_code' => 'module_api_remote_unavailable']];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 503, 'message' => 'Transporte remoto modular no disponible', 'data' => ['error_code' => 'module_api_remote_unavailable']];
        }

        $body = json_encode([
            'contract_version' => 1,
            'module_slug' => $slug,
            'operation' => (string) ($operation['id'] ?? ''),
            'method' => (string) ($operation['method'] ?? ''),
            'payload' => $context['payload'] ?? [],
            'principal' => $context['principal'] ?? [],
            'correlation_id' => (string) ($context['correlation_id'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($body)) {
            return ['ok' => false, 'status' => 502, 'message' => 'No se pudo serializar la llamada al proveedor remoto', 'data' => []];
        }
        $timestamp = (string) time();
        $signature = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $configuration['secret']);
        $response = '';
        $responseTooLarge = false;
        $ch = curl_init($configuration['url']);
        if ($ch === false) {
            return ['ok' => false, 'status' => 502, 'message' => 'No se pudo iniciar el proveedor remoto', 'data' => []];
        }
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => $configuration['timeout_seconds'],
            CURLOPT_CONNECTTIMEOUT => min(5, $configuration['timeout_seconds']),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Module-Api-Version: 1',
                'X-Module-Rpc-Timestamp: ' . $timestamp,
                'X-Module-Rpc-Signature: ' . $signature,
                'X-Correlation-Id: ' . (string) ($context['correlation_id'] ?? ''),
            ],
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$response, &$responseTooLarge): int {
                if (strlen($response) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                    $responseTooLarge = true;
                    return 0;
                }
                $response .= $chunk;
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $options);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = (string) curl_error($ch);
        curl_close($ch);
        if ($responseTooLarge || $error !== '' || $status < 200 || $status > 299) {
            error_log('[module_api] remote_provider_failed module=' . $slug . ' operation=' . (string) ($operation['id'] ?? '') . ' status=' . $status);
            return ['ok' => false, 'status' => 502, 'message' => 'El proveedor remoto modular no pudo completar la operacion', 'data' => []];
        }
        $decoded = json_decode($response, true);
        if (!is_array($decoded) || !array_key_exists('ok', $decoded) || !is_bool($decoded['ok'])) {
            return ['ok' => false, 'status' => 502, 'message' => 'El proveedor remoto modular devolvio una respuesta invalida', 'data' => []];
        }
        return $decoded;
    }

    /** @return array{valid:bool,url:string,secret:string,timeout_seconds:int} */
    public function configurationFor(string $slug, int $timeoutSeconds): array
    {
        $prefix = 'MODULE_' . strtoupper(str_replace('-', '_', $slug)) . '_RPC_';
        $url = trim($this->environmentValue($prefix . 'URL'));
        $secret = trim($this->environmentValue($prefix . 'SECRET'));
        $allowedHosts = array_values(array_filter(array_map(static fn(string $host): string => strtolower(trim($host)), explode(',', $this->environmentValue('MODULE_RPC_ALLOWED_HOSTS')))));
        $parts = $url !== '' ? parse_url($url) : false;
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $validUrl = is_array($parts)
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && $host !== ''
            && empty($parts['user'])
            && empty($parts['pass'])
            && (!isset($parts['port']) || (int) $parts['port'] === 443)
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && in_array($host, $allowedHosts, true);
        return [
            'valid' => $validUrl && $secret !== '',
            'url' => $url,
            'secret' => $secret,
            'timeout_seconds' => max(1, min(30, $timeoutSeconds)),
        ];
    }

    private function environmentValue(string $key): string
    {
        if ($this->environment !== null) {
            return trim((string) ($this->environment[$key] ?? ''));
        }
        if (function_exists('app_env')) {
            return trim((string) app_env($key, ''));
        }
        $value = getenv($key);
        return $value === false ? '' : trim($value);
    }
}
