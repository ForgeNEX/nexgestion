<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';

if (!function_exists('voip_resolve_user_id')) {
    function voip_resolve_user_id(): int
    {
        if (isset($GLOBALS['current_user_id'])) {
            return (int) $GLOBALS['current_user_id'];
        }
        return (int) ($_SESSION['user_id'] ?? 0);
    }
}

if (!function_exists('voip_secret_key')) {
    function voip_secret_key(): string
    {
        $base = defined('APP_CRYPTO_KEY') ? (string) APP_CRYPTO_KEY : '';
        if ($base === '') {
            $base = defined('DB_NAME') ? (string) DB_NAME : 'crm';
        }
        return hash('sha256', 'voip_bridge|' . $base, true);
    }
}

if (!function_exists('voip_encrypt_password')) {
    function voip_encrypt_password(string $plain): string
    {
        $plain = trim($plain);
        if ($plain === '') {
            return '';
        }
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'AES-256-CBC', voip_secret_key(), OPENSSL_RAW_DATA, $iv);
        if (!is_string($cipher) || $cipher === '') {
            return '';
        }
        return base64_encode($iv . $cipher);
    }
}

if (!function_exists('voip_decrypt_password')) {
    function voip_decrypt_password(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if (!is_string($raw) || strlen($raw) < 17) {
            return '';
        }
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', voip_secret_key(), OPENSSL_RAW_DATA, $iv);
        return is_string($plain) ? $plain : '';
    }
}

if (!function_exists('voip_normalize_number')) {
    function voip_normalize_number(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $hasPlus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }
        return $hasPlus ? ('+' . $digits) : $digits;
    }
}

if (!function_exists('voip_upsert_user_account')) {
    function voip_upsert_user_account(PDO $pdo, int $userId, array $payload): bool
    {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $params = [
            ':user_id' => $userId,
            ':sip_username' => (string) ($payload['sip_username'] ?? ''),
            ':sip_password_enc' => (string) ($payload['sip_password_enc'] ?? ''),
            ':sip_domain' => (string) ($payload['sip_domain'] ?? ''),
            ':ws_url' => (string) ($payload['ws_url'] ?? ''),
            ':display_name' => (string) ($payload['display_name'] ?? ''),
            ':outbound_prefix' => (string) ($payload['outbound_prefix'] ?? ''),
            ':enabled' => !empty($payload['enabled']) ? 1 : 0,
        ];
        if ($driver === 'sqlite') {
            $sql = "INSERT INTO mod_voip_user_accounts (user_id, sip_username, sip_password_enc, sip_domain, ws_url, display_name, outbound_prefix, enabled, updated_at)
                VALUES (:user_id, :sip_username, :sip_password_enc, :sip_domain, :ws_url, :display_name, :outbound_prefix, :enabled, CURRENT_TIMESTAMP)
                ON CONFLICT(user_id) DO UPDATE SET
                    sip_username=excluded.sip_username,
                    sip_password_enc=excluded.sip_password_enc,
                    sip_domain=excluded.sip_domain,
                    ws_url=excluded.ws_url,
                    display_name=excluded.display_name,
                    outbound_prefix=excluded.outbound_prefix,
                    enabled=excluded.enabled,
                    updated_at=CURRENT_TIMESTAMP";
        } else {
            $sql = "INSERT INTO mod_voip_user_accounts (user_id, sip_username, sip_password_enc, sip_domain, ws_url, display_name, outbound_prefix, enabled)
                VALUES (:user_id, :sip_username, :sip_password_enc, :sip_domain, :ws_url, :display_name, :outbound_prefix, :enabled)
                ON DUPLICATE KEY UPDATE
                    sip_username=VALUES(sip_username),
                    sip_password_enc=VALUES(sip_password_enc),
                    sip_domain=VALUES(sip_domain),
                    ws_url=VALUES(ws_url),
                    display_name=VALUES(display_name),
                    outbound_prefix=VALUES(outbound_prefix),
                    enabled=VALUES(enabled)";
        }
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    }
}
