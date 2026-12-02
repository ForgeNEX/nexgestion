<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/hestiacp/lib/HestiaAPI.php

class HestiaAPI {
    private $pdo;
    private $host = '';
    private $port = 8083;
    private $user = '';
    private $password = '';
    private $authMode = 'legacy';
    private $sslVerify = false;
    private $cacheTtlMinutes = 30;
    private $enabled = false;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
        $this->ensureSchema();
        $stmt = $pdo->query('SELECT * FROM hestia_settings ORDER BY id ASC LIMIT 1');
        $settings = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;

        if ($settings) {
            $this->enabled = (bool) $settings['is_enabled'];
            $host = trim($settings['host']);
            $host = preg_replace('#^https?://#i', '', $host);
            $host = preg_replace('#:\d+$#', '', $host);
            $this->host = rtrim($host, '/');
            $this->port = (int) $settings['port'];
            $this->user = trim($settings['api_user']);
            $this->password = $settings['api_password'];
            $this->authMode = in_array((string) ($settings['auth_mode'] ?? ''), ['legacy', 'hash'], true)
                ? (string) $settings['auth_mode']
                : 'legacy';
            $this->sslVerify = ((int) ($settings['ssl_verify'] ?? 0)) === 1;
            $ttl = (int) ($settings['cache_ttl_minutes'] ?? 30);
            if ($ttl < 5) {
                $ttl = 5;
            } elseif ($ttl > 240) {
                $ttl = 240;
            }
            $this->cacheTtlMinutes = $ttl;
        }
    }

    public function isConfigured(): bool {
        return $this->enabled && $this->host !== '' && $this->user !== '' && $this->password !== '';
    }

    public function isReachable(): bool {
        if (!$this->isConfigured()) return false;
        $fp = @fsockopen($this->host, $this->port, $errno, $errstr, 2);
        if ($fp) { fclose($fp); return true; }
        return false;
    }

    private function execute($cmd, $args = [], $returnCode = false) {
        if (!$this->isConfigured()) {
            return ['error' => 'HestiaCP no está configurado o está desactivado'];
        }

        $url = "https://{$this->host}:{$this->port}/api/";

        $postFields = [
            'cmd' => $cmd
        ];
        if ($this->authMode === 'hash') {
            $postFields['hash'] = $this->user . ':' . $this->password;
        } else {
            $postFields['user'] = $this->user;
            $postFields['password'] = $this->password;
        }

        if ($returnCode) {
            $postFields['returncode'] = 'yes';
        }

        $argNum = 1;
        foreach ($args as $arg) {
            $postFields['arg' . $argNum] = $arg;
            $argNum++;
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($postFields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => $this->sslVerify,
            CURLOPT_SSL_VERIFYHOST => $this->sslVerify ? 2 : 0,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['error' => 'Error de conexión: ' . $error];
        }

        if ($httpCode !== 200) {
            return ['error' => 'HTTP Error: ' . $httpCode];
        }

        return $this->parseResponse($response, $returnCode);
    }

    private function parseResponse($response, $isReturnCode = false) {
        $response = trim($response);

        if ($isReturnCode) {
            return ['code' => (int)$response, 'success' => $response === '0'];
        }

        $jsonData = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($jsonData)) {
            return ['success' => true, 'data' => $jsonData];
        }

        if (is_numeric($response)) {
            return ['code' => (int)$response, 'success' => $response === '0'];
        }

        return ['success' => true, 'raw' => $response];
    }

    public function getAuthMode(): string {
        return $this->authMode;
    }

    public function getCacheTtlMinutes(): int {
        return $this->cacheTtlMinutes;
    }

    public function testConnection() {
        $result = $this->execute('v-list-sys-info', ['json']);
        if (isset($result['error'])) {
            return ['success' => false, 'error' => $result['error']];
        }
        return ['success' => true, 'data' => $result['data'] ?? null];
    }

    public function listUsers() {
        $result = $this->execute('v-list-users', ['json']);
        if (isset($result['error'])) {
            return ['success' => false, 'error' => $result['error']];
        }
        return ['success' => true, 'users' => $result['data'] ?? []];
    }

    public function getUser($username) {
        $result = $this->execute('v-list-user', [$username, 'json']);
        if (isset($result['error'])) {
            return ['success' => false, 'error' => $result['error']];
        }
        return ['success' => true, 'user' => $result['data'][$username] ?? null];
    }

    public function listDomains($username) {
        $result = $this->execute('v-list-web-domains', [$username, 'json']);
        if (isset($result['error'])) return ['success' => false, 'error' => $result['error']];
        return ['success' => true, 'domains' => $result['data'] ?? []];
    }

    public function listDatabases($username) {
        $result = $this->execute('v-list-databases', [$username, 'json']);
        if (isset($result['error'])) return ['success' => false, 'error' => $result['error']];
        return ['success' => true, 'databases' => $result['data'] ?? []];
    }

    public function listMailAccounts($username, $domain) {
        $result = $this->execute('v-list-mail-accounts', [$username, $domain, 'json']);
        if (isset($result['error'])) return ['success' => false, 'error' => $result['error']];
        return ['success' => true, 'accounts' => $result['data'] ?? []];
    }

    public function listMailDomains($username) {
        $result = $this->execute('v-list-mail-domains', [$username, 'json']);
        if (isset($result['error'])) return ['success' => false, 'error' => $result['error']];
        return ['success' => true, 'domains' => $result['data'] ?? []];
    }

    public function changeUserPassword(string $username, string $newPassword): array
    {
        $username = trim($username);
        if ($username === '') {
            return ['success' => false, 'error' => 'Usuario Hestia inválido.'];
        }
        if ($newPassword === '') {
            return ['success' => false, 'error' => 'Contraseña vacía.'];
        }
        $result = $this->execute('v-change-user-password', [$username, $newPassword], true);
        if (isset($result['error'])) {
            return ['success' => false, 'error' => (string) $result['error']];
        }
        $ok = (bool) ($result['success'] ?? false);
        if (!$ok) {
            $code = isset($result['code']) ? (string) $result['code'] : 'n/a';
            return ['success' => false, 'error' => 'Hestia devolvió código ' . $code . '.'];
        }
        return ['success' => true];
    }

    public function getClientSnapshotCached(int $clientId, string $hestiaUsername, bool $forceRefresh = false): array
    {
        $clientId = (int) $clientId;
        $hestiaUsername = trim($hestiaUsername);
        if ($clientId <= 0 || $hestiaUsername === '') {
            return ['success' => false, 'error' => 'Parámetros inválidos.'];
        }

        $cacheKey = 'summary';
        $cached = $this->readCache($clientId, $hestiaUsername, $cacheKey);
        if (!$forceRefresh && is_array($cached) && $this->isCacheFresh($cached)) {
            return [
                'success' => true,
                'from_cache' => true,
                'fetched_at' => (string) ($cached['fetched_at'] ?? ''),
                'data' => $this->decodePayload((string) ($cached['payload_json'] ?? '')),
            ];
        }

        $fresh = $this->buildAccountSnapshot($hestiaUsername);
        if (!(bool) ($fresh['success'] ?? false)) {
            if (is_array($cached)) {
                return [
                    'success' => true,
                    'from_cache' => true,
                    'stale' => true,
                    'fetched_at' => (string) ($cached['fetched_at'] ?? ''),
                    'data' => $this->decodePayload((string) ($cached['payload_json'] ?? '')),
                    'warning' => 'Mostrando cache por fallo de conexión.',
                ];
            }
            return $fresh;
        }

        $payload = (array) ($fresh['data'] ?? []);
        $this->writeCache($clientId, $hestiaUsername, $cacheKey, $payload);
        return [
            'success' => true,
            'from_cache' => false,
            'fetched_at' => date('Y-m-d H:i:s'),
            'data' => $payload,
        ];
    }

    private function buildAccountSnapshot(string $hestiaUsername): array
    {
        $userReq = $this->getUser($hestiaUsername);
        if (!(bool) ($userReq['success'] ?? false)) {
            return ['success' => false, 'error' => (string) ($userReq['error'] ?? 'No se pudo consultar usuario.')];
        }
        $domainsReq = $this->listDomains($hestiaUsername);
        if (!(bool) ($domainsReq['success'] ?? false)) {
            return ['success' => false, 'error' => (string) ($domainsReq['error'] ?? 'No se pudo consultar dominios web.')];
        }
        $mailDomainsReq = $this->listMailDomains($hestiaUsername);
        if (!(bool) ($mailDomainsReq['success'] ?? false)) {
            return ['success' => false, 'error' => (string) ($mailDomainsReq['error'] ?? 'No se pudo consultar dominios de correo.')];
        }

        $mailDomains = (array) ($mailDomainsReq['domains'] ?? []);
        $mailAccountsByDomain = [];
        foreach ($mailDomains as $domainName => $_info) {
            $accReq = $this->listMailAccounts($hestiaUsername, (string) $domainName);
            $mailAccountsByDomain[(string) $domainName] = (bool) ($accReq['success'] ?? false)
                ? (array) ($accReq['accounts'] ?? [])
                : [];
        }

        return [
            'success' => true,
            'data' => [
                'username' => $hestiaUsername,
                'user' => (array) ($userReq['user'] ?? []),
                'web_domains' => (array) ($domainsReq['domains'] ?? []),
                'mail_domains' => $mailDomains,
                'mail_accounts_by_domain' => $mailAccountsByDomain,
            ],
        ];
    }

    private function ensureSchema(): void
    {
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $this->pdo->exec('CREATE TABLE IF NOT EXISTS hestia_cache_snapshots (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    client_id INTEGER NOT NULL,
                    hestia_username TEXT NOT NULL,
                    snapshot_type TEXT NOT NULL DEFAULT "summary",
                    payload_json TEXT NULL,
                    fetched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    expires_at DATETIME NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE (client_id, hestia_username, snapshot_type)
                )');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_hestia_cache_client ON hestia_cache_snapshots(client_id)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_hestia_cache_expires ON hestia_cache_snapshots(expires_at)');

                $this->ensureSqliteColumn('hestia_settings', 'auth_mode', "ALTER TABLE hestia_settings ADD COLUMN auth_mode TEXT NOT NULL DEFAULT 'legacy'");
                $this->ensureSqliteColumn('hestia_settings', 'ssl_verify', "ALTER TABLE hestia_settings ADD COLUMN ssl_verify INTEGER NOT NULL DEFAULT 0");
                $this->ensureSqliteColumn('hestia_settings', 'cache_ttl_minutes', "ALTER TABLE hestia_settings ADD COLUMN cache_ttl_minutes INTEGER NOT NULL DEFAULT 30");
            } else {
                $this->pdo->exec('CREATE TABLE IF NOT EXISTS hestia_cache_snapshots (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    client_id INT UNSIGNED NOT NULL,
                    hestia_username VARCHAR(255) NOT NULL,
                    snapshot_type VARCHAR(40) NOT NULL DEFAULT "summary",
                    payload_json LONGTEXT NULL,
                    fetched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    expires_at DATETIME NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_hestia_cache (client_id, hestia_username, snapshot_type),
                    KEY idx_hestia_cache_client (client_id),
                    KEY idx_hestia_cache_expires (expires_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
                $this->ensureMySqlColumn('hestia_settings', 'auth_mode', "ALTER TABLE hestia_settings ADD COLUMN auth_mode VARCHAR(20) NOT NULL DEFAULT 'legacy'");
                $this->ensureMySqlColumn('hestia_settings', 'ssl_verify', "ALTER TABLE hestia_settings ADD COLUMN ssl_verify TINYINT(1) NOT NULL DEFAULT 0");
                $this->ensureMySqlColumn('hestia_settings', 'cache_ttl_minutes', "ALTER TABLE hestia_settings ADD COLUMN cache_ttl_minutes INT NOT NULL DEFAULT 30");
            }
        } catch (Throwable $e) {
            // noop
        }
    }

    private function ensureSqliteColumn(string $table, string $column, string $alterSql): void
    {
        try {
            $stmt = $this->pdo->query('PRAGMA table_info(' . $table . ')');
            $columns = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($columns as $col) {
                if (strcasecmp((string) ($col['name'] ?? ''), $column) === 0) {
                    return;
                }
            }
            $this->pdo->exec($alterSql);
        } catch (Throwable $e) {
            // noop
        }
    }

    private function ensureMySqlColumn(string $table, string $column, string $alterSql): void
    {
        try {
            $stmt = $this->pdo->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
            $stmt->execute([$column]);
            if ($stmt->fetch(PDO::FETCH_ASSOC)) {
                return;
            }
            $this->pdo->exec($alterSql);
        } catch (Throwable $e) {
            // noop
        }
    }

    private function readCache(int $clientId, string $hestiaUsername, string $snapshotType): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM hestia_cache_snapshots WHERE client_id = :client_id AND hestia_username = :hestia_username AND snapshot_type = :snapshot_type LIMIT 1');
            $stmt->execute([
                ':client_id' => $clientId,
                ':hestia_username' => $hestiaUsername,
                ':snapshot_type' => $snapshotType,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function isCacheFresh(array $row): bool
    {
        $expiresAt = trim((string) ($row['expires_at'] ?? ''));
        if ($expiresAt === '') {
            return false;
        }
        $ts = strtotime($expiresAt);
        return $ts !== false && $ts >= time();
    }

    private function writeCache(int $clientId, string $hestiaUsername, string $snapshotType, array $payload): void
    {
        try {
            $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payloadJson === false) {
                $payloadJson = '{}';
            }
            $expiresAt = date('Y-m-d H:i:s', time() + ($this->cacheTtlMinutes * 60));
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare('INSERT INTO hestia_cache_snapshots (client_id, hestia_username, snapshot_type, payload_json, fetched_at, expires_at, created_at, updated_at)
                    VALUES (:client_id, :hestia_username, :snapshot_type, :payload_json, CURRENT_TIMESTAMP, :expires_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(client_id, hestia_username, snapshot_type)
                    DO UPDATE SET payload_json = excluded.payload_json, fetched_at = CURRENT_TIMESTAMP, expires_at = excluded.expires_at, updated_at = CURRENT_TIMESTAMP');
            } else {
                $stmt = $this->pdo->prepare('INSERT INTO hestia_cache_snapshots (client_id, hestia_username, snapshot_type, payload_json, fetched_at, expires_at, created_at, updated_at)
                    VALUES (:client_id, :hestia_username, :snapshot_type, :payload_json, CURRENT_TIMESTAMP, :expires_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE payload_json = VALUES(payload_json), fetched_at = CURRENT_TIMESTAMP, expires_at = VALUES(expires_at), updated_at = CURRENT_TIMESTAMP');
            }
            $stmt->execute([
                ':client_id' => $clientId,
                ':hestia_username' => $hestiaUsername,
                ':snapshot_type' => $snapshotType,
                ':payload_json' => $payloadJson,
                ':expires_at' => $expiresAt,
            ]);
        } catch (Throwable $e) {
            // noop
        }
    }

    private function decodePayload(string $payload): array
    {
        $decoded = json_decode($payload, true);
        return is_array($decoded) ? $decoded : [];
    }
}
