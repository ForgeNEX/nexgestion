<?php

declare(strict_types=1);

namespace App\Auth;

use App\Marketplace\ControlPlaneClient;
use PDO;

final class MobileGoogleLogin
{
    private const TTL_SECONDS = 120;

    /** @return array<string, mixed> */
    public static function start(PDO $pdo, string $audience, string $intent, string $codeChallenge): array
    {
        self::assertInput($audience, $intent, $codeChallenge);
        $tenantSlug = strtolower(trim((string) app_env('TENANT_SLUG', '')));
        $baseUrl = rtrim((string) (app_public_base_url($pdo) ?? ''), '/');
        if ($tenantSlug === '' || $baseUrl === '') {
            return ['ok' => false, 'error' => 'El acceso Google no está configurado para este tenant.'];
        }
        $key = self::cacheKey($intent);
        app_cache()->set($key, ['audience' => $audience, 'challenge' => $codeChallenge, 'expires_at' => time() + self::TTL_SECONDS], self::TTL_SECONDS);
        $returnUrl = $baseUrl . '/google_auth.php?action=complete&audience=' . rawurlencode($audience) . '&intent=' . rawurlencode($intent) . '&mobile=1';
        $client = new ControlPlaneClient((string) CONTROL_PLANE_URL, (string) CONTROL_PLANE_INTEGRATION_CLIENT_ID, (string) CONTROL_PLANE_INTEGRATION_CLIENT_SECRET);
        $result = $client->startGoogleLogin($tenantSlug, $audience, $returnUrl);
        if (!($result['ok'] ?? false) || trim((string) ($result['authorize_url'] ?? '')) === '') {
            app_cache()->delete($key);
            return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo iniciar Google.')];
        }
        return ['ok' => true, 'authorize_url' => (string) $result['authorize_url']];
    }

    /** @param array<string,mixed> $identity */
    public static function capture(string $audience, string $intent, array $identity, array $redeemed): bool
    {
        $record = app_cache()->get(self::cacheKey($intent), null);
        if (!is_array($record) || ($record['audience'] ?? '') !== $audience || (int) ($record['expires_at'] ?? 0) <= time() || !GoogleIdentity::valid($identity)) {
            return false;
        }
        $record['identity'] = $identity;
        $record['bootstrap_staff'] = !empty($redeemed['bootstrap_staff']);
        $record['bootstrap_email'] = strtolower(trim((string) ($redeemed['bootstrap_email'] ?? '')));
        $record['ready'] = true;
        app_cache()->set(self::cacheKey($intent), $record, self::TTL_SECONDS);
        return true;
    }

    /** @return array<string,mixed>|null */
    public static function consume(string $audience, string $intent, string $verifier): ?array
    {
        $record = app_cache()->get(self::cacheKey($intent), null);
        if (!is_array($record) || ($record['audience'] ?? '') !== $audience || empty($record['ready']) || (int) ($record['expires_at'] ?? 0) <= time()) {
            return null;
        }
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        return hash_equals((string) ($record['challenge'] ?? ''), $challenge) ? $record : null;
    }

    public static function finish(string $intent): void
    {
        app_cache()->delete(self::cacheKey($intent));
    }

    private static function assertInput(string $audience, string $intent, string $challenge): void
    {
        if (!in_array($audience, ['staff', 'client'], true) || preg_match('/^[A-Za-z0-9_-]{32,128}$/', $intent) !== 1 || preg_match('/^[A-Za-z0-9_-]{43,128}$/', $challenge) !== 1) {
            throw new \InvalidArgumentException('Solicitud de acceso Google móvil inválida.');
        }
    }

    private static function cacheKey(string $intent): string
    {
        return 'mobile_google_login:' . hash('sha256', $intent);
    }
}
