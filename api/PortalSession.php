<?php

declare(strict_types=1);

namespace App\Api;

use App\Security\TwoFactorAuth;
use PDO;

require_once __DIR__ . '/../portal_auth.php';
require_once __DIR__ . '/../src/Security/TwoFactorAuth.php';

final class PortalSession
{
    private const TOKEN_PREFIX = 'prt_';
    // Se renueva con cada petición válida; la contraseña o la desactivación de
    // la cuenta siguen revocando el bearer inmediatamente en la siguiente API.
    private const TTL_SECONDS = 31536000; // 365 días sin uso

    public static function login(PDO $pdo, string $email, string $password, string $otp = ''): array
    {
        $email = trim(mb_strtolower($email, 'UTF-8'));
        if ($email === '' || $password === '') {
            Response::validation('Credenciales incompletas.');
        }

        $throttleKey = 'portal_mobile:' . strtolower($email) . ':' . portal_auth_client_ip();
        $throttle = portal_auth_check_throttle($throttleKey);
        if (!($throttle['ok'] ?? false)) {
            Response::tooManyRequests((int) ($throttle['wait'] ?? 60));
        }

        $stmt = $pdo->prepare('
            SELECT a.client_id, a.login_email, a.password_hash, a.is_active, a.twofa_enabled, a.twofa_secret,
                   c.name AS client_name, c.email AS client_email, c.client_type, c.lifecycle_stage
            FROM client_portal_accounts a
            INNER JOIN clients c ON c.id = a.client_id
            WHERE LOWER(a.login_email) = :email
            LIMIT 1
        ');
        $stmt->execute([':email' => $email]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $clientId = (int) ($client['client_id'] ?? 0);
        $enabled = $clientId > 0
            && (int) ($client['is_active'] ?? 0) === 1
            && strtolower(trim((string) ($client['lifecycle_stage'] ?? ''))) === 'cliente'
            && strtolower(trim((string) ($client['client_type'] ?? ''))) === 'persona';

        if (!$client || !$enabled || !password_verify($password, (string) ($client['password_hash'] ?? ''))) {
            portal_auth_record_failed_attempt($throttleKey);
            audit_log_client_login_attempt($pdo, $email, false, $clientId > 0 ? $clientId : null);
            Response::unauthorized('Credenciales inválidas.');
        }

        $twoFactorEnabled = (int) ($client['twofa_enabled'] ?? 0) === 1 && trim((string) ($client['twofa_secret'] ?? '')) !== '';
        if ($twoFactorEnabled && $otp === '') {
            Response::error('Introduce el código de verificación.', 401, [], 'two_factor_required');
        }
        if ($twoFactorEnabled && !TwoFactorAuth::verifyTotp((string) $client['twofa_secret'], trim($otp))) {
            Response::unauthorized('Código de verificación incorrecto.');
        }

        $token = self::TOKEN_PREFIX . bin2hex(random_bytes(24));
        $now = time();
        $payload = [
            'client_id' => $clientId,
            'name' => (string) ($client['client_name'] ?? ''),
            'email' => (string) ($client['login_email'] ?? $email),
            'password_fingerprint' => self::passwordFingerprint((string) ($client['password_hash'] ?? '')),
            'issued_at' => $now,
            'expires_at' => $now + self::TTL_SECONDS,
        ];
        app_cache()->set(self::cacheKey(hash('sha256', $token)), $payload, self::TTL_SECONDS);
        portal_auth_clear_failed_attempts($throttleKey);
        $pdo->prepare('UPDATE client_portal_accounts SET last_login_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE client_id = :client_id')
            ->execute([':client_id' => $clientId]);
        audit_log_client_login_attempt($pdo, $email, true, $clientId);

        return [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => self::TTL_SECONDS,
            'client' => ['id' => $clientId, 'name' => (string) ($client['client_name'] ?? ''), 'email' => (string) ($client['login_email'] ?? $email)],
        ];
    }

    public static function loginGoogle(PDO $pdo, int $clientId, string $otp = ''): array
    {
        $stmt = $pdo->prepare("SELECT a.client_id,a.login_email,a.password_hash,a.is_active,a.twofa_enabled,a.twofa_secret,c.name AS client_name,c.client_type,c.lifecycle_stage FROM client_portal_accounts a INNER JOIN clients c ON c.id=a.client_id WHERE a.client_id=:id LIMIT 1");
        $stmt->execute([':id' => $clientId]); $client = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$client || (int)$client['is_active'] !== 1 || strtolower((string)$client['client_type']) !== 'persona' || strtolower((string)$client['lifecycle_stage']) !== 'cliente') Response::forbidden('La cuenta de portal vinculada ya no está disponible.');
        if ((int)($client['twofa_enabled'] ?? 0) === 1 && trim((string)($client['twofa_secret'] ?? '')) !== '') {
            if (trim($otp) === '') Response::error('Introduce el código de verificación.', 401, [], 'two_factor_required');
            if (!TwoFactorAuth::verifyTotp((string)$client['twofa_secret'], trim($otp))) Response::unauthorized('Código de verificación incorrecto.');
        }
        $token = self::TOKEN_PREFIX . bin2hex(random_bytes(24)); $now = time();
        app_cache()->set(self::cacheKey(hash('sha256', $token)), ['client_id'=>$clientId,'name'=>(string)$client['client_name'],'email'=>(string)$client['login_email'],'password_fingerprint'=>self::passwordFingerprint((string)$client['password_hash']),'issued_at'=>$now,'expires_at'=>$now+self::TTL_SECONDS], self::TTL_SECONDS);
        return ['access_token'=>$token,'token_type'=>'Bearer','expires_in'=>self::TTL_SECONDS,'client'=>['id'=>$clientId,'name'=>(string)$client['client_name'],'email'=>(string)$client['login_email']]];
    }

    public static function requireClient(): array
    {
        $token = self::bearerToken();
        if (!str_starts_with($token, self::TOKEN_PREFIX)) {
            Response::unauthorized('Token de portal ausente.');
        }
        $hash = hash('sha256', $token);
        $session = app_cache()->get(self::cacheKey($hash), null);
        if (!is_array($session) || (int) ($session['expires_at'] ?? 0) <= time()) {
            Response::unauthorized('Token de portal expirado o inválido.');
        }
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) {
            Response::unauthorized('No se pudo validar la sesión de portal.');
        }
        $stmt = $pdo->prepare('SELECT password_hash, is_active FROM client_portal_accounts WHERE client_id = :client_id LIMIT 1');
        $stmt->execute([':client_id' => (int) ($session['client_id'] ?? 0)]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($account)
            || (int) ($account['is_active'] ?? 0) !== 1
            || !hash_equals((string) ($session['password_fingerprint'] ?? ''), self::passwordFingerprint((string) ($account['password_hash'] ?? '')))) {
            app_cache()->delete(self::cacheKey($hash));
            Response::unauthorized('Token de portal no válido.');
        }
        $session['expires_at'] = time() + self::TTL_SECONDS;
        app_cache()->set(self::cacheKey($hash), $session, self::TTL_SECONDS);
        return $session;
    }

    /** Revoca el token actual sin afectar otras sesiones del cliente. */
    public static function logout(): void
    {
        $token = self::bearerToken();
        if ($token !== '' && str_starts_with($token, self::TOKEN_PREFIX)) {
            app_cache()->delete(self::cacheKey(hash('sha256', $token)));
        }
    }

    private static function bearerToken(): string
    {
        // X-Staff-Token se acepta solo como compatibilidad con las APK que
        // preceden a X-Portal-Token; requireClient() exige siempre prefijo prt_.
        $portalHeader = trim((string) ($_SERVER['HTTP_X_PORTAL_TOKEN'] ?? $_SERVER['HTTP_X_STAFF_TOKEN'] ?? ''));
        if ($portalHeader !== '') {
            return $portalHeader;
        }
        $header = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        return str_starts_with($header, 'Bearer ') ? trim(substr($header, 7)) : '';
    }

    private static function cacheKey(string $hash): string
    {
        return 'api_portal_session:' . self::cacheNamespace() . $hash;
    }

    private static function passwordFingerprint(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }

    private static function cacheNamespace(): string
    {
        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
        return $host === '' ? '' : hash('sha256', $host) . ':';
    }
}
