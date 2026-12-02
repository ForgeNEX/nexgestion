<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Integration;

use PDO;
use RuntimeException;

class SecretVault
{
    public function __construct(private PDO $pdo) {}

    public function put(string $provider, string $secretKey, string $plainValue, ?int $actorUserId = null): void
    {
        $provider = $this->sanitizeKey($provider);
        $secretKey = $this->sanitizeKey($secretKey);
        if ($plainValue === '') {
            throw new RuntimeException('El valor del secreto no puede estar vacío.');
        }

        $cipher = $this->encrypt($plainValue);
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        if ($driver === 'sqlite') {
            $sql = 'INSERT INTO core_integration_secrets (provider, secret_key, secret_value_enc, created_by_user_id, updated_by_user_id, created_at, updated_at)
                    VALUES (:provider, :secret_key, :secret_value_enc, :created_by, :updated_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(provider, secret_key) DO UPDATE SET
                        secret_value_enc = excluded.secret_value_enc,
                        updated_by_user_id = excluded.updated_by_user_id,
                        updated_at = CURRENT_TIMESTAMP';
        } else {
            $sql = 'INSERT INTO core_integration_secrets (provider, secret_key, secret_value_enc, created_by_user_id, updated_by_user_id, created_at, updated_at)
                    VALUES (:provider, :secret_key, :secret_value_enc, :created_by, :updated_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        secret_value_enc = VALUES(secret_value_enc),
                        updated_by_user_id = VALUES(updated_by_user_id),
                        updated_at = CURRENT_TIMESTAMP';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':provider' => $provider,
            ':secret_key' => $secretKey,
            ':secret_value_enc' => $cipher,
            ':created_by' => $actorUserId,
            ':updated_by' => $actorUserId,
        ]);
    }

    public function get(string $provider, string $secretKey): ?string
    {
        $provider = $this->sanitizeKey($provider);
        $secretKey = $this->sanitizeKey($secretKey);

        $stmt = $this->pdo->prepare('SELECT secret_value_enc FROM core_integration_secrets WHERE provider = :provider AND secret_key = :secret_key LIMIT 1');
        $stmt->execute([':provider' => $provider, ':secret_key' => $secretKey]);
        $value = $stmt->fetchColumn();
        if (!is_string($value) || $value === '') {
            return null;
        }
        return $this->decrypt($value);
    }

    private function sanitizeKey(string $value): string
    {
        $value = strtolower(trim($value));
        if ($value === '' || preg_match('/^[a-z0-9._:-]{2,120}$/', $value) !== 1) {
            throw new RuntimeException('Clave de secreto inválida.');
        }
        return $value;
    }

    private function encrypt(string $plain): string
    {
        $key = $this->resolveCipherKey();
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if (!is_string($cipher) || $cipher === '') {
            throw new RuntimeException('No se pudo cifrar el secreto.');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    private function decrypt(string $encoded): string
    {
        $key = $this->resolveCipherKey();
        $raw = base64_decode($encoded, true);
        if (!is_string($raw) || strlen($raw) < 29) {
            throw new RuntimeException('Secreto cifrado inválido.');
        }

        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if (!is_string($plain)) {
            throw new RuntimeException('No se pudo descifrar el secreto.');
        }
        return $plain;
    }

    private function resolveCipherKey(): string
    {
        $source = (string) (defined('APP_CRYPTO_KEY') ? APP_CRYPTO_KEY : '');
        if ($source === '' || strlen($source) < 32) {
            throw new RuntimeException('APP_CRYPTO_KEY no está configurada o es demasiado corta (mínimo 32 caracteres).');
        }
        return hash('sha256', $source, true);
    }
}
