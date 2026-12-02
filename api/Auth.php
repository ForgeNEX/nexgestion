<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Api;

use App\Agent\AgentScopeResolver;
use PDO;

class Auth
{
    private static ?array $resolved = null;

    /**
     * Extrae y valida la API key. Termina con 401 si no es válida.
     *
     * @return array{id:int,name:string,scopes:string[],user_id:int,rate_limit_per_min:int|null}
     */
    public static function resolve(PDO $pdo): array
    {
        if (self::$resolved !== null) {
            return self::$resolved;
        }

        $raw = self::extractToken();
        if ($raw === null) {
            Response::unauthorized('Se requiere API key (Bearer token o X-API-Key)');
        }

        // formato: crm_XXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX (36 chars mínimo)
        if (!str_starts_with($raw, 'crm_') || strlen($raw) < 12) {
            Response::unauthorized('Formato de API key inválido');
        }

        $body   = substr($raw, 4);        // sin "crm_"
        $prefix = substr($body, 0, 8);    // primeros 8 chars para lookup indexado
        $hash   = hash('sha256', $raw);   // hash completo para comparación segura

        $stmt = $pdo->prepare("
            SELECT id, name, key_prefix, scopes, user_id, is_active, expires_at, rate_limit_per_min
            FROM api_keys
            WHERE key_prefix = :prefix AND key_hash = :hash
            LIMIT 1
        ");
        $stmt->execute([':prefix' => $prefix, ':hash' => $hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            Response::unauthorized('API key no encontrada');
        }
        if (!(bool)$row['is_active']) {
            Response::unauthorized('API key desactivada');
        }
        if ($row['expires_at'] !== null && strtotime((string)$row['expires_at']) < time()) {
            Response::unauthorized('API key expirada');
        }

        // Actualizar last_used_at de forma no bloqueante
        try {
            $nowExpr = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? 'CURRENT_TIMESTAMP'
                : 'NOW()';
            $usageStmt = $pdo->prepare("
                UPDATE api_keys
                SET last_used_at = {$nowExpr},
                    requests_count = COALESCE(requests_count, 0) + 1,
                    last_ip = :last_ip
                WHERE id = :id
            ");
            $usageStmt->execute([
                ':id' => $row['id'],
                ':last_ip' => self::resolveClientIp(),
            ]);
        } catch (\Throwable) {
            // ignorar, no crítico
        }

        $row['id']     = (int) $row['id'];
        $row['scopes'] = json_decode((string)($row['scopes'] ?? '[]'), true) ?? [];
        $row['rate_limit_per_min'] = isset($row['rate_limit_per_min']) ? (int) $row['rate_limit_per_min'] : null;

        self::$resolved = $row;
        return $row;
    }

    public static function requireScope(array $apiKey, string $scope): void
    {
        if (!self::hasScope($apiKey, $scope)) {
            Response::forbidden("Scope requerido: '{$scope}'");
        }
    }

    public static function hasScope(array $apiKey, string $scope): bool
    {
        return AgentScopeResolver::hasScope(
            is_array($apiKey['scopes'] ?? null) ? $apiKey['scopes'] : [],
            $scope
        );
    }

    private static function extractToken(): ?string
    {
        // Priorizar X-API-Key si viene explícito (permite usar Authorization para tokens de app staff).
        $xKey = trim($_SERVER['HTTP_X_API_KEY'] ?? '');
        if ($xKey !== '') {
            return $xKey;
        }

        foreach ([
            $_SERVER['HTTP_AUTHORIZATION']          ?? '',
            $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '',
        ] as $header) {
            if (str_starts_with($header, 'Bearer ')) {
                return trim(substr($header, 7));
            }
        }

        return null;
    }

    /**
     * Genera una nueva API key: crm_ + 32 chars hex
     *
     * @return array{key:string,prefix:string,hash:string}
     */
    public static function generateKey(): array
    {
        $body = bin2hex(random_bytes(16)); // 32 hex chars
        $key  = 'crm_' . $body;
        return [
            'key'    => $key,
            'prefix' => substr($body, 0, 8),
            'hash'   => hash('sha256', $key),
        ];
    }

    private static function resolveClientIp(): string
    {
        $candidate = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($candidate !== '') {
            $parts = array_map('trim', explode(',', $candidate));
            if (isset($parts[0]) && $parts[0] !== '') {
                return substr($parts[0], 0, 45);
            }
        }
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remote !== '') {
            return substr($remote, 0, 45);
        }
        return '0.0.0.0';
    }
}
