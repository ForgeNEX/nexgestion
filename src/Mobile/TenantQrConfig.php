<?php

declare(strict_types=1);

namespace App\Mobile;

use InvalidArgumentException;
use PDO;

/**
 * Contrato de configuración de tenant compartido por las aplicaciones NEXGestion.
 *
 * El contenido se puede transportar por QR, pero nunca contiene credenciales,
 * identificadores de sesión ni permisos de un usuario.
 */
final class TenantQrConfig
{
    public const TYPE = 'nexgestion.tenant-config';
    public const VERSION = 1;

    /**
     * @return array{type:string,version:int,tenant_url:string,tenant_name:string}
     */
    public static function forCurrentTenant(PDO $pdo): array
    {
        $baseUrl = self::currentRequestBaseUrl() ?? \app_public_base_url($pdo);
        if (!is_string($baseUrl) || $baseUrl === '') {
            throw new InvalidArgumentException('No se pudo resolver la URL pública del tenant.');
        }

        return self::fromTenantUrl($baseUrl, defined('APP_NAME') ? (string) APP_NAME : 'NEXGestion CRM');
    }

    private static function currentRequestBaseUrl(): ?string
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '' || preg_match('/^[A-Za-z0-9.-]+(?::\d{1,5})?$/', $host) !== 1) {
            return null;
        }

        $scheme = function_exists('app_is_https') && \app_is_https() ? 'https' : 'http';

        return $scheme . '://' . $host . rtrim(\app_base_path(), '/');
    }

    /**
     * @return array{type:string,version:int,tenant_url:string,tenant_name:string}
     */
    public static function fromTenantUrl(string $tenantUrl, string $tenantName = 'NEXGestion CRM'): array
    {
        $normalizedUrl = rtrim(trim($tenantUrl), '/');
        $parts = parse_url($normalizedUrl);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? trim((string) ($parts['host'] ?? '')) : '';

        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new InvalidArgumentException('La URL del tenant debe ser una dirección HTTP(S) pública válida.');
        }

        $name = trim($tenantName);

        return [
            'type' => self::TYPE,
            'version' => self::VERSION,
            'tenant_url' => $normalizedUrl,
            'tenant_name' => $name !== '' ? $name : 'NEXGestion CRM',
        ];
    }

    /**
     * @param array{type:string,version:int,tenant_url:string,tenant_name:string} $payload
     */
    public static function encode(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
