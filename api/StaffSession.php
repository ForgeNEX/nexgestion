<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

namespace App\Api;

use App\Security\SecurityPolicy;
use App\Security\TwoFactorAuth;
use App\Auth\SessionTracker;
use PDO;

require_once dirname(__DIR__) . '/src/Auth/SessionTracker.php';

class StaffSession
{
    private const TOKEN_PREFIX = 'stf_';
    // Una sesión de dispositivo se renueva con cada petición autenticada. No
    // es una credencial independiente: un cambio de contraseña la revoca.
    private const TTL_SECONDS = 31536000; // 365 días sin uso

    public static function login(PDO $pdo, array $apiKey, string $email, string $password, string $otp = ''): array
    {
        $email = trim(mb_strtolower($email, 'UTF-8'));
        if ($email === '' || $password === '') {
            Response::validation('Credenciales incompletas', [['field' => 'email/password', 'message' => 'Obligatorios']]);
        }

        $stmt = $pdo->prepare('SELECT id, group_id, name, email, avatar_style, avatar_seed, password_hash, status, twofa_enabled, twofa_secret, twofa_confirmed_at FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$user || !password_verify($password, (string) ($user['password_hash'] ?? ''))) {
            Response::unauthorized('Credenciales inválidas');
        }
        $access = self::validateUserForStaffAccess($pdo, $user);
        if (!($access['ok'] ?? false)) {
            $errorCode = (string) ($access['error_code'] ?? '');
            if ($errorCode === 'staff_user_inactive') {
                Response::forbidden('Usuario inactivo');
            }
            if ($errorCode === 'staff_user_group_missing') {
                Response::forbidden('El usuario no tiene un grupo asignado');
            }
            if ($errorCode === 'two_factor_enrollment_required') {
                Response::error(
                    'La inscripción de autenticación en dos pasos es obligatoria para el personal.',
                    401,
                    [],
                    'two_factor_enrollment_required'
                );
            }
            Response::unauthorized('Usuario staff no válido');
        }

        $twofaEnabled = (int) ($user['twofa_enabled'] ?? 0) === 1 && trim((string) ($user['twofa_secret'] ?? '')) !== '';
        if ($twofaEnabled) {
            $otp = trim($otp);
            if ($otp === '') {
                Response::error('Introduce el código de verificación.', 401, [], 'two_factor_required');
            }
            if (!TwoFactorAuth::verifyTotp((string) $user['twofa_secret'], $otp)) {
                Response::unauthorized('Código de verificación incorrecto');
            }
        }

        $token = self::TOKEN_PREFIX . bin2hex(random_bytes(24));
        $hash = hash('sha256', $token);
        $now = time();
        $payload = [
            'user_id' => (int) $user['id'],
            'group_id' => isset($user['group_id']) ? (int) $user['group_id'] : 0,
            'name' => (string) ($user['name'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'api_key_id' => (int) ($apiKey['id'] ?? 0),
            // Nunca se entrega al cliente: invalida el bearer si cambia la
            // contraseña remota que lo originó.
            'password_fingerprint' => self::passwordFingerprint((string) ($user['password_hash'] ?? '')),
            'issued_at' => $now,
            'expires_at' => $now + self::TTL_SECONDS,
        ];
        app_cache()->set(self::cacheKey($hash), $payload, self::TTL_SECONDS);

        return [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => self::TTL_SECONDS,
            'user' => [
                'id' => (int) $user['id'],
                'group_id' => isset($user['group_id']) ? (int) $user['group_id'] : null,
                'name' => (string) ($user['name'] ?? ''),
                'email' => (string) ($user['email'] ?? ''),
                'avatar_style' => (string) ($user['avatar_style'] ?? ''),
                'avatar_seed' => (string) ($user['avatar_seed'] ?? ''),
            ],
        ];
    }

    public static function loginGoogle(PDO $pdo, array $apiKey, int $userId, string $otp = ''): array
    {
        $stmt = $pdo->prepare('SELECT id, group_id, name, email, avatar_style, avatar_seed, password_hash, status, twofa_enabled, twofa_secret, twofa_confirmed_at FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $access = is_array($user) ? self::validateUserForStaffAccess($pdo, $user) : ['ok' => false];
        if (!($access['ok'] ?? false)) Response::forbidden('Usuario staff no válido.');
        if ((int) ($user['twofa_enabled'] ?? 0) === 1 && trim((string) ($user['twofa_secret'] ?? '')) !== '') {
            if (trim($otp) === '') Response::error('Introduce el código de verificación.', 401, [], 'two_factor_required');
            if (!TwoFactorAuth::verifyTotp((string) $user['twofa_secret'], trim($otp))) Response::unauthorized('Código de verificación incorrecto');
        }
        return self::issueToken($user, $apiKey);
    }

    public static function requireUser(PDO $pdo, array $apiKey): array
    {
        $token = self::extractBearerToken();
        if ($token === null || !str_starts_with($token, self::TOKEN_PREFIX)) {
            Response::unauthorized('Token staff ausente');
        }

        $hash = hash('sha256', $token);
        $session = app_cache()->get(self::cacheKey($hash), null);
        if (!is_array($session)) {
            Response::unauthorized('Token staff expirado o inválido');
        }

        /*
        if ((int) ($session['api_key_id'] ?? 0) !== (int) ($apiKey['id'] ?? 0)) {
            Response::unauthorized('Token staff no válido para esta API key');
        }
        */

        $expiresAt = (int) ($session['expires_at'] ?? 0);
        if ($expiresAt <= time()) {
            app_cache()->delete(self::cacheKey($hash));
            Response::unauthorized('Token staff expirado');
        }

        $validation = self::validateCachedSession($pdo, $session);
        if (!($validation['ok'] ?? false)) {
            app_cache()->delete(self::cacheKey($hash));
            if (($validation['error_code'] ?? '') === 'two_factor_enrollment_required') {
                Response::error(
                    'La inscripción de autenticación en dos pasos es obligatoria para el personal.',
                    401,
                    [],
                    'two_factor_enrollment_required'
                );
            }
            Response::unauthorized('Token staff no válido');
        }

        $currentUser = $validation['user'];
        $session['user_id'] = (int) $currentUser['id'];
        $session['group_id'] = (int) $currentUser['group_id'];
        $session['name'] = (string) ($currentUser['name'] ?? '');
        $session['email'] = (string) ($currentUser['email'] ?? '');
        $session['avatar_style'] = (string) ($currentUser['avatar_style'] ?? '');
        $session['avatar_seed'] = (string) ($currentUser['avatar_seed'] ?? '');
        self::renew($hash, $session);

        return $session;
    }

    public static function heartbeat(PDO $pdo, array $apiKey): array
    {
        $session = self::requireUser($pdo, $apiKey);
        $userId = (int) ($session['user_id'] ?? 0);
        $sessionId = self::mobileSessionId();
        if ($userId <= 0 || $sessionId === '') {
            Response::unauthorized('Sesión staff inválida');
        }

        SessionTracker::track(
            $pdo,
            $userId,
            $sessionId,
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'mobile'
        );

        return [
            'recorded' => true,
            'source' => 'mobile',
            'user_id' => $userId,
        ];
    }

    /**
     * Applies the live global policy to a user record. It is intentionally
     * shared by token creation and cached-token validation so a policy change
     * takes effect on the next staff API request.
     *
     * @param array<string, mixed> $user
     * @return array{ok: bool, error_code?: string, user?: array<string, mixed>}
     */
    private static function validateUserForStaffAccess(PDO $pdo, array $user): array
    {
        if ((int) ($user['id'] ?? 0) <= 0) {
            return ['ok' => false, 'error_code' => 'staff_user_not_found'];
        }
        if ((string) ($user['status'] ?? 'active') !== 'active') {
            return ['ok' => false, 'error_code' => 'staff_user_inactive'];
        }
        if ((int) ($user['group_id'] ?? 0) <= 0) {
            return ['ok' => false, 'error_code' => 'staff_user_group_missing'];
        }

        $policy = SecurityPolicy::load($pdo);
        if (SecurityPolicy::isForceStaffTwofaOperational($policy) && !SecurityPolicy::hasConfirmedTwofa($user)) {
            return ['ok' => false, 'error_code' => 'two_factor_enrollment_required'];
        }

        return ['ok' => true, 'user' => $user];
    }

    /**
     * Resolve cached bearer-token claims against the current user record. The
     * cache only proves token possession; authorization fields always come
     * from the database checked at request time.
     *
     * @param array<string, mixed> $session
     * @return array{ok: bool, error_code?: string, user?: array<string, mixed>}
     */
    private static function validateCachedSession(PDO $pdo, array $session): array
    {
        $userId = (int) ($session['user_id'] ?? 0);
        if ($userId <= 0) {
            return ['ok' => false, 'error_code' => 'staff_user_not_found'];
        }

        $stmt = $pdo->prepare(
            'SELECT id, group_id, name, email, avatar_style, avatar_seed, password_hash, status, twofa_enabled, twofa_secret, twofa_confirmed_at '
            . 'FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($user)) {
            return ['ok' => false, 'error_code' => 'staff_user_not_found'];
        }
        if (!hash_equals(
            (string) ($session['password_fingerprint'] ?? ''),
            self::passwordFingerprint((string) ($user['password_hash'] ?? ''))
        )) {
            return ['ok' => false, 'error_code' => 'staff_password_changed'];
        }

        return self::validateUserForStaffAccess($pdo, $user);
    }

    private static function passwordFingerprint(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }

    /** @param array<string,mixed> $user @param array<string,mixed> $apiKey */
    private static function issueToken(array $user, array $apiKey): array
    {
        $token = self::TOKEN_PREFIX . bin2hex(random_bytes(24)); $now = time();
        app_cache()->set(self::cacheKey(hash('sha256', $token)), ['user_id'=>(int)$user['id'],'group_id'=>(int)($user['group_id'] ?? 0),'name'=>(string)$user['name'],'email'=>(string)$user['email'],'api_key_id'=>(int)($apiKey['id'] ?? 0),'password_fingerprint'=>self::passwordFingerprint((string)$user['password_hash']),'issued_at'=>$now,'expires_at'=>$now+self::TTL_SECONDS], self::TTL_SECONDS);
        return ['access_token'=>$token,'token_type'=>'Bearer','expires_in'=>self::TTL_SECONDS,'user'=>['id'=>(int)$user['id'],'group_id'=>(int)($user['group_id'] ?? 0),'name'=>(string)$user['name'],'email'=>(string)$user['email'],'avatar_style'=>(string)($user['avatar_style'] ?? ''),'avatar_seed'=>(string)($user['avatar_seed'] ?? '')]];
    }

    /** @param array<string, mixed> $session */
    private static function renew(string $hash, array $session): void
    {
        $session['expires_at'] = time() + self::TTL_SECONDS;
        app_cache()->set(self::cacheKey($hash), $session, self::TTL_SECONDS);
    }

    private static function extractBearerToken(): ?string
    {
        $staffHeader = trim((string) ($_SERVER['HTTP_X_STAFF_TOKEN'] ?? ''));
        if ($staffHeader !== '') {
            return $staffHeader;
        }

        foreach ([$_SERVER['HTTP_AUTHORIZATION'] ?? '', $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''] as $header) {
            if (str_starts_with((string) $header, 'Bearer ')) {
                return trim(substr((string) $header, 7));
            }
        }
        return null;
    }

    private static function mobileSessionId(): string
    {
        $token = self::extractBearerToken();
        return $token === null || $token === '' ? '' : 'mobile-' . hash('sha256', $token);
    }

    private static function cacheKey(string $hash): string
    {
        return 'api_staff_session:' . self::cacheNamespace() . $hash;
    }

    private static function cacheNamespace(): string
    {
        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
        return $host === '' ? '' : hash('sha256', $host) . ':';
    }
}
